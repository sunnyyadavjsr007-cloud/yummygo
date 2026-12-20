<?php

namespace App\Http\Controllers\Admin\Panel;

use App\Http\Controllers\Controller;
use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Models\DriverVehicleDocument;
use App\Services\DriverVehicles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Ride & Parcel panel: every driver's vehicle, with each document reviewed on its own. */
class DriverVehicleReviewController extends Controller
{
    public function __construct(private readonly DriverVehicles $vehicles)
    {
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'pending');
        $classId = $request->integer('class_id') ?: null;

        $rows = DriverVehicle::query()->with(['driver:id,name,phone', 'vehicleClass:id,name'])->withCount(['documents as docs_waiting' => fn ($d) => $d->where('status', 'pending')])
            ->when($status === 'review', fn ($w) => $w->where('needs_review', true))
            ->when($status === 'expiring', fn ($w) => $w->where('status', 'approved')->whereHas('documents', fn ($d) => $d->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())))
            ->when(in_array($status, ['pending', 'approved', 'rejected', 'suspended'], true), fn ($w) => $w->where('status', $status))
            ->when($status === '' || $status === 'all', fn ($w) => $w->where('status', '!=', 'replaced'))
            ->when($classId, fn ($w) => $w->where('driver_vehicle_class_id', $classId))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('vehicle_number', 'like', "%{$q}%")->orWhereHas('driver', fn ($d) => $d->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
            ->latest('id')->paginate(25)->withQueryString();

        $counts = [
            'pending' => DriverVehicle::where('status', 'pending')->count(),
            'review' => DriverVehicle::where('needs_review', true)->count(),
            'suspended' => DriverVehicle::where('status', 'suspended')->count(),
            'approved' => DriverVehicle::where('status', 'approved')->count(),
            'expiring' => DriverVehicle::where('status', 'approved')->whereHas('documents', fn ($d) => $d->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString()))->count(),
        ];

        return view('panels.ride.driver-vehicles', ['rows' => $rows, 'q' => $q, 'status' => $status, 'classId' => $classId, 'classes' => DriverVehicleClass::orderBy('sort_order')->get(['id', 'name']), 'counts' => $counts]);
    }

    public function show(DriverVehicle $driverVehicle)
    {
        $driverVehicle->load(['driver', 'vehicleClass', 'reviewer:id,name']);
        $docs = $driverVehicle->documents()->get()->keyBy('driver_document_type_id');

        return view('panels.ride.driver-vehicle-show', [
            'v' => $driverVehicle, 'docs' => $docs, 'required' => $driverVehicle->vehicleClass->documentTypes(),
            'allows' => $this->vehicles->describe($driverVehicle), 'missing' => $this->vehicles->missingForApproval($driverVehicle),
        ]);
    }

    private function run(callable $do, string $message): RedirectResponse
    {
        try {
            $do();
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $message);
    }

    public function approveDocument(Request $request, DriverVehicleDocument $document): RedirectResponse
    {
        return $this->run(fn () => $this->vehicles->approveDocument($document, $request->user()), 'Document approved.');
    }

    public function rejectDocument(Request $request, DriverVehicleDocument $document): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->run(fn () => $this->vehicles->rejectDocument($document, $request->user(), $v['reason']), 'Document sent back to the driver.');
    }

    public function approve(Request $request, DriverVehicle $driverVehicle): RedirectResponse
    {
        return $this->run(fn () => $this->vehicles->approveVehicle($driverVehicle, $request->user()), 'Vehicle approved. The driver can work in everything its class allows.');
    }

    public function reject(Request $request, DriverVehicle $driverVehicle): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->run(fn () => $this->vehicles->rejectVehicle($driverVehicle, $request->user(), $v['reason']), 'Vehicle sent back to the driver.');
    }

    public function suspend(Request $request, DriverVehicle $driverVehicle): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->run(fn () => $this->vehicles->suspend($driverVehicle, $v['reason'], $request->user()), 'Vehicle suspended. The driver cannot take new work.');
    }

    public function reinstate(Request $request, DriverVehicle $driverVehicle): RedirectResponse
    {
        return $this->run(fn () => $this->vehicles->reinstate($driverVehicle, $request->user()), 'Vehicle reinstated.');
    }

    public function reviewed(Request $request, DriverVehicle $driverVehicle): RedirectResponse
    {
        return $this->run(fn () => $this->vehicles->markReviewed($driverVehicle, $request->user()), 'Marked as reviewed. The driver keeps working as they are.');
    }
}
