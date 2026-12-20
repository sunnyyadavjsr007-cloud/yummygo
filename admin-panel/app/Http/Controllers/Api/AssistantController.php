<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssistantOrderDraft;
use App\Models\AssistantSession;
use App\Services\AssistantOrchestratorService;
use App\Services\GeminiLiveGatewayService;
use App\Services\AssistantUsageService;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    public function __construct(
        private readonly AssistantOrchestratorService $assistant,
        private readonly GeminiLiveGatewayService $gemini,
        private readonly AssistantUsageService $usage,
    ) {
    }

    public function settings()
    {
        return response()->json([
            'success' => true,
            'data' => $this->assistant->frontendSettings(),
        ]);
    }

    public function health()
    {
        return response()->json([
            'success' => true,
            'data' => array_merge(
                [
                    'assistant_enabled' => (bool) ($this->assistant->frontendSettings()['enabled'] ?? false),
                ],
                $this->gemini->health()
            ),
        ]);
    }

    public function usage(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->usage->summary($request->user())]);
    }

    public function startSession(Request $request)
    {
        $session = $this->assistant->startSession($request);
        $usage = $this->usage->summary($request->user());

        return response()->json([
            'success' => true,
            'data' => [
                'session_uuid' => $session->uuid,
                'status' => $session->status,
                'prefetched' => [
                    'wallet_balance' => (float) ($usage['wallet_balance'] ?? 0),
                ],
            ],
        ]);
    }

    public function streamToken(Request $request, AssistantSession $session)
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 403);
        $validated = $request->validate([
            'model' => ['nullable', 'in:gemini-3.1-flash-live-preview,gemini-2.5-flash-native-audio-preview-12-2025'],
        ]);

        try {
            $token = $this->gemini->createSessionToken($session, $validated['model'] ?? null);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['success' => true, 'data' => $token]);
    }

    public function sessionState(Request $request, AssistantSession $session)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->sessionState($request, $session)]);
    }

    public function message(Request $request)
    {
        $request->validate(['message' => ['required', 'string', 'max:2000']]);
        return response()->json(['success' => true, 'data' => $this->assistant->handleMessage($request)]);
    }

    public function liveTool(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->handleLiveTool($request)]);
    }

    public function liveTurn(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->persistLiveTurn($request)]);
    }

    public function searchFood(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->searchFood($request)]);
    }

    public function searchRestaurants(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->searchRestaurants($request)]);
    }

    public function checkAvailability(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->checkAvailability($request)]);
    }

    public function calculateTakeawayTime(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->calculateTakeawayTime($request)]);
    }

    public function calculateDeliveryEta(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->calculateDeliveryEta($request)]);
    }

    public function cartAdd(Request $request)
    {
        $validated = $request->validate([
            'restaurant_id' => ['required', 'exists:restaurants,id'],
            'menu_item_id' => ['required', 'exists:menu_items,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        return response()->json([
            'success' => true,
            'data' => ['action' => 'add', 'cart_item' => $validated],
        ]);
    }

    public function cartRemove(Request $request)
    {
        $validated = $request->validate(['menu_item_id' => ['required', 'integer']]);
        return response()->json(['success' => true, 'data' => ['action' => 'remove', 'cart_item' => $validated]]);
    }

    public function cartUpdate(Request $request)
    {
        $validated = $request->validate([
            'menu_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
        ]);
        return response()->json(['success' => true, 'data' => ['action' => 'update', 'cart_item' => $validated]]);
    }

    public function applyBestCoupon(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->applyBestCoupon($request)]);
    }

    public function selectAddress(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->selectAddress($request)]);
    }

    public function confirmOrder(Request $request)
    {
        return $this->assistant->confirmOrder($request);
    }

    public function cancelDraft(Request $request, AssistantOrderDraft $draft)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->cancelDraft($request, $draft)]);
    }

    public function preferences(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->preferences($request)]);
    }

    public function updatePreferences(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->updatePreferences($request)]);
    }

    public function memory(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->memory($request)]);
    }

    public function remember(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->remember($request)]);
    }

    public function forgetMemory(Request $request, string $key)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->forgetMemory($request, $key)]);
    }

    public function wakeEvent(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->wakeEvent($request)]);
    }

    public function interruptDraft(Request $request, AssistantOrderDraft $draft)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->interruptDraft($request, $draft)]);
    }

    public function updateDraftSlot(Request $request, AssistantOrderDraft $draft)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->updateDraftSlot($request, $draft)]);
    }

    public function orderStatus(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->orderStatus($request)]);
    }

    public function recentOrders(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->recentOrders($request)]);
    }

    public function selectOrder(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->selectOrder($request)]);
    }

    public function reorder(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->reorder($request)]);
    }

    public function supportTicket(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->assistant->supportTicket($request)]);
    }
}
