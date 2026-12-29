<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RecordResource;
use App\Models\TenantModel;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * List, create, update and delete for simple reference data.
 *
 * Subclasses name the model and the form request. Anything with a workflow has
 * its own controller and service instead.
 */
abstract class MasterDataController extends Controller
{
    /** @var class-string<TenantModel> */
    protected string $model;

    /** @var class-string<FormRequest> */
    protected string $request;

    /** @var list<string> */
    protected array $search = ['name'];

    /** @var list<string> */
    protected array $sort = ['name', 'created_at'];

    /** @var list<string> */
    protected array $filter = [];

    protected string $default = 'name';

    protected function query(): Builder
    {
        return $this->model::query();
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return RecordResource::collection(ListQuery::paginate($this->query(), $request, $this->search, $this->sort, $this->filter, $this->default));
    }

    public function show(int $id): RecordResource
    {
        return RecordResource::make($this->query()->findOrFail($id));
    }

    public function store(): JsonResponse
    {
        $record = $this->model::create(app($this->request)->validated());

        return RecordResource::make($record->refresh())->response()->setStatusCode(201);
    }

    public function update(int $id): RecordResource
    {
        $record = $this->model::findOrFail($id);
        $record->update(app($this->request)->validated());

        return RecordResource::make($record);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->model::findOrFail($id)->delete();

        return response()->json(status: 204);
    }
}
