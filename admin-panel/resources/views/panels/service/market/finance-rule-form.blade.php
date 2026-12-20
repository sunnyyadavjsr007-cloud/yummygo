@extends('layouts.panel')
@section('panel', 'service')
@section('title', $rule ? 'Edit commission rule' : 'New commission rule')
@section('header', $rule ? 'Edit commission rule' : 'New commission rule')
@section('subtitle', 'Platform default is ' . rtrim(rtrim(number_format($default, \App\Models\AppSetting::currencyDecimals()), '0'), '.') . '%')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="row justify-content-center"><div class="col-lg-7">
<div class="sv-surface sv-form">
    <div class="sv-head"><div><h5>Who and how much</h5><div class="sub">Leave provider or service empty to apply to all of them. The most specific rule wins.</div></div></div>
    <div class="sv-body">
        <form method="POST" action="{{ $rule ? route($mk . 'finance.rules.update', $rule) : route($mk . 'finance.rules.save') }}" class="row g-3">
            @csrf @if($rule) @method('PUT') @endif
            <div class="col-md-6"><label class="form-label">Provider</label><select name="provider_id" class="form-select"><option value="">All providers</option>@foreach($providers as $p)<option value="{{ $p->id }}" @selected((string) old('provider_id', $rule?->provider_id) === (string) $p->id)>{{ $p->display_name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Service</label><select name="service_id" class="form-select"><option value="">All services</option>@foreach($services as $s)<option value="{{ $s->id }}" @selected((string) old('service_id', $rule?->service_id) === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Percent kept</label><input name="percent" type="number" step="0.01" min="0" max="100" class="form-control @error('percent') is-invalid @enderror" required value="{{ old('percent', $rule?->percent) }}">@error('percent')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label">Plus fixed {{ \App\Support\Currency::symbol() }} (optional)</label><input name="fixed" type="number" step="0.01" min="0" class="form-control" value="{{ old('fixed', $rule && $rule->fixed_minor ? $rule->fixed_minor / 100 : '') }}"></div>
            <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="255" value="{{ old('note', $rule?->note) }}" placeholder="e.g. launch offer"></div>
            <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $rule?->is_active ?? true))><label class="form-check-label" for="act">Rule is on</label></div></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-pc">Save rule</button><a href="{{ route($mk . 'finance.commission') }}" class="btn btn-light">Cancel</a></div>
        </form>
    </div>
</div>
</div></div>
@endsection
