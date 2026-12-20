@once
<style>
:root {
    --parcel-yellow: #ffc107;
    --parcel-yellow-soft: #fff8df;
    --parcel-green: #19a64a;
    --parcel-red: #ef4444;
    --parcel-blue: #1976d2;
    --parcel-ink: #111827;
    --parcel-muted: #6b7280;
    --parcel-faint: #9ca3af;
    --parcel-line: #eef0f4;
    --parcel-canvas: #f7f8fb;
    --parcel-card: #ffffff;
    --parcel-radius: 16px;
    --parcel-shadow: 0 8px 22px rgba(15, 23, 42, .06);
}

.pac-container {
    z-index: 100000 !important;
    border-radius: 14px;
    box-shadow: 0 18px 44px rgba(17, 24, 39, .16);
    border: 1px solid var(--parcel-line);
    overflow: hidden;
    font-family: inherit;
}

.pac-item { padding: 10px 12px; cursor: pointer; }

.fm-parcel-flow {
    min-height: 100vh;
    padding: 12px 0 calc(70px + var(--fm-safe-bottom, 0px));
    background: var(--fm-bg, var(--parcel-canvas));
}

.fm-parcel-flow .fm-container {
    width: 100%;
    max-width: 480px;
    margin-inline: auto;
    padding: 0 12px;
    background: transparent;
    border: 0;
    border-radius: 0;
    box-shadow: none;
}

.fm-parcel-topbar,
.fm-parcel-hero-panel__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.fm-parcel-back {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 12px;
    background: #fff;
    color: var(--parcel-ink);
    border: 1px solid var(--parcel-line);
    font-size: 18px;
    font-weight: 900;
    text-decoration: none;
}

.fm-parcel-hero-panel {
    background: #fff;
    border: 1px solid var(--parcel-line);
    border-radius: var(--parcel-radius);
    box-shadow: var(--parcel-shadow);
    padding: 14px;
    margin-bottom: 14px;
}

