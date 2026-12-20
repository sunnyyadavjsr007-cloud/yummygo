@extends('layouts.provider')
@section('title', 'My team')
@section('header', 'My team')
@section('subtitle', 'People who help run your account')

@section('content')
<div class="card mb-3"><div class="card-body">
    <p class="small text-muted">Add people who already have an account in the app (by email or mobile). Managers can edit services and hours; dispatchers and technicians can only view. Nobody on your team can see or change your bank details.</p>
    <div class="table-responsive"><table class="table align-middle mb-3">
        <thead><tr><th>Name</th><th>Contact</th><th>Role</th><th></th></tr></thead><tbody>
        @forelse($team as $m)
            <tr><td>{{ $m->user?->name }}</td><td class="small">{{ $m->user?->email }} {{ $m->user?->phone }}</td><td><span class="badge-st">{{ ucfirst($m->staff_role) }}</span></td>
                <td class="text-end"><form method="POST" action="{{ route('provider.staff.remove', $m->id) }}" onsubmit="return confirm('Remove this person?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form></td></tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-3">You work alone for now.</td></tr>
        @endforelse
        </tbody></table></div>
    <form method="POST" action="{{ route('provider.staff.add') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-5"><label class="form-label small mb-1">Email or mobile</label><input name="identifier" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label small mb-1">Role</label><select name="staff_role" class="form-select"><option value="manager">Manager</option><option value="dispatcher">Dispatcher</option><option value="technician">Technician</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100">Add</button></div>
    </form>
</div></div>
@endsection
