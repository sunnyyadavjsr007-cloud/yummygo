@extends('layouts.admin')

@section('title', 'Ride Bookings')
@section('header', 'Ride Bookings')

@section('content')
<div class="container-fluid py-4">
    <div class="card shadow-sm border-0">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <div>
                    <h4 class="fw-bold mb-1">Ride Bookings</h4>
                    <p class="text-muted mb-0">Manage ride requests, driver assignment, payment state, and trip lifecycle.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-secondary {{ $status ? '' : 'active' }}" href="{{ route('admin.ride.bookings.index') }}">All</a>
                    @foreach(['pending', 'scheduled', 'accepted', 'pick_up', 'ongoing', 'completed', 'cancelled'] as $filter)
                        <a class="btn btn-sm btn-outline-secondary {{ $status === $filter ? 'active' : '' }}" href="{{ route('admin.ride.bookings.index', ['status' => $filter]) }}">{{ ucfirst(str_replace('_', ' ', $filter)) }}</a>
                    @endforeach
                </div>
            </div>

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Customer</th>
                            <th>Route</th>
                            <th>Driver</th>
                            <th>Fare / Payment</th>
                            <th>Status</th>
                            <th>Schedule</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($bookings as $booking)
                            <tr>
                                <td class="fw-semibold">#{{ $booking->id }}</td>
                                <td style="min-width:170px">
                                    <div class="fw-semibold">{{ $booking->user->name ?? 'Customer' }}</div>
                                    <small class="text-muted">{{ $booking->user->phone ?? $booking->user->email ?? '' }}</small>
                                </td>
                                <td style="min-width:280px">
                                    <div class="small fw-semibold text-truncate" title="{{ $booking->pickup_address }}">{{ $booking->pickup_address }}</div>
                                    <div class="small text-muted text-truncate" title="{{ $booking->drop_address }}">{{ $booking->drop_address }}</div>
                                    <small class="text-muted">{{ $booking->vehicleType->name ?? 'Ride' }} ? {{ number_format((float) $booking->distance_km, 1) }} km ? {{ $booking->duration_min }} min</small>
                                </td>
                                <td style="min-width:190px">
                                    <form id="ride-update-{{ $booking->id }}" method="POST" action="{{ route('admin.ride.bookings.status', $booking) }}">
                                        @csrf
                                        @method('PUT')
                                        <select name="driver_id" class="form-select form-select-sm">
                                            <option value="">Unassigned</option>
                                            @foreach($drivers as $driver)
                                                <option value="{{ $driver->id }}" @selected((int) $booking->driver_id === (int) $driver->id)>
                                                    {{ $driver->name }}{{ $driver->vehicle_number ? ' ? '.$driver->vehicle_number : '' }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @if($booking->driver)
                                            <small class="text-muted d-block mt-1">{{ $booking->driver->phone }} {{ $booking->driver->vehicle_type ? '? '.$booking->driver->vehicle_type : '' }}</small>
                                        @endif
                                    </form>
                                </td>
                                <td style="min-width:170px">
                                    <div class="fw-semibold">{{ number_format((float) $booking->fare, \App\Models\AppSetting::currencyDecimals()) }}</div>
                                    <div class="d-flex gap-1 mt-1">
                                        <select form="ride-update-{{ $booking->id }}" name="payment_method" class="form-select form-select-sm" style="width:82px">
                                            @foreach(['cash', 'wallet', 'online'] as $method)
                                                <option value="{{ $method }}" @selected($booking->payment_method === $method)>{{ ucfirst($method) }}</option>
                                            @endforeach
                                        </select>
                                        <select form="ride-update-{{ $booking->id }}" name="payment_status" class="form-select form-select-sm" style="width:96px">
                                            @foreach(['pending', 'paid', 'failed', 'refunded'] as $paymentStatus)
                                                <option value="{{ $paymentStatus }}" @selected($booking->payment_status === $paymentStatus)>{{ ucfirst($paymentStatus) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </td>
                                <td style="min-width:145px">
                                    <select form="ride-update-{{ $booking->id }}" name="status" class="form-select form-select-sm">
                                        @foreach(['pending', 'scheduled', 'accepted', 'pick_up', 'ongoing', 'completed', 'cancelled'] as $option)
                                            <option value="{{ $option }}" @selected($booking->status === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                                        @endforeach
                                    </select>
                                    <span class="badge bg-light text-dark border mt-2">{{ ucfirst(str_replace('_', ' ', $booking->status)) }}</span>
                                </td>
                                <td style="min-width:155px">
                                    <div>{{ $booking->created_at?->format('d M Y') }}</div>
                                    @if($booking->scheduled_at)<small class="text-primary d-block">Scheduled {{ $booking->scheduled_at->format('d M, h:i A') }}</small>@endif
                                    @if($booking->accepted_at)<small class="text-muted d-block">Accepted {{ $booking->accepted_at->format('d M, h:i A') }}</small>@endif
                                    @if($booking->completed_at)<small class="text-success d-block">Completed {{ $booking->completed_at->format('d M, h:i A') }}</small>@endif
                                    @if($booking->cancelled_at)<small class="text-danger d-block">Cancelled {{ $booking->cancelled_at->format('d M, h:i A') }}</small>@endif
                                </td>
                                <td class="text-end">
                                    <button form="ride-update-{{ $booking->id }}" class="btn btn-sm btn-primary">Save</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-5">No ride bookings found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $bookings->links() }}
        </div>
    </div>
</div>
@endsection
