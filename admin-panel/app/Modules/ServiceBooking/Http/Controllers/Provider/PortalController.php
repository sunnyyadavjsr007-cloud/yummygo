<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\DocumentType;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderStaff;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingAssignment;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\ProviderListingService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\ProviderScheduleService;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Services\ProviderStaffService;
use App\Modules\ServiceBooking\Services\TechnicianAssignmentService;
use App\Modules\ServiceBooking\Services\TechnicianService;
use App\Modules\ServiceBooking\Support\ProviderAccess;
use App\Modules\ServiceBooking\Support\ProviderRules;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * The provider portal (responsive web). Same rules and services as the provider API; this controller only adapts
 * them to forms. Every action resolves to the signed-in user's OWN provider and checks their team-role ability.
 */
class PortalController extends Controller
{
    public function __construct(
        private ProviderOnboardingService $onboarding,
        private ProviderListingService $listings,
        private ProviderScheduleService $schedule,
        private ProviderStaffService $staff,
        private DispatchService $dispatch,
        private TechnicianService $technicians,
        private TechnicianAssignmentService $assignments,
        private \App\Modules\ServiceBooking\Finance\SettlementService $settlement,
        private \App\Modules\ServiceBooking\Finance\PayoutService $payouts,
    ) {
    }

    // ───────────── registration (public) ─────────────

