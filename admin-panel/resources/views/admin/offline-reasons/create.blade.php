@extends('layouts.admin')

@section('title', 'Add Offline Reason')
@section('header', 'Add Offline Reason')

@section('content')
<div class="page-header d-flex justify-content-end align-items-center">
    <a href="{{ route('admin.offline-reasons.index') }}" class="btn btn-light rounded-3">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="content-card">
    <form action="{{ route('admin.offline-reasons.store') }}" method="POST" class="row g-4">
        @csrf
        <div class="col-md-8">
            <label class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
            <input type="text" name="reason" class="form-control @error('reason') is-invalid @enderror" value="{{ old('reason') }}" required>
            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">
            <label class="form-label fw-semibold">Sub Reasons</label>
            <div id="subReasonsContainer">
                @foreach(old('sub_reasons', ['']) as $subReason)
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
                <i class="fas fa-save me-2"></i> Save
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
