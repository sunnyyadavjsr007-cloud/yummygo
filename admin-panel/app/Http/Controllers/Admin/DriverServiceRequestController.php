<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DriverServiceRequest;
use App\Models\ParcelVehicleType;
use App\Services\DriverAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: drivers asking to work in Delivery or Ride and Parcel. Approving switches the service on for that driver. */
class DriverServiceRequestController extends Controller
{
    public function __construct(private DriverAccess $access)
    {
    }

    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'requested');
        $q = trim((string) $request->query('q', ''));
        $rows = DriverServiceRequest::with('driver:id,name,phone,email')
            ->when(in_array($status, ['requested', 'approved', 'rejected'], true), fn ($w) => $w->where('status', $status))
            ->when(isset(DriverAccess::PRODUCTS[$request->query('product')]), fn ($w) => $w->where('product', $request->query('product')))
            ->when($q !== '', fn ($w) => $w->whereHas('driver', fn ($d) => $d->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->orderByRaw("case when status = 'requested' then 0 else 1 end")->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.driver-requests.index', [
            'rows' => $rows, 'status' => $status, 'q' => $q, 'product' => (string) $request->query('product', ''),
            'counts' => DriverServiceRequest::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(DriverServiceRequest $serviceRequest)
    {
        $serviceRequest->load(['driver', 'decider:id,name']);
        $driver = $serviceRequest->driver;

        return view('admin.driver-requests.show', [
            'req' => $serviceRequest, 'driver' => $driver,
            'fields' => app(\App\Services\DriverAccessForm::class)->definition($serviceRequest->product),
            'wantedParcelTypes' => array_map('intval', (array) ($serviceRequest->answers['parcel_vehicle_type_ids'] ?? [])),
            'parcelTypes' => ParcelVehicleType::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
            'others' => DriverServiceRequest::where('driver_id', $serviceRequest->driver_id)->where('id', '!=', $serviceRequest->id)->latest('id')->limit(10)->get(),
            'access' => $driver ? $this->access->summary($driver)['products'] : [],
        ]);
    }

    public function approve(Request $request, DriverServiceRequest $serviceRequest): RedirectResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:255'], 'parcel_vehicle_type_ids' => ['nullable', 'array'], 'parcel_vehicle_type_ids.*' => ['integer', 'exists:parcel_vehicle_types,id']]);
        try {
            $this->access->approve($serviceRequest, $request->user(), $d['note'] ?? null, $d['parcel_vehicle_type_ids'] ?? []);
        } catch (\App\Services\DriverAccessException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.driver-requests.show', $serviceRequest)->with('success', ($serviceRequest->driver?->name ?? 'The driver') . ' can now work in ' . DriverAccess::PRODUCTS[$serviceRequest->product] . '.');
    }

    public function reject(Request $request, DriverServiceRequest $serviceRequest): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], ['reason.required' => 'Tell the driver why, so they know what to fix.']);
        try {
            $this->access->reject($serviceRequest, $request->user(), $d['reason']);
        } catch (\App\Services\DriverAccessException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.driver-requests.show', $serviceRequest)->with('success', 'Request declined. The driver sees your reason in the app.');
    }
}
