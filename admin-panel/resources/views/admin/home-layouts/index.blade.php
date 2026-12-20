@extends('layouts.admin')

@section('title', 'Home Layouts (Per Service)')

@section('content')
<div class="container-fluid py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
      <h1 class="h4 fw-bold mb-1">Home Layout Builder (Per Service)</h1>
      <p class="text-muted small mb-0">Build and publish HyperCom-style home screens independently for each service (Express, Food, Ride &amp; Parcel, Services).</p>
    </div>
    <div class="d-flex gap-2">
      <a href="{{ route('admin.product-cards.index') }}" class="btn btn-outline-primary btn-sm fw-semibold">Product Card Builder</a>
      <button class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#newLayoutModal">+ New Service Layout</button>
    </div>
  </div>

  @if(session('success'))
    <div class="alert alert-success py-2 small">{{ session('success') }}</div>
  @endif

  <div class="d-flex flex-wrap gap-2 mb-4">
    <a href="{{ route('admin.home-layouts.index') }}" class="btn btn-sm {{ $selectedService === '' ? 'btn-dark' : 'btn-outline-secondary' }}">All Services</a>
    @foreach($services as $svc)
      <a href="{{ route('admin.home-layouts.index', ['service' => $svc['slug']]) }}"
         class="btn btn-sm {{ $selectedService === $svc['slug'] ? 'btn-primary' : 'btn-outline-secondary' }}">
        {{ $svc['name'] }}
      </a>
    @endforeach
  </div>

  <div class="row g-3">
    @forelse($layouts as $layout)
      <div class="col-md-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100 rounded-4">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="badge rounded-pill text-bg-primary text-uppercase">{{ $layout->service_slug }}</span>
              <span class="badge rounded-pill {{ $layout->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                {{ $layout->is_active ? 'Active' : 'Inactive' }}
              </span>
            </div>
            <h5 class="fw-bold mb-1">{{ $layout->name }}</h5>
            <p class="text-muted small mb-3">
              Status: <strong>{{ ucfirst($layout->status) }}</strong>
              @if($layout->published_at) · Published {{ $layout->published_at->diffForHumans() }} @endif
              · {{ count(data_get($layout->published_json ?? $layout->draft_json, 'sections', [])) }} sections
            </p>
            <div class="mb-3 d-flex gap-1 flex-wrap">
              @if($layout->scheduled_publish_at)
                <span class="badge text-bg-info"><i class="fas fa-clock me-1"></i>Goes live {{ $layout->scheduled_publish_at->format('d M, H:i') }}</span>
              @endif
              @if($layout->hasUnpublishedChanges())
                <span class="badge text-bg-warning">Unpublished changes</span>
              @endif
            </div>
            <div class="mt-auto d-flex gap-2">
              <a href="{{ route('admin.home-layouts.edit', $layout) }}" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">Open Builder</a>
              <form method="POST" action="{{ route('admin.home-layouts.duplicate', $layout) }}">@csrf<button class="btn btn-outline-secondary btn-sm" title="Duplicate"><i class="fas fa-clone"></i></button></form>
              <form method="POST" action="{{ route('admin.home-layouts.toggle', $layout) }}">
                @csrf
                <button class="btn btn-outline-secondary btn-sm">{{ $layout->is_active ? 'Pause' : 'Activate' }}</button>
              </form>
              <form method="POST" action="{{ route('admin.home-layouts.destroy', $layout) }}" onsubmit="return confirm('Delete this layout?')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger btn-sm">Delete</button>
              </form>
            </div>
          </div>
        </div>
      </div>
    @empty
      <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 p-5 text-center">
          <h5 class="fw-bold">No home layouts yet</h5>
          <p class="text-muted small mb-3">Create a home layout for any service to customize sections, headers, and product card designs.</p>
          <div><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newLayoutModal">+ Create First Layout</button></div>
        </div>
      </div>
    @endforelse
  </div>
</div>

<div class="modal fade" id="newLayoutModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4 border-0" method="POST" action="{{ route('admin.home-layouts.store') }}">
      @csrf
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Create Service Home Layout</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-bold">Layout Name</label>
          <input type="text" name="name" class="form-control" placeholder="e.g. Express Default Home" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-bold">Service</label>
          <select name="service_slug" class="form-select" required>
            @foreach($services as $svc)
              <option value="{{ $svc['slug'] }}" {{ $selectedService === $svc['slug'] ? 'selected' : '' }}>{{ $svc['name'] }} ({{ $svc['slug'] }})</option>
            @endforeach
          </select>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm fw-semibold">Create &amp; Open Editor</button>
      </div>
    </form>
  </div>
</div>
@endsection
