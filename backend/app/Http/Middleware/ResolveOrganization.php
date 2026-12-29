<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out which organization the request is for.
 *
 * The X-Organization-Id header is only a wish. It counts when the signed-in user
 * has an active membership in an active organization with that id, and roles and
 * permissions are read from that membership, not from the request.
 */
class ResolveOrganization
{
    public function __construct(private readonly Tenant $tenant) {}

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $user = $request->user();
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            abort(401, 'This account has been deactivated.');
        }

        $wanted = $request->header('X-Organization-Id');
        $membership = Membership::with('organization', 'roles.permissions')
            ->where('user_id', $user->id)->where('is_active', true)
            ->whereHas('organization', fn ($q) => $q->where('status', 'active'))
            ->when($wanted !== null, fn ($q) => $q->where('organization_id', (int) $wanted))
            ->orderBy('id')->first();

        if ($membership) {
            $this->tenant->enter($membership->organization, $membership);
        } elseif ($mode === 'required') {
            abort(403, 'You do not have access to this organization.');
        }

        return $next($request);
    }
}
