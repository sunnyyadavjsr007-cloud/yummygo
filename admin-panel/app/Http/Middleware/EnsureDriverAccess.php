<?php

namespace App\Http\Middleware;

use App\Services\DriverAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a driver out of a service they are not enabled for. Used by class name with the service after a colon, for
 * example EnsureDriverAccess::class . ':ride_parcel'.
 */
class EnsureDriverAccess
{
    public function handle(Request $request, Closure $next, string $product): Response
    {
        $user = $request->user();
        $access = app(DriverAccess::class);
        if ($user && $access->enabled($user, $product) && ($code = $access->vehicleRefusal($user, $product))) {
            return response()->json(['success' => false, 'code' => 'VEHICLE_BLOCKED', 'reason' => $code, 'product' => $product, 'message' => (new \App\Services\DriverEligibility())->message($code, $user)], 403);
        }
        if ($user && ! $access->can($user, $product)) {
            return response()->json([
                'success' => false, 'code' => 'ACCESS_REQUIRED', 'product' => $product,
                'message' => 'Your account is not enabled for ' . (DriverAccess::PRODUCTS[$product] ?? $product) . ' yet. Ask for access in the app.',
            ], 403);
        }

        return $next($request);
    }
}
