<style>
    :root {
        --ff-primary: {{ App\Models\AppSetting::getValue('primary_color', '#08a126') }};
        --ff-primary-dark: color-mix(in srgb, var(--ff-primary) 78%, #064e3b);
        --ff-ink: #111820;
        --ff-muted: #667085;
        --ff-border: #e6eae7;
        --ff-page: #f7f9f7;
        --ff-soft: #f2f8ef;
        --ff-surface: #ffffff;
    }

    * {
        box-sizing: border-box;
    }

    body {
        background: var(--ff-page) !important;
        color: var(--ff-ink);
        font-family: Inter, "Nunito Sans", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        -webkit-font-smoothing: antialiased;
    }

    .container {
        width: min(1120px, calc(100% - 24px));
        max-width: none !important;
    }

    a {
        color: var(--ff-primary-dark);
        font-weight: 800;
    }

    .container > .card,
    .container .card,
    .container > .bg-white,
    .content-card,
    .section-card,
    .checkout-card,
    .payment-card,
    .restaurant-card,
    .feature-card,
    .blog-card,
    .career-card,
    .faq-item,
    .contact-card,
    .legal-card,
    .auth-card,
    .register-card,
    .summary-card,
    .order-summary,
    .address-card,
    .accordion-item,
    section,
    .intro {
        border: 1px solid var(--ff-border) !important;
        border-radius: 14px !important;
        background: var(--ff-surface) !important;
        box-shadow: 0 8px 22px rgba(16, 24, 40, .045) !important;
    }

    .container > .bg-white,
    .card-body,
    section,
    .intro {
        padding: clamp(18px, 3vw, 28px) !important;
    }

    .hero,
    .hero-section,
    .page-hero,
    .section-hero,
    .auth-hero,
    header {
        position: relative;
        overflow: hidden;
        border-radius: 14px;
        background:
            radial-gradient(circle at 86% 20%, color-mix(in srgb, var(--ff-primary) 16%, transparent), transparent 28%),
            linear-gradient(135deg, #ffffff, var(--ff-soft)) !important;
        color: var(--ff-ink) !important;
        box-shadow: 0 8px 22px rgba(16, 24, 40, .045);
    }

    h1,
    h2,
    h3,
    .display-1,
    .display-2,
    .display-3,
    .display-4,
    .display-5,
    .display-6 {
        color: var(--ff-ink);
        font-weight: 950 !important;
        letter-spacing: -.035em;
    }

    .lead,
    .text-muted,
    p,
    li,
    .accordion-body {
        color: var(--ff-muted) !important;
    }

    .btn,
    button,
    input[type="submit"] {
        border-radius: 10px !important;
        font-weight: 900 !important;
        letter-spacing: 0;
        transition: transform .18s ease, box-shadow .18s ease;
    }

    .btn:hover,
    button:hover,
    input[type="submit"]:hover {
        transform: translateY(-1px);
    }

    .btn-primary,
    .primary-btn,
    button[type="submit"],
    input[type="submit"] {
        border-color: var(--ff-primary) !important;
        color: #ffffff !important;
        background: var(--ff-primary) !important;
        box-shadow: 0 12px 24px color-mix(in srgb, var(--ff-primary) 18%, transparent) !important;
    }

    .btn-outline-primary,
    .btn-light {
        border-color: var(--ff-border) !important;
        background: #fff !important;
        color: var(--ff-primary-dark) !important;
    }

    .form-control,
    .form-select,
    input:not([type="checkbox"]):not([type="radio"]):not([type="file"]),
    select,
    textarea {
        min-height: 46px;
        border: 1px solid var(--ff-border) !important;
        border-radius: 10px !important;
        background: #fff !important;
        box-shadow: none !important;
    }

    .form-control:focus,
    .form-select:focus,
    input:focus,
    select:focus,
    textarea:focus {
        border-color: var(--ff-primary) !important;
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--ff-primary) 14%, transparent) !important;
        outline: 0 !important;
    }

    label {
        color: var(--ff-ink);
        font-weight: 850;
    }

    .accordion-item {
        overflow: hidden;
        margin-bottom: 10px;
    }

    .accordion-button {
        color: var(--ff-ink) !important;
        background: #fff !important;
        box-shadow: none !important;
        font-weight: 900 !important;
    }

    .accordion-button:not(.collapsed) {
        background: var(--ff-soft) !important;
        color: var(--ff-primary-dark) !important;
    }

    .table {
        overflow: hidden;
        border-radius: 12px;
    }

    .table thead th {
        border: 0;
        background: var(--ff-soft);
        color: var(--ff-primary-dark);
        font-size: 12px;
        font-weight: 950;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    .badge,
    .pill,
    .tag,
    .status {
        border-radius: 999px !important;
        font-weight: 850 !important;
        padding: 6px 10px;
    }

    .modal-content,
    .alert {
        border: 1px solid var(--ff-border) !important;
        border-radius: 14px !important;
        background: #fff !important;
        box-shadow: 0 16px 38px rgba(16, 24, 40, .08) !important;
    }

    @media (max-width: 768px) {
        .container {
            width: min(100% - 20px, 1120px);
        }

        .container > .bg-white,
        .card-body,
        section,
        .intro {
            padding: 18px !important;
        }
    }
</style>