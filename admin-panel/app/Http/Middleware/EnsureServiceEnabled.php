<?php

namespace App\Http\Middleware;

use App\Models\Service;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a vertical's API / panel when an admin has disabled it in Admin → Services.
 * Usage: ->middleware('service.enabled:parcel')
 */
class EnsureServiceEnabled
{
    public function handle(Request $request, Closure $next, string $slug): Response
    {
        if (! Service::isEnabled($slug)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'code' => 'service_disabled',
                    'message' => 'This service is currently unavailable.',
                ], 403);
            }

            return redirect()->route('admin.dashboard')
                ->with('error', 'That service is disabled. Enable it from Admin → Services first.');
        }

        return $next($request);
    }
}
