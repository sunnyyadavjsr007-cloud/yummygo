<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Models\SlotReservation;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\TechnicianService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceTechnicianJobsTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/api/v1/provider';
    private const T = '/api/v1/technician';

    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00')); // a Tuesday
        $c = ServiceCategory::create(['name' => 'TJ', 'slug' => 'tj', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'tj-ac', 'booking_type' => 'fixed',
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
        $user = User::factory()->create();
        $p = app(ProviderOnboardingService::class)->register($user, ['provider_type' => 'individual', 'display_name' => 'Provider ' . $this->seq]);
        $p->forceFill(['status' => ProviderStatus::Approved, 'max_concurrent_jobs' => 5])->save(); // the provider can run several jobs; the technician is the limit here
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);

        return $p->refresh();
    }

    private function technician(ServiceProvider $p, array $skills = null, string $name = 'Tech'): ServiceTechnician
    {
        $this->seq++;
        $u = User::factory()->create(['name' => "$name {$this->seq}"]);

        return app(TechnicianService::class)->add($p, $u->email, ['service_ids' => $skills ?? [$this->svc->id]]);
    }

    /** A confirmed booking offered to $p, which accepts it. */
    private function acceptedBooking(ServiceProvider $p, string $at = '2026-12-03 10:00:00'): Booking
    {
        $this->seq++;
        $u = User::factory()->create(['phone' => '+9198111' . str_pad((string) $this->seq, 5, '0', STR_PAD_LEFT)]);
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);
        $b = app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => 'cod']);
        $offer = DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail();

        return app(DispatchService::class)->accept($offer, $p->user);
    }

    private function as(User $u): void
    {
        Sanctum::actingAs($u);
    }

    // ───────────── assignment ─────────────

    public function test_a_one_person_business_is_assigned_to_its_owner_as_soon_as_it_accepts(): void
    {
        $p = $this->provider();
        $self = app(TechnicianService::class)->addSelf($p);

        $b = $this->acceptedBooking($p);

        $this->assertSame($self->id, (int) $b->technician_id);
        $this->assertSame($self->id, (int) $b->activeAssignment->technician_id);
        $this->assertSame($self->id, (int) SlotReservation::where('booking_id', $b->id)->where('status', 'active')->value('technician_id'));
    }

    public function test_a_business_with_a_team_chooses_the_technician_itself(): void
    {
        $p = $this->provider();
        $t1 = $this->technician($p);
        $this->technician($p);

        $b = $this->acceptedBooking($p);
        $this->assertNull($b->technician_id, 'two technicians: nobody is picked for the provider');

        $this->as($p->user);
        $this->getJson(self::P . "/bookings/{$b->id}/technician-options")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.can_take', true);
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $t1->id])
            ->assertOk()->assertJsonPath('data.technician.id', $t1->id);
        $this->assertSame($t1->id, (int) $b->refresh()->technician_id);

        // the customer sees who is coming
        $this->as($b->customer);
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertOk()->assertJsonPath('data.technician.id', $t1->id);
    }

    public function test_a_technician_must_belong_to_the_provider_have_the_skill_and_be_free(): void
    {
        $p = $this->provider();
        $other = $this->provider();
        $skilled = $this->technician($p);
        $unskilled = $this->technician($p, []);
        $foreign = $this->technician($other);
        $b = $this->acceptedBooking($p);

        $this->as($p->user);
        // another business's technician is simply "not found"
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $foreign->id])->assertNotFound();
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $unskilled->id])->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');

        // outside the technician's own hours
        $skilled->availability()->create(['weekday' => 4, 'start_time' => '14:00', 'end_time' => '18:00', 'is_available' => true]);
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $skilled->id])->assertStatus(422);
        $skilled->availability()->delete();

        // already on another job at that time
        $busy = $this->technician($p);
        $first = $this->acceptedBooking($p, '2026-12-03 10:00:00');
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($first, $busy, $p->user);
        $clash = $this->acceptedBooking($p, '2026-12-03 10:30:00');
        $this->postJson(self::P . "/bookings/{$clash->id}/technician", ['technician_id' => $busy->id])->assertStatus(422);
        $this->assertNull($clash->refresh()->technician_id);

        // ... but free once the travel buffer has passed
        $later = $this->acceptedBooking($p, '2026-12-03 13:00:00');
        $this->postJson(self::P . "/bookings/{$later->id}/technician", ['technician_id' => $busy->id])->assertOk();
    }

    public function test_changing_the_technician_needs_a_reason_and_is_logged(): void
    {
        $p = $this->provider();
        $t1 = $this->technician($p);
        $t2 = $this->technician($p);
        $b = $this->acceptedBooking($p);

        $this->as($p->user);
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $t1->id])->assertOk();
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $t1->id])->assertOk();   // repeating is harmless
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $t2->id])->assertStatus(422);
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $t2->id, 'reason' => 'Imran is ill'])->assertOk();

        $this->assertSame($t2->id, (int) $b->refresh()->technician_id);
        $this->assertTrue($b->logs()->get()->contains(fn ($l) => str_contains((string) $l->reason, 'Technician changed')));
    }

    public function test_a_dispatcher_can_assign_but_not_another_providers_booking(): void
    {
        $p = $this->provider();
        $mine = $this->technician($p);
        $b = $this->acceptedBooking($p);
        $intruder = $this->provider();

        $this->as($intruder->user);
        $this->postJson(self::P . "/bookings/{$b->id}/technician", ['technician_id' => $mine->id])->assertNotFound();
        $this->getJson(self::P . "/bookings/{$b->id}/technician-options")->assertNotFound();
    }

    // ───────────── the technician's jobs ─────────────

    public function test_a_technician_sees_only_their_own_accepted_jobs_with_the_exact_address(): void
    {
        $p = $this->provider();
        $mine = $this->technician($p);
        $theirs = $this->technician($p);
        $b = $this->acceptedBooking($p);
        $other = $this->acceptedBooking($p, '2026-12-04 10:00:00');
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($b, $mine, $p->user);
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($other, $theirs, $p->user);

        $this->as($mine->user);
        $this->getJson(self::T . '/jobs')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.0.address.address', '12 MG Road')->assertJsonPath('data.0.customer.phone', $b->customer->phone);
        $this->getJson(self::T . "/jobs/{$b->id}")->assertOk()->assertJsonPath('data.collect_cash', fn ($v) => $v > 0);
        $this->getJson(self::T . "/jobs/{$other->id}")->assertNotFound();   // a colleague's job
        $this->getJson(self::T . '/jobs?scope=past')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_job_is_hidden_until_the_provider_has_accepted_and_after_it_is_reassigned(): void
    {
        $p = $this->provider();
        $t = $this->technician($p);
        $b = $this->acceptedBooking($p);
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($b, $t, $p->user);

        // the provider hands the job back: it leaves the technician at once
        app(DispatchService::class)->release($b, $p, $p->user, 'Cannot make it');
        $this->assertNull($b->refresh()->technician_id);
        $this->assertSame(BookingStatus::Confirmed, $b->status);

        $this->as($t->user);
        $this->getJson(self::T . "/jobs/{$b->id}")->assertNotFound();
        $this->getJson(self::T . '/jobs')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_rescheduling_drops_a_technician_who_cannot_do_the_new_time(): void
    {
        $p = $this->provider();
        $t = $this->technician($p);
        $b = $this->acceptedBooking($p);
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($b, $t, $p->user);
        // the technician only works Thursday mornings... and Friday evenings are NOT among their hours
        $t->availability()->create(['weekday' => 4, 'start_time' => '08:00', 'end_time' => '13:00', 'is_available' => true]);

        app(BookingService::class)->reschedule($b, Carbon::parse('2026-12-04 15:00:00'), 'customer', $b->user_id);

        $this->assertNull($b->refresh()->technician_id, 'they do not work then: the provider must choose again');
        $this->assertSame(BookingStatus::Accepted, $b->status, 'the booking itself stays accepted');

        // a time they do work keeps them
        $b2 = $this->acceptedBooking($p, '2026-12-03 09:00:00');
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($b2, $t, $p->user);
        app(BookingService::class)->reschedule($b2, Carbon::parse('2026-12-10 10:00:00'), 'customer', $b2->user_id);
        $this->assertSame($t->id, (int) $b2->refresh()->technician_id);
    }

    public function test_the_endpoints_need_the_right_person(): void
    {
        $this->getJson(self::T . '/jobs')->assertUnauthorized();
        $this->as(User::factory()->create());
        $this->getJson(self::T . '/jobs')->assertNotFound()->assertJsonPath('code', 'NO_TECHNICIAN');
    }

    // ───────────── the steps of a job ─────────────

    /** A job assigned to $tech for 10:00 on 3 Dec; the clock is moved to 08:30 that day (inside the "set off" window). */
    private function readyJob(ServiceTechnician $tech): Booking
    {
        $b = $this->acceptedBooking($tech->provider);
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($b, $tech, $tech->provider->user);
        Carbon::setTestNow(Carbon::parse('2026-12-03 08:30:00'));

        return $b->refresh();
    }

    private function step(ServiceTechnician $tech, Booking $b, string $step, array $body = [])
    {
        $this->as($tech->user);

        return $this->postJson(self::T . "/jobs/{$b->id}/$step", $body);
    }

    public function test_the_full_trip_set_off_arrive_and_start_with_the_customers_code(): void
    {
        $p = $this->provider();
        $tech = $this->technician($p);
        $b = $this->readyJob($tech);

        $this->step($tech, $b, 'on-the-way')->assertOk()->assertJsonPath('data.status', 'on_the_way')->assertJsonMissingPath('data.arrival_code');

        // the customer sees the code, the technician never does
        $this->as($b->customer);
        $code = $this->getJson("/api/v1/service/bookings/{$b->id}")->assertOk()->json('data.arrival_code');
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $this->assertStringNotContainsString($code, json_encode(\Illuminate\Support\Facades\DB::table('service_booking_arrival_codes')->first()), 'the code is encrypted at rest');
        $this->as($tech->user);
        $this->assertStringNotContainsString("\"$code\"", $this->getJson(self::T . "/jobs/{$b->id}")->getContent());

        $this->step($tech, $b, 'arrived')->assertOk()->assertJsonPath('data.status', 'arrived')->assertJsonPath('data.arrival_code_length', 4);
        $this->step($tech, $b, 'start', ['code' => $code === '0000' ? '1111' : '0000'])->assertStatus(422)->assertJsonPath('code', 'ARRIVAL_CODE_WRONG');
        $this->assertSame(BookingStatus::Arrived, $b->refresh()->status, 'a wrong code starts nothing');

        $this->step($tech, $b, 'start', ['code' => $code])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $b->refresh();
        $this->assertNotNull($b->started_at);
        $this->assertNotNull($b->arrived_at);

        // once work has started the code is gone from the customer's view
        $this->as($b->customer);
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertJsonPath('data.arrival_code', null)->assertJsonPath('data.status', 'in_progress');
        $this->assertSame(['on_the_way', 'arrived', 'in_progress'], $b->logs()->get()->where('actor_type', 'technician')->pluck('to_status')->values()->all());
    }

    public function test_it_is_too_early_to_set_off_long_before_the_job(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->readyJob($tech);
        Carbon::setTestNow(Carbon::parse('2026-12-03 06:00:00')); // four hours before

        $this->step($tech, $b, 'on-the-way')->assertStatus(409)->assertJsonPath('code', 'TOO_EARLY');
        $this->assertSame(BookingStatus::Accepted, $b->refresh()->status);
    }

    public function test_steps_cannot_be_skipped_and_a_retry_changes_nothing(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->readyJob($tech);

        $this->step($tech, $b, 'arrived')->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');
        $this->step($tech, $b, 'start', ['code' => '1234'])->assertStatus(409);

        $this->step($tech, $b, 'on-the-way')->assertOk();
        $this->as($b->customer);
        $code = $this->getJson("/api/v1/service/bookings/{$b->id}")->json('data.arrival_code');
        $this->step($tech, $b, 'on-the-way')->assertOk();   // a retry after a weak connection
        $this->as($b->customer);
        $this->assertSame($code, $this->getJson("/api/v1/service/bookings/{$b->id}")->json('data.arrival_code'), 'a retry must not change the code the customer was given');

        $this->step($tech, $b, 'arrived')->assertOk();
        $this->step($tech, $b, 'arrived')->assertOk();
        $this->step($tech, $b, 'start', ['code' => $code])->assertOk();
        $this->step($tech, $b, 'start', ['code' => $code])->assertOk();
        $this->assertSame(1, $b->logs()->get()->where('to_status', 'in_progress')->where('from_status', 'arrived')->count());
    }

    public function test_guessing_the_code_locks_the_job_for_a_while(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->readyJob($tech);
        $this->step($tech, $b, 'on-the-way')->assertOk();
        $this->step($tech, $b, 'arrived')->assertOk();
        $this->as($b->customer);
        $code = $this->getJson("/api/v1/service/bookings/{$b->id}")->json('data.arrival_code');
        $wrong = $code === '0000' ? '1111' : '0000';

        foreach (range(1, 4) as $i) {
            $this->step($tech, $b, 'start', ['code' => $wrong])->assertStatus(422)->assertJsonPath('code', 'ARRIVAL_CODE_WRONG');
        }
        $this->step($tech, $b, 'start', ['code' => $wrong])->assertStatus(429)->assertJsonPath('code', 'ARRIVAL_CODE_LOCKED');
        $this->step($tech, $b, 'start', ['code' => $code])->assertStatus(429);   // even the right code waits out the lock
        $this->assertSame(BookingStatus::Arrived, $b->refresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-03 08:45:00'));
        $this->step($tech, $b, 'start', ['code' => $code])->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_only_the_assigned_technician_can_take_steps_and_the_code_must_look_like_a_code(): void
    {
        $p = $this->provider();
        $mine = $this->technician($p);
        $colleague = $this->technician($p);
        $b = $this->readyJob($mine);

        $this->step($colleague, $b, 'on-the-way')->assertNotFound();
        $this->step($mine, $b, 'on-the-way')->assertOk();
        $this->step($colleague, $b, 'arrived')->assertNotFound();
        $this->step($mine, $b, 'arrived')->assertOk();
        $this->step($mine, $b, 'start', ['code' => 'abcd'])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->step($mine, $b, 'start')->assertStatus(422);
    }

    // ───────────── photos, finishing, disputes and no-shows ─────────────

    private function photo(string $name = 'work.jpg', int $kb = 80): UploadedFile
    {
        return UploadedFile::fake()->image($name, 600, 400)->size($kb);
    }

    private function upload(ServiceTechnician $tech, Booking $b, string $type = 'after', ?UploadedFile $file = null)
    {
        $this->as($tech->user);

        return $this->post(self::T . "/jobs/{$b->id}/evidence", ['type' => $type, 'photo' => $file ?? $this->photo()], ['Accept' => 'application/json']);
    }

    /** A job that is already in progress (arrival code verified). */
    private function startedJob(ServiceTechnician $tech): Booking
    {
        $b = $this->readyJob($tech);
        $this->step($tech, $b, 'on-the-way')->assertOk();
        $this->step($tech, $b, 'arrived')->assertOk();
        $code = \Illuminate\Support\Facades\Crypt::decryptString(\Illuminate\Support\Facades\DB::table('service_booking_arrival_codes')->where('booking_id', $b->id)->value('code_encrypted'));
        $this->step($tech, $b, 'start', ['code' => $code])->assertOk();

        return $b->refresh();
    }

    private function finished(ServiceTechnician $tech): Booking
    {
        $b = $this->startedJob($tech);
        $this->upload($tech, $b)->assertCreated();
        $this->step($tech, $b, 'complete', ['summary' => 'Cleaned the filters and refilled gas'])->assertOk();

        return $b->refresh();
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_photos_can_only_be_added_on_site_and_only_valid_images_are_kept(): void
    {
        $p = $this->provider();
        $tech = $this->technician($p);
        $b = $this->readyJob($tech);

        $this->upload($tech, $b)->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');   // not there yet
        $this->step($tech, $b, 'on-the-way')->assertOk();
        $this->step($tech, $b, 'arrived')->assertOk();

        $this->upload($tech, $b, 'before')->assertCreated()->assertJsonPath('data.evidence.0.type', 'before');
        $this->upload($tech, $b, 'after', UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'))->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->upload($tech, $b, 'after', $this->photo('huge.jpg', 6000))->assertStatus(422);
        $this->upload($tech, $b, 'selfie')->assertStatus(422);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('service_booking_evidence')->count(), 'refused uploads leave nothing behind');

        \App\Models\AppSetting::updateOrCreate(['key' => 'service_evidence_max_per_job'], ['value' => '2', 'type' => 'string']);
        \Illuminate\Support\Facades\Cache::forget('app_settings');
        \App\Models\AppSetting::forgetMemo();
        $this->upload($tech, $b, 'issue')->assertCreated();
        $this->upload($tech, $b, 'issue')->assertStatus(422);   // the limit
    }

    public function test_only_the_people_on_the_booking_can_see_its_photos(): void
    {
        $p = $this->provider();
        $tech = $this->technician($p);
        $colleague = $this->technician($p);
        $b = $this->startedJob($tech);
        $url = $this->upload($tech, $b, 'before')->json('data.evidence.0.url');

        $this->as($tech->user);
        $this->get($url)->assertOk();
        $this->as($b->customer);
        $customerUrl = $this->getJson("/api/v1/service/bookings/{$b->id}")->json('data.evidence.0.url');
        $this->get($customerUrl)->assertOk();
        $this->as($colleague->user);
        $this->get($url)->assertNotFound();
        $this->as(User::factory()->create());
        $this->get($customerUrl)->assertNotFound();
    }

    public function test_finishing_needs_a_photo_and_a_note_and_then_the_customer_confirms(): void
    {
        $p = $this->provider();
        $tech = $this->technician($p);
        $b = $this->startedJob($tech);

        $this->step($tech, $b, 'complete', ['summary' => 'All done'])->assertStatus(422)->assertJsonPath('code', 'PHOTO_REQUIRED');
        $this->upload($tech, $b, 'after')->assertCreated();
        $this->step($tech, $b, 'complete', ['summary' => ''])->assertStatus(422);
        $this->step($tech, $b, 'complete', ['summary' => 'Cleaned the filters'])->assertOk()->assertJsonPath('data.status', 'awaiting_customer_confirmation');
        $this->step($tech, $b, 'complete', ['summary' => 'Cleaned the filters'])->assertOk();   // a retry changes nothing

        $this->as($b->customer);
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertOk()
            ->assertJsonPath('data.can_confirm_completion', true)->assertJsonPath('data.can_dispute', true)
            ->assertJsonPath('data.completion_summary', 'Cleaned the filters')->assertJsonCount(1, 'data.evidence');

        $this->postJson("/api/v1/service/bookings/{$b->id}/confirm-completion")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson("/api/v1/service/bookings/{$b->id}/confirm-completion")->assertOk();   // harmless repeat
        $b->refresh();
        $this->assertNotNull($b->completed_at);
        $this->assertSame(1, $tech->refresh()->jobs_completed);
        $this->assertSame(0, SlotReservation::where('booking_id', $b->id)->where('status', 'active')->count(), 'the provider time is free again');

        // somebody else cannot confirm it
        $this->as(User::factory()->create());
        $this->postJson("/api/v1/service/bookings/{$b->id}/confirm-completion")->assertNotFound();
    }

    public function test_unanswered_finished_work_confirms_itself_after_the_configured_time(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->finished($tech);
        $svc = app(\App\Modules\ServiceBooking\Services\BookingCompletionService::class);

        Carbon::setTestNow(Carbon::parse('2026-12-04 07:00:00')); // under 24 hours later
        $this->assertSame(0, $svc->autoConfirmDue());
        $this->assertSame(BookingStatus::AwaitingCustomerConfirmation, $b->refresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:00:00'));
        $this->assertSame(1, $svc->autoConfirmDue());
        $this->assertSame(BookingStatus::Completed, $b->refresh()->status);
        $this->assertTrue($b->logs()->get()->contains(fn ($l) => $l->actor_type === 'system' && str_contains((string) $l->reason, 'automatically')));
    }

    public function test_a_dispute_goes_to_the_admin_who_resolves_it(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->finished($tech);

        $this->as($b->customer);
        $this->postJson("/api/v1/service/bookings/{$b->id}/dispute", ['reason' => 'no'])->assertStatus(422);
        $this->postJson("/api/v1/service/bookings/{$b->id}/dispute", ['reason' => 'The AC is still not cooling'])->assertOk()->assertJsonPath('data.status', 'disputed');
        $this->postJson("/api/v1/service/bookings/{$b->id}/dispute", ['reason' => 'The AC is still not cooling'])->assertOk();   // no second issue
        $b->refresh();
        $this->assertTrue($b->needs_ops);
        $this->assertSame(1, $b->issues()->count());

        $admin = $this->admin();
        $issue = $b->issues()->first();
        $base = "/admin/service-panel/market/bookings/{$b->id}";
        $this->actingAs($admin)->post("$base/issues/{$issue->id}/resolve", ['outcome' => 'complete', 'note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post("$base/issues/{$issue->id}/resolve", ['outcome' => 'complete', 'note' => 'Photos show the work was done'])->assertSessionHas('success');

        $this->assertSame(BookingStatus::Completed, $b->refresh()->status);
        $this->assertFalse($b->needs_ops);
        $this->assertSame('resolved', $issue->refresh()->status);
        $this->assertSame(1, $tech->refresh()->jobs_completed);
        $this->actingAs($admin)->post("$base/issues/{$issue->id}/resolve", ['outcome' => 'close', 'note' => 'again'])->assertSessionHas('error');   // already resolved

        $e = \App\Modules\ServiceBooking\Models\BookingEvidence::where('booking_id', $b->id)->first();
        $this->actingAs($admin)->get("$base/evidence/{$e->id}")->assertOk();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('Customer dispute');
        // a customer cannot reach the admin pages
        $this->actingAs($b->customer)->post("$base/issues/{$issue->id}/resolve", ['outcome' => 'close', 'note' => 'x y z'])->assertRedirect();
    }

    public function test_a_customer_can_report_a_problem_after_completion_only_within_the_window(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->finished($tech);
        $this->as($b->customer);
        $this->postJson("/api/v1/service/bookings/{$b->id}/confirm-completion")->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-12-04 08:00:00')); // a day later: inside the 48 hours
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertJsonPath('data.can_dispute', true);

        Carbon::setTestNow(Carbon::parse('2026-12-06 12:00:00'));   // well past it
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertJsonPath('data.can_dispute', false);
        $this->postJson("/api/v1/service/bookings/{$b->id}/dispute", ['reason' => 'It broke again'])->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');
    }

    public function test_a_technician_can_report_a_customer_no_show_only_after_the_wait(): void
    {
        $tech = $this->technician($this->provider());
        $b = $this->readyJob($tech);
        $this->step($tech, $b, 'on-the-way')->assertOk();
        $this->step($tech, $b, 'arrived')->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:05:00'));
        $this->step($tech, $b, 'no-show', ['reason' => 'Door locked, phone off'])->assertStatus(409)->assertJsonPath('code', 'TOO_EARLY');

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:25:00'));
        $this->step($tech, $b, 'no-show', ['reason' => 'Door locked, phone off'])->assertOk()->assertJsonPath('data.status', 'no_show');
        $b->refresh();
        $this->assertTrue($b->needs_ops);
        $issue = $b->issues()->first();
        $this->assertSame('customer_no_show', $issue->type);

        $this->actingAs($this->admin())->post("/admin/service-panel/market/bookings/{$b->id}/issues/{$issue->id}/resolve", ['outcome' => 'close', 'note' => 'Customer unreachable'])->assertSessionHas('success');
        $this->assertSame(BookingStatus::Closed, $b->refresh()->status);
    }

    public function test_a_customer_can_report_that_nobody_came(): void
    {
        $p = $this->provider();
        $tech = $this->technician($p);
        $b = $this->readyJob($tech);

        $this->as($b->customer);
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:05:00'));
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertJsonPath('data.can_report_no_show', false);
        $this->postJson("/api/v1/service/bookings/{$b->id}/report-no-show", ['reason' => 'Nobody came'])->assertStatus(409)->assertJsonPath('code', 'TOO_EARLY');

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:30:00'));
        $this->getJson("/api/v1/service/bookings/{$b->id}")->assertJsonPath('data.can_report_no_show', true);
        $this->postJson("/api/v1/service/bookings/{$b->id}/report-no-show", ['reason' => 'Nobody came'])->assertOk()->assertJsonPath('data.status', 'no_show');
        $b->refresh();
        $this->assertNull($b->technician_id);
        $this->assertSame('provider_no_show', $b->issues()->first()->type);
        $this->assertTrue($b->needs_ops);

        $this->as($tech->user);
        $this->getJson(self::T . "/jobs/{$b->id}")->assertNotFound();   // the job leaves the technician's list
    }

    // ───────────── the provider portal pages ─────────────

    public function test_the_portal_lets_a_provider_manage_technicians(): void
    {
        $p = $this->provider();
        $other = $this->provider();
        $foreign = $this->technician($other);
        $newcomer = User::factory()->create(['email' => 'new.tech@example.test', 'name' => 'Newcomer']);

        $this->actingAs($p->user)->get('/provider/technicians')->assertOk()->assertSee('Add a technician')->assertSee('Add me as a technician');
        $this->actingAs($p->user)->post('/provider/technicians', ['identifier' => 'new.tech@example.test', 'experience_years' => 2, 'service_ids' => [$this->svc->id]])->assertSessionHas('success');
        $t = $p->technicians()->where('user_id', $newcomer->id)->firstOrFail();
        $this->assertSame([$this->svc->id], $t->services()->pluck('service_catalog_items.id')->all());

        // a person who cannot be added gets a clear message, not an error page
        $this->actingAs($p->user)->post('/provider/technicians', ['identifier' => 'nobody@example.test'])->assertSessionHas('error');

        $this->actingAs($p->user)->put("/provider/technicians/{$t->id}", ['name' => 'Newcomer K', 'status' => 'inactive', 'service_ids' => []])->assertSessionHas('success');
        $this->assertSame('inactive', $t->refresh()->status);
        $this->assertSame(0, $t->services()->count());

        $this->actingAs($p->user)->put("/provider/technicians/{$t->id}/hours", ['windows' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00'], ['weekday' => 2, 'start_time' => '', 'end_time' => ''],
        ]])->assertSessionHas('success');
        $this->assertSame(1, $t->availability()->count());
        $this->actingAs($p->user)->put("/provider/technicians/{$t->id}/hours", ['windows' => [['weekday' => 1, 'start_time' => '18:00', 'end_time' => '09:00']]])->assertSessionHas('error');

        $this->actingAs($p->user)->post('/provider/technicians/self')->assertSessionHas('success');
        $this->actingAs($p->user)->get('/provider/technicians')->assertOk()->assertDontSee('Add me as a technician');

        // another business's technician is simply not found
        $this->actingAs($p->user)->put("/provider/technicians/{$foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->assertNotSame('Hacked', $foreign->refresh()->name);
    }

    public function test_a_dispatcher_cannot_open_the_technician_pages(): void
    {
        $p = $this->provider();
        $dispatcher = User::factory()->create();
        $p->staff()->create(['user_id' => $dispatcher->id, 'staff_role' => 'dispatcher', 'status' => 'active']);
        $dispatcher->assignRole(\App\Modules\ServiceBooking\Support\ServiceRoles::PROVIDER_STAFF);

        $this->actingAs($dispatcher)->get('/provider/technicians')->assertForbidden();
        $this->actingAs($dispatcher)->post('/provider/technicians/self')->assertForbidden();
        $this->actingAs($dispatcher)->get('/provider/bookings')->assertOk();   // but they work with bookings
    }

    public function test_the_portal_bookings_page_assigns_a_technician(): void
    {
        $p = $this->provider();
        $t1 = $this->technician($p, null, 'Asha');
        $t2 = $this->technician($p, null, 'Bilal');
        $b = $this->acceptedBooking($p);
        // Bilal is busy at the same time
        $busy = $this->acceptedBooking($p, '2026-12-03 10:30:00');
        app(\App\Modules\ServiceBooking\Services\TechnicianAssignmentService::class)->assign($busy, $t2, $p->user);

        $page = $this->actingAs($p->user)->get('/provider/bookings')->assertOk();
        $page->assertSee('Who will do this job?')->assertSee('already has another job');

        $this->actingAs($p->user)->post("/provider/bookings/{$b->id}/technician", ['technician_id' => $t1->id])->assertSessionHas('success');
        $this->assertSame($t1->id, (int) $b->refresh()->technician_id);
        $this->actingAs($p->user)->get('/provider/bookings')->assertSee('Technician:')->assertSee('Change technician');

        // the busy technician is refused with the reason, and a stranger's technician is not found
        $this->actingAs($p->user)->post("/provider/bookings/{$b->id}/technician", ['technician_id' => $t2->id, 'reason' => 'Swap'])->assertSessionHas('error');
        $other = $this->technician($this->provider());
        $this->actingAs($p->user)->post("/provider/bookings/{$b->id}/technician", ['technician_id' => $other->id])->assertNotFound();
        $this->assertSame($t1->id, (int) $b->refresh()->technician_id);
    }
}
