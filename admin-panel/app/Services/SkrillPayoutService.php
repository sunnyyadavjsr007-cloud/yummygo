<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Payout;
use App\Models\User;
use App\Models\VendorBankAccount;
use App\Services\Concerns\ResolvesPayoutPayee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SkrillPayoutService implements PayoutGatewayInterface
{
    use ResolvesPayoutPayee;

    public function createContact(User $vendor): array
    {
        return ['email' => $vendor->gateway_account_id];
    }

    public function createFundAccount(User $vendor, ?VendorBankAccount $bankAccount = null): array
    {
        // Skrill Mass Payments send directly to a Skrill account email — there is no
        // separate beneficiary-registration step.
        if (! $vendor->gateway_account_id) {
            throw new \RuntimeException('Skrill email/wallet ID (gateway account ID) is required for payout.');
        }

        return ['email' => $vendor->gateway_account_id];
    }

    public function processPayout(Payout $payout): array
    {
        // NOTE: requires the buyer's own Skrill account to have "Send Money"/Mass Payments
        // manually enabled by Skrill support first (Settings > Account Settings > Enable
        // Money Flows) — this is an external, one-time manual step this code cannot automate.
        $payee = $this->payee($payout);
        $recipientEmail = $payee->gateway_account_id;

        if (! $recipientEmail) {
            throw new \RuntimeException('Skrill email is missing for this payee.');
        }

        $transactionId = 'PAYOUT_' . $payout->id . '_' . now()->timestamp;

        $response = Http::asForm()->post('https://www.skrill.com/app/automatedpayment.pl', [
            'action' => 'transfer',
            'email' => $this->merchantEmail(),
            'password' => md5($this->secretWord()),
            'transaction_id' => $transactionId,
            'transaction_id_1' => $transactionId,
            'recipient_email_1' => $recipientEmail,
            'amount_1' => number_format((float) $payout->amount, 2, '.', ''),
            'currency_1' => AppSetting::getValue('currency_code', 'EUR') ?: 'EUR',
            'subject' => AppSetting::getValue('app_name', config('app.name', 'App')) . ' payout',
        ]);

        if ($response->failed()) {
            throw new \RuntimeException('Skrill payout failed: ' . $response->body());
        }

        $body = $response->body();
        if (! str_contains($body, 'OK')) {
            throw new \RuntimeException('Skrill payout failed: ' . $body);
        }

        return [
            'gateway' => 'skrill',
            'transaction_id' => $transactionId,
            'gateway_reference_id' => $transactionId,
            'gateway_status' => 'processed',
            'response' => ['raw' => $body],
        ];
    }

    public function checkStatus(Payout $payout): array
    {
        $transactionId = $payout->transaction_id ?: $payout->gateway_reference_id;
        if (! $transactionId) {
            throw new \RuntimeException('Skrill transaction reference missing.');
        }

        $response = Http::asForm()->post('https://www.skrill.com/app/query.pl', [
            'email' => $this->merchantEmail(),
            'password' => md5($this->secretWord()),
            'action' => 'status_trn',
            'trn_id' => $transactionId,
        ]);

        if ($response->failed()) {
            throw new \RuntimeException('Skrill status check failed: ' . $response->body());
        }

        return [
            'status' => trim($response->body()),
            'payload' => ['raw' => $response->body()],
        ];
    }

    public function handleWebhook(Request $request): array
    {
        // Skrill does not push a dedicated payout webhook for Mass Payments — status must
        // be polled via checkStatus(). This method exists to satisfy the interface.
        return [
            'event' => 'unsupported',
            'reference' => $request->input('transaction_id'),
            'status' => null,
            'payload' => $request->all(),
        ];
    }

    private function merchantEmail(): string
    {
        $value = AppSetting::getValue('skrill_merchant_email');
        if (! $value) {
            throw new \RuntimeException('Skrill is not configured in admin settings.');
        }

        return (string) $value;
    }

    private function secretWord(): string
    {
        $value = AppSetting::getValue('skrill_secret_word');
        if (! $value) {
            throw new \RuntimeException('Skrill is not configured in admin settings.');
        }

        return (string) $value;
    }
}
