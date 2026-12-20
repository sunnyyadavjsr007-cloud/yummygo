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
use App\Modules\ServiceBooking\Models\ServiceReview;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\TechnicianAssignmentService;
use App\Modules\ServiceBooking\Services\TechnicianService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Who can reach what. Two kinds of check: (1) every route that needs a sign-in refuses an anonymous caller (and none
 * of them crashes), and (2) a signed-in stranger can never read or change somebody else's booking, provider or job.
 */
class ServiceMarketplaceSecurityTest extends TestCase
{
    use RefreshDatabase;

    private ServiceOffering $svc;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $c = ServiceCategory::create(['name' => 'Sec', 'slug' => 'sec', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'sec-ac', 'booking_type' => 'fixed',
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

    /** Every API route of the marketplace, with the placeholders filled in. @return list<array{0:string,1:string,2:bool}> method, uri, needsSignIn */
    private function apiRoutes(array $ids): array
    {
        $out = [];
        foreach (Route::getRoutes() as $r) {
            $uri = $r->uri();
            if (! preg_match('#^api/v1/(service|provider|technician)(/|$)#', $uri)) {
                continue;
            }
            $method = collect($r->methods())->first(fn ($m) => ! in_array($m, ['HEAD', 'OPTIONS']));
            $needsAuth = collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth'));
            $filled = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) ($ids[$m[1]] ?? 1), $uri);
            $out[] = [$method, '/' . $filled, $needsAuth];
        }

        return $out;
    }

    public function test_every_route_that_needs_a_sign_in_refuses_a_stranger_and_none_crashes(): void
    {
        $routes = $this->apiRoutes([]);
        $this->assertGreaterThan(80, count($routes), 'the sweep really covers the marketplace API');

        $guarded = 0;
        foreach ($routes as [$method, $uri, $needsAuth]) {
            $res = $this->json($method, $uri);
            $this->assertLessThan(500, $res->getStatusCode(), "$method $uri crashed for an anonymous caller");
            if ($needsAuth) {
                $this->assertSame(401, $res->getStatusCode(), "$method $uri should need a sign-in");
                $guarded++;
            }
        }
        $this->assertGreaterThan(60, $guarded);
    }

    public function test_a_webhook_without_a_valid_signature_is_refused_whatever_it_claims(): void
    {
        $this->postJson('/api/v1/service/webhooks/razorpay', ['event' => 'payment.captured'])->assertStatus(400);
        $this->postJson('/api/v1/service/webhooks/test', ['type' => 'payment.paid', 'order_id' => 'x'], ['X-Test-Signature' => 'forged'])->assertStatus(400);
        $this->postJson('/api/v1/service/webhooks/nope', [])->assertNotFound();
        $this->assertNotSame(200, $this->getJson('/api/v1/service/webhooks/razorpay')->getStatusCode(), 'a webhook is only ever a POST');
    }

