<?php

namespace App\Payments;

use InvalidArgumentException;

class PaymentGatewayManager
{
    public function gateway(string $gateway): PaymentGatewayContract
    {
        return match (strtolower($gateway)) {
            'razorpay' => app(RazorpayGateway::class),
            'cashfree' => app(CashfreeGateway::class),
            'stripe' => app(StripeGateway::class),
            'sslcommerz' => app(SslcommerzGateway::class),
            'senangpay' => app(SenangpayGateway::class),
            'bkash' => app(BkashGateway::class),
            'skrill' => app(SkrillGateway::class),
            'mollie' => app(MollieGateway::class),
            'mercadopago' => app(MercadoPagoGateway::class),
            default => throw new InvalidArgumentException('Unsupported payment gateway.'),
        };
    }
}
