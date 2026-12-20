<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SkrillGateway implements PaymentGatewayContract
{
    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $merchantEmail = $this->merchantEmail();
        $transactionId = 'SKRILL_' . $order->id . '_' . $attempt->id . '_' . time();

        $response = Http::asForm()->post('https://pay.skrill.com/api/prepare', [
            'pay_to_email' => $merchantEmail,
            'amount' => number_format((float) $attempt->amount, 2, '.', ''),
            'currency' => $attempt->currency,
            'transaction_id' => $transactionId,
            'return_url' => route('webhooks.order-payments', ['gateway' => 'skrill']),
            'cancel_url' => route('webhooks.order-payments', ['gateway' => 'skrill']),
            'status_url' => route('webhooks.order-payments', ['gateway' => 'skrill']),
            'language' => 'EN',
            'detail1_description' => 'Order #' . $order->order_number,
            'detail1_text' => number_format((float) $attempt->amount, 2, '.', ''),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to create Skrill payment.');
        }

        $sid = null;
        if (preg_match('/<sid>(.*?)<\/sid>/', $response->body(), $matches)) {
            $sid = $matches[1];
        }

        if (! $sid) {
            throw new RuntimeException('Skrill did not return a session ID: ' . $response->body());
        }

        $paymentUrl = 'https://pay.skrill.com/?sid=' . urlencode($sid);

        return [
            'gateway_reference' => $transactionId,
            'payment_link_id' => $transactionId,
            'payment_link' => $paymentUrl,
            'qr_reference' => $paymentUrl,
            'payload' => ['sid' => $sid, 'transaction_id' => $transactionId],
            'response' => [
                'transaction_id' => $transactionId,
                'payment_url' => $paymentUrl,
            ],
        ];
    }

    public function createPaymentLink(Order $order, PaymentAttempt $attempt): array
    {
        return $this->createCustomerPayment($order, $attempt);
    }

    public function verifyWebhook(Request $request): array
    {
        // Skrill's status_url callback is signed with md5(transaction_id + merchant_id + md5(secret_word) + mb_amount + mb_currency)
        // per the Automated Payments Interface Guide. Verify the signature before trusting the payload.
        $secretWord = $this->secretWord();
        $transactionId = (string) $request->input('transaction_id');
        $merchantId = (string) $request->input('merchant_id');
        $mbAmount = (string) $request->input('mb_amount');
        $mbCurrency = (string) $request->input('mb_currency');
        $status = (string) $request->input('status');
        $providedSig = (string) $request->input('md5sig');

        $expectedSig = strtoupper(md5(
            $transactionId . $merchantId . strtoupper(md5($secretWord)) . $mbAmount . $mbCurrency . $status
        ));

        if ($providedSig === '' || strtoupper($providedSig) !== $expectedSig) {
            throw new RuntimeException('Invalid Skrill callback signature.');
        }

        return [
            'event_id' => $transactionId,
            'event' => 'payment.status',
            'gateway_reference' => $transactionId,
            'payment_link_id' => $transactionId,
            'transaction_id' => (string) $request->input('mb_transaction_id', $transactionId),
            'payment_attempt_id' => null,
            'status' => $status === '2' ? 'success' : ($status === '0' || $status === '-1' || $status === '-2' || $status === '-3' ? 'failed' : 'pending'),
            'amount' => $mbAmount !== '' ? (float) $mbAmount : null,
            'payload' => $request->all(),
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
    }

    private function merchantEmail(): string
    {
        $value = AppSetting::getValue('skrill_merchant_email');
        if (! $value) {
            throw new RuntimeException('Skrill is not configured.');
        }

        return (string) $value;
    }

    private function secretWord(): string
    {
        $value = AppSetting::getValue('skrill_secret_word');
        if (! $value) {
            throw new RuntimeException('Skrill is not configured.');
        }

        return (string) $value;
    }
}
