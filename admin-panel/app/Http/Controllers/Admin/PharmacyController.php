<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\PrescriptionFile;
use App\Models\PrescriptionRequest;
use App\Models\Restaurant;
use App\Services\PrescriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

class PharmacyController extends Controller
{
    /** key => [label, default, help] for the pharmacy settings form. */
    public const SETTINGS = [
        'pharmacy_broadcast_radius_km' => ['Broadcast radius (km)', 5, 'Verified pharmacies within this distance receive a new prescription.'],
        'pharmacy_widen_radius_km' => ['Widened radius (km)', 10, 'Used when no pharmacy has quoted within the SLA.'],
        'pharmacy_sla_minutes' => ['Quote SLA (minutes)', 10, 'Wait this long for a first quote before widening the radius.'],
        'pharmacy_request_ttl_minutes' => ['Request validity (minutes)', 180, 'An unanswered prescription request expires after this.'],
        'pharmacy_max_quote_validity_minutes' => ['Max quote validity (minutes)', 120, 'Upper limit a pharmacist can set for how long a quote stays open.'],
        'pharmacy_cod_max_amount' => ['COD limit', 0, 'Maximum order value payable by cash on delivery. 0 = no limit.'],
        'pharmacy_max_files' => ['Max files per prescription', 5, 'Photos or PDFs a customer can attach.'],
        'pharmacy_rx_retention_days' => ['Prescription retention (days)', 90, 'Files are deleted after this. Confirm the period required by your local law.'],
    ];

    public function pharmacies(Request $request)
    {
        $status = $request->query('status', 'pending');

        $query = Restaurant::with('owner')
            ->where(fn ($q) => $q->where('service_type', 'pharmacy')->orWhereNotNull('drug_license_number'));

        if ($status === 'verified') {
            $query->whereNotNull('pharmacy_verified_at');
        } elseif ($status === 'pending') {
            $query->whereNull('pharmacy_verified_at');
        }

        $pharmacies = $query->latest()->paginate(20)->withQueryString();
        $counts = [
            'pending' => Restaurant::where('service_type', 'pharmacy')->whereNull('pharmacy_verified_at')->count(),
            'verified' => Restaurant::whereNotNull('pharmacy_verified_at')->count(),
        ];

        return view('admin.pharmacy.pharmacies', compact('pharmacies', 'status', 'counts'));
    }

    public function approve(Request $request, Restaurant $restaurant)
    {
        $data = $request->validate([
            'drug_license_number' => 'required|string|max:100',
            'pharmacist_name' => 'required|string|max:150',
            'pharmacist_registration_no' => 'nullable|string|max:100',
        ]);

        $restaurant->update($data + ['service_type' => 'pharmacy', 'pharmacy_verified_at' => now()]);

        Role::findOrCreate('pharmacist', 'web');
        $restaurant->owner?->assignRole('pharmacist');

        return back()->with('success', "{$restaurant->name} is now a verified pharmacy.");
    }

    public function revoke(Restaurant $restaurant)
    {
        $restaurant->update(['pharmacy_verified_at' => null]);

        return back()->with('success', "Pharmacy approval removed for {$restaurant->name}.");
    }

    public function prescriptions(Request $request)
    {
        $query = PrescriptionRequest::with('customer')->withCount(['targets', 'quotes', 'files']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('q')) {
            $term = '%' . $request->q . '%';
            $query->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('patient_name', 'like', $term));
        }

        $prescriptions = $query->latest()->paginate(20)->withQueryString();
        $statuses = PrescriptionRequest::query()->select('status')->distinct()->pluck('status');

        return view('admin.pharmacy.prescriptions', compact('prescriptions', 'statuses'));
    }

    public function showPrescription(PrescriptionRequest $prescription)
    {
        $prescription->load(['customer', 'files', 'targets.restaurant', 'quotes.items', 'quotes.restaurant', 'events', 'order']);

        return view('admin.pharmacy.prescription-show', compact('prescription'));
    }

    public function file(PrescriptionFile $file)
    {
        abort_unless(Storage::disk(PrescriptionService::DISK)->exists($file->path), 404);

        return Storage::disk(PrescriptionService::DISK)->response($file->path);
    }

    public function settings()
    {
        $values = [];
        foreach (self::SETTINGS as $key => [, $default]) {
            $values[$key] = PrescriptionService::setting($key, $default);
        }
        $handover = (bool) AppSetting::getValue('pharmacy_rx_handover_photo_required', false);

        return view('admin.pharmacy.settings', ['fields' => self::SETTINGS, 'values' => $values, 'handover' => $handover]);
    }

    public function updateSettings(Request $request)
    {
        $rules = collect(self::SETTINGS)->mapWithKeys(fn ($f, $key) => [$key => 'required|numeric|min:0'])->all();
        $data = $request->validate($rules);

        foreach ($data as $key => $value) {
            AppSetting::setValue($key, $value);
        }
        AppSetting::setValue('pharmacy_rx_handover_photo_required', $request->boolean('pharmacy_rx_handover_photo_required') ? '1' : '0');

        return back()->with('success', 'Pharmacy settings saved.');
    }
}
