@php
    $__avail = \App\Http\Controllers\Admin\Panel\PanelSwitchController::available();
    $__current = \App\Http\Controllers\Admin\Panel\PanelSwitchController::current();
    $__hasOthers = $__avail['ride'] || $__avail['service'];
    $__mustChoose = $__current === null && $__hasOthers;
    if ($__current === null && ! $__hasOthers) {
        session(['admin_panel' => 'main']);
        $__current = 'main';
    }
    $__cards = [
        'main' => ['Main Admin', 'fa-store', '#059669', 'Quick Commerce & Food Delivery: catalogue, categories → subcategories, vendors, orders, drivers, settings.'],
        'ride' => ['Ride & Parcel', 'fa-motorcycle', '#F59E0B', 'Ride bookings, rentals, parcel orders, vehicle types, fares and rental packages.'],
        'service' => ['Service Booking', 'fa-screwdriver-wrench', '#6D28D9', 'Service catalogue, slots, professionals and bookings.'],
    ];
@endphp
<div class="modal fade" id="panelSwitcherModal" tabindex="-1" aria-hidden="true"
     @if($__mustChoose) data-bs-backdrop="static" data-bs-keyboard="false" @endif>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius:18px">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold">{{ $__mustChoose ? 'Which panel do you want to open?' : 'Switch panel' }}</h5>
                    <div class="text-muted small">Each service runs in its own panel. You can switch any time from the top bar.</div>
                </div>
                @unless($__mustChoose)
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                @endunless
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    @foreach($__cards as $key => [$label, $icon, $color, $desc])
                        @continue(! ($__avail[$key] ?? false))
                        <div class="col-md-4">
                            <form method="POST" action="{{ route('admin.panel.switch') }}" class="h-100">
                                @csrf
                                <input type="hidden" name="panel" value="{{ $key }}">
                                <button type="submit" class="w-100 h-100 text-start border rounded-4 p-3 bg-white panel-card {{ $__current === $key ? 'panel-card-active' : '' }}" style="--pc: {{ $color }}">
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-3 mb-2" style="width:44px;height:44px;background:{{ $color }}1a;color:{{ $color }}"><i class="fas {{ $icon }} fa-lg"></i></span>
                                    <div class="fw-bold">{{ $label }} @if($__current === $key)<span class="badge bg-success ms-1">Current</span>@endif</div>
                                    <div class="text-muted small mt-1">{{ $desc }}</div>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
                @if(! $__avail['ride'] || ! $__avail['service'])
                    <div class="alert alert-light border small mt-3 mb-0">
                        <i class="fas fa-circle-info me-1"></i>
                        @if(! $__avail['ride']) Ride &amp; Parcel is disabled. @endif
                        @if(! $__avail['service']) Service Booking is disabled. @endif
                        Enable them in <a href="{{ route('admin.services.index') }}">Admin → Services</a> to get their panels.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
<style>
    .panel-card{transition:.15s;cursor:pointer}
    .panel-card:hover,.panel-card-active{border-color:var(--pc)!important;box-shadow:0 6px 20px rgba(15,23,42,.12);transform:translateY(-2px)}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('panelSwitcherModal');
    if (!el || typeof bootstrap === 'undefined') return;
    var modal = new bootstrap.Modal(el);
    window.openPanelSwitcher = function () { modal.show(); };
    @if($__mustChoose) modal.show(); @endif
});
</script>
