@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Withdrawals')
@section('header', 'Driver Withdrawals')
@section('subtitle', 'Requests to pay drivers their ride earnings')

@php $rp = 'admin.ride-panel.'; $cur = \App\Support\Currency::symbol(); @endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-hourglass-half"></i></span><div class="l">Waiting to be paid</div><div class="v">{{ $cur }}{{ number_format($kpi['pending'], \App\Models\AppSetting::currencyDecimals()) }}</div><div class="n">{{ $kpi['pending_count'] }} request(s)</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-circle-check"></i></span><div class="l">Paid out</div><div class="v">{{ $cur }}{{ number_format($kpi['paid'], \App\Models\AppSetting::currencyDecimals()) }}</div></div>
    </div>
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach(['pending' => 'Waiting', 'paid' => 'Paid', 'rejected' => 'Rejected'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'withdrawals') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Driver</th><th>Amount</th><th>Pay to</th><th>Requested</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($rows as $w)
                @php $acc = $w->payout_account ?? []; @endphp
                <tr>
                    <td><a class="fw-semibold text-decoration-none" href="{{ route($rp . 'withdrawals.show', $w) }}">{{ $w->driver?->name ?? '—' }}</a><div class="small text-muted">{{ $w->driver?->phone }}</div></td>
                    <td class="fw-bold">{{ $cur }}{{ number_format((float) $w->amount, \App\Models\AppSetting::currencyDecimals()) }}</td>
                    <td>{{ !empty($acc['upi_id']) ? $acc['upi_id'] : ($acc['bank_name'] ?? 'Bank account') }}</td>
                    <td>{{ $w->created_at->format('d M, H:i') }}</td>
                    <td><span class="badge-st {{ $w->status === 'paid' ? 'ok' : '' }}">{{ ucfirst($w->status) }}</span></td>
                    <td class="text-end"><a href="{{ route($rp . 'withdrawals.show', $w) }}" class="btn btn-sm btn-soft">{{ $w->status === 'pending' ? 'Review' : 'View' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-money-bill-transfer"></i>No withdrawal requests {{ $status ? 'with this status' : 'yet' }}.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
