<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Wraps Cashfree's Secure ID / Verification Suite (VRS) APIs used to verify
 * documents collected during restaurant (seller) and driver partner
 * registration. Docs: https://www.cashfree.com/docs/api-reference/vrs/overview
 *
 * These are realtime, unauthenticated field-level checks the driver/restaurant
 * apps call while the user is still filling out the registration form -
 * before any partner application record exists. Nothing here is persisted.
 */
class CashfreeVerificationService
{
    public function verifyGstin(string $gstin, ?string $businessName = null): array
    {
        return $this->call('post', '/gstin', array_filter([
            'GSTIN' => strtoupper(trim($gstin)),
            'businessName' => $businessName,
        ]));
    }

    public function verifyVehicleRc(string $vehicleNumber, string $verificationId): array
    {
        return $this->call('post', '/vehicle-rc', [
            'verification_id' => $verificationId,
            'vehicle_number' => strtoupper(preg_replace('/\s+/', '', $vehicleNumber)),
        ]);
    }

    public function verifyDrivingLicense(string $dlNumber, string $dob, string $verificationId): array
    {
        return $this->call('post', '/driving-license', [
            'verification_id' => $verificationId,
            'dl_number' => strtoupper(preg_replace('/\s+/', '', $dlNumber)),
            'dob' => $dob,
        ]);
    }

    public function verifyPan(string $pan, ?string $name = null): array
    {
        return $this->call('post', '/pan', array_filter([
            'pan' => strtoupper(trim($pan)),
            'name' => $name,
        ]));
    }

    public function verifyPanFromImage(string $storageDiskPath, string $verificationId): array
    {
        return $this->callMultipart('/document/pan', 'front_image', $storageDiskPath, [
            'verification_id' => $verificationId,
        ]);
    }

    public function verifyAadhaarFromImage(string $storageDiskPath, string $verificationId, ?string $backStorageDiskPath = null): array
    {
        $extra = [];
        if ($backStorageDiskPath) {
            $extra['back_image'] = $backStorageDiskPath;
        }

        return $this->callMultipart('/document/aadhaar', 'front_image', $storageDiskPath, [
            'verification_id' => $verificationId,
        ], $extra);
    }

    public function isConfigured(): bool
    {
        return $this->isEnabled() && (bool) $this->clientId() && (bool) $this->clientSecret();
    }

    public function isEnabled(): bool
    {
        $autoVerificationEnabled = filter_var(
            AppSetting::getValue('cashfree_vrs_enabled', '0'),
            FILTER_VALIDATE_BOOLEAN
        );
        $paymentGatewayEnabled = filter_var(
            AppSetting::getValue('payment_gateway_enabled', '1'),
            FILTER_VALIDATE_BOOLEAN
        );
        $paymentGateway = strtolower((string) AppSetting::getValue('payment_gateway_provider', ''));

        return $autoVerificationEnabled && $paymentGatewayEnabled && $paymentGateway === 'cashfree';
    }

    private function call(string $method, string $path, array $payload): array
    {
        if (! $this->isConfigured()) {
            return $this->result('not_configured', null, 'Cashfree verification credentials are not configured.');
        }

        try {
            $response = $this->http()->{$method}($this->baseUrl() . $path, $payload);
        } catch (\Throwable $e) {
            \Log::error('Cashfree verification request failed: ' . $e->getMessage(), ['path' => $path]);
            return $this->result('manual_review', null, 'Not verified. It will be verified manually.');
        }

        return $this->normalizeResponse($response);
    }

