<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Finance\Gateways\TestPaymentGateway;
use App\Modules\ServiceBooking\Finance\Ledger;
use App\Modules\ServiceBooking\Finance\RefundService;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\CouponRedemption;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ProviderEarning;
use App\Modules\ServiceBooking\Models\ServiceCoupon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\BookingStateService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplacePromotionsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/service';

    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Promo', 'slug' => 'promo', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'promo-ac', 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function provider(): ServiceProvider
    {
        $this->seq++;
        $p = app(ProviderOnboardingService::class)->register(User::factory()->create(), ['provider_type' => 'individual', 'display_name' => 'Pro ' . $this->seq]);
        $p->forceFill(['status' => ProviderStatus::Approved, 'max_concurrent_jobs' => 9])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);

        return $p->refresh();
    }

    private function customer(): array
    {
        $u = User::factory()->create();
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return [$u, $a];
    }

    private function coupon(array $over = []): ServiceCoupon
    {
        static $n = 0;
        $n++;

        return ServiceCoupon::create($over + ['code' => "SAVE$n", 'title' => 'Save', 'discount_type' => 'percent', 'value' => 10, 'per_user_limit' => 1, 'funded_by' => 'platform', 'is_active' => true]);
    }

    private function book(User $u, Address $a, ?string $code, string $method = 'cod', string $at = '2026-12-03 10:00:00'): Booking
    {
        return app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => $method, 'coupon_code' => $code]);
    }

    private function refused(callable $fn, string $needle): void
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            $this->assertSame('COUPON_INVALID', $e->errorCode);
            $this->assertStringContainsStringIgnoringCase($needle, $e->getMessage());

            return;
        }
        $this->fail("expected the code to be refused ($needle)");
    }

    // ───────────── quote ─────────────

    public function test_a_code_takes_its_discount_off_the_quote_and_the_server_decides_how_much(): void
    {
        $this->provider();
        [$u] = $this->customer();
        $this->coupon(['code' => 'TEN', 'title' => '10% off']);
        Sanctum::actingAs($u);

        $this->postJson(self::API . '/pricing/quote', ['service_id' => $this->svc->id, 'coupon_code' => 'ten'])->assertOk()
            ->assertJsonPath('data.discount', 50)->assertJsonPath('data.total', 450)->assertJsonPath('data.coupon.code', 'TEN')->assertJsonPath('data.coupon.discount', 50);
        // no code: full price
        $this->postJson(self::API . '/pricing/quote', ['service_id' => $this->svc->id])->assertOk()->assertJsonPath('data.total', 500)->assertJsonMissingPath('data.coupon');
        // the app cannot send its own discount
        $this->postJson(self::API . '/pricing/quote', ['service_id' => $this->svc->id, 'coupon_code' => 'TEN', 'discount' => 400, 'total' => 1])->assertOk()->assertJsonPath('data.total', 450);
    }

    public function test_a_code_is_refused_with_a_reason_the_customer_can_act_on(): void
    {
        $this->provider();
        [$u] = $this->customer();
        $other = $this->svc->replicate(['slug'])->fill(['slug' => 'other-svc', 'name' => 'Other']);
        $other->save();
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->coupon(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->coupon(['code' => 'OLD', 'ends_at' => now()->subDay()]);
        $this->coupon(['code' => 'ONLYOTHER', 'service_ids' => [$other->id]]);
        $this->coupon(['code' => 'BIGSPEND', 'min_order_minor' => 100000]);
        Sanctum::actingAs($u);

        foreach ([['NOPE', 'not valid'], ['OFF', 'no longer active'], ['LATER', 'not active yet'], ['OLD', 'expired'], ['ONLYOTHER', 'does not apply'], ['BIGSPEND', 'Spend at least']] as [$code, $why]) {
            $this->postJson(self::API . '/pricing/quote', ['service_id' => $this->svc->id, 'coupon_code' => $code])
                ->assertStatus(422)->assertJsonPath('code', 'COUPON_INVALID')->assertJsonFragment(['message' => $this->messageFor($code, $why)]);
        }
    }

    private function messageFor(string $code, string $why): string
    {
        return [
            'NOPE' => 'That code is not valid.', 'OFF' => 'That code is no longer active.', 'LATER' => 'That code is not active yet.', 'OLD' => 'That code has expired.',
            'ONLYOTHER' => 'That code does not apply to this service.', 'BIGSPEND' => 'Spend at least ₹1,000.00 to use that code.',
        ][$code];
    }

    public function test_a_percentage_is_capped_and_a_flat_amount_never_exceeds_the_price(): void
    {
        $this->provider();
        [$u] = $this->customer();
        $this->coupon(['code' => 'HALF', 'value' => 50, 'max_discount_minor' => 7500]);
        $this->coupon(['code' => 'HUGE', 'discount_type' => 'flat', 'value' => 9999]);
        Sanctum::actingAs($u);

        $this->postJson(self::API . '/pricing/quote', ['service_id' => $this->svc->id, 'coupon_code' => 'HALF'])->assertJsonPath('data.discount', 75)->assertJsonPath('data.total', 425);
        $this->postJson(self::API . '/pricing/quote', ['service_id' => $this->svc->id, 'coupon_code' => 'HUGE'])->assertJsonPath('data.discount', 500)->assertJsonPath('data.total', 0);
    }

    // ───────────── using a code ─────────────

    public function test_a_booking_holds_its_code_and_limits_are_enforced(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        [$u2, $a2] = $this->customer();
        $this->coupon(['code' => 'ONCE']);
        $this->coupon(['code' => 'LAST', 'usage_limit' => 1, 'per_user_limit' => 5]);

        $b = $this->book($u, $a, 'ONCE');
        $this->assertEquals(450, $b->total);
        $this->assertEquals(50, $b->discount);
        $this->assertSame('ONCE', $b->meta['coupon']['code']);
        $this->assertSame(5000, $b->meta['coupon']['discount_minor']);
        $this->assertSame(1, CouponRedemption::where('status', 'reserved')->count());

        $this->refused(fn () => $this->book($u, $a, 'ONCE', 'cod', '2026-12-04 10:00:00'), 'already used');   // once per customer
        $this->assertNotNull($this->book($u2, $a2, 'ONCE')->meta['coupon'], 'but another customer can use it');

        $this->book($u, $a, 'LAST', 'cod', '2026-12-05 10:00:00');
        $this->refused(fn () => $this->book($u2, $a2, 'LAST', 'cod', '2026-12-06 10:00:00'), 'fully used');   // the code itself is used up
        $this->assertSame(3, Booking::count(), 'a refused code leaves no booking behind');
    }

    public function test_a_code_comes_back_when_the_booking_never_happens(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'ONCE']);
        $b = $this->book($u, $a, 'ONCE');
        app(BookingService::class)->cancel($b, 'customer', $u->id, 'changed my mind');

        $this->assertSame('released', CouponRedemption::firstOrFail()->status);
        $again = $this->book($u, $a, 'ONCE', 'cod', '2026-12-04 10:00:00');
        $this->assertSame('ONCE', $again->meta['coupon']['code']);
    }

    public function test_a_first_booking_code_is_refused_to_a_returning_customer(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'WELCOME', 'first_booking_only' => true]);
        $this->book($u, $a, null);   // their first booking, without a code

        $this->refused(fn () => $this->book($u, $a, 'WELCOME', 'cod', '2026-12-04 10:00:00'), 'first booking');
        [$fresh, $fa] = $this->customer();
        $this->assertNotNull($this->book($fresh, $fa, 'WELCOME')->meta['coupon']);
    }

    public function test_a_code_that_takes_the_whole_price_confirms_the_booking_without_a_payment(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'FREE', 'value' => 100]);

        $b = $this->book($u, $a, 'FREE', 'online');
        $this->assertEquals(0, $b->total);
        $this->assertSame(BookingStatus::Confirmed, $b->status, 'nothing to pay, so nothing to wait for');
    }

    public function test_the_booking_endpoint_applies_the_code_and_reports_a_bad_one(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'TEN', 'per_user_limit' => 5]);
        Sanctum::actingAs($u);
        $body = ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod'];

        $this->postJson(self::API . '/bookings', $body + ['coupon_code' => 'BOGUS'], ['Idempotency-Key' => 'k-bogus-0001'])->assertStatus(422)->assertJsonPath('code', 'COUPON_INVALID');
        $id = $this->postJson(self::API . '/bookings', $body + ['coupon_code' => 'ten', 'expected_total' => 450], ['Idempotency-Key' => 'k-ten-00001'])->assertCreated()->json('data.id');
        $this->assertEquals(450, Booking::findOrFail($id)->total);
        // the price the customer was shown is the price they get; a stale total is caught
        $this->postJson(self::API . '/bookings', $body + ['coupon_code' => 'TEN', 'expected_total' => 500, 'scheduled_at' => '2026-12-04 10:00:00'], ['Idempotency-Key' => 'k-ten-00002'])->assertStatus(409);
    }

    // ───────────── who pays for the discount ─────────────

    private function paidAndDone(User $u, Address $a, ?string $code, ServiceProvider $p, string $method = 'online'): Booking
    {
        $b = $this->book($u, $a, $code, $method);
        if ($method === 'online' && $b->status === BookingStatus::PendingConfirmation) {
            Sanctum::actingAs($u);
            $pay = $this->postJson(self::API . "/bookings/{$b->id}/pay", ['gateway' => 'test'])->assertOk()->json('data.payment');
            $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", ['order_id' => $pay['order_id'], 'payment_id' => 'pay_' . $b->id, 'signature' => TestPaymentGateway::sign($pay['order_id'] . '|pay_' . $b->id)])->assertOk();
        }
        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail(), $p->user);
        $state = app(BookingStateService::class);
        $b->refresh();
        foreach ([BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation] as $s) {
            $state->transition($b, $s, 'technician');
        }

        return app(BookingCompletionService::class)->confirm($b->refresh(), 'customer', $u->id);
    }

    public function test_when_the_platform_pays_for_the_discount_the_provider_still_earns_on_the_full_price(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'PLAT', 'value' => 20, 'funded_by' => 'platform']);   // 100 off a 500 job
        $b = $this->paidAndDone($u, $a, 'PLAT', $p);

        $e = ProviderEarning::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(50000, $e->gross_minor, 'the work is worth 500 to the provider');
        $this->assertSame(7500, $e->commission_minor, '15% of 500, not of the discounted 400');
        $this->assertSame(42500, $e->net_minor);
        $this->assertSame(40000, Ledger::balance(Ledger::ESCROW), 'the customer paid 400');
        $this->assertSame(42500, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(-2500, Ledger::balance(Ledger::REVENUE), 'commission 75 less the 100 discount we paid for');
        $this->assertSame(Ledger::balance(Ledger::ESCROW), Ledger::balance(Ledger::PROVIDER, $p->id) + Ledger::balance(Ledger::REVENUE));
    }

    public function test_when_the_provider_pays_for_the_discount_they_earn_on_the_discounted_price(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'PROV', 'value' => 20, 'funded_by' => 'provider']);
        $b = $this->paidAndDone($u, $a, 'PROV', $p);

        $e = ProviderEarning::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(40000, $e->gross_minor);
        $this->assertSame(6000, $e->commission_minor, '15% of 400');
        $this->assertSame(34000, $e->net_minor);
        $this->assertSame(Ledger::balance(Ledger::ESCROW), Ledger::balance(Ledger::PROVIDER, $p->id) + Ledger::balance(Ledger::REVENUE));
    }

    public function test_a_cash_job_with_a_platform_paid_discount_leaves_the_platform_owing_the_difference(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'PLAT', 'value' => 20, 'funded_by' => 'platform']);
        $b = $this->paidAndDone($u, $a, 'PLAT', $p, 'cod');

        $e = ProviderEarning::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame('cash', $e->collected_as);
        // the provider took 400 in cash for a job worth 500 to them, and owes 75 commission: we owe them 25
        $this->assertSame(2500, $e->net_minor);
        $this->assertSame(2500, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(-2500, Ledger::balance(Ledger::REVENUE));
    }

    public function test_refunding_a_discounted_booking_unwinds_every_account_to_zero(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $this->coupon(['code' => 'PLAT', 'value' => 20, 'funded_by' => 'platform']);
        $b = $this->paidAndDone($u, $a, 'PLAT', $p);

        $refund = app(RefundService::class)->request($b->refresh(), 999999, 'Work not done', 'admin', 1);
        $this->assertSame(40000, $refund->amount_minor, 'only what was actually paid');
        $this->assertSame(0, Ledger::balance(Ledger::ESCROW));
        $this->assertSame(0, Ledger::balance(Ledger::PROVIDER, $p->id));
        $this->assertSame(0, Ledger::balance(Ledger::REVENUE));
    }

    // ───────────── admin ─────────────

    public function test_an_admin_creates_and_switches_codes_and_bad_input_is_refused(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $base = '/admin/service-panel/market/promotions';

        $this->actingAs($admin)->get($base)->assertOk();
        $good = ['code' => 'summer25', 'title' => 'Summer', 'discount_type' => 'percent', 'value' => 25, 'max_discount' => 200, 'min_order' => 300, 'funded_by' => 'platform', 'per_user_limit' => 1];
        $this->actingAs($admin)->post($base, $good)->assertRedirect()->assertSessionHas('success');
        $c = ServiceCoupon::firstOrFail();
        $this->assertSame('SUMMER25', $c->code, 'kept in capitals');
        $this->assertSame(20000, $c->max_discount_minor);
        $this->assertSame(30000, $c->min_order_minor);

        $this->actingAs($admin)->post($base, $good)->assertSessionHasErrors('code');                                         // duplicate
        $this->actingAs($admin)->post($base, ['code' => 'BIG', 'title' => 'x', 'discount_type' => 'percent', 'value' => 150, 'funded_by' => 'platform'])->assertSessionHasErrors('value');
        $this->actingAs($admin)->post($base, ['code' => 'bad code!', 'title' => 'x', 'discount_type' => 'flat', 'value' => 10, 'funded_by' => 'platform'])->assertSessionHasErrors('code');

        $this->actingAs($admin)->post("$base/{$c->id}/toggle")->assertSessionHas('success');
        $this->assertFalse($c->refresh()->is_active);
        $this->actingAs($admin)->get($base)->assertSee('SUMMER25');
        // proper pages: filters, create, show and edit/update
        $this->actingAs($admin)->get($base . '?q=summer&status=off')->assertOk()->assertSee('SUMMER25');
        $this->actingAs($admin)->get($base . '?status=on')->assertOk()->assertDontSee('SUMMER25');
        $this->actingAs($admin)->get($base . '/new')->assertOk();
        $this->actingAs($admin)->get($base . "/{$c->id}")->assertOk()->assertSee('SUMMER25')->assertSee('Nobody has used this code yet');
        $this->actingAs($admin)->get($base . "/{$c->id}/edit")->assertOk()->assertSee('value="SUMMER25"', false);
        $this->actingAs($admin)->put($base . "/{$c->id}", array_merge($good, ['title' => 'Summer sale', 'value' => 30]))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('Summer sale', $c->refresh()->title);
        $this->assertEquals(30, $c->value);

        [$u] = $this->customer();
        $this->actingAs($u)->get($base)->assertRedirect();
    }
}