.fm-parcel-hero-panel.is-dark {
    color: #fff;
    background: linear-gradient(145deg, #111827, #263238);
}

.fm-parcel-hero-panel.is-center { text-align: center; }

.fm-parcel-eyebrow {
    display: inline-flex;
    width: fit-content;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    background: var(--parcel-yellow-soft);
    color: #9a6700;
    font-size: 11px;
    font-weight: 900;
}

.fm-parcel-hero-panel h1 {
    margin: 8px 0 4px;
    color: var(--parcel-ink);
    font-size: 20px;
    line-height: 1.12;
    font-weight: 900;
    letter-spacing: 0;
}

.fm-parcel-hero-panel.is-dark h1 { color: #fff; }

.fm-parcel-hero-panel p {
    margin: 0;
    color: var(--parcel-muted);
    font-size: 13px;
    line-height: 1.45;
}

.fm-parcel-hero-panel.is-dark p { color: rgba(255,255,255,.76); }

.fm-parcel-box {
    width: 96px;
    height: 82px;
    display: grid;
    place-items: center;
    border-radius: 18px;
    background: var(--parcel-yellow-soft);
    box-shadow: 0 14px 28px rgba(245, 158, 11, .16);
    overflow: hidden;
}

.fm-parcel-box::before { content: none; }

.fm-parcel-asset {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.fm-parcel-asset--hero { padding: 8px; }

.fm-parcel-asset--badge {
    width: 58px;
    height: 58px;
}

.fm-parcel-icon-badge {
    width: 82px;
    height: 82px;
    border-radius: 28px;
    margin: 10px auto 2px;
    display: grid;
    place-items: center;
    background: var(--parcel-yellow-soft);
    color: var(--parcel-ink);
    font-size: 30px;
    font-weight: 1000;
    box-shadow: 0 18px 34px rgba(245,158,11,.18);
}

.fm-parcel-success-ring {
    width: 90px;
    height: 90px;
    margin: 12px auto 4px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--parcel-green);
    color: #fff;
    font-size: 42px;
    font-weight: 1000;
    box-shadow: 0 16px 32px rgba(25, 166, 74, .22);
}

.fm-parcel-steps {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 6px;
    margin: 0 0 14px;
}

.fm-parcel-step {
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 7px;
    border-radius: 12px;
    background: #fff;
    border: 1px solid var(--parcel-line);
    color: var(--parcel-muted);
    text-decoration: none;
}

.fm-parcel-step span {
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    width: 23px;
    height: 23px;
    border-radius: 8px;
    background: #f5f6f8;
    color: var(--parcel-muted);
    font-size: 12px;
    font-weight: 900;
}

.fm-parcel-step strong {
    min-width: 0;
    font-size: 12px;
    font-weight: 900;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.fm-parcel-step.is-active,
.fm-parcel-step.is-done {
    border-color: var(--parcel-yellow);
    background: var(--parcel-yellow-soft);
    color: var(--parcel-ink);
}

.fm-parcel-step.is-active span {
    background: var(--parcel-yellow);
    color: var(--parcel-ink);
}

.fm-parcel-step.is-done span {
    background: var(--parcel-green);
    color: #fff;
}

.fm-parcel-card {
    background: var(--parcel-card);
    border: 1px solid var(--parcel-line);
    border-radius: var(--parcel-radius);
    box-shadow: var(--parcel-shadow);
    padding: 14px;
    margin-bottom: 12px;
}

.fm-parcel-card h2,
.fm-parcel-section-title {
    margin: 0 0 4px;
    color: var(--parcel-ink);
    font-size: 16px;
    font-weight: 900;
}

.fm-parcel-card > p,
.fm-parcel-section-subtitle {
    margin: 0 0 14px;
    color: var(--parcel-muted);
    font-size: 13px;
    line-height: 1.45;
}

.fm-parcel-map-shell {
    min-height: 210px;
    border-radius: 22px;
    overflow: hidden;
    position: relative;
    margin-bottom: -28px;
    background:
        linear-gradient(110deg, transparent 44%, rgba(25, 118, 210, .78) 45%, rgba(25, 118, 210, .78) 47%, transparent 48%),
        linear-gradient(28deg, transparent 40%, rgba(255,255,255,.95) 41%, rgba(255,255,255,.95) 46%, transparent 47%),
        linear-gradient(90deg, rgba(255,255,255,.35) 1px, transparent 1px),
        linear-gradient(rgba(255,255,255,.35) 1px, transparent 1px),
        linear-gradient(135deg, #eaf2ec, #f2f6ef 55%, #e8f1f4);
    background-size: cover, cover, 34px 34px, 34px 34px, cover;
    border: 1px solid rgba(255, 193, 7, .45);
    box-shadow: var(--parcel-shadow);
}

.fm-parcel-map-pin {
    position: absolute;
    left: 50%;
    top: 48%;
    z-index: 2;
    width: 42px;
    height: 42px;
    transform: translate(-50%, -100%) rotate(-45deg);
    border-radius: 17px 17px 17px 4px;
    background: var(--parcel-yellow);
    color: var(--parcel-ink);
    display: grid;
    place-items: center;
    box-shadow: 0 14px 28px rgba(146, 64, 14, .24);
}

.fm-parcel-map-pin span {
    transform: rotate(45deg);
    font-size: 11px;
    font-weight: 1000;
}

.fm-parcel-map-chip {
    position: absolute;
    left: 14px;
    right: 14px;
    bottom: 14px;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-radius: 16px;
    background: rgba(255,255,255,.88);
    backdrop-filter: blur(12px);
    padding: 10px 12px;
    color: #374151;
    font-size: 12px;
    font-weight: 900;
}

.fm-parcel-bottom-sheet {
    position: relative;
    border-radius: 28px 28px var(--parcel-radius) var(--parcel-radius);
    padding-top: 22px;
    box-shadow: 0 -10px 30px rgba(17, 24, 39, .09);
}

.fm-parcel-bottom-sheet::before {
    content: "";
    position: absolute;
    top: 9px;
    left: 50%;
    width: 42px;
    height: 4px;
    border-radius: 999px;
    background: #d1d5db;
    transform: translateX(-50%);
}

.fm-parcel-field {
    display: grid;
    gap: 5px;
    margin-bottom: 12px;
}

.fm-parcel-field:last-child { margin-bottom: 0; }

.fm-parcel-field label,
.fm-parcel-label {
    color: var(--parcel-muted);
    font-size: 12px;
    font-weight: 900;
}

.fm-parcel-field input,
.fm-parcel-field select,
.fm-parcel-field textarea,
.fm-parcel-saved {
    width: 100%;
    min-height: 44px;
    border: 1.5px solid var(--parcel-line);
    border-radius: 12px;
    background: #fbfbfc;
    color: var(--parcel-ink);
    font-size: 14px;
    padding: 10px 12px;
    outline: none;
}

.fm-parcel-field textarea {
    min-height: 74px;
    resize: vertical;
}

.fm-parcel-field input:focus,
.fm-parcel-field select:focus,
.fm-parcel-field textarea:focus {
    border-color: var(--parcel-yellow);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(255,193,7,.16);
}

.fm-parcel-grid-2,
.fm-parcel-grid-3,
.fm-parcel-action-grid {
    display: grid;
    gap: 10px;
}

.fm-parcel-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.fm-parcel-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.fm-parcel-action-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }

.fm-parcel-actions {
    display: flex;
    gap: 10px;
    margin-top: 14px;
}

.fm-parcel-btn {
    min-height: 48px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 12px;
    border: 1px solid transparent;
    padding: 11px 16px;
    font-size: 14px;
    font-weight: 900;
    text-decoration: none;
    cursor: pointer;
}

.fm-parcel-btn--primary {
    flex: 1;
    background: var(--parcel-yellow);
    color: var(--parcel-ink);
}

.fm-parcel-btn--secondary {
    background: #fff;
    color: var(--parcel-ink);
    border-color: var(--parcel-line);
}

.fm-parcel-btn:disabled {
    opacity: .55;
    cursor: not-allowed;
}

.fm-parcel-detect {
    width: 100%;
    min-height: 42px;
    border-radius: 12px;
    border: 1px solid var(--parcel-line);
    background: #fff;
    color: var(--parcel-ink);
    font-size: 13px;
    font-weight: 900;
    padding: 9px 11px;
}

.fm-parcel-alert {
    padding: 12px 14px;
    border-radius: 14px;
    margin-bottom: 12px;
    background: #fef2f2;
    color: #991b1b;
    font-size: 13px;
    font-weight: 800;
}

.fm-parcel-review {
    display: grid;
    gap: 0;
}

.fm-parcel-review-row {
    display: flex;
    justify-content: space-between;
    gap: 14px;
    padding: 9px 0;
    border-bottom: 1px solid var(--parcel-line);
    font-size: 13px;
}

.fm-parcel-review-row:last-child { border-bottom: 0; }

.fm-parcel-review-row span { color: var(--parcel-muted); }

.fm-parcel-review-row strong {
    color: var(--parcel-ink);
    text-align: right;
    font-weight: 900;
}

.fm-parcel-total {
    margin-top: 12px;
    padding: 13px 14px;
    border-radius: 14px;
    background: var(--parcel-yellow-soft);
    border: 1px solid #ffe08a;
    color: var(--parcel-ink);
    display: flex;
    justify-content: space-between;
    font-weight: 1000;
}

.fm-parcel-payment-grid {
    display: grid;
    gap: 10px;
}

.fm-parcel-payment-option,
.fm-parcel-feature-row,
.fm-parcel-mini-action,
.fm-parcel-booking-card {
    display: flex;
    align-items: center;
    gap: 12px;
    border-radius: 12px;
    background: #fff;
    border: 1px solid var(--parcel-line);
    padding: 11px 12px;
    color: var(--parcel-ink);
    text-decoration: none;
}

.fm-parcel-payment-option input { flex: 0 0 auto; }

.fm-parcel-payment-option span,
.fm-parcel-feature-row span,
.fm-parcel-mini-action span,
.fm-parcel-booking-card span {
    min-width: 0;
    display: grid;
    gap: 2px;
}

.fm-parcel-payment-option strong,
.fm-parcel-feature-row strong,
.fm-parcel-mini-action strong,
.fm-parcel-booking-card strong {
    font-size: 13px;
    font-weight: 900;
    color: var(--parcel-ink);
}

.fm-parcel-payment-option small,
.fm-parcel-feature-row small,
.fm-parcel-mini-action small,
.fm-parcel-booking-card small {
    font-size: 12px;
    color: var(--parcel-muted);
    line-height: 1.35;
}

.fm-parcel-feature-icon,
.fm-parcel-mini-icon {
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 12px;
    background: var(--parcel-yellow-soft);
    color: var(--parcel-ink);
    font-size: 13px;
    font-weight: 1000;
}

.fm-parcel-mini-action {
    flex-direction: column;
    align-items: flex-start;
    min-height: 86px;
}

.fm-parcel-mini-action .fm-parcel-mini-icon { margin-bottom: 2px; }

.fm-parcel-booking-card {
    justify-content: space-between;
    margin-bottom: 10px;
}

.fm-parcel-booking-card b,
.fm-parcel-status-pill {
    flex: 0 0 auto;
    border-radius: 999px;
    padding: 4px 10px;
    background: #fef3c7;
    color: #b45309;
    font-size: 10px;
    font-weight: 1000;
    text-transform: uppercase;
}

.fm-parcel-tabs {
    height: 38px;
    display: flex;
    gap: 8px;
    overflow-x: auto;
    margin-bottom: 14px;
    scrollbar-width: none;
}

.fm-parcel-tabs::-webkit-scrollbar { display: none; }

.fm-parcel-tab {
    border: 1px solid var(--parcel-line);
    background: #fff;
    color: var(--parcel-muted);
    border-radius: 10px;
    min-width: max-content;
    padding: 8px 15px;
    font-size: 13px;
    font-weight: 900;
    text-decoration: none;
}

.fm-parcel-tab.is-active {
    border-color: var(--parcel-yellow);
    background: var(--parcel-yellow-soft);
    color: var(--parcel-ink);
}

.fm-parcel-empty {
    text-align: center;
    padding: 42px 16px;
    color: var(--parcel-muted);
}

.fm-parcel-empty .fm-parcel-icon-badge {
    width: 74px;
    height: 74px;
    font-size: 26px;
}

.fm-parcel-driver-card {
    display: flex;
    align-items: center;
    gap: 12px;
}

.fm-parcel-driver-card__avatar {
    width: 52px;
    height: 52px;
    border-radius: 18px;
    display: grid;
    place-items: center;
    background: #f3f4f6;
    color: var(--parcel-ink);
    font-size: 20px;
    font-weight: 1000;
}

.fm-parcel-driver-card small {
    display: block;
    color: var(--parcel-muted);
    font-size: 12px;
    margin-top: 2px;
}

.fm-parcel-driver-card__rating {
    margin-left: auto;
    border-radius: 999px;
    padding: 5px 9px;
    background: var(--parcel-yellow-soft);
    color: #9a6700;
    font-size: 12px;
    font-weight: 900;
}

.fm-parcel-timeline {
    display: grid;
    gap: 0;
}

.fm-parcel-timeline__item {
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 0;
    color: var(--parcel-muted);
}

.fm-parcel-timeline__item span {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: #f3f4f6;
    color: var(--parcel-muted);
    font-size: 11px;
    font-weight: 900;
}

.fm-parcel-timeline__item strong {
    font-size: 13px;
    font-weight: 900;
}

.fm-parcel-timeline__item.is-done span,
.fm-parcel-timeline__item.is-active span {
    background: var(--parcel-green);
    color: #fff;
}

.fm-parcel-timeline__item.is-active strong { color: var(--parcel-ink); }

.fm-parcel-otp-box {
    border-radius: 14px;
    border: 1px solid var(--parcel-line);
    background: #fff;
    padding: 12px;
    text-align: center;
}

.fm-parcel-otp-box small {
    display: block;
    color: var(--parcel-muted);
    font-size: 11px;
    font-weight: 900;
    margin-bottom: 6px;
}

.fm-parcel-otp-box strong {
    letter-spacing: .22em;
    font-size: 22px;
    color: var(--parcel-ink);
}

.fm-parcel-otp-box span {
    display: block;
    margin-top: 6px;
    color: var(--parcel-muted);
    font-size: 11px;
    line-height: 1.35;
}

.fm-parcel-bottom-nav {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
    margin-top: 14px;
    padding: 8px;
    border-radius: 18px;
    background: #fff;
    border: 1px solid var(--parcel-line);
}

.fm-parcel-bottom-nav a {
    display: grid;
    place-items: center;
    gap: 3px;
    color: var(--parcel-muted);
    text-decoration: none;
    font-size: 11px;
    font-weight: 900;
}

.fm-parcel-bottom-nav span {
    display: grid;
    place-items: center;
    width: 27px;
    height: 27px;
    border-radius: 10px;
}

.fm-parcel-bottom-nav a.is-active {
    color: var(--parcel-ink);
}

.fm-parcel-bottom-nav a.is-active span {
    background: var(--parcel-yellow-soft);
}

.fm-pagination {
    display: flex;
    justify-content: center;
    gap: 6px;
    margin-top: 16px;
}

.fm-pagination a,
.fm-pagination span {
    padding: 6px 12px;
    border-radius: 10px;
    border: 1px solid var(--parcel-line);
    font-size: 13px;
    text-decoration: none;
    color: var(--parcel-ink);
}

.fm-pagination .active {
    background: var(--parcel-yellow);
    color: var(--parcel-ink);
    border-color: var(--parcel-yellow);
}

@media (max-width: 420px) {
    .fm-parcel-flow .fm-container {
        padding: 0 12px;
    }

    .fm-parcel-grid-2,
    .fm-parcel-grid-3,
    .fm-parcel-action-grid {
        grid-template-columns: 1fr;
    }

    .fm-parcel-actions { flex-direction: column-reverse; }
    .fm-parcel-btn { width: 100%; }
}

@media (max-width: 380px) {
    .fm-parcel-flow .fm-container { padding: 0 8px; }
}

@media (min-width: 481px) {
    .fm-parcel-flow .fm-container {
        max-width: 600px;
        padding: 0 16px;
    }
}
</style>
@endonce
