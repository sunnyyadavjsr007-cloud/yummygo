<?php

namespace App\Http\Controllers\Admin\Panel;

use App\Http\Controllers\Controller;
use App\Models\ParcelOrder;
use App\Models\ParcelVehicleType;
use App\Models\RideBooking;
use App\Models\RideRentalPackage;
use App\Models\RideVehicleType;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Ride & Parcel panel — everything for the "parcel" service vertical lives here, not in the main admin. */
class RidePanelController extends Controller
{
    public function dashboard()
    {
        $today = now()->startOfDay();
        $stats = [
            'rides_today' => RideBooking::where('booking_type', 'ride')->where('created_at', '>=', $today)->count(),
            'rentals_today' => RideBooking::where('booking_type', 'rental')->where('created_at', '>=', $today)->count(),
            'active_rides' => RideBooking::whereIn('status', ['pending', 'scheduled', 'accepted', 'pick_up', 'ongoing'])->count(),
            'searching' => RideBooking::where('status', 'pending')->whereNull('driver_id')->count(),
            'revenue_today' => (float) RideBooking::where('status', 'completed')->where('completed_at', '>=', $today)->sum('fare'),
            'parcels_today' => ParcelOrder::where('created_at', '>=', $today)->count(),
            'parcels_active' => ParcelOrder::whereHas('order', fn ($q) => $q->whereNotIn('status', ['delivered', 'cancelled', 'completed']))->count(),
            'ride_drivers' => User::where('ride_service_enabled', true)->where('is_active', true)->count(),
        ];
        $recent = RideBooking::with(['user', 'driver', 'vehicleType'])->latest()->limit(8)->get();

        return view('panels.ride.dashboard', compact('stats', 'recent'));
    }

    public function rides(Request $request)
    {
        return $this->bookingList($request, 'ride');
    }

    public function rentals(Request $request)
    {
        return $this->bookingList($request, 'rental');
    }

