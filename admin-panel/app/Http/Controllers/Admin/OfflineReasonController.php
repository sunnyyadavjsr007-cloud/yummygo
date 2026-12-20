<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfflineReason;
use Illuminate\Http\Request;

class OfflineReasonController extends Controller
{
    public function index()
    {
        $reasons = OfflineReason::orderBy('created_at', 'desc')->get();

        return view('admin.offline-reasons.index', compact('reasons'));
    }

    public function create()
    {
        return view('admin.offline-reasons.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'sub_reasons' => 'nullable|array',
            'sub_reasons.*' => 'nullable|string|max:255',
        ]);

        $validated['sub_reasons'] = collect($validated['sub_reasons'] ?? [])
            ->filter(fn ($value) => filled($value))
            ->values()
            ->all();

        OfflineReason::create($validated);

        return redirect()->route('admin.offline-reasons.index')->with('success', 'Offline reason added successfully.');
    }


    public function show($id)
    {
        return redirect()->route('admin.offline-reasons.edit', $id);
    }
    public function edit($id)
    {
        $reason = OfflineReason::findOrFail($id);

        return view('admin.offline-reasons.edit', compact('reason'));
    }

    public function update(Request $request, $id)
    {
        $reason = OfflineReason::findOrFail($id);

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'sub_reasons' => 'nullable|array',
            'sub_reasons.*' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['sub_reasons'] = collect($validated['sub_reasons'] ?? [])
            ->filter(fn ($value) => filled($value))
            ->values()
            ->all();
        $validated['is_active'] = $request->boolean('is_active');

        $reason->update($validated);

        return redirect()->route('admin.offline-reasons.index')->with('success', 'Offline reason updated successfully.');
    }

    public function destroy($id)
    {
        $reason = OfflineReason::findOrFail($id);
        $reason->delete();

        return redirect()->route('admin.offline-reasons.index')->with('success', 'Offline reason deleted successfully.');
    }
}
