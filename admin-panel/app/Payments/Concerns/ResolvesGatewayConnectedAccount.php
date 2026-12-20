<?php

namespace App\Payments\Concerns;

use App\Models\GatewayConnectedAccount;
use App\Models\Order;
use App\Services\CommissionService;

/**
 * Shared by CheckoutController (PWA) and the Mollie/MercadoPago PaymentGatewayContract
 * implementations (Flutter native). When the order's seller has connected their own
 * Mollie/Mercado Pago account, payments should route directly to them with the platform's
 * commission taken as a split/application fee — instead of the platform's own gateway
 * account collecting the full amount for later manual payout.
 */
trait ResolvesGatewayConnectedAccount
{
    protected function connectedSellerAccount(Order $order, string $provider): ?GatewayConnectedAccount
    {
        $owner = $order->restaurant?->owner;
        if (! $owner) {
            return null;
        }

        $account = GatewayConnectedAccount::where('user_id', $owner->id)
            ->where('provider', $provider)
            ->first();

        return ($account && $account->isConnected() && ! $account->isExpired()) ? $account : null;
    }

    protected function platformCommissionFee(Order $order): float
    {
        try {
            $breakdown = app(CommissionService::class)->calculateRestaurantCommission($order);

            return (float) ($breakdown['total_deduction'] ?? 0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }
}
