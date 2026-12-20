@extends('layouts.provider')
@section('title', 'Documents')
@section('header', 'Verification documents')
@section('subtitle', 'Private: only our verification team can open these')

@section('content')
<div class="card"><div class="card-body">
    <p class="small text-muted">JPG, PNG or PDF, up to 5 MB each. Re-uploading a document replaces it and sends it for review again.</p>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Document</th><th>Status</th><th style="min-width:380px">Upload</th></tr></thead><tbody>
        @foreach($types as $t)
            @php $d = $docs[$t->value] ?? null; $req = in_array($t, $required, true); @endphp
            <tr>
                <td>{{ $t->label() }} @if($req)<span class="badge-st info">required</span>@endif</td>
                <td>
                    @if($d)
                        <span class="badge-st {{ ['verified' => 'ok', 'rejected' => 'bad', 'pending' => 'warn'][$d->status] ?? '' }}">{{ ucfirst($d->status) }}</span>
                        @if($d->maskedNumber())<div class="small text-muted">{{ $d->maskedNumber() }}</div>@endif
                        @if($d->rejection_reason)<div class="small text-danger">{{ $d->rejection_reason }}</div>@endif
                    @else<span class="text-muted small">Not uploaded</span>@endif
                </td>
                <td>
                    <form method="POST" action="{{ route('provider.documents.upload') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
                        @csrf
                        <input type="hidden" name="document_type" value="{{ $t->value }}">
                        <input name="file" type="file" accept=".jpg,.jpeg,.png,.pdf" class="form-control form-control-sm" style="max-width:210px" required>
                        <input name="document_number" class="form-control form-control-sm" style="max-width:150px" placeholder="Number (optional)" autocomplete="off">
                        <button class="btn btn-sm btn-pc">{{ $d ? 'Replace' : 'Upload' }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody></table></div>
</div></div>
@endsection
