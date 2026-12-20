<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceCity;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceMarketplaceProviderApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/provider';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function as(?User $u = null): User
    {
        $u ??= User::factory()->create();
        Sanctum::actingAs($u);

        return $u;
    }

    private function registerBody(array $over = []): array
    {
        return $over + [
            'provider_type' => 'individual', 'display_name' => 'Ravi Kumar', 'phone' => '+919876543210', 'email' => 'ravi@example.com',
            'address_line' => '12 MG Road', 'city' => 'Pune', 'postal_code' => '411001',
        ];
    }

    private function onboard(User $u, string $type = 'individual'): void
    {
        $this->as($u);
        $this->postJson(self::BASE . '/register', $this->registerBody(['provider_type' => $type] + ($type === 'business' ? ['legal_name' => 'Acme Pvt Ltd'] : [])))->assertCreated();
    }

    private function file(string $name = 'id.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 40, 'application/pdf');
    }

    private function offering(array $over = []): ServiceOffering
    {
        static $n = 0;
        $n++;
        $c = ServiceCategory::create(['name' => "PC $n", 'slug' => "pc-$n", 'is_active' => true]);

        return ServiceOffering::create($over + ['service_category_id' => $c->id, 'name' => "PSvc $n", 'slug' => "psvc-$n", 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published']);
    }

    public function test_every_provider_endpoint_needs_a_signed_in_user(): void
    {
        foreach (['get' => ['/profile', '/dashboard', '/services', '/availability', '/areas', '/staff', '/verification'], 'post' => ['/register', '/submit', '/documents']] as $method => $paths) {
            foreach ($paths as $p) {
                $this->{$method . 'Json'}(self::BASE . $p)->assertUnauthorized();
            }
        }
    }

    public function test_a_customer_without_a_provider_account_gets_a_clear_404(): void
    {
        $this->as();
        $this->getJson(self::BASE . '/profile')->assertNotFound()->assertJsonPath('code', 'NO_PROVIDER');
        $this->getJson(self::BASE . '/dashboard')->assertNotFound();
    }

    public function test_register_validates_and_creates_the_profile_once(): void
    {
        $u = $this->as();
        $this->postJson(self::BASE . '/register', [])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors(['provider_type', 'display_name']);
        $this->postJson(self::BASE . '/register', $this->registerBody(['provider_type' => 'business']))->assertStatus(422)->assertJsonValidationErrors('legal_name');
        $this->postJson(self::BASE . '/register', $this->registerBody(['provider_type' => 'business', 'legal_name' => 'Acme', 'pan_number' => 'bad']))->assertStatus(422)->assertJsonValidationErrors('pan_number');

        $this->postJson(self::BASE . '/register', $this->registerBody(['provider_type' => 'business', 'legal_name' => 'Acme Pvt Ltd', 'pan_number' => 'ABCDE1234F', 'gst_number' => '27ABCDE1234F1Z5']))
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.business.legal_name', 'Acme Pvt Ltd');
        $this->assertTrue($u->fresh()->hasRole('service_provider'));

        $this->postJson(self::BASE . '/register', $this->registerBody())->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');
    }

    public function test_full_onboarding_through_the_api_up_to_submission(): void
    {
        $u = $this->as();
        $this->postJson(self::BASE . '/register', $this->registerBody())->assertCreated();

        $this->getJson(self::BASE . '/dashboard')->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.can_receive_work', false);
        $this->postJson(self::BASE . '/submit')->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');

        $this->postJson(self::BASE . '/documents', ['document_type' => 'identity', 'file' => $this->file(), 'document_number' => '1234 5678 9012'])->assertCreated();
        $this->postJson(self::BASE . '/documents', ['document_type' => 'address_proof', 'file' => $this->file('a.pdf')])->assertCreated();
        $this->postJson(self::BASE . '/documents', ['document_type' => 'identity', 'file' => UploadedFile::fake()->create('x.exe', 10)])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->postJson(self::BASE . '/documents', ['document_type' => 'identity', 'file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')])->assertStatus(422);
        $this->postJson(self::BASE . '/documents', ['document_type' => 'nonsense', 'file' => $this->file()])->assertStatus(422);

        $this->putJson(self::BASE . '/bank', ['account_holder' => 'Ravi', 'account_number' => '12', 'ifsc' => 'BAD'])->assertStatus(422)->assertJsonValidationErrors(['account_number', 'ifsc']);
        $bank = $this->putJson(self::BASE . '/bank', ['account_holder' => 'Ravi Kumar', 'account_number' => '1234 5678 9012', 'ifsc' => 'hdfc0001234'])->assertOk();
        $this->assertSame('XXXXXXXX9012', $bank->json('data.bank.account_number'), 'the full account number is never returned');

        $ver = $this->getJson(self::BASE . '/verification')->assertOk();
        $this->assertSame([], $ver->json('data.missing_to_submit'));
        $this->assertStringNotContainsString('1234 5678', json_encode($ver->json()), 'document numbers are masked in responses');

        $this->postJson(self::BASE . '/submit')->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->assertSame('submitted', ServiceProvider::where('user_id', $u->id)->first()->status->value);
        $this->postJson(self::BASE . '/submit')->assertStatus(422); // cannot submit twice
    }

    public function test_listings_flow_and_price_validation_over_the_api(): void
    {
        $u = $this->as();
        $this->postJson(self::BASE . '/register', $this->registerBody())->assertCreated();
        $svc = $this->offering(['min_price' => 300, 'max_price' => 900]);
        $draft = $this->offering(['publication_status' => 'draft']);

        $avail = $this->getJson(self::BASE . '/services/available')->assertOk()->json('data');
        $this->assertTrue(collect($avail)->contains('id', $svc->id));
        $this->assertFalse(collect($avail)->contains('id', $draft->id));

        $this->postJson(self::BASE . '/services', ['service_id' => $svc->id, 'provider_price' => 100])->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');
        $this->postJson(self::BASE . '/services', ['service_id' => $draft->id, 'provider_price' => 500])->assertStatus(422);
        $id = $this->postJson(self::BASE . '/services', ['service_id' => $svc->id, 'provider_price' => 450])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson(self::BASE . '/services', ['service_id' => $svc->id, 'provider_price' => 450])->assertStatus(422);

        $this->putJson(self::BASE . "/services/$id", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->putJson(self::BASE . "/services/$id", ['provider_price' => 5000])->assertStatus(422);
        $this->assertCount(1, $this->getJson(self::BASE . '/services')->json('data'));
        $this->deleteJson(self::BASE . "/services/$id")->assertOk();
        $this->assertCount(0, $this->getJson(self::BASE . '/services')->json('data'));
    }

    public function test_one_provider_cannot_see_or_change_another_providers_data(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->onboard($a);
        $svc = $this->offering();
        $this->as($a);
        $listingId = $this->postJson(self::BASE . '/services', ['service_id' => $svc->id, 'provider_price' => 500])->assertCreated()->json('data.id');
        $holidayId = $this->postJson(self::BASE . '/holidays', ['start_at' => '2026-12-25 00:00', 'end_at' => '2026-12-26 00:00'])->assertCreated()->json('data.id');

        $this->onboard($b);
        $this->as($b);
        $this->putJson(self::BASE . "/services/$listingId", ['is_active' => false])->assertNotFound();
        $this->deleteJson(self::BASE . "/services/$listingId")->assertNotFound();
        $this->deleteJson(self::BASE . "/holidays/$holidayId")->assertNotFound();
        $this->assertSame([], $this->getJson(self::BASE . '/services')->json('data'));
        $this->assertSame(1, DB::table('service_provider_services')->count(), "B's attempts changed nothing of A's");
    }

    public function test_availability_areas_and_holidays(): void
    {
        $this->as();
        $this->postJson(self::BASE . '/register', $this->registerBody())->assertCreated();

        $this->putJson(self::BASE . '/availability', ['windows' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'], ['weekday' => 1, 'start_time' => '14:00', 'end_time' => '18:00'],
        ]])->assertOk();
        $win = $this->getJson(self::BASE . '/availability')->json('data.windows');
        $this->assertCount(2, $win);
        $this->assertSame('09:00', $win[0]['start_time']);

        $this->putJson(self::BASE . '/availability', ['windows' => [['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'], ['weekday' => 1, 'start_time' => '12:00', 'end_time' => '15:00']]])
            ->assertStatus(422)->assertJsonPath('code', 'RULE_VIOLATION');
        $this->putJson(self::BASE . '/availability', ['windows' => [['weekday' => 8, 'start_time' => '09:00', 'end_time' => '13:00']]])->assertStatus(422);
        $this->assertCount(2, $this->getJson(self::BASE . '/availability')->json('data.windows'), 'a refused change keeps the old hours');
        $this->putJson(self::BASE . '/availability', ['windows' => []])->assertOk(); // clearing is allowed

        $city = ServiceCity::create(['name' => 'Pune']);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Kothrud']);
        $this->putJson(self::BASE . '/areas', ['areas' => [['area_id' => $area->id, 'travel_radius_km' => 8]]])->assertOk();
        $this->assertSame('Kothrud', $this->getJson(self::BASE . '/areas')->json('data.0.name'));
        $this->putJson(self::BASE . '/areas', ['areas' => [['area_id' => 99999]]])->assertStatus(422);

        $this->postJson(self::BASE . '/holidays', ['start_at' => '2026-12-26', 'end_at' => '2026-12-25'])->assertStatus(422);
    }

    public function test_staff_can_only_do_what_their_role_allows(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $manager = User::factory()->create(['email' => 'mgr@example.com']);
        $dispatcher = User::factory()->create(['email' => 'disp@example.com']);
        $this->onboard($owner);
        $this->as($owner);
        $this->postJson(self::BASE . '/staff', ['identifier' => 'mgr@example.com', 'staff_role' => 'manager'])->assertCreated();
        $this->postJson(self::BASE . '/staff', ['identifier' => 'disp@example.com', 'staff_role' => 'dispatcher'])->assertCreated();
        $this->postJson(self::BASE . '/staff', ['identifier' => 'ghost@example.com', 'staff_role' => 'manager'])->assertStatus(422);
        $this->assertCount(2, $this->getJson(self::BASE . '/staff')->json('data'));

        $svc = $this->offering();
        // manager: may manage services & hours, may not touch bank, team or documents
        $this->as($manager);
        $this->getJson(self::BASE . '/profile')->assertOk()->assertJsonPath('data.team_role', 'manager');
        $this->postJson(self::BASE . '/services', ['service_id' => $svc->id, 'provider_price' => 500])->assertCreated();
        $this->putJson(self::BASE . '/availability', ['windows' => []])->assertOk();
        $this->putJson(self::BASE . '/bank', ['account_holder' => 'X', 'account_number' => '123456789012', 'ifsc' => 'HDFC0001234'])->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->getJson(self::BASE . '/staff')->assertForbidden();
        $this->postJson(self::BASE . '/documents', ['document_type' => 'identity', 'file' => $this->file()])->assertForbidden();
        $this->postJson(self::BASE . '/submit')->assertForbidden();

        // dispatcher: read only
        $this->as($dispatcher);
        $this->getJson(self::BASE . '/dashboard')->assertOk();
        $this->postJson(self::BASE . '/services', ['service_id' => $svc->id, 'provider_price' => 500])->assertForbidden();
        $this->putJson(self::BASE . '/availability', ['windows' => []])->assertForbidden();

        // removed staff lose access straight away
        $this->as($owner);
        $staffId = $this->getJson(self::BASE . '/staff')->json('data.0.id');
        $this->deleteJson(self::BASE . "/staff/$staffId")->assertOk();
        $this->as($manager->fresh());
        $this->getJson(self::BASE . '/profile')->assertNotFound();
    }
}
