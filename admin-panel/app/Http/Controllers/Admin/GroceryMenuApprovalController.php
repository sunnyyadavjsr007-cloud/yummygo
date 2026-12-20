<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use Illuminate\Http\Request;

class GroceryMenuApprovalController extends Controller
{
    public function index()
    {
        $items = MenuItem::query()
            ->with(['restaurant', 'category'])
            ->whereHas('restaurant', fn ($query) => $query->where('service_type', 'grocery'))
            ->where('item_source', 'custom')
            ->where('approval_status', 'pending')
            ->latest()
            ->paginate(25);

        return view('admin.grocery-menu-approvals.index', compact('items'));
    }

    public function update(Request $request, MenuItem $menuItem)
    {
        abort_unless($menuItem->restaurant?->service_type === 'grocery', 404);
        $validated = $request->validate(['approval_status' => 'required|in:approved,rejected']);
        $menuItem->update([
            'approval_status' => $validated['approval_status'],
            'is_available' => $validated['approval_status'] === 'approved',
        ]);

        return back()->with('success', 'Hyperdash item status updated.');
    }
}
