<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\HomeSection;
use App\Models\MasterMenuItem;
use App\Models\MenuItem;
use App\Models\SaverPass;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class SaverPassService
{
    /**
     * The active saver-pass home section for a service, or null when none is
     * configured / live.
     */
    public function sectionForService(string $serviceType): ?HomeSection
    {
        return HomeSection::query()
            ->where('service_type', $serviceType)
            ->where('section_type', 'saver_pass')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->first();
    }

    /**
     * Resolve the purchasable plan (price, duration, covered products with their
     * current & locked prices) from a saver-pass section's configuration.
     * Returns null when the admin has not mapped any covered products.
     */
    public function planFromSection(HomeSection $section): ?array
    {
        $config = $section->configuration ?? [];
        $serviceType = $section->service_type;

        $priceAmount = (float) ($config['price_amount']
            ?? $this->parseAmount($config['pass_price'] ?? null)
            ?? 0);
        $durationDays = max(1, (int) ($config['duration_days'] ?? 30));
        $defaultDiscount = max(0.0, min(90.0, (float) ($config['pass_discount_percent'] ?? 8)));

        $overrides = collect($config['item_pass_prices'] ?? [])
            ->mapWithKeys(fn ($v, $k) => [(int) $k => (float) $v]);

        // Prefer real catalogue product ids; fall back to master ids for
        // mastered catalogues.
        $productIds = collect($config['product_ids'] ?? [])
            ->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $masterIds = collect($config['menu_item_ids'] ?? [])
            ->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if (($productIds->isEmpty() && $masterIds->isEmpty()) || $priceAmount <= 0) {
            return null;
        }

        // orderedIds drives the output order; resolve each to a MenuItem + name.
        if ($productIds->isNotEmpty()) {
            $byId = MenuItem::query()
                ->whereIn('id', $productIds->all())
                ->where('is_available', true)
                ->whereHas('restaurant', fn ($q) => $q->where('service_type', $serviceType)->where('is_verified', true))
                ->with(['restaurant', 'masterMenuItem'])
                ->get()->keyBy('id');
            $rows = $productIds->map(fn ($id) => [$id, $byId->get($id)]);
        } else {
            $masters = MasterMenuItem::query()
                ->whereIn('id', $masterIds->all())
                ->where('service_type', $serviceType)
                ->where('is_active', true)
                ->get()->keyBy('id');
            $cheapest = $this->cheapestMenuItems($masterIds->all(), $serviceType);
            $rows = $masterIds->map(fn ($mid) => [$mid, $cheapest->get($mid), $masters->get($mid)?->name]);
        }

        $items = $rows
            ->map(function (array $row) use ($overrides, $defaultDiscount) {
                $overrideKey = (int) $row[0];
                /** @var MenuItem|null $menuItem */
                $menuItem = $row[1];
                $name = $row[2] ?? null;
                if ($menuItem === null) {
                    return null;
                }

                $current = round((float) $menuItem->getFinalPriceAttribute(), 2);
                if ($current <= 0) {
                    return null;
                }

                $pass = $overrides->has($overrideKey)
                    ? round($overrides->get($overrideKey), 2)
                    : round($current * (1 - $defaultDiscount / 100), 2);
                $pass = max(1.0, min($pass, $current));

                return [
                    'master_menu_item_id' => (int) ($menuItem->master_menu_item_id ?? 0),
                    'menu_item_id' => (int) $menuItem->id,
                    'id' => (int) $menuItem->id,
                    'restaurant_id' => (int) $menuItem->restaurant_id,
                    'name' => $name ?: ($menuItem->masterMenuItem?->name ?: $menuItem->name),
                    'unit' => (string) (($menuItem->custom_fields ?? [])['unit'] ?? ($menuItem->custom_fields ?? [])['weight'] ?? ''),
                    'image' => $menuItem->image_url,
                    'image_url' => $menuItem->image_url,
                    'price' => $current,
                    'discounted_price' => $pass,
                    'current_price' => $current,
                    'pass_price' => $pass,
                ];
            })
            ->filter()
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'home_section_id' => $section->id,
            'service_type' => $serviceType,
            'pass_title' => (string) ($config['pass_title'] ?? $section->title ?: 'Saver Pass'),
            'pass_tagline' => (string) ($config['pass_tagline'] ?? $section->subtitle ?: ''),
            'pass_price' => (string) ($config['pass_price'] ?? ('₹'.$this->trimAmount($priceAmount).' for '.$durationDays.' days')),
            'button_text' => (string) ($config['button_text'] ?? 'Activate Pass'),
            'price_amount' => round($priceAmount, 2),
            'duration_days' => $durationDays,
            'staple_items' => $items->all(),
        ];
    }

    public function planForService(string $serviceType): ?array
    {
        $section = $this->sectionForService($serviceType);

        return $section ? $this->planFromSection($section) : null;
    }

    /**
     * The user's currently usable pass. Expires any stale rows on the way past.
     * Returns null gracefully if the feature's table has not been migrated yet.
     */
    public function activePass(int $userId): ?SaverPass
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('saver_passes')) {
            return null;
        }

        SaverPass::query()
            ->where('user_id', $userId)
            ->where('status', SaverPass::STATUS_ACTIVE)
            ->where('expires_at', '<=', now())
            ->update(['status' => SaverPass::STATUS_EXPIRED]);

        return SaverPass::query()
            ->activeFor($userId)
            ->latest('expires_at')
            ->first();
    }

    /**
     * Snapshot the covered items so later config edits never change a bought pass.
     */
    private function coveredItemsSnapshot(array $plan): array
    {
        return collect($plan['staple_items'])
            ->map(fn ($item) => [
                'master_menu_item_id' => (int) $item['master_menu_item_id'],
                'menu_item_id' => (int) $item['menu_item_id'],
                'name' => $item['name'],
                'current_price' => (float) $item['current_price'],
                'pass_price' => (float) $item['pass_price'],
            ])
            ->all();
    }

    private function newPendingPass(User $user, array $plan, string $paymentMethod): SaverPass
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('saver_passes')) {
            throw new \RuntimeException('Saver Pass is not set up on this server yet.');
        }

        return SaverPass::create([
            'user_id' => $user->id,
            'home_section_id' => $plan['home_section_id'],
            'service_type' => $plan['service_type'],
            'price' => $plan['price_amount'],
            'duration_days' => $plan['duration_days'],
            'status' => SaverPass::STATUS_PENDING,
            'covered_items' => $this->coveredItemsSnapshot($plan),
            'payment_method' => $paymentMethod,
        ]);
    }

    private function activate(SaverPass $pass, ?string $reference = null): SaverPass
    {
        $now = Carbon::now();
        $pass->forceFill([
            'status' => SaverPass::STATUS_ACTIVE,
            'started_at' => $now,
            'activated_at' => $now,
            'expires_at' => $now->copy()->addDays($pass->duration_days),
            'payment_reference' => $reference ?? $pass->payment_reference,
        ])->save();

        return $pass;
    }

    /**
     * Buy the pass by debiting the customer wallet.
     *
     * @throws \RuntimeException on insufficient balance / no plan
     */
    public function purchaseWithWallet(User $user, HomeSection $section): SaverPass
    {
        $plan = $this->planFromSection($section);
        if ($plan === null) {
            throw new \RuntimeException('Saver Pass is not available right now.');
        }

        if ($this->activePass($user->id) !== null) {
            throw new \RuntimeException('You already have an active Saver Pass.');
        }

        return DB::transaction(function () use ($user, $plan) {
            $wallet = Wallet::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0, 'locked_balance' => 0, 'currency' => AppSetting::getValue('currency_code', 'INR')]
            );
            $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();

            if ((float) $wallet->balance < $plan['price_amount']) {
                throw new \RuntimeException('Insufficient wallet balance for the Saver Pass.');
            }

            $pass = $this->newPendingPass($user, $plan, 'wallet');

            $wallet->decrement('balance', $plan['price_amount']);
            $txn = WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $user->id,
                'type' => 'debit',
                'amount' => $plan['price_amount'],
                'balance_after' => $wallet->fresh()->balance,
                'reference_type' => SaverPass::class,
                'reference_id' => $pass->id,
                'description' => 'Saver Pass ('.$plan['duration_days'].' days)',
            ]);

            return $this->activate($pass, 'wallet_txn:'.$txn->id);
        });
    }

    /**
     * Start a gateway-funded purchase. Mirrors the wallet top-up flow.
     *
     * @return array{pass: SaverPass, payload: array}
     */
    public function beginGatewayPurchase(User $user, HomeSection $section, string $gateway): array
    {
        $plan = $this->planFromSection($section);
        if ($plan === null) {
            throw new \RuntimeException('Saver Pass is not available right now.');
        }
        if ($this->activePass($user->id) !== null) {
            throw new \RuntimeException('You already have an active Saver Pass.');
        }

        $gateway = strtolower($gateway);
        $currency = strtoupper(AppSetting::getValue('currency_code', 'INR') ?: 'INR');
        $amount = $plan['price_amount'];
        $pass = $this->newPendingPass($user, $plan, $gateway);

        if ($gateway === 'razorpay') {
            $key = AppSetting::getValue('razorpay_key', config('services.razorpay.key'));
            $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
            if (! $key || ! $secret) {
                $pass->delete();
                throw new \RuntimeException('Razorpay is not configured.');
            }

            $order = Http::withBasicAuth($key, $secret)->acceptJson()->asJson()
                ->post('https://api.razorpay.com/v1/orders', [
                    'receipt' => 'saver_pass_'.$pass->id,
                    'amount' => (int) round($amount * 100),
                    'currency' => $currency,
                    'payment_capture' => 1,
                ]);
            if (! $order->successful()) {
                $pass->delete();
                throw new \RuntimeException('Unable to start the Razorpay payment.');
            }
            $data = $order->json();
            $pass->update(['gateway_order_id' => $data['id'] ?? null]);

            return ['pass' => $pass, 'payload' => [
                'saver_pass_id' => $pass->id,
                'payment_method' => 'razorpay',
                'order_id' => $data['id'] ?? null,
                'amount' => $data['amount'] ?? (int) round($amount * 100),
                'currency' => $data['currency'] ?? $currency,
                'key' => $key,
            ]];
        }

        if ($gateway === 'stripe') {
            $secret = AppSetting::getValue('stripe_secret', config('services.stripe.secret'));
            $pub = AppSetting::getValue('stripe_key', config('services.stripe.key'));
            if (! $secret || ! $pub) {
                $pass->delete();
                throw new \RuntimeException('Stripe is not configured.');
            }
            Stripe::setApiKey($secret);
            $intent = PaymentIntent::create([
                'amount' => (int) round($amount * 100),
                'currency' => strtolower($currency),
                'metadata' => ['saver_pass_id' => $pass->id, 'user_id' => $user->id],
            ]);
            $pass->update(['gateway_order_id' => $intent->id]);

            return ['pass' => $pass, 'payload' => [
                'saver_pass_id' => $pass->id,
                'payment_method' => 'stripe',
                'client_secret' => $intent->client_secret,
                'publishable_key' => $pub,
            ]];
        }

        if ($gateway === 'cashfree') {
            $appId = AppSetting::getValue('cashfree_app_id', config('services.cashfree.app_id'));
            $secretKey = AppSetting::getValue('cashfree_secret_key', config('services.cashfree.secret_key'));
            $mode = AppSetting::getValue('cashfree_mode', config('services.cashfree.mode', 'sandbox'));
            if (! $appId || ! $secretKey) {
                $pass->delete();
                throw new \RuntimeException('Cashfree is not configured.');
            }
            $base = $mode === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
            $resp = Http::withHeaders([
                'x-client-id' => $appId,
                'x-client-secret' => $secretKey,
                'x-api-version' => '2023-08-01',
            ])->acceptJson()->asJson()->post($base.'/orders', [
                'order_id' => 'saver_pass_'.$pass->id.'_'.time(),
                'order_amount' => round($amount, 2),
                'order_currency' => $currency,
                'customer_details' => [
                    'customer_id' => 'user_'.$user->id,
                    'customer_name' => $user->name,
                    'customer_email' => $user->email ?: 'customer@example.com',
                    'customer_phone' => $user->phone ?: '9999999999',
                ],
            ]);
            if (! $resp->successful()) {
                $pass->delete();
                throw new \RuntimeException('Unable to start the Cashfree payment.');
            }
            $data = $resp->json();
            $pass->update(['gateway_order_id' => $data['order_id'] ?? null]);

            return ['pass' => $pass, 'payload' => [
                'saver_pass_id' => $pass->id,
                'payment_method' => 'cashfree',
                'payment_session_id' => $data['payment_session_id'] ?? null,
                'order_id' => $data['order_id'] ?? null,
                'mode' => $mode,
            ]];
        }

        $pass->delete();
        throw new \RuntimeException('Unsupported payment method.');
    }

    /**
     * Verify a gateway payment and activate the pass.
     */
    public function completeGatewayPurchase(SaverPass $pass, array $payload): SaverPass
    {
        if ($pass->status === SaverPass::STATUS_ACTIVE) {
            return $pass;
        }
        if ($pass->status !== SaverPass::STATUS_PENDING) {
            throw new \RuntimeException('This Saver Pass can no longer be activated.');
        }

        $method = $pass->payment_method;

        if ($method === 'razorpay') {
            $orderId = $payload['razorpay_order_id'] ?? null;
            $paymentId = $payload['razorpay_payment_id'] ?? null;
            $signature = $payload['razorpay_signature'] ?? null;
            $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
            if (! $orderId || ! $paymentId || ! $signature || ! $secret) {
                throw new \RuntimeException('Missing Razorpay verification details.');
            }
            if (! hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $secret), $signature)) {
                throw new \RuntimeException('Razorpay signature verification failed.');
            }
            if ($pass->gateway_order_id && ! hash_equals((string) $pass->gateway_order_id, (string) $orderId)) {
                throw new \RuntimeException('Razorpay order mismatch.');
            }

            return $this->activate($pass, 'razorpay:'.$paymentId);
        }

        if ($method === 'stripe') {
            $intentId = $payload['payment_intent'] ?? $payload['payment_intent_id'] ?? $pass->gateway_order_id;
            $secret = AppSetting::getValue('stripe_secret', config('services.stripe.secret'));
            if (! $intentId || ! $secret) {
                throw new \RuntimeException('Missing Stripe verification details.');
            }
            Stripe::setApiKey($secret);
            $intent = PaymentIntent::retrieve($intentId);
            if (($intent->status ?? null) !== 'succeeded') {
                throw new \RuntimeException('Stripe payment not completed.');
            }
            if ((int) $intent->amount !== (int) round($pass->price * 100)) {
                throw new \RuntimeException('Stripe payment amount mismatch.');
            }

            return $this->activate($pass, 'stripe:'.$intentId);
        }

        if ($method === 'cashfree') {
            $appId = AppSetting::getValue('cashfree_app_id', config('services.cashfree.app_id'));
            $secretKey = AppSetting::getValue('cashfree_secret_key', config('services.cashfree.secret_key'));
            $mode = AppSetting::getValue('cashfree_mode', config('services.cashfree.mode', 'sandbox'));
            $base = $mode === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
            $resp = Http::withHeaders([
                'x-client-id' => $appId,
                'x-client-secret' => $secretKey,
                'x-api-version' => '2023-08-01',
            ])->acceptJson()->get($base.'/orders/'.$pass->gateway_order_id);
            if (! $resp->successful() || ($resp->json('order_status') !== 'PAID')) {
                throw new \RuntimeException('Cashfree payment not completed.');
            }

            return $this->activate($pass, 'cashfree:'.$pass->gateway_order_id);
        }

        throw new \RuntimeException('Unsupported payment method.');
    }

    /**
     * Order-pricing hook: the locked unit price for a menu item under an active
     * pass, or null when it is not covered.
     */
    public function lockedUnitPrice(?SaverPass $pass, MenuItem $menuItem): ?float
    {
        if ($pass === null || ! $pass->isCurrentlyActive()) {
            return null;
        }

        // Covered items are snapshotted by both keys; match on the menu item id
        // first (unmastered catalogues) then the master id.
        $locked = $pass->passPriceForItem((int) $menuItem->id)
            ?? $pass->passPriceFor((int) ($menuItem->master_menu_item_id ?? 0));
        if ($locked === null) {
            return null;
        }

        // Never charge more than the live price.
        return min($locked, (float) $menuItem->getFinalPriceAttribute());
    }

    /**
     * @return \Illuminate\Support\Collection<int, MenuItem>
     */
    private function cheapestMenuItems(array $masterIds, string $serviceType)
    {
        if (empty($masterIds)) {
            return collect();
        }

        return MenuItem::query()
            ->whereIn('master_menu_item_id', $masterIds)
            ->where('is_available', true)
            ->where(function ($q) {
                $q->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($q) {
                $q->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->whereHas('restaurant', fn ($q) => $q->where('service_type', $serviceType)->where('is_verified', true))
            ->orderByRaw('COALESCE(discounted_price, price) asc')
            ->get()
            ->groupBy('master_menu_item_id')
            ->map(fn ($items) => $items->first());
    }

    private function parseAmount($value): ?float
    {
        if ($value === null) {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', (string) $value, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    private function trimAmount(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
