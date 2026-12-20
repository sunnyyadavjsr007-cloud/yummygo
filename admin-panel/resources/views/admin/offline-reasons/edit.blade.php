@extends('layouts.admin')

@section('title', 'Edit Offline Reason')
@section('header', 'Edit Offline Reason')

@section('content')
<div class="page-header d-flex justify-content-end align-items-center">
    <a href="{{ route('admin.offline-reasons.index') }}" class="btn btn-light rounded-3">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="content-card">
    <form action="{{ route('admin.offline-reasons.update', $reason->id) }}" method="POST" class="row g-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="is_active" value="0">
        <div class="col-md-8">
            <label class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
            <input type="text" name="reason" class="form-control @error('reason') is-invalid @enderror" value="{{ old('reason', $reason->reason) }}" required>
            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4 d-flex align-items-end">
            <div class="form-check form-switch">
                <input type="checkbox" name="is_active" class="form-check-input" id="isActive" value="1" {{ old('is_active', $reason->is_active) ? 'checked' : '' }}>
                <label class="form-check-label fw-semibold" for="isActive">Active</label>
            </div>
        </div>
        <div class="col-12">
            <label class="form-label fw-semibold">Sub Reasons</label>
            <div id="subReasonsContainer">
                @foreach(old('sub_reasons', count($reason->sub_reasons ?? []) ? $reason->sub_reasons : ['']) as $subReason)
                    <div class="input-group mb-2 sub-reason-row">
                        <input type="text" name="sub_reasons[]" class="form-control" value="{{ $subReason }}" placeholder="Sub reason">
                        <button type="button" class="btn btn-outline-danger remove-sub-reason rounded-3">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-3" id="addSubReasonBtn">
                <i class="fas fa-plus me-1"></i> Add Sub Reason
            </button>
        </div>
        <div class="col-12 d-flex justify-content-end gap-2">
            <a href="{{ route('admin.offline-reasons.index') }}" class="btn btn-light rounded-3">Cancel</a>
            <button type="submit" class="btn btn-primary rounded-3">
                <i class="fas fa-save me-2"></i> Save Changes
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('subReasonsContainer');
    const addButton = document.getElementById('addSubReasonBtn');

    function bindRemoveButtons() {
        container.querySelectorAll('.remove-sub-reason').forEach((button) => {
            button.onclick = function() {
                if (container.querySelectorAll('.sub-reason-row').length > 1) {
                    this.closest('.sub-reason-row').remove();
                } else {
                    this.closest('.sub-reason-row').querySelector('input').value = '';
                }
            };
        });
    }

    addButton?.addEventListener('click', function() {
        const row = document.createElement('div');
        row.className = 'input-group mb-2 sub-reason-row';
        row.innerHTML = `
            <input type="text" name="sub_reasons[]" class="form-control" placeholder="Sub reason">
            <button type="button" class="btn btn-outline-danger remove-sub-reason rounded-3">
                <i class="fas fa-times"></i>
            </button>
        `;
        container.appendChild(row);
        bindRemoveButtons();
    });

    bindRemoveButtons();
});
</script>
@endsection
