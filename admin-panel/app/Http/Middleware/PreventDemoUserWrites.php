<?php

namespace App\Http\Middleware;

use App\Support\DemoMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventDemoUserWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $siteWideDemoMode = DemoMode::isActive();

        if (! $user || (! $siteWideDemoMode && ! $this->isDemoUser($user)) || $this->isReadOnlyRequest($request) || $this->isAllowedMutation($request)) {
            return $next($request);
        }

        $message = $siteWideDemoMode
            ? 'This is a live demo. Changes are disabled.'
            : 'Demo accounts are view-only. Changes are disabled for this login.';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 403);
        }

        return redirect()->back()->with('error', $message);
    }

    private function isDemoUser(mixed $user): bool
    {
        if (method_exists($user, 'isDemoAccount')) {
            return $user->isDemoAccount();
        }

        return (bool) ($user->is_demo ?? false);
    }

    private function isReadOnlyRequest(Request $request): bool
    {
        return in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
    }

    private function isAllowedMutation(Request $request): bool
    {
        return $request->routeIs('logout')
            || $request->routeIs('admin.panel.switch')
            || $request->is('logout')
            || $request->is('*/logout');
    }
}
