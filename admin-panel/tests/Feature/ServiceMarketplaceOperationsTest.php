<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Finance\Gateways\TestPaymentGateway;
use App\Modules\ServiceBooking\Finance\Ledger;
use App\Modules\ServiceBooking\Finance\PayoutService;
use App\Modules\ServiceBooking\Finance\Reconciliation;
use App\Modules\ServiceBooking\Finance\RefundService;
use App\Modules\ServiceBooking\Finance\SettlementService;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceCoupon;
use App\Modules\ServiceBooking\Models\ServiceNotification;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderBankAccount;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Notifications\OutboxProcessor;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\BookingStateService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\OpsSweeper;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\TechnicianAssignmentService;
use App\Modules\ServiceBooking\Services\TechnicianJobService;
use App\Modules\ServiceBooking\Services\TechnicianService;
use App\Modules\ServiceBooking\Services\TrackingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceOperationsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/service';

    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Ops', 'slug' => 'ops', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'ops-ac', 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ───────────── builders ─────────────

    private function provider(): ServiceProvider
    {
        $this->seq++;
        $p = app(ProviderOnboardingService::class)->register(User::factory()->create(), ['provider_type' => 'individual', 'display_name' => 'Pro ' . $this->seq]);
        $p->forceFill(['status' => ProviderStatus::Approved, 'max_concurrent_jobs' => 9])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);
        ServiceProviderBankAccount::create(['provider_id' => $p->id, 'account_holder' => 'Pro', 'encrypted_account_number' => '123456789012', 'ifsc' => 'HDFC0001234', 'bank_name' => 'HDFC', 'status' => 'verified']);

        return $p->refresh();
    }

    private function customer(): array
    {
        $u = User::factory()->create(['fcm_token' => null]);
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210', 'latitude' => 18.52, 'longitude' => 73.85]);

        return [$u, $a];
    }

    private function book(User $u, Address $a, string $method = 'online', string $at = '2026-12-03 10:00:00', ?string $coupon = null): Booking
    {
        return app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => $method, 'coupon_code' => $coupon]);
    }

    private function pay(Booking $b): Booking
    {
        Sanctum::actingAs($b->customer);
        $p = $this->postJson(self::API . "/bookings/{$b->id}/pay", ['gateway' => 'test'])->assertOk()->json('data.payment');
        $this->postJson(self::API . "/bookings/{$b->id}/payment/verify", ['order_id' => $p['order_id'], 'payment_id' => 'pay_' . $b->id, 'signature' => TestPaymentGateway::sign($p['order_id'] . '|pay_' . $b->id)])->assertOk();

        return $b->refresh();
    }

    private function accept(Booking $b, ServiceProvider $p): Booking
    {
        return app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail(), $p->user);
    }

    private function finish(Booking $b): Booking
    {
        $state = app(BookingStateService::class);
        $b->refresh();
        foreach ([BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation] as $s) {
            $state->transition($b, $s, 'technician');
        }

        return app(BookingCompletionService::class)->confirm($b->refresh(), 'customer', $b->user_id);
    }

    private function worstStatus(): string
    {
        return app(Reconciliation::class)->worst(app(Reconciliation::class)->run());
    }

    private function check(string $label): array
    {
        return collect(app(Reconciliation::class)->run())->firstWhere('label', $label);
    }

    // ───────────── reconciliation ─────────────

    public function test_the_books_add_up_at_every_stage_of_a_busy_day(): void
    {
        $p = $this->provider();
        $this->assertSame('ok', $this->worstStatus(), 'an empty system is fine');

        [$u, $a] = $this->customer();
        $paid = $this->pay($this->book($u, $a));                                    // paid, waiting for a provider
        $this->assertSame('ok', $this->check('Money adds up')['status'], 'money in flight is accounted for');

        $this->accept($paid, $p);
        $done = $this->finish($paid);                                              // completed: earned and owed
        $this->assertSame('ok', $this->check('Money adds up')['status']);

        // a discounted booking where the platform pays, a cash job, a late cancellation with a fee, a refund
        ServiceCoupon::create(['code' => 'PLAT', 'title' => 'x', 'discount_type' => 'percent', 'value' => 20, 'per_user_limit' => 9, 'funded_by' => 'platform', 'is_active' => true]);
        [$u2, $a2] = $this->customer();
        $b2 = $this->pay($this->book($u2, $a2, 'online', '2026-12-04 10:00:00', 'PLAT'));
        $this->finish($this->accept($b2, $p));
        [$u3, $a3] = $this->customer();
        $this->finish($this->accept($this->book($u3, $a3, 'cod', '2026-12-05 10:00:00'), $p));
        [$u4, $a4] = $this->customer();
        $b4 = $this->pay($this->book($u4, $a4, 'online', '2026-12-06 10:00:00'));
        Carbon::setTestNow(Carbon::parse('2026-12-06 08:00:00'));
        app(BookingService::class)->cancel($b4, 'customer', $u4->id, 'sorry');      // late: fee kept, rest refunded
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        app(RefundService::class)->request($done->refresh(), 5000, 'Goodwill', 'admin', 1);

        $this->assertSame('ok', $this->check('Money adds up')['status'], $this->check('Money adds up')['detail']);
        $this->assertSame('ok', $this->check('Every payment, refund and payout is in the ledger')['status']);
        $this->assertSame('ok', $this->check('No booking refunded more than it was paid')['status']);

        // pay a provider out: still balanced
        Carbon::setTestNow(now()->addHours(49));
        app(SettlementService::class)->releaseDue();
        DB::table('app_settings')->updateOrInsert(['key' => 'service_min_payout'], ['value' => '1']);
        \App\Models\AppSetting::forgetMemo();
        $payout = app(PayoutService::class)->request($p);
        app(PayoutService::class)->markPaid($payout, User::factory()->create(), 'UTR1');
        $this->assertSame('ok', $this->check('Money adds up')['status'], $this->check('Money adds up')['detail']);
        $this->assertSame('ok', $this->check('Every payment, refund and payout is in the ledger')['status']);
    }

    public function test_a_refund_that_is_decided_but_not_yet_sent_is_not_reported_as_an_error(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->pay($this->book($u, $a));
        // the gateway accepted the cancellation refund but has not settled it
        DB::table('service_payments')->update(['gateway' => 'razorpay']);
        \Illuminate\Support\Facades\Http::fake(['api.razorpay.com/*' => \Illuminate\Support\Facades\Http::response(['id' => 'rf1', 'status' => 'pending'], 200)]);
        \App\Models\AppSetting::setValue('razorpay_key', 'k');
        \App\Models\AppSetting::setValue('razorpay_secret', 's');
        DB::table('service_payments')->update(['gateway_payment_id' => 'pay_x']);

        app(BookingService::class)->cancel($b->refresh(), 'customer', $u->id, 'no');
        $this->assertSame('processing', DB::table('service_refunds')->value('status'));
        $this->assertSame('ok', $this->check('Money adds up')['status'], $this->check('Money adds up')['detail']);
    }

    public function test_corruption_is_found(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $this->finish($this->accept($this->pay($this->book($u, $a)), $p));
        $this->assertSame('ok', $this->worstStatus());

        // someone books money by hand without a matching payment or refund
        Ledger::credit('manual-1', Ledger::ESCROW, 12345, 'adjustment');
        $books = $this->check('Money adds up');
        $this->assertSame('bad', $books['status']);
        $this->assertStringContainsString('₹123.45', $books['detail']);
        $this->assertNotEmpty($books['fix']);
        $this->assertSame('bad', $this->worstStatus());

        // a refund bigger than the payment
        DB::table('service_refunds')->insert(['booking_id' => Booking::value('id'), 'payment_id' => 1, 'amount_minor' => 9999999, 'status' => 'processed', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('bad', $this->check('No booking refunded more than it was paid')['status']);
        $this->assertSame('bad', $this->check('Every payment, refund and payout is in the ledger')['status'], 'and it has no ledger entry either');
    }

    public function test_failed_refunds_waiting_payouts_and_stuck_events_are_called_out(): void
    {
        DB::table('service_refunds')->insert(['booking_id' => 1, 'amount_minor' => 100, 'status' => 'failed', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('bad', $this->check('Refunds going through')['status']);

        DB::table('service_payouts')->insert(['provider_id' => 1, 'amount_minor' => 100, 'status' => 'requested', 'created_at' => now()->subDays(8), 'updated_at' => now()]);
        $this->assertSame('warn', $this->check('Payouts waiting')['status']);

        DB::table('service_outbox_events')->insert(['uuid' => 'e1', 'event_type' => 'X', 'payload' => '{}', 'status' => 'pending', 'attempts' => 0, 'available_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('bad', $this->check('Notifications being delivered')['status']);
    }

    public function test_the_command_and_the_health_page_report_the_same_checks(): void
    {
        $this->artisan('service:reconcile')->expectsOutputToContain('Money adds up')->assertExitCode(0);
        Ledger::credit('manual-2', Ledger::REVENUE, 500, 'adjustment');
        $this->artisan('service:reconcile')->expectsOutputToContain('FAIL')->assertExitCode(1);
        $this->artisan('service:reconcile', ['--json' => true])->assertExitCode(1);

        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get('/admin/service-panel/health')->assertOk()->assertSee('Money adds up')->assertSee('Refunds going through');
    }

    // ───────────── the sweeper ─────────────

    public function test_bookings_that_got_stuck_are_flagged_once_and_a_provider_is_reminded_to_choose_a_technician(): void
    {
        $p = $this->provider();
        $team = app(TechnicianService::class)->add($p, User::factory()->create()->email, ['service_ids' => [$this->svc->id]]);
        app(TechnicianService::class)->add($p, User::factory()->create()->email, ['service_ids' => [$this->svc->id]]);
        [$u, $a] = $this->customer();
        [$u2, $a2] = $this->customer();

        // one nobody has taken (no providers are free at that time), one a provider accepted, nobody assigned
        $accepted = $this->accept($this->book($u, $a, 'cod', '2026-12-03 10:00:00'), $p);
        $sweeper = app(OpsSweeper::class);

        $this->assertSame(0, $sweeper->run()['reminded'], 'plenty of time: no reminder yet');
        Carbon::setTestNow(Carbon::parse('2026-12-03 08:00:00'));   // two hours before
        $this->assertSame(['unassigned' => 0, 'not_set_off' => 0, 'reminded' => 1], $sweeper->run());
        $this->assertSame(0, $sweeper->run()['reminded'], 'only once');

        app(OutboxProcessor::class)->process(500);
        $this->assertSame(1, ServiceNotification::where('user_id', $p->user_id)->where('type', 'job.needs_technician')->count());

        // when a technician is chosen the reminder, if still queued, says nothing
        $this->assertSame(1, DB::table('service_outbox_events')->where('event_type', 'TechnicianNeeded')->count());

        // the start time passes and nobody set off
        Carbon::setTestNow(Carbon::parse('2026-12-03 11:15:00'));
        $r = $sweeper->run();
        $this->assertSame(1, $r['not_set_off']);
        $accepted->refresh();
        $this->assertTrue($accepted->needs_ops);
        $this->assertStringContainsString('Nobody has set off', $accepted->ops_reason);
        $this->assertSame(0, $sweeper->run()['not_set_off'], 'already flagged: not flagged again');
        $this->assertSame(1, DB::table('service_outbox_events')->where('event_type', 'BookingNeedsAttention')->where('aggregate_id', $accepted->id)->count());
    }

    public function test_a_confirmed_booking_nobody_takes_is_escalated_after_the_wait(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, 'cod');
        $this->assertSame(BookingStatus::Confirmed, $b->status);
        // pretend nobody was offered it (everyone declined) and the offers are gone
        DB::table('service_dispatch_offers')->delete();
        $sweeper = app(OpsSweeper::class);

        $this->assertSame(0, $sweeper->run()['unassigned'], 'not long enough yet');
        Carbon::setTestNow(now()->addMinutes(31));
        $this->assertSame(1, $sweeper->run()['unassigned']);
        $this->assertSame('No provider has taken this booking yet', $b->refresh()->ops_reason);
        $this->assertTrue($b->needs_ops);
    }

    // ───────────── live location ─────────────

    private function travelling(): array
    {
        $p = $this->provider();
        $techUser = User::factory()->create();
        $tech = app(TechnicianService::class)->add($p, $techUser->email, ['service_ids' => [$this->svc->id]]);
        [$u, $a] = $this->customer();
        $b = $this->accept($this->book($u, $a, 'cod'), $p);
        app(TechnicianAssignmentService::class)->assign($b->refresh(), $tech, $p->user);
        Carbon::setTestNow(Carbon::parse('2026-12-03 08:30:00'));
        app(TechnicianJobService::class)->onTheWay($b->refresh(), $tech, $techUser);

        return [$b->refresh(), $tech, $techUser, $u];
    }

    public function test_the_customer_sees_the_technician_only_while_they_are_on_the_way(): void
    {
        [$b, $tech, $techUser, $customer] = $this->travelling();

        Sanctum::actingAs($customer);
        $this->getJson(self::API . "/bookings/{$b->id}/tracking")->assertOk()->assertJsonPath('data.live', true)->assertJsonPath('data.location', null)
            ->assertJsonPath('data.destination.lat', 18.52)->assertJsonPath('data.technician.name', $tech->name);

        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/jobs/{$b->id}/location", ['lat' => 18.50, 'lng' => 73.80, 'accuracy' => 12])->assertOk()->assertJsonPath('data.stored', true);
        $this->postJson("/api/v1/technician/jobs/{$b->id}/location", ['lat' => 18.51, 'lng' => 73.81])->assertOk()->assertJsonPath('data.stored', false);   // too soon

        Sanctum::actingAs($customer);
        $this->getJson(self::API . "/bookings/{$b->id}/tracking")->assertJsonPath('data.location.lat', 18.5)->assertJsonPath('data.location.lng', 73.8)->assertJsonPath('data.location.stale', false);

        Carbon::setTestNow(now()->addMinutes(6));
        $this->getJson(self::API . "/bookings/{$b->id}/tracking")->assertJsonPath('data.location.stale', true);

        // once work has started the location is no longer shared
        app(BookingStateService::class)->transition($b->refresh(), BookingStatus::Arrived, 'technician');
        app(BookingStateService::class)->transition($b->refresh(), BookingStatus::InProgress, 'technician');
        $this->getJson(self::API . "/bookings/{$b->id}/tracking")->assertJsonPath('data.live', false)->assertJsonPath('data.location', null)->assertJsonPath('data.technician', null);
    }

    public function test_only_the_assigned_technician_can_send_and_only_the_customer_can_read_locations(): void
    {
        [$b, $tech, $techUser, $customer] = $this->travelling();
        $colleagueUser = User::factory()->create();
        app(TechnicianService::class)->add($tech->provider, $colleagueUser->email, ['service_ids' => [$this->svc->id]]);

        Sanctum::actingAs($colleagueUser);
        $this->postJson("/api/v1/technician/jobs/{$b->id}/location", ['lat' => 1, 'lng' => 1])->assertNotFound();
        Sanctum::actingAs($techUser);
        foreach ([['lat' => 91, 'lng' => 0], ['lat' => 0, 'lng' => 181], ['lat' => 'x', 'lng' => 1], ['lng' => 1]] as $bad) {
            $this->postJson("/api/v1/technician/jobs/{$b->id}/location", $bad)->assertStatus(422);
        }
        $this->assertSame(0, DB::table('service_job_locations')->count());

        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::API . "/bookings/{$b->id}/tracking")->assertNotFound();
        $this->getJson(self::API . "/bookings/{$b->id}")->assertNotFound();
        Sanctum::actingAs($techUser);
        $this->getJson(self::API . "/bookings/{$b->id}/tracking")->assertNotFound();   // a technician is not the customer

        // and a job that is not under way cannot receive a location
        app(BookingStateService::class)->transition($b->refresh(), BookingStatus::Arrived, 'technician');
        app(BookingStateService::class)->transition($b->refresh(), BookingStatus::InProgress, 'technician');
        $this->postJson("/api/v1/technician/jobs/{$b->id}/location", ['lat' => 18.5, 'lng' => 73.8])->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');
    }

    public function test_old_location_points_are_deleted(): void
    {
        [$b, $tech] = $this->travelling();
        $tracking = app(TrackingService::class);
        $tracking->record($b, $tech, 18.5, 73.8);
        DB::table('service_job_locations')->insert(['booking_id' => $b->id, 'technician_id' => $tech->id, 'lat' => 1, 'lng' => 1, 'recorded_at' => now()->subDays(3), 'created_at' => now()->subDays(3)]);

        $this->assertSame(1, $tracking->purge(), 'the three-day-old point goes, today\'s stays');
        $this->assertSame(1, DB::table('service_job_locations')->count());
    }
}
