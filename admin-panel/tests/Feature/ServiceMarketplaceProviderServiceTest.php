<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\DocumentType;
use App\Modules\ServiceBooking\Enums\ListingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceCity;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Services\ProviderListingService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\ProviderScheduleService;
use App\Modules\ServiceBooking\Services\ProviderStaffService;
use App\Modules\ServiceBooking\Support\ProviderAccess;
use App\Modules\ServiceBooking\Support\RuleViolation;
use App\Modules\ServiceBooking\Support\ServiceRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceMarketplaceProviderServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProviderOnboardingService $onboarding;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->onboarding = app(ProviderOnboardingService::class);
    }

    private function user(array $over = []): User
    {
        return User::factory()->create($over);
    }

    private function provider(string $type = 'individual', ?User $user = null): ServiceProvider
    {
        return $this->onboarding->register($user ?? $this->user(), [
            'provider_type' => $type, 'display_name' => $type === 'business' ? 'Acme Services Pvt Ltd' : 'Ravi Kumar',
            'phone' => '+919876543210', 'email' => 'p@example.com', 'address_line' => '12 MG Road', 'city' => 'Pune', 'postal_code' => '411001',
        ] + ($type === 'business' ? ['legal_name' => 'Acme Services Private Limited'] : []));
    }

    private function file(string $name = 'id.pdf', int $kb = 50): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, str_ends_with($name, '.pdf') ? 'application/pdf' : 'image/jpeg');
    }

    private function completeKyc(ServiceProvider $p): void
    {
        foreach (DocumentType::requiredFor($p->provider_type) as $t) {
            $this->onboarding->addDocument($p, $t, $this->file(), 'ABCDE1234F');
        }
        $this->onboarding->saveBank($p, ['account_holder' => 'Ravi Kumar', 'account_number' => '123456789012', 'ifsc' => 'HDFC0001234', 'bank_name' => 'HDFC']);
    }

    private function adminActor(): User
    {
        $a = $this->user();
        $this->actingAs($a);

        return $a;
    }

    // ───────────── registration ─────────────

    public function test_register_creates_a_draft_provider_and_grants_the_role_once(): void
    {
        $u = $this->user();
        $p = $this->provider('individual', $u);
        $this->assertSame(ProviderStatus::Draft, $p->fresh()->status);
        $this->assertTrue($u->fresh()->hasRole(ServiceRoles::PROVIDER));
        $this->assertNotEmpty($p->uuid);

        $this->expectException(RuleViolation::class);
        $this->provider('individual', $u); // a user has one provider profile
    }

    public function test_business_provider_keeps_business_details(): void
    {
        $p = $this->provider('business');
        $this->assertSame('Acme Services Private Limited', $p->business->legal_name);
        $this->expectException(RuleViolation::class);
        $this->onboarding->saveBusiness($this->provider('individual'), ['legal_name' => 'x']);
    }

    public function test_provider_type_cannot_be_changed_after_registration(): void
    {
        $p = $this->provider('individual');
        $this->onboarding->updateProfile($p, ['provider_type' => 'business', 'display_name' => 'Renamed']);
        $this->assertSame('individual', $p->fresh()->provider_type);
        $this->assertSame('Renamed', $p->fresh()->display_name);
    }

    // ───────────── KYC ─────────────

    public function test_documents_are_private_numbers_encrypted_and_replacement_restarts_review(): void
    {
        $p = $this->provider();
        $doc = $this->onboarding->addDocument($p, DocumentType::Identity, $this->file('id.pdf'), '1234 5678 9012');
        Storage::disk('local')->assertExists($doc->file_path);
        $this->assertStringStartsWith('service-kyc/' . $p->uuid . '/', $doc->file_path);

        $raw = DB::table('service_provider_documents')->where('id', $doc->id)->value('encrypted_document_number');
        $this->assertStringNotContainsString('1234', (string) $raw, 'document number is encrypted in the database');
        $this->assertSame('1234 5678 9012', $doc->fresh()->encrypted_document_number);
        $this->assertStringEndsWith('9012', $doc->maskedNumber());
        $this->assertStringStartsWith('XXXX', $doc->maskedNumber());
        $this->assertStringNotContainsString('1234', $doc->maskedNumber());
        $this->assertArrayNotHasKey('file_path', $doc->toArray(), 'path is never serialised');

        $this->adminActor();
        $this->onboarding->verifyDocument($doc);
        $old = $doc->file_path;
        $new = $this->onboarding->addDocument($p, DocumentType::Identity, $this->file('new.pdf'));
        $this->assertSame($doc->id, $new->id, 'one row per document type');
        $this->assertSame('pending', $new->status, 'a replaced document must be verified again');
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($new->file_path);
    }

    public function test_bank_account_is_encrypted_masked_and_change_resets_verification(): void
    {
        $p = $this->provider();
        $bank = $this->onboarding->saveBank($p, ['account_holder' => 'Ravi', 'account_number' => '1234 5678 9012', 'ifsc' => 'hdfc0001234']);
        $this->assertSame('HDFC0001234', $bank->ifsc);
        $this->assertStringNotContainsString('1234', (string) DB::table('service_provider_bank_accounts')->value('encrypted_account_number'));
        $this->assertSame('XXXXXXXX9012', $bank->maskedNumber());
        $this->assertArrayNotHasKey('encrypted_account_number', $bank->toArray());

        $this->adminActor();
        $this->onboarding->verifyBank($bank);
        $this->assertTrue($bank->fresh()->isVerified());
        $again = $this->onboarding->saveBank($p, ['account_holder' => 'Ravi', 'account_number' => '999988887777', 'ifsc' => 'SBIN0000001']);
        $this->assertFalse($again->isVerified(), 'new bank details start unverified');
        $this->assertSame(1, DB::table('service_provider_bank_accounts')->count());
    }

    // ───────────── verification workflow ─────────────

    public function test_cannot_submit_until_profile_documents_and_bank_are_complete(): void
    {
        $p = $this->provider();
        try {
            $this->onboarding->submit($p);
            $this->fail('expected a rule violation');
        } catch (RuleViolation $e) {
            $text = implode(' ', $e->errors);
            $this->assertStringContainsString('Government photo ID', $text);
            $this->assertStringContainsString('Address proof', $text);
            $this->assertStringContainsString('bank details', $text);
        }
        $this->assertSame(ProviderStatus::Draft, $p->fresh()->status);

        $this->completeKyc($p);
        $this->assertSame(ProviderStatus::Submitted, $this->onboarding->submit($p)->status);
        $this->assertNotNull($p->fresh()->submitted_at);
    }

    public function test_business_needs_registration_and_pan_not_address_proof(): void
    {
        $p = $this->provider('business');
        $errors = implode(' ', $p->submitErrors());
        $this->assertStringContainsString('Business registration', $errors);
        $this->assertStringContainsString('PAN card', $errors);
        $this->assertStringNotContainsString('Address proof', $errors);
    }

    public function test_approval_needs_every_required_document_verified_and_follows_the_state_machine(): void
    {
        $this->adminActor();
        $p = $this->provider();
        $this->completeKyc($p);
        $this->onboarding->submit($p);

        // cannot jump submitted -> approved
        try {
            $this->onboarding->approve($p);
            $this->fail('expected refusal');
        } catch (RuleViolation $e) {
            $this->assertStringContainsString('Not yet verified', implode(' ', $e->errors));
        }
        $this->onboarding->startReview($p);
        try {
            $this->onboarding->approve($p);
            $this->fail('expected refusal: documents are not verified');
        } catch (RuleViolation $e) {
            $this->assertStringContainsString('Not yet verified', implode(' ', $e->errors));
        }

        foreach ($p->documents as $d) {
            $this->onboarding->verifyDocument($d);
        }
        $approved = $this->onboarding->approve($p);
        $this->assertSame(ProviderStatus::Approved, $approved->status);
        $this->assertTrue($approved->canReceiveWork());
        $this->assertNotNull($approved->approved_at);

        $this->assertTrue(DB::table('service_admin_activity_logs')->where('action', 'provider.approved')->where('subject_id', $p->id)->exists());
    }

    public function test_reject_suspend_and_deactivate_need_a_reason_and_reactivation_works(): void
    {
        $this->adminActor();
        $p = $this->provider();
        $this->completeKyc($p);
        $this->onboarding->submit($p);

        try {
            $this->onboarding->reject($p, '  ');
            $this->fail('reason is mandatory');
        } catch (RuleViolation) {
            $this->assertSame(ProviderStatus::Submitted, $p->fresh()->status);
        }
        $rejected = $this->onboarding->reject($p, 'Blurry ID photo');
        $this->assertSame('Blurry ID photo', $rejected->status_reason);

        // after fixing, the provider can resubmit
        $this->assertSame(ProviderStatus::Submitted, $this->onboarding->submit($p)->status);
        $this->onboarding->startReview($p);
        foreach ($p->documents as $d) {
            $this->onboarding->verifyDocument($d);
        }
        $this->onboarding->approve($p);

        $this->assertSame(ProviderStatus::Suspended, $this->onboarding->suspend($p, 'Customer complaints')->status);
        $this->assertFalse($p->fresh()->canReceiveWork(), 'a suspended provider cannot receive work');
        $this->assertSame(ProviderStatus::Approved, $this->onboarding->reactivate($p, 'Resolved')->status);

        // an approved provider cannot be "rejected" or sent back to draft
        $this->expectException(RuleViolation::class);
        $this->onboarding->reject($p->fresh(), 'nope');
    }

    // ───────────── listings ─────────────

    private function offering(array $over = []): ServiceOffering
    {
        static $n = 0;
        $n++;
        $c = ServiceCategory::create(['name' => "LC $n", 'slug' => "lc-$n", 'is_active' => true]);

        return ServiceOffering::create($over + [
            'service_category_id' => $c->id, 'name' => "Listable $n", 'slug' => "listable-$n", 'booking_type' => 'fixed',
            'duration_mins' => 60, 'price' => 500, 'is_active' => true, 'publication_status' => 'published',
        ]);
    }

    private function approvedProvider(): ServiceProvider
    {
        $this->adminActor();
        $p = $this->provider();
        $this->completeKyc($p);
        $this->onboarding->submit($p);
        $this->onboarding->startReview($p);
        foreach ($p->documents as $d) {
            $this->onboarding->verifyDocument($d);
        }

        return $this->onboarding->approve($p);
    }

    public function test_listing_price_rules_and_approval_flow(): void
    {
        $listings = app(ProviderListingService::class);
        $p = $this->approvedProvider();
        $svc = $this->offering(['min_price' => 300, 'max_price' => 900]);

        foreach ([100, 1000, 0] as $bad) {
            try {
                $listings->create($p, $svc->id, $bad);
                $this->fail("price $bad should be refused");
            } catch (RuleViolation) {
                $this->assertSame(0, $p->listings()->count());
            }
        }
        $l = $listings->create($p, $svc->id, 450);
        $this->assertSame(ListingStatus::Pending, $l->approval_status);
        $this->assertFalse($p->fresh()->offersService($svc->id), 'pending listing is not bookable');

        try {
            $listings->create($p, $svc->id, 450);
            $this->fail('duplicate listing');
        } catch (RuleViolation) {
        }

        $this->assertSame(ListingStatus::Approved, $listings->approve($l)->approval_status);
        $this->assertTrue($p->fresh()->offersService($svc->id));

        // switching off needs no review; a price change does
        $listings->update($l->fresh(), null, false);
        $this->assertFalse($p->fresh()->offersService($svc->id));
        $listings->update($l->fresh(), null, true);
        $this->assertTrue($p->fresh()->offersService($svc->id));
        $changed = $listings->update($l->fresh(), 600, null);
        $this->assertSame(ListingStatus::Pending, $changed->approval_status, 'new price must be re-approved');
        $this->assertFalse($p->fresh()->offersService($svc->id));
    }

    public function test_free_inspection_is_allowed_for_quotation_services_only(): void
    {
        $listings = app(ProviderListingService::class);
        $p = $this->approvedProvider();
        $quote = $this->offering(['booking_type' => 'quotation', 'inspection_fee' => 100]);
        $this->assertSame('0.00', $listings->create($p, $quote->id, 0)->provider_price);
        $fixed = $this->offering();
        $this->expectException(RuleViolation::class);
        $listings->create($p, $fixed->id, 0);
    }

    public function test_only_published_services_can_be_listed_and_rejection_needs_a_reason(): void
    {
        $listings = app(ProviderListingService::class);
        $p = $this->approvedProvider();
        $draft = $this->offering(['publication_status' => 'draft']);
        $this->assertFalse($listings->listable($p)->contains('id', $draft->id));
        try {
            $listings->create($p, $draft->id, 500);
            $this->fail('draft services cannot be listed');
        } catch (RuleViolation) {
        }

        $ok = $this->offering();
        $l = $listings->create($p, $ok->id, 500);
        try {
            $listings->reject($l, '');
            $this->fail('reason required');
        } catch (RuleViolation) {
        }
        $this->assertSame('Too high', $listings->reject($l, 'Too high')->rejection_reason);
        $this->assertFalse($p->fresh()->offersService($ok->id));
        // the provider can fix the price and go back to pending
        $this->assertSame(ListingStatus::Pending, $listings->update($l->fresh(), 450, null)->approval_status);
    }

    public function test_an_unapproved_provider_never_offers_a_service_even_with_an_approved_listing(): void
    {
        $listings = app(ProviderListingService::class);
        $this->adminActor();
        $p = $this->provider();
        $svc = $this->offering();
        $l = $listings->create($p, $svc->id, 500);
        $listings->approve($l);
        $this->assertFalse($p->fresh()->offersService($svc->id), 'provider approval and listing approval are separate; both are needed');
    }

    // ───────────── schedule, areas, staff ─────────────

    public function test_availability_rejects_bad_and_overlapping_windows(): void
    {
        $sched = app(ProviderScheduleService::class);
        $p = $this->provider();
        $sched->setAvailability($p, [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ['weekday' => 1, 'start_time' => '14:00', 'end_time' => '18:00'],
            ['weekday' => 2, 'start_time' => '09:00', 'end_time' => '17:00'],
        ]);
        $this->assertSame(3, $p->availability()->count());

        foreach ([
            [['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'], ['weekday' => 1, 'start_time' => '12:00', 'end_time' => '15:00']],
            [['weekday' => 1, 'start_time' => '13:00', 'end_time' => '09:00']],
            [['weekday' => 9, 'start_time' => '09:00', 'end_time' => '10:00']],
        ] as $bad) {
            try {
                $sched->setAvailability($p, $bad);
                $this->fail('invalid hours accepted');
            } catch (RuleViolation) {
            }
        }
        $this->assertSame(3, $p->availability()->count(), 'a refused change leaves the old hours in place');

        $sched->addHoliday($p, '2026-12-25 00:00', '2026-12-26 00:00', 'Festival');
        $this->assertSame(1, $p->holidays()->count());
        $this->expectException(RuleViolation::class);
        $sched->addHoliday($p, '2026-12-26 00:00', '2026-12-25 00:00', null);
    }

    public function test_areas_must_be_active_and_are_replaced_as_a_set(): void
    {
        $sched = app(ProviderScheduleService::class);
        $p = $this->provider();
        $city = ServiceCity::create(['name' => 'Pune', 'state' => 'MH']);
        $a1 = ServiceArea::create(['city_id' => $city->id, 'name' => 'Kothrud', 'area_type' => 'zone']);
        $a2 = ServiceArea::create(['city_id' => $city->id, 'name' => 'Baner', 'area_type' => 'zone']);
        $off = ServiceArea::create(['city_id' => $city->id, 'name' => 'Closed', 'area_type' => 'zone', 'is_active' => false]);

        $sched->setAreas($p, [['area_id' => $a1->id, 'travel_radius_km' => 5], ['area_id' => $a2->id]]);
        $this->assertSame(2, $p->serviceAreas()->count());
        $sched->setAreas($p, [['area_id' => $a2->id]]);
        $this->assertSame([$a2->id], $p->serviceAreas()->pluck('area_id')->all());

        $this->expectException(RuleViolation::class);
        $sched->setAreas($p, [['area_id' => $off->id]]);
    }

    public function test_staff_are_existing_users_with_limited_access(): void
    {
        $staffSvc = app(ProviderStaffService::class);
        $p = $this->provider();
        $person = $this->user(['email' => 'staff@example.com', 'phone' => '+911111111111']);

        $s = $staffSvc->add($p, 'staff@example.com', 'manager');
        $this->assertTrue($person->fresh()->hasRole(ServiceRoles::PROVIDER_STAFF));
        $ctx = ProviderAccess::resolve($person);
        $this->assertSame($p->id, $ctx['provider']->id);
        $this->assertSame('manager', $ctx['role']);
        $this->assertTrue(ProviderAccess::allows('manager', 'services'));
        $this->assertFalse(ProviderAccess::allows('manager', 'bank'), 'staff never touch bank details');
        $this->assertFalse(ProviderAccess::allows('manager', 'staff'));
        $this->assertFalse(ProviderAccess::allows('dispatcher', 'services'));
        $this->assertTrue(ProviderAccess::allows('owner', 'bank'));

        foreach ([['nobody@example.com', 'No account'], ['staff@example.com', 'already'], [$p->user->email, 'owner']] as [$id, $word]) {
            try {
                $staffSvc->add($p, $id, 'dispatcher');
                $this->fail("$id should be refused");
            } catch (RuleViolation $e) {
                $this->assertStringContainsStringIgnoringCase($word, $e->getMessage());
            }
        }

        // someone who runs their own provider account cannot be staff
        $other = $this->provider('individual', $this->user(['email' => 'boss@example.com']));
        try {
            $staffSvc->add($p, 'boss@example.com', 'dispatcher');
            $this->fail('own provider account');
        } catch (RuleViolation) {
        }

        $staffSvc->remove($s);
        $this->assertFalse($person->fresh()->hasRole(ServiceRoles::PROVIDER_STAFF));
        $this->assertNull(ProviderAccess::resolve($person->fresh()));
    }

    public function test_access_resolution_isolates_providers(): void
    {
        $a = $this->provider('individual', $this->user());
        $b = $this->provider('individual', $this->user(['email' => 'b@example.com']));
        $this->assertSame($a->id, ProviderAccess::resolve($a->user)['provider']->id);
        $this->assertSame($b->id, ProviderAccess::resolve($b->user)['provider']->id);
        $this->assertNull(ProviderAccess::resolve($this->user()), 'a plain customer has no provider context');
        $this->assertNull(ProviderAccess::resolve(null));
    }
}
