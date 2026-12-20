@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Bookings')
@section('header', 'Service Bookings')
@section('subtitle', number_format($bookings->total()) . ' total')

@section('content')
<div class="card"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
        <a class="btn btn-sm {{ $status ? 'btn-outline-secondary' : 'btn-pc' }}" href="{{ route('admin.service-panel.bookings') }}">All</a>
        @foreach(\App\Models\ServiceBooking::STATUSES as $f)
            <a class="btn btn-sm {{ $status === $f ? 'btn-pc' : 'btn-outline-secondary' }}" href="{{ route('admin.service-panel.bookings', ['status' => $f]) }}">{{ ucwords(str_replace('_', ' ', $f)) }}</a>
        @endforeach
        <form class="ms-auto d-flex gap-2" method="GET">
            <input type="date" name="date" value="{{ request('date') }}" class="form-control form-control-sm">
            <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Booking no.">
            <button class="btn btn-sm btn-outline-dark">Filter</button>
        </form>
    </div>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Booking</th><th>Service</th><th>Customer / Address</th><th>Slot</th><th>Amount</th><th>PIN</th><th style="min-width:340px">Assign / Update</th></tr></thead>
        <tbody>
        @forelse($bookings as $b)
            <tr>
                <td><div class="fw-semibold">{{ $b->booking_number }}</div><div class="small text-muted">{{ $b->created_at?->format('d M, h:i A') }}</div></td>
                <td>{{ $b->item?->name ?? '—' }}<div class="small text-muted">{{ $b->item?->category?->name }}</div></td>
                <td class="small" style="max-width:250px"><div class="fw-semibold">{{ $b->user?->name }} · {{ $b->user?->phone }}</div><div class="text-muted">{{ $b->address_text }}</div>@if($b->notes)<div class="mt-1 fst-italic">“{{ $b->notes }}”</div>@endif</td>
                <td>{{ $b->scheduled_date?->format('d M Y') }}<div class="small text-muted">{{ substr($b->slot_start, 0, 5) }}–{{ substr($b->slot_end, 0, 5) }}</div></td>
                <td>{{ \App\Support\Currency::symbol() }}{{ number_format($b->amount, \App\Models\AppSetting::currencyDecimals()) }}<div class="small text-muted">{{ $b->payment_method }} · {{ $b->payment_status }}</div></td>
                <td><code>{{ $b->start_pin }}</code></td>
                <td>
                    <form method="POST" action="{{ route('admin.service-panel.bookings.update', $b) }}" class="d-flex gap-1 flex-wrap">
                        @csrf @method('PATCH')
                        <select name="service_professional_id" class="form-select form-select-sm" style="width:140px">
                            <option value="">Professional…</option>
                            @foreach($professionals as $p)<option value="{{ $p->id }}" @selected($b->service_professional_id == $p->id)>{{ $p->name }}</option>@endforeach
                        </select>
                        <select name="status" class="form-select form-select-sm" style="width:125px">
                            @foreach(\App\Models\ServiceBooking::STATUSES as $f)<option value="{{ $f }}" @selected($b->status === $f)>{{ ucwords(str_replace('_', ' ', $f)) }}</option>@endforeach
                        </select>
                        <button class="btn btn-sm btn-pc">Save</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-5">No bookings yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $bookings->links() }}
</div></div>
@endsection
