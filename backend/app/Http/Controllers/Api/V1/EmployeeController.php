<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeDocumentRequest;
use App\Http\Requests\EmployeeRequest;
use App\Http\Requests\EmployeeStatusRequest;
use App\Http\Requests\SalaryStructureRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\SalaryStructureResource;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Organization;
use App\Services\AuditLogger;
use App\Services\NumberGenerator;
use App\Support\ListQuery;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly Tenant $tenant) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return EmployeeResource::collection(ListQuery::paginate(Employee::with('department', 'designation'), $request,
            search: ['first_name', 'last_name', 'employee_code', 'email', 'phone'],
            sort: ['employee_code', 'first_name', 'joining_date', 'status'],
            filter: ['department_id', 'designation_id', 'status'], default: 'employee_code'));
    }

    public function show(Employee $employee): EmployeeResource
    {
        return EmployeeResource::make($employee->load('department', 'designation', 'documents'));
    }

    /** The signed-in person's own record. */
    public function self(): EmployeeResource
    {
        return $this->show($this->tenant->employee() ?? abort(404));
    }

    public function store(EmployeeRequest $request, NumberGenerator $numbers): JsonResponse
    {
        $employee = DB::transaction(function () use ($request, $numbers) {
            $org = Organization::with('subscription.plan')->lockForUpdate()->findOrFail($this->tenant->id());
            $limit = $org->subscription?->plan->max_employees;
            if ($limit !== null && Employee::where('status', '!=', 'left')->count() >= $limit) {
                throw new BusinessRuleException("Your plan allows {$limit} employees.", 'plan_limit');
            }
            $employee = Employee::create([...$request->validated(), 'employee_code' => $numbers->code('EMP')]);
            $this->audit->record('employee.created', $employee);

            return $employee;
        });

        return $this->show($employee->refresh())->response()->setStatusCode(201);
    }

    public function update(EmployeeRequest $request, Employee $employee): EmployeeResource
    {
        DB::transaction(fn () => $this->audit->update('employee.updated', $employee, $request->validated()));

        return $this->show($employee);
    }

    public function changeStatus(EmployeeStatusRequest $request, Employee $employee): EmployeeResource
    {
        $data = $request->validated();
        DB::transaction(fn () => $this->audit->update('employee.status_changed', $employee, [
            'status' => $data['status'], 'left_on' => $data['status'] === 'left' ? $data['left_on'] : null,
        ]));

        return $this->show($employee);
    }

    public function salary(Employee $employee): AnonymousResourceCollection
    {
        return SalaryStructureResource::collection($employee->salaryStructures()->with('items.component')->get());
    }

    /** Adds a salary from a date. Earlier salaries stay, so old payrolls can still be explained. */
    public function setSalary(SalaryStructureRequest $request, Employee $employee): JsonResponse
    {
        $structure = DB::transaction(function () use ($request, $employee) {
            $structure = $employee->salaryStructures()->updateOrCreate(
                ['effective_from' => $request->validated('effective_from')], ['basic_salary' => $request->validated('basic_salary')]);
            $structure->items()->delete();
            $structure->items()->createMany($request->validated('items'));
            $this->audit->record('employee.salary_changed', $employee, ['effective_from' => $request->validated('effective_from'), 'basic_salary' => $structure->basic_salary]);

            return $structure;
        });

        return SalaryStructureResource::make($structure->load('items.component'))->response()->setStatusCode(201);
    }

    public function uploadDocument(EmployeeDocumentRequest $request, Employee $employee): JsonResponse
    {
        $file = $request->file('file');
        $document = $employee->documents()->create([
            'name' => $request->validated('name'), 'path' => $file->store("organizations/{$this->tenant->id()}/employees/{$employee->id}", 'local'),
            'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id,
        ]);
        $this->audit->record('employee.document_added', $employee, ['document' => $document->name]);

        return response()->json(['data' => $document->only(['id', 'name', 'mime_type', 'size', 'created_at'])], 201);
    }

    public function downloadDocument(Employee $employee, int $document): StreamedResponse
    {
        /** @var EmployeeDocument $file */
        $file = $employee->documents()->findOrFail($document);

        return Storage::disk('local')->download($file->path, $file->name.'.'.pathinfo($file->path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function deleteDocument(Employee $employee, int $document): JsonResponse
    {
        $file = $employee->documents()->findOrFail($document);
        DB::transaction(function () use ($employee, $file) {
            $file->delete();
            $this->audit->record('employee.document_removed', $employee, ['document' => $file->name]);
        });
        Storage::disk('local')->delete($file->path);

        return response()->json(status: 204);
    }
}
