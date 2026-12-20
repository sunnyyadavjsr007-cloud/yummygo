<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Models\ServiceReview;
use App\Modules\ServiceBooking\Services\ReviewService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: reviews. Hide one that breaks the rules (with a reason), or restore it. */
class ReviewAdminController extends Controller
{
    public function __construct(private ReviewService $reviews)
    {
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $rows = ServiceReview::with(['customer:id,name', 'provider:id,display_name', 'booking:id,booking_number'])
            ->when($request->query('status') === 'hidden', fn ($w) => $w->where('status', 'hidden'))
            ->when($request->query('status') === 'published', fn ($w) => $w->where('status', 'published'))
            ->when($request->query('low'), fn ($w) => $w->where('rating', '<=', 2))
            ->when($request->filled('rating'), fn ($w) => $w->where('rating', (int) $request->query('rating')))
            ->when($request->filled('provider'), fn ($w) => $w->where('provider_id', (int) $request->query('provider')))
            ->when($q !== '', fn ($w) => $w->where('comment', 'like', "%{$q}%"))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('panels.service.market.reviews', [
            'rows' => $rows, 'q' => $q, 'f' => $request->only(['status', 'rating', 'provider', 'low']),
            'providers' => \App\Modules\ServiceBooking\Models\ServiceProvider::orderBy('display_name')->get(['id', 'display_name']),
            'kpi' => [
                'total' => ServiceReview::count(), 'avg' => ServiceReview::where('status', 'published')->avg('rating'),
                'low' => ServiceReview::where('status', 'published')->where('rating', '<=', 2)->count(), 'hidden' => ServiceReview::where('status', 'hidden')->count(),
            ],
        ]);
    }

    public function show(ServiceReview $review)
    {
        return view('panels.service.market.review-show', ['r' => $review->load(['customer:id,name', 'provider:id,display_name', 'booking:id,booking_number'])]);
    }

    public function moderate(Request $request, ServiceReview $review): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:published,hidden'], 'note' => ['nullable', 'string', 'max:255']]);
        try {
            $this->reviews->moderate($review, $request->user(), $d['status'], (string) ($d['note'] ?? ''));
        } catch (RuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.service-panel.market.reviews.show', $review)->with('success', $d['status'] === 'hidden' ? 'Review hidden. Ratings were updated.' : 'Review restored. Ratings were updated.');
    }
}
