<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Base of the marketplace JSON controllers. check() validates like $request->validate(), but a failure answers with
 * the contract's envelope and KEEPS the per-field map: { success:false, message, code:'VALIDATION_FAILED', errors:{…} }.
 * (The app-wide handler reduces validation errors to a single message; this applies to the marketplace APIs only.)
 */
abstract class MarketplaceApiController extends Controller
{
    protected function check(Request $request, array $rules, array $messages = []): array
    {
        $v = Validator::make($request->all(), $rules, $messages);
        if ($v->fails()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => $v->errors()->first(),
                'code' => 'VALIDATION_FAILED',
                'errors' => $v->errors()->toArray(),
            ], 422));
        }

        // same result shape as $request->validate(): only the validated keys
        return $v->validated();
    }
}
