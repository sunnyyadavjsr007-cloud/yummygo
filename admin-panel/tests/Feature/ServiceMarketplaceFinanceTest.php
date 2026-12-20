<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\AppSetting;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\PaymentStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Finance\BookingPaymentService;
use App\Modules\ServiceBooking\Finance\Gateways\TestPaymentGateway;
use App\Modules\ServiceBooking\Finance\Ledger;
use App\Modules\ServiceBooking\Finance\PayoutService;
use App\Modules\ServiceBooking\Finance\RefundService;
use App\Modules\ServiceBooking\Finance\SettlementService;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\CommissionRule;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\LedgerEntry;
use App\Modules\ServiceBooking\Models\ProviderEarning;
use App\Modules\ServiceBooking\Models\ProviderPayout;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServicePayment;
use App\Modules\ServiceBooking\Models\ServicePolicy;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderBankAccount;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceRefund;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\BookingStateService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceFinanceTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/service';

    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00')); // a Tuesday
        $c = ServiceCategory::create(['name' => 'Fin', 'slug' => 'fin', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'fin-ac', 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published',
        ]);
        ServicePolicy::create(['service_id' => $this->svc->id, 'free_cancel_hours' => 24, 'late_cancel_fee_percent' => 20]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ───────────── builders ─────────────

    private function provider(bool $bank = true): ServiceProvider
    {
        $this->seq++;
        $u = User::factory()->create();
        $p = app(ProviderOnboardingService::class)->register($u, ['provider_type' => 'individual', 'display_name' => 'Pro ' . $this->seq]);
        $p->forceFill(['status' => ProviderStatus::Approved, 'max_concurrent_jobs' => 5])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);
        if ($bank) {
            ServiceProviderBankAccount::create(['provider_id' => $p->id, 'account_holder' => 'Pro', 'encrypted_account_number' => '123456789012', 'ifsc' => 'HDFC0001234', 'bank_name' => 'HDFC', 'status' => 'verified']);
        }

        return $p->refresh();
    }

    private function customer(): array
    {
        $u = User::factory()->create();
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return [$u, $a];
    }

    private function book(User $u, Address $a, string $method = 'online', string $at = '2026-12-03 10:00:00'): Booking
    {
        return app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => $method]);
    }

    /** Opens a payment over the API and returns [payment json, booking]. */
    private function startPayment(Booking $b, User $u): array
    {
        Sanctum::actingAs($u);
        $res = $this->postJson(self::API . "/bookings/{$b->id}/pay", ['gateway' => 'test'])->assertOk();

        return [$res->json('data.payment'), $b];
    }

    private function proof(array $payment, string $paymentId = 'pay_001'): array
    {
        return ['order_id' => $payment['order_id'], 'payment_id' => $paymentId, 'signature' => TestPaymentGateway::sign($payment['order_id'] . '|' . $paymentId)];
    }

    /** An online booking, paid and confirmed. */
    private function paidBooking(?User $u = null, ?Address $a = null, string $at = '2026-12-03 10:00:00'): Booking
    {
        [$u, $a] = $u ? [$u, $a] : $this->customer();
        $b = $this->book($u, $a, 'online', $at);
        [$payment] = $this->startPayment($b, $u);
        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", $this->proof($payment, 'pay_' . $b->id))->assertOk();

        return $b->refresh();
    }

    /** The provider accepts, the job is done and the customer confirms. */
    private function completeJob(Booking $b, ServiceProvider $p): Booking
    {
        $offer = DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail();
        app(DispatchService::class)->accept($offer, $p->user);
        $state = app(BookingStateService::class);
        $b->refresh();
        foreach ([BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation] as $s) {
            $state->transition($b, $s, 'technician');
        }

        return app(BookingCompletionService::class)->confirm($b->refresh(), 'customer', $b->user_id);
    }

    private function escrow(): int
    {
        return Ledger::balance(Ledger::ESCROW);
    }

    private function cfg(string $k, $v): void
    {
        AppSetting::updateOrCreate(['key' => $k], ['value' => (string) $v, 'type' => 'string']);
        Cache::forget('app_settings');
        AppSetting::forgetMemo();
    }

    // ───────────── paying ─────────────

    public function test_a_verified_payment_confirms_the_booking_and_a_wrong_proof_does_not(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $this->assertSame(BookingStatus::PendingConfirmation, $b->status);

        [$payment] = $this->startPayment($b, $u);
        $this->assertEquals(500, $payment['amount']);
        $this->assertSame($payment['order_id'], $payment['client']['order_id']);

        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", ['order_id' => $payment['order_id'], 'payment_id' => 'pay_x', 'signature' => 'forged'])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_NOT_VERIFIED');
        $this->assertSame(BookingStatus::PendingConfirmation, $b->refresh()->status);
        $this->assertSame(0, $this->escrow());

        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", $this->proof($payment))->assertOk()->assertJsonPath('data.payment.status', 'captured');
        $b->refresh();
        $this->assertSame(BookingStatus::Confirmed, $b->status);
        $this->assertSame(PaymentStatus::Captured, $b->payment_status);
        $this->assertSame(50000, $this->escrow());

        // the app reporting twice changes nothing
        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", $this->proof($payment))->assertOk();
        $this->assertSame(50000, $this->escrow());
        $this->assertSame(1, LedgerEntry::where('entry_type', 'payment')->count());
    }

    public function test_tapping_pay_twice_opens_one_payment_and_other_bookings_cannot_be_paid(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        [$first] = $this->startPayment($b, $u);
        [$second] = $this->startPayment($b, $u);
        $this->assertSame($first['order_id'], $second['order_id']);
        $this->assertSame(1, ServicePayment::count());

        // pay-after-service has nothing to pay now
        $cash = $this->book($u, $a, 'cod', '2026-12-03 14:00:00');
        $this->postJson(self::API . "/bookings/{$cash->id}/pay", ['gateway' => 'test'])->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');

        // someone else's booking is simply not found
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(self::API . "/bookings/{$b->id}/pay", ['gateway' => 'test'])->assertNotFound();
        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", ['order_id' => $first['order_id']])->assertNotFound();
    }

    public function test_the_test_gateway_is_never_available_in_production_and_unconfigured_gateways_are_refused(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        Sanctum::actingAs($u);

        $this->postJson(self::API . "/bookings/{$b->id}/pay", ['gateway' => 'razorpay'])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_UNAVAILABLE');

        $this->app['env'] = 'production';
        $this->postJson(self::API . "/bookings/{$b->id}/pay", ['gateway' => 'test'])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_UNAVAILABLE');
        $this->assertSame(0, ServicePayment::count());
    }

    public function test_payments_and_currency_follow_the_main_admin_settings(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        Sanctum::actingAs($u);
        $factory = app(\App\Modules\ServiceBooking\Finance\Gateways\GatewayFactory::class);

        // currency as set in Settings > Payment: code, symbol and decimals reach the app and the pages
        $this->cfg('currency_symbol', '$');
        $this->cfg('currency_code', 'usd');
        $this->cfg('currency_decimals', 3);
        $this->getJson(self::API . '/payment-options')->assertOk()
            ->assertJsonPath('data.currency.code', 'USD')->assertJsonPath('data.currency.symbol', '$')->assertJsonPath('data.currency.decimals', 3);
        $this->assertSame('$1,234.500', \App\Support\Currency::format(1234.5));
        $this->cfg('currency_code', 'not a code');
        $this->assertSame('INR', \App\Support\Currency::code(), 'a bad code falls back instead of reaching the gateway');
        $this->cfg('currency_code', 'USD');

        // the main on/off switch for online payment is honoured
        $this->cfg('razorpay_key', 'rzp_test_key');
        $this->cfg('razorpay_secret', 'rzp_secret');
        $this->cfg('payment_gateway_provider', 'razorpay');
        $this->cfg('payment_gateway_enabled', '0');
        $this->getJson(self::API . '/payment-options')->assertJsonPath('data.online', false);
        $this->postJson(self::API . "/bookings/{$b->id}/pay")->assertStatus(422)->assertJsonPath('code', 'PAYMENT_UNAVAILABLE');
        $this->assertStringContainsString('switched off', $factory->status()['message']);

        // a provider this module cannot take payments for is reported, not silently swapped for another
        $this->cfg('payment_gateway_enabled', '1');
        $this->cfg('payment_gateway_provider', 'stripe');
        $this->getJson(self::API . '/payment-options')->assertJsonPath('data.online', false);
        $st = $factory->status();
        $this->assertFalse($st['supported']);
        $this->assertStringContainsString('Stripe', $st['message']);

        // back on Razorpay with keys: online works and the payment is opened in the admin's currency
        $this->cfg('payment_gateway_provider', 'razorpay');
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_CUR1', 'status' => 'created'], 200)]);
        $this->getJson(self::API . '/payment-options')->assertJsonPath('data.online', true)->assertJsonPath('data.gateway', 'razorpay');
        $this->postJson(self::API . "/bookings/{$b->id}/pay")->assertOk()->assertJsonPath('data.payment.currency', 'USD');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/orders') && $r['currency'] === 'USD');
        $this->assertSame('USD', ServicePayment::firstOrFail()->currency);
        $this->assertSame('ok', $factory->status()['ready'] ? 'ok' : 'not ready');

        // admin pages print the admin's symbol, not a fixed one
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get('/admin/service-panel/market/finance/payments')->assertOk()->assertSee('$');
        $this->actingAs($admin)->get('/admin/service-panel/market/settings')->assertOk()->assertSee('Payments and currency come from the main settings')->assertSee('USD');
    }

    // ───────────── webhooks ─────────────

    private function webhook(array $body, ?string $signature = null)
    {
        $json = json_encode($body);

        return $this->call('POST', self::API . '/webhooks/test', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TEST_SIGNATURE' => $signature ?? TestPaymentGateway::sign($json), 'HTTP_ACCEPT' => 'application/json'], $json);
    }

    public function test_a_signed_webhook_confirms_the_payment_once_and_a_forged_or_wrong_amount_one_changes_nothing(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        [$payment] = $this->startPayment($b, $u);
        $event = ['event_id' => 'evt_1', 'type' => 'payment.paid', 'order_id' => $payment['order_id'], 'payment_id' => 'pay_w1', 'amount_minor' => 50000];

        $this->webhook($event, 'forged')->assertStatus(400);
        $this->webhook(['amount_minor' => 100] + $event)->assertStatus(400);   // right signature, wrong amount
        $this->assertSame(BookingStatus::PendingConfirmation, $b->refresh()->status);

        $this->webhook($event)->assertOk()->assertJsonPath('processed', true);
        $this->assertSame(BookingStatus::Confirmed, $b->refresh()->status);
        $this->webhook($event)->assertOk();   // the gateway retries
        $this->assertSame(50000, $this->escrow());
        $this->assertSame(1, ServicePayment::where('status', 'paid')->count());

        $this->webhook(['type' => 'payment.paid', 'order_id' => 'nope', 'amount_minor' => 1])->assertOk()->assertJsonPath('processed', false);
        $this->webhook(['type' => 'something.else'])->assertOk()->assertJsonPath('processed', false);
        $this->postJson(self::API . '/webhooks/unknown', [])->assertNotFound();
    }

    public function test_a_payment_that_arrives_after_the_booking_ended_is_sent_straight_back(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        [$payment] = $this->startPayment($b, $u);

        // the customer cancelled before paying; then the money arrives anyway
        app(BookingService::class)->cancel($b, 'customer', $u->id, 'changed my mind');
        $this->webhook(['event_id' => 'evt_late', 'type' => 'payment.paid', 'order_id' => $payment['order_id'], 'payment_id' => 'pay_late', 'amount_minor' => 50000])->assertOk();

        $b->refresh();
        $this->assertSame(BookingStatus::Cancelled, $b->status, 'a cancelled booking is not revived by a late payment');
        $refund = ServiceRefund::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(50000, $refund->amount_minor);
        $this->assertSame('processed', $refund->status->value);
        $this->assertSame(PaymentStatus::Refunded, $b->payment_status);
        $this->assertSame(0, $this->escrow(), 'everything that came in went back out');
    }

    // ───────────── earnings and commission ─────────────

    public function test_a_completed_online_job_earns_the_provider_the_price_less_commission_and_the_books_balance(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);

        $e = ProviderEarning::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame('online', $e->collected_as);
        $this->assertSame(50000, $e->gross_minor);
        $this->assertSame(7500, $e->commission_minor, '15% of 500');
        $this->assertSame(42500, $e->net_minor);
        $this->assertSame('pending', $e->status);

        $this->assertSame(42500, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(7500, Ledger::balance(Ledger::REVENUE));
        $this->assertSame(Ledger::balance(Ledger::PROVIDER, $p->id) + Ledger::balance(Ledger::REVENUE), $this->escrow(), 'money held = owed to the provider + our income');

        // completing again (a retry) books nothing more
        app(SettlementService::class)->onCompleted($b->refresh());
        $this->assertSame(1, ProviderEarning::where('booking_id', $b->id)->count());
        $this->assertSame(7500, Ledger::balance(Ledger::REVENUE));
    }

    public function test_the_most_specific_commission_rule_wins_and_never_exceeds_the_price(): void
    {
        $p = $this->provider();
        CommissionRule::create(['percent' => 20, 'note' => 'platform wide']);
        CommissionRule::create(['service_id' => $this->svc->id, 'percent' => 12]);
        CommissionRule::create(['provider_id' => $p->id, 'percent' => 10]);
        CommissionRule::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'percent' => 8, 'fixed_minor' => 500]);
        CommissionRule::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'percent' => 99, 'is_active' => false]);

        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        $e = ProviderEarning::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(4500, $e->commission_minor, '8% of 500 plus 5 fixed');

        $greedy = $this->provider();
        CommissionRule::create(['provider_id' => $greedy->id, 'percent' => 100, 'fixed_minor' => 99999]);
        [$u, $a] = $this->customer();
        $b2 = $this->paidBooking($u, $a, '2026-12-04 10:00:00');
        $this->completeJob($b2, $greedy);
        $e2 = ProviderEarning::where('booking_id', $b2->id)->firstOrFail();
        $this->assertSame(50000, $e2->commission_minor, 'capped at the price');
        $this->assertSame(0, $e2->net_minor);
    }

    public function test_a_cash_job_leaves_the_provider_owing_the_commission(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, 'cod');
        $this->completeJob($b, $p);

        $e = ProviderEarning::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame('cash', $e->collected_as);
        $this->assertSame(-7500, $e->net_minor);
        $this->assertSame(-7500, Ledger::balance(Ledger::PROVIDER, $p->id), 'a debt on the provider account');
        $this->assertSame(7500, Ledger::balance(Ledger::REVENUE));
        $this->assertSame(PaymentStatus::Captured, $b->refresh()->payment_status, 'the cash was handed over');
        $this->assertSame(0, $this->escrow(), 'the platform never held this money');
    }

    // ───────────── cancellations and refunds ─────────────

    public function test_cancelling_a_paid_booking_in_time_refunds_everything(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();   // job is 2 days away: well inside the free window
        app(BookingService::class)->cancel($b, 'customer', $b->user_id, 'plans changed');

        $b->refresh();
        $refund = ServiceRefund::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(50000, $refund->amount_minor);
        $this->assertSame('processed', $refund->status->value);
        $this->assertSame(PaymentStatus::Refunded, $b->payment_status);
        $this->assertSame(0, $this->escrow());

        // cancelling again can never refund twice
        app(RefundService::class)->onBookingCancelled($b, $b->cancellation, null, false);
        $this->assertSame(1, ServiceRefund::where('booking_id', $b->id)->count());
    }

    public function test_a_late_cancellation_keeps_the_fee_and_pays_the_provider_who_had_accepted(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail(), $p->user);
        Carbon::setTestNow(Carbon::parse('2026-12-03 08:00:00')); // two hours before: inside the 24 hour window

        app(BookingService::class)->cancel($b->refresh(), 'customer', $b->user_id, 'sorry');

        $refund = ServiceRefund::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(40000, $refund->amount_minor, '500 less the 20% fee');
        $fee = ProviderEarning::where('booking_id', $b->id)->where('kind', 'fee')->firstOrFail();
        $this->assertSame(10000, $fee->gross_minor);
        $this->assertSame(1500, $fee->commission_minor);
        $this->assertSame(8500, $fee->net_minor, 'the provider had accepted, so they get the fee less commission');
        $this->assertSame(10000, $this->escrow(), 'the fee stays with us until it is paid out');
        $this->assertSame(8500, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(1500, Ledger::balance(Ledger::REVENUE));
    }

    public function test_a_late_cancellation_before_any_provider_accepted_is_all_ours(): void
    {
        $this->provider();
        $b = $this->paidBooking();
        Carbon::setTestNow(Carbon::parse('2026-12-03 08:00:00'));
        app(BookingService::class)->cancel($b->refresh(), 'customer', $b->user_id, 'sorry');

        $this->assertSame(0, ProviderEarning::count());
        $this->assertSame(10000, Ledger::balance(Ledger::REVENUE));
        $this->assertSame(40000, ServiceRefund::first()->amount_minor);
    }

    public function test_cancelling_a_pay_after_service_booking_refunds_nothing(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, 'cod');
        app(BookingService::class)->cancel($b, 'customer', $u->id, 'no');
        $this->assertSame(0, ServiceRefund::count());
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_refunds_can_never_exceed_what_was_paid_and_an_admin_refund_takes_the_provider_share_back(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        $refunds = app(RefundService::class);

        $r = $refunds->request($b->refresh(), 20000, 'Part of the work was not done', 'admin', 1);
        $this->assertSame(20000, $r->amount_minor);
        // 40% of the job came back, so 40% of the earning goes back too
        $adj = ProviderEarning::where('booking_id', $b->id)->where('kind', 'adjustment')->firstOrFail();
        $this->assertSame(-20000, $adj->gross_minor);
        $this->assertSame(-3000, $adj->commission_minor);
        $this->assertSame(-17000, $adj->net_minor);
        $this->assertSame(42500 - 17000, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(PaymentStatus::PartiallyRefunded, $b->refresh()->payment_status);

        $more = $refunds->request($b, 999999, 'Everything else', 'admin', 1);
        $this->assertSame(30000, $more->amount_minor, 'clipped to what is left');
        $this->assertNull($refunds->request($b, 100, 'one more', 'admin', 1), 'nothing left to refund');
        $this->assertSame(PaymentStatus::Refunded, $b->refresh()->payment_status);
        $this->assertSame(0, $this->escrow());
        $this->assertSame(0, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(0, Ledger::balance(Ledger::REVENUE));
    }

    public function test_an_automatic_refund_for_one_cause_is_only_made_once(): void
    {
        $this->provider();
        $b = $this->paidBooking();
        $refunds = app(RefundService::class);
        $a = $refunds->request($b, 10000, 'x', 'system', null, 'cause-1');
        $again = $refunds->request($b, 10000, 'x', 'system', null, 'cause-1');
        $this->assertSame($a->id, $again->id);
        $this->assertSame(1, ServiceRefund::count());
    }

    public function test_a_refund_the_gateway_refuses_is_retried_until_it_goes_through(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $b->forceFill(['payment_status' => PaymentStatus::Captured])->save();
        $payment = ServicePayment::create(['booking_id' => $b->id, 'user_id' => $u->id, 'gateway' => 'razorpay', 'amount_minor' => 50000, 'currency' => 'INR']);
        $payment->forceFill(['status' => 'paid', 'gateway_order_id' => 'order_1', 'gateway_payment_id' => 'pay_1', 'paid_at' => now()])->save();
        Ledger::credit('payment-' . $payment->id, Ledger::ESCROW, 50000, 'payment', $b->id);
        $this->cfg('razorpay_key', 'rzp_test_key');
        $this->cfg('razorpay_secret', 'rzp_secret');

        Http::fake(['api.razorpay.com/*' => Http::sequence()->push(['error' => 'down'], 500)->push(['id' => 'rfnd_1', 'status' => 'processed'], 200)]);

        $refund = app(RefundService::class)->request($b, 50000, 'test', 'admin', 1);
        $this->assertSame('failed', $refund->refresh()->status->value);
        $this->assertSame(50000, $this->escrow(), 'nothing left until it really went');
        $this->assertSame(PaymentStatus::Captured, $b->refresh()->payment_status);

        $this->assertSame(0, app(RefundService::class)->processDue(), 'too soon to retry');
        Carbon::setTestNow(now()->addMinutes(6));
        $this->assertSame(1, app(RefundService::class)->processDue());
        $refund->refresh();
        $this->assertSame('processed', $refund->status->value);
        $this->assertSame('rfnd_1', $refund->gateway_refund_id);
        $this->assertSame(0, $this->escrow());
    }

    // ───────────── payouts ─────────────

    public function test_earnings_become_payable_after_the_waiting_period_and_not_while_something_is_open(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        $settle = app(SettlementService::class);

        $this->assertSame(0, $settle->releaseDue(), 'still inside the 48 hour window');
        Carbon::setTestNow(now()->addHours(49));
        \DB::table('service_booking_issues')->insert(['booking_id' => $b->id, 'type' => 'dispute', 'raised_by_type' => 'customer', 'reason' => 'x', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, $settle->releaseDue(), 'a dispute is open');

        \DB::table('service_booking_issues')->update(['status' => 'resolved']);
        $this->assertSame(1, $settle->releaseDue());
        $this->assertSame(['available' => 42500, 'pending' => 0, 'in_payout' => 0, 'paid' => 0], $settle->balance($p));
    }

    public function test_a_payout_needs_a_verified_bank_the_minimum_and_a_bank_reference_to_be_marked_paid(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();
        $payouts = app(PayoutService::class);

        // a bank that has not been verified
        $p->bank->update(['status' => 'pending']);
        $this->assertRefused(fn () => $payouts->request($p), 'bank account');
        $p->bank->update(['status' => 'verified']);

        // below the minimum (the default is 500, and this job earned 425)
        $this->assertRefused(fn () => $payouts->request($p), 'smallest payout');
        $this->cfg('service_min_payout', 100);

        $payout = $payouts->request($p);
        $this->assertSame(42500, $payout->amount_minor);
        $this->assertSame('XXXXXXXX9012', $payout->bank_snapshot['account_number'], 'the full number is never copied around');
        $this->assertSame(['available' => 0, 'pending' => 0, 'in_payout' => 42500, 'paid' => 0], app(SettlementService::class)->balance($p));
        $this->assertRefused(fn () => $payouts->request($p), 'already have a payout');

        $admin = User::factory()->create();
        $this->assertRefused(fn () => $payouts->markPaid($payout, $admin, '  '), 'bank reference');
        $payouts->markPaid($payout, $admin, 'UTR123456');
        $this->assertSame('paid', $payout->refresh()->status);
        $this->assertSame(0, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(0, $this->escrow() - 7500, 'only our commission is left in the pot');
        $this->assertRefused(fn () => $payouts->markPaid($payout, $admin, 'UTR again'), 'not waiting');
    }

    public function test_a_failed_payout_returns_the_earnings_and_cash_debts_reduce_what_is_paid(): void
    {
        $p = $this->provider();
        $online = $this->paidBooking();
        $this->completeJob($online, $p);
        [$u, $a] = $this->customer();
        $cash = $this->book($u, $a, 'cod', '2026-12-04 10:00:00');
        $this->completeJob($cash, $p);
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();
        $this->cfg('service_min_payout', 100);
        $payouts = app(PayoutService::class);
        $admin = User::factory()->create();

        $payout = $payouts->request($p);
        $this->assertSame(42500 - 7500, $payout->amount_minor, 'what we owe them minus the commission they owe us on the cash job');

        $payouts->release($payout, $admin, 'failed', 'Bank rejected the transfer');
        $this->assertSame('failed', $payout->refresh()->status);
        $this->assertSame(35000, app(SettlementService::class)->balance($p)['available']);
        $second = $payouts->request($p);   // can ask again
        $this->assertSame(35000, $second->amount_minor);
    }

    public function test_the_admin_can_create_payouts_for_everyone_who_is_owed(): void
    {
        $owed = $this->provider();
        $this->provider();                  // nothing owed
        $noBank = $this->provider(false);   // owed but no verified bank
        $b1 = $this->paidBooking();
        $this->completeJob($b1, $owed);
        [$u, $a] = $this->customer();
        $b2 = $this->paidBooking($u, $a, '2026-12-04 10:00:00');
        $this->completeJob($b2, $noBank);
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();
        $this->cfg('service_min_payout', 100);

        $this->assertSame(1, app(PayoutService::class)->generateAll(User::factory()->create()));
        $this->assertSame(1, ProviderPayout::count());
        $this->assertSame($owed->id, ProviderPayout::first()->provider_id);
    }

    // ───────────── the ledger and the provider API ─────────────

    public function test_ledger_entries_cannot_be_changed_or_deleted_or_booked_twice(): void
    {
        $this->provider();
        $b = $this->paidBooking();
        $entry = LedgerEntry::firstOrFail();

        $this->expectException(\LogicException::class);
        try {
            $entry->update(['amount_minor' => 1]);
        } finally {
            $this->assertSame(50000, $entry->fresh()->amount_minor);
        }
    }

    public function test_the_same_ledger_event_is_only_booked_once(): void
    {
        Ledger::credit('k1', Ledger::REVENUE, 100, 'adjustment');
        Ledger::credit('k1', Ledger::REVENUE, 100, 'adjustment');
        Ledger::credit('k2', Ledger::REVENUE, 0, 'adjustment');   // nothing moved
        $this->assertSame(1, LedgerEntry::count());
        $this->assertSame(100, Ledger::balance(Ledger::REVENUE));
    }

    public function test_only_the_owner_sees_earnings_and_can_ask_for_a_payout_over_the_api(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();

        Sanctum::actingAs($p->user);
        $this->getJson('/api/v1/provider/earnings')->assertOk()
            ->assertJsonPath('data.balance.available', 425)->assertJsonPath('data.items.0.net', 425)->assertJsonPath('data.minimum_payout', 500)->assertJsonCount(1, 'data.items');
        $this->postJson('/api/v1/provider/payouts/request')->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');   // below the minimum of 500
        $this->cfg('service_min_payout', 100);
        $this->postJson('/api/v1/provider/payouts/request')->assertCreated()->assertJsonPath('data.amount', 425)->assertJsonPath('data.status', 'requested');
        $this->getJson('/api/v1/provider/payouts')->assertOk()->assertJsonCount(1, 'data');

        $manager = User::factory()->create();
        $p->staff()->create(['user_id' => $manager->id, 'staff_role' => 'manager', 'status' => 'active']);
        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/provider/earnings')->assertStatus(403);
        $this->postJson('/api/v1/provider/payouts/request')->assertStatus(403);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/provider/earnings')->assertStatus(404);
    }

    public function test_an_admin_resolving_a_provider_no_show_refunds_the_customer(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail(), $p->user);
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:30:00'));
        app(BookingCompletionService::class)->reportProviderNoShow($b->refresh(), $b->customer, 'Nobody came');

        $issue = $b->issues()->firstOrFail();
        app(BookingCompletionService::class)->resolve($issue, User::factory()->create(), 'close', 'Provider did not turn up');

        $this->assertSame(BookingStatus::Closed, $b->refresh()->status);
        $this->assertSame(50000, ServiceRefund::where('booking_id', $b->id)->firstOrFail()->amount_minor);
        $this->assertSame(0, $this->escrow());
    }

    // ───────────── the real Razorpay gateway (HTTP faked) ─────────────

    public function test_razorpay_orders_are_created_in_paise_and_the_client_never_gets_the_secret(): void
    {
        $this->provider();
        $this->cfg('razorpay_key', 'rzp_test_key');
        $this->cfg('razorpay_secret', 'rzp_super_secret');
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_RZP1', 'status' => 'created'], 200)]);

        $gateway = new \App\Modules\ServiceBooking\Finance\Gateways\RazorpayPaymentGateway();
        $payment = ServicePayment::create(['booking_id' => $b->id, 'user_id' => $u->id, 'gateway' => 'razorpay', 'amount_minor' => 50000, 'currency' => 'INR']);
        $order = $gateway->createOrder($payment, $b);

        $this->assertSame('order_RZP1', $order['order_id']);
        $this->assertSame('rzp_test_key', $order['client']['key']);
        $this->assertStringNotContainsString('rzp_super_secret', json_encode($order));
        Http::assertSent(fn ($r) => $r->url() === 'https://api.razorpay.com/v1/orders' && $r['amount'] === 50000 && $r['currency'] === 'INR' && $r->hasHeader('Authorization'));

        // the proof the app sends back
        $payment->forceFill(['gateway_order_id' => 'order_RZP1'])->save();
        $sig = hash_hmac('sha256', 'order_RZP1|pay_RZP1', 'rzp_super_secret');
        $this->assertSame('pay_RZP1', $gateway->verifyCheckout($payment, ['razorpay_payment_id' => 'pay_RZP1', 'razorpay_signature' => $sig]));
        $this->expectException(\App\Modules\ServiceBooking\Finance\Gateways\GatewayException::class);
        $gateway->verifyCheckout($payment, ['razorpay_payment_id' => 'pay_RZP1', 'razorpay_signature' => 'nope']);
    }

    public function test_a_razorpay_webhook_needs_its_signature_and_confirms_the_booking(): void
    {
        $this->provider();
        $this->cfg('razorpay_webhook_secret', 'whsec_1');
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $payment = ServicePayment::create(['booking_id' => $b->id, 'user_id' => $u->id, 'gateway' => 'razorpay', 'amount_minor' => 50000, 'currency' => 'INR', 'expires_at' => now()->addMinutes(15)]);
        $payment->forceFill(['gateway_order_id' => 'order_W1'])->save();
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_W1', 'order_id' => 'order_W1', 'amount' => 50000, 'entity' => 'payment']]]]);
        $call = fn (string $sig) => $this->call('POST', self::API . '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig, 'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_W1', 'HTTP_ACCEPT' => 'application/json'], $body);

        $call('wrong')->assertStatus(400);
        $this->assertSame(BookingStatus::PendingConfirmation, $b->refresh()->status);

        $call(hash_hmac('sha256', $body, 'whsec_1'))->assertOk()->assertJsonPath('processed', true);
        $this->assertSame(BookingStatus::Confirmed, $b->refresh()->status);
        $this->assertSame('pay_W1', $payment->refresh()->gateway_payment_id);
        $this->assertSame(50000, $this->escrow());
    }

    public function test_razorpay_refunds_are_sent_with_the_payment_id_and_the_amount_in_paise(): void
    {
        $this->provider();
        $this->cfg('razorpay_key', 'rzp_test_key');
        $this->cfg('razorpay_secret', 'rzp_super_secret');
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $b->forceFill(['payment_status' => PaymentStatus::Captured])->save();
        $payment = ServicePayment::create(['booking_id' => $b->id, 'user_id' => $u->id, 'gateway' => 'razorpay', 'amount_minor' => 50000, 'currency' => 'INR']);
        $payment->forceFill(['status' => 'paid', 'gateway_order_id' => 'order_R', 'gateway_payment_id' => 'pay_R', 'paid_at' => now()])->save();
        Ledger::credit('payment-' . $payment->id, Ledger::ESCROW, 50000, 'payment', $b->id);
        // the gateway accepts the refund but settles it later: it is "processing" until the webhook says so
        Http::fake(['api.razorpay.com/v1/payments/pay_R/refund' => Http::response(['id' => 'rfnd_R', 'status' => 'pending'], 200)]);

        $refund = app(RefundService::class)->request($b, 12345, 'Goodwill', 'admin', 1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/pay_R/refund') && $r['amount'] === 12345);
        $this->assertSame('processing', $refund->refresh()->status->value);
        $this->assertSame(50000, $this->escrow(), 'not booked as gone until the gateway confirms');

        $this->cfg('razorpay_webhook_secret', 'whsec_1');
        $body = json_encode(['event' => 'refund.processed', 'payload' => ['refund' => ['entity' => ['id' => 'rfnd_R', 'payment_id' => 'pay_R', 'amount' => 12345]]]]);
        $this->call('POST', self::API . '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_1'), 'HTTP_ACCEPT' => 'application/json'], $body)->assertOk();

        $this->assertSame('processed', $refund->refresh()->status->value);
        $this->assertSame(50000 - 12345, $this->escrow());
        $this->assertSame(PaymentStatus::PartiallyRefunded, $b->refresh()->payment_status);
    }

    // ───────────── admin and portal pages ─────────────

    private function admin(): User
    {
        \Spatie\Permission\Models\Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_every_finance_tab_renders_for_an_admin_and_not_for_anyone_else(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        app(RefundService::class)->request($b->refresh(), 10000, 'Goodwill', 'admin', 1);
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();
        $this->cfg('service_min_payout', 100);
        app(PayoutService::class)->request($p);
        CommissionRule::create(['percent' => 11, 'note' => 'launch offer']);

        $admin = $this->admin();
        $m = '/admin/service-panel/market/finance';
        foreach (['', '/payments', '/refunds', '/payouts', '/earnings', '/ledger', '/commission', '/commission/new'] as $page) {
            $this->actingAs($admin)->get($m . $page)->assertOk();
        }
        // the old ?tab= links still land on the right page
        foreach (['payments', 'refunds', 'payouts', 'earnings', 'ledger', 'commission'] as $tab) {
            $this->actingAs($admin)->get($m . '?tab=' . $tab)->assertRedirect($m . '/' . $tab);
        }
        $this->actingAs($admin)->get($m . '/payouts')->assertSee('Mark paid')->assertSee('XXXXXXXX9012');
        $payout = ProviderPayout::firstOrFail();
        $this->actingAs($admin)->get($m . '/payouts/' . $payout->id)->assertOk()->assertSee('Settle this payout')->assertSee('XXXXXXXX9012');
        $this->actingAs($admin)->get($m . '/payouts?status=paid')->assertOk()->assertDontSee('Mark paid');
        $this->actingAs($admin)->get($m . '/commission')->assertSee('launch offer');
        $this->actingAs($admin)->get($m . '/commission/' . CommissionRule::where('note', 'launch offer')->value('id') . '/edit')->assertOk()->assertSee('launch offer');
        $this->actingAs($admin)->get($m . '/ledger?booking=' . $b->id)->assertOk()->assertSee('commission');
        $this->actingAs($admin)->get($m . '/earnings?provider=' . $p->id)->assertOk();
        $this->actingAs($admin)->get($m . '/payments?status=paid')->assertOk();
        $this->actingAs($admin)->get('/admin/service-panel/market/bookings/' . $b->id)->assertOk()->assertSee('Refund customer')->assertSee('commission');

        $this->actingAs($b->customer)->get('/admin/service-panel/market/finance')->assertRedirect();
        $this->actingAs($p->user)->get('/admin/service-panel/market/finance')->assertRedirect();
        $this->actingAs($b->customer)->post('/admin/service-panel/market/finance/payouts/generate')->assertRedirect();
    }

    public function test_an_admin_refunds_pays_out_and_sets_commission_from_the_pages(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $admin = $this->admin();
        $base = '/admin/service-panel/market';

        $this->actingAs($admin)->post("$base/bookings/{$b->id}/refund", ['amount' => 0, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post("$base/bookings/{$b->id}/refund", ['amount' => 120.50, 'reason' => 'Late arrival'])->assertSessionHas('success');
        $this->assertSame(12050, ServiceRefund::where('booking_id', $b->id)->firstOrFail()->amount_minor);
        $this->actingAs($admin)->post("$base/bookings/{$b->id}/refund", ['amount' => 100000, 'reason' => 'too much'])->assertSessionHas('success');
        $this->assertSame(50000, (int) ServiceRefund::where('booking_id', $b->id)->sum('amount_minor'), 'never more than was paid');
        $this->actingAs($admin)->post("$base/bookings/{$b->id}/refund", ['amount' => 5, 'reason' => 'again'])->assertSessionHas('error');
        $this->assertSame(0, $this->escrow());

        // a rule from the page changes what the next job earns
        $this->actingAs($admin)->post("$base/finance/rules", ['provider_id' => $p->id, 'percent' => 5, 'fixed' => 0, 'note' => 'partner'])->assertSessionHas('success');
        $this->actingAs($admin)->post("$base/finance/rules", ['percent' => 150])->assertSessionHasErrors('percent');
        [$u, $a] = $this->customer();
        $b2 = $this->paidBooking($u, $a, '2026-12-04 10:00:00');
        $this->completeJob($b2, $p);
        $this->assertSame(2500, ProviderEarning::where('booking_id', $b2->id)->firstOrFail()->commission_minor, '5% of 500');
        $rule = CommissionRule::firstOrFail();
        $this->actingAs($admin)->delete("$base/finance/rules/{$rule->id}")->assertSessionHas('success');
        $this->assertSame(0, CommissionRule::count());

        // payouts from the pages
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();
        $this->cfg('service_min_payout', 100);
        $this->actingAs($admin)->post("$base/finance/payouts/generate")->assertSessionHas('success');
        $payout = ProviderPayout::firstOrFail();
        $this->actingAs($admin)->post("$base/finance/payouts/{$payout->id}/paid", ['reference' => ''])->assertSessionHasErrors('reference');
        $this->actingAs($admin)->post("$base/finance/payouts/{$payout->id}/paid", ['reference' => 'UTR998877'])->assertSessionHas('success');
        $this->assertSame('paid', $payout->refresh()->status);
        $this->actingAs($admin)->post("$base/finance/payouts/{$payout->id}/release", ['status' => 'failed', 'note' => 'too late'])->assertSessionHas('error');
    }

    public function test_the_portal_earnings_page_shows_money_and_requests_a_payout_for_the_owner_only(): void
    {
        $p = $this->provider();
        $b = $this->paidBooking();
        $this->completeJob($b, $p);
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();

        $this->actingAs($p->user)->get('/provider/earnings')->assertOk()->assertSee('425.00')->assertSee('Request payout')->assertSee($b->booking_number);
        $this->actingAs($p->user)->post('/provider/payouts/request')->assertSessionHas('error');   // 425 is below the default minimum of 500
        $this->cfg('service_min_payout', 100);
        $this->actingAs($p->user)->post('/provider/payouts/request')->assertSessionHas('success');
        $this->actingAs($p->user)->get('/provider/earnings')->assertSee('Requested');

        $manager = User::factory()->create();
        $p->staff()->create(['user_id' => $manager->id, 'staff_role' => 'manager', 'status' => 'active']);
        $manager->assignRole(\App\Modules\ServiceBooking\Support\ServiceRoles::PROVIDER_STAFF);
        $this->actingAs($manager)->get('/provider/earnings')->assertForbidden();
        $this->actingAs($manager)->post('/provider/payouts/request')->assertForbidden();
    }

    public function test_the_customer_sees_what_was_paid_and_what_has_come_back(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        Sanctum::actingAs($u);
        $this->getJson(self::API . "/bookings/{$b->id}")->assertJsonPath('data.payment.can_pay', true)->assertJsonPath('data.payment.paid', 0);

        [$payment] = $this->startPayment($b, $u);
        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", $this->proof($payment))->assertOk();
        $this->getJson(self::API . "/bookings/{$b->id}")->assertJsonPath('data.payment.can_pay', false)->assertJsonPath('data.payment.paid', 500)->assertJsonPath('data.payment.status', 'captured');

        app(RefundService::class)->request($b->refresh(), 20000, 'Goodwill', 'admin', 1);
        $this->getJson(self::API . "/bookings/{$b->id}")->assertJsonPath('data.payment.refunded', 200)->assertJsonPath('data.payment.status', 'partially_refunded');
    }

    private function assertRefused(callable $fn, string $needle): void
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            $this->assertStringContainsStringIgnoringCase($needle, $e->getMessage());

            return;
        }
        $this->fail("expected a refusal mentioning \"$needle\"");
    }
}
