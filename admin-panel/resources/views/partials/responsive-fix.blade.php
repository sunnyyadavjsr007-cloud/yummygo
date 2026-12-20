{{-- Phone and tablet safety net for every panel page: content never wider than the screen, tables scroll inside their own card, toolbars wrap, spacing stays even. --}}
<style>
    .page-content { min-width: 0; }
    /* a long table or toolbar may never stretch the page, on any screen */
    .page-content > *, .page-content section, .page-content .row > *, .page-content [class*="-grid"] > *, .page-content [class*="-shell"] > *, .page-content [class*="-surface"] { min-width: 0; max-width: 100%; }
    .page-content img, .page-content svg, .page-content canvas, .page-content video, .page-content iframe { max-width: 100%; }
    .page-content pre, .page-content code { white-space: pre-wrap; word-break: break-word; }
    .table-responsive { -webkit-overflow-scrolling: touch; }
    .table-responsive > .table { margin-bottom: 0; }

    @media (max-width: 991.98px) {
        /* grids and rows may shrink below their content, so a long cell can no longer widen the whole page */
        .page-content > *, .page-content section, .page-content .row > *, .page-content [class*="-grid"], .page-content [class*="-shell"], .page-content [class*="-surface"], .page-content [class*="-card"] { min-width: 0; max-width: 100%; }
        .page-content [class*="-grid"] { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .page-content .sv-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .page-content .row { --bs-gutter-x: 1rem; }
        .page-content .d-flex.justify-content-between, .page-content .page-header, .page-content .ff-page-hero, .sv-head, .card-header, .modal-header { flex-wrap: wrap; gap: .6rem; }
        .page-content .page-header .btn, .page-content .ff-page-hero .btn { white-space: nowrap; }
        .page-content .btn { white-space: normal; }
        .page-content .table th, .page-content .table td { white-space: nowrap; }
        .page-content .table td .btn, .page-content .table td form { white-space: nowrap; }
        .page-content .nav-tabs, .page-content .nav-pills { flex-wrap: nowrap; overflow-x: auto; overflow-y: hidden; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
        .page-content .nav-tabs::-webkit-scrollbar, .page-content .nav-pills::-webkit-scrollbar { display: none; }
        .page-content .nav-tabs .nav-link, .page-content .nav-pills .nav-link { white-space: nowrap; }
        .modal-dialog { margin: .75rem; max-width: calc(100% - 1.5rem); }
        .page-content .pagination { flex-wrap: wrap; justify-content: center; }
        .page-content .input-group { flex-wrap: nowrap; }
        .page-content .dropdown-menu { max-width: calc(100vw - 2rem); }
        .page-content form.d-flex, .page-content .d-flex.align-items-center { flex-wrap: wrap; }
        .page-content select, .page-content .form-select { max-width: 100%; }
        .page-content [class*="selector-strip"], .page-content [class*="-strip"] { flex-wrap: wrap; }
        .page-content [class*="-strip"] > form, .page-content form.d-flex { max-width: 100%; min-width: 0; }
        .page-content form.d-flex > select, .page-content [class*="-strip"] select { min-width: 0 !important; max-width: 100%; flex: 1 1 100%; }
        .page-content [class*="-strip"], .page-content [class*="-strip"] > form { width: 100% !important; max-width: 100% !important; }
        .page-content [class*="-strip"] select { width: 100% !important; }
    }
    @media (max-width: 575.98px) {
        .page-content { padding-left: 14px !important; padding-right: 14px !important; }
        .page-content [class*="-grid"], .page-content .sv-kpis { grid-template-columns: minmax(0, 1fr); }
        .page-content .sv-kpis { gap: .75rem; }
        .page-content h1, .page-content .h1 { font-size: 1.4rem; }
        .page-content h2, .page-content .h2 { font-size: 1.25rem; }
        .page-content .btn-group { flex-wrap: wrap; }
        .page-content .sv-surface > .sv-head, .page-content .sv-surface > .sv-body { padding-left: 1rem; padding-right: 1rem; }
    }
</style>
<script>
    // A table that is not already inside a scrolling box gets one, so it scrolls sideways instead of stretching the page.
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.page-content table').forEach(function (t) {
            if (t.closest('.table-responsive, .dataTables_wrapper, [data-no-wrap]')) return;
            for (var p = t.parentElement; p && !p.classList.contains('page-content'); p = p.parentElement) {
                var o = getComputedStyle(p).overflowX;
                if (o === 'auto' || o === 'scroll') return;
            }
            var w = document.createElement('div');
            w.className = 'table-responsive';
            t.parentNode.insertBefore(w, t);
            w.appendChild(t);
            for (var a = w.parentElement; a && !a.classList.contains('page-content'); a = a.parentElement) { a.style.minWidth = '0'; }
        });
    });