    public function test_a_signed_in_stranger_can_never_touch_someone_elses_booking_provider_or_job(): void
    {
        $p = $this->provider();
        $techUser = User::factory()->create();
        $tech = app(TechnicianService::class)->add($p, $techUser->email, ['service_ids' => [$this->svc->id]]);
        [$owner, $a] = $this->customer();
        $b = app(BookingService::class)->create($owner, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        $offer = DispatchOffer::where('booking_id', $b->id)->firstOrFail();
        app(DispatchService::class)->accept($offer, $p->user);
        app(TechnicianAssignmentService::class)->assign($b->refresh(), $tech, $p->user);
        DB::table('service_booking_evidence')->insert(['booking_id' => $b->id, 'technician_id' => $tech->id, 'type' => 'after', 'file_path' => 'x.jpg', 'created_at' => now(), 'updated_at' => now()]);
        $evidence = (int) DB::table('service_booking_evidence')->value('id');
        $review = ServiceReview::create(['booking_id' => $b->id, 'user_id' => $owner->id, 'provider_id' => $p->id, 'service_id' => $this->svc->id, 'rating' => 3]);

        $ids = ['id' => $b->id, 'evidenceId' => $evidence];
        // the strangers: a customer with no connection, another provider, another technician
        $otherCustomer = User::factory()->create();
        $otherProvider = $this->provider();
        $otherTechUser = User::factory()->create();
        app(TechnicianService::class)->add($otherProvider, $otherTechUser->email, ['service_ids' => [$this->svc->id]]);

        $customerRoutes = [['GET', "bookings/{$b->id}"], ['GET', "bookings/{$b->id}/tracking"], ['GET', "bookings/{$b->id}/availability?date=2026-12-04"], ['POST', "bookings/{$b->id}/cancel"], ['POST', "bookings/{$b->id}/reschedule"],
            ['POST', "bookings/{$b->id}/pay"], ['POST', "bookings/{$b->id}/payment/verify"], ['POST', "bookings/{$b->id}/confirm-completion"], ['POST', "bookings/{$b->id}/dispute"],
            ['POST', "bookings/{$b->id}/report-no-show"], ['POST', "bookings/{$b->id}/review"], ['GET', "bookings/{$b->id}/evidence/{$evidence}"]];
        $providerRoutes = [['GET', "bookings/{$b->id}"], ['POST', "bookings/{$b->id}/accept"], ['POST', "bookings/{$b->id}/request-reassignment"], ['GET', "bookings/{$b->id}/technician-options"],
            ['POST', "bookings/{$b->id}/technician"], ['PUT', "technicians/{$tech->id}"], ['PUT', "technicians/{$tech->id}/availability"], ['POST', "booking-offers/{$offer->id}/accept"],
            ['POST', "booking-offers/{$offer->id}/reject"], ['POST', "reviews/{$review->id}/reply"]];
        $technicianRoutes = [['GET', "jobs/{$b->id}"], ['POST', "jobs/{$b->id}/on-the-way"], ['POST', "jobs/{$b->id}/arrived"], ['POST', "jobs/{$b->id}/start"], ['POST', "jobs/{$b->id}/complete"],
            ['POST', "jobs/{$b->id}/no-show"], ['POST', "jobs/{$b->id}/evidence"], ['POST', "jobs/{$b->id}/location"], ['GET', "jobs/{$b->id}/evidence/{$evidence}"]];

        $body = ['technician_id' => $tech->id, 'reason' => 'x y z', 'summary' => 'done', 'code' => '1234', 'lat' => 1, 'lng' => 1, 'rating' => 5, 'order_id' => 'o', 'scheduled_at' => '2026-12-05 10:00:00', 'reply' => 'hi there', 'name' => 'Hacked', 'windows' => []];
        $strangers = ['another customer' => $otherCustomer, 'another provider' => $otherProvider->user, 'another technician' => $otherTechUser];

        foreach ($strangers as $who => $user) {
            Sanctum::actingAs($user);
            foreach ($customerRoutes as [$m, $path]) {
                $this->assertContains($this->json($m, "/api/v1/service/$path", $body)->getStatusCode(), [403, 404, 429], "$who must not reach customer route $m $path");
            }
            foreach ($providerRoutes as [$m, $path]) {
                $this->assertContains($this->json($m, "/api/v1/provider/$path", $body)->getStatusCode(), [403, 404, 429], "$who must not reach provider route $m $path");
            }
            foreach ($technicianRoutes as [$m, $path]) {
                $this->assertContains($this->json($m, "/api/v1/technician/$path", $body)->getStatusCode(), [403, 404, 429], "$who must not reach technician route $m $path");
            }
        }

        // nothing was changed by any of that
        $b->refresh();
        $this->assertSame(BookingStatus::Accepted, $b->status);
        $this->assertSame($tech->id, (int) $b->technician_id);
        $this->assertNull($review->refresh()->provider_reply);
        $this->assertNotSame('Hacked', $tech->refresh()->name);
    }

    public function test_the_admin_area_is_closed_to_everyone_who_is_not_an_admin(): void
    {
        $p = $this->provider();
        [$customer] = $this->customer();
        $techUser = User::factory()->create();
        app(TechnicianService::class)->add($p, $techUser->email, ['service_ids' => [$this->svc->id]]);
        $adminRoutes = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'admin/service-panel/market') && in_array('GET', $r->methods(), true));
        $this->assertGreaterThan(10, $adminRoutes->count());

