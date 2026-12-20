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
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Notifications\NotificationFeed;
use App\Modules\ServiceBooking\Notifications\OutboxProcessor;
use App\Modules\ServiceBooking\Notifications\PushSender;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\TechnicianAssignmentService;
use App\Modules\ServiceBooking\Services\TechnicianJobService;
use App\Modules\ServiceBooking\Services\TechnicianService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A push sender that records what it was asked to send instead of calling Firebase. */
class RecordingPush implements PushSender
{
    public array $sent = [];
    public bool $fail = false;

    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        if ($this->fail) {
            throw new \RuntimeException('push service down');
        }
        $this->sent[] = compact('token', 'title', 'body', 'data');

        return true;
    }
}

class ServiceMarketplaceNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/service';

    private ServiceOffering $svc;
    private RecordingPush $push;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));
        $this->push = new RecordingPush();
        $this->app->instance(PushSender::class, $this->push);
        $c = ServiceCategory::create(['name' => 'Notif', 'slug' => 'notif', 'is_active' => true]);
        $this->svc = ServiceOffering::create([
            'service_category_id' => $c->id, 'name' => 'AC service', 'slug' => 'notif-ac', 'booking_type' => 'fixed',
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
        $u = User::factory()->create(['fcm_token' => 'token-provider-' . $this->seq]);
        $p = app(ProviderOnboardingService::class)->register($u, ['provider_type' => 'individual', 'display_name' => 'Pro ' . $this->seq]);
        $p->forceFill(['status' => ProviderStatus::Approved, 'max_concurrent_jobs' => 9])->save();
        foreach (range(0, 6) as $d) {
            $p->availability()->create(['weekday' => $d, 'start_time' => '08:00:00', 'end_time' => '20:00:00', 'is_available' => true]);
        }
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $this->svc->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);

        return $p->refresh();
    }

    private function customer(?string $token = 'token-customer'): array
    {
        $u = User::factory()->create(['fcm_token' => $token]);
        $a = Address::create(['user_id' => $u->id, 'name' => 'Home', 'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'phone' => '9876543210']);

        return [$u, $a];
    }

    private function deliver(): int
    {
        return app(OutboxProcessor::class)->process(500);
    }

    private function titles(User $u): array
    {
        return ServiceNotification::where('user_id', $u->id)->orderBy('id')->pluck('title')->all();
    }

    public function test_the_whole_journey_tells_each_person_what_they_need_to_hear(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        $this->deliver();

        $this->assertContains('Booking confirmed', $this->titles($u));
        $this->assertSame(['New job request'], $this->titles($p->user), 'the provider is asked to respond');

        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->firstOrFail(), $p->user);
        $techUser = User::factory()->create(['fcm_token' => 'token-tech']);
        $tech = app(TechnicianService::class)->add($p, $techUser->email, ['service_ids' => [$this->svc->id]]);
        app(TechnicianAssignmentService::class)->assign($b->refresh(), $tech, $p->user);
        $this->deliver();

        $this->assertContains('Professional confirmed', $this->titles($u));
        $this->assertContains('Technician assigned', $this->titles($u));
        $this->assertSame(['New job assigned'], $this->titles($techUser));

        Carbon::setTestNow(Carbon::parse('2026-12-03 08:30:00'));
        $jobs = app(TechnicianJobService::class);
        $jobs->onTheWay($b->refresh(), $tech, $techUser);
        $jobs->arrived($b->refresh(), $tech, $techUser);
        $this->deliver();

        $onTheWay = ServiceNotification::where('user_id', $u->id)->where('type', 'booking.on_the_way')->firstOrFail();
        $this->assertStringContainsString('arrival code', $onTheWay->body);
        $code = \Illuminate\Support\Facades\Crypt::decryptString(DB::table('service_booking_arrival_codes')->value('code_encrypted'));
        $this->assertStringNotContainsString($code, json_encode(ServiceNotification::all()->toArray()), 'the arrival code is never put in a message');
        $this->assertStringNotContainsString($code, json_encode($this->push->sent));
        $this->assertContains('Your technician has arrived', $this->titles($u));
    }

    public function test_cancelling_tells_the_right_side_and_rescheduling_tells_the_provider(): void
    {
        $p = $this->provider();
        [$u, $a] = $this->customer();
        $b = app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        app(DispatchService::class)->accept(DispatchOffer::where('booking_id', $b->id)->firstOrFail(), $p->user);
        $this->deliver();

        app(BookingService::class)->reschedule($b->refresh(), Carbon::parse('2026-12-04 11:00:00'), 'customer', $u->id);
        $this->deliver();
        $this->assertContains('Booking rescheduled', $this->titles($p->user));

        app(BookingService::class)->cancel($b->refresh(), 'customer', $u->id, 'plans changed');
        $this->deliver();
        $this->assertContains('Booking cancelled', $this->titles($p->user), 'the provider hears the customer cancelled');
        $this->assertNotContains('Your booking was cancelled', $this->titles($u), 'the customer who cancelled is not told they were cancelled on');

        // the other way round: an admin cancels, the customer is told
        [$u2, $a2] = $this->customer('t2');
        $b2 = app(BookingService::class)->create($u2, ['service_id' => $this->svc->id, 'address_id' => $a2->id, 'scheduled_at' => '2026-12-05 10:00:00', 'payment_method' => 'cod']);
        app(BookingService::class)->cancel($b2, 'admin', 1, 'Provider unavailable');
        $this->deliver();
        $this->assertContains('Your booking was cancelled', $this->titles($u2));
    }

    public function test_push_goes_only_to_registered_phones_and_a_push_failure_never_loses_the_message(): void
    {
        $this->provider();
        [$withPhone, $a] = $this->customer('token-A');
        [$noPhone, $a2] = $this->customer(null);
        app(BookingService::class)->create($withPhone, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        app(BookingService::class)->create($noPhone, ['service_id' => $this->svc->id, 'address_id' => $a2->id, 'scheduled_at' => '2026-12-04 10:00:00', 'payment_method' => 'cod']);
        $this->deliver();

        $this->assertCount(1, array_filter($this->push->sent, fn ($s) => $s['token'] === 'token-A' && $s['title'] === 'Booking confirmed'));
        $this->assertNotNull(ServiceNotification::where('user_id', $withPhone->id)->first()->pushed_at);
        $this->assertNull(ServiceNotification::where('user_id', $noPhone->id)->first()->pushed_at, 'no phone: kept in the app only');
        $this->assertNotEmpty($this->titles($noPhone));

        // the push service is down: the message is still saved, and the event is not retried forever
        $this->push->fail = true;
        [$u3, $a3] = $this->customer('token-C');
        app(BookingService::class)->create($u3, ['service_id' => $this->svc->id, 'address_id' => $a3->id, 'scheduled_at' => '2026-12-05 10:00:00', 'payment_method' => 'cod']);
        $this->deliver();
        $n = ServiceNotification::where('user_id', $u3->id)->firstOrFail();
        $this->assertNull($n->pushed_at);
        $this->assertSame(0, DB::table('service_outbox_events')->where('status', 'pending')->count());
    }

    public function test_an_event_is_delivered_once_even_if_the_processor_runs_again(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        $first = $this->deliver();
        $count = ServiceNotification::count();
        $this->assertGreaterThan(0, $first);

        $this->assertSame(0, $this->deliver());
        // even if an event is put back to pending, the same person is not told twice
        DB::table('service_outbox_events')->update(['status' => 'pending']);
        $this->deliver();
        $this->assertSame($count, ServiceNotification::count());
    }

    public function test_a_failing_delivery_is_retried_later_then_parked(): void
    {
        $this->provider();
        [$u, $a] = $this->customer();
        app(BookingService::class)->create($u, ['service_id' => $this->svc->id, 'address_id' => $a->id, 'scheduled_at' => '2026-12-03 10:00:00', 'payment_method' => 'cod']);
        $this->app->instance(NotificationFeed::class, new class(new RecordingPush()) extends NotificationFeed {
            public function notify(int $userId, string $type, string $title, ?string $body = null, array $data = [], ?int $bookingId = null, ?string $dedupeKey = null): ?ServiceNotification
            {
                throw new \RuntimeException('database hiccup');
            }
        });

        $processor = app(OutboxProcessor::class);
        $this->withoutExceptionHandling();
        try {
            $processor->process();
        } catch (\Throwable) {
        }
        $event = DB::table('service_outbox_events')->whereIn('status', ['pending', 'failed'])->where('attempts', '>', 0)->first();
        $this->assertNotNull($event, 'the failure was recorded against the event');
        $this->assertSame('pending', $event->status, 'and it will be tried again');
        $this->assertStringContainsString('hiccup', $event->last_error);
        $this->assertTrue(Carbon::parse($event->available_at)->isFuture(), 'not straight away');

        for ($i = 0; $i < 6; $i++) {
            Carbon::setTestNow(now()->addMinutes(30));
            try {
                $processor->process();
            } catch (\Throwable) {
            }
        }
        $this->assertGreaterThan(0, DB::table('service_outbox_events')->where('status', 'failed')->count(), 'after the limit it is parked for a human to see');
    }

    public function test_stuck_events_are_rescued_and_old_finished_ones_tidied(): void
    {
        DB::table('service_outbox_events')->insert(['uuid' => 'a', 'event_type' => 'X', 'payload' => '{}', 'status' => 'processing', 'attempts' => 0, 'available_at' => now(), 'created_at' => now(), 'updated_at' => now()->subMinutes(20)]);
        DB::table('service_outbox_events')->insert(['uuid' => 'b', 'event_type' => 'X', 'payload' => '{}', 'status' => 'done', 'attempts' => 0, 'available_at' => now(), 'processed_at' => now()->subDays(40), 'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40)]);

        (new \App\Modules\ServiceBooking\Console\NotificationTick())->handle();

        $this->assertSame(0, DB::table('service_outbox_events')->where('uuid', 'b')->count(), 'a month-old finished event is removed');
        $this->assertSame('done', DB::table('service_outbox_events')->where('uuid', 'a')->value('status'), 'the stuck one was rescued and then handled');
    }

    // ───────────── the API ─────────────

    public function test_a_person_reads_and_clears_only_their_own_notifications(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $feed = app(NotificationFeed::class);
        $feed->notify($me->id, 'x', 'First', 'body');
        $feed->notify($me->id, 'x', 'Second', null, ['k' => 'v']);
        $theirs = $feed->notify($other->id, 'x', 'Not mine');

        $this->getJson(self::API . '/notifications')->assertUnauthorized();
        Sanctum::actingAs($me);
        $this->getJson(self::API . '/notifications')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Second')->assertJsonPath('meta.unread', 2);
        $id = $this->getJson(self::API . '/notifications')->json('data.1.id');

        $this->postJson(self::API . "/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read', true);
        $this->getJson(self::API . '/notifications?unread=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.unread', 1);
        $this->postJson(self::API . "/notifications/{$theirs->id}/read")->assertNotFound();
        $this->assertNull($theirs->refresh()->read_at);

        $this->postJson(self::API . '/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 1);
        $this->getJson(self::API . '/notifications')->assertJsonPath('meta.unread', 0);
        $this->assertNull($theirs->refresh()->read_at, 'read-all never touches anyone else');
    }
}
