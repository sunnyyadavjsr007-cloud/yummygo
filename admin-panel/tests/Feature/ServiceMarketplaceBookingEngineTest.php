<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\AppSetting;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Console\ServiceTick;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\OfferStatus;
use App\Modules\ServiceBooking\Enums\PaymentStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingAssignment;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceCity;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServicePolicy;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderHoliday;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceQuestion;
use App\Modules\ServiceBooking\Models\SlotReservation;
use App\Modules\ServiceBooking\Services\AvailabilityService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServiceMarketplaceBookingEngineTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $bookings;
    private DispatchService $dispatch;
    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00')); // a Tuesday
        $this->bookings = app(BookingService::class);
        $this->dispatch = app(DispatchService::class);
        $c = ServiceCategory::create(['name' => 'Engine', 'slug' => 'engine', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'ac-service', 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ───────────── builders ─────────────

    private function setting(string $k, $v): void
    {
        AppSetting::updateOrCreate(['key' => $k], ['value' => (string) $v, 'type' => 'string']);
        Cache::forget('app_settings');
        AppSetting::forgetMemo();
    }

    private function provider(array $over = [], ?ServiceOffering $svc = null): ServiceProvider
    {
        $this->seq++;
        $user = User::factory()->create();
        $p = app(ProviderOnboardingService::class)->register($user, ['provider_type' => 'individual', 'display_name' => 'Provider ' . $this->seq]);
        $p->forceFill($over + ['status' => ProviderStatus::Approved])->save();
        foreach (range(0, 6) as $day) {
            $p->availability()->create(['weekday' => $day, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => ($svc ?? $this->svc)->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);

        return $p->refresh();
    }

    private function customer(): array
    {
        $u = User::factory()->create();
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return [$u, $a];
    }

    private function input(Address $a, array $over = []): array
    {
        return $over + ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod'];
    }

    private function book(User $u, Address $a, array $over = []): Booking
    {
        return $this->bookings->create($u, $this->input($a, $over));
    }

    private function refused(callable $fn, string $code, ?string $needle = null): RuleViolation
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());
            if ($needle) {
                $this->assertStringContainsStringIgnoringCase($needle, $e->getMessage());
            }

            return $e;
        }
        $this->fail("expected RuleViolation $code");
    }

    private function offerFor(Booking $b, ServiceProvider $p): DispatchOffer
    {
        return DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail();
    }

    // ───────────── create ─────────────

    public function test_a_cash_booking_is_confirmed_saved_with_snapshots_and_offered_to_providers(): void
    {
        $p1 = $this->provider();
        $p2 = $this->provider();
        [$u, $a] = $this->customer();
        ServicePolicy::create(['service_id' => $this->svc->id, 'free_cancel_hours' => 12, 'late_cancel_fee_percent' => 20]);

        $b = $this->book($u, $a, ['notes' => 'Gate code 1234']);

        $this->assertSame(BookingStatus::Confirmed, $b->status);
        $this->assertSame(PaymentStatus::Pending, $b->payment_status);
        $this->assertSame('marketplace', $b->engine);
        $this->assertNotEmpty($b->uuid);
        $this->assertStringStartsWith('SM', $b->booking_number);
        $this->assertSame('auto', $b->dispatch_mode);
        $this->assertSame('500.00', (string) $b->total);
        $this->assertSame('2026-12-03 10:00:00', $b->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 11:00:00', $b->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03', substr((string) $b->scheduled_date, 0, 10), 'legacy columns stay filled');
        // snapshots: the booking no longer depends on later edits of address, policy or price
        $this->assertSame('411001', $b->address_snapshot['pincode']);
        $this->assertSame(12, $b->policy_snapshot['free_cancel_hours']);
        $this->assertSame(500.0, (float) $b->pricing_snapshot['total']);
        $this->assertSame(1, $b->items()->count());
        // offered to both eligible providers in round 1
        $this->assertSame(1, $b->rounds()->count());
        $this->assertEqualsCanonicalizing([$p1->id, $p2->id], $b->offers()->pluck('provider_id')->all());
        $this->assertSame(['pending_confirmation', 'confirmed'], $b->logs()->get()->pluck('to_status')->unique()->values()->take(2)->all());
        foreach (['BookingCreated', 'BookingConfirmed', 'DispatchOfferCreated'] as $evt) {
            $this->assertTrue(DB::table('service_outbox_events')->where('event_type', $evt)->exists(), $evt);
        }
    }

    public function test_the_client_cannot_set_the_price_and_a_stale_price_is_refused(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, ['total' => 1, 'subtotal' => 1, 'amount' => 1]); // ignored
        $this->assertSame('500.00', (string) $b->total);
        $this->refused(fn () => $this->book($u, $a, ['expected_total' => 450, 'scheduled_at' => '2026-12-03 12:00:00']), 'PRICE_CHANGED');
        $this->assertSame(1, Booking::count(), 'a refused booking leaves nothing behind');
    }

    public function test_a_service_that_is_not_published_or_an_address_that_is_not_yours_is_refused(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        [, $other] = $this->customer();
        $this->refused(fn () => $this->book($u, $other), 'ADDRESS_NOT_FOUND');
        $this->svc->update(['publication_status' => 'draft']);
        $this->refused(fn () => $this->book($u, $a), 'SERVICE_NOT_AVAILABLE');
        $this->assertSame(0, Booking::count());
    }

    public function test_bookings_need_notice_stay_in_range_and_start_on_the_grid(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $this->refused(fn () => $this->book($u, $a, ['scheduled_at' => '2026-12-01 10:00:00']), 'SLOT_UNAVAILABLE', 'too soon');  // 1 hour away, 2 h notice
        $this->refused(fn () => $this->book($u, $a, ['scheduled_at' => '2027-02-15 10:00:00']), 'SLOT_UNAVAILABLE', 'too far');
        $this->refused(fn () => $this->book($u, $a, ['scheduled_at' => '2026-12-03 10:10:00']), 'SLOT_UNAVAILABLE', 'offered start times');
        $this->assertSame(0, Booking::count());
    }

    public function test_required_questions_and_option_values_are_checked_and_saved_as_snapshots(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $q = ServiceQuestion::create(['service_id' => $this->svc->id, 'question' => 'AC type?', 'question_type' => 'select', 'is_required' => true]);
        $q->options()->createMany([['option_label' => 'Split', 'option_value' => 'split'], ['option_label' => 'Window', 'option_value' => 'window']]);

        $this->refused(fn () => $this->book($u, $a), 'RULE_VIOLATION', 'AC type?');
        $this->refused(fn () => $this->book($u, $a, ['answers' => [['question_id' => $q->id, 'answer' => 'central']]]), 'RULE_VIOLATION', 'Choose one of the options');
        $this->refused(fn () => $this->book($u, $a, ['answers' => [['question_id' => 99999, 'answer' => 'x']]]), 'RULE_VIOLATION', 'does not belong');

        $b = $this->book($u, $a, ['answers' => [['question_id' => $q->id, 'answer' => 'split']]]);
        $this->assertSame('split', $b->answers()->first()->answer);
        $q->update(['question' => 'Edited question text']);
        $this->assertSame('AC type?', $b->answers()->first()->question_snapshot, 'the question text is saved with the answer');
    }

    public function test_online_payment_waits_for_payment_and_the_unpaid_hold_lapses(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, ['payment_method' => 'online', 'provider_id' => $p->id]);
        $this->assertSame(BookingStatus::PendingConfirmation, $b->status);
        $this->assertSame(0, $b->offers()->count(), 'nothing is dispatched before payment');
        $this->assertNotNull($b->reservation->expires_at, 'the slot is only held for a while');

        // the slot is held: a second customer cannot take it in the meantime
        [$u2, $a2] = $this->customer();
        $this->refused(fn () => $this->book($u2, $a2, ['provider_id' => $p->id]), 'SLOT_UNAVAILABLE');

        Carbon::setTestNow(now()->addMinutes(20));
        $this->dispatch->tick();
        $this->assertSame(BookingStatus::Expired, $b->fresh()->status);
        $this->assertSame(0, SlotReservation::where('booking_id', $b->id)->where('status', 'active')->count());
        $this->book($u2, $a2, ['provider_id' => $p->id]); // free again
        $this->assertSame(2, Booking::count());
    }

    public function test_online_booking_dispatches_once_confirmed_after_payment(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, ['payment_method' => 'online']);
        $this->bookings->confirm($b, 'system', null, 'Payment verified');
        $this->assertSame(BookingStatus::Confirmed, $b->fresh()->status);
        $this->assertSame([$p->id], $b->offers()->pluck('provider_id')->all());
        // confirming twice is refused (a repeated payment webhook must not double-dispatch)
        $this->refused(fn () => $this->bookings->confirm($b->fresh()), 'INVALID_STATE');
        $this->assertSame(1, $b->offers()->count());
    }

    public function test_cash_payment_can_be_switched_off(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $this->setting('service_cod_enabled', '0');
        $this->refused(fn () => $this->book($u, $a), 'PAYMENT_METHOD_NOT_ALLOWED');
    }

    // ───────────── idempotency ─────────────

    public function test_the_same_key_gives_the_same_booking_never_a_second(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $in = $this->input($a);
        $r1 = $this->bookings->createIdempotent($u, $in, 'key-1');
        $r2 = $this->bookings->createIdempotent($u, $in, 'key-1');
        $this->assertFalse($r1['replayed']);
        $this->assertTrue($r2['replayed']);
        $this->assertSame($r1['body']['booking_id'], $r2['body']['booking_id']);
        $this->assertSame(1, Booking::count());
        $this->assertSame(1, DB::table('service_outbox_events')->where('event_type', 'BookingCreated')->count(), 'no duplicate events either');

        // key order does not matter; a different request under the same key is refused
        $reordered = array_reverse($in, true);
        $this->assertTrue($this->bookings->createIdempotent($u, $reordered, 'key-1')['replayed']);
        $this->refused(fn () => $this->bookings->createIdempotent($u, $in + ['notes' => 'different'], 'key-1'), 'IDEMPOTENCY_KEY_REUSED');
        // another customer cannot replay my key either
        [$other] = $this->customer();
        $this->refused(fn () => $this->bookings->createIdempotent($other, $in, 'key-1'), 'IDEMPOTENCY_KEY_REUSED');
    }

    public function test_a_failed_attempt_does_not_burn_its_key(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $bad = $this->input($a, ['scheduled_at' => '2026-12-03 10:10:00']);
        $this->refused(fn () => $this->bookings->createIdempotent($u, $bad, 'key-2'), 'SLOT_UNAVAILABLE');
        $this->assertSame(0, DB::table('service_idempotency_keys')->count());
        // corrected input under the same key works
        $this->assertFalse($this->bookings->createIdempotent($u, $this->input($a), 'key-2')['replayed']);
    }

    // ───────────── capacity and double booking ─────────────

    public function test_one_provider_cannot_be_booked_twice_for_the_same_time(): void
    {
        $p = $this->provider();
        [$u1, $a1] = $this->customer();
        [$u2, $a2] = $this->customer();
        $first = $this->book($u1, $a1, ['provider_id' => $p->id]);
        $this->assertSame(1, SlotReservation::where('status', 'active')->count());

        $this->refused(fn () => $this->book($u2, $a2, ['provider_id' => $p->id]), 'SLOT_UNAVAILABLE');
        $this->assertSame(1, Booking::count(), 'the loser leaves no booking, items or reservation behind');
        $this->assertSame(1, SlotReservation::where('status', 'active')->count());
        $this->assertSame(1, $first->items()->count() + 0);
    }

    public function test_the_travel_buffer_is_kept_between_two_jobs(): void
    {
        $p = $this->provider(); // job 10:00-11:00, buffer 15 min -> next start must be 11:15 or later; the grid is 30 min
        [$u1, $a1] = $this->customer();
        [$u2, $a2] = $this->customer();
        $this->book($u1, $a1, ['provider_id' => $p->id, 'scheduled_at' => '2026-12-03 10:00:00']);
        $this->refused(fn () => $this->book($u2, $a2, ['provider_id' => $p->id, 'scheduled_at' => '2026-12-03 11:00:00']), 'SLOT_UNAVAILABLE');
        $this->refused(fn () => $this->book($u2, $a2, ['provider_id' => $p->id, 'scheduled_at' => '2026-12-03 09:30:00']), 'SLOT_UNAVAILABLE'); // would run into the 10:00 job
        $this->book($u2, $a2, ['provider_id' => $p->id, 'scheduled_at' => '2026-12-03 11:30:00']);
        $this->assertSame(2, Booking::count());
    }

    public function test_capacity_two_allows_two_jobs_at_once_but_not_three(): void
    {
        $p = $this->provider(['max_concurrent_jobs' => 2]);
        foreach ([1, 2] as $i) {
            [$u, $a] = $this->customer();
            $this->book($u, $a, ['provider_id' => $p->id]);
        }
        [$u3, $a3] = $this->customer();
        $this->refused(fn () => $this->book($u3, $a3, ['provider_id' => $p->id]), 'SLOT_UNAVAILABLE');
        $this->assertSame(2, Booking::count());
    }

    public function test_slots_respect_hours_time_off_reservations_notice_and_the_grid(): void
    {
        $p = $this->provider();
        $day = Carbon::parse('2026-12-03');
        $svc = app(AvailabilityService::class);

        $slots = collect($svc->slots($this->svc, $day, 60, $p, null))->map(fn ($s) => $s['start']->format('H:i'));
        $this->assertSame('08:00', $slots->first());
        $this->assertSame('19:00', $slots->last(), 'a 60-minute job must finish by 20:00');
        $this->assertCount(23, $slots);

        // time off removes the overlapping starts
        ServiceProviderHoliday::create(['provider_id' => $p->id, 'start_at' => '2026-12-03 12:00:00', 'end_at' => '2026-12-03 14:00:00']);
        $slots = collect($svc->slots($this->svc, $day, 60, $p, null))->map(fn ($s) => $s['start']->format('H:i'));
        $this->assertFalse($slots->contains('11:30'));
        $this->assertFalse($slots->contains('13:00'));
        $this->assertTrue($slots->contains('14:00'));

        // a reservation removes its slot and the buffer after it
        [$u, $a] = $this->customer();
        $this->book($u, $a, ['provider_id' => $p->id, 'scheduled_at' => '2026-12-03 16:00:00']);
        $slots = collect($svc->slots($this->svc, $day, 60, $p, null))->map(fn ($s) => $s['start']->format('H:i'));
        $this->assertFalse($slots->contains('16:00'));
        $this->assertFalse($slots->contains('15:30'));
        $this->assertFalse($slots->contains('17:00'), 'inside the travel buffer');
        $this->assertTrue($slots->contains('17:30'));

        // today: nothing sooner than the notice period (09:00 now + 2 h = 11:00)
        $today = collect($svc->slots($this->svc, Carbon::parse('2026-12-01'), 60, $p, null))->map(fn ($s) => $s['start']->format('H:i'));
        $this->assertSame('11:00', $today->first());
        // beyond the advance limit: nothing
        $this->assertSame([], $svc->slots($this->svc, Carbon::parse('2027-03-01'), 60, $p, null));
    }

    public function test_an_unapproved_or_unlisted_provider_has_no_slots_and_cannot_be_chosen(): void
    {
        $p = $this->provider();
        $svc = app(AvailabilityService::class);
        $p->forceFill(['status' => ProviderStatus::Suspended])->save();
        $this->assertSame([], $svc->slots($this->svc, Carbon::parse('2026-12-03'), 60, $p, null));
        [$u, $a] = $this->customer();
        $this->refused(fn () => $this->book($u, $a, ['provider_id' => $p->id]), 'PROVIDER_NOT_AVAILABLE');
    }

    public function test_coverage_is_enforced_once_areas_exist(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        // no areas defined anywhere: location is not enforced
        $this->assertSame(BookingStatus::Confirmed, $this->book($u, $a)->status);

        $city = ServiceCity::create(['name' => 'Pune']);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Camp', 'area_type' => 'pincode', 'postal_code' => '411001']);
        [$u2, $a2] = $this->customer();
        // areas exist now, but this provider has not chosen any: not eligible
        $this->refused(fn () => $this->book($u2, $a2, ['scheduled_at' => '2026-12-03 14:00:00']), 'NOT_SERVICEABLE');

        $p->serviceAreas()->create(['area_id' => $area->id, 'is_active' => true]);
        $this->assertSame(BookingStatus::Confirmed, $this->book($u2, $a2, ['scheduled_at' => '2026-12-03 14:00:00'])->status);

        // an address in another pincode is not covered
        $far = Address::create(['user_id' => $u2->id, 'name' => 'Far', 'address' => 'x', 'city' => 'Nashik', 'state' => 'MH', 'pincode' => '422001', 'phone' => '9876543210']);
        $this->refused(fn () => $this->book($u2, $far, ['scheduled_at' => '2026-12-03 16:00:00']), 'NOT_SERVICEABLE');
    }

    public function test_coverage_by_map_area_follows_the_address_coordinates(): void
    {
        $p = $this->provider();
        $city = ServiceCity::create(['name' => 'Pune']);
        $circle = ServiceArea::create(['city_id' => $city->id, 'name' => 'Central', 'area_type' => 'circle', 'latitude' => 18.5204, 'longitude' => 73.8567, 'radius_km' => 5]);
        $p->serviceAreas()->create(['area_id' => $circle->id, 'is_active' => true]);
        $u = User::factory()->create();
        $mk = fn (string $name, $lat, $lng) => Address::create(['user_id' => $u->id, 'name' => $name, 'address' => 'x', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210', 'latitude' => $lat, 'longitude' => $lng]);

        $this->assertSame(BookingStatus::Confirmed, $this->book($u, $mk('In', 18.53, 73.86), ['scheduled_at' => '2026-12-03 14:00:00'])->status);
        // same pincode text, but 20 km away: not served any more (location decides, not the pincode)
        $this->refused(fn () => $this->book($u, $mk('Far', 18.70, 73.86), ['scheduled_at' => '2026-12-03 16:00:00']), 'NOT_SERVICEABLE');
        // no coordinates saved: cannot be placed on the map
        $this->refused(fn () => $this->book($u, $mk('Unpinned', null, null), ['scheduled_at' => '2026-12-03 16:00:00']), 'NOT_SERVICEABLE');

        $svc = app(AvailabilityService::class);
        $this->assertTrue($svc->isServiceable(18.53, 73.86));
        $this->assertFalse($svc->isServiceable(18.70, 73.86));
        $this->assertSame('Central', $svc->areaAt(18.53, 73.86)?->name);
        $this->assertNull($svc->areaAt(18.70, 73.86));
    }

    public function test_a_drawn_boundary_covers_what_is_inside_it(): void
    {
        $city = ServiceCity::create(['name' => 'Pune']);
        $poly = ServiceArea::create(['city_id' => $city->id, 'name' => 'Block', 'area_type' => 'polygon', 'polygon_coordinates' => [
            ['lat' => 18.50, 'lng' => 73.80], ['lat' => 18.50, 'lng' => 73.90], ['lat' => 18.60, 'lng' => 73.90], ['lat' => 18.60, 'lng' => 73.80],
        ]]);
        $this->assertTrue($poly->containsPoint(18.55, 73.85));
        $this->assertFalse($poly->containsPoint(18.65, 73.85));
        $this->assertFalse($poly->containsPoint(18.55, 73.95));
        // a polygon with fewer than 3 points is stored as nothing and contains nothing
        $bad = ServiceArea::create(['city_id' => $city->id, 'name' => 'Bad', 'area_type' => 'polygon', 'polygon_coordinates' => [['lat' => 1, 'lng' => 1]]]);
        $this->assertNull($bad->polygonPoints());
        $this->assertFalse($bad->containsPoint(1, 1));
    }

    public function test_the_app_can_ask_if_a_place_is_served_and_why_there_are_no_times(): void
    {
        $p = $this->provider();
        [$u] = $this->customer();
        \Laravel\Sanctum\Sanctum::actingAs($u);
        // no areas yet: everywhere is served
        $this->getJson('/api/v1/service/serviceability?lat=18.53&lng=73.86')->assertOk()->assertJsonPath('data.serviceable', true);

        $city = ServiceCity::create(['name' => 'Pune']);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Central', 'area_type' => 'circle', 'latitude' => 18.5204, 'longitude' => 73.8567, 'radius_km' => 5]);
        $p->serviceAreas()->create(['area_id' => $area->id, 'is_active' => true]);
        $this->getJson('/api/v1/service/serviceability?lat=18.53&lng=73.86')->assertOk()
            ->assertJsonPath('data.serviceable', true)->assertJsonPath('data.area.name', 'Central');
        $this->getJson('/api/v1/service/serviceability?lat=19.5&lng=75.0')->assertOk()
            ->assertJsonPath('data.serviceable', false)->assertJsonPath('data.area', null);
        $this->getJson('/api/v1/service/serviceability')->assertStatus(422);

        $q = ['service_id' => $this->svc->id, 'date' => '2026-12-03'];
        $in = $this->getJson('/api/v1/service/availability?' . http_build_query($q + ['lat' => 18.53, 'lng' => 73.86]))->assertOk();
        $this->assertNotEmpty($in->json('data.slots'));
        $this->assertNull($in->json('data.reason'));
        $out = $this->getJson('/api/v1/service/availability?' . http_build_query($q + ['lat' => 19.5, 'lng' => 75.0]))->assertOk();
        $this->assertSame([], $out->json('data.slots'));
        $this->assertSame('NOT_SERVICEABLE', $out->json('data.reason'));
    }

    // ───────────── dispatch ─────────────

    public function test_the_provider_the_customer_chose_is_asked_first_and_alone(): void
    {
        $chosen = $this->provider();
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, ['provider_id' => $chosen->id]);
        $this->assertSame('customer_selected', $b->dispatch_mode);
        $this->assertSame([$chosen->id], $b->offers()->pluck('provider_id')->all());

        $accepted = $this->dispatch->accept($this->offerFor($b, $chosen), $chosen->user);
        $this->assertSame(BookingStatus::Accepted, $accepted->status);
        $this->assertSame($chosen->id, (int) $accepted->provider_id);
        $this->assertSame('customer_choice', $accepted->activeAssignment->assigned_via);
        $this->assertSame(1, SlotReservation::where('booking_id', $b->id)->where('status', 'active')->count());
        $this->assertNull(SlotReservation::where('booking_id', $b->id)->value('expires_at'));
        $this->assertContains('provider_assigned', $b->logs()->pluck('to_status')->all());
    }

    public function test_the_first_provider_to_accept_wins_and_the_others_are_told_it_is_gone(): void
    {
        $p1 = $this->provider();
        $p2 = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);

        $this->dispatch->accept($this->offerFor($b, $p2), $p2->user);
        $this->refused(fn () => $this->dispatch->accept($this->offerFor($b, $p1), $p1->user), 'OFFER_NO_LONGER_AVAILABLE');

        $this->assertSame(1, BookingAssignment::where('booking_id', $b->id)->where('is_active', 1)->count());
        $this->assertSame($p2->id, (int) $b->fresh()->provider_id);
        $this->assertSame(OfferStatus::Accepted, $this->offerFor($b, $p2)->response_status);
        $this->assertSame(OfferStatus::Cancelled, $this->offerFor($b, $p1)->response_status);
    }

    public function test_the_database_itself_refuses_a_second_active_assignment(): void
    {
        $p1 = $this->provider();
        $p2 = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $this->dispatch->accept($this->offerFor($b, $p1), $p1->user);

        $this->expectException(QueryException::class);
        BookingAssignment::create(['booking_id' => $b->id, 'provider_id' => $p2->id, 'assigned_via' => 'admin', 'status' => 'active', 'is_active' => 1]);
    }

    public function test_an_expired_or_answered_offer_cannot_be_accepted(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $offer = $this->offerFor($b, $p);
        Carbon::setTestNow(now()->addMinutes(5));
        $this->refused(fn () => $this->dispatch->accept($offer, $p->user), 'OFFER_NO_LONGER_AVAILABLE', 'expired');

        // a fresh booking: reject, then accepting the same offer is refused
        [$u2, $a2] = $this->customer();
        $b2 = $this->book($u2, $a2, ['scheduled_at' => '2026-12-04 10:00:00']);
        $o2 = $this->offerFor($b2, $p);
        $this->dispatch->reject($o2, $p->user, 'busy');
        $this->refused(fn () => $this->dispatch->accept($o2->fresh(), $p->user), 'OFFER_NO_LONGER_AVAILABLE');
    }

    public function test_rejections_move_on_to_the_next_round_and_then_the_operations_queue(): void
    {
        $this->setting('service_dispatch_batch_size', 2);
        $this->setting('service_dispatch_max_rounds', 2);
        $ps = collect(range(1, 5))->map(fn () => $this->provider());
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);

        $round1 = $b->offers()->get();
        $this->assertCount(2, $round1);
        foreach ($round1 as $o) {
            $this->dispatch->reject($o, null, 'busy');
        }
        $this->assertSame(2, $b->rounds()->count(), 'both declined: round 2 opens at once');
        $round2 = $b->offers()->where('response_status', 'offered')->get();
        $this->assertCount(2, $round2);
        $this->assertEmpty($round2->pluck('provider_id')->intersect($round1->pluck('provider_id')), 'nobody is asked twice');

        foreach ($round2 as $o) {
            $this->dispatch->reject($o, null, 'busy');
        }
        $b->refresh();
        $this->assertTrue($b->needs_ops, 'no one accepted in the allowed rounds');
        $this->assertStringContainsString('rounds', $b->ops_reason);
        $this->assertSame(BookingStatus::Confirmed, $b->status);
        $this->assertTrue(DB::table('service_outbox_events')->where('event_type', 'BookingNeedsAttention')->exists());
    }

    public function test_unanswered_offers_expire_on_the_tick_and_the_next_round_starts(): void
    {
        $this->setting('service_dispatch_batch_size', 1);
        $p1 = $this->provider();
        $p2 = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $first = $b->offers()->first();

        Carbon::setTestNow(now()->addMinutes(3)); // past the 120 s window
        $this->artisan('service:tick')->assertSuccessful();

        $this->assertSame(OfferStatus::Expired, $first->fresh()->response_status);
        $this->assertSame(2, $b->rounds()->count());
        $second = $b->offers()->where('response_status', 'offered')->first();
        $this->assertNotNull($second);
        $this->assertNotSame($first->provider_id, $second->provider_id);
        $this->assertContains(\App\Modules\ServiceBooking\Console\DispatchTick::class, ServiceTick::$tasks);
    }

    public function test_with_nobody_free_the_booking_goes_to_the_operations_queue_at_once(): void
    {
        $p = $this->provider();
        [$u1, $a1] = $this->customer();
        [$u2, $a2] = $this->customer();
        $this->book($u1, $a1, ['provider_id' => $p->id]); // takes the only provider's 10:00
        // an auto booking for the same time: nobody is free, so it is refused up front
        $this->refused(fn () => $this->book($u2, $a2), 'SLOT_UNAVAILABLE');

        // customer chose a provider and refuses a fallback: if they decline, it goes to ops, not to others
        $other = $this->provider();
        [$u3, $a3] = $this->customer();
        $b = $this->book($u3, $a3, ['provider_id' => $other->id, 'allow_fallback' => false, 'scheduled_at' => '2026-12-04 10:00:00']);
        $this->dispatch->reject($this->offerFor($b, $other), $other->user, 'sick');
        $this->assertTrue($b->fresh()->needs_ops);
        $this->assertSame(1, $b->rounds()->count());
    }

    public function test_a_provider_can_hand_a_job_back_and_is_not_asked_again(): void
    {
        $p1 = $this->provider();
        $p2 = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $this->dispatch->accept($this->offerFor($b, $p1), $p1->user);

        $this->refused(fn () => $this->dispatch->release($b->fresh(), $p1, $p1->user, ''), 'RULE_VIOLATION');
        $back = $this->dispatch->release($b->fresh(), $p1, $p1->user, 'Vehicle broke down');
        $this->assertSame(BookingStatus::Confirmed, $back->status);
        $this->assertNull($back->provider_id);
        $this->assertSame(0, SlotReservation::where('booking_id', $b->id)->where('provider_id', $p1->id)->where('status', 'active')->count(), 'their time is free again');
        $this->assertNull($back->activeAssignment);
        // a new round goes to someone else
        $offered = $back->offers()->where('response_status', 'offered')->pluck('provider_id')->all();
        $this->assertSame([$p2->id], $offered);
        $this->assertSame(2, BookingAssignment::where('booking_id', $b->id)->count() + 1, 'history is kept (1 released assignment)');
    }

    public function test_admin_can_assign_and_reassign_with_a_reason_and_it_is_audited(): void
    {
        $admin = User::factory()->create();
        $p1 = $this->provider();
        $p2 = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $this->setting('service_dispatch_batch_size', 1);

        $this->refused(fn () => $this->dispatch->adminAssign($b->fresh(), $p1, $admin, ''), 'RULE_VIOLATION', 'reason');
        $assigned = $this->dispatch->adminAssign($b->fresh(), $p1, $admin, 'Customer asked for this provider');
        $this->assertSame(BookingStatus::ProviderAssigned, $assigned->status);
        $this->assertSame($p1->id, (int) $assigned->provider_id);
        $this->assertSame(0, $assigned->offers()->where('response_status', 'offered')->count(), 'open offers are withdrawn');

        // the provider accepts the assignment
        $this->assertSame(BookingStatus::Accepted, $this->dispatch->acceptAssignment($assigned->fresh(), $p1, $p1->user)->status);
        $this->refused(fn () => $this->dispatch->acceptAssignment($b->fresh(), $p2, $p2->user), 'INVALID_STATE');

        // reassign to someone else
        $re = $this->dispatch->adminAssign($b->fresh(), $p2, $admin, 'Provider 1 is sick');
        $this->assertSame($p2->id, (int) $re->provider_id);
        $this->assertSame(1, BookingAssignment::where('booking_id', $b->id)->where('is_active', 1)->count());
        $this->assertSame(0, SlotReservation::where('booking_id', $b->id)->where('provider_id', $p1->id)->where('status', 'active')->count());
        $this->assertSame(1, SlotReservation::where('booking_id', $b->id)->where('provider_id', $p2->id)->where('status', 'active')->count());

        $log = DB::table('service_admin_activity_logs')->whereIn('action', ['booking.assigned', 'booking.reassigned'])->orderBy('id')->get();
        $this->assertSame(['booking.assigned', 'booking.reassigned'], $log->pluck('action')->all());
        $this->assertSame('Provider 1 is sick', $log->last()->reason);
        $this->assertSame($admin->id, (int) $log->last()->admin_id);
    }

    public function test_admin_assignment_respects_capacity_unless_explicitly_overridden(): void
    {
        $admin = User::factory()->create();
        $busy = $this->provider();
        $other = $this->provider();
        [$u1, $a1] = $this->customer();
        [$u2, $a2] = $this->customer();
        $this->book($u1, $a1, ['provider_id' => $busy->id]);   // the busy provider has 10:00
        $b2 = $this->book($u2, $a2);                            // automatic: only the free one is offered

        $this->refused(fn () => $this->dispatch->adminAssign($b2->fresh(), $busy, $admin, 'Customer insists'), 'SLOT_UNAVAILABLE');
        $this->assertNull($b2->fresh()->provider_id, 'a refused assignment changes nothing');
        $this->assertSame(1, $b2->fresh()->offers()->where('response_status', 'offered')->count(), 'the offers are still open');

        $done = $this->dispatch->adminAssign($b2->fresh(), $busy, $admin, 'Customer insists', true);
        $this->assertSame($busy->id, (int) $done->provider_id);
        $this->assertSame(2, SlotReservation::where('provider_id', $busy->id)->where('status', 'active')->count(), 'over capacity only by explicit override');
        $audit = DB::table('service_admin_activity_logs')->where('action', 'booking.assigned')->where('subject_id', $b2->id)->first();
        $this->assertTrue((bool) json_decode($audit->after, true)['override_capacity']);

        // an unapproved provider can never be assigned, override or not
        $bad = $this->provider(['status' => ProviderStatus::Suspended]);
        [$u3, $a3] = $this->customer();
        $b3 = $this->book($u3, $a3, ['scheduled_at' => '2026-12-05 10:00:00']);
        $this->refused(fn () => $this->dispatch->adminAssign($b3->fresh(), $bad, $admin, 'x', true), 'RULE_VIOLATION', 'not approved');
    }

    // ───────────── cancel ─────────────

    public function test_cancelling_within_the_free_window_costs_nothing_and_releases_everything(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        ServicePolicy::create(['service_id' => $this->svc->id, 'free_cancel_hours' => 24, 'late_cancel_fee_percent' => 50]);
        $b = $this->book($u, $a, ['provider_id' => $p->id]); // 2026-12-03 10:00 is 49 hours away

        $c = $this->bookings->cancel($b->fresh(), 'customer', $u->id, 'Plans changed');
        $this->assertSame(BookingStatus::Cancelled, $c->status);
        $this->assertSame('0.00', (string) $c->cancellation->cancellation_fee);
        $this->assertSame('0.00', (string) $c->cancellation->refund_amount, 'nothing was paid (cash), so nothing is owed back');
        $this->assertSame(0, SlotReservation::where('booking_id', $b->id)->where('status', 'active')->count());
        $this->assertSame(0, $c->offers()->where('response_status', 'offered')->count());
        $this->assertNotNull($c->closed_at);
        $this->refused(fn () => $this->bookings->cancel($c->fresh(), 'customer', $u->id, 'again'), 'INVALID_STATE');
    }

    public function test_a_late_cancellation_uses_the_policy_saved_on_the_booking_not_the_current_one(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $policy = ServicePolicy::create(['service_id' => $this->svc->id, 'free_cancel_hours' => 24, 'late_cancel_fee_percent' => 20]);
        $b = $this->book($u, $a, ['provider_id' => $p->id]);
        $policy->update(['free_cancel_hours' => 1, 'late_cancel_fee_percent' => 0]); // the admin relaxes the policy afterwards

        Carbon::setTestNow(Carbon::parse('2026-12-03 06:00:00')); // 4 hours before: inside the booking's 24 h window
        $c = $this->bookings->cancel($b->fresh(), 'customer', $u->id, 'Late');
        $this->assertSame('100.00', (string) $c->cancellation->cancellation_fee, '20% of 500, from the saved policy');
    }

    public function test_paid_bookings_record_what_is_owed_back_and_staff_cancellations_are_free_for_the_customer(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        ServicePolicy::create(['service_id' => $this->svc->id, 'free_cancel_hours' => 24, 'late_cancel_fee_percent' => 20]);
        $b = $this->book($u, $a, ['provider_id' => $p->id]);
        $b->forceFill(['payment_status' => PaymentStatus::Captured])->save();
        Carbon::setTestNow(Carbon::parse('2026-12-03 06:00:00'));

        $this->refused(fn () => $this->bookings->cancel($b->fresh(), 'admin', 1, ''), 'RULE_VIOLATION', 'reason');
        $c = $this->bookings->cancel($b->fresh(), 'admin', 1, 'Provider cannot attend');
        $this->assertSame('0.00', (string) $c->cancellation->cancellation_fee);
        $this->assertSame('500.00', (string) $c->cancellation->refund_amount, 'the full amount is owed back; the refund itself is tracked separately');
    }

    public function test_a_customer_cannot_cancel_once_the_job_is_under_way(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, ['provider_id' => $p->id]);
        $this->dispatch->accept($this->offerFor($b, $p), $p->user);
        DB::table('service_bookings')->where('id', $b->id)->update(['status' => 'in_progress']);
        $this->refused(fn () => $this->bookings->cancel($b->fresh(), 'customer', $u->id, 'x'), 'INVALID_STATE', 'under way');
        $this->assertSame(BookingStatus::InProgress, $b->fresh()->status);
    }

    // ───────────── reschedule ─────────────

    public function test_reschedule_moves_the_booking_and_the_providers_time(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a, ['provider_id' => $p->id]);
        $this->dispatch->accept($this->offerFor($b, $p), $p->user);

        $r = $this->bookings->reschedule($b->fresh(), Carbon::parse('2026-12-04 15:00:00'), 'customer', $u->id);
        $this->assertSame('2026-12-04 15:00:00', $r->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04 16:00:00', $r->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04', substr((string) $r->scheduled_date, 0, 10));
        $this->assertSame(1, SlotReservation::where('booking_id', $b->id)->where('status', 'active')->count());
        $this->assertSame('2026-12-04 15:00:00', SlotReservation::where('booking_id', $b->id)->where('status', 'active')->first()->slot_start->format('Y-m-d H:i:s'));
        $this->assertSame(1, DB::table('service_booking_reschedules')->where('booking_id', $b->id)->count());
        $this->assertSame(BookingStatus::Accepted, $r->status, 'rescheduling does not change the status');
    }

    public function test_reschedule_is_refused_when_the_provider_is_busy_and_changes_nothing(): void
    {
        $p = $this->provider();
        [$u1, $a1] = $this->customer();
        [$u2, $a2] = $this->customer();
        $b = $this->book($u1, $a1, ['provider_id' => $p->id]);
        $this->dispatch->accept($this->offerFor($b, $p), $p->user);
        $this->book($u2, $a2, ['provider_id' => $p->id, 'scheduled_at' => '2026-12-04 15:00:00']);

        $this->refused(fn () => $this->bookings->reschedule($b->fresh(), Carbon::parse('2026-12-04 15:00:00'), 'customer', $u1->id), 'SLOT_UNAVAILABLE');
        $this->assertSame('2026-12-03 10:00:00', $b->fresh()->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 10:00:00', SlotReservation::where('booking_id', $b->id)->where('status', 'active')->first()->slot_start->format('Y-m-d H:i:s'), 'the old hold is kept');
        $this->assertSame(0, DB::table('service_booking_reschedules')->count());
    }

    public function test_reschedule_respects_the_policy_cut_off_and_notice_rules(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        ServicePolicy::create(['service_id' => $this->svc->id, 'reschedule_allowed' => true, 'reschedule_cutoff_hours' => 72]);
        $b = $this->book($u, $a, ['provider_id' => $p->id]); // 49 hours ahead: inside a 72 h cut-off
        $this->refused(fn () => $this->bookings->reschedule($b->fresh(), Carbon::parse('2026-12-05 10:00:00'), 'customer', $u->id), 'RULE_VIOLATION', 'cut-off');
        // an admin is not bound by the customer cut-off
        $this->assertSame('2026-12-05 10:00:00', $this->bookings->reschedule($b->fresh(), Carbon::parse('2026-12-05 10:00:00'), 'admin', 1)->scheduled_at->format('Y-m-d H:i:s'));

        // a service that cannot be rescheduled at all
        $svc2 = ServiceOffering::create(['service_category_id' => $this->svc->service_category_id, 'name' => 'No move', 'slug' => 'no-move', 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 100, 'is_active' => true, 'publication_status' => 'published']);
        ServicePolicy::create(['service_id' => $svc2->id, 'reschedule_allowed' => false]);
        $this->provider([], $svc2);
        $b2 = $this->bookings->create($u, ['service_id' => $svc2->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-08 10:00:00', 'payment_method' => 'cod']);
        $this->refused(fn () => $this->bookings->reschedule($b2->fresh(), Carbon::parse('2026-12-09 10:00:00'), 'customer', $u->id), 'RULE_VIOLATION', 'cannot be rescheduled');
        $this->refused(fn () => $this->bookings->reschedule($b->fresh(), Carbon::parse('2026-12-05 10:10:00'), 'customer', $u->id), 'SLOT_UNAVAILABLE', 'offered start times'); // outside the cut-off, but off the grid
    }

    public function test_an_unassigned_booking_is_re_dispatched_for_its_new_time(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $oldOffer = $b->offers()->first();
        $r = $this->bookings->reschedule($b->fresh(), Carbon::parse('2026-12-05 09:00:00'), 'customer', $u->id);
        $this->assertSame(OfferStatus::Cancelled, $oldOffer->fresh()->response_status, 'offers for the old time are withdrawn');
        $this->assertSame(1, $r->offers()->where('response_status', 'offered')->count());
        $this->assertSame(2, $r->rounds()->count());
    }

    // ───────────── state machine through the service ─────────────

    public function test_status_cannot_be_changed_around_the_state_machine(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        $b = $this->book($u, $a);
        $state = app(\App\Modules\ServiceBooking\Services\BookingStateService::class);
        $this->refused(fn () => $state->transition($b->fresh(), BookingStatus::InProgress), 'INVALID_STATE');
        $this->refused(fn () => $state->transition($b->fresh(), BookingStatus::Completed), 'INVALID_STATE');
        $this->assertSame(BookingStatus::Confirmed, $b->fresh()->status);

        // status is not mass-assignable
        $b->fill(['status' => 'completed'])->save();
        $this->assertSame(BookingStatus::Confirmed, $b->fresh()->status);
    }

    public function test_legacy_bookings_are_invisible_to_the_marketplace_model(): void
    {
        $u = User::factory()->create();
        DB::table('service_bookings')->insert([
            'booking_number' => 'LEGACY-1', 'user_id' => $u->id, 'scheduled_date' => '2026-12-03', 'slot_start' => '10:00:00', 'slot_end' => '12:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(0, Booking::count());
        $this->assertSame('legacy', DB::table('service_bookings')->where('booking_number', 'LEGACY-1')->value('engine'));
    }
}
