<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Finance\Gateways\TestPaymentGateway;
use App\Modules\ServiceBooking\Finance\RefundService;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceCoupon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\BookingStateService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceReportsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/service-panel/market/reports';

    private ServiceOffering $svc;
    private ServiceProvider $pro;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Rep', 'slug' => 'rep', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'rep-ac', 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published',
        ]);
        $p = app(ProviderOnboardingService::class)->register(User::factory()->create(), ['provider_type' => 'individual', 'display_name' => 'Reliable Raj']);
        $p->forceFill(['status' => ProviderStatus::Approved, 'max_concurrent_jobs' => 9])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);
        $this->pro = $p->refresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function booking(string $method, string $at, ?string $coupon = null): Booking
    {
        $u = User::factory()->create();
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);
        $b = app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => $method, 'coupon_code' => $coupon]);
        if ($method === 'online' && $b->status === BookingStatus::PendingConfirmation) {
            Sanctum::actingAs($u);
            $p = $this->postJson('/api/v1/service/bookings/' . $b->id . '/pay', ['gateway' => 'test'])->assertOk()->json('data.payment');
            $this->postJson('/api/v1/service/bookings/' . $b->id . '/payment/verify', ['order_id' => $p['order_id'], 'payment_id' => 'p' . $b->id, 'signature' => TestPaymentGateway::sign($p['order_id'] . '|p' . $b->id)])->assertOk();
        }

        return $b->refresh();
    }

    private function complete(Booking $b): Booking
    {
        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->where('provider_id', $this->pro->id)->firstOrFail(), $this->pro->user);
        $state = app(BookingStateService::class);
        $b->refresh();
        foreach ([BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation] as $s) {
            $state->transition($b, $s, 'technician');
        }

        return app(BookingCompletionService::class)->confirm($b->refresh(), 'customer', $b->user_id);
    }

    private function csv(string $type, array $q = []): array
    {
        $res = $this->actingAs($this->admin())->get(self::URL . '/export/' . $type . '?' . http_build_query($q))->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $body = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $rows = array_map('str_getcsv', array_filter(explode("\n", substr($body, 3))));

        return $rows;
    }

    public function test_the_report_page_shows_figures_that_match_what_happened(): void
    {
        ServiceCoupon::create(['code' => 'TEN', 'title' => '10 off', 'discount_type' => 'percent', 'value' => 10, 'per_user_limit' => 9, 'funded_by' => 'platform', 'is_active' => true]);
        $this->complete($this->booking('online', '2026-12-03 10:00:00', 'TEN'));    // 450 paid, platform pays the discount
        $this->complete($this->booking('cod', '2026-12-04 10:00:00'));               // 500 cash
        $cancelled = $this->booking('online', '2026-12-05 10:00:00');
        app(BookingService::class)->cancel($cancelled, 'customer', $cancelled->user_id, 'no');   // refunded in full
        $this->booking('cod', '2026-12-06 10:00:00');                                            // still open

        $page = $this->actingAs($this->admin())->get(self::URL . '?from=2026-11-01&to=2026-12-31')->assertOk();
        $page->assertSee('Bookings made')->assertSee('Reliable Raj')->assertSee('AC service')->assertSee('TEN');
        $s = $this->getReportSummary($page->getContent());
        $this->assertSame('4', $s['Bookings made']);
        $this->assertSame('2', $s['Completed']);
        $this->assertSame('1', $s['Cancelled']);
        $this->assertSame('67%', $s['Completion rate'], '2 of the 3 that finished');
        $this->assertStringContainsString('950.00', $s['Value of completed jobs'], '450 + 500');
        $this->assertStringContainsString('950.00', $s['Paid online'], 'the 450 booking and the 500 one that was cancelled afterwards');
        $this->assertStringContainsString('500.00', $s['Refunded']);
        $this->assertStringContainsString('150.00', $s['Commission earned'], '15% of 500 (the platform paid the discount) + 15% of 500');

        // a period with nothing in it shows zeros, not an error
        $empty = $this->actingAs($this->admin())->get(self::URL . '?from=2025-01-01&to=2025-01-31')->assertOk();
        $this->assertSame('0', $this->getReportSummary($empty->getContent())['Bookings made']);
        // backwards dates and absurd ranges are tolerated
        $this->actingAs($this->admin())->get(self::URL . '?from=2026-12-31&to=2026-11-01')->assertOk();
        $this->actingAs($this->admin())->get(self::URL . '?from=1990-01-01&to=2026-12-31')->assertOk();
        // an unparseable date must not crash the page into a server error
        $this->actingAs($this->admin())->get(self::URL . '?from=notadate')->assertOk();
    }

    /** @return array<string, string> label => value shown in the summary tiles */
    private function getReportSummary(string $html): array
    {
        preg_match_all('/<div class="l">([^<]+)<\/div><div class="v">([^<]*)<\/div>/', $html, $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn ($x) => [html_entity_decode($x[1]) => trim(html_entity_decode($x[2]))])->all();
    }

    public function test_every_export_is_a_csv_with_a_header_and_the_right_rows(): void
    {
        $b = $this->complete($this->booking('online', '2026-12-03 10:00:00'));
        app(RefundService::class)->request($b->refresh(), 5000, 'Goodwill', 'admin', 1);

        $rows = $this->csv('bookings', ['from' => '2026-11-01', 'to' => '2026-12-31']);
        $this->assertSame('Booking', $rows[0][1]);
        $this->assertCount(2, $rows);
        $this->assertSame($b->booking_number, $rows[1][1]);
        $this->assertSame('500.00', number_format((float) end($rows[1]), 2, '.', ''));

        $this->assertCount(2, $this->csv('payments', ['from' => '2026-11-01', 'to' => '2026-12-31']));
        $this->assertCount(2, $this->csv('refunds', ['from' => '2026-11-01', 'to' => '2026-12-31']));
        $this->assertCount(3, $this->csv('earnings', ['from' => '2026-11-01', 'to' => '2026-12-31']), 'the job and the refund adjustment');
        $this->assertCount(1, $this->csv('payouts', ['from' => '2026-11-01', 'to' => '2026-12-31']), 'header only: no payouts yet');
        $this->assertGreaterThan(4, count($this->csv('ledger', ['from' => '2026-11-01', 'to' => '2026-12-31'])));
        $this->assertCount(1, $this->csv('bookings', ['from' => '2020-01-01', 'to' => '2020-01-31']), 'outside the dates: header only');
    }

    public function test_text_that_could_run_as_a_spreadsheet_formula_is_defused(): void
    {
        $b = $this->complete($this->booking('online', '2026-12-03 10:00:00'));
        app(RefundService::class)->request($b->refresh(), 1000, '=HYPERLINK("http://evil.example","click")', 'admin', 1);
        app(RefundService::class)->request($b->refresh(), 1000, '+cmd|calc', 'admin', 1);

        $rows = $this->csv('refunds', ['from' => '2026-11-01', 'to' => '2026-12-31']);
        $reasons = array_column($rows, 6);
        $this->assertContains("'=HYPERLINK(\"http://evil.example\",\"click\")", $reasons);
        $this->assertContains("'+cmd|calc", $reasons);
        $this->assertNotContains('=HYPERLINK("http://evil.example","click")', $reasons);
    }

    public function test_only_an_admin_can_see_reports_and_unknown_exports_do_not_exist(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get(self::URL)->assertRedirect();
        $this->actingAs($customer)->get(self::URL . '/export/ledger')->assertRedirect();
        $this->actingAs($this->pro->user)->get(self::URL . '/export/payments')->assertRedirect();
        $this->actingAs($this->admin())->get(self::URL . '/export/users')->assertNotFound();
        $this->assertNotSame(200, $this->actingAs($this->admin())->get(self::URL . '/export/..')->getStatusCode());
    }
}
