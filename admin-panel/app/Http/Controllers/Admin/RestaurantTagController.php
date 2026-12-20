<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RestaurantTag;
use App\Services\MediaStorage;
use Illuminate\Http\Request;

class RestaurantTagController extends Controller
{
    public function index()
    {
        $tags = RestaurantTag::withCount('restaurants')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.restaurant-tags.index', compact('tags'));
    }

    public function create()
    {
        return view('admin.restaurant-tags.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'image' => 'required|image|mimes:png,jpg,jpeg,webp,svg|max:4096',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        $path = MediaStorage::store($request->file('image'), 'restaurant-tags');

        RestaurantTag::create([
            'name' => $validated['name'],
            'image' => $path,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('admin.restaurant-tags.index')
            ->with('success', 'Restaurant tag created successfully.');
    }

    public function edit(RestaurantTag $restaurantTag)
    {
        return view('admin.restaurant-tags.edit', ['tag' => $restaurantTag]);
    }

    public function update(Request $request, RestaurantTag $restaurantTag)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'image' => 'nullable|image|mimes:png,jpg,jpeg,webp,svg|max:4096',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        $data = [
            'name' => $validated['name'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', false),
        ];

        if ($request->hasFile('image')) {
            $data['image'] = MediaStorage::store($request->file('image'), 'restaurant-tags');
        }

        $restaurantTag->update($data);

        return redirect()
            ->route('admin.restaurant-tags.index')
            ->with('success', 'Restaurant tag updated successfully.');
    }

    public function destroy(RestaurantTag $restaurantTag)
    {
        $restaurantTag->delete();

        return redirect()
            ->route('admin.restaurant-tags.index')
            ->with('success', 'Restaurant tag deleted successfully.');
    }
}
