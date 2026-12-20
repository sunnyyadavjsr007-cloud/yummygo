<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureRestaurantPermission;
use App\Http\Middleware\EnsureInstallationCompleted;
use App\Http\Middleware\PreventDemoUserWrites;
use App\Http\Middleware\SetLanguage;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use App\Console\Commands\CheckPayoutBalance;
use App\Console\Commands\GeneratePayouts;
use App\Console\Commands\ProcessScheduledPayouts;
use App\Console\Commands\RetryFailedPayouts;
use App\Console\Commands\RebuildSearchIndex;
use App\Console\Commands\SyncPayoutStatus;
use App\Console\Commands\ExtractTranslations;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        GeneratePayouts::class,
        ProcessScheduledPayouts::class,
        RetryFailedPayouts::class,
        RebuildSearchIndex::class,
        SyncPayoutStatus::class,
        CheckPayoutBalance::class,
        ExtractTranslations::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
            // Register middleware aliases
            $middleware->alias([
                'role' => CheckRole::class,
                'restaurant.permission' => EnsureRestaurantPermission::class,
                'service.enabled' => \App\Http\Middleware\EnsureServiceEnabled::class,
                'purchase.verified' => \App\Http\Middleware\EnsurePurchaseCodeVerified::class,
            ]);
        // Trust the proxy in front of the app (shared hosting / CDN / load balancer,
        // whose IP buyers won't know to pin) so Laravel reads X-Forwarded-Proto correctly.
        // Without this, isSecure() reports false behind an SSL-terminating proxy, which
        // combined with SESSION_SECURE_COOKIE=true silently drops the session cookie on
        // every request — the exact cause of a /login <-> role-protected-route redirect loop.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        );
        $middleware->append(EnsureInstallationCompleted::class);
        $middleware->web(append: [
            PreventDemoUserWrites::class,
            SetLanguage::class,
        ]);
        $middleware->api(append: [
            PreventDemoUserWrites::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'webhooks/razorpay/payout',
            'webhooks/stripe/payout',
            'webhooks/cashfree/payout',
            'webhooks/paystack/payout',
            'webhook/razorpay',
            'webhook/stripe',
            'webhook/cashfree',
            'webhook/sslcommerz',
            'webhook/senangpay',
            'webhook/bkash',
            'webhook/skrill',
            'webhook/mollie',
            'webhook/mercadopago',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Return JSON for API routes
        $exceptions->render(function (Throwable $e, $request) {
            if ($request->is('api/*')) {
                $status = 500;

                if ($e instanceof AuthenticationException) {
                    $status = 401;
                } elseif ($e instanceof AuthorizationException) {
                    $status = 403;
                } elseif ($e instanceof ValidationException) {
                    $status = 422;
                } elseif (method_exists($e, 'getStatusCode')) {
                    $status = $e->getStatusCode();
                }

                // Below 500, the exception was deliberately raised with this
                // status/message by application code (abort(), validation,
                // auth checks) - safe to return as-is. A genuine 500 is an
                // unexpected internal failure and can carry SQL/paths/stack
                // details in getMessage(); the client only gets a generic
                // message plus a correlation ID, with the real detail logged
                // server-side - see F18 in project-review/FINDINGS.md.
                if ($status >= 500) {
                    $reference = (string) \Illuminate\Support\Str::uuid();
                    \Illuminate\Support\Facades\Log::error('Unhandled API exception [' . $reference . ']: ' . $e->getMessage(), [
                        'exception' => get_class($e),
                        'reference' => $reference,
                        'url' => $request->fullUrl(),
                    ]);

                    return response()->json([
                        'success' => false,
                        'message' => 'Something went wrong. Please try again, or contact support with reference ' . $reference . '.',
                        'reference' => $reference,
                    ], $status);
                }

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'An error occurred',
                    'error' => class_basename($e),
                ], $status);
            }
        });
    })->create();
