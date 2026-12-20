<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingEvidence;
use App\Modules\ServiceBooking\Models\BookingIssue;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\EvidenceService;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Services\AvailabilityService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: marketplace bookings, the dispatch center (bookings that need a human), manual assignment and cancellation. */
class BookingAdminController extends Controller
{
    public function __construct(private DispatchService $dispatch, private BookingService $bookings, private AvailabilityService $availability)
    {
    }

    public function index(Request $request)
    {
        $q = Booking::with(['offering:id,name', 'customer:id,name', 'provider:id,display_name'])
            ->when($request->query('view') === 'ops', fn ($q) => $q->where('needs_ops', true)->whereNotIn('status', ['cancelled', 'expired', 'failed', 'closed']))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('q'), fn ($q) => $q->where('booking_number', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($request->query('q'))) . '%'))
            ->when($request->filled('from'), fn ($q) => $q->where('scheduled_at', '>=', $request->query('from') . ' 00:00:00'))
            ->when($request->filled('to'), fn ($q) => $q->where('scheduled_at', '<=', $request->query('to') . ' 23:59:59'))
            ->orderByRaw('needs_ops desc')->orderByDesc('scheduled_at');

        return view('panels.service.market.bookings', [
            'bookings' => $q->paginate(25)->withQueryString(),
            'opsCount' => Booking::where('needs_ops', true)->whereNotIn('status', ['cancelled', 'expired', 'failed', 'closed'])->count(),
            'statuses' => \App\Modules\ServiceBooking\Enums\BookingStatus::values(),
        ]);
    }

    public function show(Booking $booking)
    {
        $booking->load(['offering', 'customer:id,name,email,phone', 'provider:id,display_name,phone', 'items', 'answers', 'logs', 'offers.provider:id,display_name', 'assignments.provider:id,display_name', 'cancellation', 'activeAssignment', 'technician:id,name', 'evidence', 'issues']);

        // providers who could take it now: approved, listed, covering the address, free at that time
        $candidates = $booking->status->value === 'confirmed' || in_array($booking->status->value, ['provider_assigned', 'accepted'], true)
            ? $this->availability->eligibleProviders($booking->offering, (array) $booking->address_snapshot)
                ->map(fn (ServiceProvider $p) => ['id' => $p->id, 'name' => $p->display_name, 'free' => $this->availability->isFree($p, $booking->scheduled_at, $booking->ends_at, $booking->id)])
            : collect();
        // plus every other approved provider with the service, for deliberate overrides
        $others = ServiceProvider::where('status', 'approved')
            ->whereHas('listings', fn ($q) => $q->where('service_id', $booking->service_catalog_item_id)->where('is_active', true)->where('approval_status', 'approved'))
            ->whereNotIn('id', $candidates->pluck('id'))->get(['id', 'display_name']);

        return view('panels.service.market.booking', [
            'b' => $booking, 'candidates' => $candidates, 'others' => $others,
            'payments' => \App\Modules\ServiceBooking\Models\ServicePayment::where('booking_id', $booking->id)->orderBy('id')->get(),
            'refunds' => \App\Modules\ServiceBooking\Models\ServiceRefund::where('booking_id', $booking->id)->orderBy('id')->get(),
            'earnings' => \App\Modules\ServiceBooking\Models\ProviderEarning::where('booking_id', $booking->id)->orderBy('id')->get(),
        ]);
    }

    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        $d = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:service_providers,id'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        return $this->run(function () use ($booking, $d, $request) {
            $this->dispatch->adminAssign($booking, ServiceProvider::findOrFail($d['provider_id']), $request->user(), $d['reason'], $request->boolean('override_capacity'));

            return 'Provider assigned. They need to accept the job.';
        });
    }

    public function restartDispatch(Booking $booking): RedirectResponse
    {
        return $this->run(function () use ($booking) {
            abort_unless($booking->status->value === 'confirmed' && ! $booking->activeAssignment, 409);
            $booking->forceFill(['needs_ops' => false, 'ops_reason' => null])->save();
            // a fresh round of offers (providers who already declined stay excluded)
            $this->dispatch->start($booking->refresh());

            return $booking->fresh()->needs_ops ? 'No provider could be offered the job right now.' : 'Offers were sent to available providers.';
        });
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->run(function () use ($booking, $d, $request) {
            $this->bookings->cancel($booking, 'admin', $request->user()->id, $d['reason']);
            \App\Modules\ServiceBooking\Support\AdminAudit::record('booking.cancelled', 'service_booking', $booking->id, null, null, $d['reason']);

            return 'Booking cancelled.';
        });
    }

    /** Decide a dispute or a no-show. The note is required and goes on the audit trail. */
    public function resolveIssue(Request $request, Booking $booking, BookingIssue $issue): RedirectResponse
    {
        abort_unless((int) $issue->booking_id === (int) $booking->id, 404);
        $d = $request->validate(['outcome' => ['required', 'in:complete,cancel,close'], 'note' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->run(function () use ($issue, $d, $request) {
            app(BookingCompletionService::class)->resolve($issue, $request->user(), $d['outcome'], $d['note']);

            return 'Resolved.';
        });
    }

    /** A photo from the job, for the admin who is reviewing it. */
    public function evidenceFile(Booking $booking, BookingEvidence $evidence)
    {
        abort_unless((int) $evidence->booking_id === (int) $booking->id, 404);

        return app(EvidenceService::class)->stream($evidence);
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
