<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\DocumentType;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceCity;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Services\ProviderListingService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\ProviderScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceMarketplaceProviderAdminTest extends TestCase
{
    use RefreshDatabase;

    private const M = '/admin/service-panel/market';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function submittedProvider(): ServiceProvider
    {
        $ob = app(ProviderOnboardingService::class);
        $p = $ob->register(User::factory()->create(), [
            'provider_type' => 'individual', 'display_name' => 'Ravi Kumar', 'phone' => '+919876543210', 'email' => 'ravi@example.com',
            'address_line' => '12 MG Road', 'city' => 'Pune', 'postal_code' => '411001',
        ]);
        foreach (DocumentType::requiredFor('individual') as $t) {
            $ob->addDocument($p, $t, UploadedFile::fake()->create($t->value . '.pdf', 30, 'application/pdf'), 'ABCDE1234F');
        }
        $ob->saveBank($p, ['account_holder' => 'Ravi', 'account_number' => '123456789012', 'ifsc' => 'HDFC0001234']);

        return $ob->submit($p);
    }

    public function test_provider_admin_is_for_admins_only(): void
    {
        $p = $this->submittedProvider();
        $this->get(self::M . '/providers')->assertRedirect();
        Role::findOrCreate('customer', 'web');
        $cust = User::factory()->create();
        $cust->assignRole('customer');
        $this->actingAs($cust)->get(self::M . '/providers')->assertRedirect();
        $this->actingAs($cust)->post(self::M . "/providers/{$p->id}/approve")->assertRedirect();
        $this->assertSame(ProviderStatus::Submitted, $p->fresh()->status);

        // a provider cannot approve themselves
        $this->actingAs($p->user)->post(self::M . "/providers/{$p->id}/approve")->assertRedirect();
        $this->assertSame(ProviderStatus::Submitted, $p->fresh()->status);
    }

    public function test_list_and_review_pages_render(): void
    {
        $admin = $this->admin();
        $p = $this->submittedProvider();
        $this->actingAs($admin)->get(self::M . '/providers')->assertOk()->assertSee('Ravi Kumar')->assertSee('Awaiting review');
        $this->actingAs($admin)->get(self::M . '/providers?status=approved')->assertOk()->assertDontSee('Ravi Kumar');
        $this->actingAs($admin)->get(self::M . "/providers/{$p->id}")->assertOk()
            ->assertSee('Government photo ID')->assertSee('XXXXXXXX9012')->assertSee('Start review')
            ->assertDontSee('123456789012', false);
    }

    public function test_full_approval_through_the_admin_screens(): void
    {
        $admin = $this->admin();
        $p = $this->submittedProvider();

        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/review")->assertSessionHas('success');
        $this->assertSame(ProviderStatus::UnderReview, $p->fresh()->status);

        // approval is refused while documents are unverified
        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/approve")->assertSessionHas('error');
        $this->assertSame(ProviderStatus::UnderReview, $p->fresh()->status);

        foreach ($p->documents as $d) {
            $this->actingAs($admin)->post(self::M . "/documents/{$d->id}/verify")->assertSessionHas('success');
        }
        $this->actingAs($admin)->post(self::M . '/bank/' . $p->bank->id . '/verify')->assertSessionHas('success');
        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/approve")->assertSessionHas('success');
        $fresh = $p->fresh();
        $this->assertSame(ProviderStatus::Approved, $fresh->status);
        $this->assertSame($admin->id, (int) $fresh->reviewed_by);
        $this->assertTrue($fresh->bank->isVerified());
    }

    public function test_rejecting_and_suspending_need_a_reason_and_are_recorded(): void
    {
        $admin = $this->admin();
        $p = $this->submittedProvider();

        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/reject", ['reason' => ''])->assertSessionHas('error');
        $this->assertSame(ProviderStatus::Submitted, $p->fresh()->status);
        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/reject", ['reason' => 'ID photo is blurry'])->assertSessionHas('success');
        $this->assertSame('ID photo is blurry', $p->fresh()->status_reason);

        $row = DB::table('service_admin_activity_logs')->where('action', 'provider.rejected')->where('subject_id', $p->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($admin->id, (int) $row->admin_id);
        $this->assertSame('ID photo is blurry', $row->reason);

        // an unknown action is refused (404/405), never executed
        $this->assertContains($this->actingAs($admin)->post(self::M . "/providers/{$p->id}/explode")->getStatusCode(), [404, 405]);
    }

    public function test_invalid_state_changes_are_refused_with_a_message(): void
    {
        $admin = $this->admin();
        $p = $this->submittedProvider();
        // submitted providers cannot be suspended or reactivated
        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/suspend", ['reason' => 'x'])->assertSessionHas('error');
        $this->actingAs($admin)->post(self::M . "/providers/{$p->id}/reactivate")->assertSessionHas('error');
        $this->assertSame(ProviderStatus::Submitted, $p->fresh()->status);
    }

    public function test_kyc_files_open_only_through_a_valid_signed_link_for_admins(): void
    {
        $admin = $this->admin();
        $p = $this->submittedProvider();
        $doc = $p->documents()->first();

        $signed = URL::temporarySignedRoute('admin.service-panel.market.documents.file', now()->addMinutes(10), $doc);
        $this->actingAs($admin)->get($signed)->assertOk();

        // no signature, tampered, or expired: refused
        $this->actingAs($admin)->get(self::M . "/documents/{$doc->id}/file")->assertForbidden();
        $this->actingAs($admin)->get($signed . 'x')->assertForbidden();
        $expired = URL::temporarySignedRoute('admin.service-panel.market.documents.file', now()->subMinute(), $doc);
        $this->actingAs($admin)->get($expired)->assertForbidden();

        // a valid signature is still not enough for a non-admin
        Role::findOrCreate('customer', 'web');
        $cust = User::factory()->create();
        $cust->assignRole('customer');
        $this->actingAs($cust)->get($signed)->assertRedirect();
        // and a guest cannot use it either
        auth()->logout();
        $this->get($signed)->assertRedirect();
    }

    public function test_document_and_bank_rejection_and_listing_decisions(): void
    {
        $admin = $this->admin();
        $p = $this->submittedProvider();
        $doc = $p->documents()->first();

        $this->actingAs($admin)->post(self::M . "/documents/{$doc->id}/reject", ['reason' => ''])->assertSessionHas('error');
        $this->assertSame('pending', $doc->fresh()->status);
        $this->actingAs($admin)->post(self::M . "/documents/{$doc->id}/reject", ['reason' => 'Expired ID'])->assertSessionHas('success');
        $this->assertSame('rejected', $doc->fresh()->status);
        $this->actingAs($admin)->post(self::M . '/bank/' . $p->bank->id . '/reject', ['reason' => 'Name mismatch'])->assertSessionHas('success');
        $this->assertSame('rejected', $p->bank->fresh()->status);

        $c = ServiceCategory::create(['name' => 'LC', 'slug' => 'lc', 'is_active' => true]);
        $svc = ServiceOffering::create(['service_category_id' => $c->id, 'name' => 'Svc', 'slug' => 'svc', 'booking_type' => 'fixed', 'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published']);
        $this->actingAs($admin);
        $listing = app(ProviderListingService::class)->create($p, $svc->id, 500);

        $this->actingAs($admin)->post(self::M . "/listings/{$listing->id}/reject", ['reason' => ''])->assertSessionHas('error');
        $this->actingAs($admin)->post(self::M . "/listings/{$listing->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $listing->fresh()->approval_status->value);
        $this->actingAs($admin)->post(self::M . "/listings/{$listing->id}/suspend", ['reason' => 'Complaints'])->assertSessionHas('success');
        $this->assertSame('suspended', $listing->fresh()->approval_status->value);
        $this->actingAs($admin)->post(self::M . "/listings/{$listing->id}/approve")->assertSessionHas('success'); // suspended -> approved
        $this->actingAs($admin)->post(self::M . "/listings/{$listing->id}/reject", ['reason' => 'x'])->assertSessionHas('error'); // approved cannot be rejected directly
    }

    public function test_locations_crud_and_protection_of_areas_in_use(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(self::M . '/locations')->assertOk();

        $this->actingAs($admin)->post(self::M . '/locations/cities', ['name' => 'Pune', 'state' => 'MH'])->assertSessionHasNoErrors();
        $city = ServiceCity::where('name', 'Pune')->firstOrFail();
        $this->actingAs($admin)->post(self::M . '/locations/cities', ['name' => 'Pune', 'state' => 'MH'])->assertSessionHasErrors('name'); // duplicate

        $m = self::M . '/locations/areas';
        // a circle needs its centre and radius; a polygon needs 3+ valid points; old text-only types are no longer accepted
        $this->actingAs($admin)->post($m, ['city_id' => $city->id, 'name' => 'Kothrud', 'area_type' => 'circle'])->assertSessionHasErrors(['latitude', 'longitude', 'radius_km']);
        $this->actingAs($admin)->post($m, ['city_id' => $city->id, 'name' => 'Kothrud', 'area_type' => 'zone'])->assertSessionHasErrors('area_type');
        $this->actingAs($admin)->post($m, ['city_id' => $city->id, 'name' => 'Kothrud', 'area_type' => 'circle', 'latitude' => 18.5074, 'longitude' => 73.8077, 'radius_km' => 4])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($m, ['city_id' => $city->id, 'name' => 'Baner', 'area_type' => 'polygon', 'polygon_coordinates' => json_encode([['lat' => 18.55, 'lng' => 73.77], ['lat' => 18.57, 'lng' => 73.79]])])->assertSessionHasErrors('polygon_coordinates');
        $this->actingAs($admin)->post($m, ['city_id' => $city->id, 'name' => 'Baner', 'area_type' => 'polygon', 'polygon_coordinates' => json_encode([['lat' => 18.55, 'lng' => 73.77], ['lat' => 18.57, 'lng' => 73.79], ['lat' => 18.55, 'lng' => 73.81]])])->assertSessionHasNoErrors();
        $this->assertSame('polygon', ServiceArea::where('name', 'Baner')->value('area_type'));
        $this->assertNotNull(ServiceArea::where('name', 'Baner')->value('latitude'), 'the centre of the shape is kept');
        $this->actingAs($admin)->get(self::M . "/locations/areas/new?city_id={$city->id}")->assertOk();
        $this->actingAs($admin)->get(self::M . '/locations/areas/' . ServiceArea::where('name', 'Baner')->value('id') . '/edit')->assertOk();
        $area = ServiceArea::where('name', 'Kothrud')->firstOrFail();

        $p = $this->submittedProvider();
        app(ProviderScheduleService::class)->setAreas($p, [['area_id' => $area->id]]);
        $this->actingAs($admin)->delete(self::M . "/locations/areas/{$area->id}")->assertSessionHas('error');
        $this->assertNotNull(ServiceArea::find($area->id));
        $this->actingAs($admin)->delete(self::M . "/locations/cities/{$city->id}")->assertSessionHas('error');

        $other = ServiceArea::where('name', 'Baner')->firstOrFail();
        $this->actingAs($admin)->delete(self::M . "/locations/areas/{$other->id}")->assertSessionHas('success');
        $this->assertNull(ServiceArea::find($other->id));
        $this->actingAs($admin)->get(self::M . '/locations')->assertOk()->assertSee('Pune');
        $this->actingAs($admin)->get(self::M . '/locations/areas')->assertOk()->assertSee('Kothrud');
        $this->actingAs($admin)->get(self::M . "/locations/cities/{$city->id}")->assertOk()->assertSee('Kothrud');
        $this->actingAs($admin)->get(self::M . "/locations/cities/{$city->id}/edit")->assertOk();
        $this->actingAs($admin)->get(self::M . "/locations/areas/{$area->id}")->assertOk()->assertSee('Kothrud');
    }
}