        foreach ([$customer, $p->user, $techUser] as $user) {
            foreach ($adminRoutes as $r) {
                $uri = '/' . preg_replace('/\{\w+\??\}/', '1', $r->uri());
                $res = $this->actingAs($user)->get($uri);
                $this->assertNotSame(200, $res->getStatusCode(), "{$user->email} reached $uri");
                $this->assertLessThan(500, $res->getStatusCode(), "$uri crashed for a non-admin");
            }
        }
        foreach ($adminRoutes as $r) {
            $uri = '/' . preg_replace('/\{\w+\??\}/', '1', $r->uri());
            $this->assertNotSame(200, $this->get($uri)->getStatusCode(), "an anonymous visitor reached $uri");
        }
    }

    // ───────────── speed: list pages must not run a query per row ─────────────

    private function queries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    /** Makes $n more bookings for $customer, each accepted by $p. */
    private function more(User $customer, Address $a, ServiceProvider $p, ServiceTechnician $tech, int $n, int &$day): void
    {
        for ($i = 0; $i < $n; $i++) {
            $day++;
            $at = Carbon::parse('2026-12-02 10:00:00')->addDays($day)->setTime(8 + ($day % 8), 0)->toDateTimeString();
            $b = app(BookingService::class)->create($customer, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => $at, 'payment_method' => 'cod']);
            app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->firstOrFail(), $p->user);
            app(TechnicianAssignmentService::class)->assign($b->refresh(), $tech, $p->user);
        }
    }

    public function test_list_pages_cost_the_same_number_of_queries_for_3_rows_or_15(): void
    {
        $p = $this->provider();
        $techUser = User::factory()->create();
        $tech = app(TechnicianService::class)->add($p, $techUser->email, ['service_ids' => [$this->svc->id]]);
        [$customer, $a] = $this->customer();
        $day = 0;
        $this->more($customer, $a, $p, $tech, 3, $day);

        $admin = User::factory()->create();
        \Spatie\Permission\Models\Role::findOrCreate('super_admin', 'web');
        $admin->assignRole('super_admin');
        \Illuminate\Support\Facades\Cache::flush();

        $pages = [
            'customer bookings' => fn () => Sanctum::actingAs($customer) && $this->getJson('/api/v1/service/bookings?scope=all')->assertOk(),
            'provider bookings' => fn () => Sanctum::actingAs($p->user) && $this->getJson('/api/v1/provider/bookings')->assertOk(),
            'technician jobs' => fn () => Sanctum::actingAs($techUser) && $this->getJson('/api/v1/technician/jobs')->assertOk(),
            'notifications' => fn () => Sanctum::actingAs($customer) && $this->getJson('/api/v1/service/notifications')->assertOk(),
            'admin bookings' => fn () => $this->actingAs($admin)->get('/admin/service-panel/market/bookings')->assertOk(),
            'provider portal bookings' => fn () => $this->actingAs($p->user)->get('/provider/bookings')->assertOk(),
        ];

        $few = [];
        foreach ($pages as $name => $call) {
            $call(); // warm anything cached
            $few[$name] = $this->queries($call);
        }
        $this->more($customer, $a, $p, $tech, 12, $day);
        app(\App\Modules\ServiceBooking\Notifications\OutboxProcessor::class)->process(1000);

        foreach ($pages as $name => $call) {
            $many = $this->queries($call);
            $this->assertLessThanOrEqual($few[$name] + 4, $many, "$name runs a query per row: {$few[$name]} queries for 3 bookings, $many for 15");
        }
    }
}
