<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Service;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BrandController extends Controller
{
    public function index(Request $request): View
    {
        $services = $this->serviceOptions();
        $serviceType = $this->resolveServiceType($request->string('service_type', 'grocery')->toString());

        $brands = Brand::query()
            ->where('service_type', $serviceType)
            ->orderBy('display_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.brands.index', compact('brands', 'services', 'serviceType'));
    }

    public function create(Request $request): View
    {
        $services = $this->serviceOptions();
        $serviceType = $this->resolveServiceType($request->string('service_type', 'grocery')->toString());

        return view('admin.brands.create', [
            'brand' => new Brand([
                'service_type' => $serviceType,
                'is_active' => true,
                'display_order' => 0,
            ]),
            'services' => $services,
            'serviceType' => $serviceType,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $brand = Brand::query()->create($this->payload($request));

        return redirect()->route('admin.brands.index', ['service_type' => $brand->service_type])->with('success', 'Brand created successfully.');
    }

    public function edit(Brand $brand): View
    {
        $services = $this->serviceOptions();
        $serviceType = $this->resolveServiceType($brand->service_type);

        return view('admin.brands.edit', compact('brand', 'services', 'serviceType'));
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $brand->update($this->payload($request, $brand));

        return redirect()->route('admin.brands.index', ['service_type' => $brand->service_type])->with('success', 'Brand updated successfully.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        $serviceType = $brand->service_type;

        MediaStorage::delete($brand->image);

        $brand->delete();

        return redirect()->route('admin.brands.index', ['service_type' => $serviceType])->with('success', 'Brand deleted successfully.');
    }

    private function payload(Request $request, ?Brand $brand = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('brands', 'slug')->where('service_type', $request->input('service_type'))->ignore($brand?->id),
            ],
            'service_type' => ['required', 'string', Rule::in(\App\Models\Service::CATEGORY_ENABLED_SLUGS)],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:4096'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');
        $validated['display_order'] = (int) ($validated['display_order'] ?? 0);

        if ($request->hasFile('image')) {
            MediaStorage::delete($brand?->image);
            $validated['image'] = $request->file('image')->store('brands', 'public');
        }

        return $validated;
    }

    private function serviceOptions()
    {
        return Service::query()
            ->whereIn('slug', Service::CATEGORY_ENABLED_SLUGS)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['name', 'slug', 'header_color']);
    }

    private function resolveServiceType(?string $serviceType): string
    {
        $serviceType = trim((string) $serviceType);

        if ($serviceType !== '' && in_array($serviceType, Service::CATEGORY_ENABLED_SLUGS, true) && Service::query()->where('slug', $serviceType)->exists()) {
            return $serviceType;
        }

        return Service::query()
            ->whereIn('slug', Service::CATEGORY_ENABLED_SLUGS)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN slug = 'grocery' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->value('slug') ?: 'grocery';
    }
}