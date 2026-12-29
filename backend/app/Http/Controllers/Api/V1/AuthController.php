<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'remember' => ['boolean']]);

        if (! Auth::guard('web')->attempt(['email' => $credentials['email'], 'password' => $credentials['password'], 'is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'These details do not match an active account.']);
        }
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();

        return response()->json(['message' => 'Signed in.']);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    /** Who is signed in, which organizations they can switch to, and what they may do in this one. */
    public function me(Request $request, Tenant $tenant): JsonResponse
    {
        $user = $request->user();
        $organizations = Membership::with('organization:id,name,status')->where('user_id', $user->id)->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (Membership $m) => $m->organization->status === 'active')
            ->map(fn (Membership $m) => ['id' => $m->organization->id, 'name' => $m->organization->name])->values();

        $current = null;
        if ($tenant->active()) {
            $org = $tenant->organization();
            $employee = $tenant->employee();
            $current = [
                ...$org->only(['id', 'name', 'currency', 'timezone']),
                'today' => $tenant->today(),
                'roles' => $tenant->roles(),
                'permissions' => $tenant->permissions(),
                'employee' => $employee ? ['id' => $employee->id, 'name' => $employee->full_name, 'employee_code' => $employee->employee_code] : null,
            ];
        }

        return response()->json(['data' => [
            'user' => $user->only(['id', 'name', 'email', 'is_platform_admin']),
            'organizations' => $organizations,
            'organization' => $current,
        ]]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'current_password:web'], 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $request->user()->update(['password' => $data['password']]);
        Auth::guard('web')->login($request->user());

        return response()->json(['message' => 'Password changed.']);
    }

    /** Gives the same answer whether or not the address has an account. */
    public function forgotPassword(Request $request): JsonResponse
    {
        Password::sendResetLink($request->validate(['email' => ['required', 'email']]));

        return response()->json(['message' => 'If that address has an account, a reset link is on its way.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $status = Password::reset([...$data, 'password_confirmation' => $request->input('password_confirmation')],
            fn (User $user, string $password) => $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save());

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or has expired.']);
        }

        return response()->json(['message' => 'Password changed. You can sign in now.']);
    }
}
