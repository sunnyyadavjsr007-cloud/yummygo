@extends('layouts.admin')

@section('title', 'Product Card Builder')

@section('content')
<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="h4 fw-bold mb-1">Product Card Builder</h1>
      <p class="text-muted small mb-0">Design reusable product cards and assign them to any Home Layout section or set a global default.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="{{ route('admin.home-layouts.index') }}" class="btn btn-outline-secondary btn-sm">← Home Layouts</a>
      <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#importCardModal"><i class="fas fa-file-import me-1"></i> Import JSON</button>
      <button class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#newCardModal">+ New Card Design</button>
    </div>
  </div>

  @if(session('success'))
    <div class="alert alert-success py-2 small">{{ session('success') }}</div>
  @endif

  <div class="row g-3">
    @foreach($designs as $design)
      @php $uses = $usage[$design->id] ?? []; @endphp
      <div class="col-md-6 col-xl-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h6 class="fw-bold mb-0">{{ $design->name }}</h6>
              @if($design->is_default)
                <span class="badge text-bg-success">Default</span>
              @endif
            </div>
            <div class="pcd-live rounded-3 d-flex gap-2 justify-content-center align-items-start p-3 mb-2" style="background:#f8fafc;min-height:230px;overflow:hidden;" data-config='@json($design->config)'></div>
            <p class="text-muted small mb-1">
              {{ $design->layout_mode === 'freedraw' ? 'Free-style canvas' : 'Studio' }} · Button <strong>{{ data_get($design->config, 'button.type', 'pill') }}</strong> · Radius <strong>{{ data_get($design->config, 'container.radius', 16) }}px</strong>
            </p>
            <p class="small mb-3 {{ $uses ? 'text-success' : 'text-muted' }}" title="{{ implode("
", $uses) }}">
              <i class="fas fa-link me-1"></i>{{ $uses ? 'Used in ' . count($uses) . ' section' . (count($uses) > 1 ? 's' : '') . ': ' . implode(', ', array_slice($uses, 0, 2)) . (count($uses) > 2 ? '…' : '') : 'Not mapped to any section yet' }}
            </p>
            <div class="mt-auto d-flex gap-2 flex-wrap">
              <a href="{{ route('admin.product-cards.edit', $design) }}" class="btn btn-primary btn-sm flex-grow-1">Customize</a>
              <form method="POST" action="{{ route('admin.product-cards.clone', $design) }}">@csrf<button class="btn btn-outline-secondary btn-sm" title="Duplicate"><i class="fas fa-clone"></i></button></form>
              @unless($design->is_default)
                <form method="POST" action="{{ route('admin.product-cards.default', $design) }}">@csrf<button class="btn btn-outline-success btn-sm">Set Default</button></form>
                <form method="POST" action="{{ route('admin.product-cards.destroy', $design) }}" onsubmit="return confirm('Delete card design?{{ $uses ? ' It is used by ' . count($uses) . ' section(s); they will fall back to the default card.' : '' }}')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash"></i></button></form>
              @endunless
            </div>
          </div>
        </div>
      </div>
    @endforeach
  </div>
</div>

<div class="modal fade" id="importCardModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4 border-0" method="POST" action="{{ route('admin.product-cards.import') }}">
      @csrf
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Import Card Design JSON</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        @error('json')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
        <input type="text" name="name" class="form-control mb-2" placeholder="Design name" required value="{{ old('name') }}">
        <textarea name="json" rows="8" class="form-control font-monospace small" placeholder="Paste the JSON from another design's Export JSON" required>{{ old('json') }}</textarea>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm fw-semibold">Import</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="newCardModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4 border-0" method="POST" action="{{ route('admin.product-cards.store') }}">
      @csrf
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">New Product Card Design</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-bold">Design Name</label>
          <input type="text" name="name" class="form-control" placeholder="e.g. Flash Deal Amber Card" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-bold">Starting Preset</label>
          <select name="preset" class="form-select">
            @foreach(array_keys($presets) as $key)
              <option value="{{ $key }}">{{ ucwords(str_replace('_', ' ', $key)) }}</option>
            @endforeach
          </select>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm fw-semibold">Create</button>
      </div>
    </form>
  </div>
</div>
@include('admin.partials._pcd-renderer')
<script>
(async function () {
  let items = [];
  try { items = (await (await fetch(@json(route('admin.product-cards.sample-products')), { headers: { Accept: 'application/json' } })).json()).data || []; } catch (e) {}
  const list = items.filter((p) => p.image).concat(items.filter((p) => !p.image), PCD.SAMPLE);
  document.querySelectorAll('.pcd-live').forEach((el, n) => {
    const cfg = JSON.parse(el.dataset.config || '{}');
    el.innerHTML = [0, 1].map((i) => PCD.card(cfg, list[(n + i) % list.length], { qty: i === 1 && n % 2 ? 1 : 0, width: 132 })).join('');
  });
  @if($errors->has('json')) new bootstrap.Modal(document.getElementById('importCardModal')).show(); @endif
})();
</script>
@endsection
