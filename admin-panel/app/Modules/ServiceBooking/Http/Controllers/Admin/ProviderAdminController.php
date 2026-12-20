<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderBankAccount;
use App\Modules\ServiceBooking\Models\ServiceProviderDocument;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Services\ProviderListingService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin: provider management and verification (KYC review, approval, suspension, listing approval). */
class ProviderAdminController extends Controller
{
    public function __construct(private ProviderOnboardingService $onboarding, private ProviderListingService $listings)
    {
    }

    public function index(Request $request)
    {
        $providers = ServiceProvider::with('user:id,name')
            ->withCount(['listings', 'documents'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('provider_type', $request->query('type')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $request->query('q')) . '%';
                $q->where(fn ($w) => $w->where('display_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderByRaw("case status when 'submitted' then 0 when 'under_review' then 1 else 2 end")
            ->latest('id')
            ->paginate(25)->withQueryString();

        return view('panels.service.market.providers', [
            'providers' => $providers,
            'counts' => ServiceProvider::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function show(ServiceProvider $provider)
    {
        $provider->load(['user:id,name,email,phone', 'business', 'bank', 'documents', 'listings.offering:id,name,booking_type,min_price,max_price', 'serviceAreas.area.city', 'staff.user:id,name,email']);

        return view('panels.service.market.provider', [
            'p' => $provider,
            'approveErrors' => $provider->approveErrors(),
            'log' => DB::table('service_admin_activity_logs')->where('subject_type', 'service_provider')->where('subject_id', $provider->id)->latest('id')->limit(15)->get(),
        ]);
    }

    /** One endpoint for every account decision: review | approve | reject | suspend | deactivate | reactivate. */
    public function decide(Request $request, ServiceProvider $provider, string $action): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->run(function () use ($provider, $action, $reason) {
            match ($action) {
                'review' => $this->onboarding->startReview($provider),
                'approve' => $this->onboarding->approve($provider),
                'reject' => $this->onboarding->reject($provider, (string) $reason),
                'suspend' => $this->onboarding->suspend($provider, (string) $reason),
                'deactivate' => $this->onboarding->deactivate($provider, (string) $reason),
                'reactivate' => $this->onboarding->reactivate($provider, $reason),
                default => abort(404),
            };

            return 'Provider updated.';
        });
    }

    public function document(ServiceProviderDocument $document): StreamedResponse
    {
        // reached only through a short-lived signed link; the file stays on the private disk
        abort_unless(Storage::disk(ProviderOnboardingService::DISK)->exists($document->file_path), 404);

        return Storage::disk(ProviderOnboardingService::DISK)->response($document->file_path, $document->original_name ?: null, ['Cache-Control' => 'private, no-store']);
    }

    public function documentDecision(Request $request, ServiceProviderDocument $document, string $decision): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->run(function () use ($document, $decision, $reason) {
            $decision === 'verify' ? $this->onboarding->verifyDocument($document) : $this->onboarding->rejectDocument($document, (string) $reason);

            return $decision === 'verify' ? 'Document verified.' : 'Document rejected.';
        });
    }

    public function bankDecision(Request $request, ServiceProviderBankAccount $bank, string $decision): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->run(function () use ($bank, $decision, $reason) {
            $decision === 'verify' ? $this->onboarding->verifyBank($bank) : $this->onboarding->rejectBank($bank, (string) $reason);

            return $decision === 'verify' ? 'Bank account verified.' : 'Bank account rejected.';
        });
    }

    public function listingDecision(Request $request, ServiceProviderService $listing, string $decision): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->run(function () use ($listing, $decision, $reason) {
            match ($decision) {
                'approve' => $this->listings->approve($listing),
                'reject' => $this->listings->reject($listing, (string) $reason),
                'suspend' => $this->listings->suspend($listing, (string) $reason),
                default => abort(404),
            };

            return 'Listing updated.';
        });
    }

    private function run(callable $fn): RedirectResponse
    {
        try {
            return back()->with('success', $fn());
        } catch (RuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
