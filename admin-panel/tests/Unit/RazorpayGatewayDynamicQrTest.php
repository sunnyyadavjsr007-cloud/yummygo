<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Payments\RazorpayGateway;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayGatewayDynamicQrTest extends TestCase
{
    public function test_driver_qr_uses_dynamic_upi_qr_payload_without_descriptors(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_key',
            'services.razorpay.secret' => 'rzp_test_secret',
        ]);

        Http::fake([
            'api.razorpay.com/v1/payments/qr_codes' => Http::response([
                'id' => 'qr_test_123',
                'type' => 'upi_qr',
                'usage' => 'single_use',
                'fixed_amount' => true,
                'payment_amount' => 15900,
                'image_url' => 'https://rzp.io/i/qr_test_123',
                'image_content' => 'upi://pay?pa=merchant@upi&am=159.00&cu=INR',
                'close_by' => now()->addMinutes(10)->timestamp,
                'status' => 'active',
            ]),
        ]);

        $order = new Order([
            'order_number' => 'ORD202607117459',
        ]);
        $order->id = 83;

        $attempt = new PaymentAttempt([
            'order_id' => 83,
            'source' => PaymentAttempt::SOURCE_DRIVER_QR,
            'amount' => 159.00,
            'currency' => 'INR',
            'expires_at' => now()->addMinutes(10),
        ]);
        $attempt->id = 23;

        $result = (new RazorpayGateway())->createPaymentLink($order, $attempt);

        Http::assertSent(function (ClientRequest $request): bool {
            $payload = $request->data();

            $this->assertSame('https://api.razorpay.com/v1/payments/qr_codes', $request->url());
            $this->assertSame('upi_qr', $payload['type'] ?? null);
            $this->assertSame('single_use', $payload['usage'] ?? null);
            $this->assertTrue($payload['fixed_amount'] ?? false);
            $this->assertSame(15900, $payload['payment_amount'] ?? null);
            $this->assertArrayNotHasKey('receivers', $payload);
            $this->assertArrayNotHasKey('descriptor', $payload);
            $this->assertArrayNotHasKey('bank_account', $payload);
            $this->assertArrayNotHasKey('payment_link', $payload);

            return true;
        });

        $this->assertSame('qr_test_123', $result['response']['qr_id']);
        $this->assertSame('https://rzp.io/i/qr_test_123', $result['response']['image_url']);
        $this->assertSame('upi://pay?pa=merchant@upi&am=159.00&cu=INR', $result['response']['image_content']);
        $this->assertSame('active', $result['response']['status']);
        $this->assertNull($result['payment_link']);
    }

    public function test_driver_qr_downloads_image_bytes_when_only_image_url_is_returned(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_key',
            'services.razorpay.secret' => 'rzp_test_secret',
        ]);

        Http::fake([
            'api.razorpay.com/v1/payments/qr_codes' => Http::response([
                'id' => 'qr_test_image_only',
                'type' => 'upi_qr',
                'usage' => 'single_use',
                'fixed_amount' => true,
                'payment_amount' => 15900,
                'image_url' => 'https://rzp.io/i/qr_test_image_only',
                'close_by' => now()->addMinutes(10)->timestamp,
                'status' => 'active',
            ]),
            'rzp.io/i/qr_test_image_only' => Http::response('<a href="https://api.razorpay.com/v1/t/qrcode/qr_test_image_only">Found</a>', 200, [
                'Content-Type' => 'text/html; charset=utf-8',
            ]),
            'api.razorpay.com/v1/t/qrcode/qr_test_image_only' => Http::response("\x89PNG\r\n\x1A\npng-bytes", 200, [
                'Content-Type' => 'application/octet-stream',
            ]),
        ]);

        $order = new Order([
            'order_number' => 'ORD202607117459',
        ]);
        $order->id = 83;

        $attempt = new PaymentAttempt([
            'order_id' => 83,
            'source' => PaymentAttempt::SOURCE_DRIVER_QR,
            'amount' => 159.00,
            'currency' => 'INR',
            'expires_at' => now()->addMinutes(10),
        ]);
        $attempt->id = 24;

        $result = (new RazorpayGateway())->createPaymentLink($order, $attempt);

        $this->assertSame('qr_test_image_only', $result['response']['qr_id']);
        $this->assertNull($result['response']['image_content']);
        $this->assertSame(base64_encode("\x89PNG\r\n\x1A\npng-bytes"), $result['response']['image_bytes']);
        $this->assertSame('image/png', $result['response']['image_mime_type']);
        $this->assertSame('base64', $result['response']['image_encoding']);
        $this->assertSame('image_bytes', $result['response']['render_mode']);
    }
}
