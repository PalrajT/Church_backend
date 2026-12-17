<?php

use App\Helpers\ApiResponse;
use App\Http\Middleware\AttachRequestId;
use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\AuthenticateExternal;
use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureUserType;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(AttachRequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(SetLocale::class);
        $middleware->alias([
            'auth.api' => AuthenticateApi::class,
            'admin' => EnsureAdminRole::class,
            'auth.external' => AuthenticateExternal::class,
            'user.type' => EnsureUserType::class,
            'menu.permission' => CheckMenuPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __($e->getMessage()),
                    'errors' => $e->errors(),
                ], $e->status);
            }

            if ($e instanceof AuthenticationException) {
                return ApiResponse::send(401, null, $e->getMessage() ?: 'Unauthenticated.');
            }

            if ($e instanceof AuthorizationException) {
                return ApiResponse::send(403, null, $e->getMessage() ?: 'Forbidden.');
            }

            if ($e instanceof ModelNotFoundException) {
                return ApiResponse::send(404, null, 'Resource not found.');
            }

            if ($e instanceof ThrottleRequestsException) {
                return ApiResponse::send(429, null, 'Too many requests. Please try again later.')
                    ->withHeaders($e->getHeaders());
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = $status >= 500 && ! config('app.debug')
                    ? 'Internal server error.'
                    : ($e->getMessage() ?: ($status === 404 ? 'Resource not found.' : 'Request failed.'));

                return ApiResponse::send($status, null, $message)
                    ->withHeaders($e->getHeaders());
            }

            if (! config('app.debug')) {
                return ApiResponse::send(500);
            }

            return null;
        });
    })->create();
