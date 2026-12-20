<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api\Concerns;

use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Support\ProviderAccess;
use Illuminate\Http\Request;

/** Resolves the signed-in user to THEIR provider account and checks their team-role ability. */
trait ResolvesProvider
{
    /** @return array{0: ServiceProvider, 1: string} */
    private function context(Request $request, string $ability): array
    {
        $ctx = ProviderAccess::resolve($request->user());
        if (! $ctx) {
            abort(response()->json(['success' => false, 'message' => 'You do not have a provider account yet.', 'code' => 'NO_PROVIDER', 'errors' => (object) []], 404));
        }
        if (! ProviderAccess::allows($ctx['role'], $ability)) {
            abort(response()->json(['success' => false, 'message' => 'Your team role does not allow this.', 'code' => 'FORBIDDEN', 'errors' => (object) []], 403));
        }

        return [$ctx['provider'], $ctx['role']];
    }
}
