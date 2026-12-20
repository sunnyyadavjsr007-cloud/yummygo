<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\DocumentType;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderBankAccount;
use App\Modules\ServiceBooking\Models\ServiceProviderBusiness;
use App\Modules\ServiceBooking\Models\ServiceProviderDocument;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\RuleViolation;
use App\Modules\ServiceBooking\Support\ServiceRoles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Provider registration, profile, KYC and the verification workflow.
 * The provider moves only through ProviderStatus' transition table; every admin decision is audited with its reason.
 */
class ProviderOnboardingService
{
    /** Private disk: KYC and bank documents are never publicly reachable. */
    public const DISK = 'local';

    public function register(User $user, array $data): ServiceProvider
    {
        if (ServiceProvider::withTrashed()->where('user_id', $user->id)->exists()) {
            throw RuleViolation::of('This account already has a provider profile.');
        }

        return DB::transaction(function () use ($user, $data) {
            $provider = ServiceProvider::create([
                'user_id' => $user->id,
                'provider_type' => $data['provider_type'],
                'display_name' => $data['display_name'],
                'owner_name' => $data['owner_name'] ?? $user->name,
                'phone' => $data['phone'] ?? $user->phone,
                'email' => $data['email'] ?? $user->email,
            ] + array_intersect_key($data, array_flip(['bio', 'address_line', 'city', 'state', 'postal_code', 'experience_years', 'qualifications'])));

            if ($provider->isBusiness() && ! empty($data['legal_name'])) {
                $this->saveBusiness($provider, ['legal_name' => $data['legal_name']] + array_intersect_key($data, array_flip(['registration_number', 'gst_number', 'pan_number', 'business_address'])));
            }
            $user->assignRole(ServiceRoles::PROVIDER);

            return $provider;
        });
    }

    public function updateProfile(ServiceProvider $provider, array $data): ServiceProvider
    {
        // the type (individual / business) is chosen once: it decides which documents are required
        unset($data['provider_type'], $data['user_id'], $data['status']);
        $provider->update($data);

        return $provider->refresh();
    }

    public function saveBusiness(ServiceProvider $provider, array $data): ServiceProviderBusiness
    {
        if (! $provider->isBusiness()) {
            throw RuleViolation::of('Business details apply to business providers only.');
        }

        return ServiceProviderBusiness::updateOrCreate(['provider_id' => $provider->id], $data);
    }

    /** Replacing bank details always resets verification: payouts only go to a verified account. */
    public function saveBank(ServiceProvider $provider, array $data): ServiceProviderBankAccount
    {
        return ServiceProviderBankAccount::updateOrCreate(['provider_id' => $provider->id], [
            'account_holder' => $data['account_holder'],
            'encrypted_account_number' => preg_replace('/\s+/', '', $data['account_number']),
            'ifsc' => strtoupper($data['ifsc']),
            'bank_name' => $data['bank_name'] ?? null,
            'status' => 'pending', 'rejection_reason' => null, 'verified_by' => null, 'verified_at' => null,
        ]);
    }

    /** Stores the file privately and (re)starts verification of that document. */
    public function addDocument(ServiceProvider $provider, DocumentType $type, UploadedFile $file, ?string $number = null): ServiceProviderDocument
    {
        $disk = Storage::disk(self::DISK);
        $path = $disk->putFileAs(
            'service-kyc/' . $provider->uuid,
            $file,
            $type->value . '-' . Str::random(16) . '.' . strtolower($file->getClientOriginalExtension() ?: $file->extension()),
        );

        $existing = $provider->documents()->where('document_type', $type->value)->first();
        if ($existing) {
            $disk->delete($existing->file_path);
        }

        return ServiceProviderDocument::updateOrCreate(
            ['provider_id' => $provider->id, 'document_type' => $type->value],
            [
                'file_path' => $path, 'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'encrypted_document_number' => $number, 'status' => 'pending',
                'rejection_reason' => null, 'verified_by' => null, 'verified_at' => null,
            ],
        );
    }

    // ───────────── provider submits ─────────────

    public function submit(ServiceProvider $provider): ServiceProvider
    {
        $errors = $provider->submitErrors();
        if ($errors) {
            throw new RuleViolation($errors);
        }
        $this->move($provider, ProviderStatus::Submitted, null, 'provider.submitted');
        $provider->forceFill(['submitted_at' => now()])->save(); // workflow fields are not mass-assignable; the service sets them

        return $provider->refresh();
    }

