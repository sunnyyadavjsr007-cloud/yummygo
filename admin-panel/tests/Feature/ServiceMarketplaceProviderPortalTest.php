<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceCity;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Services\ProviderStaffService;
use App\Support\LoginDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceMarketplaceProviderPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function signup(array $over = [])
    {
        return $this->post('/provider/register', $over + [
            'provider_type' => 'individual', 'display_name' => 'Ravi Kumar', 'phone' => '+919876543210', 'email' => 'ravi@example.com',
            'address_line' => '12 MG Road', 'city' => 'Pune', 'postal_code' => '411001',
            'name' => 'Ravi Kumar', 'account_email' => 'ravi.login@example.com', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
        ]);
    }

    private function provider(): array
    {
        $this->signup()->assertRedirect(route('provider.profile'));
        $user = User::where('email', 'ravi.login@example.com')->firstOrFail();

        return [$user, ServiceProvider::where('user_id', $user->id)->firstOrFail()];
    }

    private function service(array $over = []): ServiceOffering
    {
        static $n = 0;
        $n++;
        $c = ServiceCategory::create(['name' => "PoC $n", 'slug' => "poc-$n", 'is_active' => true]);

        return ServiceOffering::create($over + ['service_category_id' => $c->id, 'name' => "Portal svc $n", 'slug' => "portal-svc-$n", 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published']);
    }

    public function test_registration_page_is_public_and_signup_creates_account_provider_and_login(): void
    {
        $this->get('/provider/register')->assertOk()->assertSee('Become a service provider');
        [$user, $p] = $this->provider();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(ProviderStatus::Draft, $p->status);
        $this->assertTrue($user->hasRole('service_provider'));
        $this->assertTrue(\Hash::check('secret-pass-1', $user->password), 'password is stored hashed');
    }

    public function test_signup_validation_and_duplicates(): void
    {
        $this->signup(['display_name' => ''])->assertSessionHasErrors('display_name');
        $this->signup(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->signup(['password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->signup(['provider_type' => 'business'])->assertSessionHasErrors('legal_name');
        $this->assertSame(0, ServiceProvider::count());

        $this->provider();
        auth()->logout();
        $this->signup()->assertSessionHasErrors('account_email'); // that login email is taken now
        $this->assertSame(1, ServiceProvider::count());
    }

    public function test_a_signed_in_customer_can_become_a_provider_without_a_second_account(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/provider/register')->assertOk()->assertSee('Signed in as');
        $this->actingAs($customer)->post('/provider/register', [
            'provider_type' => 'individual', 'display_name' => 'Solo Pro', 'phone' => '+911234567890', 'email' => 's@example.com',
        ])->assertRedirect(route('provider.profile'));
        $this->assertSame(1, ServiceProvider::where('user_id', $customer->id)->count());
        $this->assertSame(1, User::where('id', $customer->id)->count());
        $this->assertTrue($customer->fresh()->hasRole('service_provider'));
        // already a provider: the register page sends them to the portal
        $this->actingAs($customer)->get('/provider/register')->assertRedirect(route('provider.dashboard'));
    }

    public function test_portal_pages_need_a_provider_account(): void
    {
        $this->get('/provider')->assertRedirect(); // guest -> login
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/provider')->assertRedirect(); // not a provider -> redirected away
        foreach (['/provider/profile', '/provider/services', '/provider/documents', '/provider/schedule', '/provider/staff'] as $url) {
            $this->actingAs($customer)->get($url)->assertRedirect();
        }
    }

    public function test_provider_login_destination_is_the_portal(): void
    {
        [$user] = $this->provider();
        $this->assertSame('provider.dashboard', LoginDestination::panelRouteName($user->fresh()));
        $plain = User::factory()->create();
        $this->assertNotSame('provider.dashboard', LoginDestination::panelRouteName($plain));
    }

    public function test_every_portal_page_renders(): void
    {
        [$user, $p] = $this->provider();
        $this->service(['name' => 'Visible service']);
        $this->actingAs($user);
        foreach (['/provider' => 'Welcome', '/provider/profile' => 'Bank account', '/provider/documents' => 'Government photo ID', '/provider/services' => 'Visible service', '/provider/schedule' => 'Weekly working hours', '/provider/staff' => 'work alone'] as $url => $needle) {
            $this->get($url)->assertOk()->assertSee($needle);
        }
        // a draft provider sees what is still missing
        $this->get('/provider')->assertSee('Before you can submit')->assertSee('Government photo ID');
    }

    public function test_documents_bank_and_submission_through_the_portal(): void
    {
        [$user, $p] = $this->provider();
        $this->actingAs($user);

        $this->post('/provider/submit')->assertSessionHas('error');
        $this->assertSame(ProviderStatus::Draft, $p->fresh()->status);

        $this->post('/provider/documents', ['document_type' => 'identity', 'file' => UploadedFile::fake()->create('id.pdf', 30, 'application/pdf'), 'document_number' => '1234 5678 9012'])->assertSessionHas('success');
        $this->post('/provider/documents', ['document_type' => 'address_proof', 'file' => UploadedFile::fake()->create('a.pdf', 30, 'application/pdf')])->assertSessionHas('success');
        $this->post('/provider/documents', ['document_type' => 'identity', 'file' => UploadedFile::fake()->create('x.exe', 5)])->assertSessionHasErrors('file');
        $this->put('/provider/bank', ['account_holder' => 'Ravi', 'account_number' => 'abc', 'ifsc' => 'bad'])->assertSessionHasErrors(['account_number', 'ifsc']);
        $this->put('/provider/bank', ['account_holder' => 'Ravi Kumar', 'account_number' => '1234 5678 9012', 'ifsc' => 'HDFC0001234'])->assertSessionHas('success');

        $page = $this->get('/provider/profile')->assertOk()->assertSee('XXXXXXXX9012');
        $this->assertStringNotContainsString('123456789012', $page->getContent(), 'the full account number is never shown again');

        $this->post('/provider/submit')->assertSessionHas('success');
        $this->assertSame(ProviderStatus::Submitted, $p->fresh()->status);
        $this->get('/provider')->assertOk()->assertSee('with our team');
    }

    public function test_profile_edit_and_type_is_not_changeable(): void
    {
        [$user, $p] = $this->provider();
        $this->actingAs($user)->put('/provider/profile', ['display_name' => 'Ravi & Sons', 'provider_type' => 'business', 'city' => 'Mumbai'])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('Ravi & Sons', $p->display_name);
        $this->assertSame('Mumbai', $p->city);
        $this->assertSame('individual', $p->provider_type);
        $this->actingAs($user)->put('/provider/profile', ['display_name' => ''])->assertSessionHasErrors('display_name');
    }

    public function test_services_pricing_and_reapproval_through_the_portal(): void
    {
        [$user, $p] = $this->provider();
        $svc = $this->service(['min_price' => 300, 'max_price' => 900]);
        $this->actingAs($user);

        $this->post('/provider/services', ['service_id' => $svc->id, 'provider_price' => 100])->assertSessionHas('error');
        $this->post('/provider/services', ['service_id' => $svc->id, 'provider_price' => 450])->assertSessionHas('success');
        $listing = $p->listings()->firstOrFail();
        $this->assertSame('pending', $listing->approval_status->value);

        DB::table('service_provider_services')->where('id', $listing->id)->update(['approval_status' => 'approved']);
        $this->put("/provider/services/{$listing->id}", ['provider_price' => 450, 'is_active' => 1])->assertSessionHas('success');
        $this->assertSame('approved', $listing->fresh()->approval_status->value, 'same price stays approved');
        $this->put("/provider/services/{$listing->id}", ['provider_price' => 600, 'is_active' => 1])->assertSessionHas('success');
        $this->assertSame('pending', $listing->fresh()->approval_status->value, 'a new price needs approval again');
        $this->put("/provider/services/{$listing->id}", ['provider_price' => 600])->assertSessionHas('success');
        $this->assertFalse((bool) $listing->fresh()->is_active, 'unchecked = switched off');

        $this->delete("/provider/services/{$listing->id}")->assertSessionHas('success');
        $this->assertSame(0, $p->listings()->count());
    }

    public function test_hours_time_off_and_areas_through_the_portal(): void
    {
        [$user, $p] = $this->provider();
        $this->actingAs($user);
        $windows = [];
        for ($i = 0; $i < 14; $i++) {
            $windows[$i] = ['weekday' => intdiv($i, 2), 'start_time' => '', 'end_time' => ''];
        }
        $windows[2] = ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'];
        $windows[3] = ['weekday' => 1, 'start_time' => '14:00', 'end_time' => '18:00'];

        $this->put('/provider/availability', ['windows' => $windows])->assertSessionHas('success');
        $this->assertSame(2, $p->availability()->count(), 'blank rows are ignored');

        $windows[3]['start_time'] = '12:00'; // overlaps the morning window
        $this->put('/provider/availability', ['windows' => $windows])->assertSessionHas('error');
        $this->assertSame(2, $p->availability()->count(), 'a refused change keeps the old hours');
        $this->get('/provider/schedule')->assertOk()->assertSee('value="09:00"', false);

        $this->post('/provider/holidays', ['start_at' => '2026-12-25T00:00', 'end_at' => '2026-12-26T00:00', 'reason' => 'Festival'])->assertSessionHas('success');
        $this->post('/provider/holidays', ['start_at' => '2026-12-26T00:00', 'end_at' => '2026-12-25T00:00'])->assertSessionHas('error');
        $this->assertSame(1, $p->holidays()->count());
        $this->delete('/provider/holidays/' . $p->holidays()->first()->id)->assertSessionHas('success');

        $city = ServiceCity::create(['name' => 'Pune']);
        $a1 = ServiceArea::create(['city_id' => $city->id, 'name' => 'Kothrud']);
        $a2 = ServiceArea::create(['city_id' => $city->id, 'name' => 'Baner']);
        $this->put('/provider/areas', ['areas' => [$a1->id, $a2->id], 'radius' => [$a1->id => '7', $a2->id => '']])->assertSessionHas('success');
        $this->assertSame(2, $p->serviceAreas()->count());
        $this->assertSame(7, (int) $p->serviceAreas()->where('area_id', $a1->id)->value('travel_radius_km'));
        $this->put('/provider/areas', ['areas' => [999999]])->assertSessionHas('error');
        $this->put('/provider/areas', [])->assertSessionHas('success'); // clearing is allowed
        $this->assertSame(0, $p->serviceAreas()->count());
    }

    public function test_team_members_and_role_limits_in_the_portal(): void
    {
        [$owner, $p] = $this->provider();
        $manager = User::factory()->create(['email' => 'mgr@example.com']);
        $viewer = User::factory()->create(['email' => 'view@example.com']);
        $this->actingAs($owner);
        $this->post('/provider/staff', ['identifier' => 'mgr@example.com', 'staff_role' => 'manager'])->assertSessionHas('success');
        $this->post('/provider/staff', ['identifier' => 'view@example.com', 'staff_role' => 'dispatcher'])->assertSessionHas('success');
        $this->post('/provider/staff', ['identifier' => 'nobody@example.com', 'staff_role' => 'manager'])->assertSessionHas('error');
        $this->get('/provider/staff')->assertOk()->assertSee('mgr@example.com');

        // manager: may edit hours and services, not documents/bank/team
        $this->actingAs($manager);
        $this->get('/provider')->assertOk();
        $this->get('/provider/schedule')->assertOk();
        $this->get('/provider/staff')->assertForbidden();
        $this->get('/provider/documents')->assertForbidden();
        $this->put('/provider/bank', ['account_holder' => 'X', 'account_number' => '123456789012', 'ifsc' => 'HDFC0001234'])->assertForbidden();
        $this->post('/provider/submit')->assertForbidden();
        $this->get('/provider/profile')->assertOk()->assertDontSee('Replace</button>', false);

        // dispatcher: read only
        $this->actingAs($viewer);
        $this->get('/provider/services')->assertOk();
        $this->post('/provider/services', ['service_id' => 1, 'provider_price' => 5])->assertForbidden();
        $this->put('/provider/availability', ['windows' => []])->assertForbidden();

        // removing someone cuts their access at once
        $this->actingAs($owner);
        $member = $p->staff()->where('user_id', $manager->id)->firstOrFail();
        $this->delete("/provider/staff/{$member->id}")->assertSessionHas('success');
        $this->actingAs($manager->fresh())->get('/provider')->assertRedirect();
    }

    public function test_one_provider_cannot_edit_anothers_listing_in_the_portal(): void
    {
        [$a, $pa] = $this->provider();
        $svc = $this->service();
        $this->actingAs($a)->post('/provider/services', ['service_id' => $svc->id, 'provider_price' => 500]);
        $listing = $pa->listings()->firstOrFail();

        auth()->logout();
        $this->post('/provider/register', [
            'provider_type' => 'individual', 'display_name' => 'Other Pro', 'name' => 'Other', 'account_email' => 'other@example.com',
            'password' => 'secret-pass-2', 'password_confirmation' => 'secret-pass-2',
        ])->assertRedirect(route('provider.profile'));
        $this->put("/provider/services/{$listing->id}", ['provider_price' => 1, 'is_active' => 1])->assertNotFound();
        $this->delete("/provider/services/{$listing->id}")->assertNotFound();
        $this->assertSame('500.00', (string) $listing->fresh()->provider_price);
    }
}
