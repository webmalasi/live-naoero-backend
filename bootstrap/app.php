<?php

use App\Exceptions\ApiErrors;
use App\Exceptions\ApiException;
use App\Http\Middleware\LocaliseOwnUrls;
use App\Http\Middleware\LogApiRequest;
use App\Services\Logging\ServerLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Mobile app API (customers, flights, bookings, payments).
            Route::middleware(['api', LogApiRequest::class])
                ->prefix('api/v1')
                ->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Content saved with another of our addresses goes out with this server's own.
        $middleware->append(LocaliseOwnUrls::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // App API errors are expected outcomes with their own JSON shape.
        $exceptions->dontReport(ApiException::class);
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof ApiException || $e instanceof HttpResponseException || ! $request->is('api/*')) {
                return null;
            }
            $forApp = $request->is('api/v1', 'api/v1/*');
            [$status, $code, $message] = ApiErrors::describe($e, $forApp);
            $headers = ['Cache-Control' => 'no-store'];
            if ($e instanceof HttpExceptionInterface) {
                $headers += array_intersect_key($e->getHeaders(), array_flip(['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Allow']));
            }

            $requestId = null;
            if ($status >= 500) {
                // The details stay in the server log; the caller gets a reference only.
                $log = app(ServerLog::class);
                $log->requestId ??= (string) Str::uuid();
                $log->log('error', 'http', "{$request->method()} /{$request->path()} crashed", status: $status, detail: [
                    'error' => $e::class.': '.$e->getMessage(),
                    'stack' => implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 8)),
                ]);
                $requestId = $log->requestId;
            }

            // App API (/api/v1): {"error": {"code", "message"}}, as documented for the app.
            if ($forApp) {
                return response()->json(['error' => array_filter([
                    'code' => $code,
                    'message' => $message,
                    'requestId' => $requestId,
                ], fn ($value) => $value !== null)], $status, $headers);
            }

            // Website API (/api): the fields the website already reads (success, message, errors).
            return response()->json(array_filter([
                'success' => false,
                'status' => $status,
                'code' => $code,
                'message' => $message,
                'errors' => $e instanceof ValidationException ? $e->errors() : null,
                'requestId' => $requestId,
            ], fn ($value) => $value !== null), $status, $headers);
        });
    })->create();
