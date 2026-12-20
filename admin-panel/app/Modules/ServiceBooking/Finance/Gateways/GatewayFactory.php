<?php

namespace App\Modules\ServiceBooking\Finance\Gateways;

use App\Models\AppSetting;
use App\Modules\ServiceBooking\Support\RuleViolation;
use App\Support\GatewayRegistry;

/**
 * Picks the gateway for a service payment. Payment settings are the main admin's (Settings > Payment): its master
 * switch, the provider it chose and that provider's keys. This module only adds the code to talk to the provider.
 */
class GatewayFactory
{
    /** Gateways this module can talk to. Others (Stripe, Cashfree...) can be added by implementing PaymentGateway. */
    private const SUPPORTED = ['razorpay'];

    public function make(?string $name = null): PaymentGateway
    {
        $name = strtolower(trim((string) ($name ?: $this->configuredProvider())));

        if ($name === 'test') {
            if (app()->environment('production')) {
                throw RuleViolation::coded('PAYMENT_UNAVAILABLE', 'Online payment is not available right now.');
            }

            return new TestPaymentGateway();
        }
        if (! in_array($name, self::SUPPORTED, true) || ! GatewayRegistry::isCustomerPaymentGatewayEnabled($name)) {
            throw RuleViolation::coded('PAYMENT_UNAVAILABLE', 'Online payment is not available right now. Please choose pay after service.');
        }

        return new RazorpayPaymentGateway();
    }

    /** The provider the admin chose for customer payments in the main settings. */
    public function configuredProvider(): string
    {
        $provider = strtolower(trim((string) AppSetting::getValue('payment_gateway_provider', '')));

        return $provider !== '' ? $provider : (GatewayRegistry::availableCustomerPaymentGateway() ?? 'razorpay');
    }

    /**
     * For the admin: where online payment for services stands, in plain words.
     * @return array{provider:string,label:string,master_on:bool,supported:bool,ready:bool,mode:?string,message:string}
     */
    public function status(): array
    {
        $provider = $this->configuredProvider();
        $label = GatewayRegistry::providerLabel($provider);
        $masterOn = GatewayRegistry::customerPaymentsEnabled();
        $supported = in_array($provider, self::SUPPORTED, true);
        $enabled = GatewayRegistry::isCustomerPaymentGatewayEnabled($provider);
        $ready = $supported && $enabled && trim((string) AppSetting::getValue('razorpay_key', '')) !== '' && trim((string) AppSetting::getValue('razorpay_secret', '')) !== '';

        $message = match (true) {
            ! $masterOn => 'Online payments are switched off in Settings > Payment, so customers can only pay after service.',
            ! $supported => "Settings > Payment uses {$label} for customers. Service bookings cannot take {$label} payments yet, so customers pay after service.",
            ! $enabled => "{$label} is not enabled for customer payments in Settings > Payment.",
            ! $ready => "{$label} keys are missing in Settings > Payment, so online payment is off.",
            default => "Online payments use {$label}" . ($provider === 'razorpay' && AppSetting::getValue('razorpay_mode') ? ' (' . AppSetting::getValue('razorpay_mode') . ' mode)' : '') . ', as set in Settings > Payment.',
        };

        return ['provider' => $provider, 'label' => $label, 'master_on' => $masterOn, 'supported' => $supported, 'ready' => $ready, 'mode' => AppSetting::getValue('razorpay_mode'), 'message' => $message];
    }

    /** For webhooks and refunds on an existing payment: the gateway that took it, whatever Settings say today. */
    public function forPayment(string $name): PaymentGateway
    {
        return match ($name) {
            'razorpay' => new RazorpayPaymentGateway(),
            'test' => app()->environment('production') ? throw new GatewayException('The test gateway is disabled in production.') : new TestPaymentGateway(),
            default => throw new GatewayException("Unknown gateway {$name}."),
        };
    }
}
