@extends('layouts.admin')
@section('title', 'Content translations')
@section('header', 'Content translations')

@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
<div class="sv-shell">
    <div class="d-flex justify-content-end"><a href="{{ route('admin.content-translations.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Add a phrase</a></div>
    <div class="alert alert-light border small mb-0">The customer app shows text you write here (home section titles, banners, categories, offers, messages) in the customer's language. New phrases appear below on their own when the app shows them. Fill in the languages you support. A phrase left empty is shown in English. {{ $missing }} of {{ $total }} still need a translation.</div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="English text"></div>
        <div class="col-md-3"><label class="form-label">Language</label><select name="lang" class="form-select"><option value="">All</option>@foreach(\App\Models\ContentTranslation::LANGUAGES as $c => $n)<option value="{{ $c }}" @selected($lang === $c)>{{ $n }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Show</label><select name="show" class="form-select"><option value="missing" @selected($show === 'missing')>Needs translation</option><option value="all" @selected($show === 'all')>Everything</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
    </form></div></div>

    <form method="POST" action="{{ route('admin.content-translations.update') }}" class="sv-surface">@csrf @method('PUT')
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th style="min-width:220px">English</th>@foreach(\App\Models\ContentTranslation::LANGUAGES as $c => $n)<th style="min-width:180px">{{ $n }}</th>@endforeach<th></th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr>
                    <td><div class="fw-semibold">{{ $r->source }}</div><div class="small text-muted">seen {{ $r->hits }}×{{ $r->is_manual ? ' · added by hand' : '' }}</div></td>
                    @foreach(\App\Models\ContentTranslation::LANGUAGES as $c => $n)
                        <td><input name="tr[{{ $r->id }}][{{ $c }}]" value="{{ old("tr.{$r->id}.{$c}", $r->{$c}) }}" class="form-control form-control-sm" dir="{{ in_array($c, ['ar', 'ur']) ? 'rtl' : 'ltr' }}" maxlength="600"></td>
                    @endforeach
                    <td class="text-end"><button type="submit" form="del-{{ $r->id }}" class="btn btn-sm btn-light" onclick="return confirm('Remove this phrase?')"><i class="fas fa-trash"></i></button></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-language"></i>{{ $show === 'missing' ? 'Nothing needs translating. New phrases appear here when the app shows them.' : 'No phrases yet.' }}</div></td></tr>
            @endforelse
            </tbody></table></div>
        @if($rows->count())<div class="sv-body d-flex justify-content-between align-items-center"><button class="btn btn-pc">Save changes on this page</button><div class="sv-pager">{{ $rows->links() }}</div></div>@endif
    </form>
    @foreach($rows as $r)<form id="del-{{ $r->id }}" method="POST" action="{{ route('admin.content-translations.destroy', $r) }}">@csrf @method('DELETE')</form>@endforeach
</div>
@endsection
