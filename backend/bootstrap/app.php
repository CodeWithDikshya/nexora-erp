<?php

use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->throttleApi('api');
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['organization' => ResolveOrganization::class, 'platform' => EnsurePlatformAdmin::class]);
        // The organization must be known before a record is looked up from the URL.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveOrganization::class);
        $middleware->trustProxies(at: ['127.0.0.1']); // Nginx on the same server
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Not found.'], 404); // never reveals which record or model was missing
            }
        });
        $exceptions->render(function (QueryException $e, Request $request) {
            if ($request->is('api/*') && ($e->errorInfo[1] ?? null) === 1451) {
                return response()->json(['message' => 'This record is in use, so it cannot be deleted.', 'code' => 'in_use'], 409);
            }
        });
    })->create();
