<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Finance\BookingPaymentService;
use App\Modules\ServiceBooking\Finance\Gateways\GatewayException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Where payment gateways tell us a payment or refund happened. Public by nature, so everything depends on the
 * signature: a request that does not verify is refused and changes nothing. It answers 200 for events it does not
 * need (so the gateway stops retrying) and an error only for ones it could not trust or apply.
 */
class ServiceWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, BookingPaymentService $payments): JsonResponse
    {
        abort_unless(in_array($gateway, ['razorpay', 'test'], true), 404);

        try {
            $result = $payments->handleWebhook($gateway, $request);

            return response()->json(['success' => true] + $result);
        } catch (GatewayException $e) {
            Log::warning('Service payment webhook refused.', ['gateway' => $gateway, 'reason' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Webhook could not be verified.'], 400);
        }
    }
}
