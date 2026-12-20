<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Restaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $serviceType = $request->input('service_type', 'all');
        $status = $request->input('status', 'all');
        $storeId = $request->integer('store_id') ?: null;

        $reviews = Review::query()
            ->with(['user', 'restaurant', 'order', 'menuItem'])
            ->whereHas('restaurant', function ($query) use ($serviceType, $storeId) {
                if (in_array($serviceType, ['food', 'grocery'], true)) {
                    $query->where('service_type', $serviceType);
                }
                if ($storeId) {
                    $query->whereKey($storeId);
                }
            })
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($request->integer('menu_item_id'), fn ($query, $id) => $query->where('menu_item_id', $id))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $stores = Restaurant::query()
            ->when(in_array($serviceType, ['food', 'grocery'], true), fn ($query) => $query->where('service_type', $serviceType))
            ->orderBy('name')
            ->get(['id', 'name', 'service_type']);

        return view('admin.reviews.index', compact('reviews', 'stores', 'serviceType', 'status', 'storeId'));
    }

    public function updateStatus(Request $request, Review $review): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,approved,rejected',
        ]);

        $review->update([
            'status' => $validated['status'],
            'is_verified' => $validated['status'] === 'approved',
        ]);

        return back()->with('success', 'Review status updated.');
    }
}
