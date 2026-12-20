<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Payout;
use App\Models\User;
use App\Models\VendorBankAccount;
use App\Services\Concerns\ResolvesPayoutPayee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class BkashPayoutService implements PayoutGatewayInterface
{
    use ResolvesPayoutPayee;

    public function createContact(User $vendor): array
    {
        return ['receiverMSISDN' => $vendor->gateway_account_id];
    }

    public function createFundAccount(User $vendor, ?VendorBankAccount $bankAccount = null): array
    {
        // bKash B2C payouts send directly to a wallet number (MSISDN) — there is no
        // separate beneficiary-registration step like Cashfree/Razorpay.
        if (! $vendor->gateway_account_id) {
            throw new \RuntimeException('bKash wallet number (gateway account ID) is required for payout.');
        }

        return ['receiverMSISDN' => $vendor->gateway_account_id];
    }

    public function processPayout(Payout $payout): array
    {
        // NOTE: bKash's B2C disbursement API is a distinct product from Tokenized Checkout
        // (create -> execute, same shape as the customer checkout flow but on B2C-specific
        // endpoints). Verify these exact paths/fields against bKash's current B2C API
        // Integration Guide in sandbox before enabling live payouts — bKash's docs have
        // historically been inconsistent about exact field casing (see e.g. paymentId vs
        // paymentID across versions).
        $payee = $this->payee($payout);
        $receiverMsisdn = $payee->gateway_account_id;

        if (! $receiverMsisdn) {
            throw new \RuntimeException('bKash wallet number is missing for this payee.');
        }

        $token = $this->grantToken();
        $invoiceNumber = 'PAYOUT_' . $payout->id . '_' . now()->timestamp;

        $createResponse = Http::withHeaders([
            'Authorization' => $token,
            'X-App-Key' => $this->appKey(),
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/payment/create', [
            'mode' => '0001', // B2C disbursement mode
            'payerReference' => (string) $payout->id,
            'receiverMSISDN' => $receiverMsisdn,
            'amount' => number_format((float) $payout->amount, 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $invoiceNumber,
        ]);

        if ($createResponse->failed() || empty($createResponse->json('paymentID'))) {
            throw new \RuntimeException('bKash payout creation failed: ' . $createResponse->body());
        }

        $paymentId = $createResponse->json('paymentID');

        $executeResponse = Http::withHeaders([
            'Authorization' => $token,
            'X-App-Key' => $this->appKey(),
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/payment/execute', [
            'paymentID' => $paymentId,
        ]);

        if ($executeResponse->failed()) {
            throw new \RuntimeException('bKash payout execution failed: ' . $executeResponse->body());
        }

        $data = $executeResponse->json();
        if (($data['transactionStatus'] ?? null) !== 'Completed') {
            throw new \RuntimeException('bKash payout was not completed: ' . ($data['statusMessage'] ?? 'unknown error'));
        }

        return [
            'gateway' => 'bkash',
            'transaction_id' => $data['trxID'] ?? $paymentId,
            'gateway_reference_id' => $paymentId,
            'gateway_status' => $data['transactionStatus'] ?? null,
            'response' => $data,
        ];
    }

    public function checkStatus(Payout $payout): array
    {
        $paymentId = $payout->gateway_reference_id;
        if (! $paymentId) {
            throw new \RuntimeException('bKash payment reference missing.');
        }

        $token = $this->grantToken();
        $response = Http::withHeaders([
            'Authorization' => $token,
            'X-App-Key' => $this->appKey(),
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/payment/status', [
            'paymentID' => $paymentId,
        ]);

        if ($response->failed()) {
            throw new \RuntimeException('bKash status check failed: ' . $response->body());
        }

        $data = $response->json();

        return [
            'status' => $data['transactionStatus'] ?? null,
            'payload' => $data,
        ];
    }

    public function handleWebhook(Request $request): array
    {
        // bKash does not push server-to-server payout webhooks — status must be polled
        // via checkStatus(). This method exists to satisfy the interface.
        return [
            'event' => 'unsupported',
            'reference' => $request->input('paymentID'),
            'status' => null,
            'payload' => $request->all(),
        ];
    }

    private function grantToken(): string
    {
        $username = AppSetting::getValue('bkash_username');
        $password = AppSetting::getValue('bkash_password');

        if (! $username || ! $password || ! $this->appKey() || ! $this->appSecret()) {
            throw new \RuntimeException('bKash is not configured in admin settings.');
        }

        $response = Http::withHeaders([
            'username' => $username,
            'password' => $password,
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/token/grant', [
            'app_key' => $this->appKey(),
            'app_secret' => $this->appSecret(),
        ]);

        if ($response->failed() || ! $response->json('id_token')) {
            throw new \RuntimeException('Unable to authenticate with bKash: ' . $response->body());
        }

        return $response->json('id_token');
    }

    private function appKey(): string
    {
        return (string) AppSetting::getValue('bkash_app_key');
    }

    private function appSecret(): string
    {
        return (string) AppSetting::getValue('bkash_app_secret');
    }

    private function baseUrl(): string
    {
        return AppSetting::getValue('bkash_mode', 'test') === 'live'
            ? 'https://tokenized.pay.bka.sh/v1.2.0-beta'
            : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';
    }
}
