<?php

namespace App\Services;

use App\Models\Address;
use App\Models\AppSetting;
use App\Models\AssistantMemory;
use App\Models\AssistantMessage;
use App\Models\AssistantOrderDraft;
use App\Models\AssistantSession;
use App\Models\AssistantToolCall;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Restaurant;
use App\Models\SupportTicket;
use App\Services\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AssistantOrchestratorService
{
    private const GEMINI_BLOCKED_STATES = [
        'payment_selection',
        'confirmation_required',
        'placing_order',
        'order_placed',
        'failed',
        'cancelled',
        'expired',
        'wake_greeting',
        'wallet_balance',
        'assistant_usage',
        'order_status',
        'tracking',
        'coupon',
        'delivery_address',
        'current_location',
        'out_of_scope',
    ];

    public function __construct(
        private readonly AssistantCommerceStateMachine $commerce,
        private readonly GeminiLiveGatewayService $gemini,
        private readonly AssistantUsageService $usage,
    ) {
    }

    public function frontendSettings(): array
    {
        $enabled = $this->settingBool('assistant_enabled', true);
        $cartMode = AppSetting::getValue('assistant_cart_position_mode', 'auto');
        if (! in_array($cartMode, ['auto', 'header', 'bottom'], true)) {
            $cartMode = 'auto';
        }

        $appName = AppSetting::getValue('app_name', config('app.name', 'App'));

        return [
            'enabled' => $enabled,
            'cart_position_mode' => $cartMode,
            'assistant_name' => AppSetting::getValue('assistant_name', $appName.' Assistant'),
            'theme' => AppSetting::getValue('assistant_theme', 'gemini_dark'),
            'voice_model' => AppSetting::getValue('assistant_voice_model', 'gemini-3.1-flash-live-preview'),
            'wake_phrases' => $this->wakePhrases(),
            'wake_word_available' => [
                'foreground' => false,
                'android_background_opt_in' => false,
                'ios_background' => false,
            ],
            'greeting' => [
                'en' => 'How can I help you?',
                'hi' => 'Aapki kaise madad kar sakta hu?',
            ],
            'delivery_enabled' => $this->settingBool('assistant_delivery_enabled', true),
            'takeaway_enabled' => $this->settingBool('assistant_takeaway_enabled', true),
            'cart_enabled' => $this->settingBool('assistant_cart_enabled', true),
            'reorder_enabled' => $this->settingBool('assistant_reorder_enabled', true),
            'store_audio_opt_in_required' => $this->settingBool('assistant_store_audio_opt_in_required', true),
        ];
    }

    private function wakePhrases(): array
    {
        $appName = Str::lower(trim((string) AppSetting::getValue('app_name', config('app.name', 'App'))));
        $defaultWakePhrases = $appName !== '' && $appName !== 'app'
            ? $appName.', hey '.$appName.', assistant'
            : 'assistant';
        $phrases = (string) AppSetting::getValue('assistant_wake_phrases', $defaultWakePhrases);
        return collect(explode(',', $phrases))
            ->map(fn ($phrase) => trim($phrase))
            ->filter()
            ->values()
            ->all();
    }

    public function ensureEnabled(): void
    {
        if (! $this->settingBool('assistant_enabled', true)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'AI Assistant is disabled by admin.',
            ], 403));
        }
    }

    public function startSession(Request $request): AssistantSession
    {
        $this->ensureEnabled();
        $this->cleanupInactiveSessions($request);

        return AssistantSession::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'status' => 'active',
            'language' => $request->input('language'),
            'mode' => $request->input('mode'),
            'context' => [
                'lat' => $request->input('lat'),
                'lng' => $request->input('lng'),
                'service_type' => in_array($request->input('service_type'), ['food', 'grocery'], true)
                    ? $request->input('service_type')
                    : 'food',
                'source' => $request->input('source', 'customer_app'),
            ],
            'last_activity_at' => now(),
        ]);
    }

    public function handleMessage(Request $request): array
    {
        $this->ensureEnabled();
        $session = $this->resolveSession($request);
        $message = trim((string) $request->input('message', ''));
        $language = $request->input('language');

        AssistantMessage::create([
            'assistant_session_id' => $session->id,
            'user_id' => $request->user()->id,
            'role' => 'user',
            'content' => $message,
            'language' => $language,
            'metadata' => ['source' => $request->input('source', 'text')],
        ]);

        $payload = $this->commerce->handle($request, $session, $message);

        $state = (string) ($payload['commerce_state'] ?? 'listening');
        $criticalCommerceReply = in_array($state, self::GEMINI_BLOCKED_STATES, true)
            || (bool) ($payload['requires_confirmation'] ?? false)
            || in_array((string) ($payload['mode'] ?? ''), ['checkout', 'payment', 'tracking', 'account'], true)
            || isset($payload['clarification']);

        $naturalReply = $criticalCommerceReply
            ? null
            : $this->gemini->conversationalReply($message, $payload, $session);
        if ($naturalReply) {
            $payload['reply'] = $naturalReply;
            $payload['speech_text'] = $naturalReply;
            $payload['voice_reply'] = [
                'text' => $naturalReply,
                'language' => $payload['language'] ?? $session->language ?? 'en',
                'style' => 'gemini_concierge',
            ];
            $payload['reply_source'] = 'gemini';
        } elseif ($criticalCommerceReply) {
            $payload['reply_source'] = 'laravel_commerce_critical';
        } else {
            $payload['reply_source'] = 'laravel_fallback';
        }

        $reply = $payload['reply'] ?? 'I need a little more detail before I can recommend accurately.';
        AssistantMessage::create([
            'assistant_session_id' => $session->id,
            'user_id' => $request->user()->id,
            'role' => 'assistant',
            'content' => $reply,
            'language' => $language,
            'metadata' => Arr::except($payload, ['reply']),
        ]);
        $session->update(['last_activity_at' => now(), 'language' => $language ?: $session->language]);

        return $payload;
    }

    public function handleLiveTool(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'session_uuid' => ['required', 'uuid', 'exists:assistant_sessions,uuid'],
            'call_id' => ['required', 'string', 'max:160'],
            'tool_name' => ['required', 'string', 'max:80'],
            'arguments' => ['nullable', 'array'],
            'idempotency_key' => ['nullable', 'string', 'max:160'],
        ]);
        $session = AssistantSession::where('uuid', $validated['session_uuid'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
        $hasCallId = Schema::hasColumn('assistant_tool_calls', 'call_id');
        $hasIdempotencyKey = Schema::hasColumn('assistant_tool_calls', 'idempotency_key');
        $existingQuery = AssistantToolCall::where('assistant_session_id', $session->id);
        $existing = $hasCallId
            ? $existingQuery->where('call_id', $validated['call_id'])->first()
            : $existingQuery->where('arguments->_live_call_id', $validated['call_id'])->first();
        if ($existing) {
            return $existing->result_summary ?? ['error' => 'The previous tool result is unavailable.'];
        }

        $allowed = [
            'search_catalog', 'manage_cart', 'select_delivery', 'select_payment', 'confirm_order', 'order_inquiry',
            'commerce_turn', 'search_menu', 'search_restaurants', 'add_to_order_draft', 'view_order_draft',
            'list_addresses', 'select_delivery_address', 'use_current_location', 'payment_options', 'select_payment_method',
            'wallet_balance',
            'smart_recommendations', 'compare_restaurants',
            'recent_orders', 'order_status', 'reorder', 'cancel_draft',
        ];
        abort_unless(in_array($validated['tool_name'], $allowed, true), 422, 'This Live assistant tool is not allowed.');
        $arguments = $validated['arguments'] ?? [];
        $started = hrtime(true);
        $toolCallAttributes = [
            'assistant_session_id' => $session->id,
            'user_id' => $request->user()->id,
            'tool_name' => $validated['tool_name'],
            'arguments' => $hasCallId ? $arguments : array_merge($arguments, ['_live_call_id' => $validated['call_id']]),
            'status' => 'running',
        ];
        if ($hasCallId) {
            $toolCallAttributes['call_id'] = $validated['call_id'];
        }
        if ($hasIdempotencyKey) {
            $toolCallAttributes['idempotency_key'] = $validated['idempotency_key'] ?? null;
        }
        $toolCall = AssistantToolCall::create($toolCallAttributes);

        try {
            $request->merge(array_merge($arguments, [
                'session_uuid' => $session->uuid,
                'idempotency_key' => $arguments['idempotency_key'] ?? $validated['idempotency_key'] ?? $validated['call_id'],
            ]));
            $result = match ($validated['tool_name']) {
                // Consolidated domain tools
                'search_catalog' => ($arguments['type'] ?? 'food') === 'restaurant'
                    ? $this->liveSearchRestaurants($request)
                    : $this->liveSearchMenu($request),
                'manage_cart' => match ($arguments['action'] ?? 'add') {
                    'view' => $this->liveViewDraft($session),
                    'clear' => $this->cancelActiveDraft($request, $session),
                    default => $this->liveAddToDraft($request, $session),
                },
                'select_delivery' => match ($arguments['action'] ?? 'list') {
                    'current_location' => $this->liveUseCurrentLocation($request, $session),
                    'select' => $this->commerce->selectSavedAddress($request, $session, (int) ($arguments['address_id'] ?? 0)),
                    default => $this->liveAddresses($request),
                },
                'select_payment' => match ($arguments['action'] ?? 'options') {
                    'wallet' => ['wallet' => $this->usage->summary($request->user())['wallet_balance'], 'reply' => 'I checked the current wallet balance.'],
                    'select' => $this->commerce->selectCheckoutPayment($request, $session, (string) ($arguments['payment_method'] ?? '')),
                    default => ['payment_options' => $this->commerce->availablePaymentOptions(), 'reply' => 'These payment methods are available for checkout.'],
                },
                'order_inquiry' => ($arguments['type'] ?? 'status') === 'recent'
                    ? $this->recentOrders($request)
                    : $this->orderStatus($request),

                // Granular / legacy tools
                'commerce_turn' => $this->liveCommerceTurn($request, $session),
                'search_menu' => $this->liveSearchMenu($request),
                'search_restaurants' => $this->liveSearchRestaurants($request),
                'add_to_order_draft' => $this->liveAddToDraft($request, $session),
                'view_order_draft' => $this->liveViewDraft($session),
                'list_addresses' => $this->liveAddresses($request),
                'select_delivery_address' => $this->commerce->selectSavedAddress($request, $session, (int) ($arguments['address_id'] ?? 0)),
                'use_current_location' => $this->liveUseCurrentLocation($request, $session),
                'payment_options' => ['payment_options' => $this->commerce->availablePaymentOptions(), 'reply' => 'These payment methods are available for checkout.'],
                'wallet_balance' => ['wallet' => $this->usage->summary($request->user())['wallet_balance'], 'reply' => 'I checked the current wallet balance.'],
                'select_payment_method' => $this->commerce->selectCheckoutPayment($request, $session, (string) ($arguments['payment_method'] ?? '')),
                'smart_recommendations' => $this->liveSmartRecommendations($request),
                'compare_restaurants' => $this->liveCompareRestaurants($request),
                'recent_orders' => $this->recentOrders($request),
                'order_status' => $this->orderStatus($request),
                'reorder' => $this->reorder($request),
                'confirm_order' => $this->confirmOrder($request),
                'cancel_draft' => $this->cancelDraft(
                    $request,
                    AssistantOrderDraft::where('user_id', $request->user()->id)
                        ->where('assistant_session_id', $session->id)
                        ->findOrFail($arguments['draft_id'] ?? 0)
                ),
            };
            if ($result instanceof JsonResponse) {
                $result = $result->getData(true);
            }
            $safeResult = $this->normalizeLiveToolResult(
                $validated['tool_name'],
                is_array($result) ? $result : ['result' => $result]
            );
            $toolCall->update([
                'result_summary' => $safeResult,
                'status' => 'succeeded',
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
            $session->update(['last_activity_at' => now(), 'mode' => 'live']);

            return $safeResult;
        } catch (\Throwable $exception) {
            $toolCall->update([
                'result_summary' => ['error' => $exception->getMessage()],
                'status' => 'failed',
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
            throw $exception;
        }
    }

    private function normalizeLiveToolResult(string $tool, array $result): array
    {
        if ($tool === 'recent_orders' || ($tool === 'order_inquiry' && isset($result['orders']))) {
            $result['commerce_state'] = 'tracking';
            $result['order_list'] = $result['orders'] ?? [];
        }
        if ($tool === 'order_status' || ($tool === 'order_inquiry' && ! isset($result['orders']))) {
            return [
                'mode' => 'tracking',
                'commerce_state' => 'tracking',
                'tracking' => $result,
                'reply' => 'I found the current order status.',
                'requires_confirmation' => false,
            ];
        }

        return $result;
    }

    public function cancelActiveDraft(Request $request, AssistantSession $session): array
    {
        $draft = AssistantOrderDraft::where('user_id', $request->user()->id)
            ->where('assistant_session_id', $session->id)
            ->whereNotIn('status', ['cancelled', 'ordered'])
            ->latest()
            ->first();
        if ($draft) {
            return $this->cancelDraft($request, $draft);
        }

        return $this->commercePayload('idle', 'No active order draft was found.', null);
    }

    private function liveCommerceTurn(Request $request, AssistantSession $session): array
    {
        $message = trim((string) $request->input('message', ''));
        abort_if($message === '', 422, 'The commerce message is required.');
        return $this->commerce->handle($request, $session, $message);
    }

    private function liveSearchMenu(Request $request): array
    {
        $request->merge([
            'query' => trim((string) $request->input('query', '')),
            'limit' => min(8, max(1, (int) $request->input('limit', 5))),
        ]);

        $result = $this->searchFood($request);
        $result['cards'] = $result['items'] ?? [];
        $result['result_type'] = 'menu_items';

        return $result;
    }

    private function liveSearchRestaurants(Request $request): array
    {
        $result = $this->searchRestaurants($request);
        $result['cards'] = collect($result['restaurants'] ?? [])->map(
            fn (array $restaurant) => $restaurant + ['card_type' => 'restaurant']
        )->values()->all();
        $result['result_type'] = 'restaurants';

        return $result;
    }

    private function liveSmartRecommendations(Request $request): array
    {
        $validated = $request->validate([
            'budget' => ['nullable', 'numeric', 'min:1'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:30'],
            'preference' => ['nullable', 'in:balanced,healthy,favourite,fastest,cheapest,group'],
            'meal' => ['nullable', 'in:breakfast,lunch,dinner,snack'],
            'query' => ['nullable', 'string', 'max:255'],
        ]);
        $partySize = (int) ($validated['party_size'] ?? 1);
        $budget = isset($validated['budget']) ? (float) $validated['budget'] : null;
        $preference = $validated['preference'] ?? ($partySize >= 4 ? 'group' : 'balanced');
        $queryText = trim((string) ($validated['query'] ?? ''));
        $favouriteRestaurantIds = Order::where('customer_id', $request->user()->id)
            ->selectRaw('restaurant_id, COUNT(*) as order_count')
            ->groupBy('restaurant_id')
            ->orderByDesc('order_count')
            ->limit(5)
            ->pluck('restaurant_id')
            ->all();

        $items = MenuItem::with('restaurant')
            ->where('is_available', true)
            ->where(function ($query) {
                $query->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->when($queryText !== '', fn ($query) => $query->where(function ($nested) use ($queryText) {
                $nested->where('name', 'like', "%{$queryText}%")
                    ->orWhere('description', 'like', "%{$queryText}%");
            }))
            ->when($budget !== null, fn ($query) => $query->whereRaw('COALESCE(discounted_price, price) <= ?', [$budget]))
            ->when($preference === 'healthy', fn ($query) => $query->where('is_veg', true)->where('is_combo', false))
            ->when($preference === 'group', fn ($query) => $query->where(function ($nested) {
                $nested->where('is_combo', true)->orWhere('name', 'like', '%combo%')->orWhere('name', 'like', '%family%');
            }))
            ->limit(60)
            ->get()
            ->filter(fn (MenuItem $item) => $item->is_scheduled_available && $item->restaurant?->isOpenNow())
            ->map(function (MenuItem $item) use ($preference, $favouriteRestaurantIds, $budget) {
                $price = (float) $item->final_price;
                $score = (float) ($item->restaurant?->rating ?? 0) * 12;
                $score += in_array($item->restaurant_id, $favouriteRestaurantIds, true) ? 28 : 0;
                $score += $item->is_recommended ? 8 : 0;
                $score += $item->is_bestseller ? 8 : 0;
                $score += $preference === 'fastest' ? max(0, 40 - (int) ($item->preparation_time ?? 30)) : 0;
                $score += $preference === 'cheapest' ? max(0, 30 - ($price / 20)) : 0;
                $score += $budget !== null ? max(0, 20 - abs($budget - $price) / 20) : 0;
                $item->assistant_score = $score;
                return $item;
            })
            ->sortByDesc('assistant_score')
            ->take(6)
            ->values();
        $cards = $items->map(fn (MenuItem $item) => $this->foodCard($item, $validated))->all();
        $lastOrder = Order::with('restaurant')->where('customer_id', $request->user()->id)->latest()->first();
        $meal = $validated['meal'] ?? $this->currentMealLabel();

        return [
            'mode' => 'recommendation',
            'commerce_state' => 'menu_selection',
            'result_type' => 'menu_items',
            'cards' => $cards,
            'items' => $cards,
            'recommendation_context' => [
                'meal' => $meal,
                'budget' => $budget,
                'party_size' => $partySize,
                'preference' => $preference,
            ],
            'reorder_shortcut' => $lastOrder ? [
                'order_id' => $lastOrder->id,
                'restaurant' => $lastOrder->restaurant?->name,
                'label' => 'Repeat your latest order',
            ] : null,
            'reply' => $cards === []
                ? 'I could not find a live option matching those preferences.'
                : "I found the best live {$meal} options for your preferences.",
            'suggested_replies' => $lastOrder
                ? ['Choose first one', 'Show healthier options', 'Repeat my latest order']
                : ['Choose first one', 'Show cheaper options', 'Show faster options'],
        ];
    }

    private function liveCompareRestaurants(Request $request): array
    {
        $validated = $request->validate([
            'restaurant_ids' => ['required', 'array', 'min:2', 'max:4'],
            'restaurant_ids.*' => ['integer', 'exists:restaurants,id'],
        ]);
        $restaurants = Restaurant::whereIn('id', $validated['restaurant_ids'])->get();
        $facts = $restaurants->map(fn (Restaurant $restaurant) => [
            'id' => $restaurant->id,
            'name' => $restaurant->name,
            'rating' => (float) ($restaurant->rating ?? 0),
            'delivery_minutes' => (int) ($restaurant->delivery_time ?? 30),
            'delivery_fee' => (float) ($restaurant->delivery_fee ?? 0),
            'minimum_order' => (float) ($restaurant->min_order_amount ?? 0),
            'is_open' => $restaurant->isOpenNow(),
        ])->values();

        return [
            'comparison' => $facts->all(),
            'fastest_restaurant_id' => $facts->sortBy('delivery_minutes')->first()['id'] ?? null,
            'highest_rated_restaurant_id' => $facts->sortByDesc('rating')->first()['id'] ?? null,
            'cheapest_delivery_restaurant_id' => $facts->sortBy('delivery_fee')->first()['id'] ?? null,
            'reply' => 'Here is a live comparison using rating, speed, delivery fee, and minimum order.',
        ];
    }

    private function currentMealLabel(): string
    {
        $hour = (int) now()->format('G');
        return match (true) {
            $hour < 11 => 'breakfast',
            $hour < 16 => 'lunch',
            $hour < 19 => 'snack',
            default => 'dinner',
        };
    }

    private function liveAddToDraft(Request $request, AssistantSession $session): array
    {
        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);
        $item = MenuItem::with('restaurant')->findOrFail($validated['item_id']);
        abort_unless($item->is_available && $item->is_scheduled_available && $item->restaurant?->isOpenNow(), 422, 'That item is not currently available.');

        $result = $this->commerce->addVerifiedItem(
            $request,
            $session,
            $item,
            (int) ($validated['quantity'] ?? 1)
        );
        if (data_get($result, 'draft.order_type', 'delivery') === 'delivery'
            && ! data_get($result, 'draft.address.id')) {
            $addressResult = $this->liveAddresses($request);
            $result['addresses'] = $addressResult['addresses'];
            $result['address_options'] = $addressResult['address_options'];
            $result['reply'] = $addressResult['reply'];
            $result['actions'] = array_values(array_merge(
                $result['actions'] ?? [],
                $addressResult['actions'] ?? []
            ));
        }

        return $result;
    }

    private function liveViewDraft(AssistantSession $session): array
    {
        $draft = AssistantOrderDraft::where('assistant_session_id', $session->id)
            ->where('user_id', $session->user_id)
            ->where('status', 'active')
            ->latest()
            ->first();

        return [
            'mode' => 'commerce',
            'commerce_state' => $draft?->commerce_state ?? 'listening',
            'draft' => $draft ? [
                'id' => $draft->id,
                'restaurant_id' => $draft->restaurant_id,
                'items' => $draft->items ?? [],
                'order_type' => $draft->order_type,
                'address_id' => $draft->address_id,
                'payment_method' => $draft->payment_method,
                'coupon_code' => $draft->coupon_code,
            ] : null,
            'quote' => $draft?->quote,
            'requires_confirmation' => (bool) $draft?->requires_confirmation,
            'reply' => $draft ? 'Here is the current server-side order draft.' : 'There is no active order draft yet.',
        ];
    }

    private function liveAddresses(Request $request): array
    {
        $addresses = Address::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->latest()
            ->get()
            ->map(fn (Address $address) => [
                'id' => $address->id,
                'label' => $address->name ?: 'Address',
                'address' => trim(implode(', ', array_filter([$address->address, $address->city, $address->state, $address->pincode]))),
                'is_default' => (bool) $address->is_default,
            ])->values()->all();

        $options = collect($addresses)->values()->map(fn (array $address, int $index) => [
            'position' => $index + 1,
            'label' => match ($index) { 0 => 'First', 1 => 'Second', 2 => 'Third', default => (string) ($index + 1) },
            'address_id' => $address['id'],
            'name' => $address['label'],
            'address' => $address['address'],
        ])->all();
        $options[] = [
            'position' => count($options) + 1,
            'label' => 'Use current location',
            'action' => 'request_location_permission',
        ];

        return [
            'addresses' => $addresses,
            'address_options' => $options,
            'reply' => $addresses === []
                ? 'No saved address was found. May I detect your current location for delivery?'
                : 'Would you like me to detect your current location, or use a saved address? You can say first, second, or current location.',
            'actions' => [['type' => 'offer_address_selection']],
        ];
    }

    private function liveUseCurrentLocation(Request $request, AssistantSession $session): array
    {
        $validated = $request->validate([
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
            'pincode' => ['required', 'string', 'max:20'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
        ]);
        $address = Address::create($validated + [
            'user_id' => $request->user()->id,
            'name' => 'Current location',
            'phone' => $request->user()->phone,
            'is_default' => ! Address::where('user_id', $request->user()->id)->exists(),
        ]);

        return $this->commerce->selectSavedAddress($request, $session, $address->id);
    }

    public function persistLiveTurn(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'session_uuid' => ['required', 'uuid', 'exists:assistant_sessions,uuid'],
            'input_transcript' => ['nullable', 'string', 'max:5000'],
            'output_transcript' => ['nullable', 'string', 'max:5000'],
            'language' => ['nullable', 'string', 'max:32'],
            'usage' => ['nullable', 'array'],
            'resumption_handle' => ['nullable', 'string', 'max:4000'],
        ]);
        $session = AssistantSession::where('uuid', $validated['session_uuid'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        foreach (['input_transcript' => 'user', 'output_transcript' => 'assistant'] as $key => $role) {
            $content = trim((string) ($validated[$key] ?? ''));
            if ($content !== '') {
                AssistantMessage::create([
                    'assistant_session_id' => $session->id,
                    'user_id' => $request->user()->id,
                    'role' => $role,
                    'content' => $content,
                    'language' => $validated['language'] ?? $session->language,
                    'metadata' => ['source' => 'gemini_live', 'usage' => $role === 'assistant' ? ($validated['usage'] ?? null) : null],
                ]);
            }
        }

        $context = $session->context ?? [];
        if (! empty($validated['resumption_handle'])) {
            $context['live_resumption_handle'] = $validated['resumption_handle'];
        }
        $session->update([
            'context' => $context,
            'language' => $validated['language'] ?? $session->language,
            'mode' => 'live',
            'last_activity_at' => now(),
        ]);

        return ['stored' => true, 'session_uuid' => $session->uuid];
    }

    public function sessionState(Request $request, AssistantSession $session): array
    {
        $this->ensureEnabled();
        abort_unless((int) $session->user_id === (int) $request->user()->id, 403);

        $draft = $this->activeDraft($session);

        return $this->commercePayload(
            $draft?->commerce_state ?? 'idle',
            $draft
                ? 'I restored your active voice order draft.'
                : 'No active voice order draft is waiting.',
            $draft,
            [],
            $draft?->cards ?? []
        );
    }

    public function cancelDraft(Request $request, AssistantOrderDraft $draft): array
    {
        $this->ensureEnabled();
        abort_unless((int) $draft->user_id === (int) $request->user()->id, 403);

        $draft->update([
            'status' => 'cancelled',
            'commerce_state' => 'idle',
            'requires_confirmation' => false,
        ]);

        return $this->commercePayload(
            'idle',
            'I cancelled the voice order draft. Tell me what you want to order next.',
            null
        );
    }

    public function preferences(Request $request): array
    {
        $this->ensureEnabled();
        return $this->commerce->preferences($request);
    }

    public function updatePreferences(Request $request): array
    {
        $this->ensureEnabled();
        return $this->commerce->updatePreferences($request);
    }

    public function memory(Request $request): array
    {
        $this->ensureEnabled();

        return [
            'profile' => $this->commerce->preferences($request),
            'memories' => AssistantMemory::where('user_id', $request->user()->id)
                ->orderBy('key')
                ->get(['key', 'value', 'source', 'last_used_at'])
                ->map(fn (AssistantMemory $memory) => [
                    'key' => $memory->key,
                    'value' => $this->decodeMemoryValue($memory->value),
                    'source' => $memory->source,
                    'last_used_at' => $memory->last_used_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }

    public function remember(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:80'],
            'value' => ['required'],
            'source' => ['nullable', 'string', 'max:40'],
        ]);

        $allowed = [
            'preferred_language',
            'default_address_id',
            'default_payment_method',
            'favourite_restaurants',
            'favourite_dishes',
            'usual_order_id',
            'usual_restaurant_id',
            'veg_preference',
            'spice_level',
            'budget_range',
            'disliked_items',
            'allergies',
            'delivery_preference',
            'mood_food_patterns',
        ];

        abort_unless(in_array($validated['key'], $allowed, true), 422, 'Unsupported assistant memory key.');

        AssistantMemory::updateOrCreate(
            ['user_id' => $request->user()->id, 'key' => $validated['key']],
            [
                'value' => is_array($validated['value']) ? json_encode($validated['value']) : (string) $validated['value'],
                'source' => $validated['source'] ?? 'explicit_user_memory',
                'last_used_at' => now(),
            ]
        );

        return $this->memory($request);
    }

    public function forgetMemory(Request $request, string $key): array
    {
        $this->ensureEnabled();
        AssistantMemory::where('user_id', $request->user()->id)->where('key', $key)->delete();

        return $this->memory($request);
    }

    public function wakeEvent(Request $request): array
    {
        $this->ensureEnabled();
        $language = (string) ($request->input('language') ?: 'hi');
        $reply = $language === 'en' ? 'How can I help you?' : 'Aapki kaise madad kar sakta hu?';

        return [
            'mode' => 'conversation',
            'commerce_state' => 'listening',
            'language' => $language,
            'confidence' => 0.99,
            'intent' => 'wake_greeting',
            'reply' => $reply,
            'speech_text' => $reply,
            'suggested_replies' => [
                'Mera order kaha hai?',
                'Mera usual bhej do',
                'Mera mood kharab hai',
                'Best coupon laga',
            ],
            'actions' => [['type' => 'start_listening']],
            'requires_confirmation' => false,
        ];
    }

    public function interruptDraft(Request $request, AssistantOrderDraft $draft): array
    {
        $this->ensureEnabled();
        return $this->commerce->interrupt($request, $draft);
    }

    public function updateDraftSlot(Request $request, AssistantOrderDraft $draft): array
    {
        $this->ensureEnabled();
        return $this->commerce->updateSlot($request, $draft);
    }

    public function searchFood(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'query' => ['nullable', 'string', 'max:255', 'required_without:restaurant_id'],
            'lat' => ['nullable', 'numeric'],
            'lng' => ['nullable', 'numeric'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'veg' => ['nullable', 'boolean'],
            'takeaway' => ['nullable', 'boolean'],
            'restaurant_id' => ['nullable', 'integer', 'exists:restaurants,id'],
            'service_type' => ['nullable', 'in:food,grocery'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $serviceType = $validated['service_type'] ?? $this->sessionServiceType($request);
        $query = trim((string) ($validated['query'] ?? ''));
        if (isset($validated['restaurant_id']) && in_array(Str::lower($query), ['', 'menu', 'all', 'all items', 'show menu'], true)) {
            $query = '';
        }
        $limit = (int) ($validated['limit'] ?? 10);
        $items = MenuItem::query()
            ->with('restaurant')
            ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $serviceType))
            ->where('is_available', true)
            ->where(function ($statusQuery) {
                $statusQuery->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->when($query !== '', function ($itemQuery) use ($query) {
                $itemQuery->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhereJsonContains('tags', $query);
            })
            ->when(isset($validated['budget']), fn ($q) => $q->where(function ($priceQuery) use ($validated) {
                $priceQuery->where('discounted_price', '<=', $validated['budget'])
                    ->orWhere(function ($nested) use ($validated) {
                        $nested->whereNull('discounted_price')->where('price', '<=', $validated['budget']);
                    });
            }))
            ->when(array_key_exists('veg', $validated), fn ($q) => $q->where('is_veg', (bool) $validated['veg']))
            ->when(isset($validated['restaurant_id']), fn ($q) => $q->where('restaurant_id', $validated['restaurant_id']))
            ->limit($limit * 2)
            ->get()
            ->filter(fn (MenuItem $item) => $item->is_scheduled_available && $item->restaurant)
            ->filter(fn (MenuItem $item) => $item->restaurant->isOpenNow())
            ->filter(fn (MenuItem $item) => empty($validated['takeaway']) || $item->restaurant->acceptsService('takeaway'))
            ->take($limit)
            ->values()
            ->map(fn (MenuItem $item) => $this->foodCard($item, $validated))
            ->all();

        $this->logTool($request, 'search_food', $validated, ['count' => count($items)]);

        return [
            'items' => $items,
            'reply' => count($items)
                ? 'I found real available options from open nearby stores.'
                : 'I could not find an available matching item right now.',
        ];
    }

    public function searchRestaurants(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'query' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric'],
            'lng' => ['nullable', 'numeric'],
            'takeaway' => ['nullable', 'boolean'],
            'delivery' => ['nullable', 'boolean'],
            'service_type' => ['nullable', 'in:food,grocery'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $limit = (int) ($validated['limit'] ?? 10);
        $serviceType = $validated['service_type'] ?? $this->sessionServiceType($request);
        $query = trim((string) ($validated['query'] ?? ''));
        $restaurants = Restaurant::query()
            ->where('service_type', $serviceType)
            ->when($query !== '', fn ($q) => $q->where(function ($restaurantQuery) use ($query) {
                $restaurantQuery->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhere('city', 'like', "%{$query}%");
            }))
            ->where('is_open', true)
            ->orderByDesc('rating')
            ->limit($limit * 2)
            ->get()
            ->filter(fn (Restaurant $restaurant) => $restaurant->isOpenNow())
            ->filter(fn (Restaurant $restaurant) => empty($validated['takeaway']) || $restaurant->acceptsService('takeaway'))
            ->filter(fn (Restaurant $restaurant) => empty($validated['delivery']) || $restaurant->acceptsService('delivery'))
            ->take($limit)
            ->values()
            ->map(fn (Restaurant $restaurant) => $this->restaurantCard($restaurant, $validated))
            ->all();

        $this->logTool($request, 'search_restaurants', $validated, ['count' => count($restaurants)]);

        return [
            'restaurants' => $restaurants,
            'reply' => count($restaurants)
                ? ($serviceType === 'grocery'
                    ? 'I found Hyperdash stores that are open and match your request.'
                    : 'I found stores that are open and match your request.')
                : ($serviceType === 'grocery'
                    ? 'I could not find an open matching Hyperdash store right now.'
                    : 'I could not find an open matching store right now.'),
        ];
    }

    private function sessionServiceType(Request $request): string
    {
        $requested = $request->input('service_type');
        if (in_array($requested, ['food', 'grocery'], true)) {
            return $requested;
        }

        $sessionUuid = $request->input('session_uuid');
        if ($sessionUuid) {
            $session = AssistantSession::where('uuid', $sessionUuid)->first();
            $context = is_array($session?->context) ? $session->context : [];
            if (in_array($context['service_type'] ?? null, ['food', 'grocery'], true)) {
                return $context['service_type'];
            }
        }

        return 'food';
    }

    public function checkAvailability(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'restaurant_id' => ['required', 'exists:restaurants,id'],
            'menu_item_ids' => ['required', 'array', 'min:1'],
            'menu_item_ids.*' => ['integer', 'exists:menu_items,id'],
        ]);

        $restaurant = Restaurant::findOrFail($validated['restaurant_id']);
        $items = MenuItem::where('restaurant_id', $restaurant->id)
            ->whereIn('id', $validated['menu_item_ids'])
            ->get()
            ->map(fn (MenuItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'available' => (bool) ($item->is_available && $item->is_scheduled_available),
                'price' => $item->final_price,
                'preparation_time' => (int) ($item->preparation_time ?? $restaurant->order_lead_time ?? 20),
            ])
            ->values()
            ->all();

        $this->logTool($request, 'check_availability', $validated, ['items' => count($items)]);

        return [
            'restaurant' => $this->restaurantCard($restaurant, []),
            'items' => $items,
            'all_available' => collect($items)->every(fn ($item) => $item['available']),
        ];
    }

    public function calculateTakeawayTime(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'restaurant_id' => ['required', 'exists:restaurants,id'],
            'menu_item_ids' => ['nullable', 'array'],
            'menu_item_ids.*' => ['integer', 'exists:menu_items,id'],
        ]);

        $restaurant = Restaurant::findOrFail($validated['restaurant_id']);
        $maxItemPrep = MenuItem::where('restaurant_id', $restaurant->id)
            ->whereIn('id', $validated['menu_item_ids'] ?? [])
            ->max('preparation_time');
        $minutes = max(10, (int) ($maxItemPrep ?: $restaurant->order_lead_time ?: 20));
        $readyAt = now()->addMinutes($minutes);

        $this->logTool($request, 'calculate_takeaway_time', $validated, ['minutes' => $minutes]);

        return [
            'restaurant_id' => $restaurant->id,
            'restaurant_name' => $restaurant->name,
            'preparation_minutes' => $minutes,
            'pickup_ready_at' => $readyAt->toIso8601String(),
            'pickup_ready_label' => $readyAt->format('g:i A'),
        ];
    }

    public function calculateDeliveryEta(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'restaurant_id' => ['required', 'exists:restaurants,id'],
            'lat' => ['required', 'numeric'],
            'lng' => ['required', 'numeric'],
        ]);

        $restaurant = Restaurant::findOrFail($validated['restaurant_id']);
        $prep = (int) ($restaurant->order_lead_time ?? 20);
        $travel = (int) ($restaurant->delivery_time ?? 30);
        $eta = max(15, $prep + $travel);

        $this->logTool($request, 'calculate_delivery_eta', $validated, ['minutes' => $eta]);

        return [
            'restaurant_id' => $restaurant->id,
            'restaurant_name' => $restaurant->name,
            'preparation_minutes' => $prep,
            'delivery_minutes' => $eta,
            'eta_label' => now()->addMinutes($eta)->format('g:i A'),
        ];
    }

    public function applyBestCoupon(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'restaurant_id' => ['required', 'exists:restaurants,id'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $promo = PromoCode::where(function ($query) use ($validated) {
                $query->where('restaurant_id', $validated['restaurant_id'])->orWhereNull('restaurant_id');
            })
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('start_date')->orWhereDate('start_date', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', now());
            })
            ->where(function ($query) {
                $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
            })
            ->where('min_order_amount', '<=', $validated['subtotal'])
            ->get()
            ->map(function (PromoCode $promo) use ($validated) {
                $discount = $promo->discount_type === 'percentage'
                    ? ($validated['subtotal'] * $promo->discount_value) / 100
                    : $promo->discount_value;
                if ($promo->max_discount_amount) {
                    $discount = min($discount, $promo->max_discount_amount);
                }
                $promo->assistant_discount = round((float) $discount, AppSetting::currencyDecimals());
                return $promo;
            })
            ->sortByDesc('assistant_discount')
            ->first();

        $this->logTool($request, 'apply_best_coupon', $validated, ['coupon' => $promo?->code]);

        if (! $promo) {
            return ['coupon' => null, 'message' => 'No valid coupon is available for this cart right now.'];
        }

        return [
            'coupon' => [
                'code' => $promo->code,
                'discount_amount' => $promo->assistant_discount,
                'final_total' => max(0, round($validated['subtotal'] - $promo->assistant_discount, AppSetting::currencyDecimals())),
            ],
            'message' => "Best valid coupon {$promo->code} can save you " . AppSetting::sanitizedCurrencySymbol() . $promo->assistant_discount . '.',
        ];
    }

    public function selectAddress(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'address_id' => ['nullable', 'exists:addresses,id'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        $address = Address::where('user_id', $request->user()->id)
            ->when(! empty($validated['address_id']), fn ($q) => $q->whereKey($validated['address_id']))
            ->when(empty($validated['address_id']) && ! empty($validated['label']), function ($q) use ($validated) {
                $label = $validated['label'];
                $q->where(function ($labelQuery) use ($label) {
                    $labelQuery->where('type', 'like', "%{$label}%")
                        ->orWhere('address', 'like', "%{$label}%");
                });
            })
            ->orderByDesc('is_default')
            ->first();

        if (! $address) {
            return ['address' => null, 'message' => 'I could not find a matching saved address.'];
        }

        return [
            'address' => [
                'id' => $address->id,
                'label' => $address->type,
                'address' => trim("{$address->address}, {$address->city}, {$address->pincode}"),
                'latitude' => $address->latitude,
                'longitude' => $address->longitude,
            ],
        ];
    }

    public function confirmOrder(Request $request): mixed
    {
        $this->ensureEnabled();
        $request->validate([
            'session_uuid' => ['required', 'exists:assistant_sessions,uuid'],
            'draft_id' => ['required', 'exists:assistant_order_drafts,id'],
            'confirmation_phrase' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $session = AssistantSession::where('uuid', $request->input('session_uuid'))
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
        $draft = AssistantOrderDraft::whereKey($request->input('draft_id'))
            ->where('assistant_session_id', $session->id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if (! $this->isConfirmationPhrase($request->input('confirmation_phrase'))) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Please say or type confirm to place this voice order.',
            ], 422));
        }

        return $this->placeDraftOrder($request, $draft, $request->input('idempotency_key'));
    }

    public function orderStatus(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate(['order_id' => ['nullable', 'exists:orders,id']]);
        $order = Order::with('restaurant', 'driver')
            ->where('customer_id', $request->user()->id)
            ->when($validated['order_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->latest()
            ->first();

        if (! $order) {
            return [
                'mode' => 'tracking',
                'commerce_state' => 'tracking',
                'tracking' => null,
                'reply' => 'I could not find an order on your account yet.',
                'requires_confirmation' => false,
            ];
        }

        return $this->assistantOrderCard($order) + [
            'timeline' => $this->orderTimeline($order),
        ];
    }

    public function recentOrders(Request $request): array
    {
        $this->ensureEnabled();
        $limit = max(1, min(10, (int) $request->input('limit', 5)));
        $orders = Order::with('restaurant')
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (Order $order) => $this->assistantOrderCard($order))
            ->values()
            ->all();

        return [
            'mode' => 'order_list',
            'orders' => $orders,
            'reply' => $orders === []
                ? 'I could not find any order on your account yet.'
                : 'Here are your recent orders. Say first one, second one, track, or repeat.',
            'suggested_replies' => ['Track first one', 'Repeat last order', 'Current order status'],
        ];
    }

    public function selectOrder(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'order_id' => ['nullable', 'exists:orders,id'],
            'selection' => ['nullable', 'string', 'max:80'],
            'action' => ['nullable', 'in:track,reorder,status'],
        ]);

        $orders = Order::with('restaurant')
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->limit(10)
            ->get();

        $order = null;
        if (! empty($validated['order_id'])) {
            $order = $orders->firstWhere('id', (int) $validated['order_id']);
        } else {
            $selection = Str::lower((string) ($validated['selection'] ?? 'first'));
            $index = match (true) {
                str_contains($selection, 'second') || str_contains($selection, 'dusra') || str_contains($selection, '2') => 1,
                str_contains($selection, 'third') || str_contains($selection, 'teesra') || str_contains($selection, '3') => 2,
                default => 0,
            };
            $order = $orders->values()->get($index);
        }

        if (! $order) {
            return ['reply' => 'I could not match that order. Please say first, second, or choose from the list.', 'order' => null];
        }

        if (($validated['action'] ?? 'track') === 'reorder') {
            $request->merge(['order_id' => $order->id]);
            return $this->reorder($request, false);
        }

        return [
            'mode' => 'tracking',
            'reply' => "Order {$order->order_number} is currently " . Str::headline((string) $order->status) . '.',
            'tracking' => $this->assistantOrderCard($order) + ['timeline' => $this->orderTimeline($order)],
            'actions' => [
                ['type' => 'open_tracking', 'order_id' => $order->id],
                ['type' => 'reorder', 'order_id' => $order->id],
            ],
        ];
    }

    public function reorder(Request $request, bool $validate = true): array
    {
        $this->ensureEnabled();
        if ($validate) {
            $request->validate(['order_id' => ['nullable', 'exists:orders,id']]);
        }

        $order = Order::with('orderItems.menuItem', 'restaurant')
            ->where('customer_id', $request->user()->id)
            ->when($request->filled('order_id'), fn ($q) => $q->whereKey($request->input('order_id')))
            ->latest()
            ->first();

        if (! $order) {
            return ['reply' => 'I could not find a previous order to repeat.', 'items' => []];
        }

        $items = $order->orderItems->map(function ($item) {
            $menuItem = $item->menuItem;
            return [
                'menu_item_id' => $item->menu_item_id,
                'name' => $item->item_name,
                'quantity' => $item->quantity,
                'available' => $menuItem ? (bool) ($menuItem->is_available && $menuItem->is_scheduled_available) : false,
                'current_price' => $menuItem?->final_price,
            ];
        })->values()->all();

        return [
            'reply' => 'I rebuilt your last order with current availability and prices. Please review before confirming.',
            'restaurant' => $order->restaurant ? $this->restaurantCard($order->restaurant, []) : null,
            'items' => $items,
        ];
    }

    public function supportTicket(Request $request): array
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
            'restaurant_id' => ['nullable', 'exists:restaurants,id'],
        ]);

        $ticket = SupportTicket::create([
            'user_id' => $request->user()->id,
            'restaurant_id' => $validated['restaurant_id'] ?? Restaurant::query()->value('id'),
            'requester_role' => 'customer',
            'ticket_number' => 'TKT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
            'subject' => $validated['subject'],
            'description' => $validated['message'],
            'status' => 'open',
            'priority' => 'medium',
            'category' => 'live_chat',
        ]);

        return ['ticket_id' => $ticket->id, 'message' => 'Support ticket created.'];
    }

    private function transitionCommerceState(Request $request, AssistantSession $session, string $message): array
    {
        $normalized = Str::lower($message);
        $draft = $this->activeDraft($session);

        if ($this->isCancelPhrase($normalized)) {
            if ($draft) {
                $draft->update(['status' => 'cancelled', 'commerce_state' => 'idle', 'requires_confirmation' => false]);
            }

            return $this->commercePayload('idle', 'Cancelled. Tell me what you want to order next.', null);
        }

        if ($draft && $draft->commerce_state === 'awaiting_confirmation' && $this->isConfirmationPhrase($normalized)) {
            $placed = $this->placeDraftOrder($request, $draft, $request->input('idempotency_key'));
            if ($placed instanceof JsonResponse) {
                $data = $placed->getData(true);
                return [
                    'commerce_state' => ($data['success'] ?? false) ? 'order_placed' : 'failed',
                    'reply' => ($data['success'] ?? false)
                        ? 'Your order is confirmed. I am taking you to tracking now.'
                        : ($data['message'] ?? 'I could not place the order.'),
                    'required_slots' => [],
                    'draft' => $this->draftPayload($draft->fresh()),
                    'quote' => $draft->fresh()?->quote,
                    'cards' => [],
                    'actions' => ['navigate' => 'order_confirmation'],
                    'requires_confirmation' => false,
                    'order' => $data['data'] ?? null,
                ];
            }
        }

        $slots = $this->extractCommerceSlots($message, $draft?->slots ?? []);
        $intent = $this->inferIntent($message);

        if ($intent === 'coupon' && $draft) {
            return $this->applyBestCouponToDraft($request, $draft);
        }

        if ($intent === 'reorder') {
            return $this->buildReorderDraft($request, $session);
        }

        if (($slots['food_query'] ?? '') === '' || ($slots['food_query'] ?? 'food') === 'food') {
            $draft = $this->saveDraft($session, $draft, [
                'commerce_state' => 'collecting_intent',
                'intent' => 'order_food',
                'slots' => $slots,
                'requires_confirmation' => false,
            ]);

            return $this->commercePayload(
                'collecting_intent',
                'What would you like to order?',
                $draft,
                ['food_query']
            );
        }

        $draft = $this->saveDraft($session, $draft, [
            'commerce_state' => 'searching_items',
            'intent' => 'order_food',
            'order_type' => $slots['order_type'],
            'payment_method' => $slots['payment_method'] ?? 'cod',
            'slots' => $slots,
            'requires_confirmation' => false,
        ]);

        $cards = $this->findOrderCandidates($request, $slots);
        if (count($cards) === 0) {
            $draft->update([
                'commerce_state' => 'failed',
                'cards' => [],
                'requires_confirmation' => false,
            ]);

            return $this->commercePayload(
                'failed',
                "I checked live menus, but I could not find {$slots['food_query']} available right now.",
                $draft,
                [],
                []
            );
        }

        $selected = $this->selectCandidate($normalized, $cards);
        $restaurant = $selected['restaurant'] ?? null;
        if (! $restaurant) {
            return $this->commercePayload(
                'handoff_required',
                'I found options, but store details were incomplete. Please choose from the options shown.',
                $draft,
                ['restaurant'],
                $cards
            );
        }

        if ($slots['order_type'] === 'delivery' && empty($slots['address_id'])) {
            $address = $this->defaultAddress($request);
            if ($address) {
                $slots['address_id'] = $address->id;
                $slots['address_label'] = $this->addressLabel($address);
            }
        }

        $items = [[
            'id' => $selected['id'],
            'menu_item_id' => $selected['id'],
            'name' => $selected['name'],
            'quantity' => (int) ($slots['quantity'] ?? 1),
            'price' => $selected['price'],
        ]];

        $draft = $this->saveDraft($session, $draft, [
            'restaurant_id' => $restaurant['id'],
            'commerce_state' => 'building_draft',
            'order_type' => $slots['order_type'],
            'address_id' => $slots['address_id'] ?? null,
            'payment_method' => $slots['payment_method'] ?? 'cod',
            'items' => $items,
            'slots' => $slots,
            'cards' => $cards,
            'requires_confirmation' => false,
        ]);

        if ($slots['order_type'] === 'delivery' && empty($slots['address_id'])) {
            $draft->update(['commerce_state' => 'collecting_slots']);

            return $this->commercePayload(
                'collecting_slots',
                'I found the item. Which saved address should I deliver to?',
                $draft,
                ['address'],
                $cards
            );
        }

        return $this->quoteDraft($request, $draft, true);
    }

    private function buildReorderDraft(Request $request, AssistantSession $session): array
    {
        $order = Order::with('orderItems.menuItem', 'restaurant')
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->first();

        if (! $order || ! $order->restaurant) {
            return $this->commercePayload('failed', 'I could not find a previous order to repeat.', null);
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

        if (count($items) === 0) {
            return $this->commercePayload('failed', 'Your previous items are not available right now.', null);
        }

        $orderType = $order->order_type ?? 'delivery';
        $address = $orderType === 'delivery' ? $this->defaultAddress($request) : null;
        if ($orderType === 'delivery' && ! $address) {
            $orderType = 'takeaway';
        }

        $draft = $this->saveDraft($session, $this->activeDraft($session), [
            'restaurant_id' => $order->restaurant_id,
            'commerce_state' => 'building_draft',
            'intent' => 'reorder',
            'order_type' => $orderType,
            'address_id' => $address?->id,
            'payment_method' => 'cod',
            'items' => $items,
            'slots' => [
                'food_query' => 'last order',
                'quantity' => 1,
                'order_type' => $orderType,
                'address_id' => $address?->id,
                'payment_method' => 'cod',
            ],
            'cards' => [],
            'requires_confirmation' => false,
        ]);

        return $this->quoteDraft($request, $draft, true);
    }

    private function applyBestCouponToDraft(Request $request, AssistantOrderDraft $draft): array
    {
        if (! $draft->restaurant_id || empty($draft->items)) {
            return $this->commercePayload(
                'collecting_slots',
                'I can apply the best coupon after I prepare your order draft.',
                $draft,
                ['items']
            );
        }

        $subtotal = collect($draft->items)->sum(fn ($item) => ((float) ($item['price'] ?? 0)) * ((int) ($item['quantity'] ?? 1)));
        $couponRequest = Request::create('/assistant/coupon/apply-best', 'POST', [
            'restaurant_id' => $draft->restaurant_id,
            'subtotal' => $subtotal,
            'session_uuid' => $draft->session?->uuid,
        ]);
        $couponRequest->setUserResolver(fn () => $request->user());
        $coupon = $this->applyBestCoupon($couponRequest)['coupon'] ?? null;

        if (! $coupon) {
            return $this->commercePayload(
                $draft->commerce_state,
                'No valid coupon is available for this draft right now.',
                $draft
            );
        }

        $draft->update(['coupon_code' => $coupon['code'], 'requires_confirmation' => false]);

        return $this->quoteDraft($request, $draft->fresh(), true, "I applied coupon {$coupon['code']} and refreshed your total.");
    }

    private function quoteDraft(Request $request, AssistantOrderDraft $draft, bool $askConfirmation, ?string $prefix = null): array
    {
        $draft->update(['commerce_state' => 'quoting_order']);
        $payload = $this->orderPayloadFromDraft($draft);
        $summaryRequest = Request::create('/api/orders/summary', 'POST', $payload);
        $summaryRequest->setUserResolver(fn () => $request->user());
        $summary = app(\App\Http\Controllers\Api\OrderController::class)->summary($summaryRequest);
        $data = $summary instanceof JsonResponse ? $summary->getData(true) : [];

        if (! ($data['success'] ?? false)) {
            $draft->update([
                'commerce_state' => 'collecting_slots',
                'quote' => null,
                'requires_confirmation' => false,
            ]);

            return $this->commercePayload(
                'collecting_slots',
                $data['message'] ?? 'I need one more detail before I can quote this order.',
                $draft->fresh(),
                ['checkout_detail']
            );
        }

        $quote = $data['data'] ?? [];
        $time = $draft->order_type === 'takeaway'
            ? $this->calculateTakeawayTime($this->toolRequest($request, [
                'restaurant_id' => $draft->restaurant_id,
                'menu_item_ids' => collect($draft->items)->pluck('id')->all(),
                'session_uuid' => $draft->session?->uuid,
            ]))
            : $this->deliveryEtaForDraft($request, $draft);
        $quote['fulfillment'] = $time;

        $draft->update([
            'commerce_state' => $askConfirmation ? 'awaiting_confirmation' : 'quoting_order',
            'quote' => $quote,
            'quote_expires_at' => now()->addMinutes(3),
            'requires_confirmation' => $askConfirmation,
        ]);

        $draft = $draft->fresh();
        $reply = $prefix ? $prefix . ' ' : '';
        $reply .= $this->summaryReply($draft);

        return $this->commercePayload(
            $draft->commerce_state,
            $reply,
            $draft,
            [],
            $draft->cards ?? []
        );
    }

    private function placeDraftOrder(Request $request, AssistantOrderDraft $draft, ?string $idempotencyKey = null): mixed
    {
        if ($draft->status === 'ordered' && $draft->order_id) {
            return response()->json([
                'success' => true,
                'data' => ['order_id' => $draft->order_id],
                'message' => 'Order already placed for this voice draft.',
            ]);
        }

        if (! in_array($draft->commerce_state, ['awaiting_confirmation', 'confirmation_required'], true) || ! $draft->requires_confirmation) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'This voice order is not ready for confirmation yet.',
            ], 422));
        }

        if (! $draft->quote_expires_at || $draft->quote_expires_at->isPast()) {
            $this->quoteDraft($request, $draft, true, 'Prices may have changed, so I refreshed the quote.');
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Quote refreshed. Please confirm again.',
            ], 409));
        }

        if ($idempotencyKey && $draft->idempotency_key === $idempotencyKey && $draft->order_id) {
            return response()->json([
                'success' => true,
                'data' => ['order_id' => $draft->order_id],
                'message' => 'Order already placed for this confirmation.',
            ]);
        }

        $draft->update([
            'commerce_state' => 'placing_order',
            'confirmed_at' => now(),
            'idempotency_key' => $idempotencyKey,
        ]);

        $payload = $this->orderPayloadFromDraft($draft->fresh()) + [
            'payment_method' => $draft->payment_method ?: 'cod',
        ];
        $orderRequest = Request::create('/api/orders', 'POST', $payload);
        $orderRequest->setUserResolver(fn () => $request->user());

        $this->logTool($request, 'order_confirm', $payload, ['confirmed' => true]);

        $response = app(\App\Http\Controllers\Api\OrderController::class)->store($orderRequest);
        $data = $response instanceof JsonResponse ? $response->getData(true) : [];

        if ($data['success'] ?? false) {
            $orderId = data_get($data, 'data.order.id') ?? data_get($data, 'data.id') ?? data_get($data, 'data.order_id');
            $draft->update([
                'status' => 'ordered',
                'commerce_state' => 'order_placed',
                'order_id' => $orderId,
                'requires_confirmation' => false,
            ]);
        } else {
            $draft->update([
                'commerce_state' => 'failed',
                'requires_confirmation' => false,
            ]);
        }

        return $response;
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

    private function extractCommerceSlots(string $message, array $existing = []): array
    {
        $normalized = Str::lower($message);
        $orderType = $existing['order_type'] ?? 'delivery';
        if (str_contains($normalized, 'takeaway') || str_contains($normalized, 'pickup') || str_contains($normalized, 'pick up')) {
            $orderType = 'takeaway';
        }
        if (str_contains($normalized, 'delivery') || str_contains($normalized, 'deliver')) {
            $orderType = 'delivery';
        }

        return array_filter([
            'food_query' => $this->extractFoodQuery($message),
            'quantity' => $this->extractQuantity($message) ?? ($existing['quantity'] ?? 1),
            'budget' => $this->extractBudget($message) ?? ($existing['budget'] ?? null),
            'order_type' => $orderType,
            'address_id' => $existing['address_id'] ?? null,
            'address_label' => $existing['address_label'] ?? null,
            'payment_method' => $this->extractPaymentMethod($message) ?? ($existing['payment_method'] ?? 'cod'),
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function findOrderCandidates(Request $request, array $slots): array
    {
        $toolRequest = Request::create('/assistant/search-food', 'POST', [
            'query' => $slots['food_query'],
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
            'budget' => $slots['budget'] ?? null,
            'takeaway' => ($slots['order_type'] ?? 'delivery') === 'takeaway',
            'limit' => 5,
        ]);
        $toolRequest->setUserResolver(fn () => $request->user());

        return $this->searchFood($toolRequest)['items'] ?? [];
    }

    private function selectCandidate(string $normalizedMessage, array $cards): array
    {
        if (str_contains($normalizedMessage, 'cheapest') || str_contains($normalizedMessage, 'sasta')) {
            return collect($cards)->sortBy(fn ($card) => (float) ($card['price'] ?? PHP_INT_MAX))->first() ?? $cards[0];
        }

        if (str_contains($normalizedMessage, 'fastest') || str_contains($normalizedMessage, 'jaldi')) {
            return collect($cards)->sortBy(fn ($card) => (int) ($card['preparation_time'] ?? 999))->first() ?? $cards[0];
        }

        if (preg_match('/\b(second|2nd|two)\b/', $normalizedMessage) && isset($cards[1])) {
            return $cards[1];
        }
        if (preg_match('/\b(third|3rd|three)\b/', $normalizedMessage) && isset($cards[2])) {
            return $cards[2];
        }

        return $cards[0];
    }

    private function defaultAddress(Request $request): ?Address
    {
        return Address::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->latest()
            ->first();
    }

    private function orderPayloadFromDraft(AssistantOrderDraft $draft): array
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

    private function deliveryEtaForDraft(Request $request, AssistantOrderDraft $draft): ?array
    {
        $address = $draft->address_id ? Address::find($draft->address_id) : null;
        if (! $address || $address->latitude === null || $address->longitude === null) {
            return null;
        }

        return $this->calculateDeliveryEta($this->toolRequest($request, [
            'restaurant_id' => $draft->restaurant_id,
            'lat' => $address->latitude,
            'lng' => $address->longitude,
            'session_uuid' => $draft->session?->uuid,
        ]));
    }

    private function toolRequest(Request $request, array $payload): Request
    {
        $toolRequest = Request::create('/assistant/tool', 'POST', $payload);
        $toolRequest->setUserResolver(fn () => $request->user());
        return $toolRequest;
    }

    private function commercePayload(
        string $state,
        string $reply,
        ?AssistantOrderDraft $draft,
        array $requiredSlots = [],
        array $cards = []
    ): array {
        return [
            'commerce_state' => $state,
            'reply' => $reply,
            'required_slots' => $requiredSlots,
            'draft' => $this->draftPayload($draft),
            'quote' => $draft?->quote,
            'cards' => $cards,
            'actions' => $this->actionsForState($state, $draft),
            'requires_confirmation' => (bool) ($draft?->requires_confirmation ?? false),
        ];
    }

    private function draftPayload(?AssistantOrderDraft $draft): ?array
    {
        if (! $draft) {
            return null;
        }

        $restaurant = $draft->restaurant_id ? Restaurant::find($draft->restaurant_id) : null;
        $address = $draft->address_id ? Address::find($draft->address_id) : null;

        return [
            'id' => $draft->id,
            'uuid' => $draft->uuid,
            'status' => $draft->status,
            'commerce_state' => $draft->commerce_state,
            'intent' => $draft->intent,
            'restaurant' => $restaurant ? $this->restaurantCard($restaurant, []) : null,
            'items' => $draft->items ?? [],
            'order_type' => $draft->order_type,
            'address' => $address ? [
                'id' => $address->id,
                'label' => $address->name ?: 'Saved address',
                'address' => $this->addressLabel($address),
                'latitude' => $address->latitude,
                'longitude' => $address->longitude,
            ] : null,
            'payment_method' => $draft->payment_method,
            'coupon_code' => $draft->coupon_code,
            'quote_expires_at' => $draft->quote_expires_at?->toIso8601String(),
            'requires_confirmation' => (bool) $draft->requires_confirmation,
            'order_id' => $draft->order_id,
        ];
    }

    private function actionsForState(string $state, ?AssistantOrderDraft $draft): array
    {
        $actions = [];
        if ($draft) {
            $actions[] = ['type' => 'cancel_draft', 'draft_id' => $draft->id];
        }
        if ($state === 'awaiting_confirmation' && $draft) {
            $actions[] = ['type' => 'confirm_order', 'draft_id' => $draft->id];
        }
        if ($state === 'order_placed') {
            $actions[] = ['type' => 'navigate', 'target' => 'order_confirmation'];
        }

        return $actions;
    }

    private function summaryReply(AssistantOrderDraft $draft): string
    {
        $restaurant = $draft->restaurant_id ? Restaurant::find($draft->restaurant_id) : null;
        $items = collect($draft->items ?? [])
            ->map(fn ($item) => "{$item['quantity']} x {$item['name']}")
            ->implode(', ');
        $quote = $draft->quote ?? [];
        $total = $quote['total'] ?? null;
        $mode = $draft->order_type === 'takeaway' ? 'takeaway' : 'delivery';
        $time = data_get($quote, 'fulfillment.pickup_ready_label')
            ?? data_get($quote, 'fulfillment.eta_label')
            ?? null;
        $coupon = $draft->coupon_code ? " Coupon {$draft->coupon_code} is applied." : '';
        $timeText = $time ? " Estimated time is {$time}." : '';
        $totalText = $total !== null ? ' Total is ' . AppSetting::sanitizedCurrencySymbol() . $total . '.' : '';

        return "I prepared your {$mode} draft from {$restaurant?->name}: {$items}.{$coupon}{$totalText}{$timeText} Say confirm to place the order, or say cancel.";
    }

    private function addressLabel(Address $address): string
    {
        return trim(implode(', ', array_filter([
            $address->address,
            $address->city,
            $address->pincode,
        ])));
    }

    private function isConfirmationPhrase(string $message): bool
    {
        $normalized = Str::lower($message);
        return str_contains($normalized, 'confirm')
            || str_contains($normalized, 'place order')
            || str_contains($normalized, 'haan')
            || str_contains($normalized, 'yes')
            || str_contains($normalized, 'ok order');
    }

    private function isCancelPhrase(string $message): bool
    {
        return str_contains($message, 'cancel')
            || str_contains($message, 'stop')
            || str_contains($message, 'ruk')
            || str_contains($message, 'mat karo');
    }

    private function extractQuantity(string $message): ?int
    {
        $normalized = Str::lower($message);
        if (preg_match('/\b([1-9]\d?)\s*(?:x|pcs?|pieces?|plate|plates|item|items)?\b/', $normalized, $matches)) {
            $quantity = (int) $matches[1];
            return $quantity <= 20 ? $quantity : null;
        }

        foreach (['one' => 1, 'ek' => 1, 'two' => 2, 'do' => 2, 'three' => 3, 'teen' => 3, 'four' => 4] as $word => $qty) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/', $normalized)) {
                return $qty;
            }
        }

        return null;
    }

    private function extractPaymentMethod(string $message): ?string
    {
        $normalized = Str::lower($message);
        if (str_contains($normalized, 'wallet')) {
            return 'wallet';
        }
        if (str_contains($normalized, 'upi')) {
            return 'upi';
        }
        if (str_contains($normalized, 'card')) {
            return 'card';
        }
        if (str_contains($normalized, 'cash') || str_contains($normalized, 'cod')) {
            return 'cod';
        }

        return null;
    }

    private function recommendFromMessage(Request $request, string $message): array
    {
        $food = $this->extractFoodQuery($message);
        $toolRequest = Request::create('/assistant/search-food', 'POST', [
            'query' => $food,
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
            'budget' => $this->extractBudget($message),
            'takeaway' => str_contains(Str::lower($message), 'takeaway'),
            'limit' => 5,
        ]);
        $toolRequest->setUserResolver(fn () => $request->user());

        $result = $this->searchFood($toolRequest);
        $first = $result['items'][0] ?? null;
        if (! $first) {
            return [
                'reply' => "I checked live menu availability, but I couldn't find {$food} available right now.",
                'cards' => [],
            ];
        }

        return [
            'reply' => "I found {$first['name']} at {$first['restaurant']['name']} for " . AppSetting::sanitizedCurrencySymbol() . $first['price'] . '. It is available now, so I can prepare the cart if you want.',
            'cards' => $result['items'],
            'intent' => 'recommendation',
        ];
    }

    private function resolveSession(Request $request): AssistantSession
    {
        $this->cleanupInactiveSessions($request);

        if ($request->filled('session_uuid')) {
            $session = AssistantSession::where('uuid', $request->input('session_uuid'))
                ->where('user_id', $request->user()->id)
                ->where('status', 'active')
                ->first();
            if ($session) {
                return $session;
            }
        }

        return $this->startSession($request);
    }

    private function cleanupInactiveSessions(Request $request): void
    {
        AssistantSession::where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->where('last_activity_at', '<=', now()->subHours(4))
            ->update(['status' => 'inactive']);
    }

    private function logTool(Request $request, string $tool, array $arguments, array $summary): void
    {
        $session = $request->filled('session_uuid')
            ? AssistantSession::where('uuid', $request->input('session_uuid'))->where('user_id', $request->user()?->id)->first()
            : null;

        if (! $session) {
            return;
        }

        AssistantToolCall::create([
            'assistant_session_id' => $session->id,
            'user_id' => $request->user()->id,
            'tool_name' => $tool,
            'arguments' => $arguments,
            'result_summary' => $summary,
            'status' => 'succeeded',
        ]);
    }

    private function inferIntent(string $message): string
    {
        $normalized = Str::lower($message);
        if (str_contains($normalized, 'repeat') || str_contains($normalized, 'last order') || str_contains($normalized, 'kal wala')) {
            return 'reorder';
        }
        if (str_contains($normalized, 'coupon')) {
            return 'coupon';
        }
        return 'recommendation';
    }

    private function extractFoodQuery(string $message): string
    {
        foreach (['pizza', 'burger', 'biryani', 'wrap', 'paneer', 'chicken', 'dosa', 'idli', 'coffee', 'tea'] as $food) {
            if (str_contains(Str::lower($message), $food)) {
                return $food;
            }
        }

        return trim($message) !== '' ? Str::limit(trim($message), 60, '') : 'food';
    }

    private function extractBudget(string $message): ?float
    {
        if (preg_match('/(?:₹|rs\.?|inr)?\s*(\d{2,5})/i', $message, $matches)) {
            return (float) $matches[1];
        }

        return null;
    }

    private function foodCard(MenuItem $item, array $context): array
    {
        return [
            'id' => $item->id,
            'restaurant_id' => $item->restaurant_id,
            'name' => $item->name,
            'description' => $item->description,
            'is_available' => (bool) $item->is_orderable_now,
            'is_orderable_now' => (bool) $item->is_orderable_now,
            'availability_status' => $item->is_orderable_now ? 'available' : ($item->restaurant?->isOpenNow() ? 'item_unavailable' : 'restaurant_closed'),
            'price' => $item->final_price,
            'discounted_price' => $item->discounted_price !== null ? (float) $item->discounted_price : null,
            'diet_label' => $item->diet_label,
            'is_veg' => (bool) $item->is_veg,
            'is_spicy' => (bool) $item->is_spicy,
            'preparation_time' => (int) ($item->preparation_time ?? $item->restaurant?->order_lead_time ?? 20),
            'images' => array_values(array_filter([$item->image_url])),
            'image_url' => $item->image_url,
            'variants' => $item->variants ?? [],
            'add_ons' => $item->add_ons ?? [],
            'restaurant' => $item->restaurant ? $this->restaurantCard($item->restaurant, $context) : null,
        ];
    }

    private function restaurantCard(Restaurant $restaurant, array $context): array
    {
        return [
            'id' => $restaurant->id,
            'name' => $restaurant->name,
            'slug' => $restaurant->slug,
            'address' => $restaurant->address,
            'city' => $restaurant->city,
            'state' => $restaurant->state,
            'pincode' => $restaurant->pincode,
            'email' => $restaurant->email,
            'phone' => $restaurant->phone,
            'rating' => (float) ($restaurant->rating ?? 0),
            'is_open' => $restaurant->isOpenNow(),
            'is_open_now' => $restaurant->isOpenNow(),
            'accepts_delivery' => $restaurant->acceptsService('delivery'),
            'accepts_takeaway' => $restaurant->acceptsService('takeaway'),
            'restaurant_type' => $restaurant->restaurant_type,
            'delivery_radius' => (float) ($restaurant->delivery_radius ?? 0),
            'delivery_time' => (int) ($restaurant->delivery_time ?? 30),
            'preparation_time' => (int) ($restaurant->order_lead_time ?? 20),
            'preparation_minutes' => (int) ($restaurant->order_lead_time ?? 20),
            'min_order_amount' => (float) ($restaurant->min_order_amount ?? 0),
            'delivery_fee' => (float) ($restaurant->delivery_fee ?? 0),
            'latitude' => $restaurant->latitude !== null ? (float) $restaurant->latitude : null,
            'longitude' => $restaurant->longitude !== null ? (float) $restaurant->longitude : null,
            'logo_image' => MediaStorage::url($restaurant->logo_image),
            'banner_image' => MediaStorage::url($restaurant->banner_image),
            'created_at' => optional($restaurant->created_at)->toIso8601String(),
        ];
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

    private function decodeMemoryValue(?string $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    private function settingBool(string $key, bool $default): bool
    {
        $value = AppSetting::getValue($key, $default ? '1' : '0');
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