</script>

<script>
    // A small emoji in front of page and card titles, chosen from what the title says. Titles that already have one are left alone.
    (function () {
        var map = [
            ['dashboard', '🏠'], ['overview', '🏠'], ['order', '📦'], ['pos ', '🧾'], ['pos', '🧾'], ['dining', '🍽️'], ['booking', '📅'], ['support', '🎧'], ['ticket', '🎫'], ['review', '⭐'], ['rating', '⭐'],
            ['store', '🏪'], ['restaurant', '🏪'], ['vendor', '🏪'], ['merchant', '🏪'], ['pharmacy', '💊'], ['partner', '🤝'], ['application', '📝'], ['user', '👥'], ['customer', '👥'], ['staff', '🧑‍🍳'],
            ['driver', '🛵'], ['delivery', '🛵'], ['fleet', '🚴'], ['ride', '🚕'], ['parcel', '📮'], ['branch', '🌿'], ['area', '📍'], ['zone', '📍'], ['location', '📍'],
            ['product', '🛒'], ['menu', '🍽️'], ['categor', '🗂️'], ['brand', '🏷️'], ['cuisine', '🍜'], ['attribute', '🧩'], ['catalog', '📚'], ['inventory', '📦'], ['stock', '📦'],
            ['revenue', '💰'], ['payout', '🏦'], ['wallet', '👛'], ['payment', '💳'], ['refund', '↩️'], ['commission', '🏦'], ['tax', '🧮'], ['earning', '💰'], ['finance', '💰'], ['transaction', '💳'],
            ['promo', '🏷️'], ['coupon', '🎟️'], ['offer', '🎁'], ['campaign', '📣'], ['gift', '🎁'], ['banner', '🖼️'], ['notification', '🔔'], ['push', '🔔'], ['message', '💬'],
            ['report', '📊'], ['analytic', '📈'], ['trend', '📈'], ['insight', '📈'], ['statistic', '📊'], ['setting', '⚙️'], ['timing', '⏰'], ['language', '🌐'], ['translation', '🌐'],
            ['branding', '🎨'], ['theme', '🎨'], ['home', '🏠'], ['layout', '🧱'], ['section', '🧱'], ['faq', '❓'], ['help', '🛟'], ['printer', '🖨️'], ['import', '📥'], ['export', '📤'],
            ['security', '🔒'], ['permission', '🔑'], ['role', '🔑'], ['cron', '⏱️'], ['log', '🧾'], ['cancel', '⛔'], ['live', '⚡'], ['top ', '🏆'], ['recent', '🕒'], ['funnel', '🔽'], ['channel', '🛰️']
        ];
        var emojiRe = /^[\u2190-\u2BFF\uFE0F\u200D]|^[\uD83C-\uD83E]/;
        function pick(text) {
            var t = ' ' + text.toLowerCase();
            for (var i = 0; i < map.length; i++) { if (t.indexOf(map[i][0]) !== -1) return map[i][1]; }
            return '';
        }
        function decorate(el) {
            if (!el || el.dataset.titleEmoji || el.querySelector('i, svg, img')) return;
            var text = (el.textContent || '').trim();
            if (!text || text.length > 60 || emojiRe.test(text)) return;
            var e = pick(text);
            if (!e) return;
            el.dataset.titleEmoji = '1';
            el.insertBefore(document.createTextNode(e + ' '), el.firstChild);
        }
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.header-page-title, .page-content h1, .page-content h2.page-title, .page-content .card-title, .page-content .ff-card-title, .page-content .sv-surface > .sv-head h5, .page-content .ops-panel-title, .page-content .table-card .card-header h5, .page-content .ff-card-header h5, .page-content .ff-card-header h3, .page-content .page-header h1, .page-content .page-header h2')
                .forEach(decorate);
        });
    })();
</script>
