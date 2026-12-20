<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CelebrationType;
use Illuminate\Http\Request;

class CelebrationTypeController extends Controller
{
    public function index()
    {
        $celebrationTypes = CelebrationType::orderBy('display_order')->get();

        return view('admin.celebration-types.index', compact('celebrationTypes'));
    }

    public function create()
    {
        return view('admin.celebration-types.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string|max:100',
            'display_order' => 'nullable|integer',
        ]);

        $validated['display_order'] = $validated['display_order'] ?? 0;

        CelebrationType::create($validated);

        return redirect()->route('admin.celebration-types.index')->with('success', 'Celebration type added successfully.');
    }


    public function show($id)
    {
        return redirect()->route('admin.celebration-types.edit', $id);
    }
    public function edit($id)
    {
        $celebrationType = CelebrationType::findOrFail($id);

        return view('admin.celebration-types.edit', compact('celebrationType'));
    }

    public function update(Request $request, $id)
    {
        $celebrationType = CelebrationType::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string|max:100',
            'display_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['display_order'] = $validated['display_order'] ?? 0;
        $validated['is_active'] = $request->boolean('is_active');

        $celebrationType->update($validated);

        return redirect()->route('admin.celebration-types.index')->with('success', 'Celebration type updated successfully.');
    }

    public function destroy($id)
    {
        $celebrationType = CelebrationType::findOrFail($id);
        $celebrationType->delete();

        return redirect()->route('admin.celebration-types.index')->with('success', 'Celebration type deleted successfully.');
    }
}
