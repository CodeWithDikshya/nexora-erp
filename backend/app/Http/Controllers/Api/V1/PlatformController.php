<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrganizationRequest;
use App\Http\Requests\SubscriptionPlanRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\RecordResource;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OrganizationProvisioner;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Super Admin area. It manages organizations but never opens their business records. */
class PlatformController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function overview(): JsonResponse
    {
        $plans = SubscriptionPlan::withCount(['subscriptions' => fn ($q) => $q->whereIn('organization_id', Organization::where('status', 'active')->select('id'))])->get();

        return response()->json(['data' => [
            'organizations' => Organization::count(),
            'active_organizations' => Organization::where('status', 'active')->count(),
            'users' => User::count(),
            'active_users_30_days' => User::where('last_login_at', '>=', now()->subDays(30))->count(),
            'plans' => $plans->map(fn ($p) => ['name' => $p->name, 'organizations' => $p->subscriptions_count]),
        ]]);
    }

    public function organizations(Request $request): AnonymousResourceCollection
    {
        return OrganizationResource::collection(ListQuery::paginate(
            Organization::with('subscription.plan')->withCount('memberships'), $request,
            search: ['name', 'email'], sort: ['name', 'created_at'], filter: ['status'], default: 'name'));
    }

    public function storeOrganization(StoreOrganizationRequest $request, OrganizationProvisioner $provisioner): JsonResponse
    {
        $org = $provisioner->create($request->validated());
        $this->audit->record('organization.created', $org);

        return OrganizationResource::make($org->load('subscription.plan'))->response()->setStatusCode(201);
    }

    public function updateOrganization(UpdateOrganizationRequest $request, Organization $organization): OrganizationResource
    {
        DB::transaction(function () use ($request, $organization) {
            $this->audit->update('organization.updated', $organization, $request->safe()->only('status'));
            Subscription::updateOrCreate(['organization_id' => $organization->id], ['subscription_plan_id' => $request->validated('subscription_plan_id'), 'starts_at' => now()->toDateString()]);
        });

        return OrganizationResource::make($organization->load('subscription.plan'));
    }

    public function accounts(Request $request): JsonResponse
    {
        $page = ListQuery::paginate(User::with('memberships.organization:id,name'), $request, search: ['name', 'email'], sort: ['name', 'email', 'last_login_at'], default: 'name');

        return response()->json($page->through(fn (User $u) => [
            ...$u->only(['id', 'name', 'email', 'is_active', 'is_platform_admin', 'last_login_at']), 'organizations' => $u->memberships->pluck('organization.name'),
        ]));
    }

    public function updateAccount(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        abort_if($user->is($request->user()), 409, 'You cannot deactivate your own account.');
        DB::transaction(function () use ($user, $data) {
            $user->forceFill($data)->save();
            $this->audit->record($data['is_active'] ? 'account.reactivated' : 'account.deactivated', $user);
        });

        return response()->json(['data' => $user->only(['id', 'is_active'])]);
    }

    public function plans(): AnonymousResourceCollection
    {
        return RecordResource::collection(SubscriptionPlan::orderBy('monthly_price')->get());
    }

    public function storePlan(SubscriptionPlanRequest $request): JsonResponse
    {
        return RecordResource::make(SubscriptionPlan::create($request->validated())->refresh())->response()->setStatusCode(201);
    }

    public function updatePlan(SubscriptionPlanRequest $request, SubscriptionPlan $plan): RecordResource
    {
        $plan->update($request->validated());

        return RecordResource::make($plan);
    }
}
