<?php

namespace App\Http\Controllers\Admin\Panel;

use App\Http\Controllers\Controller;
use App\Models\DriverDocumentType;
use App\Models\DriverVehicleClass;
use App\Models\ParcelVehicleType;
use App\Models\RideVehicleType;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Ride & Parcel panel: what each kind of driver vehicle may do (delivery, ride tiers, parcel types) and the documents it needs.
 * One vehicle per driver, and its class decides every service the driver can work in.
 */
class DriverVehicleSetupController extends Controller
{
    // ───────────── vehicle classes ─────────────

    public function classes(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $classes = DriverVehicleClass::query()->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))->orderBy('sort_order')->orderBy('name')->get();
        $rideNames = RideVehicleType::pluck('name', 'id');
        $parcelNames = ParcelVehicleType::pluck('name', 'id');
        $docNames = DriverDocumentType::pluck('name', 'id');

        return view('panels.ride.vehicle-classes', compact('classes', 'q', 'rideNames', 'parcelNames', 'docNames'));
    }

    public function classForm(?DriverVehicleClass $vehicleClass = null)
    {
        return view('panels.ride.vehicle-class-form', [
            'c' => $vehicleClass,
            'rideTypes' => RideVehicleType::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'is_active']),
            'parcelTypes' => ParcelVehicleType::orderBy('max_weight_kg')->get(['id', 'name', 'min_weight_kg', 'max_weight_kg', 'is_active']),
            'docTypes' => DriverDocumentType::where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function classShow(DriverVehicleClass $vehicleClass)
    {
        return view('panels.ride.vehicle-class-show', ['c' => $vehicleClass, 'rides' => $vehicleClass->rideTypes(), 'parcels' => $vehicleClass->parcelTypes(), 'docs' => $vehicleClass->documentTypes()]);
    }

    private function classData(Request $request, ?DriverVehicleClass $existing = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,svg', 'max:2048'],
            'ride_vehicle_type_ids' => ['nullable', 'array'], 'ride_vehicle_type_ids.*' => ['integer', 'exists:ride_vehicle_types,id'],
            'parcel_vehicle_type_ids' => ['nullable', 'array'], 'parcel_vehicle_type_ids.*' => ['integer', 'exists:parcel_vehicle_types,id'],
            'document_type_ids' => ['nullable', 'array'], 'document_type_ids.*' => ['integer', 'exists:driver_document_types,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $slug = Str::slug($v['name']);
        if (DriverVehicleClass::where('slug', $slug)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Another vehicle class already has this name.']);
        }
        $data = [
            'name' => trim($v['name']), 'slug' => $slug,
            'allows_delivery' => $request->boolean('allows_delivery'),
            'ride_vehicle_type_ids' => array_values(array_map('intval', $v['ride_vehicle_type_ids'] ?? [])),
            'parcel_vehicle_type_ids' => array_values(array_map('intval', $v['parcel_vehicle_type_ids'] ?? [])),
            'document_type_ids' => array_values(array_map('intval', $v['document_type_ids'] ?? [])),
            'sort_order' => (int) ($v['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
        if ($request->hasFile('image')) {
            MediaStorage::delete($existing?->image);
            $data['image'] = MediaStorage::store($request->file('image'), 'vehicle-classes');
        }

        return $data;
    }

    public function classStore(Request $request): RedirectResponse
    {
        $class = DriverVehicleClass::create($this->classData($request));

        return redirect()->route('admin.ride-panel.vehicle-classes.show', $class)->with('success', 'Vehicle class created.');
    }

    public function classUpdate(Request $request, DriverVehicleClass $vehicleClass): RedirectResponse
    {
        $vehicleClass->update($this->classData($request, $vehicleClass));

        return redirect()->route('admin.ride-panel.vehicle-classes.show', $vehicleClass)->with('success', 'Vehicle class updated.');
    }

    public function classDestroy(DriverVehicleClass $vehicleClass): RedirectResponse
    {
        MediaStorage::delete($vehicleClass->image);
        $vehicleClass->delete();

        return redirect()->route('admin.ride-panel.vehicle-classes')->with('success', 'Vehicle class removed.');
    }

    // ───────────── document types ─────────────

    public function docTypes()
    {
        $used = DriverVehicleClass::all()->flatMap(fn ($c) => array_map('intval', $c->document_type_ids ?? []))->countBy();

        return view('panels.ride.document-types', ['types' => DriverDocumentType::orderBy('sort_order')->orderBy('name')->get(), 'used' => $used, 'warnDays' => \App\Console\Commands\CheckDriverVehicleDocuments::warningDays()]);
    }

    public function docSettings(Request $request): RedirectResponse
    {
        $v = $request->validate(['driver_doc_warning_days' => ['required', 'integer', 'min:1', 'max:90']]);
        \App\Models\AppSetting::setValue('driver_doc_warning_days', $v['driver_doc_warning_days']);

        return back()->with('success', 'Saved.');
    }

    public function docTypeForm(?DriverDocumentType $documentType = null)
    {
        return view('panels.ride.document-type-form', ['d' => $documentType]);
    }

    private function docData(Request $request, ?DriverDocumentType $existing = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'help' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $slug = Str::slug($v['name']);
        if (DriverDocumentType::where('slug', $slug)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Another document already has this name.']);
        }

        return [
            'name' => trim($v['name']), 'slug' => $slug, 'help' => $v['help'] ?? null, 'sort_order' => (int) ($v['sort_order'] ?? 0),
            'has_number' => $request->boolean('has_number'), 'needs_expiry' => $request->boolean('needs_expiry'), 'is_active' => $request->boolean('is_active'),
        ];
    }

    public function docTypeStore(Request $request): RedirectResponse
    {
        DriverDocumentType::create($this->docData($request));

        return redirect()->route('admin.ride-panel.document-types')->with('success', 'Document added.');
    }

    public function docTypeUpdate(Request $request, DriverDocumentType $documentType): RedirectResponse
    {
        $documentType->update($this->docData($request, $documentType));

        return redirect()->route('admin.ride-panel.document-types')->with('success', 'Document updated.');
    }

    public function docTypeDestroy(DriverDocumentType $documentType): RedirectResponse
    {
        foreach (DriverVehicleClass::all() as $class) {
            $class->update(['document_type_ids' => array_values(array_diff(array_map('intval', $class->document_type_ids ?? []), [$documentType->id]))]);
        }
        $documentType->delete();

        return redirect()->route('admin.ride-panel.document-types')->with('success', 'Document removed from every vehicle class.');
    }
}
