<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RazorpayGateway implements PaymentGatewayContract
{
    private const MIN_DYNAMIC_QR_CLOSE_BY_MINUTES = 3;
    private const MAX_DYNAMIC_QR_CLOSE_BY_MINUTES = 120;

    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $response = Http::withBasicAuth($this->key(), $this->secret())
            ->acceptJson()
            ->asJson()
            ->post('https://api.razorpay.com/v1/orders', [
                'receipt' => 'cod_' . $order->order_number . '_' . $attempt->id,
                'amount' => (int) round(((float) $attempt->amount) * 100),
                'currency' => $attempt->currency,
                'payment_capture' => 1,
                'notes' => $this->notes($order, $attempt),
        ]);

        if (! $response->successful()) {
            throw new PaymentGatewayException('Unable to create Razorpay order.');
        }

        $payload = $response->json();

        return [
            'gateway_reference' => $payload['id'] ?? null,
            'payment_link_id' => null,
            'payment_link' => null,
            'qr_reference' => null,
            'payload' => $payload,
            'response' => [
                'order_id' => $payload['id'] ?? null,
                'amount_minor' => $payload['amount'] ?? (int) round(((float) $attempt->amount) * 100),
                'currency' => $payload['currency'] ?? $attempt->currency,
                'key' => $this->key(),
            ],
        ];
    }

    public function createPaymentLink(Order $order, PaymentAttempt $attempt): array
    {
        $requestPayload = $this->dynamicQrPayload($order, $attempt);
        $this->validateDynamicQrPayload($requestPayload, $order, $attempt);

        $response = Http::withBasicAuth($this->key(), $this->secret())
            ->acceptJson()
            ->asJson()
            ->post('https://api.razorpay.com/v1/payments/qr_codes', $requestPayload);

        $responsePayload = $response->json() ?: [];

        if (! $response->successful()) {
            $this->throwGatewayException($response, $requestPayload, $responsePayload, $order, $attempt);
        }

        $qrId = $responsePayload['id'] ?? null;
        if (! is_string($qrId) || ! str_starts_with($qrId, 'qr_')) {
            Log::warning('Razorpay Dynamic QR response missing QR ID.', [
                'order_id' => $order->id,
                'payment_attempt_id' => $attempt->id,
                'qr_id' => $qrId,
                'request' => $this->safePayloadForLog($requestPayload),
                'response' => $this->safePayloadForLog($responsePayload),
            ]);

            throw new PaymentGatewayException('Razorpay did not return a valid Dynamic QR ID.');
        }

        Log::info('Razorpay Dynamic QR created.', [
            'order_id' => $order->id,
            'payment_attempt_id' => $attempt->id,
            'qr_id' => $qrId,
            'request' => $this->safePayloadForLog($requestPayload),
            'response' => $this->safePayloadForLog($responsePayload),
        ]);

        $imageContent = $responsePayload['image_content'] ?? null;
        $imageUrl = $responsePayload['image_url'] ?? null;
        $imageBytes = null;
        $imageMimeType = null;
        if ((! is_string($imageContent) || trim($imageContent) === '') && is_string($imageUrl) && trim($imageUrl) !== '') {
            $downloadedImage = $this->downloadQrImage($imageUrl, $order, $attempt, $qrId);
            $imageBytes = $downloadedImage['bytes'];
            $imageMimeType = $downloadedImage['mime_type'];
        }

        return [
            'gateway_reference' => $qrId,
            'payment_link_id' => $qrId,
            'payment_link' => null,
            'qr_reference' => is_string($imageContent) ? $imageContent : null,
            'payload' => $responsePayload,
            'response' => [
                'payment_attempt_id' => $attempt->id,
                'qr_id' => $qrId,
                'image_url' => is_string($imageUrl) ? $imageUrl : null,
                'image_content' => is_string($imageContent) ? $imageContent : null,
                'image_bytes' => is_string($imageBytes) ? $imageBytes : null,
                'image_mime_type' => $imageMimeType,
                'image_encoding' => is_string($imageBytes) ? 'base64' : null,
                'close_by' => $responsePayload['close_by'] ?? $requestPayload['close_by'],
                'expires_at' => $attempt->expires_at?->toIso8601String(),
                'status' => $responsePayload['status'] ?? null,
                'qr_payload' => is_string($imageContent) ? $imageContent : null,
                'qr_image_url' => is_string($imageUrl) ? $imageUrl : null,
                'render_mode' => is_string($imageContent) && $imageContent !== '' ? 'payload' : 'image_bytes',
            ],
        ];
    }

    public function preparePaymentAttemptForDisplay(PaymentAttempt $attempt): void
    {
        if ($attempt->source !== PaymentAttempt::SOURCE_DRIVER_QR) {
            return;
        }

        $payload = $attempt->gateway_payload;
        if (! is_array($payload)) {
            return;
        }

        $client = $payload['client'] ?? [];
        if (! is_array($client)) {
            return;
        }

        $hasLocalPayload = is_string($client['image_content'] ?? null) && trim((string) $client['image_content']) !== '';
        $hasImageBytes = is_string($client['image_bytes'] ?? null) && trim((string) $client['image_bytes']) !== '';
        $imageUrl = $client['image_url'] ?? $client['qr_image_url'] ?? null;
        if ($hasLocalPayload || $hasImageBytes || ! is_string($imageUrl) || trim($imageUrl) === '') {
            return;
        }

        $order = $attempt->order ?: Order::find($attempt->order_id);
        if (! $order) {
            return;
        }

        $qrId = (string) ($client['qr_id'] ?? $attempt->gateway_reference);
        $downloadedImage = $this->downloadQrImage($imageUrl, $order, $attempt, $qrId);
        $client['image_bytes'] = $downloadedImage['bytes'];
        $client['image_mime_type'] = $downloadedImage['mime_type'];
        $client['image_encoding'] = 'base64';
        $client['render_mode'] = 'image_bytes';
        $payload['client'] = $client;

        $attempt->forceFill(['gateway_payload' => $payload])->save();

        Log::info('Razorpay QR display payload hydrated.', [
            'order_id' => $attempt->order_id,
            'payment_attempt_id' => $attempt->id,
            'qr_id' => $qrId,
            'image_url' => $imageUrl,
            'image_mime_type' => $client['image_mime_type'],
            'image_bytes_length' => strlen((string) $client['image_bytes']),
        ]);
    }

    public function verifyWebhook(Request $request): array
    {
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $expected = hash_hmac('sha256', $request->getContent(), $this->webhookSecret());
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new PaymentGatewayException('Invalid Razorpay webhook signature.');
        }

        $payload = $request->json()->all();
        $entity = $payload['payload']['payment']['entity']
            ?? $payload['payload']['payment_link']['entity']
            ?? $payload['payload']['qr_code']['entity']
            ?? [];
        $paymentLink = $payload['payload']['payment_link']['entity'] ?? [];
        $qrCode = $payload['payload']['qr_code']['entity'] ?? [];
        $notes = $this->firstArrayValue(
            $entity['notes'] ?? null,
            $qrCode['notes'] ?? null,
            $paymentLink['notes'] ?? null,
        );
        $transactionId = $entity['entity'] ?? null;
        $transactionId = $transactionId === 'payment' ? ($entity['id'] ?? null) : null;
        $qrId = $qrCode['id']
            ?? $entity['qr_code_id']
            ?? $entity['qr_code']
            ?? $entity['qr_id']
            ?? null;
        $gatewayReference = $entity['order_id']
            ?? $qrId
            ?? ($paymentLink['id'] ?? null)
            ?? ($entity['id'] ?? null);
        $status = $entity['status'] ?? $paymentLink['status'] ?? $qrCode['status'] ?? null;
        if (($payload['event'] ?? null) === 'qr_code.closed' && ($qrCode['close_reason'] ?? null) === 'paid') {
            $status = 'paid';
        }
        $amount = isset($entity['amount'])
            ? ((float) $entity['amount'] / 100)
            : (isset($qrCode['payment_amount']) ? ((float) $qrCode['payment_amount'] / 100) : null);

        return [
            'event_id' => $payload['id'] ?? ($entity['id'] ?? null),
            'event' => $payload['event'] ?? null,
            'gateway_reference' => $gatewayReference,
            'payment_link_id' => $paymentLink['id'] ?? $entity['payment_link_id'] ?? $qrId,
            'transaction_id' => $transactionId,
            'payment_attempt_id' => $notes['payment_attempt_id'] ?? null,
            'status' => $status,
            'amount' => $amount,
            'payload' => $payload,
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
        if ($attempt->source !== PaymentAttempt::SOURCE_DRIVER_QR) {
            return;
        }

        $reference = (string) $attempt->gateway_reference;
        if (! str_starts_with($reference, 'qr_')) {
            return;
        }

        $response = Http::withBasicAuth($this->key(), $this->secret())
            ->acceptJson()
            ->asJson()
            ->post('https://api.razorpay.com/v1/payments/qr_codes/' . $reference . '/close');

        if (! $response->successful()) {
            Log::warning('Razorpay Dynamic QR close failed.', [
                'order_id' => $attempt->order_id,
                'payment_attempt_id' => $attempt->id,
                'qr_id' => $reference,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
        }
    }

    private function key(): string
    {
        $key = AppSetting::getValue('razorpay_key', config('services.razorpay.key'));
        $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
        if (! $key || ! $secret) {
            throw new PaymentGatewayException('Razorpay key and secret are not configured.');
        }

        return (string) $key;
    }

    private function secret(): string
    {
        $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
        if (! $secret) {
            throw new PaymentGatewayException('Razorpay secret is not configured.');
        }

        return (string) $secret;
    }

    private function webhookSecret(): string
    {
        $secret = AppSetting::getValue('razorpay_webhook_secret', config('services.razorpay.webhook_secret'));
        if (! $secret) {
            throw new PaymentGatewayException('Razorpay webhook secret is not configured.');
        }

        return (string) $secret;
    }

    private function notes(Order $order, PaymentAttempt $attempt): array
    {
        return [
            'order_id' => (string) $order->id,
            'order_number' => (string) $order->order_number,
            'payment_attempt_id' => (string) $attempt->id,
            'source' => (string) $attempt->source,
        ];
    }

    private function dynamicQrPayload(Order $order, PaymentAttempt $attempt): array
    {
        $paymentAmount = (int) round(((float) $attempt->amount) * 100);
        $payload = [
            'type' => 'upi_qr',
            'name' => $this->qrName(),
            'usage' => 'single_use',
            'fixed_amount' => true,
            'payment_amount' => $paymentAmount,
            'description' => 'Payment for order #' . $order->order_number,
            'close_by' => $this->expireBy($attempt),
            'notes' => $this->notes($order, $attempt),
        ];

        $customerId = trim((string) AppSetting::getValue('razorpay_qr_customer_id', config('services.razorpay.qr_customer_id')));
        if ($customerId !== '') {
            $payload['customer_id'] = $customerId;
        }

        return $payload;
    }

    private function validateDynamicQrPayload(array $payload, Order $order, PaymentAttempt $attempt): void
    {
        $errors = [];

        if (isset($payload['receivers']) || array_key_exists('descriptor', $payload)) {
            $errors[] = 'Dynamic UPI QR request must not include receivers or descriptors.';
        }

        if (($payload['type'] ?? null) !== 'upi_qr') {
            $errors[] = 'type must be upi_qr.';
        }

        if (($payload['usage'] ?? null) !== 'single_use') {
            $errors[] = 'usage must be single_use.';
        }

        if (($payload['fixed_amount'] ?? null) !== true) {
            $errors[] = 'fixed_amount must be true for single_use QR codes.';
        }

        if (! isset($payload['payment_amount']) || ! is_int($payload['payment_amount']) || $payload['payment_amount'] < 1) {
            $errors[] = 'payment_amount must be a positive integer in paise.';
        }

        if (($payload['payment_amount'] ?? null) !== (int) round(((float) $attempt->amount) * 100)) {
            $errors[] = 'payment_amount must match the payment attempt amount exactly.';
        }

        if (! isset($payload['close_by']) || ! is_int($payload['close_by'])) {
            $errors[] = 'close_by must be a Unix timestamp.';
        } else {
            $minimum = now()->addMinutes(2)->timestamp;
            $maximum = now()->addMinutes(self::MAX_DYNAMIC_QR_CLOSE_BY_MINUTES)->timestamp;
            if ($payload['close_by'] < $minimum || $payload['close_by'] > $maximum) {
                $errors[] = 'close_by must be between 2 minutes and 2 hours from now.';
            }
        }

        if (! is_string($payload['name'] ?? null) || trim((string) $payload['name']) === '') {
            $errors[] = 'name is required.';
        }

        if (! is_string($payload['description'] ?? null) || trim((string) $payload['description']) === '') {
            $errors[] = 'description is required.';
        }

        if (count($payload['notes'] ?? []) > 15) {
            $errors[] = 'notes cannot contain more than 15 entries.';
        }

        if ($errors !== []) {
            Log::warning('Razorpay Dynamic QR request validation failed.', [
                'order_id' => $order->id,
                'payment_attempt_id' => $attempt->id,
                'request' => $this->safePayloadForLog($payload),
                'errors' => $errors,
            ]);

            throw new PaymentGatewayException('Invalid Razorpay Dynamic QR request: ' . implode(' ', $errors));
        }
    }

    private function qrName(): string
    {
        return trim((string) AppSetting::getValue(
            'razorpay_qr_name',
            AppSetting::getValue('app_name', config('app.name', 'Hyperdash'))
        )) ?: 'Driver QR';
    }

    private function expireBy(PaymentAttempt $attempt): int
    {
        $minimum = now()->addMinutes(self::MIN_DYNAMIC_QR_CLOSE_BY_MINUTES)->timestamp;
        $maximum = now()->addMinutes(self::MAX_DYNAMIC_QR_CLOSE_BY_MINUTES)->timestamp;
        $attemptExpiry = $attempt->expires_at?->timestamp ?? $minimum;

        return min(max($attemptExpiry, $minimum), $maximum);
    }

    private function throwGatewayException($response, array $requestPayload, array $responsePayload, Order $order, PaymentAttempt $attempt): never
    {
        $message = $this->readableGatewayError($responsePayload, $response->status())
            ?? $response->body()
            ?? 'Unable to create Razorpay QR.';

        Log::warning('Razorpay QR creation failed.', [
            'order_id' => $order->id,
            'payment_attempt_id' => $attempt->id,
            'qr_id' => $responsePayload['id'] ?? null,
            'status' => $response->status(),
            'message' => $message,
            'request' => $this->safePayloadForLog($requestPayload),
            'response' => $this->safePayloadForLog($responsePayload ?: ['body' => $response->body()]),
        ]);

        throw new PaymentGatewayException($message, $responsePayload['error']['code'] ?? null, [
            'order_id' => $order->id,
            'payment_attempt_id' => $attempt->id,
            'status' => $response->status(),
        ]);
    }

    private function downloadQrImage(string $imageUrl, Order $order, PaymentAttempt $attempt, string $qrId, int $depth = 0): array
    {
        if ($depth > 3) {
            throw new PaymentGatewayException('Razorpay QR image redirects could not be resolved.');
        }

        if (! filter_var($imageUrl, FILTER_VALIDATE_URL) || ! in_array(parse_url($imageUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new PaymentGatewayException('Razorpay returned an invalid QR image URL.');
        }

        $response = Http::timeout(10)
            ->accept('image/*,*/*')
            ->withOptions([
                'allow_redirects' => [
                    'max' => 5,
                    'track_redirects' => true,
                ],
            ])
            ->get($imageUrl);

        $redirectHistory = $response->header('X-Guzzle-Redirect-History');
        $redirectStatuses = $response->header('X-Guzzle-Redirect-Status-History');
        $contentType = trim((string) ($response->header('Content-Type') ?: ''));
        Log::info('Razorpay QR image fetch response.', [
            'order_id' => $order->id,
            'payment_attempt_id' => $attempt->id,
            'qr_id' => $qrId,
            'image_url' => $imageUrl,
            'status' => $response->status(),
            'content_type' => $contentType,
            'redirect_history' => $redirectHistory,
            'redirect_statuses' => $redirectStatuses,
            'body_bytes' => strlen($response->body()),
        ]);

        if (! $response->successful()) {
            Log::warning('Razorpay QR image download failed.', [
                'order_id' => $order->id,
                'payment_attempt_id' => $attempt->id,
                'qr_id' => $qrId,
                'status' => $response->status(),
                'content_type' => $contentType,
                'image_url' => $imageUrl,
            ]);

            throw new PaymentGatewayException('Razorpay created the QR but the QR image could not be downloaded server-side.');
        }

        $body = $response->body();
        $mimeType = $this->imageMimeType($body, $contentType);
        if ($mimeType === null) {
            $htmlRedirectUrl = $this->htmlRedirectUrl($body);
            if ($htmlRedirectUrl) {
                Log::info('Razorpay QR image URL returned HTML redirect.', [
                    'order_id' => $order->id,
                    'payment_attempt_id' => $attempt->id,
                    'qr_id' => $qrId,
                    'image_url' => $imageUrl,
                    'redirect_url' => $htmlRedirectUrl,
                    'content_type' => $contentType,
                ]);

                return $this->downloadQrImage($htmlRedirectUrl, $order, $attempt, $qrId, $depth + 1);
            }

            Log::warning('Razorpay QR image response was not an image.', [
                'order_id' => $order->id,
                'payment_attempt_id' => $attempt->id,
                'qr_id' => $qrId,
                'image_url' => $imageUrl,
                'status' => $response->status(),
                'content_type' => $contentType,
                'body_preview' => substr($body, 0, 160),
            ]);

            throw new PaymentGatewayException('Razorpay QR image URL returned HTML instead of an image.');
        }

        if ($body === '' || strlen($body) > 2 * 1024 * 1024) {
            throw new PaymentGatewayException('Razorpay QR image response was empty or too large.');
        }

        Log::info('Razorpay QR image downloaded server-side.', [
            'order_id' => $order->id,
            'payment_attempt_id' => $attempt->id,
            'qr_id' => $qrId,
            'mime_type' => $mimeType,
            'bytes' => strlen($body),
        ]);

        return [
            'bytes' => base64_encode($body),
            'mime_type' => $mimeType,
        ];
    }

    private function imageMimeType(string $body, string $contentType): ?string
    {
        $contentType = strtolower(trim(explode(';', $contentType)[0]));
        if (str_starts_with($contentType, 'image/')) {
            return $contentType;
        }

        if (str_starts_with($body, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }

        if (str_starts_with($body, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($body, 'GIF87a') || str_starts_with($body, 'GIF89a')) {
            return 'image/gif';
        }

        return null;
    }

    private function htmlRedirectUrl(string $body): ?string
    {
        if (! preg_match('/href=["\']([^"\']+)["\']/i', $body, $matches)) {
            return null;
        }

        $url = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    private function readableGatewayError(array $payload, int $statusCode): ?string
    {
        $error = $payload['error'] ?? [];
        if (! is_array($error)) {
            return $payload['message'] ?? null;
        }

        $description = $error['description'] ?? $error['reason'] ?? null;
        if (($error['code'] ?? null) === 'BAD_REQUEST_ERROR') {
            return 'Razorpay rejected the Dynamic UPI QR request: ' . ($description ?: 'invalid request fields.');
        }

        if ($description) {
            return 'Razorpay QR creation failed: ' . $description;
        }

        return $statusCode >= 400 ? 'Razorpay QR creation failed with HTTP ' . $statusCode . '.' : null;
    }

    private function firstArrayValue(mixed ...$values): array
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                return $value;
            }
        }

        return [];
    }

    private function safePayloadForLog(array $payload): array
    {
        if (isset($payload['customer']['contact'])) {
            $payload['customer']['contact'] = '***' . substr((string) $payload['customer']['contact'], -4);
        }

        if (isset($payload['customer']['email'])) {
            $payload['customer']['email'] = '***';
        }

        return $payload;
    }
}
