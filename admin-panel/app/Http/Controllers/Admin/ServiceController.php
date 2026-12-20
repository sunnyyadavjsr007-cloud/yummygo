<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    public function index()
    {
        $services = Service::whereIn('slug', Service::CORE_SLUGS)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.services.index', compact('services'));
    }

    /** The four verticals are hardcoded: no create / delete from the UI. */
    public function create()
    {
        return redirect()->route('admin.services.index')->with('error', 'The four services are fixed. Use Enable/Disable to control them.');
    }

    public function store(Request $request)
    {
        return $this->create();
    }

    public function edit(Service $service)
    {
        abort_unless(in_array($service->slug, Service::CORE_SLUGS, true), 404);

        return view('admin.services.edit', compact('service'));
    }

    public function update(Request $request, Service $service)
    {
        abort_unless(in_array($service->slug, Service::CORE_SLUGS, true), 404);
        $validated = $this->validatedData($request, $service);
        // Name and slug are fixed by the platform; only presentation fields are editable.
        unset($validated['name'], $validated['slug']);
        $service->update($validated);

        return redirect()->route('admin.services.index')->with('success', 'Service updated.');
    }

    public function destroy(Service $service)
    {
        return back()->withErrors(['service' => 'Core services cannot be deleted. Use Enable/Disable instead.']);
    }

    public function toggleActive(Service $service)
    {
        abort_unless(in_array($service->slug, Service::CORE_SLUGS, true), 404);
        $service->update(['is_active' => ! $service->is_active]);

        return back()->with('success', "{$service->name} is now " . ($service->is_active ? 'enabled' : 'disabled') . '.');
    }

    /** The service the customer app opens on first. */
    public function setDefault(Service $service)
    {
        abort_unless(in_array($service->slug, Service::CORE_SLUGS, true), 404);
        if (! $service->is_active) {
            return back()->withErrors(['service' => 'Enable ' . $service->name . ' before making it the default screen.']);
        }
        \App\Models\AppSetting::setValue('default_service', $service->slug);

        return back()->with('success', $service->name . ' is now the default screen of the app.');
    }

    private function validatedData(Request $request, ?Service $service = null): array
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80', 'alpha_dash'],
            'header_label' => ['nullable', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:60'],
            'header_icon' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,svg', 'max:2048'],
            'remove_header_icon' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'header_visible' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['name'] = $validated['name'] ?? $service?->name;
        $validated['slug'] = $service?->slug ?? Str::slug((string) ($validated['slug'] ?? ''));
        $validated['header_label'] = trim((string) ($validated['header_label'] ?? '')) ?: null;
        $validated['tagline'] = trim((string) ($validated['tagline'] ?? '')) ?: null;
        // The colour is no longer edited here (Home Layout Builder → header look). New services get a neutral default.
        if (! $service) {
            $validated['header_color'] = '#0D7FDB';
        }
        $validated['header_visible'] = $request->boolean('header_visible');
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        unset($validated['header_icon'], $validated['remove_header_icon']);

        if ($request->boolean('remove_header_icon') && $service) {
            $this->deleteHeaderIcon($service);
            $validated['header_icon'] = null;
        }

        if ($request->hasFile('header_icon')) {
            if ($service) {
                $this->deleteHeaderIcon($service);
            }

            $validated['header_icon'] = $request->file('header_icon')->store('services/header-icons', 'public');
        }

        return $validated;
    }

    private function deleteHeaderIcon(Service $service): void
    {
        if (! $service->header_icon || Str::startsWith($service->header_icon, ['http://', 'https://', 'data:'])) {
            return;
        }

        Storage::disk('public')->delete($service->header_icon);
    }
}