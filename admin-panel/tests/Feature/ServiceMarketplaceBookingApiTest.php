<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceVariant;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\ProviderStaffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceMarketplaceBookingApiTest extends TestCase
{
    use RefreshDatabase;

    private const S = '/api/v1/service';
    private const P = '/api/v1/provider';

    private ServiceOffering $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Api', 'slug' => 'api', 'is_active' => true]);
        $this->svc = ServiceOffering::create(['service_category_id' => $c->id, 'name' => 'Deep clean', 'slug' => 'deep-clean', 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 800, 'is_active' => true, 'publication_status' => 'published']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function provider(string $name = 'Pro'): ServiceProvider
    {
        $p = app(ProviderOnboardingService::class)->register(User::factory()->create(), ['provider_type' => 'individual', 'display_name' => $name, 'city' => 'Pune']);
        $p->forceFill(['status' => ProviderStatus::Approved])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 800, 'approval_status' => 'approved', 'is_active' => true]);

        return $p->refresh();
    }

    private function customer(): array
    {
        $u = User::factory()->create();
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road, Flat 4', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return [$u, $a];
    }

    private function body(Address $a, array $over = []): array
    {
        return $over + ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03T10:00:00', 'payment_method' => 'cod'];
    }

    private function create(User $u, Address $a, array $over = [], string $key = 'client-key-0001')
    {
        Sanctum::actingAs($u);

        return $this->withHeader('Idempotency-Key', $key)->postJson(self::S . '/bookings', $this->body($a, $over));
    }

    // ───────────── access ─────────────

    public function test_booking_endpoints_need_sign_in_but_browsing_does_not(): void
    {
        $this->getJson(self::S . '/catalog')->assertOk();
        $this->getJson(self::S . "/catalog/{$this->svc->id}/providers")->assertOk();
        foreach (['/availability', '/bookings', '/bookings/1'] as $p) {
            $this->getJson(self::S . $p)->assertUnauthorized();
        }
        foreach (['/pricing/quote', '/bookings', '/bookings/1/cancel'] as $p) {
            $this->postJson(self::S . $p)->assertUnauthorized();
        }
        foreach (['/booking-offers', '/bookings'] as $p) {
            $this->getJson(self::P . $p)->assertUnauthorized();
        }
    }

    // ───────────── quote and availability ─────────────

    public function test_quote_returns_the_server_price_and_explains_what_is_missing(): void
    {
        [$u] = $this->customer();
        Sanctum::actingAs($u);
        $q = $this->postJson(self::S . '/pricing/quote', ['service_id' => $this->svc->id])->assertOk()->json('data');
        $this->assertEquals(800, $q['total']);
        $this->assertSame('fixed', $q['booking_type']);

        ServiceVariant::create(['service_id' => $this->svc->id, 'name' => '2 BHK', 'price' => 1500]);
        $this->postJson(self::S . '/pricing/quote', ['service_id' => $this->svc->id])->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');
        $this->postJson(self::S . '/pricing/quote', [])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors('service_id');
        $this->postJson(self::S . '/pricing/quote', ['service_id' => 999999])->assertStatus(422)->assertJsonPath('code', 'SERVICE_NOT_AVAILABLE');
    }

    public function test_availability_lists_slots_with_offsets_and_needs_a_provider_who_can_take_it(): void
    {
        [$u, $a] = $this->customer();
        Sanctum::actingAs($u);
        $this->getJson(self::S . '/availability?' . http_build_query(['service_id' => $this->svc->id, 'date' => '2026-12-03']))
            ->assertOk()->assertJsonPath('data.slots', []); // no provider yet

        $p = $this->provider();
        $r = $this->getJson(self::S . '/availability?' . http_build_query(['service_id' => $this->svc->id, 'date' => '2026-12-03', 'address_id' => $a->id]))->assertOk();
        $slots = $r->json('data.slots');
        $this->assertCount(23, $slots);
        $this->assertSame(60, $r->json('data.duration_minutes'));
        $this->assertMatchesRegularExpression('/^2026-12-03T08:00:00[+-]\d\d:\d\d|Z$/', $slots[0]['start']);
        $this->assertSame(1, $slots[0]['available_providers']);

        // a specific provider
        $this->getJson(self::S . '/availability?' . http_build_query(['service_id' => $this->svc->id, 'date' => '2026-12-03', 'provider_id' => $p->id]))->assertOk()->assertJsonCount(23, 'data.slots');
        $this->getJson(self::S . '/availability?service_id=' . $this->svc->id)->assertStatus(422)->assertJsonValidationErrors('date');
    }

    // ───────────── the whole flow ─────────────

    public function test_customer_books_provider_accepts_customer_sees_the_provider(): void
    {
        $p = $this->provider('Ravi Plumbing');
        [$u, $a] = $this->customer();

        $r = $this->create($u, $a, ['notes' => 'Ring the bell twice'])->assertCreated();
        $this->assertSame('confirmed', $r->json('data.status'));
        $this->assertNull($r->json('data.provider'), 'no provider until one accepts');
        $this->assertTrue($r->json('data.can_cancel'));
        $id = $r->json('data.id');
        $this->assertSame('Pune', $r->json('data.address.city'));

        // provider side: sees the offer without the customer's exact address
        Sanctum::actingAs($p->user);
        $offers = $this->getJson(self::P . '/booking-offers')->assertOk()->json('data');
        $this->assertCount(1, $offers);
        $this->assertSame($id, $offers[0]['booking_id']);
        $this->assertSame('Pune', $offers[0]['area']['city']);
        $this->assertStringNotContainsString('MG Road', json_encode($offers), 'the exact address stays private until the job is accepted');
        $this->assertStringNotContainsString($u->name, json_encode($offers));

        $acc = $this->postJson(self::P . "/booking-offers/{$offers[0]['offer_id']}/accept")->assertOk();
        $this->assertSame('accepted', $acc->json('data.status'));
        $this->assertSame('12 MG Road, Flat 4', $acc->json('data.address.address'), 'the address is released on acceptance');
        $this->assertSame($u->name, $acc->json('data.customer.name'));
        $this->assertSame([], $this->getJson(self::P . '/booking-offers')->json('data'));

        // customer side: the provider appears, with a timeline
        Sanctum::actingAs($u);
        $d = $this->getJson(self::S . "/bookings/$id")->assertOk()->json('data');
        $this->assertSame('accepted', $d['status']);
        $this->assertSame('Ravi Plumbing', $d['provider']['name']);
        $this->assertContains('provider_assigned', array_column($d['timeline'], 'status'));
        $this->assertContains('accepted', array_column($d['timeline'], 'status'));
        $this->assertArrayNotHasKey('phone', $d['provider']);
        $this->assertCount(1, $d['items']);
    }

    public function test_a_retried_request_with_the_same_key_returns_the_same_booking(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $first = $this->create($u, $a, [], 'retry-key-1234')->assertCreated();
        $second = $this->create($u, $a, [], 'retry-key-1234')->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertTrue($second->json('meta.replayed'));
        $this->assertSame(1, Booking::count());

        $this->create($u, $a, ['notes' => 'different'], 'retry-key-1234')->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
        $this->assertSame(1, Booking::count());
    }

    public function test_an_idempotency_key_is_required_and_a_taken_slot_is_a_409(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        Sanctum::actingAs($u);
        $this->postJson(self::S . '/bookings', $this->body($a))->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
        // the key can come in the body too
        $this->postJson(self::S . '/bookings', $this->body($a, ['idempotency_key' => 'body-key-0001', 'provider_id' => $p->id]))->assertCreated();

        [$u2, $a2] = $this->customer();
        $this->create($u2, $a2, ['provider_id' => $p->id], 'other-key-0002')->assertStatus(409)->assertJsonPath('code', 'SLOT_UNAVAILABLE');
        $this->create($u2, $a2, ['expected_total' => 1], 'other-key-0003')->assertStatus(409)->assertJsonPath('code', 'PRICE_CHANGED');
        $this->assertSame(1, Booking::count());
    }

    public function test_validation_errors_keep_their_field_map(): void
    {
        [$u, $a] = $this->customer();
        Sanctum::actingAs($u);
        $this->withHeader('Idempotency-Key', 'validation-key-1')->postJson(self::S . '/bookings', [])->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors(['service_id', 'address_id', 'scheduled_at']);
    }

    // ───────────── listing and privacy ─────────────

    public function test_customers_only_ever_see_their_own_bookings(): void
    {
        $this->provider();
        [$a1, $addr1] = $this->customer();
        [$a2, $addr2] = $this->customer();
        $mine = $this->create($a1, $addr1, [], 'mine-key-0001')->json('data.id');
        $theirs = $this->create($a2, $addr2, ['scheduled_at' => '2026-12-04T10:00:00'], 'theirs-key-001')->json('data.id');

        Sanctum::actingAs($a1);
        $this->assertSame([$mine], array_column($this->getJson(self::S . '/bookings')->json('data'), 'id'));
        $this->getJson(self::S . "/bookings/$theirs")->assertNotFound();
        $this->postJson(self::S . "/bookings/$theirs/cancel")->assertNotFound();
        $this->postJson(self::S . "/bookings/$theirs/reschedule", ['scheduled_at' => '2026-12-05T10:00:00'])->assertNotFound();
        $this->assertSame('confirmed', Booking::find($theirs)->status->value, "the stranger's attempts changed nothing");
    }

    public function test_list_scopes_and_pagination(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $first = $this->create($u, $a, [], 'list-key-00001')->json('data.id');
        $second = $this->create($u, $a, ['scheduled_at' => '2026-12-04T10:00:00'], 'list-key-00002')->json('data.id');
        Sanctum::actingAs($u);
        $this->postJson(self::S . "/bookings/$first/cancel", ['reason' => 'x'])->assertOk();

        $this->assertSame([$second], array_column($this->getJson(self::S . '/bookings?scope=active')->json('data'), 'id'));
        $this->assertSame([$first], array_column($this->getJson(self::S . '/bookings?scope=past')->json('data'), 'id'));
        $page = $this->getJson(self::S . '/bookings?per_page=1')->json();
        $this->assertCount(1, $page['data']);
        $this->assertSame(2, $page['meta']['total']);
        $this->getJson(self::S . '/bookings?scope=nonsense')->assertStatus(422);
    }

    public function test_cancel_and_reschedule_over_the_api(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $id = $this->create($u, $a, ['provider_id' => $p->id], 'cr-key-000001')->json('data.id');
        Sanctum::actingAs($u);

        $moved = $this->postJson(self::S . "/bookings/$id/reschedule", ['scheduled_at' => '2026-12-04T14:00:00'])->assertOk();
        $this->assertStringStartsWith('2026-12-04T14:00:00', $moved->json('data.scheduled_at'));
        $this->postJson(self::S . "/bookings/$id/reschedule", ['scheduled_at' => '2026-12-04T14:10:00'])->assertStatus(409)->assertJsonPath('code', 'SLOT_UNAVAILABLE');
        $this->postJson(self::S . "/bookings/$id/reschedule", [])->assertStatus(422)->assertJsonValidationErrors('scheduled_at');

        $c = $this->postJson(self::S . "/bookings/$id/cancel", ['reason' => 'No longer needed'])->assertOk();
        $this->assertSame('cancelled', $c->json('data.status'));
        $this->assertFalse($c->json('data.can_cancel'));
        $this->assertSame('No longer needed', $c->json('data.cancellation.reason'));
        $this->postJson(self::S . "/bookings/$id/cancel")->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');
    }

    // ───────────── providers: isolation and roles ─────────────

    public function test_a_provider_cannot_see_or_answer_another_providers_offers_or_bookings(): void
    {
        $a = $this->provider('A');
        $b = $this->provider('B');
        [$u, $addr] = $this->customer();
        $this->create($u, $addr, [], 'iso-key-000001');
        $offerA = \App\Modules\ServiceBooking\Models\DispatchOffer::where('provider_id', $a->id)->firstOrFail();

        Sanctum::actingAs($b->user);
        $this->assertCount(1, $this->getJson(self::P . '/booking-offers')->json('data'), 'B sees only its own offer');
        $this->postJson(self::P . "/booking-offers/{$offerA->id}/accept")->assertNotFound();
        $this->postJson(self::P . "/booking-offers/{$offerA->id}/reject")->assertNotFound();

        Sanctum::actingAs($a->user);
        $this->postJson(self::P . "/booking-offers/{$offerA->id}/accept")->assertOk();
        Sanctum::actingAs($b->user);
        $this->getJson(self::P . '/bookings')->assertOk()->assertJsonPath('data', []);
        $this->getJson(self::P . "/bookings/{$offerA->booking_id}")->assertNotFound();
        $this->postJson(self::P . "/bookings/{$offerA->booking_id}/request-reassignment", ['reason' => 'sneaky'])->assertNotFound();
        // B's own offer was withdrawn when A accepted
        $this->assertSame([], $this->getJson(self::P . '/booking-offers')->json('data'));
    }

    public function test_provider_can_decline_and_hand_back_a_job(): void
    {
        $a = $this->provider('A');
        $b = $this->provider('B');
        [$u, $addr] = $this->customer();
        $this->create($u, $addr, [], 'hand-key-000001');
        $offerA = \App\Modules\ServiceBooking\Models\DispatchOffer::where('provider_id', $a->id)->firstOrFail();

        Sanctum::actingAs($b->user);
        $offerB = $this->getJson(self::P . '/booking-offers')->json('data.0.offer_id');
        $this->postJson(self::P . "/booking-offers/$offerB/reject", ['reason' => 'Busy'])->assertOk();
        $this->postJson(self::P . "/booking-offers/$offerB/accept")->assertStatus(409)->assertJsonPath('code', 'OFFER_NO_LONGER_AVAILABLE');

        Sanctum::actingAs($a->user);
        $this->postJson(self::P . "/booking-offers/{$offerA->id}/accept")->assertOk();
        $this->postJson(self::P . "/bookings/{$offerA->booking_id}/request-reassignment", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson(self::P . "/bookings/{$offerA->booking_id}/request-reassignment", ['reason' => 'Truck broke down'])->assertOk();
        $this->assertNull(Booking::find($offerA->booking_id)->provider_id);
        $this->assertSame([], $this->getJson(self::P . '/booking-offers')->json('data'), 'B declined, A handed back: nobody left to ask');
        $this->assertTrue(Booking::find($offerA->booking_id)->needs_ops, 'it is now with the operations team');
    }

    public function test_team_roles_decide_who_can_answer_offers(): void
    {
        $owner = $this->provider('Owner');
        $disp = User::factory()->create(['email' => 'disp@example.com']);
        $tech = User::factory()->create(['email' => 'tech@example.com']);
        app(ProviderStaffService::class)->add($owner, 'disp@example.com', 'dispatcher');
        app(ProviderStaffService::class)->add($owner, 'tech@example.com', 'technician');
        [$u, $addr] = $this->customer();
        $this->create($u, $addr, [], 'team-key-000001');

        Sanctum::actingAs($tech);
        $this->getJson(self::P . '/booking-offers')->assertForbidden();
        Sanctum::actingAs($disp);
        $offerId = $this->getJson(self::P . '/booking-offers')->assertOk()->json('data.0.offer_id');
        $this->postJson(self::P . "/booking-offers/$offerId/accept")->assertOk();
    }

    // ───────────── public directory ─────────────

    public function test_provider_directory_shows_only_approved_providers_with_an_approved_listing(): void
    {
        $ok = $this->provider('Visible');
        $susp = $this->provider('Suspended one');
        $susp->forceFill(['status' => ProviderStatus::Suspended])->save();
        $unlisted = $this->provider('Pending listing');
        $unlisted->listings()->update(['approval_status' => 'pending']);

        $names = array_column($this->getJson(self::S . "/catalog/{$this->svc->id}/providers")->assertOk()->json('data'), 'name');
        $this->assertSame(['Visible'], $names);
        $this->getJson(self::S . "/providers/{$ok->id}")->assertOk()->assertJsonPath('data.name', 'Visible');
        $this->getJson(self::S . "/providers/{$susp->id}")->assertNotFound();
        $this->assertSame(['Deep clean'], array_column($this->getJson(self::S . "/providers/{$ok->id}/services")->json('data'), 'name'));
        $this->assertStringNotContainsString('@', json_encode($this->getJson(self::S . "/providers/{$ok->id}")->json()), 'no contact details in the public profile');
        $this->getJson(self::S . '/catalog/999999/providers')->assertNotFound();
    }

    public function test_a_bookings_own_availability_uses_its_duration_provider_and_frees_its_own_slot(): void
    {
        $p = $this->provider();
        ServiceVariant::create(['service_id' => $this->svc->id, 'name' => '2 BHK', 'price' => 1500, 'duration_minutes' => 120]);
        [$u, $a] = $this->customer();
        $id = $this->create($u, $a, ['provider_id' => $p->id, 'variant_id' => ServiceVariant::first()->id], 'avail-key-0001')->assertCreated()->json('data.id');

        Sanctum::actingAs($u);
        $r = $this->getJson(self::S . "/bookings/$id/availability?date=2026-12-03")->assertOk();
        $this->assertSame(120, $r->json('data.duration_minutes'), 'uses the booking duration, no option parameters needed');
        $starts = array_map(fn ($s) => substr($s['start'], 11, 5), $r->json('data.slots'));
        $this->assertContains('10:00', $starts, 'its own current time is offered (its hold is ignored)');
        $this->assertContains('18:00', $starts);
        $this->assertNotContains('19:00', $starts, 'a 2 h job must finish by 20:00');

        // another customer's booking is invisible
        [$u2] = $this->customer();
        Sanctum::actingAs($u2);
        $this->getJson(self::S . "/bookings/$id/availability?date=2026-12-03")->assertNotFound();
        Sanctum::actingAs($u);
        $this->getJson(self::S . "/bookings/$id/availability")->assertStatus(422)->assertJsonValidationErrors('date');
    }
}
