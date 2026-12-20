<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RideBooking;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RideBookingController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $bookings = RideBooking::query()
            ->with(['user', 'driver', 'vehicleType'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $drivers = User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['delivery_partner', 'driver']))
            ->where('is_active', true)
            ->where('ride_service_enabled', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'vehicle_type', 'vehicle_number']);

        return view('admin.ride.bookings.index', compact('bookings', 'status', 'drivers'));
    }

    public function updateStatus(Request $request, RideBooking $rideBooking): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,scheduled,accepted,pick_up,ongoing,completed,cancelled'],
            'driver_id' => ['nullable', 'integer', 'exists:users,id'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'payment_status' => ['nullable', 'in:pending,paid,failed,refunded'],
        ]);

        if (! empty($validated['driver_id'])) {
            $driver = User::query()
                ->whereKey($validated['driver_id'])
                ->where('is_active', true)
                ->where('ride_service_enabled', true)
                ->first();
            abort_unless($driver, 422, 'Selected driver is not subscribed for ride service.');
        }
        $updates = [
            'status' => $validated['status'],
            'driver_id' => $validated['driver_id'] ?? null,
            'payment_method' => $validated['payment_method'] ?? $rideBooking->payment_method,
            'payment_status' => $validated['payment_status'] ?? $rideBooking->payment_status,
        ];

        if (($validated['driver_id'] ?? null) && in_array($validated['status'], ['pending', 'scheduled'], true)) {
            $updates['status'] = 'accepted';
        }
        if (in_array($updates['status'], ['accepted', 'pick_up', 'ongoing', 'completed'], true) && ! $rideBooking->accepted_at) {
            $updates['accepted_at'] = now();
        }
        if ($updates['status'] === 'completed' && ! $rideBooking->completed_at) {
            $updates['completed_at'] = now();
            if (($updates['payment_method'] ?? $rideBooking->payment_method) === 'cash') {
                $updates['payment_status'] = 'paid';
            }
        }
        if ($updates['status'] === 'cancelled' && ! $rideBooking->cancelled_at) {
            $updates['cancelled_at'] = now();
        }

        $rideBooking->update($updates);

        return back()->with('success', 'Ride booking updated.');
    }
}
