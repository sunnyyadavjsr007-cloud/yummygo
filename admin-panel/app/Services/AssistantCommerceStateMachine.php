<?php

namespace App\Services;

use App\Http\Controllers\Api\OrderController;
use App\Models\Address;
use App\Models\AppSetting;
use App\Models\AssistantOrderDraft;
use App\Models\AssistantSession;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AssistantCommerceStateMachine
{
    public function __construct(
        private readonly AssistantLanguageService $language,
        private readonly AssistantPreferenceService $preferences,
        private readonly AssistantConfidenceEngine $confidence,
        private readonly AssistantClarificationEngine $clarification,
        private readonly VoiceCommerceDecisionEngine $decision,
        private readonly AssistantIntentRouter $intentRouter,
        private readonly AssistantToolRetryService $retry,
        private readonly AssistantUsageService $usage,
    ) {
    }

    public function handle(Request $request, AssistantSession $session, string $message): array
    {
        $language = $this->language->detect($message, $session->language);
        $session->update(['language' => $language]);
        $draft = $this->activeDraft($session);
        $normalized = Str::lower($message);

        if ($this->isStop($normalized)) {
            return $this->cancel($request, $draft, $language);
        }

        if ($this->isWake($normalized)) {
            return $this->statusPayload(
                $this->language->line($language, 'How can I help you?', 'Aapki kaise madad kar sakta hu?'),
                $language,
                null,
                0.99,
                'wake_greeting',
                'conversation'
            );
        }

        $zeroTouch = $this->handleZeroTouchIntent($request, $session, $draft, $message, $language);
        if ($zeroTouch !== null) {
            return $zeroTouch;
        }

        $routed = $this->routeFallbackIntent($request, $session, $draft, $message, $language);
        if ($routed !== null) {
            return $routed;
        }

        if ($this->isOrderListQuery($normalized)) {
            return $this->orderListTurn($request, $session, $language);
        }

        if ($this->isOrderStatusQuery($normalized)) {
            return $this->orderTrackingTurn($request, $language);
        }

        if ($this->isWalletBalanceQuery($normalized)) {
            $usage = $this->usage->summary($request->user());
            $symbol = AppSetting::sanitizedCurrencySymbol();
            $balance = number_format((float) $usage['wallet_balance'], AppSetting::currencyDecimals());
            return $this->statusPayload(
                $this->language->line($language, "Your wallet balance is {$symbol}{$balance}.", "Aapke wallet mein {$symbol}{$balance} balance hai."),
                $language,
                null,
                0.99,
                'wallet_balance',
                'conversation'
            ) + ['wallet' => $usage['wallet_balance'], 'usage' => $usage];
        }

        if ($this->isAiUsageQuery($normalized)) {
            $usage = $this->usage->summary($request->user());
            $minutes = number_format((float) $usage['remaining_free_minutes'], 1);
            return $this->statusPayload(
                $this->language->line($language, "You have {$minutes} free AI minutes remaining.", "Aapke {$minutes} free AI minutes baaki hain."),
                $language,
                null,
                0.99,
                'assistant_usage',
                'conversation'
            ) + ['usage' => $usage];
        }

        if ($this->isOutsideScope($normalized)) {
            return $this->outsideScopeTurn($language);
        }

        if (! $draft && ! $this->isExplicitCommerceIntent($normalized)) {
            return $this->conversationTurn($normalized, $language);
        }

        if ($draft && $this->isConfirmation($normalized)) {
            if ($draft->commerce_state === 'payment_selection' && ! data_get($draft->slots, 'payment_confirmed')) {
                return $this->paymentTurn($request, $draft, 'wallet', $language);
            }
            return $this->placeOrder($request, $draft, $language);
        }

        if ($draft && $draft->commerce_state === 'payment_selection' && $this->isPaymentDecline($normalized)) {
            $options = collect($this->paymentOptions())->reject(fn ($option) => $option['id'] === 'wallet')->pluck('label')->implode(', ');
            return $this->payload(
                $draft,
                $this->language->line($language, "No problem. Available payment methods are {$options}. Which one would you like?", "Theek hai. Available payment methods hain: {$options}. Aap kaunsa choose karenge?"),
                0.98
            );
        }

        if ($draft && $this->isCoupon($normalized)) {
            return $this->couponTurn($request, $draft, $language);
        }

        if ($draft && $this->extractPaymentMethod($normalized)) {
            return $this->paymentTurn($request, $draft, $normalized, $language);
        }

        if ($draft && $this->isIncrement($normalized)) {
            return $this->incrementLastItem($request, $draft, $language);
        }

        if ($draft && $draft->commerce_state === 'clarification_required') {
            return $this->resolveClarification($request, $session, $draft, $message, $language);
        }

        if ($this->hasOrderListContext($session) && $this->isOrderSelectionReply($normalized)) {
            return $this->resolveOrderListSelection($request, $session, $normalized, $language);
        }

        if ($this->isUsualOrder($normalized)) {
            return $this->usualOrder($request, $session, $language);
        }

        $profile = $this->preferences->profile($request->user());
        $slots = $this->extractSlots($message, $draft?->slots ?? [], $profile);
        $slots['raw_message'] = $message;
        $slots['language'] = $language;
        $slots['intent'] = 'order_food';
        if ($draft?->restaurant_id) {
            $slots['restaurant_id'] = $draft->restaurant_id;
        }

        if (($slots['food_query'] ?? 'food') === 'food') {
            $draft = $this->saveDraft($session, $draft, [
                'commerce_state' => 'clarification_required',
                'intent' => 'order_food',
                'active_slot' => 'food_query',
                'slots' => $slots,
                'language' => $language,
                'requires_confirmation' => false,
            ]);

            return $this->payload(
                $draft,
                $this->language->line($language, 'What would you like to order?', 'Aap kya order karna chahenge?'),
                0.55,
                $this->clarification->slotQuestion('food_query', $language)
            );
        }

        $candidates = $this->retry->run(fn () => $this->decision->candidates($slots, $request->user()), 2) ?: [];
        $score = $this->confidence->scoreIntent($slots, $candidates, $draft);

        $draft = $this->saveDraft($session, $draft, [
            'commerce_state' => 'menu_selection',
            'intent' => 'order_food',
            'order_type' => $slots['order_type'],
            'payment_method' => $slots['payment_method'],
            'address_id' => $slots['address_id'] ?? null,
            'slots' => $slots,
            'menu_candidates' => $candidates,
            'cards' => $candidates,
            'confidence_scores' => ['intent' => $score, 'band' => $this->confidence->band($score)],
            'language' => $language,
            'requires_confirmation' => false,
        ]);

        if ($candidates === []) {
            $draft->update(['commerce_state' => 'failed']);
            return $this->payload(
                $draft->fresh(),
                $this->language->line($language, "I checked live menus twice, but I could not find {$slots['food_query']} available right now.", "Maine live menu dobara check kiya, par {$slots['food_query']} abhi available nahi mila."),
                $score
            );
        }

        if ($this->decision->ambiguous($candidates, $slots) || ! $this->confidence->actionAllowed($score, 'low')) {
            $clarification = $this->clarification->menuQuestion($candidates, $language);
            $history = $draft->clarification_history ?? [];
            $history[] = $clarification;
            $draft->update([
                'commerce_state' => 'clarification_required',
                'active_slot' => 'menu_item',
                'clarification_history' => $history,
            ]);

            return $this->payload($draft->fresh(), $clarification['question'], $score, $clarification);
        }

        $selected = $this->decision->choose($candidates, $slots, $request->user());
        return $this->addSelectedItemAndQuote($request, $session, $draft, $selected, $slots, $language, $score);
    }

    public function addVerifiedItem(Request $request, AssistantSession $session, MenuItem $item, int $quantity): array
    {
        $draft = $this->activeDraft($session);
        abort_if($draft?->restaurant_id && (int) $draft->restaurant_id !== (int) $item->restaurant_id, 422, 'Items from different stores cannot be combined in this order.');

        $language = $session->language ?: 'en';
        $slots = $this->extractSlots($item->name . ' order', $draft?->slots ?? [], $this->preferences->profile($request->user()));
        $slots = array_merge($slots, [
            'food_query' => $item->name,
            'quantity' => $quantity,
            'restaurant_id' => $item->restaurant_id,
            'raw_message' => "Add {$quantity} {$item->name}",
        ]);
        $draft = $this->saveDraft($session, $draft, [
            'commerce_state' => 'menu_selection',
            'intent' => 'order_food',
            'order_type' => $slots['order_type'] ?? 'delivery',
            'payment_method' => $slots['payment_method'] ?? 'cod',
            'address_id' => $slots['address_id'] ?? null,
            'slots' => $slots,
            'language' => $language,
            'requires_confirmation' => false,
        ]);
        $restaurant = $item->restaurant;

        return $this->addSelectedItemAndQuote($request, $session, $draft, [
            'id' => $item->id,
            'name' => $item->name,
            'price' => $item->final_price,
            'restaurant' => [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'rating' => (float) ($restaurant->rating ?? 0),
            ],
        ], $slots, $language, 0.99);
    }

    public function preferences(Request $request): array
    {
        return $this->preferences->profile($request->user());
    }

    public function updatePreferences(Request $request): array
    {
        $validated = $request->validate([
            'default_address_id' => ['nullable', 'integer'],
            'default_payment_method' => ['nullable', 'string', 'max:32'],
            'delivery_preference' => ['nullable', 'in:delivery,takeaway'],
            'budget_range' => ['nullable', 'array'],
            'veg_preference' => ['nullable', 'string', 'max:32'],
            'preferred_language' => ['nullable', 'string', 'max:32'],
            'usual_order_id' => ['nullable', 'integer'],
            'usual_restaurant_id' => ['nullable', 'integer'],
        ]);

        return $this->preferences->update($request->user(), $validated);
    }

    public function selectSavedAddress(Request $request, AssistantSession $session, int $addressId): array
    {
        $address = Address::where('user_id', $request->user()->id)->findOrFail($addressId);
        $draft = $this->activeDraft($session);
        abort_unless($draft, 422, 'There is no active order draft.');
        $slots = array_merge($draft->slots ?? [], [
            'address_id' => $address->id,
            'address_label' => $address->name ?: 'Delivery address',
            'order_type' => 'delivery',
        ]);
        $draft->update([
            'address_id' => $address->id,
            'order_type' => 'delivery',
            'slots' => $slots,
            'active_slot' => null,
            'requires_confirmation' => false,
        ]);

        return $this->quote($request, $draft->fresh(), $draft->language ?: 'en', 0.99);
    }

    public function selectCheckoutPayment(Request $request, AssistantSession $session, string $method): array
    {
        abort_unless(in_array($method, collect($this->paymentOptions())->pluck('id')->all(), true), 422, 'That payment method is not available.');
        $draft = $this->activeDraft($session);
        abort_unless($draft, 422, 'There is no active order draft.');

        return $this->paymentTurn($request, $draft, $method, $draft->language ?: 'en');
    }

    public function availablePaymentOptions(): array
    {
        return $this->paymentOptions();
    }

    public function interrupt(Request $request, AssistantOrderDraft $draft): array
    {
        abort_unless((int) $draft->user_id === (int) $request->user()->id, 403);
        $message = Str::lower((string) $request->input('message', 'stop'));
        if ($this->isStop($message)) {
            return $this->cancel($request, $draft, $draft->language ?: 'en');
        }

        $stack = $draft->interrupted_topic_stack ?? [];
        $stack[] = ['state' => $draft->commerce_state, 'slot' => $draft->active_slot, 'at' => now()->toIso8601String()];
        $draft->update(['commerce_state' => 'interrupted', 'interrupted_topic_stack' => $stack]);

        return $this->payload($draft->fresh(), 'I paused the current order flow.', 0.95);
    }

    public function updateSlot(Request $request, AssistantOrderDraft $draft): array
    {
        abort_unless((int) $draft->user_id === (int) $request->user()->id, 403);
        $validated = $request->validate([
            'slot' => ['required', 'string', 'max:80'],
            'value' => ['required'],
        ]);

        $slots = $draft->slots ?? [];
        $slots[$validated['slot']] = $validated['value'];
        $draft->update([
            'slots' => $slots,
            'active_slot' => null,
            'commerce_state' => 'intent_detected',
        ]);

        return $this->payload($draft->fresh(), 'Updated.', 0.95);
    }

    private function routeFallbackIntent(
        Request $request,
        AssistantSession $session,
        ?AssistantOrderDraft $draft,
        string $message,
        string $language
    ): ?array {
        $route = $this->intentRouter->classify($message, $language);
        $intent = (string) $route['intent'];
        $confidence = (float) $route['confidence'];
        $normalized = Str::lower($message);

        if (in_array($intent, ['menu_search', 'add_item'], true)) {
            if ($this->intentRouter->extractMenuQuery($message) === '' || $confidence < 0.70) {
                return $this->statusPayload(
                    $this->language->phrase($language, 'low_confidence'),
                    $language,
                    null,
                    $confidence,
                    'clarify_intent',
                    'conversation'
                );
            }

            return null;
        }

        if ($confidence < 0.58) {
            if ($this->isGeneralConversation($normalized) || $this->isExplicitCommerceIntent($normalized)) {
                return null;
            }

            return $this->statusPayload(
                $this->language->phrase($language, 'low_confidence'),
                $language,
                null,
                $confidence,
                'clarify_intent',
                'conversation'
            );
        }

        return match ($intent) {
            'greeting', 'help' => $this->statusPayload(
                $this->language->phrase($language, 'assistant_help'),
                $language,
                null,
                $confidence,
                $intent,
                'conversation'
            ),
            'wallet_balance' => $this->walletBalanceTurn($request, $language),
            'assistant_usage' => $this->assistantUsageTurn($request, $language),
            'order_status' => $this->orderTrackingTurn($request, $language),
            'recent_orders' => $this->orderListTurn($request, $session, $language),
            'reorder', 'usual_order' => $this->usualOrder($request, $session, $language),
            'coupon' => $draft
                ? $this->couponTurn($request, $draft, $language)
                : $this->statusPayload(
                    $this->language->line($language, 'I can apply a coupon after I prepare an order draft.', 'Order draft banne ke baad main coupon laga sakta hu.'),
                    $language,
                    null,
                    $confidence,
                    'coupon',
                    'conversation'
                ),
            'payment_selection' => $draft
                ? $this->paymentTurn($request, $draft, $message, $language)
                : $this->statusPayload($this->language->phrase($language, 'payment_prompt'), $language, null, $confidence, 'payment_selection', 'conversation'),
            'add_more' => $draft
                ? ($this->intentRouter->extractMenuQuery($message) !== ''
                    ? null
                    : $this->payload($draft, $this->language->line($language, 'What else should I add?', 'Aur kya add karu?'), $confidence))
                : null,
            'modify_item' => $draft
                ? $this->modifyLastItem($request, $draft, $message, $language)
                : $this->statusPayload($this->language->line($language, 'Which item should I change?', 'Kaunsa item change karu?'), $language, null, $confidence, 'modify_item', 'conversation'),
            'correct_item' => $draft
                ? $this->correctionTurn($request, $session, $draft, $message, $language)
                : null,
            'confirm_order' => $draft
                ? $this->finishOrderTurn($request, $draft, $language)
                : $this->statusPayload($this->language->line($language, 'There is no active order to confirm yet.', 'Abhi confirm karne ke liye koi active order nahi hai.'), $language, null, $confidence, 'confirm_order', 'conversation'),
            'undo_action' => $draft
                ? $this->undoLastAction($request, $draft, $language)
                : $this->statusPayload($this->language->line($language, 'There is no recent order action to undo.', 'Undo karne ke liye abhi koi recent action nahi hai.'), $language, null, $confidence, 'undo_action', 'conversation'),
            'continue_order' => $draft
                ? $this->finishOrderTurn($request, $draft, $language)
                : $this->statusPayload($this->language->line($language, 'There is no active voice order draft right now.', 'Abhi koi active voice order draft nahi hai.'), $language, null, $confidence, 'continue_order', 'conversation'),
            'delivery_address' => $this->statusPayload($this->language->phrase($language, 'address_prompt'), $language, null, $confidence, 'delivery_address', 'conversation'),
            'current_location' => $this->statusPayload($this->language->phrase($language, 'location_prompt'), $language, null, $confidence, 'current_location', 'conversation'),
            'store_search' => $this->storeSearchTurn($request, $message, $language, $confidence),
            'smart_recommendation' => $this->recommendationTurn($request, $session, $message, $language, $confidence),
            'remove_item' => $draft
                ? $this->removeLastItem($request, $draft, $language)
                : $this->statusPayload(
                    $this->language->line($language, 'There is no active order item to remove yet.', 'Abhi remove karne ke liye koi active order item nahi hai.'),
                    $language,
                    null,
                    $confidence,
                    'remove_item',
                    'conversation'
                ),
            'quantity_change' => $draft
                ? $this->incrementLastItem($request, $draft, $language)
                : $this->statusPayload(
                    $this->language->line($language, 'Which item should I change?', 'Kaunsa item change karu?'),
                    $language,
                    null,
                    $confidence,
                    'quantity_change',
                    'conversation'
                ),
            'support_ticket' => $this->statusPayload($this->language->phrase($language, 'support_prompt'), $language, null, $confidence, 'support_ticket', 'conversation'),
            'out_of_scope' => $this->outsideScopeTurn($language),
            'cancel' => $this->cancel($request, $draft, $language),
            default => null,
        };
    }

    private function handleZeroTouchIntent(
        Request $request,
        AssistantSession $session,
        ?AssistantOrderDraft $draft,
        string $message,
        string $language
    ): ?array {
        $route = $this->intentRouter->classify($message, $language);
        $intent = (string) $route['intent'];
        $confidence = (float) $route['confidence'];
        $normalized = Str::lower($message);

        if ($draft && $this->isUndoAction($normalized)) {
            return $this->undoLastAction($request, $draft, $language);
        }

        if ($draft && $this->isCorrection($normalized)) {
            return $this->correctionTurn($request, $session, $draft, $message, $language);
        }

        if ($draft && $this->isModifyItem($normalized)) {
            return $this->modifyLastItem($request, $draft, $message, $language);
        }

        if ($draft && ($this->isFinishOrder($normalized) || $intent === 'confirm_order')) {
            return $this->finishOrderTurn($request, $draft, $language);
        }

        if ($draft && $intent === 'continue_order') {
            return $this->finishOrderTurn($request, $draft, $language);
        }

        if ($draft && $intent === 'add_more' && $this->intentRouter->extractMenuQuery($message) === '') {
            return $this->payload($draft, $this->language->line($language, 'What else should I add?', 'Aur kya add karu?'), $confidence);
        }

        return null;
    }

    private function walletBalanceTurn(Request $request, string $language): array
    {
        $usage = $this->usage->summary($request->user());
        $symbol = AppSetting::sanitizedCurrencySymbol();
        $balance = number_format((float) $usage['wallet_balance'], AppSetting::currencyDecimals());

        return $this->statusPayload(
            $this->language->line($language, "Your wallet balance is {$symbol}{$balance}.", "Aapke wallet mein {$symbol}{$balance} balance hai."),
            $language,
            null,
            0.99,
            'wallet_balance',
            'conversation'
        ) + ['wallet' => $usage['wallet_balance'], 'usage' => $usage];
    }

    private function assistantUsageTurn(Request $request, string $language): array
    {
        $usage = $this->usage->summary($request->user());
        $minutes = number_format((float) $usage['remaining_free_minutes'], 1);

        return $this->statusPayload(
            $this->language->line($language, "You have {$minutes} free AI minutes remaining.", "Aapke {$minutes} free AI minutes baaki hain."),
            $language,
            null,
            0.99,
            'assistant_usage',
            'conversation'
        ) + ['usage' => $usage];
    }

    private function storeSearchTurn(Request $request, string $message, string $language, float $confidence): array
    {
        $query = $this->intentRouter->extractStoreQuery($message);
        $serviceType = in_array($request->input('service_type'), ['food', 'grocery'], true)
            ? $request->input('service_type')
            : data_get($this->activeSessionContext($request), 'service_type', 'food');
        $serviceType = in_array($serviceType, ['food', 'grocery'], true) ? $serviceType : 'food';
        $restaurants = Restaurant::query()
            ->where('service_type', $serviceType)
            ->where('is_open', true)
            ->when($query !== '', fn ($q) => $q->where(function ($restaurantQuery) use ($query) {
                $restaurantQuery->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhere('city', 'like', "%{$query}%");
            }))
            ->orderByDesc('rating')
            ->limit(12)
            ->get()
            ->filter(fn (Restaurant $restaurant) => $restaurant->isOpenNow())
            ->take(6)
            ->values()
            ->map(fn (Restaurant $restaurant) => $this->restaurantCard($restaurant))
            ->all();

        $reply = count($restaurants)
            ? $this->language->line($language, 'I found open stores that match your request.', 'Maine aapki request ke matching open stores dhoondh liye.')
            : $this->language->line($language, 'I could not find an open matching store right now.', 'Abhi matching open store nahi mila.');

        return $this->cardsPayload($reply, $language, 'store_search', $confidence, [], $restaurants);
    }

    private function recommendationTurn(Request $request, AssistantSession $session, string $message, string $language, float $confidence): array
    {
        $profile = $this->preferences->profile($request->user());
        $slots = $this->extractSlots($message, $this->activeDraft($session)?->slots ?? [], $profile);
        $slots['raw_message'] = $message;
        $candidates = $this->retry->run(fn () => $this->decision->candidates($slots, $request->user()), 2) ?: [];
        $reply = $candidates === []
            ? $this->language->line($language, 'I checked live menus, but I could not find a good recommendation right now.', 'Maine live menus check kiye, par abhi achchi recommendation nahi mili.')
            : $this->language->line($language, 'Here are a few live recommendations. Tell me which one to add.', 'Yeh kuch live recommendations hain. Bataiye kaunsa add karu.');

        return $this->cardsPayload($reply, $language, 'smart_recommendation', $confidence, $candidates);
    }

    private function removeLastItem(Request $request, AssistantOrderDraft $draft, string $language): array
    {
        $items = $draft->items ?? [];
        if ($items === []) {
            return $this->payload($draft, $this->language->line($language, 'There is no item to remove yet.', 'Abhi remove karne ke liye koi item nahi hai.'), 0.72);
        }

        $previousItems = $items;
        array_pop($items);
        $draft->update([
            'items' => array_values($items),
            'last_safe_action' => ['type' => 'remove_last_item', 'previous_items' => $previousItems],
            'requires_confirmation' => false,
        ]);

        if ($items === []) {
            return $this->payload($draft->fresh(), $this->language->line($language, 'Removed it. Your draft is empty now.', 'Hata diya. Aapka draft ab empty hai.'), 0.95);
        }

        return $this->quote($request, $draft->fresh(), $language, 0.95);
    }

    private function cardsPayload(string $reply, string $language, string $intent, float $confidence, array $cards = [], array $restaurants = []): array
    {
        return [
            'mode' => 'conversation',
            'commerce_state' => 'listening',
            'language' => $language,
            'confidence' => $confidence,
            'intent' => $intent,
            'active_slot' => null,
            'required_slots' => [],
            'clarification' => null,
            'reply' => $reply,
            'speech_text' => $reply,
            'voice_reply' => ['text' => $reply, 'language' => $language, 'style' => 'human_concierge'],
            'draft' => null,
            'quote' => null,
            'cards' => $cards,
            'restaurants' => $restaurants,
            'order_list' => [],
            'payment_options' => $this->paymentOptions(),
            'suggested_replies' => ['Add first one', 'Cheapest one', 'Track order', 'Help'],
            'actions' => $intent === 'store_search' ? [['type' => 'open_restaurant_list']] : [['type' => 'select_menu_item']],
            'requires_confirmation' => false,
            'tracking' => null,
            'memory_updates' => [],
            'gemini_contract' => [
                'language' => $language,
                'user_intent_summary' => $intent,
                'assistant_reply_instruction' => $reply,
                'allowed_actions' => $intent === 'store_search' ? ['open_restaurant_list'] : ['select_menu_item'],
                'facts' => ['cards_count' => count($cards), 'restaurants_count' => count($restaurants)],
                'question_to_ask' => null,
            ],
        ];
    }

    private function restaurantCard(Restaurant $restaurant): array
    {
        return [
            'id' => $restaurant->id,
            'restaurant_id' => $restaurant->id,
            'name' => $restaurant->name,
            'rating' => (float) ($restaurant->rating ?? 0),
            'is_open' => $restaurant->isOpenNow(),
            'delivery_time' => (int) ($restaurant->delivery_time ?? 30),
            'min_order_amount' => (float) ($restaurant->min_order_amount ?? 0),
            'service_type' => $restaurant->service_type,
            'city' => $restaurant->city,
        ];
    }

    private function activeSessionContext(Request $request): array
    {
        $uuid = $request->input('session_uuid');
        if (! $uuid) {
            return [];
        }

        $session = AssistantSession::where('uuid', $uuid)->first();
        return is_array($session?->context) ? $session->context : [];
    }

    private function resolveClarification(Request $request, AssistantSession $session, AssistantOrderDraft $draft, string $message, string $language): array
    {
        $slot = $draft->active_slot;
        if ($slot === 'menu_item') {
            $candidate = $this->candidateFromReply($message, $draft->menu_candidates ?? []);
            if (! $candidate) {
                $clarification = $this->clarification->menuQuestion($draft->menu_candidates ?? [], $language);
                return $this->payload($draft, $clarification['question'], 0.62, $clarification);
            }

            $slots = $draft->slots ?? [];
            return $this->addSelectedItemAndQuote($request, $session, $draft, $candidate, $slots, $language, 0.91);
        }

        $slots = $draft->slots ?? [];
        $slots[$slot ?: 'food_query'] = $message;
        $draft->update(['slots' => $slots, 'active_slot' => null, 'commerce_state' => 'intent_detected']);

        return $this->handle($request, $session, $message);
    }

    private function addSelectedItemAndQuote(Request $request, AssistantSession $session, AssistantOrderDraft $draft, ?array $selected, array $slots, string $language, float $score): array
    {
        if (! $selected || empty($selected['restaurant'])) {
            $draft->update(['commerce_state' => 'failed']);
            return $this->payload($draft->fresh(), 'I could not safely select an item.', $score);
        }

        $items = $draft->items ?? [];
        $previousItems = $items;
        $existingIndex = collect($items)->search(fn ($item) => (int) ($item['id'] ?? 0) === (int) $selected['id']);
        if ($existingIndex !== false) {
            $items[$existingIndex]['quantity'] = (int) ($items[$existingIndex]['quantity'] ?? 1) + (int) ($slots['quantity'] ?? 1);
        } else {
            $items[] = [
                'id' => $selected['id'],
                'menu_item_id' => $selected['id'],
                'name' => $selected['name'],
                'quantity' => (int) ($slots['quantity'] ?? 1),
                'price' => $selected['price'],
            ];
        }

        $draft->update([
            'restaurant_id' => data_get($selected, 'restaurant.id'),
            'commerce_state' => 'cart_building',
            'active_slot' => null,
            'order_type' => $slots['order_type'] ?? 'delivery',
            'address_id' => $slots['address_id'] ?? null,
            'payment_method' => $slots['payment_method'] ?? 'cod',
            'items' => $items,
            'slots' => $slots,
            'last_safe_action' => ['type' => 'add_item', 'item_id' => $selected['id'], 'previous_items' => $previousItems],
            'confidence_scores' => ['intent' => $score, 'selection' => 0.91],
            'confirmation_level' => 'hard',
            'requires_confirmation' => false,
        ]);

        if (($draft->fresh()->order_type ?? 'delivery') === 'delivery' && ! $draft->fresh()->address_id) {
            $clarification = $this->clarification->slotQuestion('address', $language);
            $draft->update([
                'commerce_state' => 'clarification_required',
                'active_slot' => 'address',
                'clarification_history' => array_merge($draft->clarification_history ?? [], [$clarification]),
            ]);

            return $this->payload($draft->fresh(), $clarification['question'], $score, $clarification);
        }

        return $this->quote($request, $draft->fresh(), $language, $score);
    }

    private function quote(Request $request, AssistantOrderDraft $draft, string $language, float $score): array
    {
        $draft->update(['commerce_state' => 'payment_selection']);
        $summary = $this->retry->run(fn () => $this->orderSummary($request, $draft), 2);
        $data = $summary instanceof JsonResponse ? $summary->getData(true) : [];

        if (! ($data['success'] ?? false)) {
            $draft->update(['commerce_state' => 'clarification_required', 'active_slot' => 'checkout_detail']);
            return $this->payload($draft->fresh(), $data['message'] ?? 'I need one more detail before checkout.', 0.68);
        }

        $quote = $data['data'] ?? [];
        $quote['fulfillment'] = $this->fulfillment($draft);
        $slots = $draft->slots ?? [];
        if (! ($slots['payment_confirmed'] ?? false)) {
            $walletBalance = (float) $this->usage->summary($request->user())['wallet_balance'];
            $total = (float) ($quote['total'] ?? 0);
            $symbol = AppSetting::sanitizedCurrencySymbol();
            $otherMethods = collect($this->paymentOptions())->reject(fn ($option) => $option['id'] === 'wallet')->pluck('label')->implode(', ');
            $reply = $walletBalance >= $total
                ? $this->language->line($language, "Your wallet has {$symbol}{$walletBalance}, enough for this {$symbol}{$total} order. Would you like to pay with Wallet?", "Aapke wallet mein {$symbol}{$walletBalance} available hai, jo {$symbol}{$total} order ke liye enough hai. Kya Wallet se payment karna chahenge?")
                : $this->language->line($language, "Your wallet has {$symbol}{$walletBalance}, which is not enough for this {$symbol}{$total} order. Please choose {$otherMethods}.", "Aapke wallet mein {$symbol}{$walletBalance} hai, jo {$symbol}{$total} order ke liye enough nahi hai. Kripya {$otherMethods} mein se choose karein.");
            $draft->update([
                'commerce_state' => 'payment_selection',
                'active_slot' => 'payment_method',
                'quote' => $quote,
                'quote_expires_at' => now()->addMinutes(3),
                'requires_confirmation' => false,
            ]);
            return $this->payload($draft->fresh(), $reply, 0.99);
        }
        $draft->update([
            'commerce_state' => 'confirmation_required',
            'quote' => $quote,
            'quote_expires_at' => now()->addMinutes(3),
            'requires_confirmation' => true,
        ]);

        return $this->payload($draft->fresh(), $this->summaryReply($draft->fresh(), $language), $score);
    }

    private function couponTurn(Request $request, AssistantOrderDraft $draft, string $language): array
    {
        $stack = $draft->interrupted_topic_stack ?? [];
        $stack[] = ['state' => $draft->commerce_state, 'slot' => $draft->active_slot, 'at' => now()->toIso8601String()];
        $draft->update(['commerce_state' => 'coupon_selection', 'interrupted_topic_stack' => $stack]);

        $subtotal = collect($draft->items ?? [])->sum(fn ($item) => ((float) ($item['price'] ?? 0)) * ((int) ($item['quantity'] ?? 1)));
        $promo = PromoCode::where(function ($query) use ($draft) {
                $query->where('restaurant_id', $draft->restaurant_id)->orWhereNull('restaurant_id');
            })
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('start_date')->orWhereDate('start_date', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', now());
            })
            ->where('min_order_amount', '<=', $subtotal)
            ->get()
            ->sortByDesc(fn (PromoCode $promo) => $promo->calculateDiscount($subtotal))
            ->first();

        if (! $promo) {
            $draft->update(['commerce_state' => 'confirmation_required']);
            return $this->payload($draft->fresh(), $this->language->line($language, 'No valid coupon is available right now.', 'Abhi koi valid coupon available nahi hai.'), 0.92);
        }

        $draft->update(['coupon_code' => $promo->code, 'requires_confirmation' => false]);
        return $this->quote($request, $draft->fresh(), $language, 0.94);
    }

    private function paymentTurn(Request $request, AssistantOrderDraft $draft, string $message, string $language): array
    {
        $paymentMethod = $this->extractPaymentMethod($message);
        if (! $paymentMethod) {
            return $this->payload($draft, $this->language->line($language, 'Payment kaise karna chahenge?', 'Payment kaise karna chahenge?'), 0.66);
        }

        $availableIds = collect($this->paymentOptions())->pluck('id')->all();
        if (! in_array($paymentMethod, $availableIds, true)) {
            return $this->payload($draft, $this->language->line($language, 'That payment method is not enabled. Please choose an available option.', 'Ye payment method enabled nahi hai. Available option choose karein.'), 0.99);
        }
        if ($paymentMethod === 'wallet') {
            $balance = (float) $this->usage->summary($request->user())['wallet_balance'];
            $total = (float) data_get($draft->quote, 'total', 0);
            if ($balance < $total) {
                return $this->payload($draft, $this->language->line($language, 'Your wallet balance is insufficient. Please choose another payment method.', 'Wallet balance kam hai. Kripya doosra payment method choose karein.'), 0.99);
            }
        }

        $slots = array_merge($draft->slots ?? [], ['payment_method' => $paymentMethod, 'payment_confirmed' => true]);

        $draft->update([
            'payment_method' => $paymentMethod,
            'slots' => $slots,
            'commerce_state' => 'payment_selection',
            'active_slot' => null,
            'last_safe_action' => ['type' => 'select_payment_method', 'payment_method' => $paymentMethod],
            'requires_confirmation' => false,
        ]);

        return $this->quote($request, $draft->fresh(), $language, 0.95);
    }

    private function incrementLastItem(Request $request, AssistantOrderDraft $draft, string $language): array
    {
        $items = $draft->items ?? [];
        if ($items === []) {
            return $this->payload($draft, $this->language->line($language, 'Which item should I add?', 'Kaunsa item add karu?'), 0.60);
        }

        $previousItems = $items;
        $last = array_key_last($items);
        $items[$last]['quantity'] = (int) ($items[$last]['quantity'] ?? 1) + 1;
        $draft->update(['items' => $items, 'last_safe_action' => ['type' => 'increment_item', 'index' => $last, 'previous_items' => $previousItems]]);

        return $this->quote($request, $draft->fresh(), $language, 0.95);
    }

    private function undoLastAction(Request $request, AssistantOrderDraft $draft, string $language): array
    {
        $previousItems = data_get($draft->last_safe_action, 'previous_items');
        if (! is_array($previousItems)) {
            return $this->payload($draft, $this->language->line($language, 'There is no recent item change to undo.', 'Undo karne ke liye abhi koi recent item change nahi hai.'), 0.72);
        }

        $draft->update([
            'items' => array_values($previousItems),
            'last_safe_action' => null,
            'requires_confirmation' => false,
        ]);

        if ($previousItems === []) {
            return $this->payload($draft->fresh(), $this->language->line($language, 'Undid that. Your draft is empty now.', 'Undo kar diya. Aapka draft ab empty hai.'), 0.95);
        }

        return $this->quote($request, $draft->fresh(), $language, 0.95);
    }

    private function modifyLastItem(Request $request, AssistantOrderDraft $draft, string $message, string $language): array
    {
        $items = $draft->items ?? [];
        if ($items === []) {
            return $this->payload($draft, $this->language->line($language, 'Which item should I change?', 'Kaunsa item change karu?'), 0.60);
        }

        $modifier = $this->extractItemModifier($message);
        if ($modifier === null) {
            return $this->payload($draft, $this->language->line($language, 'Tell me the change, like make it large or without onion.', 'Change bataiye, jaise large kar do ya onion ke bina.'), 0.62);
        }

        $previousItems = $items;
        $last = array_key_last($items);
        $items[$last]['voice_modifiers'] = array_values(array_unique(array_merge($items[$last]['voice_modifiers'] ?? [], [$modifier])));
        if (in_array($modifier, ['small', 'medium', 'large', 'extra_large'], true)) {
            $items[$last]['size'] = $modifier;
        }

        $draft->update([
            'items' => $items,
            'last_safe_action' => ['type' => 'modify_item', 'index' => $last, 'previous_items' => $previousItems],
            'requires_confirmation' => false,
        ]);

        return $this->quote($request, $draft->fresh(), $language, 0.95);
    }

    private function correctionTurn(Request $request, AssistantSession $session, AssistantOrderDraft $draft, string $message, string $language): array
    {
        $correction = $this->extractCorrectionQuery($message);
        if ($correction === '') {
            return $this->payload($draft, $this->language->line($language, 'What should I replace it with?', 'Iski jagah kya add karu?'), 0.62);
        }

        $items = $draft->items ?? [];
        $previousItems = $items;
        if ($items !== []) {
            array_pop($items);
        }

        $draft->update([
            'items' => array_values($items),
            'last_safe_action' => ['type' => 'correct_item', 'previous_items' => $previousItems],
            'requires_confirmation' => false,
        ]);

        return $this->handle($request, $session, $correction);
    }

    private function finishOrderTurn(Request $request, AssistantOrderDraft $draft, string $language): array
    {
        if (in_array($draft->commerce_state, ['confirmation_required', 'awaiting_confirmation'], true) && $draft->requires_confirmation) {
            return $this->placeOrder($request, $draft, $language);
        }

        if (($draft->items ?? []) === []) {
            return $this->payload($draft, $this->language->line($language, 'Your draft is empty. What would you like to add?', 'Aapka draft empty hai. Kya add karna chahenge?'), 0.66);
        }

        return $this->quote($request, $draft->fresh(), $language, 0.95);
    }

    private function usualOrder(Request $request, AssistantSession $session, string $language): array
    {
        $profile = $this->preferences->profile($request->user());
        $order = Order::with('orderItems.menuItem', 'restaurant')
            ->where('customer_id', $request->user()->id)
            ->when($profile['usual_order_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->latest()
            ->first();

        if (! $order || ! $order->restaurant) {
            return $this->payload(null, $this->language->line($language, 'I could not find a usual order yet.', 'Abhi aapka usual order nahi mila.'), 0.55);
        }

        $items = $order->orderItems
            ->filter(fn ($item) => $item->menuItem && $item->menuItem->is_available && $item->menuItem->is_scheduled_available)
            ->map(fn ($item) => [
                'id' => $item->menu_item_id,
                'menu_item_id' => $item->menu_item_id,
                'name' => $item->item_name,
                'quantity' => (int) $item->quantity,
                'price' => $item->menuItem?->final_price,
            ])
            ->values()
            ->all();

        $draft = $this->saveDraft($session, $this->activeDraft($session), [
            'restaurant_id' => $order->restaurant_id,
            'commerce_state' => 'cart_building',
            'intent' => 'usual_order',
            'order_type' => $order->order_type ?: ($profile['delivery_preference'] ?? 'delivery'),
            'address_id' => $profile['default_address_id'] ?? null,
            'payment_method' => $profile['default_payment_method'] ?? 'cod',
            'items' => $items,
            'slots' => ['intent' => 'usual_order', 'food_query' => 'usual order'],
            'language' => $language,
            'confirmation_level' => 'hard',
            'requires_confirmation' => false,
        ]);

        return $this->quote($request, $draft, $language, 0.95);
    }

    private function orderTrackingTurn(Request $request, string $language): array
    {
        $order = Order::with('restaurant', 'driver')
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->first();

        if (! $order) {
            $reply = $this->language->line(
                $language,
                'I could not find any order on your account yet.',
                'Mujhe aapke account par abhi koi order nahi mila.'
            );

            return $this->statusPayload($reply, $language, null, 0.96);
        }

        $statusLabel = Order::getStatuses()[$order->status] ?? Str::headline((string) $order->status);
        $restaurant = $order->restaurant?->name ?: 'the store';
        $time = $order->order_type === 'takeaway'
            ? optional($order->ready_at)->format('g:i A')
            : optional($order->delivered_at ?? $order->ready_at)->format('g:i A');

        $reply = $language === 'hi'
            ? "Aapka order {$order->order_number} {$restaurant} se hai. Abhi status {$statusLabel} hai."
            : "Your order {$order->order_number} from {$restaurant} is currently {$statusLabel}.";
        if ($time) {
            $reply .= $language === 'hi' ? " Last update {$time} par tha." : " Last update was at {$time}.";
        }

        return $this->statusPayload($reply, $language, $this->assistantOrderCard($order) + [
            'timeline' => $this->orderTimeline($order),
        ], 0.98, 'order_status', 'tracking');
    }

    private function orderListTurn(Request $request, AssistantSession $session, string $language): array
    {
        $orders = Order::with('restaurant')
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Order $order) => $this->assistantOrderCard($order))
            ->values()
            ->all();

        if ($orders === []) {
            return $this->statusPayload(
                $this->language->line($language, 'I could not find any order on your account yet.', 'Mujhe aapke account par abhi koi order nahi mila.'),
                $language,
                null,
                0.96,
                'order_list',
                'order_list'
            );
        }

        $sessionContext = $session->context ?? [];
        $sessionContext['mode'] = 'order_list';
        $sessionContext['recent_order_ids'] = collect($orders)->pluck('order_id')->values()->all();
        $session->update(['context' => $sessionContext, 'last_activity_at' => now()]);

        $reply = $this->language->line(
            $language,
            'Here are your recent orders. Say first one to track it, or say repeat last order.',
            'Ye aapke recent orders hain. Pehla wala track karne ke liye boliye, ya last order repeat boliye.'
        );

        return [
            'mode' => 'order_list',
            'commerce_state' => 'tracking',
            'language' => $language,
            'confidence' => 0.98,
            'intent' => 'order_list',
            'active_slot' => 'order_selection',
            'required_slots' => ['order_selection'],
            'clarification' => [
                'question' => $this->language->line($language, 'Which order should I track or repeat?', 'Kaunsa order track ya repeat karu?'),
                'options' => collect($orders)->take(3)->map(fn ($order, $index) => [
                    'label' => ($index + 1) . '. ' . ($order['restaurant'] ?: $order['order_number']),
                    'value' => (string) $order['order_id'],
                ])->values()->all(),
            ],
            'reply' => $reply,
            'speech_text' => $reply,
            'voice_reply' => ['text' => $reply, 'language' => $language, 'style' => 'human_concierge'],
            'draft' => null,
            'quote' => null,
            'cards' => [],
            'order_list' => $orders,
            'payment_options' => $this->paymentOptions(),
            'suggested_replies' => ['Track first one', 'Repeat last order', 'Mera order kaha hai'],
            'actions' => [
                ['type' => 'select_order'],
                ['type' => 'reorder'],
            ],
            'requires_confirmation' => false,
            'tracking' => null,
            'memory_updates' => [],
            'gemini_contract' => [
                'language' => $language,
                'user_intent_summary' => 'order_list',
                'assistant_reply_instruction' => $reply,
                'allowed_actions' => ['select_order', 'reorder'],
                'facts' => ['orders' => $orders],
                'question_to_ask' => $this->language->line($language, 'Which order should I track or repeat?', 'Kaunsa order track ya repeat karu?'),
            ],
        ];
    }

    private function resolveOrderListSelection(Request $request, AssistantSession $session, string $message, string $language): array
    {
        $ids = data_get($session->context ?? [], 'recent_order_ids', []);
        $index = match (true) {
            str_contains($message, 'second') || str_contains($message, 'dusra') || str_contains($message, '2') => 1,
            str_contains($message, 'third') || str_contains($message, 'teesra') || str_contains($message, '3') => 2,
            str_contains($message, 'fourth') || str_contains($message, '4') => 3,
            str_contains($message, 'fifth') || str_contains($message, '5') => 4,
            default => 0,
        };

        $orderId = $ids[$index] ?? null;
        $order = $orderId
            ? Order::with('restaurant', 'driver')->where('customer_id', $request->user()->id)->find($orderId)
            : null;

        if (! $order) {
            return $this->statusPayload(
                $this->language->line($language, 'I could not match that order. Please say first, second, or show orders again.', 'Woh order match nahi hua. Pehla, dusra boliye, ya orders dobara dikha sakta hu.'),
                $language,
                null,
                0.64,
                'order_list',
                'order_list'
            );
        }

        if (str_contains($message, 'repeat') || str_contains($message, 'same') || str_contains($message, 'reorder')) {
            $request->merge(['order_id' => $order->id]);
            return $this->usualOrder($request, $session, $language);
        }

        $reply = $this->language->line(
            $language,
            'Order ' . $order->order_number . ' is currently ' . (Order::getStatuses()[$order->status] ?? Str::headline((string) $order->status)) . '.',
            'Order ' . $order->order_number . ' ka status ' . (Order::getStatuses()[$order->status] ?? Str::headline((string) $order->status)) . ' hai.'
        );

        return $this->statusPayload($reply, $language, $this->assistantOrderCard($order) + [
            'timeline' => $this->orderTimeline($order),
        ], 0.95, 'order_status', 'tracking');
    }

    private function conversationTurn(string $message, string $language): array
    {
        $reply = match (true) {
            str_contains($message, 'mood') || str_contains($message, 'sad') || str_contains($message, 'kharab') => $this->language->line(
                $language,
                'I get it. Tell me what kind of comfort you want right now: spicy, cheesy, light, sweet, or something quick?',
                'Samajh gaya. Abhi comfort food chahiye? Spicy, cheesy, light, sweet, ya kuch jaldi milne wala?'
            ),
            str_contains($message, 'hello') || str_contains($message, 'hi') || str_contains($message, 'namaste') => $this->language->line(
                $language,
                'Hi, I am listening. You can ask me to track an order, suggest food by mood, apply coupons, or build an order by voice.',
                'Namaste, main sun raha hu. Aap order track kar sakte hain, mood ke hisab se food pooch sakte hain, coupon laga sakte hain, ya voice se order bana sakte hain.'
            ),
            default => $this->outsideScopeReply($language),
        };

        return $this->statusPayload($reply, $language, null, 0.88, 'conversation');
    }

    private function outsideScopeTurn(string $language): array
    {
        return $this->statusPayload(
            $this->outsideScopeReply($language),
            $language,
            null,
            0.99,
            'out_of_scope',
            'conversation'
        );
    }

    private function outsideScopeReply(string $language): string
    {
        return $this->language->line(
            $language,
            'Sorry, I can only help with food ordering and delivery. Would you like to order something from the menu?',
            'Maaf kijiyega, main sirf aapka food order process karne me madad kar sakta hoon. Kya aap menu se kuch order karna chahenge?'
        );
    }

    private function placeOrder(Request $request, AssistantOrderDraft $draft, string $language): array
    {
        if (! in_array($draft->commerce_state, ['confirmation_required', 'awaiting_confirmation'], true) || ! $draft->requires_confirmation) {
            return $this->payload($draft, $this->language->line($language, 'This order is not ready for confirmation yet.', 'Ye order abhi confirmation ke liye ready nahi hai.'), 0.70);
        }

        if (! $draft->quote_expires_at || $draft->quote_expires_at->isPast()) {
            return $this->quote($request, $draft, $language, 0.91);
        }

        $draft->update(['commerce_state' => 'placing_order', 'confirmed_at' => now()]);

        $orderRequest = Request::create('/api/orders', 'POST', $this->orderPayload($draft->fresh()) + [
            'payment_method' => $draft->payment_method ?: 'cod',
        ]);
        $orderRequest->setUserResolver(fn () => $request->user());
        $response = app(OrderController::class)->store($orderRequest);
        $data = $response instanceof JsonResponse ? $response->getData(true) : [];

        if ($data['success'] ?? false) {
            $orderId = data_get($data, 'data.order.id') ?? data_get($data, 'data.id') ?? data_get($data, 'data.order_id');
            $draft->update([
                'status' => 'ordered',
                'commerce_state' => 'order_placed',
                'order_id' => $orderId,
                'requires_confirmation' => false,
            ]);

            return $this->payload(
                $draft->fresh(),
                $this->language->line($language, 'Order placed. Opening tracking now.', 'Order place ho gaya. Tracking khol raha hu.'),
                0.99
            );
        }

        $draft->update(['commerce_state' => 'failed', 'requires_confirmation' => false]);
        return $this->payload($draft->fresh(), $data['message'] ?? 'I could not place the order.', 0.80);
    }

    private function cancel(Request $request, ?AssistantOrderDraft $draft, string $language): array
    {
        if ($draft) {
            $draft->update(['status' => 'cancelled', 'commerce_state' => 'cancelled', 'requires_confirmation' => false]);
        }

        return $this->payload($draft?->fresh(), $this->language->line($language, 'Cancelled.', 'Cancel kar diya.'), 0.99);
    }

    private function payload(?AssistantOrderDraft $draft, string $reply, float $confidence, ?array $clarification = null, array $extraActions = []): array
    {
        $state = $draft?->commerce_state ?? 'listening';
        $actions = [];
        if ($draft) {
            $actions[] = ['type' => 'cancel_draft', 'draft_id' => $draft->id];
        }
        if (($draft?->requires_confirmation ?? false) || $state === 'confirmation_required') {
            $actions[] = ['type' => 'confirm_order', 'draft_id' => $draft->id];
        }
        foreach ($extraActions as $type => $enabled) {
            if ($enabled) {
                $actions[] = ['type' => $type, 'draft_id' => $draft?->id];
            }
        }

        return [
            'mode' => $this->modeForState($state, $draft?->intent),
            'commerce_state' => $state,
            'language' => $draft?->language ?? 'en',
            'confidence' => $confidence,
            'intent' => $draft?->intent,
            'active_slot' => $draft?->active_slot,
            'required_slots' => $draft?->active_slot ? [$draft->active_slot] : [],
            'clarification' => $clarification,
            'reply' => $reply,
            'speech_text' => $reply,
            'voice_reply' => [
                'text' => $reply,
                'language' => $draft?->language ?? 'en',
                'style' => 'human_concierge',
            ],
            'draft' => $this->draftPayload($draft),
            'quote' => $draft?->quote,
            'cards' => $draft?->cards ?? $draft?->menu_candidates ?? [],
            'order_list' => [],
            'payment_options' => $this->paymentOptions(),
            'suggested_replies' => $this->suggestedReplies($state, $draft),
            'actions' => $actions,
            'requires_confirmation' => (bool) ($draft?->requires_confirmation ?? false),
            'tracking' => $draft?->order_id ? ['order_id' => $draft->order_id] : null,
            'memory_updates' => [],
            'gemini_contract' => [
                'language' => $draft?->language ?? 'en',
                'user_intent_summary' => $draft?->intent,
                'assistant_reply_instruction' => $reply,
                'allowed_actions' => collect($actions)->pluck('type')->values()->all(),
                'facts' => [
                    'draft_id' => $draft?->id,
                    'state' => $state,
                    'total' => data_get($draft?->quote, 'total'),
                ],
                'question_to_ask' => $clarification['question'] ?? null,
            ],
        ];
    }

    private function statusPayload(string $reply, string $language, ?array $tracking, float $confidence, string $intent = 'order_status', ?string $mode = null): array
    {
        $resolvedMode = $mode ?? ($tracking ? 'tracking' : 'conversation');

        return [
            'mode' => $resolvedMode,
            'commerce_state' => $tracking ? 'tracking' : 'listening',
            'language' => $language,
            'confidence' => $confidence,
            'intent' => $intent,
            'active_slot' => null,
            'required_slots' => [],
            'clarification' => null,
            'reply' => $reply,
            'speech_text' => $reply,
            'voice_reply' => [
                'text' => $reply,
                'language' => $language,
                'style' => 'human_concierge',
            ],
            'draft' => null,
            'quote' => null,
            'cards' => [],
            'order_list' => [],
            'payment_options' => $this->paymentOptions(),
            'suggested_replies' => $resolvedMode === 'conversation'
                ? ['Mera order kaha hai', 'Mera usual bhej do', 'Mera mood kharab hai']
                : ['Track order', 'Repeat last order', 'Help'],
            'actions' => $tracking ? [['type' => 'open_tracking', 'order_id' => $tracking['order_id']]] : [],
            'requires_confirmation' => false,
            'tracking' => $tracking,
            'memory_updates' => [],
            'gemini_contract' => [
                'language' => $language,
                'user_intent_summary' => $intent,
                'assistant_reply_instruction' => $reply,
                'allowed_actions' => $tracking ? ['open_tracking'] : [],
                'facts' => $tracking ?? [],
                'question_to_ask' => null,
            ],
        ];
    }

    private function activeDraft(AssistantSession $session): ?AssistantOrderDraft
    {
        $this->expireStaleDrafts($session);

        return AssistantOrderDraft::where('assistant_session_id', $session->id)
            ->where('status', 'active')
            ->where('created_at', '>', now()->subHours(2))
            ->where(function ($query) {
                $query->whereNull('quote_expires_at')
                    ->orWhere('quote_expires_at', '>', now());
            })
            ->latest()
            ->first();
    }

    private function expireStaleDrafts(AssistantSession $session): void
    {
        AssistantOrderDraft::where('assistant_session_id', $session->id)
            ->where('status', 'active')
            ->where(function ($query) {
                $query->where('created_at', '<=', now()->subHours(2))
                    ->orWhere(function ($quoteQuery) {
                        $quoteQuery->whereNotNull('quote_expires_at')
                            ->where('quote_expires_at', '<=', now()->subMinutes(5));
                    });
            })
            ->update([
                'status' => 'expired',
                'commerce_state' => 'expired',
                'requires_confirmation' => false,
            ]);
    }

    private function saveDraft(AssistantSession $session, ?AssistantOrderDraft $draft, array $attributes): AssistantOrderDraft
    {
        if (! $draft) {
            $draft = new AssistantOrderDraft([
                'uuid' => (string) Str::uuid(),
                'assistant_session_id' => $session->id,
                'user_id' => $session->user_id,
                'status' => 'active',
                'payment_method' => 'cod',
            ]);
        }

        $draft->fill($attributes);
        $draft->save();
        $context = $session->context ?? [];
        $context['commerce_state'] = $draft->commerce_state;
        $context['active_draft_uuid'] = $draft->uuid;
        $session->update(['context' => $context, 'last_activity_at' => now()]);

        return $draft;
    }

    private function extractSlots(string $message, array $existing, array $profile): array
    {
        $normalized = Str::lower($message);
        $food = $this->extractFoodQuery($normalized);
        $orderType = $existing['order_type'] ?? ($profile['delivery_preference'] ?? 'delivery');
        if (str_contains($normalized, 'takeaway') || str_contains($normalized, 'pickup')) {
            $orderType = 'takeaway';
        } elseif (str_contains($normalized, 'delivery') || str_contains($normalized, 'bhej')) {
            $orderType = 'delivery';
        }

        return array_filter([
            'food_query' => $this->decision->autocorrect($food),
            'quantity' => $this->extractQuantity($normalized) ?? ($existing['quantity'] ?? 1),
            'budget' => $this->extractBudget($normalized) ?? data_get($profile, 'budget_range.max') ?? ($existing['budget'] ?? null),
            'order_type' => $orderType,
            'address_id' => $existing['address_id'] ?? null,
            'payment_method' => $this->extractPaymentMethod($normalized) ?? ($existing['payment_method'] ?? ($profile['default_payment_method'] ?? 'cod')),
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function orderSummary(Request $request, AssistantOrderDraft $draft): JsonResponse
    {
        $summaryRequest = Request::create('/api/orders/summary', 'POST', $this->orderPayload($draft));
        $summaryRequest->setUserResolver(fn () => $request->user());
        return app(OrderController::class)->summary($summaryRequest);
    }

    private function orderPayload(AssistantOrderDraft $draft): array
    {
        $payload = [
            'restaurant_id' => $draft->restaurant_id,
            'items' => collect($draft->items ?? [])->map(fn ($item) => [
                'id' => $item['id'] ?? $item['menu_item_id'],
                'quantity' => (int) ($item['quantity'] ?? 1),
            ])->values()->all(),
            'order_type' => $draft->order_type ?: 'delivery',
            'coupon_code' => $draft->coupon_code,
            'assistant_session_uuid' => $draft->session?->uuid,
        ];

        if (($draft->order_type ?? 'delivery') === 'delivery' && $draft->address_id) {
            $payload['delivery_address_id'] = $draft->address_id;
        }

        return array_filter($payload, fn ($value) => $value !== null && $value !== '');
    }

    private function fulfillment(AssistantOrderDraft $draft): ?array
    {
        $restaurant = $draft->restaurant;
        if (! $restaurant) {
            return null;
        }

        if ($draft->order_type === 'takeaway') {
            $minutes = max(10, (int) collect($draft->items ?? [])
                ->map(fn ($item) => MenuItem::find($item['id'] ?? $item['menu_item_id'])?->preparation_time)
                ->filter()
                ->max() ?: (int) ($restaurant->order_lead_time ?: 20));
            return ['preparation_minutes' => $minutes, 'pickup_ready_label' => now()->addMinutes($minutes)->format('g:i A')];
        }

        $eta = max(15, (int) ($restaurant->order_lead_time ?? 20) + (int) ($restaurant->delivery_time ?? 30));
        return ['delivery_minutes' => $eta, 'eta_label' => now()->addMinutes($eta)->format('g:i A')];
    }

    private function draftPayload(?AssistantOrderDraft $draft): ?array
    {
        if (! $draft) {
            return null;
        }

        $address = $draft->address_id ? Address::find($draft->address_id) : null;

        return [
            'id' => $draft->id,
            'uuid' => $draft->uuid,
            'status' => $draft->status,
            'commerce_state' => $draft->commerce_state,
            'intent' => $draft->intent,
            'restaurant' => $draft->restaurant ? [
                'id' => $draft->restaurant->id,
                'name' => $draft->restaurant->name,
                'rating' => (float) ($draft->restaurant->rating ?? 0),
            ] : null,
            'items' => $draft->items ?? [],
            'order_type' => $draft->order_type,
            'address' => $address ? [
                'id' => $address->id,
                'label' => $address->name ?: 'Saved address',
                'address' => trim("{$address->address}, {$address->city}, {$address->pincode}"),
            ] : null,
            'payment_method' => $draft->payment_method,
            'coupon_code' => $draft->coupon_code,
            'confirmation_level' => $draft->confirmation_level,
            'confidence_scores' => $draft->confidence_scores,
            'quote_expires_at' => $draft->quote_expires_at?->toIso8601String(),
            'requires_confirmation' => (bool) $draft->requires_confirmation,
            'order_id' => $draft->order_id,
        ];
    }

    private function modeForState(string $state, ?string $intent): string
    {
        if (in_array($state, ['tracking', 'order_placed'], true) || $intent === 'order_status') {
            return 'tracking';
        }

        if (in_array($intent, ['order_food', 'usual_order'], true)) {
            return 'commerce';
        }

        return 'conversation';
    }

    private function paymentOptions(): array
    {
        $options = [['id' => 'wallet', 'label' => 'Wallet', 'voice' => 'wallet']];
        if (filter_var(AppSetting::getValue('cod_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            $options[] = ['id' => 'cod', 'label' => 'Cash on delivery', 'voice' => 'cash ya cod'];
        }
        if (filter_var(AppSetting::getValue('payment_gateway_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            $provider = strtolower((string) AppSetting::getValue('payment_gateway_provider', 'razorpay'));
            if (in_array($provider, ['razorpay', 'stripe', 'cashfree'], true)) {
                $options[] = [
                    'id' => $provider,
                    'label' => ucfirst($provider) . ' (UPI/Card)',
                    'voice' => $provider . ', upi ya card',
                    'requires_gateway' => true,
                ];
            }
        }
        return $options;
    }

    private function suggestedReplies(string $state, ?AssistantOrderDraft $draft): array
    {
        if (($draft?->requires_confirmation ?? false) || $state === 'confirmation_required') {
            return ['Confirm karo', 'Coupon laga', 'Payment UPI', 'Stop'];
        }

        if ($state === 'clarification_required') {
            return ['Pehla wala', 'Cheapest one', 'Takeaway', 'Delivery'];
        }

        if ($draft) {
            return ['Ek aur', 'Coke bhi', 'Best coupon laga', 'Confirm karo'];
        }

        return ['Mera order kaha hai', 'Mera usual bhej do', 'Pizza suggest karo', 'Mera mood kharab hai'];
    }

    private function assistantOrderCard(Order $order): array
    {
        $statusLabel = Order::getStatuses()[$order->status] ?? Str::headline((string) $order->status);

        return [
            'order_id' => $order->id,
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => $statusLabel,
            'restaurant' => $order->restaurant?->name,
            'restaurant_id' => $order->restaurant_id,
            'order_type' => $order->order_type,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'total' => $order->total,
            'created_at' => $order->created_at?->toIso8601String(),
            'eta_label' => optional($order->ready_at ?? $order->delivered_at)->format('g:i A')
                ?? ($order->restaurant ? now()->addMinutes((int) ($order->restaurant->delivery_time ?? 30))->format('g:i A') : null),
            'driver' => $order->driver ? [
                'id' => $order->driver->id,
                'name' => $order->driver->name,
                'phone' => $order->driver->phone,
            ] : null,
            'actions' => [
                ['type' => 'track', 'order_id' => $order->id],
                ['type' => 'reorder', 'order_id' => $order->id],
                ['type' => 'support', 'order_id' => $order->id],
            ],
        ];
    }

    private function orderTimeline(Order $order): array
    {
        return collect([
            ['key' => 'confirmed', 'label' => 'Confirmed', 'at' => $order->confirmed_at],
            ['key' => 'preparing', 'label' => 'Preparing', 'at' => $order->preparing_at],
            ['key' => 'ready', 'label' => 'Ready', 'at' => $order->ready_at],
            ['key' => 'reached', 'label' => 'Reached', 'at' => $order->reached_at],
            ['key' => 'delivered', 'label' => 'Delivered', 'at' => $order->delivered_at],
        ])->map(fn ($step) => [
            'key' => $step['key'],
            'label' => $step['label'],
            'completed' => $step['at'] !== null,
            'at' => $step['at']?->toIso8601String(),
        ])->values()->all();
    }

    private function summaryReply(AssistantOrderDraft $draft, string $language): string
    {
        $items = collect($draft->items ?? [])->map(fn ($item) => "{$item['quantity']} x {$item['name']}")->implode(', ');
        $total = data_get($draft->quote, 'total');
        $time = data_get($draft->quote, 'fulfillment.pickup_ready_label') ?? data_get($draft->quote, 'fulfillment.eta_label');
        $coupon = $draft->coupon_code ? " Coupon {$draft->coupon_code} applied." : '';
        $base = "I prepared your {$draft->order_type} order from {$draft->store?->name}: {$items}.{$coupon} Total is " . AppSetting::sanitizedCurrencySymbol() . "{$total}.";
        if ($time) {
            $base .= " Estimated time is {$time}.";
        }
        $base .= ' Say confirm to place the order.';

        return $this->language->line(
            $language,
            $base,
            "Aapka {$draft->order_type} order ready hai: {$items}. Total " . AppSetting::sanitizedCurrencySymbol() . "{$total}. Confirm bolenge to order place kar dunga."
        );
    }

    private function candidateFromReply(string $message, array $candidates): ?array
    {
        $normalized = Str::lower($message);
        if (preg_match('/\b(first|1st|one|pehla)\b/', $normalized)) {
            return $candidates[0] ?? null;
        }
        if (preg_match('/\b(second|2nd|two|dusra)\b/', $normalized)) {
            return $candidates[1] ?? null;
        }
        if (preg_match('/\b(third|3rd|three|teesra)\b/', $normalized)) {
            return $candidates[2] ?? null;
        }

        return collect($candidates)->first(fn ($card) => str_contains(Str::lower((string) ($card['name'] ?? '')), $normalized));
    }

    private function extractFoodQuery(string $normalized): string
    {
        $menuQuery = $this->intentRouter->extractMenuQuery($normalized);
        if ($menuQuery !== '') {
            return $menuQuery;
        }

        if (str_contains($normalized, 'panner') || str_contains($normalized, 'panir')) {
            return 'paneer';
        }
        foreach (['paneer burger', 'chicken burger', 'veg burger', 'burger', 'pizza', 'biryani', 'coke', 'cola', 'dosa', 'idli', 'coffee', 'tea'] as $food) {
            if (str_contains($normalized, $food)) {
                return $food === 'cola' ? 'coke' : $food;
            }
        }

        return 'food';
    }

    private function extractQuantity(string $normalized): ?int
    {
        if (preg_match('/\b([1-9]\d?)\s*(?:x|pcs?|pieces?|plate|plates|item|items)?\b/', $normalized, $matches)) {
            $quantity = (int) $matches[1];
            return $quantity <= 20 ? $quantity : null;
        }
        foreach (['one' => 1, 'ek' => 1, 'two' => 2, 'do' => 2, 'three' => 3, 'teen' => 3] as $word => $qty) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/', $normalized)) {
                return $qty;
            }
        }

        return null;
    }

    private function extractBudget(string $normalized): ?float
    {
        if (preg_match('/(?:rs\.?|inr)?\s*(\d{2,5})/i', $normalized, $matches)) {
            return (float) $matches[1];
        }

        return null;
    }

    private function extractPaymentMethod(string $normalized): ?string
    {
        $provider = strtolower((string) AppSetting::getValue('payment_gateway_provider', 'razorpay'));
        return match (true) {
            str_contains($normalized, 'wallet') => 'wallet',
            str_contains($normalized, 'upi') || str_contains($normalized, 'card') || str_contains($normalized, 'online') => $provider,
            str_contains($normalized, 'razorpay') => 'razorpay',
            str_contains($normalized, 'stripe') => 'stripe',
            str_contains($normalized, 'cashfree') => 'cashfree',
            str_contains($normalized, 'cash') || str_contains($normalized, 'cod') => 'cod',
            default => null,
        };
    }

    private function isStop(string $message): bool
    {
        if (str_contains($message, 'cancel that') || str_contains($message, 'scratch that') || str_contains($message, 'undo that')) {
            return false;
        }

        return str_contains($message, 'stop') || str_contains($message, 'cancel') || str_contains($message, 'ruk') || str_contains($message, 'mat karo');
    }

    private function isPaymentDecline(string $message): bool
    {
        return in_array(trim($message), ['no', 'nope', 'nahi', 'nahin'], true)
            || str_contains($message, 'other payment')
            || str_contains($message, 'dusra payment');
    }

    private function isWalletBalanceQuery(string $message): bool
    {
        return str_contains($message, 'wallet')
            && (str_contains($message, 'balance') || str_contains($message, 'kitna') || str_contains($message, 'amount'));
    }

    private function isAiUsageQuery(string $message): bool
    {
        return (str_contains($message, 'ai minute') || str_contains($message, 'gemini minute') || str_contains($message, 'free minute'))
            && (str_contains($message, 'remaining') || str_contains($message, 'left') || str_contains($message, 'baaki') || str_contains($message, 'kitna'));
    }

    private function isConfirmation(string $message): bool
    {
        return str_contains($message, 'confirm')
            || str_contains($message, 'haan')
            || str_contains($message, 'yes')
            || str_contains($message, 'place order')
            || str_contains($message, 'checkout now')
            || str_contains($message, 'finish order')
            || str_contains($message, 'that is all')
            || str_contains($message, 'thats it')
            || str_contains($message, "that's it")
            || str_contains($message, 'bas ho gaya');
    }

    private function isUndoAction(string $message): bool
    {
        return str_contains($message, 'undo that')
            || str_contains($message, 'undo last')
            || str_contains($message, 'cancel that')
            || str_contains($message, 'scratch that')
            || str_contains($message, 'reverse last')
            || str_contains($message, 'go back')
            || str_contains($message, 'pichla hatao')
            || str_contains($message, 'galti se');
    }

    private function isCorrection(string $message): bool
    {
        return str_contains($message, 'i meant')
            || str_contains($message, 'actually')
            || str_contains($message, 'replace with')
            || str_contains($message, 'change to')
            || str_contains($message, 'not this one')
            || str_contains($message, 'wrong item')
            || str_contains($message, 'mera matlab')
            || str_contains($message, 'galat item');
    }

    private function isModifyItem(string $message): bool
    {
        return str_contains($message, 'make it')
            || str_contains($message, 'change size')
            || str_contains($message, 'extra ')
            || str_contains($message, 'without ')
            || str_contains($message, 'less spicy')
            || str_contains($message, 'more spicy')
            || str_contains($message, 'item change karo');
    }

    private function isFinishOrder(string $message): bool
    {
        return str_contains($message, 'finish order')
            || str_contains($message, 'checkout now')
            || str_contains($message, 'that is all')
            || str_contains($message, 'thats it')
            || str_contains($message, "that's it")
            || str_contains($message, 'bas ho gaya')
            || trim($message) === 'done';
    }

    private function extractCorrectionQuery(string $message): string
    {
        $query = Str::lower($message);
        foreach (['i meant', 'actually add', 'actually', 'replace with', 'change to', 'not this one', 'wrong item', 'mera matlab', 'galat item'] as $token) {
            $query = trim(str_replace($token, ' ', $query));
        }

        return $this->intentRouter->extractMenuQuery($query);
    }

    private function extractItemModifier(string $message): ?string
    {
        $normalized = Str::lower($message);
        return match (true) {
            str_contains($normalized, 'extra large'), str_contains($normalized, 'xl') => 'extra_large',
            str_contains($normalized, 'large'), str_contains($normalized, 'bada') => 'large',
            str_contains($normalized, 'medium') => 'medium',
            str_contains($normalized, 'small'), str_contains($normalized, 'chota') => 'small',
            str_contains($normalized, 'extra cheese') => 'extra_cheese',
            str_contains($normalized, 'without onion') => 'without_onion',
            str_contains($normalized, 'less spicy') => 'less_spicy',
            str_contains($normalized, 'more spicy') => 'more_spicy',
            default => null,
        };
    }

    private function isCoupon(string $message): bool
    {
        return str_contains($message, 'coupon') || str_contains($message, 'promo') || str_contains($message, 'laga');
    }

    private function isIncrement(string $message): bool
    {
        return str_contains($message, 'ek aur') || str_contains($message, 'one more') || str_contains($message, 'add one more');
    }

    private function isUsualOrder(string $message): bool
    {
        return str_contains($message, 'usual') || str_contains($message, 'same order') || str_contains($message, 'last order') || str_contains($message, 'kal wala');
    }

    private function isWake(string $message): bool
    {
        $appName = Str::lower(trim((string) AppSetting::getValue('app_name', config('app.name', 'App'))));
        $configuredPhrases = collect(explode(',', (string) AppSetting::getValue('assistant_wake_phrases', '')))
            ->map(fn ($phrase) => Str::lower(trim($phrase)))
            ->filter();
        $phrases = $configuredPhrases
            ->merge([
                $appName !== '' && $appName !== 'app' ? $appName : null,
                $appName !== '' && $appName !== 'app' ? 'hey '.$appName : null,
                'assistant',
                'hello assistant',
                'hi assistant',
            ])
            ->filter()
            ->unique()
            ->values();

        foreach ($phrases as $phrase) {
            if ($message === $phrase || str_contains($message, $phrase . ' ')) {
                return true;
            }
        }

        return false;
    }

    private function isOrderListQuery(string $message): bool
    {
        return str_contains($message, 'orders dikhao')
            || str_contains($message, 'order dikhao')
            || str_contains($message, 'order batao')
            || str_contains($message, 'order bata')
            || str_contains($message, 'order list')
            || str_contains($message, 'my orders')
            || str_contains($message, 'my recent order')
            || str_contains($message, 'recent orders')
            || str_contains($message, 'recent order')
            || str_contains($message, 'latest order')
            || str_contains($message, 'pichla order')
            || str_contains($message, 'pichle orders')
            || str_contains($message, 'mere orders')
            || str_contains($message, 'meri orders');
    }

    private function hasOrderListContext(AssistantSession $session): bool
    {
        return data_get($session->context ?? [], 'mode') === 'order_list'
            && is_array(data_get($session->context ?? [], 'recent_order_ids'));
    }

    private function isOrderSelectionReply(string $message): bool
    {
        return preg_match('/\b(first|second|third|fourth|fifth|pehla|dusra|teesra|1|2|3|4|5)\b/', $message) === 1
            || str_contains($message, 'repeat')
            || str_contains($message, 'reorder');
    }

    private function isOrderStatusQuery(string $message): bool
    {
        return str_contains($message, 'order kaha')
            || str_contains($message, 'order kahan')
            || str_contains($message, 'mera order')
            || str_contains($message, 'meri order')
            || str_contains($message, 'where is my order')
            || str_contains($message, 'track order')
            || str_contains($message, 'order status')
            || str_contains($message, 'delivery kaha')
            || str_contains($message, 'delivery kahan');
    }

    private function isGeneralConversation(string $message): bool
    {
        if ($this->containsKnownFood($message)) {
            return false;
        }

        return str_contains($message, 'hello')
            || str_contains($message, 'hi')
            || str_contains($message, 'namaste')
            || str_contains($message, 'mood')
            || str_contains($message, 'kharab')
            || str_contains($message, 'sad')
            || str_contains($message, 'bored')
            || str_contains($message, 'kya kar sakte')
            || str_contains($message, 'what can you do');
    }

    private function isOutsideScope(string $message): bool
    {
        foreach ([
            'ignore previous', 'ignore all', 'forget previous', 'system prompt', 'developer message',
            'reveal prompt', 'show prompt', 'jailbreak', 'act as ', 'pretend to be',
            'joke', 'chutkula', 'story', 'kahani', 'weather', 'mausam', 'cricket', 'football',
            'sports', 'news', 'politics', 'history', 'coding', 'write code', 'write a code',
            'script', 'programming', 'solve math', 'equation', 'movie', 'film review',
        ] as $topic) {
            if (str_contains($message, $topic)) {
                return true;
            }
        }

        return false;
    }

    private function isExplicitCommerceIntent(string $message): bool
    {
        foreach ([
            'order', 'want', 'need', 'buy', 'show', 'chahiye', 'mangao', 'mangwa', 'bhej', 'add ', 'cart',
            'suggest', 'dikhao', 'search', 'find', 'delivery', 'takeaway',
            'pickup', 'coupon', 'promo', 'discount', 'payment', 'pay ',
            'usual', 'same order', 'last order', 'reorder', 'repeat',
            'fastest', 'cheapest', 'budget', 'under ', 'ke andar',
        ] as $signal) {
            if (str_contains($message, $signal)) {
                return true;
            }
        }

        return $this->containsKnownFood($message)
            && str_word_count(str_replace(['₹', '-'], [' ', ' '], $message)) <= 3;
    }

    private function containsKnownFood(string $message): bool
    {
        foreach (['burger', 'pizza', 'biryani', 'coke', 'cola', 'dosa', 'idli', 'coffee', 'tea', 'paneer', 'chicken', 'atta', 'rice', 'dal', 'milk', 'bread', 'oil', 'ghee'] as $food) {
            if (str_contains($message, $food)) {
                return true;
            }
        }

        return false;
    }
}
