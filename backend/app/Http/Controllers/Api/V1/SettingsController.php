<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrganizationSettingsRequest;
use App\Http\Requests\WorkScheduleRequest;
use App\Http\Resources\RecordResource;
use App\Models\Organization;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function __construct(private readonly Tenant $tenant, private readonly AuditLogger $audit) {}

    public function show(): JsonResponse
    {
        $org = $this->tenant->organization();

        return response()->json(['data' => [
            ...$org->only(['name', 'email', 'phone', 'address', 'tax_number', 'currency', 'timezone', 'fiscal_year_start_month', 'fiscal_year_start_day']),
            ...array_replace(Organization::DEFAULT_SETTINGS, $org->settings ?? []),
        ]]);
    }

    public function update(OrganizationSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();
        $keys = array_keys(Organization::DEFAULT_SETTINGS);
        DB::transaction(fn () => $this->audit->update('organization.settings_updated', $this->tenant->organization(), [...Arr::except($data, $keys), 'settings' => Arr::only($data, $keys)]));

        return $this->show();
    }

    public function schedule(): RecordResource
    {
        return RecordResource::make(WorkSchedule::firstOrFail());
    }

    public function updateSchedule(WorkScheduleRequest $request): RecordResource
    {
        $schedule = WorkSchedule::firstOrFail();
        DB::transaction(fn () => $this->audit->update('organization.schedule_updated', $schedule, $request->validated()));

        return RecordResource::make($schedule);
    }
}
