<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceNotification;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceReview;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Notifications\OutboxProcessor;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\BookingStateService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\TechnicianAssignmentService;
use App\Modules\ServiceBooking\Services\TechnicianService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceReviewsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/service';

    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Rev', 'slug' => 'rev', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'rev-ac', 'booking_type' => 'fixed',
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

    private function customer(string $name = 'Anita Kapoor'): array
    {
        $u = User::factory()->create(['name' => $name]);
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return [$u, $a];
    }

    /** A finished job for $u with $p (optionally done by a technician). */
    private function done(User $u, Address $a, ServiceProvider $p, string $at = '2026-12-03 10:00:00', ?ServiceTechnician $tech = null): Booking
    {
        $b = app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => 'cod']);
        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->where('provider_id', $p->id)->firstOrFail(), $p->user);
        if ($tech) {
            app(TechnicianAssignmentService::class)->assign($b->refresh(), $tech, $p->user);
        }
        $state = app(BookingStateService::class);
        $b->refresh();
        foreach ([BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation] as $s) {
            $state->transition($b, $s, 'technician');
        }

        return app(BookingCompletionService::class)->confirm($b->refresh(), 'customer', $u->id);
    }

    private function review(User $u, Booking $b, array $body)
    {
        Sanctum::actingAs($u);

        return $this->postJson(self::API . "/bookings/{$b->id}/review", $body);
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_the_customer_of_a_completed_booking_can_review_it_once_and_ratings_follow(): void
    {
        $p = $this->provider();
        $tech = app(TechnicianService::class)->add($p, User::factory()->create()->email, ['service_ids' => [$this->svc->id]]);
        [$u, $a] = $this->customer();
        $b = $this->done($u, $a, $p, '2026-12-03 10:00:00', $tech);

        Sanctum::actingAs($u);
        $this->getJson(self::API . "/bookings/{$b->id}")->assertJsonPath('data.can_review', true)->assertJsonPath('data.review', null);

        $this->review($u, $b, ['rating' => 5, 'technician_rating' => 4, 'comment' => 'Quick and tidy'])->assertCreated()->assertJsonPath('data.rating', 5)->assertJsonPath('data.by', 'Anita K.');
        $this->assertEquals(5.0, (float) $p->refresh()->rating_avg);
        $this->assertSame(1, $p->rating_count);
        $this->assertEquals(4.0, (float) $tech->refresh()->rating);
        $this->assertEquals(5.0, (float) \DB::table('service_catalog_items')->where('id', $this->svc->id)->value('rating'));
        $this->assertSame(1, (int) \DB::table('service_catalog_items')->where('id', $this->svc->id)->value('reviews_count'));

        $this->review($u, $b, ['rating' => 1])->assertStatus(422)->assertJsonPath('code', 'ALREADY_REVIEWED');
        $this->getJson(self::API . "/bookings/{$b->id}")->assertJsonPath('data.can_review', false)->assertJsonPath('data.review.rating', 5)->assertJsonPath('data.review.comment', 'Quick and tidy');

        // a second customer, a lower rating: the average moves
        [$u2, $a2] = $this->customer('Ravi Menon');
        $b2 = $this->done($u2, $a2, $p, '2026-12-04 10:00:00');
        $this->review($u2, $b2, ['rating' => 2])->assertCreated();
        $this->assertEquals(3.5, (float) $p->refresh()->rating_avg);
        $this->assertSame(2, $p->rating_count);
    }

    public function test_a_booking_can_only_be_reviewed_by_its_customer_after_completion_and_in_time(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $open = app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        $this->review($u, $open, ['rating' => 5])->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE');   // not done yet

        $b = $this->done(...$this->customer(), p: $p);
        $stranger = User::factory()->create();
        $this->review($stranger, $b, ['rating' => 5])->assertNotFound();

        [$owner, $oa] = $this->customer();
        $mine = $this->done($owner, $oa, $p, '2026-12-05 10:00:00');
        foreach ([0, 6, 'x'] as $bad) {
            $this->review($owner, $mine, ['rating' => $bad])->assertStatus(422);
        }
        $this->review($owner, $mine, ['rating' => 4, 'technician_rating' => 9])->assertStatus(422);

        Carbon::setTestNow(now()->addDays(15));
        $this->review($owner, $mine, ['rating' => 4])->assertStatus(409);
        Sanctum::actingAs($owner);
        $this->getJson(self::API . "/bookings/{$mine->id}")->assertJsonPath('data.can_review', false);
        $this->assertSame(0, ServiceReview::count());
    }

    public function test_anyone_can_read_published_reviews_with_a_masked_name_and_hidden_ones_are_left_out(): void
    {
        $p = $this->provider();
        $stars = [5, 5, 4, 1];
        foreach ($stars as $i => $s) {
            [$u, $a] = $this->customer($i === 0 ? 'Anita Kapoor' : "Customer{$i} Person");
            $this->review($u, $this->done($u, $a, $p, '2026-12-0' . (3 + $i) . ' 10:00:00'), ['rating' => $s, 'comment' => "comment $i"])->assertCreated();
        }
        \Illuminate\Support\Facades\Auth::forgetGuards();

        $res = $this->getJson(self::API . "/providers/{$p->id}/reviews")->assertOk()
            ->assertJsonPath('meta.count', 4)->assertJsonPath('meta.average', 3.75)->assertJsonPath('meta.distribution.5', 2)->assertJsonPath('meta.distribution.1', 1);
        $this->assertContains('Anita K.', collect($res->json('data'))->pluck('by')->all());
        $this->assertStringNotContainsString('@', $res->getContent(), 'no emails or contact details');
        $this->getJson(self::API . "/catalog/{$this->svc->id}/reviews")->assertOk()->assertJsonPath('meta.count', 4);

        // an admin hides the 1-star one: it disappears and the average is recomputed
        $bad = ServiceReview::where('rating', 1)->firstOrFail();
        $this->actingAs($this->admin())->post("/admin/service-panel/market/reviews/{$bad->id}/moderate", ['status' => 'hidden', 'note' => ''])->assertSessionHas('error');
        $this->actingAs($this->admin())->post("/admin/service-panel/market/reviews/{$bad->id}/moderate", ['status' => 'hidden', 'note' => 'Abusive language'])->assertSessionHas('success');
        $this->getJson(self::API . "/providers/{$p->id}/reviews")->assertJsonPath('meta.count', 3)->assertJsonPath('meta.average', 4.67);
        $this->assertEquals(4.67, (float) $p->refresh()->rating_avg);
        $this->assertSame(3, $p->rating_count);

        $this->actingAs($this->admin())->post("/admin/service-panel/market/reviews/{$bad->id}/moderate", ['status' => 'published'])->assertSessionHas('success');
        $this->assertSame(4, $p->refresh()->rating_count);
        $this->actingAs($this->admin())->get('/admin/service-panel/market/reviews')->assertOk()->assertSee('comment 0');
        $this->actingAs($this->admin())->get('/admin/service-panel/market/reviews?low=1')->assertOk();
        $this->actingAs($this->admin())->get('/admin/service-panel/market/reviews?status=hidden&rating=1&q=zzz')->assertOk();
        $this->actingAs($this->admin())->get("/admin/service-panel/market/reviews/{$bad->id}")->assertOk()->assertSee('Moderation');
        $this->actingAs(User::factory()->create())->get('/admin/service-panel/market/reviews')->assertRedirect();
    }

    public function test_a_provider_sees_their_reviews_and_replies_but_not_to_someone_elses(): void
    {
        $p = $this->provider();
        $other = $this->provider();
        [$u, $a] = $this->customer();
        $this->review($u, $this->done($u, $a, $p), ['rating' => 3, 'comment' => 'Late arrival']);
        $review = ServiceReview::firstOrFail();

        Sanctum::actingAs($p->user);
        $this->getJson('/api/v1/provider/reviews')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.average', 3);
        $this->postJson("/api/v1/provider/reviews/{$review->id}/reply", ['reply' => 'Sorry about that, traffic.'])->assertOk()->assertJsonPath('data.reply', 'Sorry about that, traffic.');
        $this->postJson("/api/v1/provider/reviews/{$review->id}/reply", ['reply' => ''])->assertStatus(422);

        Sanctum::actingAs($other->user);
        $this->postJson("/api/v1/provider/reviews/{$review->id}/reply", ['reply' => 'Hijack'])->assertNotFound();
        $this->getJson('/api/v1/provider/reviews')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame('Sorry about that, traffic.', $review->refresh()->provider_reply);

        // the customer sees the reply on their booking
        Sanctum::actingAs($u);
        $this->getJson(self::API . "/bookings/{$review->booking_id}")->assertJsonPath('data.review.reply', 'Sorry about that, traffic.');

        // the portal page
        $this->actingAs($p->user)->get('/provider/reviews')->assertOk()->assertSee('Late arrival')->assertSee('Update reply');
        $this->actingAs($p->user)->post("/provider/reviews/{$review->id}/reply", ['reply' => 'Updated reply'])->assertSessionHas('success');
        $this->assertSame('Updated reply', $review->refresh()->provider_reply);
        $this->actingAs($other->user)->post("/provider/reviews/{$review->id}/reply", ['reply' => 'x y'])->assertNotFound();
    }

    public function test_providers_show_their_real_rating_and_are_told_about_a_new_review(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $this->review($u, $this->done($u, $a, $p), ['rating' => 4]);

        $card = collect($this->getJson(self::API . "/catalog/{$this->svc->id}/providers")->json('data'))->firstWhere('id', $p->id);
        $this->assertEquals(4.0, $card['rating']);
        $this->assertSame(1, $card['rating_count']);

        app(OutboxProcessor::class)->process(500);
        $this->assertSame(1, ServiceNotification::where('user_id', $p->user_id)->where('type', 'review.new')->count());
        $this->assertSame('New 4-star review', ServiceNotification::where('type', 'review.new')->value('title'));
    }
}
