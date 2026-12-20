<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SaverPass;
use App\Services\SaverPassService;
use App\Support\GatewayRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaverPassController extends Controller
{
    public function __construct(private readonly SaverPassService $saverPass)
    {
    }

    /**
     * Current plan (from the admin saver-pass home section) + the user's pass.
     */
    public function show(Request $request): JsonResponse
    {
        $serviceType = $request->string('service_type', 'grocery')->toString() ?: 'grocery';
        $plan = $this->saverPass->planForService($serviceType);
        $pass = $this->saverPass->activePass($request->user()->id);

        return response()->json([
            'success' => true,
            'data' => [
                'plan' => $plan,
                'pass' => $this->presentPass($pass),
            ],
        ]);
    }

    public function purchase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_type' => 'nullable|string',
            'payment_method' => 'required|in:wallet,razorpay,stripe,cashfree',
        ]);

        $serviceType = $validated['service_type'] ?? 'grocery';
        $section = $this->saverPass->sectionForService($serviceType);
        if ($section === null) {
            return response()->json(['success' => false, 'message' => 'Saver Pass is not available for this service.'], 404);
        }

        $method = $validated['payment_method'];

        try {
            if ($method === 'wallet') {
                $pass = $this->saverPass->purchaseWithWallet($request->user(), $section);

                return response()->json([
                    'success' => true,
                    'data' => ['status' => 'active', 'pass' => $this->presentPass($pass)],
                ]);
            }

            if (! GatewayRegistry::isCustomerPaymentGatewayEnabled($method)) {
                return response()->json([
                    'success' => false,
                    'message' => GatewayRegistry::customerPaymentGatewayUnavailableMessage($method),
                ], 422);
            }

            $result = $this->saverPass->beginGatewayPurchase($request->user(), $section, $method);

            return response()->json([
                'success' => true,
                'data' => array_merge(['status' => 'pending'], $result['payload']),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'saver_pass_id' => 'required|integer',
        ]);

        $pass = SaverPass::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($validated['saver_pass_id']);

        try {
            $pass = $this->saverPass->completeGatewayPurchase($pass, $request->all());
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'data' => ['status' => $pass->status, 'pass' => $this->presentPass($pass)],
        ]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $pass = $this->saverPass->activePass($request->user()->id);
        if ($pass === null) {
            return response()->json(['success' => false, 'message' => 'No active Saver Pass to cancel.'], 404);
        }

        $pass->update(['status' => SaverPass::STATUS_CANCELLED]);

        return response()->json(['success' => true, 'message' => 'Saver Pass cancelled. No refund is issued for cancellations.']);
    }

    private function presentPass(?SaverPass $pass): ?array
    {
        if ($pass === null) {
            return null;
        }

        return [
            'id' => $pass->id,
            'status' => $pass->status,
            'is_active' => $pass->isCurrentlyActive(),
            'service_type' => $pass->service_type,
            'price' => (float) $pass->price,
            'duration_days' => (int) $pass->duration_days,
            'started_at' => $pass->started_at?->toIso8601String(),
            'expires_at' => $pass->expires_at?->toIso8601String(),
            'days_remaining' => $pass->expires_at ? max(0, now()->diffInDays($pass->expires_at, false)) : null,
            'covered_items' => $pass->covered_items ?? [],
        ];
    }
}
