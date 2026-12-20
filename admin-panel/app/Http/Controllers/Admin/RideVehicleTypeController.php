<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RideVehicleType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\MediaStorage;

class RideVehicleTypeController extends Controller
{
    public function index()
    {
        $vehicleTypes = RideVehicleType::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.ride.vehicle-types.index', compact('vehicleTypes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $validated['slug'] = Str::slug($validated['name']);
        $validated['is_active'] = $request->boolean('is_active');
        $validated = $this->resolveImage($request, $validated);

        $type = RideVehicleType::create($validated);

        return $this->done($request, 'Ride vehicle type created.', $type);
    }

    public function update(Request $request, RideVehicleType $rideVehicleType): RedirectResponse
    {
        $validated = $this->validated($request);
        $validated['slug'] = Str::slug($validated['name']);
        $validated['is_active'] = $request->boolean('is_active');
        $validated = $this->resolveImage($request, $validated, $rideVehicleType);
        if ($request->boolean('remove_image') && ! $request->hasFile('image')) {
            MediaStorage::delete($rideVehicleType->image);
            $validated['image'] = null;
        }

        $rideVehicleType->update($validated);

        return $this->done($request, 'Ride vehicle type updated.', $rideVehicleType);
    }

    public function destroy(Request $request, RideVehicleType $rideVehicleType): RedirectResponse
    {
        if ($rideVehicleType->bookings()->exists()) {
            return back()->with('error', 'Rides were booked with this tier. Switch it off instead of deleting it.');
        }
        MediaStorage::delete($rideVehicleType->image);
        $rideVehicleType->delete();

        return $request->input('_return') === 'panel'
            ? redirect()->route('admin.ride-panel.ride-types')->with('success', 'Ride vehicle type removed.')
            : back()->with('success', 'Ride vehicle type removed.');
    }

    /** From the Ride & Parcel panel pages go to the tier's detail page, otherwise stay where we were. */
    private function done(Request $request, string $message, RideVehicleType $type): RedirectResponse
    {
        return $request->input('_return') === 'panel'
            ? redirect()->route('admin.ride-panel.ride-types.show', $type)->with('success', $message)
            : back()->with('success', $message);
    }

    private function resolveImage(Request $request, array $validated, ?RideVehicleType $existing = null): array
    {
        unset($validated['image_url']);
        if ($request->hasFile('image')) {
            MediaStorage::delete($existing?->image);
            $validated['image'] = MediaStorage::store($request->file('image'), 'ride-vehicles');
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
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_fare' => ['required', 'numeric', 'min:0', 'max:100000'],
            'per_km_fare' => ['required', 'numeric', 'min:0', 'max:100000'],
            'per_minute_fare' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'minimum_fare' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'icon' => ['nullable', 'string', 'max:64'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp,svg', 'max:4096'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'eta_mins' => ['nullable', 'integer', 'min:1', 'max:120'],
            'surge_multiplier' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'admin_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $data['eta_mins'] = $data['eta_mins'] ?? 5;
        $data['surge_multiplier'] = $data['surge_multiplier'] ?? 1;
        $data['capacity'] = $data['capacity'] ?? 1;
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['per_minute_fare'] = $data['per_minute_fare'] ?? 0;
        $data['minimum_fare'] = $data['minimum_fare'] ?? $data['base_fare'];

        return $data;
    }
}