    // ───────────── admin decisions (all audited) ─────────────

    public function startReview(ServiceProvider $provider): ServiceProvider
    {
        return $this->decide($provider, ProviderStatus::UnderReview, 'provider.review_started');
    }

    public function approve(ServiceProvider $provider): ServiceProvider
    {
        // every required document must be verified first; there is deliberately no override for this
        $errors = $provider->approveErrors();
        if ($errors) {
            throw new RuleViolation($errors);
        }
        $this->move($provider, ProviderStatus::Approved, null, 'provider.approved');
        $provider->forceFill(['approved_at' => $provider->approved_at ?? now(), 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'status_reason' => null])->save();

        return $provider->refresh();
    }

    public function reject(ServiceProvider $provider, string $reason): ServiceProvider
    {
        return $this->decide($provider, ProviderStatus::Rejected, 'provider.rejected', $reason, true);
    }

    public function suspend(ServiceProvider $provider, string $reason): ServiceProvider
    {
        return $this->decide($provider, ProviderStatus::Suspended, 'provider.suspended', $reason, true);
    }

    public function deactivate(ServiceProvider $provider, string $reason): ServiceProvider
    {
        return $this->decide($provider, ProviderStatus::Inactive, 'provider.deactivated', $reason, true);
    }

    public function reactivate(ServiceProvider $provider, ?string $reason = null): ServiceProvider
    {
        $errors = $provider->approveErrors();
        if ($errors) {
            throw new RuleViolation($errors);
        }

        return $this->decide($provider, ProviderStatus::Approved, 'provider.reactivated', $reason);
    }

    public function verifyDocument(ServiceProviderDocument $doc): ServiceProviderDocument
    {
        $doc->update(['status' => 'verified', 'rejection_reason' => null, 'verified_by' => auth()->id(), 'verified_at' => now()]);
        AdminAudit::record('document.verified', 'service_provider_document', $doc->id, null, ['type' => $doc->document_type, 'provider_id' => $doc->provider_id]);

        return $doc;
    }

    public function rejectDocument(ServiceProviderDocument $doc, string $reason): ServiceProviderDocument
    {
        $this->requireReason($reason);
        $doc->update(['status' => 'rejected', 'rejection_reason' => $reason, 'verified_by' => auth()->id(), 'verified_at' => now()]);
        AdminAudit::record('document.rejected', 'service_provider_document', $doc->id, null, ['type' => $doc->document_type, 'provider_id' => $doc->provider_id], $reason);

        return $doc;
    }

    public function verifyBank(ServiceProviderBankAccount $bank): ServiceProviderBankAccount
    {
        $bank->update(['status' => 'verified', 'rejection_reason' => null, 'verified_by' => auth()->id(), 'verified_at' => now()]);
        AdminAudit::record('bank.verified', 'service_provider_bank_account', $bank->id, null, ['provider_id' => $bank->provider_id]);

        return $bank;
    }

    public function rejectBank(ServiceProviderBankAccount $bank, string $reason): ServiceProviderBankAccount
    {
        $this->requireReason($reason);
        $bank->update(['status' => 'rejected', 'rejection_reason' => $reason, 'verified_by' => auth()->id(), 'verified_at' => now()]);
        AdminAudit::record('bank.rejected', 'service_provider_bank_account', $bank->id, null, ['provider_id' => $bank->provider_id], $reason);

        return $bank;
    }

    // ───────────── internals ─────────────

    private function decide(ServiceProvider $provider, ProviderStatus $to, string $action, ?string $reason = null, bool $reasonRequired = false): ServiceProvider
    {
        if ($reasonRequired) {
            $this->requireReason($reason);
        }
        $this->move($provider, $to, $reason, $action);
        $provider->forceFill(['reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'status_reason' => $reason])->save();

        return $provider->refresh();
    }

    private function move(ServiceProvider $provider, ProviderStatus $to, ?string $reason, string $action): void
    {
        $from = $provider->status;
        if (! $from->canTransitionTo($to)) {
            throw RuleViolation::of("A provider that is \"{$from->value}\" cannot be moved to \"{$to->value}\".");
        }
        $provider->forceFill(['status' => $to])->save();
        AdminAudit::record($action, 'service_provider', $provider->id, ['status' => $from->value], ['status' => $to->value], $reason);
    }

    private function requireReason(?string $reason): void
    {
        if (trim((string) $reason) === '') {
            throw RuleViolation::of('A reason is required for this decision.');
        }
    }
}
