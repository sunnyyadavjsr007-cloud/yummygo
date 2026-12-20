{{-- Same look as the service panel and the main HyperDash admin, in the Ride & Parcel amber. --}}
@include('panels.service.market._ui')
<style>
    .sv-hero { background: radial-gradient(circle at top right, rgba(255,255,255,.22), transparent 36%), linear-gradient(135deg, #171717 0%, #2b1f16 42%, #f97316 100%); }
    .sv-chip i { color: #fdba74; }
    .sv-bar { background: linear-gradient(90deg, #d97706, #fbbf24); }
    .sv-table tbody tr:hover { background: #fffaf0; }
    .sv-empty i { color: #fdba74; }
    .sv-thumb { width: 54px; height: 54px; border-radius: 14px; object-fit: cover; background: #f1f5f9; border: 1px solid #e5e7eb; }
    .sv-thumb.lg { width: 120px; height: 120px; border-radius: 22px; }
    .sv-thumb-ph { width: 54px; height: 54px; border-radius: 14px; display: grid; place-items: center; background: var(--pc-soft); color: var(--pc); font-size: 1.2rem; }
    .sv-thumb-ph.lg { width: 120px; height: 120px; border-radius: 22px; font-size: 2.4rem; }
</style>
