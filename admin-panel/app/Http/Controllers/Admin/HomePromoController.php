<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GlobalMenuCategory;
use App\Models\HomePromo;
use App\Models\MasterMenuItem;
use App\Models\Service;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HomePromoController extends Controller
{
    public function index(Request $request): View
    {
        $serviceType = $this->resolveServiceType($request->string('service_type', 'grocery')->toString());

        return view('admin.home-promos.index', [
            'promos' => HomePromo::query()
                ->where('service_type', $serviceType)
                ->orderBy('display_order')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString(),
            'serviceType' => $serviceType,
            'services' => $this->serviceOptions(),
        ]);
    }

    public function create(Request $request): View
    {
        $serviceType = $this->resolveServiceType($request->string('service_type', 'grocery')->toString());

        return view('admin.home-promos.create', $this->formData(new HomePromo([
            'service_type' => $serviceType,
            'display_order' => 0,
            'is_active' => true,
            'category_ids' => [],
            'menu_item_ids' => [],
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->payload($request);
        $payload['promo_image'] = $request->hasFile('promo_image')
            ? $request->file('promo_image')->store('home-promos', 'public')
            : null;

        HomePromo::query()->create($payload);

        return redirect()->route('admin.home-promos.index', ['service_type' => $payload['service_type']])
            ->with('success', 'Home promo created successfully.');
    }

    public function edit(HomePromo $homePromo): View
    {
        return view('admin.home-promos.edit', $this->formData($homePromo));
    }

    public function update(Request $request, HomePromo $homePromo): RedirectResponse
    {
        $payload = $this->payload($request, $homePromo);

        if ($request->boolean('remove_promo_image') && $homePromo->promo_image) {
            MediaStorage::delete($homePromo->promo_image);
            $payload['promo_image'] = null;
        }

        if ($request->hasFile('promo_image')) {
            MediaStorage::delete($homePromo->promo_image);
            $payload['promo_image'] = $request->file('promo_image')->store('home-promos', 'public');
        }

        $homePromo->update($payload);

        return redirect()->route('admin.home-promos.index', ['service_type' => $payload['service_type']])
            ->with('success', 'Home promo updated successfully.');
    }

    public function destroy(HomePromo $homePromo): RedirectResponse
    {
        $serviceType = $homePromo->service_type;
        MediaStorage::delete($homePromo->promo_image);
        $homePromo->delete();

        return redirect()->route('admin.home-promos.index', ['service_type' => $serviceType])
            ->with('success', 'Home promo deleted successfully.');
    }

    public function toggle(HomePromo $homePromo): RedirectResponse
    {
        $homePromo->update(['is_active' => ! $homePromo->is_active]);

        return back()->with('success', 'Home promo status updated.');
    }

    private function payload(Request $request, ?HomePromo $homePromo = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'service_type' => ['required', 'string', Rule::exists('services', 'slug')],
            'promo_image' => [$homePromo?->exists ? 'nullable' : 'required', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:global_menu_categories,id'],
            'menu_item_ids' => ['nullable', 'array'],
            'menu_item_ids.*' => ['integer', 'exists:master_menu_items,id'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'remove_promo_image' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $validated['name'],
            'service_type' => $validated['service_type'],
            'category_ids' => array_values(array_map('intval', $validated['category_ids'] ?? [])),
            'menu_item_ids' => array_values(array_map('intval', $validated['menu_item_ids'] ?? [])),
            'display_order' => (int) ($validated['display_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function formData(HomePromo $homePromo): array
    {
        $serviceType = $this->resolveServiceType((string) $homePromo->service_type);

        return [
            'homePromo' => $homePromo,
            'serviceType' => $serviceType,
            'services' => $this->serviceOptions(),
            'globalCategories' => GlobalMenuCategory::query()
                ->active()
                ->where('service_type', $serviceType)
                ->parents()
                ->with(['children' => fn ($query) => $query->active()])
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'parent_id', 'name', 'display_order', 'is_active']),
            'menuItems' => MasterMenuItem::query()
                ->where('service_type', $serviceType)
                ->orderBy('category_name')
                ->orderBy('subcategory_name')
                ->orderBy('name')
                ->get(['id', 'name', 'global_category_id', 'global_subcategory_id', 'category_name', 'subcategory_name', 'is_active']),
        ];
    }

    private function resolveServiceType(string $serviceType): string
    {
        $serviceType = trim($serviceType) ?: 'grocery';

        return Service::query()->where('slug', $serviceType)->exists()
            ? $serviceType
            : (Service::query()->where('slug', 'grocery')->exists() ? 'grocery' : 'food');
    }

    private function serviceOptions()
    {
        return Service::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'header_color', 'is_active']);
    }
}