<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\ProviderStaffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceBookingWebTest extends TestCase
{
    use RefreshDatabase;

    private const M = '/admin/service-panel/market';
    private ServiceOffering $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Web', 'slug' => 'web', 'is_active' => true]);
        $this->svc = ServiceOffering::create(['service_category_id' => $c->id, 'name' => 'Sofa clean', 'slug' => 'sofa-clean', 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 700, 'is_active' => true, 'publication_status' => 'published']);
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

    private function provider(string $name = 'Pro'): ServiceProvider
    {
        $p = app(ProviderOnboardingService::class)->register(User::factory()->create(), ['provider_type' => 'individual', 'display_name' => $name]);
        $p->forceFill(['status' => ProviderStatus::Approved])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 700, 'approval_status' => 'approved', 'is_active' => true]);

        return $p->refresh();
    }

    private function booking(?int $providerId = null, string $at = '2026-12-03 10:00:00'): Booking
    {
        $u = User::factory()->create();
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '99 Secret Lane', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => 'cod'] + ($providerId ? ['provider_id' => $providerId] : []));
    }

    // ───────────── admin ─────────────

    public function test_admin_booking_pages_are_for_admins_only(): void
    {
        $this->provider();
        $b = $this->booking();
        $this->get(self::M . '/bookings')->assertRedirect();
        Role::findOrCreate('customer', 'web');
        $cust = User::factory()->create();
        $cust->assignRole('customer');
        $this->actingAs($cust)->get(self::M . '/bookings')->assertRedirect();
        $this->actingAs($cust)->get(self::M . "/bookings/{$b->id}")->assertRedirect();
        $this->actingAs($cust)->post(self::M . "/bookings/{$b->id}/cancel", ['reason' => 'abc'])->assertRedirect();
        $this->assertSame('confirmed', $b->fresh()->status->value);
    }

    public function test_list_filters_and_the_dispatch_center_show_what_needs_attention(): void
    {
        $admin = $this->admin();
        $p = $this->provider();
        $ok = $this->booking($p->id);
        // a second booking nobody can take: its provider declines and fallback is off -> operations queue
        $stuck = $this->booking($p->id, '2026-12-04 10:00:00');
        $stuck->forceFill(['allow_fallback' => false])->save();
        app(\App\Modules\ServiceBooking\Services\DispatchService::class)->reject(DispatchOffer::where('booking_id', $stuck->id)->first(), null, 'busy');

        $this->actingAs($admin)->get(self::M . '/bookings')->assertOk()->assertSee($ok->booking_number)->assertSee($stuck->booking_number);
        $ops = $this->actingAs($admin)->get(self::M . '/bookings?view=ops')->assertOk();
        $ops->assertSee($stuck->booking_number)->assertDontSee($ok->booking_number)->assertSee('Dispatch center');
        $this->actingAs($admin)->get(self::M . '/bookings?status=confirmed&q=' . $ok->booking_number)->assertOk()->assertSee($ok->booking_number)->assertDontSee($stuck->booking_number);
        $this->actingAs($admin)->get(self::M . '/bookings?from=2026-12-04&to=2026-12-04')->assertOk()->assertSee($stuck->booking_number)->assertDontSee($ok->booking_number);
    }

    public function test_booking_page_shows_everything_and_the_candidates(): void
    {
        $admin = $this->admin();
        $free = $this->provider('Free Fiona');
        $b = $this->booking();
        $this->actingAs($admin)->get(self::M . "/bookings/{$b->id}")->assertOk()
            ->assertSee('Sofa clean')->assertSee('99 Secret Lane')->assertSee('Free Fiona')->assertSee('Assign a provider')->assertSee('Timeline');
    }

    public function test_admin_assigns_with_a_reason_and_it_is_recorded(): void
    {
        $admin = $this->admin();
        $p = $this->provider('Assigned Alex');
        $b = $this->booking();
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/assign", ['provider_id' => $p->id, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/assign", ['provider_id' => $p->id, 'reason' => 'Customer request'])->assertSessionHas('success');
        $this->assertSame('provider_assigned', $b->fresh()->status->value);
        $this->assertSame($p->id, (int) $b->fresh()->provider_id);
        $row = DB::table('service_admin_activity_logs')->where('action', 'booking.assigned')->first();
        $this->assertSame($admin->id, (int) $row->admin_id);
        $this->assertSame('Customer request', $row->reason);
        // an unapproved provider is refused with a message, nothing changes
        $bad = $this->provider('Bad');
        $bad->forceFill(['status' => ProviderStatus::Suspended])->save();
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/assign", ['provider_id' => $bad->id, 'reason' => 'trying'])->assertSessionHas('error');
        $this->assertSame($p->id, (int) $b->fresh()->provider_id);
    }

    public function test_admin_can_restart_the_search_and_cancel_with_a_reason(): void
    {
        $admin = $this->admin();
        $p = $this->provider();
        $b = $this->booking($p->id);
        $b->forceFill(['allow_fallback' => false])->save();
        app(\App\Modules\ServiceBooking\Services\DispatchService::class)->reject(DispatchOffer::where('booking_id', $b->id)->first(), null, 'busy');
        $this->assertTrue($b->fresh()->needs_ops);

        $this->provider('Newcomer');
        $b->forceFill(['allow_fallback' => true])->save();
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/restart")->assertSessionHas('success');
        $this->assertFalse($b->fresh()->needs_ops, 'a new round of offers went out');
        $this->assertSame(1, $b->fresh()->offers()->where('response_status', 'offered')->count());

        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/cancel", ['reason' => 'Provider shortage'])->assertSessionHas('success');
        $this->assertSame('cancelled', $b->fresh()->status->value);
        $this->assertSame('0.00', (string) $b->fresh()->cancellation->cancellation_fee, 'never charged to the customer');
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/cancel", ['reason' => 'again again'])->assertSessionHas('error');
    }

    // ───────────── provider portal ─────────────

    public function test_portal_requests_hide_the_address_until_the_job_is_accepted(): void
    {
        $p = $this->provider();
        $b = $this->booking();
        $this->actingAs($p->user)->get('/provider/requests')->assertOk()->assertSee('Sofa clean')->assertSee('Pune')->assertDontSee('99 Secret Lane');

        $offer = DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail();
        $this->actingAs($p->user)->post("/provider/requests/{$offer->id}/accept")->assertSessionHas('success');
        $this->assertSame('accepted', $b->fresh()->status->value);
        $this->actingAs($p->user)->get('/provider/bookings')->assertOk()->assertSee('99 Secret Lane')->assertSee($b->booking_number);
        $this->actingAs($p->user)->get('/provider/requests')->assertOk()->assertSee('No requests right now');
    }

    public function test_portal_decline_and_hand_back(): void
    {
        $a = $this->provider('A');
        $b2 = $this->provider('B');
        $booking = $this->booking();
        $offerB = DispatchOffer::where('booking_id', $booking->id)->where('provider_id', $b2->id)->firstOrFail();
        $offerA = DispatchOffer::where('booking_id', $booking->id)->where('provider_id', $a->id)->firstOrFail();

        $this->actingAs($b2->user)->post("/provider/requests/{$offerB->id}/reject", ['reason' => 'Busy'])->assertSessionHas('success');
        $this->actingAs($b2->user)->post("/provider/requests/{$offerB->id}/accept")->assertSessionHas('error'); // already answered
        $this->actingAs($a->user)->post("/provider/requests/{$offerA->id}/accept")->assertSessionHas('success');

        $this->actingAs($a->user)->post("/provider/bookings/{$booking->id}/hand-back", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($a->user)->post("/provider/bookings/{$booking->id}/hand-back", ['reason' => 'Van broke down'])->assertSessionHas('success');
        $this->assertNull($booking->fresh()->provider_id);
        $this->actingAs($a->user)->get('/provider/bookings')->assertOk()->assertSee('reassigned');
    }

    public function test_an_admin_assignment_must_be_accepted_by_the_provider(): void
    {
        $admin = $this->admin();
        $p = $this->provider();
        $b = $this->booking();
        $this->actingAs($admin)->post(self::M . "/bookings/{$b->id}/assign", ['provider_id' => $p->id, 'reason' => 'Direct']);
        $page = $this->actingAs($p->user)->get('/provider/bookings')->assertOk();
        $page->assertSee('Assigned to you by our team')->assertDontSee('99 Secret Lane');
        $this->actingAs($p->user)->post("/provider/bookings/{$b->id}/accept")->assertSessionHas('success');
        $this->assertSame('accepted', $b->fresh()->status->value);
        $this->actingAs($p->user)->get('/provider/bookings')->assertSee('99 Secret Lane');
    }

    public function test_providers_cannot_touch_each_others_offers_or_bookings_in_the_portal(): void
    {
        $a = $this->provider('A');
        $b2 = $this->provider('B');
        $booking = $this->booking();
        $offerA = DispatchOffer::where('booking_id', $booking->id)->where('provider_id', $a->id)->firstOrFail();
        $this->actingAs($b2->user)->post("/provider/requests/{$offerA->id}/accept")->assertNotFound();
        $this->actingAs($a->user)->post("/provider/requests/{$offerA->id}/accept");
        $this->actingAs($b2->user)->post("/provider/bookings/{$booking->id}/hand-back", ['reason' => 'sneaky'])->assertNotFound();
        $this->actingAs($b2->user)->post("/provider/bookings/{$booking->id}/accept")->assertNotFound();
        $this->assertSame($a->id, (int) $booking->fresh()->provider_id);
    }

    public function test_technicians_cannot_open_the_booking_pages_but_dispatchers_can(): void
    {
        $owner = $this->provider('Owner');
        $tech = User::factory()->create(['email' => 't@example.com']);
        $disp = User::factory()->create(['email' => 'd@example.com']);
        app(ProviderStaffService::class)->add($owner, 't@example.com', 'technician');
        app(ProviderStaffService::class)->add($owner, 'd@example.com', 'dispatcher');
        $this->booking();
        $this->actingAs($tech)->get('/provider/requests')->assertForbidden();
        $this->actingAs($tech)->get('/provider/bookings')->assertForbidden();
        $this->actingAs($disp)->get('/provider/requests')->assertOk()->assertSee('Sofa clean');
        $this->actingAs($disp)->get('/provider')->assertOk()->assertSee('Booking requests');
    }
}
