<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ParcelVehicleType;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ParcelVehicleTypeController extends Controller
{
    public function index()
    {
        $vehicleTypes = ParcelVehicleType::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.parcel.vehicle-types.index', compact('vehicleTypes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $validated['slug'] = Str::slug($validated['name']);
        $validated['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
        $validated = $this->tidy($request, $validated);
        $validated = $this->resolveImage($request, $validated);

        $type = ParcelVehicleType::create($validated);

        return $this->done($request, 'Parcel vehicle type created.', $type);
    }

    public function update(Request $request, ParcelVehicleType $parcelVehicleType): RedirectResponse
    {
        $validated = $this->validated($request);
        $validated['slug'] = Str::slug($validated['name']);
        $validated['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
        $validated = $this->tidy($request, $validated);
        $validated = $this->resolveImage($request, $validated, $parcelVehicleType);

        if ($request->boolean('remove_image') && ! $request->hasFile('image')) {
            MediaStorage::delete($parcelVehicleType->image);
            $validated['image'] = null;
        }
        $parcelVehicleType->update($validated);

        return $this->done($request, 'Parcel vehicle type updated.', $parcelVehicleType);
    }

    public function destroy(Request $request, ParcelVehicleType $parcelVehicleType): RedirectResponse
    {
        if (\App\Models\ParcelOrder::where('parcel_vehicle_type_id', $parcelVehicleType->id)->exists() || \DB::table('driver_parcel_vehicle_types')->where('parcel_vehicle_type_id', $parcelVehicleType->id)->exists()) {
            return back()->with('error', 'Parcels were booked, or drivers were approved, with this vehicle. Switch it off instead of deleting it.');
        }
        MediaStorage::delete($parcelVehicleType->image);
        $parcelVehicleType->delete();

        return $request->input('_return') === 'panel'
            ? redirect()->route('admin.ride-panel.parcel-types')->with('success', 'Parcel vehicle type removed.')
            : back()->with('success', 'Parcel vehicle type removed.');
    }

    private function done(Request $request, string $message, ParcelVehicleType $type): RedirectResponse
    {
        return $request->input('_return') === 'panel'
            ? redirect()->route('admin.ride-panel.parcel-types.show', $type)->with('success', $message)
            : back()->with('success', $message);
    }

    /** Empty optional numbers become their defaults, and the loading charge only counts when loading help is on. */
    private function tidy(Request $request, array $v): array
    {
        $v['min_weight_kg'] = $v['min_weight_kg'] ?? 0;
        $v['weight_tolerance_percent'] = $v['weight_tolerance_percent'] ?? 0;
        $v['free_waiting_minutes'] = $v['free_waiting_minutes'] ?? 0;
        $v['waiting_charge_per_min'] = $v['waiting_charge_per_min'] ?? 0;
        $v['loading_help_available'] = $request->boolean('loading_help_available');
        $v['loading_help_charge'] = $v['loading_help_available'] ? ($v['loading_help_charge'] ?? 0) : 0;

        return $v;
    }

    private function resolveImage(Request $request, array $validated, ?ParcelVehicleType $existing = null): array
    {
        unset($validated['image_url']);

        if ($request->hasFile('image')) {
            MediaStorage::delete($existing?->image);
            $validated['image'] = MediaStorage::store($request->file('image'), 'parcel-vehicles');
        } elseif ($request->filled('image_url')) {
            MediaStorage::delete($existing?->image);
            $validated['image'] = (string) $request->input('image_url');
        } else {
            unset($validated['image']);
        }

        return $validated;
    }
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:64'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp,svg', 'max:4096'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'max_weight_kg' => ['required', 'numeric', 'min:1', 'max:100000'],
            'min_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:100000', 'lt:max_weight_kg'],
            'max_length_cm' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'max_width_cm' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'max_height_cm' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'extra_weight_rate' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'weight_tolerance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'free_waiting_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'waiting_charge_per_min' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'loading_help_charge' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'base_fare' => ['required', 'numeric', 'min:0', 'max:100000'],
            'per_km_fare' => ['required', 'numeric', 'min:0', 'max:100000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }
}

