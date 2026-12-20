@include('panels.service.market._ui')
<style>
    :root { --pc: var(--primary, #435ebe); --pc-soft: color-mix(in srgb, var(--primary, #435ebe) 8%, transparent); }
    .btn-pc { background: var(--pc); color: #fff; border: 0; }
    .btn-pc:hover { filter: brightness(.92); color: #fff; }
    .badge-st { padding: 4px 10px; border-radius: 99px; font-size: 12px; font-weight: 700; background: #e2e8f0; color: #334155; white-space: nowrap; }
    .badge-st.ok { background: #dcfce7; color: #166534; } .badge-st.warn { background: #fef3c7; color: #92400e; }
    .badge-st.bad { background: #fee2e2; color: #991b1b; } .badge-st.info { background: #dbeafe; color: #1e40af; }
</style>
