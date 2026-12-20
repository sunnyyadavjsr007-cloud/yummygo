@extends('layouts.restaurant')

@section('title', 'Notifications')
@section('header', 'Notifications')
@section('subtitle', 'Store alerts and account updates.')

@section('content')
<div class="table-card">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 fw-bold">Notifications</h5>
    </div>
    <div class="list-group list-group-flush">
        @forelse($notifications as $notification)
            <div class="list-group-item px-4 py-3">
                <div class="d-flex justify-content-between gap-3">
                    <div>
                        <div class="fw-bold">{{ data_get($notification->data, 'title', 'Notification') }}</div>
                        <div class="text-muted small">{{ data_get($notification->data, 'message', data_get($notification->data, 'body', '')) }}</div>
                    </div>
                    <small class="text-muted flex-shrink-0">{{ $notification->created_at?->diffForHumans() }}</small>
                </div>
            </div>
        @empty
            <div class="p-4 text-center text-muted">No notifications found.</div>
        @endforelse
    </div>
    @if($notifications->hasPages())
        <div class="p-3 border-top">{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
