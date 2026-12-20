@extends('layouts.admin')

@section('title', 'AI Assistant Error Logs')
@section('header', 'AI Assistant Error Logs')
@section('subtitle', 'Review assistant connection, tool, and usage failures.')

@section('content')
<div class="d-flex justify-content-end mb-3"><a href="{{ route('admin.settings.assistant') }}" class="btn btn-outline-primary">Assistant Settings</a></div>

<div class="table-card mb-4">
    <div class="card-header bg-transparent"><h5 class="mb-0 fw-bold">Failed Tool Calls</h5></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Time</th><th>User</th><th>Session</th><th>Tool</th><th>Error</th><th>Duration</th></tr></thead>
            <tbody>
                @forelse($toolErrors as $entry)
                    <tr>
                        <td>{{ $entry->created_at?->format('d M Y, g:i:s A') }}</td>
                        <td>{{ $entry->user?->name ?? 'Unknown' }}<br><small class="text-muted">{{ $entry->user?->email }}</small></td>
                        <td><code>{{ \Illuminate\Support\Str::limit($entry->session?->uuid ?? '-', 18) }}</code></td>
                        <td><code>{{ $entry->tool_name }}</code></td>
                        <td class="text-danger">{{ \Illuminate\Support\Str::limit((string) data_get($entry->result_summary, 'error', 'Tool failed'), 220) }}</td>
                        <td>{{ $entry->duration_ms !== null ? $entry->duration_ms.' ms' : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No failed tool calls.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $toolErrors->withQueryString()->links() }}</div>
</div>

<div class="table-card">
    <div class="card-header bg-transparent"><h5 class="mb-0 fw-bold">Live And Usage Errors</h5></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Time</th><th>User</th><th>Session</th><th>Event</th><th>Details</th></tr></thead>
            <tbody>
                @forelse($usageErrors as $entry)
                    <tr>
                        <td>{{ $entry->created_at?->format('d M Y, g:i:s A') }}</td>
                        <td>{{ $entry->user?->name ?? 'Unknown' }}<br><small class="text-muted">{{ $entry->user?->email }}</small></td>
                        <td><code>{{ \Illuminate\Support\Str::limit($entry->session?->uuid ?? '-', 18) }}</code></td>
                        <td><code>{{ $entry->event }}</code></td>
                        <td>{{ \Illuminate\Support\Str::limit(json_encode($entry->metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 260) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No Live or usage errors.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $usageErrors->withQueryString()->links() }}</div>
</div>
@endsection