    private function callMultipart(string $path, string $fileField, string $storageDiskPath, array $fields, array $extraFiles = []): array
    {
        if (! $this->isConfigured()) {
            return $this->result('not_configured', null, 'Cashfree verification credentials are not configured.');
        }

        if (! Storage::disk('local')->exists($storageDiskPath)) {
            return $this->result('error', null, 'Uploaded document could not be found for verification.');
        }

        try {
            $http = $this->http()->attach(
                $fileField,
                Storage::disk('local')->get($storageDiskPath),
                basename($storageDiskPath)
            );

            foreach ($extraFiles as $field => $diskPath) {
                if (! Storage::disk('local')->exists($diskPath)) {
                    continue;
                }
                $http = $http->attach($field, Storage::disk('local')->get($diskPath), basename($diskPath));
            }

            $response = $http->post($this->baseUrl() . $path, $fields);
        } catch (\Throwable $e) {
            \Log::error('Cashfree document verification request failed: ' . $e->getMessage(), ['path' => $path]);
            return $this->result('manual_review', null, 'Not verified. It will be verified manually.');
        }

        return $this->normalizeResponse($response);
    }

    private function normalizeResponse($response): array
    {
        $data = $response->json() ?? [];

        if (! $response->successful()) {
            \Log::warning('Cashfree verification unsuccessful: ' . ($data['message'] ?? ('HTTP ' . $response->status())));
            return $this->result('manual_review', $data, 'Not verified. It will be verified manually.');
        }

        $valid = $data['valid'] ?? null;
        $accountStatus = Str::lower((string) ($data['account_status'] ?? $data['accountStatus'] ?? ''));
        $status = match (true) {
            $valid === true => 'verified',
            $valid === false => 'invalid',
            $accountStatus === 'valid' => 'verified',
            $accountStatus === 'invalid' => 'invalid',
            isset($data['status']) && Str::lower((string) $data['status']) === 'valid' => 'verified',
            isset($data['status']) && Str::lower((string) $data['status']) === 'invalid' => 'invalid',
            default => 'checked',
        };

        $message = $data['message'] ?? null;
        if ($status !== 'verified' && $this->isTechnicalErrorMessage($message)) {
            $message = 'Not verified. It will be verified manually.';
        }

        return $this->result($status, $data, $message);
    }

    private function isTechnicalErrorMessage(?string $message): bool
    {
        if (! $message) {
            return false;
        }

        $lower = Str::lower($message);
        return Str::contains($lower, [
            'ip',
            'whitelist',
            'cashfree',
            'http',
            'exception',
            'socket',
            'server',
            'gateway',
            'timeout',
            'unauthorized',
            'forbidden',
            'credentials',
            'vrs',
            'failed to connect',
        ]);
    }

    private function result(string $status, ?array $data, ?string $message = null): array
    {
        return [
            'status' => $status,
            'checked_at' => now()->toIso8601String(),
            'details' => $data,
            'message' => $message,
        ];
    }

    public function newVerificationId(string $prefix): string
    {
        return Str::slug($prefix) . '_' . now()->timestamp . '_' . Str::random(6);
    }

    private function http()
    {
        return Http::withHeaders([
            'x-client-id' => $this->clientId(),
            'x-client-secret' => $this->clientSecret(),
            'x-api-version' => AppSetting::getValue('cashfree_vrs_api_version', env('CASHFREE_VRS_API_VERSION', '2022-09-01')),
        ])->timeout(30);
    }

    private function clientId(): ?string
    {
        return AppSetting::getValue('cashfree_vrs_client_id', env('CASHFREE_VRS_CLIENT_ID'))
            ?: AppSetting::getValue('cashfree_client_id', AppSetting::getValue('cashfree_key', env('CASHFREE_CLIENT_ID')));
    }

    private function clientSecret(): ?string
    {
        return AppSetting::getValue('cashfree_vrs_client_secret', env('CASHFREE_VRS_CLIENT_SECRET'))
            ?: AppSetting::getValue('cashfree_client_secret', AppSetting::getValue('cashfree_secret', env('CASHFREE_CLIENT_SECRET')));
    }

    private function baseUrl(): string
    {
        $mode = AppSetting::getValue('cashfree_vrs_mode', AppSetting::getValue('cashfree_mode', 'test'));

        return $mode === 'live'
            ? 'https://api.cashfree.com/verification'
            : 'https://sandbox.cashfree.com/verification';
    }
}
