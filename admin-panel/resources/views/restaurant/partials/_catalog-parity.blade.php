{{-- The store panel draws at 90%. Catalogue pages use the admin's sizes and spacing, so they undo that here and tighten what the store theme loosens. --}}
<style>
    :root { --pc: var(--primary, #4f46e5); }
    .page-content .sv-shell { zoom: 1.1111; max-width: none; gap: 1.25rem; }
    .page-content .sv-shell .sv-shell { zoom: 1; }
    body .page-content .sv-shell .sv-table tbody td { padding: .85rem 1rem; vertical-align: middle; }
    body .page-content .sv-shell .sv-table thead th { padding: .8rem 1rem; }
    .page-content .sv-shell .sv-head { padding-top: 1.15rem; }
    .page-content .sv-shell .sv-crumb { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .75rem; }
    .page-content .sv-shell .sv-crumb .path { color: #64748b; font-size: .82rem; font-weight: 600; }
    .page-content .sv-shell .alert { margin-bottom: 0; }
    .page-content .sv-shell .form-label { font-size: .74rem; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; margin-bottom: .3rem; }
    .page-content .sv-shell .form-control, .page-content .sv-shell .form-select { min-height: 44px; border-radius: 13px; border-color: #e5e7eb; box-shadow: none; }
    .page-content .sv-shell textarea.form-control { min-height: 0; }
    .page-content .sv-shell .input-group > .form-control, .page-content .sv-shell .input-group > .input-group-text { border-radius: 13px; }
    .page-content .sv-shell .btn { border-radius: 12px; font-weight: 600; }
    .page-content .sv-shell .btn-sm { padding: .45rem .85rem; }
</style>
