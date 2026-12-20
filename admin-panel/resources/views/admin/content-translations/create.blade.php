@extends('layouts.admin')
@section('title', 'Add a phrase')
@section('header', 'Add a phrase')

@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
<div class="sv-shell"><div><a href="{{ route('admin.content-translations.index') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Translations</a></div><div class="row"><div class="col-lg-7">
    <form method="POST" action="{{ route('admin.content-translations.store') }}" class="sv-surface">@csrf
        <div class="sv-head"><h5>New phrase</h5><div class="sub">Type the English text exactly as it appears in the app</div></div>
        <div class="sv-body row g-3">
            <div class="col-12"><label class="form-label">English text</label><input name="source" value="{{ old('source') }}" required maxlength="300" class="form-control @error('source') is-invalid @enderror">@error('source')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            @foreach(\App\Models\ContentTranslation::LANGUAGES as $c => $n)
                <div class="col-md-6"><label class="form-label">{{ $n }}</label><input name="{{ $c }}" value="{{ old($c) }}" maxlength="600" class="form-control" dir="{{ in_array($c, ['ar', 'ur']) ? 'rtl' : 'ltr' }}"></div>
            @endforeach
        </div>
        <div class="sv-body"><button class="btn btn-pc">Save phrase</button></div>
    </form>
</div></div></div>
@endsection
