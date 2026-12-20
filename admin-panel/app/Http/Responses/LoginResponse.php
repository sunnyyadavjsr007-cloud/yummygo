<?php

namespace App\Http\Responses;

use App\Support\LoginDestination;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * Create an HTTP response that represents the object.
     */
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $roleRedirect = LoginDestination::panelRouteName($request->user());

        if ($roleRedirect) {
            return redirect()->route($roleRedirect);
        }

        if ($request->filled('redirect') && $this->isSafeInternalRedirect($request)) {
            return redirect()->to($request->input('redirect'));
        }

        return redirect()->route(LoginDestination::routeName($request->user()));
    }

    protected function redirectPath($user)
    {
        if (! $user) {
            return Fortify::redirects('login');
        }

        return route(LoginDestination::routeName($user));
    }

    protected function isSafeInternalRedirect(Request $request): bool
    {
        $redirect = trim((string) $request->input('redirect'));

        return str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//');
    }
}

