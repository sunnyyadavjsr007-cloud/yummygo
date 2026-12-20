{{-- Shared look for the service marketplace admin screens: same language as the main HyperDash reports (hero, rounded surfaces, KPI tiles). Include inside @section('styles'). --}}
<style>
    .sv-shell { display: flex; flex-direction: column; gap: 1.25rem; }
    .sv-hero { position: relative; overflow: hidden; padding: 1.75rem 2rem; border-radius: 26px; color: #fff;
        background: radial-gradient(circle at top right, rgba(255,255,255,.22), transparent 36%), linear-gradient(135deg, #171717 0%, #2e1065 46%, #6d28d9 100%);
        box-shadow: 0 22px 48px rgba(15,23,42,.16); }
    .sv-hero::after { content: ''; position: absolute; right: -36px; bottom: -42px; width: 170px; height: 170px; border-radius: 999px; background: rgba(255,255,255,.08); }
    .sv-hero h2 { font-size: 1.7rem; font-weight: 800; letter-spacing: -.03em; margin: 0 0 .5rem; }
    .sv-hero p { max-width: 760px; color: rgba(255,255,255,.8); margin: 0 0 .9rem; font-size: .94rem; }
    .sv-chips { display: flex; flex-wrap: wrap; gap: .6rem; }
    .sv-chip { display: inline-flex; align-items: center; gap: .45rem; padding: .5rem .85rem; border-radius: 999px; background: rgba(255,255,255,.13); color: #fff; font-size: .82rem; font-weight: 600; text-decoration: none; backdrop-filter: blur(12px); }
    .sv-chip i { color: #c4b5fd; }
    a.sv-chip:hover { background: rgba(255,255,255,.22); color: #fff; }
    .sv-surface { border: 0; border-radius: 22px; background: #fff; box-shadow: 0 18px 40px rgba(15,23,42,.07); overflow: hidden; }
    .sv-surface > .sv-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1.15rem 1.35rem .35rem; }
    .sv-surface > .sv-head h5 { margin: 0; font-weight: 800; letter-spacing: -.02em; }
    .sv-surface > .sv-head .sub { color: #64748b; font-size: .82rem; }
    .sv-surface > .sv-body { padding: 1.1rem 1.35rem 1.35rem; }
    .sv-filter .form-label, .sv-form .form-label { font-size: .74rem; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; margin-bottom: .3rem; }
    .sv-filter .form-control, .sv-filter .form-select, .sv-form .form-control, .sv-form .form-select { min-height: 44px; border-radius: 13px; border-color: #e5e7eb; box-shadow: none; }
    .sv-form textarea.form-control { min-height: 96px; }
    .sv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 1rem; }
    .sv-kpi { padding: 1.1rem 1.2rem; border-radius: 20px; background: #fff; box-shadow: 0 14px 32px rgba(15,23,42,.07); position: relative; overflow: hidden; }
    .sv-kpi .ic { position: absolute; right: 14px; top: 14px; width: 36px; height: 36px; border-radius: 12px; display: grid; place-items: center; background: var(--pc-soft); color: var(--pc); }
    .sv-kpi .l { font-size: .74rem; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; padding-right: 44px; }
    .sv-kpi .v { font-size: 1.55rem; font-weight: 800; letter-spacing: -.02em; margin-top: .25rem; }
    .sv-kpi .n { font-size: .78rem; color: #64748b; }
    .sv-table { margin: 0; }
    .sv-table thead th { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; background: #f8fafc; border-bottom: 0; white-space: nowrap; }
    .sv-table tbody tr:hover { background: #faf9ff; }
    .sv-table td { vertical-align: middle; }
    .sv-empty { text-align: center; padding: 2.6rem 1rem; color: #64748b; }
    .sv-empty i { font-size: 2rem; color: #c4b5fd; display: block; margin-bottom: .6rem; }
    .sv-bar { height: 10px; border-radius: 6px; background: linear-gradient(90deg, #6d28d9, #a78bfa); }
    .sv-kv { display: grid; grid-template-columns: 170px 1fr; gap: .55rem 1rem; font-size: .92rem; }
    .sv-kv dt { color: #6b7280; font-weight: 600; margin: 0; }
    .sv-kv dd { margin: 0; font-weight: 600; }
    .sv-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
    .btn-soft { background: var(--pc-soft); color: var(--pc); border: 0; font-weight: 700; }
    .btn-soft:hover { filter: brightness(.95); color: var(--pc); }
    .sv-pager .pagination { margin: 0; }
</style>
