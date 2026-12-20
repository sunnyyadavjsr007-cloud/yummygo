@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'System health')
@section('header', 'Marketplace system health')
@section('subtitle', 'Scheduler, queue and cache that dispatch and settlements depend on')

@section('content')
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Check</th><th>Status</th><th>Detail</th><th>What to do</th></tr></thead>
        <tbody>
        @foreach($checks as $c)
            <tr>
                <td class="fw-semibold">{{ $c['label'] }}</td>
                <td><span class="badge-st {{ $c['status'] === 'ok' ? 'ok' : ($c['status'] === 'bad' ? 'bad' : 'info') }}">{{ strtoupper($c['status']) }}</span></td>
                <td>{{ $c['detail'] }}</td>
                <td class="small text-muted">{{ $c['fix'] ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div></div>
@endsection