    public function registerForm()
    {
        if (Auth::check() && ProviderAccess::resolve(Auth::user())) {
            return redirect()->route('provider.dashboard');
        }

        return view('provider.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $signedIn = Auth::check();
        $rules = ProviderRules::register();
        if (! $signedIn) {
            $rules += [
                'name' => ['required', 'string', 'max:120'],
                'account_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'account_phone' => ['nullable', 'string', 'max:32', Rule::unique('users', 'phone')],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ];
        }
        $d = $request->validate($rules + ['registration_number' => ['nullable', 'string', 'max:60'], 'pan_number' => ProviderRules::business()['pan_number'], 'gst_number' => ProviderRules::business()['gst_number'], 'business_address' => ['nullable', 'string', 'max:500']]);

        try {
            $provider = DB::transaction(function () use ($d, $signedIn) {
                // 'phone' is only set when given: the User model's phone mutator turns "no phone" into '', and two
                // accounts with '' would collide on the unique index.
                $user = $signedIn ? Auth::user() : User::create([
                    'name' => $d['name'], 'email' => $d['account_email'], 'password' => Hash::make($d['password']),
                ] + (filled($d['account_phone'] ?? null) ? ['phone' => $d['account_phone']] : []));
                $provider = $this->onboarding->register($user, $d);
                if (! $signedIn) {
                    Auth::login($user);
                }

                return $provider;
            });
        } catch (RuleViolation $e) {
            return back()->withErrors(['display_name' => $e->getMessage()])->withInput();
        }
        $request->session()->regenerate();

        return redirect()->route('provider.profile')->with('success', 'Welcome! Complete your details, then submit for verification.');
    }

    // ───────────── pages ─────────────

    public function dashboard()
    {
        [$p, $role] = $this->ctx('view');
        $listings = $p->listings()->get();

        return view('provider.dashboard', [
            'p' => $p, 'role' => $role,
            'steps' => $p->status->value === 'draft' || $p->status->value === 'rejected' ? $p->submitErrors() : [],
            'stats' => [
                'listings' => $listings->count(),
                'approved' => $listings->filter(fn ($l) => $l->approval_status->value === 'approved')->count(),
                'pending' => $listings->filter(fn ($l) => $l->approval_status->value === 'pending')->count(),
                'areas' => $p->serviceAreas()->count(),
                'staff' => $p->staff()->count(),
            ],
        ]);
    }

    public function profile()
    {
        [$p, $role] = $this->ctx('view');

        return view('provider.profile', ['p' => $p->load(['business', 'bank']), 'role' => $role]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('profile');
        $d = $request->validate(ProviderRules::profile(true));
        $this->onboarding->updateProfile($p, $d);
        if ($p->isBusiness() && $request->filled('legal_name')) {
            $this->onboarding->saveBusiness($p, $request->validate(ProviderRules::business()));
        }

        return back()->with('success', 'Profile saved.');
    }

    public function saveBank(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('bank');
        $this->onboarding->saveBank($p, $request->validate(ProviderRules::bank()));

        return back()->with('success', 'Bank details saved. They are verified before your first payout.');
    }

    public function documents()
    {
        // masked numbers and verification notes are for the account owner only
        [$p, $role] = $this->ctx('documents');

        return view('provider.documents', [
            'p' => $p, 'role' => $role,
            'types' => DocumentType::cases(),
            'required' => DocumentType::requiredFor($p->provider_type),
            'docs' => $p->documents()->get()->keyBy('document_type'),
        ]);
    }

    public function uploadDocument(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('documents');
        $d = $request->validate(ProviderRules::document());
        $this->onboarding->addDocument($p, DocumentType::from($d['document_type']), $request->file('file'), $d['document_number'] ?? null);

        return back()->with('success', 'Uploaded. Our team will review it.');
    }

    public function submit(): RedirectResponse
    {
        [$p] = $this->ctx('submit');

        return $this->attempt(function () use ($p) {
            $this->onboarding->submit($p);

            return 'Submitted for verification. We will review your details and get back to you.';
        });
    }

    public function services()
    {
        [$p, $role] = $this->ctx('view');

        return view('provider.services', [
            'p' => $p, 'role' => $role,
            'mine' => $p->listings()->with('offering:id,name,booking_type,min_price,max_price')->get(),
            'listable' => $this->listings->listable($p),
        ]);
    }

    public function addListing(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('services');
        $d = $request->validate(ProviderRules::listing(true));

        return $this->attempt(function () use ($p, $d) {
            $this->listings->create($p, (int) $d['service_id'], (float) $d['provider_price']);

            return 'Service added. It goes live once our team approves it.';
        });
    }

    public function updateListing(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('services');
        $listing = $p->listings()->with('offering')->findOrFail($id);
        $d = $request->validate(ProviderRules::listing(false));

        return $this->attempt(function () use ($listing, $d, $request) {
            $this->listings->update($listing, isset($d['provider_price']) ? (float) $d['provider_price'] : null, $request->boolean('is_active'));

            return 'Service updated. A changed price needs approval again.';
        });
    }

    public function removeListing(int $id): RedirectResponse
    {
        [$p] = $this->ctx('services');
        $this->listings->remove($p->listings()->findOrFail($id));

        return back()->with('success', 'Service removed.');
    }

    public function schedulePage()
    {
        [$p, $role] = $this->ctx('view');

        return view('provider.schedule', [
            'p' => $p, 'role' => $role,
            'windows' => $p->availability()->get(),
            'holidays' => $p->holidays()->where('end_at', '>=', now()->subDay())->get(),
            'areas' => ServiceArea::with('city')->where('is_active', true)->orderBy('name')->get(),
            'mine' => $p->serviceAreas()->pluck('travel_radius_km', 'area_id'),
        ]);
    }

    public function saveAvailability(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('availability');
        // the form posts one row per weekday window; blank rows are ignored
        $windows = collect($request->input('windows', []))
            ->filter(fn ($w) => ! empty($w['start_time']) && ! empty($w['end_time']))
            ->map(fn ($w) => ['weekday' => (int) $w['weekday'], 'start_time' => $w['start_time'], 'end_time' => $w['end_time'], 'is_available' => true])
            ->values()->all();
        $request->merge(['windows' => $windows]);
        $request->validate(ProviderRules::availability());

        return $this->attempt(function () use ($p, $windows) {
            $this->schedule->setAvailability($p, $windows);

            return 'Working hours saved.';
        });
    }

    public function addHoliday(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('availability');
        $d = $request->validate(ProviderRules::holiday());

        return $this->attempt(function () use ($p, $d) {
            $this->schedule->addHoliday($p, $d['start_at'], $d['end_at'], $d['reason'] ?? null);

            return 'Time off added.';
        });
    }

    public function removeHoliday(int $id): RedirectResponse
    {
        [$p] = $this->ctx('availability');
        $p->holidays()->whereKey($id)->delete();

        return back()->with('success', 'Time off removed.');
    }

    public function saveAreas(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('areas');
        $ids = $request->validate(['areas' => ['nullable', 'array'], 'areas.*' => ['integer']])['areas'] ?? [];
        $radius = (array) $request->input('radius', []);
        $rows = collect($ids)->map(fn ($id) => ['area_id' => (int) $id, 'travel_radius_km' => isset($radius[$id]) && $radius[$id] !== '' ? (int) $radius[$id] : null])->all();

        return $this->attempt(function () use ($p, $rows) {
            $this->schedule->setAreas($p, $rows);

            return 'Service areas saved.';
        });
    }

    public function staffPage()
    {
        [$p, $role] = $this->ctx('staff');

        return view('provider.staff', ['p' => $p, 'role' => $role, 'team' => $p->staff()->with('user:id,name,email,phone')->get()]);
    }

    public function addStaff(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('staff');
        $d = $request->validate(ProviderRules::staff());

        return $this->attempt(function () use ($p, $d) {
            $this->staff->add($p, $d['identifier'], $d['staff_role']);

            return 'Team member added.';
        });
    }

    public function removeStaff(int $id): RedirectResponse
    {
        [$p] = $this->ctx('staff');
        $this->staff->remove(ServiceProviderStaff::where('provider_id', $p->id)->findOrFail($id));

        return back()->with('success', 'Team member removed.');
    }

    // ───────────── booking requests and my bookings ─────────────

    public function requests()
    {
        [$p, $role] = $this->ctx('bookings');
        $offers = DispatchOffer::where('provider_id', $p->id)->where('response_status', 'offered')->where('expires_at', '>', now())
            ->with('booking.offering:id,name,booking_type')->orderBy('expires_at')->get();

        return view('provider.requests', ['p' => $p, 'role' => $role, 'offers' => $offers]);
    }

    public function acceptOffer(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('bookings');
        $offer = DispatchOffer::where('provider_id', $p->id)->findOrFail($id);

        return $this->attempt(function () use ($offer, $request) {
            $this->dispatch->accept($offer, $request->user());

            return 'Job accepted. The customer details are in My bookings.';
        });
    }

    public function rejectOffer(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('bookings');
        $offer = DispatchOffer::where('provider_id', $p->id)->findOrFail($id);

        return $this->attempt(function () use ($offer, $request) {
            $this->dispatch->reject($offer, $request->user(), $request->input('reason'));

            return 'Declined.';
        });
    }

    public function bookings()
    {
        [$p, $role] = $this->ctx('bookings');
        $ids = BookingAssignment::where('provider_id', $p->id)->pluck('booking_id');
        $all = Booking::whereIn('id', $ids)->with(['offering:id,name', 'customer:id,name,phone', 'items', 'technician:id,name'])->orderBy('scheduled_at')->get();
        $mine = $all->filter(fn ($b) => (int) $b->provider_id === $p->id && ! $b->status->isTerminal());

        $options = $this->assignments->optionsFor($mine->filter(fn ($b) => in_array($b->status->value, ['provider_assigned', 'accepted'], true)));

        return view('provider.bookings', [
            'p' => $p, 'role' => $role, 'options' => $options, 'canAssign' => ProviderAccess::allows($role, 'bookings'),
            'upcoming' => $mine->values(),
            'past' => $all->reject(fn ($b) => $mine->contains('id', $b->id))->sortByDesc('scheduled_at')->values(),
        ]);
    }

    public function acceptBooking(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('bookings');
        $b = Booking::where('provider_id', $p->id)->findOrFail($id);

        return $this->attempt(function () use ($b, $p, $request) {
            $this->dispatch->acceptAssignment($b, $p, $request->user());

            return 'Job accepted.';
        });
    }

    public function handBack(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('bookings');
        $b = Booking::where('provider_id', $p->id)->findOrFail($id);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];

        return $this->attempt(function () use ($b, $p, $request, $reason) {
            $this->dispatch->release($b, $p, $request->user(), $reason);

            return 'The job was handed back and will be offered to other providers.';
        });
    }

    public function assignTechnician(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('bookings');
        $b = Booking::where('provider_id', $p->id)->findOrFail($id);
        $d = $request->validate(['technician_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:255']]);
        $tech = ServiceTechnician::where('provider_id', $p->id)->findOrFail($d['technician_id']);

        return $this->attempt(function () use ($b, $tech, $request, $d) {
            $this->assignments->assign($b, $tech, $request->user(), 'provider', $d['reason'] ?? null);

            return "{$tech->name} will do this job.";
        });
    }

    // ───────────── reviews ─────────────

    public function reviews()
    {
        [$p, $role] = $this->ctx('view');

        return view('provider.reviews', [
            'p' => $p, 'role' => $role,
            'reviews' => \App\Modules\ServiceBooking\Models\ServiceReview::where('provider_id', $p->id)->with(['customer:id,name', 'booking:id,booking_number'])->orderByDesc('id')->paginate(20),
        ]);
    }

    public function replyReview(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('view');
        $d = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:500']]);
        $review = \App\Modules\ServiceBooking\Models\ServiceReview::where('provider_id', $p->id)->findOrFail($id);

        return $this->attempt(function () use ($review, $p, $d) {
            app(\App\Modules\ServiceBooking\Services\ReviewService::class)->reply($review, $p, $d['reply']);

            return 'Reply saved.';
        });
    }

    // ───────────── earnings and payouts ─────────────

    public function earnings()
    {
        [$p, $role] = $this->ctx('finance');

        return view('provider.earnings', [
            'p' => $p, 'role' => $role,
            'balance' => $this->settlement->balance($p),
            'minimum' => $this->payouts->minimumMinor(),
            'items' => \App\Modules\ServiceBooking\Models\ProviderEarning::where('provider_id', $p->id)->with('booking:id,booking_number')->orderByDesc('id')->paginate(25),
            'payouts' => \App\Modules\ServiceBooking\Models\ProviderPayout::where('provider_id', $p->id)->orderByDesc('id')->limit(20)->get(),
            'bank' => $p->bank,
        ]);
    }

    public function requestPayout(): RedirectResponse
    {
        [$p] = $this->ctx('finance');

        return $this->attempt(function () use ($p) {
            $this->payouts->request($p);

            return 'Payout requested. It will be paid to your verified bank account.';
        });
    }

    // ───────────── technicians ─────────────

    public function techniciansPage()
    {
        [$p, $role] = $this->ctx('technicians');

        return view('provider.technicians', [
            'p' => $p, 'role' => $role,
            'technicians' => $p->technicians()->with(['services:id,name', 'availability', 'user:id,email,phone'])->orderBy('name')->get(),
            'offered' => $p->listings()->with('offering:id,name')->where('is_active', true)->get()->map(fn ($l) => $l->offering)->filter()->unique('id')->values(),
            'selfAdded' => $p->technicians()->where('user_id', $p->user_id)->exists(),
            'isOwner' => $role === 'owner',
        ]);
    }

    public function addTechnician(Request $request): RedirectResponse
    {
        [$p] = $this->ctx('technicians');
        $d = $request->validate(ProviderRules::technician());

        return $this->attempt(function () use ($p, $d) {
            $this->technicians->add($p, $d['identifier'], $d);

            return 'Technician added. They can now sign in to the technician app with their account.';
        });
    }

    public function addSelfAsTechnician(): RedirectResponse
    {
        [$p, $role] = $this->ctx('technicians');
        abort_unless($role === 'owner', 403, 'Only the account owner can do this.');

        return $this->attempt(function () use ($p) {
            $this->technicians->addSelf($p);

            return 'You are set up as a technician. Use the technician app to work on your jobs.';
        });
    }

    public function updateTechnician(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('technicians');
        $t = $p->technicians()->findOrFail($id);
        $request->merge(['service_ids' => array_map('intval', (array) $request->input('service_ids', []))]);
        $d = $request->validate(ProviderRules::technicianUpdate());

        return $this->attempt(function () use ($t, $d) {
            $this->technicians->update($t, $d);
            $this->technicians->setSkills($t, $d['service_ids'] ?? []);

            return 'Technician saved.';
        });
    }

    public function saveTechnicianHours(Request $request, int $id): RedirectResponse
    {
        [$p] = $this->ctx('technicians');
        $t = $p->technicians()->findOrFail($id);
        $windows = collect($request->input('windows', []))
            ->filter(fn ($w) => ! empty($w['start_time']) && ! empty($w['end_time']))
            ->map(fn ($w) => ['weekday' => (int) $w['weekday'], 'start_time' => $w['start_time'], 'end_time' => $w['end_time'], 'is_available' => true])
            ->values()->all();
        $request->merge(['windows' => $windows]);
        $request->validate(ProviderRules::availability());

        return $this->attempt(function () use ($t, $windows) {
            $this->technicians->setAvailability($t, $windows);

            return 'Working hours saved.';
        });
    }

    // ───────────── helpers ─────────────

    /** @return array{0: ServiceProvider, 1: string} */
    private function ctx(string $ability): array
    {
        $ctx = ProviderAccess::resolve(Auth::user());
        if (! $ctx) {
            abort(redirect()->route('provider.register')->with('error', 'Create your provider profile first.'));
        }
        abort_unless(ProviderAccess::allows($ctx['role'], $ability), 403, 'Your team role does not allow this.');

        return [$ctx['provider'], $ctx['role']];
    }

    private function attempt(callable $fn): RedirectResponse
    {
        try {
            return back()->with('success', $fn());
        } catch (RuleViolation $e) {
            return back()->with('error', implode(' ', $e->errors));
        }
    }
}
