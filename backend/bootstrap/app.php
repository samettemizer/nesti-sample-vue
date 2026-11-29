<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withEvents(discover: [
        __DIR__.'/../app/Domains/*/Listeners',
    ])
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: null,
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->remove([
            \Illuminate\Foundation\Http\Middleware\TrimStrings::class,
            \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        ]);
        $middleware->alias([
            'bearer' => \App\Http\Middleware\BearerAuthentication::class,
            'roles' => \App\Http\Middleware\RequireRoles::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
        $exceptions->render(function (\Throwable $error, Request $request) {
            if ($error instanceof \Illuminate\Http\Exceptions\HttpResponseException) { return $error->getResponse(); }
            $status = $error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $error->getStatusCode() : 500;
            return response()->json([
                'type' => 'https://fuat.local/errors/unexpected',
                'title' => 'An error occurred', 'status' => $status,
                'detail' => $status === 400 ? $error->getMessage() : 'An error occurred while processing the request.',
                'instance' => $request->getPathInfo(),
                'traceId' => (string) \Illuminate\Support\Str::uuid(),
            ], $status);
        });
    })->create();
