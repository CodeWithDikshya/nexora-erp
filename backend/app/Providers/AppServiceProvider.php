<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Listeners\SendWorkflowNotifications;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
    }

    public function boot(): void
    {
        // Turns an accidental N+1 query into an error during development and tests.
        Model::preventLazyLoading(! $this->app->isProduction());

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => app(Tenant::class)->can($permission));
        }

        Event::subscribe(SendWorkflowNotifications::class);

        Password::defaults(fn () => Password::min(10)->letters()->numbers());
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.frontend_url').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(300)->by($request->user()?->id ?: $request->ip()));
    }
}