    private function bookingList(Request $request, string $type)
    {
        $status = $request->query('status');
        $bookings = RideBooking::query()
            ->with(['user', 'driver', 'vehicleType'])
            ->where('booking_type', $type)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('ride_number', 'like', "%{$s}%")->orWhere('pickup_address', 'like', "%{$s}%")))
            ->latest()
            ->paginate(25)
            ->withQueryString();
        $counts = RideBooking::where('booking_type', $type)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('panels.ride.bookings', compact('bookings', 'status', 'type', 'counts'));
    }

    public function updateBooking(Request $request, RideBooking $rideBooking): RedirectResponse
    {
        $v = $request->validate([
            'status' => ['required', 'in:pending,scheduled,accepted,pick_up,ongoing,completed,cancelled'],
            'driver_id' => ['nullable', 'integer', 'exists:users,id'],
            'payment_status' => ['nullable', 'in:pending,paid,failed,refunded'],
        ]);

        if (! empty($v['driver_id'])) {
            $ok = User::whereKey($v['driver_id'])->where('is_active', true)->where('ride_service_enabled', true)->exists();
            if (! $ok) {
                return back()->with('error', 'Selected driver is not enabled for ride service.');
            }
        }

        $updates = [
            'status' => $v['status'],
            'driver_id' => $v['driver_id'] ?? $rideBooking->driver_id,
            'payment_status' => $v['payment_status'] ?? $rideBooking->payment_status,
        ];
        if (! empty($v['driver_id']) && in_array($v['status'], ['pending', 'scheduled'], true)) {
            $updates['status'] = 'accepted';
        }
        if (in_array($updates['status'], ['accepted', 'pick_up', 'ongoing', 'completed'], true) && ! $rideBooking->accepted_at) {
            $updates['accepted_at'] = now();
        }
        if ($updates['status'] === 'completed' && ! $rideBooking->completed_at) {
            $updates['completed_at'] = now();
            if ($rideBooking->payment_method === 'cash') {
                $updates['payment_status'] = 'paid';
            }
        }
        if ($updates['status'] === 'cancelled' && ! $rideBooking->cancelled_at) {
            $updates['cancelled_at'] = now();
        }
        $rideBooking->update($updates);
        if ($updates['status'] === 'completed') {
            app(\App\Services\RideEarnings::class)->settle($rideBooking->fresh());
        }

        return redirect()->route('admin.ride-panel.rides.show', $rideBooking)->with('success', "Booking {$rideBooking->ride_number} updated.");
    }

    public function rideShow(RideBooking $rideBooking)
    {
        $rideBooking->load(['user', 'driver', 'vehicleType', 'rentalPackage']);
        $drivers = User::query()->where('ride_service_enabled', true)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'phone', 'vehicle_type', 'vehicle_number']);

        return view('panels.ride.booking-show', ['b' => $rideBooking, 'drivers' => $drivers]);
    }

    public function parcels(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $parcels = ParcelOrder::query()
            ->with(['order.driver', 'vehicleType'])
            ->when($request->query('status'), fn ($w, $s) => $w->whereHas('order', fn ($o) => $o->where('status', $s)))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('sender_name', 'like', "%{$q}%")->orWhere('receiver_name', 'like', "%{$q}%")->orWhere('sender_phone', 'like', "%{$q}%")->orWhere('receiver_phone', 'like', "%{$q}%")))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('panels.ride.parcels', compact('parcels', 'q'));
    }

    public function parcelShow(ParcelOrder $parcel)
    {
        $parcel->load(['order.driver', 'order.customer', 'vehicleType']);

        return view('panels.ride.parcel-show', ['p' => $parcel]);
    }

    // ───────────── ride vehicle tiers ─────────────

    public function vehicles(): RedirectResponse
    {
        return redirect()->route('admin.ride-panel.ride-types');
    }

    public function rideTypes(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $types = RideVehicleType::withCount('bookings')
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
            ->when($request->query('status') === 'active', fn ($w) => $w->where('is_active', true))
            ->when($request->query('status') === 'off', fn ($w) => $w->where('is_active', false))
            ->orderBy('sort_order')->orderBy('name')->paginate(20)->withQueryString();

        return view('panels.ride.ride-types', ['types' => $types, 'q' => $q, 'status' => (string) $request->query('status', ''), 'total' => RideVehicleType::count(), 'active' => RideVehicleType::where('is_active', true)->count()]);
    }

    public function rideTypeForm(?RideVehicleType $rideVehicleType = null)
    {
        return view('panels.ride.ride-type-form', ['t' => $rideVehicleType]);
    }

    public function rideTypeShow(RideVehicleType $rideVehicleType)
    {
        $done = RideBooking::where('ride_vehicle_type_id', $rideVehicleType->id)->where('status', 'completed');

        return view('panels.ride.ride-type-show', [
            't' => $rideVehicleType, 'booked' => $rideVehicleType->bookings()->count(), 'completed' => (clone $done)->count(), 'revenue' => (float) (clone $done)->sum('fare'),
            'packages' => RideRentalPackage::where('ride_vehicle_type_id', $rideVehicleType->id)->orderBy('hours')->get(),
            'recent' => RideBooking::with('user')->where('ride_vehicle_type_id', $rideVehicleType->id)->latest()->limit(8)->get(),
        ]);
    }

    // ───────────── parcel vehicles ─────────────

    public function parcelTypes(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $types = ParcelVehicleType::withCount('parcelOrders')
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
            ->when($request->query('status') === 'active', fn ($w) => $w->where('is_active', true))
            ->when($request->query('status') === 'off', fn ($w) => $w->where('is_active', false))
            ->orderBy('sort_order')->orderBy('name')->paginate(20)->withQueryString();

        return view('panels.ride.parcel-types', ['types' => $types, 'q' => $q, 'status' => (string) $request->query('status', ''), 'total' => ParcelVehicleType::count(), 'active' => ParcelVehicleType::where('is_active', true)->count()]);
    }

    public function parcelTypeForm(?ParcelVehicleType $parcelVehicleType = null)
    {
        return view('panels.ride.parcel-type-form', ['t' => $parcelVehicleType]);
    }

    public function parcelTypeShow(ParcelVehicleType $parcelVehicleType)
    {
        return view('panels.ride.parcel-type-show', [
            't' => $parcelVehicleType, 'orders' => $parcelVehicleType->parcelOrders()->count(),
            'recent' => ParcelOrder::with('order')->where('parcel_vehicle_type_id', $parcelVehicleType->id)->latest()->limit(8)->get(),
        ]);
    }

    // ───────────── rental packages ─────────────

    public function packages(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        return view('panels.ride.packages', [
            'packages' => RideRentalPackage::with('vehicleType')
                ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
                ->when($request->query('status') === 'active', fn ($w) => $w->where('is_active', true))
                ->when($request->query('status') === 'off', fn ($w) => $w->where('is_active', false))
                ->orderBy('sort_order')->orderBy('hours')->paginate(20)->withQueryString(),
            'q' => $q, 'status' => (string) $request->query('status', ''),
        ]);
    }

    public function packageForm(?RideRentalPackage $package = null)
    {
        return view('panels.ride.package-form', ['pkg' => $package, 'rideTypes' => RideVehicleType::orderBy('sort_order')->get(['id', 'name'])]);
    }

    public function packageShow(RideRentalPackage $package)
    {
        return view('panels.ride.package-show', [
            'pkg' => $package->load('vehicleType'),
            'bookings' => RideBooking::where('ride_rental_package_id', $package->id)->count(),
            'recent' => RideBooking::with('user')->where('ride_rental_package_id', $package->id)->latest()->limit(8)->get(),
        ]);
    }

    public function storePackage(Request $request): RedirectResponse
    {
        $pkg = RideRentalPackage::create($this->packageData($request));

        return redirect()->route('admin.ride-panel.packages.show', $pkg)->with('success', 'Rental package created.');
    }

    public function updatePackage(Request $request, RideRentalPackage $package): RedirectResponse
    {
        $package->update($this->packageData($request));

        return redirect()->route('admin.ride-panel.packages.show', $package)->with('success', 'Rental package updated.');
    }

    public function destroyPackage(RideRentalPackage $package): RedirectResponse
    {
        $package->delete();

        return redirect()->route('admin.ride-panel.packages')->with('success', 'Rental package removed.');
    }

    private function packageData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'hours' => ['required', 'integer', 'min:1', 'max:72'],
            'km_included' => ['required', 'integer', 'min:1', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'extra_km_fare' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'extra_hour_fare' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'ride_vehicle_type_id' => ['nullable', 'integer', 'exists:ride_vehicle_types,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $d['extra_km_fare'] = $d['extra_km_fare'] ?? 12;
        $d['extra_hour_fare'] = $d['extra_hour_fare'] ?? 150;
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_active'] = $request->boolean('is_active');

        return $d;
    }
}
