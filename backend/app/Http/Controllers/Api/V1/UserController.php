<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\MemberResource;
use App\Models\Membership;
use App\Models\Role;
use App\Services\UserService;
use App\Support\ListQuery;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(private readonly Tenant $tenant, private readonly UserService $users) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Membership::with('user', 'roles')->where('organization_id', $this->tenant->id())
            ->when($request->input('role'), fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('key', $role)));

        return MemberResource::collection(ListQuery::paginate($query, $request, search: ['user.name', 'user.email'], sort: ['created_at'], filter: ['is_active'], default: 'id'));
    }

    public function roles(): JsonResponse
    {
        return response()->json(['data' => Role::with('permissions')->orderBy('id')->get()->map(fn (Role $r) => [...$r->only(['key', 'name', 'description']), 'permissions' => $r->permissions->pluck('key')])]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        return MemberResource::make($this->users->create($request->validated())->refresh()->load('user', 'roles'))->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, int $member): MemberResource
    {
        $membership = Membership::with('user', 'roles')->where('organization_id', $this->tenant->id())->findOrFail($member);

        return MemberResource::make($this->users->update($membership, $request->validated()));
    }
}
