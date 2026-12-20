<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\AssistantMemory;
use App\Models\AssistantSession;
use App\Models\AssistantUsageLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GeminiLiveGatewayService
{
    public function __construct(private readonly AssistantUsageService $usage)
    {
    }

    public function conversationalReply(string $userMessage, array $assistantPayload, ?AssistantSession $session = null): ?string
    {
        $apiKey = trim((string) AppSetting::getValue('assistant_gemini_api_key', ''));
        $baseReply = trim((string) ($assistantPayload['reply'] ?? ''));
        if ($apiKey === '' || $baseReply === '') {
            return null;
        }

        $language = (string) ($assistantPayload['language'] ?? 'en');
        // Keep context concise: last 4 messages, max 160 chars each (saves up to 80% prompt tokens)
        $conversationExamples = $session?->messages()
            ->latest()
            ->limit(4)
            ->get(['role', 'content', 'language'])
            ->reverse()
            ->map(fn ($message) => [
                'role' => $message->role,
                'text' => Str::limit((string) $message->content, 160),
            ])
            ->values()
            ->all() ?? [];

        // Filter only active, non-empty user preferences
        $rawMemory = $session
            ? AssistantMemory::where('user_id', $session->user_id)
                ->whereIn('key', [
                    'preferred_language', 'default_payment_method', 'favourite_restaurants',
                    'favourite_dishes', 'veg_preference', 'spice_level', 'budget_range',
                ])
                ->pluck('value', 'key')
                ->all()
            : [];
        $memory = array_filter($rawMemory, fn ($v) => ! empty($v));

        $prompt = implode("\n", array_filter([
            'You are a food concierge voice assistant. Rephrase the approved reply into 1-2 natural spoken sentences.',
            'Language: ' . $language . '. Keep exact prices, item names, and numbers unchanged. Return plain text only.',
            'User: ' . $userMessage,
            'Approved reply: ' . $baseReply,
            $conversationExamples !== [] ? 'Recent context: ' . json_encode($conversationExamples, JSON_UNESCAPED_UNICODE) : null,
            $memory !== [] ? 'User preferences: ' . json_encode($memory, JSON_UNESCAPED_UNICODE) : null,
        ]));

        $configured = $this->normalizeModelName((string) AppSetting::getValue('assistant_text_model', ''));
        // Prioritize lightweight, cost-effective models (gemini-2.0-flash-lite)
        $models = array_values(array_unique(array_filter([
            $configured,
            'models/gemini-2.0-flash-lite-001',
            'models/gemini-2.0-flash-lite',
            'models/gemini-2.0-flash',
        ])));

        try {
            foreach (array_slice($models, 0, 2) as $model) {
                $response = Http::timeout(8)->post(
                    'https://generativelanguage.googleapis.com/v1beta/' . $model . ':generateContent?key=' . urlencode($apiKey),
                    [
                        'systemInstruction' => ['parts' => [['text' => 'You are a warm, concise food delivery voice concierge. Output 1-2 short sentences.']]],
                        'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                        'generationConfig' => [
                            'temperature' => 0.4,
                            'maxOutputTokens' => 120,
                        ],
                    ]
                );

                if ($response->successful()) {
                    $reply = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text'));
                    if ($reply !== '' && mb_strlen($reply) <= 600) {
                        return trim($reply, " \t\n\r\0\x0B\"'");
                    }
                }

                if (! in_array($response->status(), [404, 429, 503], true)) {
                    break;
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('Gemini conversational reply failed.', ['message' => $exception->getMessage()]);
        }

        return null;
    }

    public function isConfigured(): bool
    {
        return trim((string) AppSetting::getValue('assistant_gemini_api_key', '')) !== '';
    }

    public function health(): array
    {
        return [
            'gemini_configured' => $this->isConfigured(),
            'gemini_generation_ready' => $this->isConfigured(),
            'voice_tts_available' => true,
            'gemini_live_available' => $this->isConfigured(),
            'wake_word_available' => [
                'foreground' => false,
                'android_background_opt_in' => false,
                'ios_background' => false,
            ],
        ];
    }

    public function createSessionToken(AssistantSession $session, ?string $requestedModel = null): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('Gemini Live is not configured. Add the API key in AI Assistant settings.');
        }

        $usageSummary = $this->usage->summary($session->user);
        if (($usageSummary['remaining_free_seconds'] ?? 0) <= 0 || ($usageSummary['session_limit_minutes'] ?? 0) <= 0) {
            AssistantUsageLog::create([
                'assistant_session_id' => $session->id,
                'user_id' => $session->user_id,
                'event' => 'live_access_denied',
                'metadata' => ['reason' => 'free_minutes_or_session_limit_exhausted'],
            ]);
            throw new \RuntimeException('Free Gemini minutes are exhausted. AI Assistant fallback is ready.');
        }
        $apiKey = trim((string) AppSetting::getValue('assistant_gemini_api_key', ''));
        $model = $this->liveModel($requestedModel);
        $expiresAt = now()->addMinutes(30);
        $newSessionExpiresAt = now()->addMinute();
        $setup = $this->liveSetup($model, $session, false);
        try {
            $response = Http::timeout(20)->post(
                'https://generativelanguage.googleapis.com/v1alpha/auth_tokens?key=' . urlencode($apiKey),
                [
                    'uses' => 1,
                    'expireTime' => $expiresAt->toRfc3339String(),
                    'newSessionExpireTime' => $newSessionExpiresAt->toRfc3339String(),
                ]
            );
        } catch (\Throwable $exception) {
            AssistantUsageLog::create([
                'assistant_session_id' => $session->id,
                'user_id' => $session->user_id,
                'event' => 'live_token_failed',
                'metadata' => ['reason' => 'connection_failed', 'message' => Str::limit($exception->getMessage(), 240)],
            ]);
            throw new \RuntimeException('Gemini Live session could not be created right now.');
        }

        if (! $response->successful() || ! $response->json('name')) {
            AssistantUsageLog::create([
                'assistant_session_id' => $session->id,
                'user_id' => $session->user_id,
                'event' => 'live_token_failed',
                'metadata' => [
                    'status' => $response->status(),
                    'message' => Str::limit((string) data_get($response->json(), 'error.message'), 240),
                ],
            ]);
            Log::warning('Gemini Live token provisioning failed.', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
            $upstreamMessage = trim((string) data_get($response->json(), 'error.message'));
            $safeDetail = $upstreamMessage !== '' ? ' ' . Str::limit($upstreamMessage, 240) : '';
            throw new \RuntimeException('Gemini Live session could not be created. HTTP ' . $response->status() . $safeDetail);
        }

        $entitlement = $this->usage->reserveForSession($session);
        if (($entitlement['reserved_free_seconds'] ?? 0) <= 0) {
            throw new \RuntimeException('Free Gemini minutes are exhausted. AI Assistant fallback is ready.');
        }

        return [
            'token' => $response->json('name'),
            'websocket_url' => 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1alpha.GenerativeService.BidiGenerateContentConstrained',
            'expires_at' => $expiresAt->toIso8601String(),
            'new_session_expires_at' => $newSessionExpiresAt->toIso8601String(),
            'session_uuid' => $session->uuid,
            'model' => $model,
            'setup' => $setup,
            'input_audio' => ['mime_type' => 'audio/pcm;rate=16000', 'sample_rate' => 16000, 'channels' => 1],
            'output_audio' => ['mime_type' => 'audio/pcm;rate=24000', 'sample_rate' => 24000, 'channels' => 1],
            'relay_required' => false,
            'usage' => $entitlement,
            'fallback_at' => $entitlement['fallback_at'],
        ];
    }

    private function liveModel(?string $requestedModel = null): string
    {
        $requestedModel = preg_replace('#^models/#', '', trim((string) $requestedModel)) ?: '';
        $allowed = [
            'gemini-3.1-flash-live-preview',
            'gemini-2.5-flash-native-audio-preview-12-2025',
        ];
        if (in_array($requestedModel, $allowed, true)) {
            return $requestedModel;
        }
        $configured = trim((string) AppSetting::getValue('assistant_voice_model', ''));
        $configured = preg_replace('#^models/#', '', $configured) ?: '';
        return str_contains($configured, 'live') ? $configured : 'gemini-3.1-flash-live-preview';
    }

    private function liveSetup(string $model, AssistantSession $session, bool $includePrivateAdminPrompt = true): array
    {
        $adminPrompt = trim((string) AppSetting::getValue('assistant_system_prompt', ''));
        $rawMemory = AssistantMemory::where('user_id', $session->user_id)
            ->whereIn('key', [
                'preferred_language', 'default_payment_method', 'favourite_restaurants',
                'favourite_dishes', 'veg_preference', 'spice_level', 'budget_range',
            ])
            ->pluck('value', 'key')
            ->all();
        $memory = array_filter($rawMemory, fn ($v) => ! empty($v));

        $recentConversation = $session->messages()
            ->latest()
            ->limit(3)
            ->get(['role', 'content'])
            ->reverse()
            ->map(fn ($message) => ['role' => $message->role, 'text' => Str::limit((string) $message->content, 120)])
            ->values()
            ->all();

        $appName = AppSetting::getValue('app_name', config('app.name', 'App'));
        $instruction = implode("\n", array_filter([
            "You are the voice concierge for {$appName}.",
            'Respond in 1-2 short, spoken conversational sentences. Never give long lists or robotic answers.',
            'Never invent dishes, prices, discounts, or delivery status. Always rely strictly on tool results.',
            'In food search, name the top 2-3 dishes and ask for preference. Speak prices in local currency words.',
            'Order flow: search -> customize/add -> address consent -> payment choice -> explicit final confirmation.',
            'Before confirming an order, ensure delivery address and payment method are selected.',
            'Detect the user\'s language and respond naturally in that language.',
            $memory !== [] ? 'User preferences: ' . json_encode($memory, JSON_UNESCAPED_UNICODE) : null,
            $recentConversation !== [] ? 'Recent context: ' . json_encode($recentConversation, JSON_UNESCAPED_UNICODE) : null,
            $includePrivateAdminPrompt ? $adminPrompt : null,
        ]));

        return [
            'model' => 'models/' . $model,
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
            ],
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'tools' => [['functionDeclarations' => $this->liveTools()]],
            'inputAudioTranscription' => new \stdClass(),
            'outputAudioTranscription' => new \stdClass(),
        ];
    }

    private function liveTools(): array
    {
        $object = fn (array $properties = [], array $required = []) => array_filter([
            'type' => 'OBJECT', 'properties' => $properties, 'required' => $required,
        ]);
        $string = fn (string $description) => ['type' => 'STRING', 'description' => $description];
        $integer = fn (string $description) => ['type' => 'INTEGER', 'description' => $description];

        return [
            // Consolidated domain tools (lean, token-efficient schemas)
            ['name' => 'search_catalog', 'description' => 'Search food items or restaurants.', 'parameters' => $object(['query' => $string('Dish or cuisine query.'), 'type' => $string('food or restaurant'), 'restaurant_id' => $integer('Optional store ID.')])],
            ['name' => 'manage_cart', 'description' => 'Add to or view active order draft.', 'parameters' => $object(['action' => $string('add, view, or clear'), 'item_id' => $integer('Menu item ID.'), 'quantity' => $integer('Quantity (default 1).')])],
            ['name' => 'select_delivery', 'description' => 'Manage delivery address or location.', 'parameters' => $object(['action' => $string('list, select, or current_location'), 'address_id' => $integer('Address ID to select.')])],
            ['name' => 'select_payment', 'description' => 'Get payment options or wallet balance, or select method.', 'parameters' => $object(['action' => $string('options, wallet, or select'), 'payment_method' => $string('Method ID (wallet, cod, upi, card).')])],
            ['name' => 'confirm_order', 'description' => 'Place active draft order after explicit user confirmation.', 'parameters' => $object(['draft_id' => $integer('Draft ID to confirm.'), 'confirmation_phrase' => $string('User confirmation words.')], ['draft_id'])],
            ['name' => 'order_inquiry', 'description' => 'Check order status or view recent orders.', 'parameters' => $object(['type' => $string('status or recent')])],

            // Legacy backward compatibility
            ['name' => 'search_menu', 'description' => 'Search menu items.', 'parameters' => $object(['query' => $string('Dish query.'), 'restaurant_id' => $integer('Store ID.'), 'limit' => $integer('Max results.')])],
            ['name' => 'add_to_order_draft', 'description' => 'Add menu item to draft.', 'parameters' => $object(['item_id' => $integer('Item ID.'), 'quantity' => $integer('Quantity.')], ['item_id', 'quantity'])],
            ['name' => 'view_order_draft', 'description' => 'View active order draft.', 'parameters' => $object()],
            ['name' => 'recent_orders', 'description' => 'Get recent order list.', 'parameters' => $object()],
            ['name' => 'order_status', 'description' => 'Track latest order status.', 'parameters' => $object()],
        ];
    }

    public function testConnection(): array
    {
        $apiKey = trim((string) AppSetting::getValue('assistant_gemini_api_key', ''));
        if ($apiKey === '') {
            return [
                'ok' => false,
                'message' => 'Gemini API key is not configured.',
            ];
        }

        try {
            $modelsResponse = Http::timeout(12)->get(
                'https://generativelanguage.googleapis.com/v1beta/models',
                ['key' => $apiKey]
            );

            if (! $modelsResponse->successful()) {
                return [
                    'ok' => false,
                    'message' => 'Gemini API rejected the key or model list request. HTTP ' . $modelsResponse->status(),
                ];
            }

            $models = collect($modelsResponse->json('models', []));
            $candidateModels = $this->resolveTextGenerationModels($models->all());
            if ($candidateModels === []) {
                return [
                    'ok' => false,
                    'message' => 'Gemini model list works, but no generateContent-capable model was returned for this key.',
                    'models' => $models->pluck('name')->take(5)->values()->all(),
                ];
            }

            $generateResponse = null;
            $testedModels = [];
            foreach ($candidateModels as $model) {
                $testedModels[] = $model;
                $generateResponse = Http::timeout(20)->post(
                    'https://generativelanguage.googleapis.com/v1beta/' . $model . ':generateContent?key=' . urlencode($apiKey),
                    [
                        'contents' => [[
                            'parts' => [[
                                'text' => 'Reply with exactly: Gemini assistant ready',
                            ]],
                        ]],
                    ]
                );

                if ($generateResponse->successful()) {
                    break;
                }

                if (! in_array($generateResponse->status(), [404, 429, 503], true)) {
                    break;
                }
            }
        } catch (\Throwable $exception) {
            return [
                'ok' => false,
                'message' => 'Gemini connection failed: ' . $exception->getMessage(),
            ];
        }

        if (! $modelsResponse->successful()) {
            return [
                'ok' => false,
                'message' => 'Gemini API rejected the key or model list request. HTTP ' . $modelsResponse->status(),
            ];
        }

        if (! $generateResponse || ! $generateResponse->successful()) {
            $status = $generateResponse?->status();
            $message = $status === 429
                ? 'Gemini model list works, but generation is rate-limited or quota-limited for the tested models. HTTP 429'
                : 'Gemini model list works, but generation failed for tested models. HTTP ' . ($status ?: 'unknown');

            return [
                'ok' => false,
                'message' => $message,
                'tested_models' => $testedModels,
                'models' => $models->pluck('name')->take(5)->values()->all(),
            ];
        }

        $modelNames = $models
            ->pluck('name')
            ->take(5)
            ->values()
            ->all();

        try {
            $liveTokenResponse = Http::timeout(20)->post(
                'https://generativelanguage.googleapis.com/v1alpha/auth_tokens?key=' . urlencode($apiKey),
                [
                    'uses' => 1,
                    'expireTime' => now()->addMinutes(2)->toRfc3339String(),
                    'newSessionExpireTime' => now()->addMinute()->toRfc3339String(),
                ]
            );
        } catch (\Throwable $exception) {
            return [
                'ok' => false,
                'message' => 'Gemini text generation works, but Live token testing failed: ' . $exception->getMessage(),
                'gemini_generation_ready' => true,
                'gemini_live_token_ready' => false,
                'models' => $modelNames,
            ];
        }

        if (! $liveTokenResponse->successful() || ! $liveTokenResponse->json('name')) {
            $detail = trim((string) data_get($liveTokenResponse->json(), 'error.message'));
            return [
                'ok' => false,
                'message' => 'Gemini text generation works, but this key cannot create a Live token. HTTP '
                    . $liveTokenResponse->status()
                    . ($detail !== '' ? ' ' . Str::limit($detail, 240) : ''),
                'gemini_generation_ready' => true,
                'gemini_live_token_ready' => false,
                'models' => $modelNames,
            ];
        }

        return [
            'ok' => true,
            'message' => 'Gemini API key is working. Text generation and Live token provisioning are reachable.',
            'gemini_generation_ready' => true,
            'gemini_live_token_ready' => true,
            'tested_model' => $model,
            'tested_models' => $testedModels,
            'models' => $modelNames,
            'generation_preview' => data_get($generateResponse->json(), 'candidates.0.content.parts.0.text'),
        ];
    }

    private function resolveTextGenerationModels(array $models): array
    {
        $configured = trim((string) AppSetting::getValue('assistant_text_model', ''));
        $normalizedConfigured = $this->normalizeModelName($configured);

        $generateModels = collect($models)
            ->filter(fn ($model) => in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true))
            ->values();

        $ordered = collect();
        if ($normalizedConfigured !== '') {
            $matched = $generateModels->first(fn ($model) => ($model['name'] ?? '') === $normalizedConfigured);
            if ($matched) {
                $ordered->push($matched['name']);
            }
        }

        $preferred = [
            'models/gemini-2.0-flash-lite-001',
            'models/gemini-2.0-flash',
            'models/gemini-2.0-flash-001',
            'models/gemini-2.5-flash',
            'models/gemini-1.5-flash',
            'models/gemini-1.5-flash-latest',
        ];

        foreach ($preferred as $name) {
            $matched = $generateModels->first(fn ($model) => ($model['name'] ?? '') === $name);
            if ($matched) {
                $ordered->push($matched['name']);
            }
        }

        return $ordered
            ->merge($generateModels->pluck('name'))
            ->filter()
            ->unique()
            ->take(5)
            ->values()
            ->all();
    }

    private function normalizeModelName(string $model): string
    {
        $model = trim($model);
        if ($model === '') {
            return '';
        }

        return str_starts_with($model, 'models/') ? $model : 'models/' . $model;
    }
}
