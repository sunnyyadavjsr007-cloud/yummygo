<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceMarketplaceTechnicianTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/api/v1/provider';
    private const T = '/api/v1/technician';

    private function offering(): ServiceOffering
    {
        static $n = 0;
        $n++;
        $c = ServiceCategory::create(['name' => "TC $n", 'slug' => "tc-$n", 'is_active' => true]);

        return ServiceOffering::create(['service_category_id' => $c->id, 'name' => "TSvc $n", 'slug' => "tsvc-$n", 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published']);
    }

    /** @return array{0: User, 1: ServiceProvider} */
    private function provider(string $email = 'owner@example.test'): array
    {
        $u = User::factory()->create(['email' => $email]);
        $p = app(ProviderOnboardingService::class)->register($u, [
            'provider_type' => 'individual', 'display_name' => 'Owner ' . $email, 'phone' => '+919000000001', 'email' => $email, 'city' => 'Pune', 'experience_years' => 4,
        ]);

        return [$u, $p];
    }

    private function list(ServiceProvider $p, ServiceOffering $s): void
    {
        ServiceProviderService::create(['provider_id' => $p->id, 'service_id' => $s->id, 'provider_price' => 500, 'approval_status' => 'approved', 'is_active' => true]);
    }

    public function test_the_endpoints_need_a_signed_in_user(): void
    {
        $this->getJson(self::T . '/me')->assertUnauthorized();
        $this->getJson(self::P . '/technicians')->assertUnauthorized();
        $this->postJson(self::P . '/technicians')->assertUnauthorized();
    }

    public function test_a_provider_adds_a_technician_from_an_existing_account_with_skills(): void
    {
        [$owner, $p] = $this->provider();
        $svc = $this->offering();
        $this->list($p, $svc);
        $person = User::factory()->create(['email' => 'tech@example.test', 'name' => 'Imran Tech']);

        Sanctum::actingAs($owner);
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test', 'experience_years' => 3, 'service_ids' => [$svc->id]])
            ->assertCreated()->assertJsonPath('data.name', 'Imran Tech')->assertJsonPath('data.services.0.id', $svc->id)->assertJsonPath('data.status', 'active');

        $this->assertTrue($person->fresh()->hasRole('service_technician'));
        $this->assertCount(1, $this->getJson(self::P . '/technicians')->json('data'));
    }

    public function test_a_technician_can_only_be_given_services_the_business_offers(): void
    {
        [$owner, $p] = $this->provider();
        $mine = $this->offering();
        $other = $this->offering();
        $this->list($p, $mine);
        User::factory()->create(['email' => 'tech@example.test']);

        Sanctum::actingAs($owner);
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test', 'service_ids' => [$other->id]])
            ->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');
        $this->assertSame(0, ServiceTechnician::count(), 'a failed add must not leave a half-created technician');
    }

    public function test_one_person_cannot_be_a_technician_twice_or_for_two_businesses(): void
    {
        [$ownerA, $a] = $this->provider('a@example.test');
        [$ownerB] = $this->provider('b@example.test');
        User::factory()->create(['email' => 'tech@example.test']);

        Sanctum::actingAs($ownerA);
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->assertCreated();
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->assertStatus(422);

        Sanctum::actingAs($ownerB);
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->assertStatus(422);
        $this->postJson(self::P . '/technicians', ['identifier' => 'nobody@example.test'])->assertStatus(422);
        $this->assertSame(1, $a->technicians()->count());
    }

    public function test_an_individual_provider_can_add_themselves_and_gets_their_listed_services(): void
    {
        [$owner, $p] = $this->provider();
        $svc = $this->offering();
        $this->list($p, $svc);

        Sanctum::actingAs($owner);
        $this->postJson(self::P . '/technicians/self')->assertCreated()->assertJsonPath('data.services.0.id', $svc->id);
        $this->postJson(self::P . '/technicians/self')->assertCreated();   // repeating is harmless
        $this->assertSame(1, $p->technicians()->count());
        $this->getJson(self::T . '/me')->assertOk()->assertJsonPath('data.provider.id', $p->id);
    }

    public function test_providers_cannot_see_or_change_another_businesss_technicians(): void
    {
        [$ownerA, $a] = $this->provider('a@example.test');
        [$ownerB] = $this->provider('b@example.test');
        User::factory()->create(['email' => 'tech@example.test']);
        Sanctum::actingAs($ownerA);
        $id = $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->json('data.id');

        Sanctum::actingAs($ownerB);
        $this->assertCount(0, $this->getJson(self::P . '/technicians')->json('data'));
        $this->putJson(self::P . "/technicians/$id", ['name' => 'Hacked'])->assertNotFound();
        $this->putJson(self::P . "/technicians/$id/availability", ['windows' => []])->assertNotFound();
        $this->assertNotSame('Hacked', ServiceTechnician::find($id)->name);
    }

    public function test_weekly_hours_are_validated_and_replaced(): void
    {
        [$owner] = $this->provider();
        User::factory()->create(['email' => 'tech@example.test']);
        Sanctum::actingAs($owner);
        $id = $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->json('data.id');

        $this->putJson(self::P . "/technicians/$id/availability", ['windows' => [['weekday' => 1, 'start_time' => '18:00', 'end_time' => '09:00']]])->assertStatus(422);
        $this->putJson(self::P . "/technicians/$id/availability", ['windows' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'], ['weekday' => 1, 'start_time' => '12:00', 'end_time' => '15:00'],
        ]])->assertStatus(422);

        $this->putJson(self::P . "/technicians/$id/availability", ['windows' => [['weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00']]])->assertOk();
        $this->putJson(self::P . "/technicians/$id/availability", ['windows' => [['weekday' => 2, 'start_time' => '10:00', 'end_time' => '14:00']]])
            ->assertOk()->assertJsonCount(1, 'data.availability')->assertJsonPath('data.availability.0.weekday', 2);
    }

    public function test_the_technician_sees_their_profile_and_an_inactive_one_is_locked_out(): void
    {
        [$owner, $p] = $this->provider();
        $person = User::factory()->create(['email' => 'tech@example.test']);
        Sanctum::actingAs($owner);
        $id = $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->json('data.id');

        Sanctum::actingAs($person);
        $this->getJson(self::T . '/me')->assertOk()->assertJsonPath('data.id', $id);

        Sanctum::actingAs($owner);
        $this->putJson(self::P . "/technicians/$id", ['status' => 'inactive'])->assertOk();
        Sanctum::actingAs($person);
        $this->getJson(self::T . '/me')->assertStatus(403)->assertJsonPath('code', 'TECHNICIAN_INACTIVE');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::T . '/me')->assertNotFound()->assertJsonPath('code', 'NO_TECHNICIAN');
    }

    public function test_a_dispatcher_cannot_manage_technicians_but_a_manager_can(): void
    {
        [$owner, $p] = $this->provider();
        $dispatcher = User::factory()->create(['email' => 'disp@example.test']);
        $manager = User::factory()->create(['email' => 'mgr@example.test']);
        $p->staff()->create(['user_id' => $dispatcher->id, 'staff_role' => 'dispatcher', 'status' => 'active']);
        $p->staff()->create(['user_id' => $manager->id, 'staff_role' => 'manager', 'status' => 'active']);
        User::factory()->create(['email' => 'tech@example.test']);

        Sanctum::actingAs($dispatcher);
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->assertStatus(403);
        Sanctum::actingAs($manager);
        $this->postJson(self::P . '/technicians', ['identifier' => 'tech@example.test'])->assertCreated();
        $this->postJson(self::P . '/technicians/self')->assertStatus(403);   // only the owner is the working provider
    }
}
