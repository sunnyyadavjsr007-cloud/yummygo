{{-- ================================================================= --}}
{{-- HyperDash Studio Tour - Animated Intro & Feature Tour Modal       --}}
{{-- ================================================================= --}}

<style>
    #modal-studio-intro .modal-content {
        border-radius: 20px;
        border: none;
        background: #ffffff !important;
        color: #0f172a !important;
        box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.4), 0 0 0 1px rgba(0, 0, 0, 0.08);
        overflow: hidden;
    }
    #modal-studio-intro .badge-soft-orange { background: #fff3ed; color: #ea580c; border: 1px solid #fed7aa; }
    #modal-studio-intro .badge-soft-blue { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
    #modal-studio-intro .badge-soft-green { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
    #modal-studio-intro .badge-soft-purple { background: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe; }
    #modal-studio-intro .badge-soft-danger { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
    #modal-studio-intro .badge-soft-dark { background: #f1f5f9; color: #0f172a; border: 1px solid #e2e8f0; }

    #modal-studio-intro .tour-stepper-strip {
        display: flex;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 6px 16px;
        gap: 8px;
        overflow-x: auto;
    }
    #modal-studio-intro .tour-step-tab {
        flex: 1;
        min-width: 145px;
        padding: 9px 12px;
        border-radius: 10px;
        border: 1px solid transparent;
        background: transparent;
        cursor: pointer;
        text-align: left;
        transition: all 0.2s ease;
        position: relative;
        overflow: hidden;
    }
    #modal-studio-intro .tour-step-tab:hover { background: #f1f5f9; }
    #modal-studio-intro .tour-step-tab.active {
        background: #ffffff;
        border-color: #cbd5e1;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
    }
    #modal-studio-intro .tour-step-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        font-size: 10.5px;
        font-weight: 800;
        margin-right: 6px;
        background: #e2e8f0;
        color: #475569;
    }
    #modal-studio-intro .tour-step-tab.active .tour-step-num {
        background: #ff5200;
        color: #ffffff;
    }
    #modal-studio-intro .tour-step-title {
        font-size: 12px;
        font-weight: 700;
        color: #334155;
    }
    #modal-studio-intro .tour-step-tab.active .tour-step-title { color: #ff5200; }
    #modal-studio-intro .tour-step-progress-bar {
        position: absolute;
        bottom: 0;
        left: 0;
        height: 3px;
        background: #ff5200;
        width: 0%;
        transition: width 0.1s linear;
    }
    #modal-studio-intro .tour-carousel-viewport {
        min-height: 500px;
        position: relative;
        overflow: hidden;
        background: #ffffff;
    }
    #modal-studio-intro .tour-slide {
        position: absolute;
        inset: 0;
        padding: 24px 30px;
        display: grid;
        grid-template-columns: 1.15fr 1fr;
        gap: 26px;
        align-items: center;
        opacity: 0;
        pointer-events: none;
        transform: translateX(35px);
        transition: opacity 0.35s ease, transform 0.35s cubic-bezier(0.16, 1, 0.3, 1);
    }
    @media (max-width: 991px) {
        #modal-studio-intro .tour-carousel-viewport { min-height: 760px; overflow-y: auto; }
        #modal-studio-intro .tour-slide { grid-template-columns: 1fr; padding: 18px; }
    }
    #modal-studio-intro .tour-slide.active {
        opacity: 1;
        pointer-events: auto;
        transform: translateX(0);
    }
    #modal-studio-intro .tour-slide.prev { transform: translateX(-35px); }
    #modal-studio-intro #introSlide3 {
        display: flex;
        flex-direction: column;
        padding: 16px 22px;
        gap: 10px;
    }
    #modal-studio-intro .cv-sim-split {
        display: flex;
        flex: 1;
        min-height: 390px;
    }
    #modal-studio-intro .cv-sim-left {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        background: #e2e8f0;
    }
    #modal-studio-intro .cv-sim-props {
        width: 276px;
        flex-shrink: 0;
        background: #ffffff;
        border-left: 1px solid #e2e8f0;
        padding: 12px;
        overflow-y: auto;
        font-size: 11.5px;
    }
    @media (max-width: 991px) {
        #modal-studio-intro .cv-sim-split { flex-direction: column; }
        #modal-studio-intro .cv-sim-props { width: 100%; border-left: 0; border-top: 1px solid #e2e8f0; }
    }

    /* Authentic 375px Phone Simulator */
    #modal-studio-intro .intro-phone-frame {
        width: 335px;
        background: #ffffff;
        border-radius: 34px;
        box-shadow: 0 18px 40px -10px rgba(0, 0, 0, 0.22), 0 0 0 9px #0f172a, 0 0 0 10px #334155;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        border: 2px solid #000000;
        user-select: none;
        height: 465px;
    }
    #modal-studio-intro .phone-status-bar {
        height: 24px;
        background: #047857;
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 3px 16px 0;
        font-size: 10px;
        font-weight: 700;
        transition: background 0.25s ease;
    }
    #modal-studio-intro .phone-status-bar.food-mode { background: #7c3aed; }
    #modal-studio-intro .phone-mode-bar {
        background: #064e3b;
        height: 36px;
        display: flex;
        align-items: flex-end;
        padding: 0 8px;
        position: relative;
        transition: background 0.25s ease;
    }
    #modal-studio-intro .phone-mode-bar.food-mode { background: #4c1d95; }
    #modal-studio-intro .phone-mode-tab {
        flex: 1;
        height: 34px;
        position: relative;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    #modal-studio-intro .phone-mode-tab svg {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
    }
    #modal-studio-intro .phone-mode-tab-content {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        font-size: 11px;
        font-weight: 800;
        font-style: italic;
        width: 100%;
    }
    #modal-studio-intro .phone-header-band {
        background: #047857;
        padding: 7px 12px 5px;
        color: #ffffff;
        transition: background 0.25s ease;
    }
    #modal-studio-intro .phone-header-band.food-mode { background: #7c3aed; }
    #modal-studio-intro .phone-brand-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 7px;
    }
    #modal-studio-intro .phone-logo-wrap { display: flex; align-items: center; gap: 7px; }
    #modal-studio-intro .phone-logo-icon {
        width: 28px;
        height: 28px;
        background: #ffffff;
        border-radius: 7px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }
    #modal-studio-intro .phone-brand-title { font-size: 14px; font-weight: 800; line-height: 1.1; letter-spacing: -0.3px; }
    #modal-studio-intro .phone-brand-tagline { font-size: 8.5px; font-weight: 600; opacity: 0.88; }
    #modal-studio-intro .phone-header-icons { display: flex; align-items: center; gap: 6px; }
    #modal-studio-intro .phone-icon-pill {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.2);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        color: #ffffff;
    }
    #modal-studio-intro .phone-search-pill {
        background: #ffffff;
        border-radius: 9999px;
        padding: 6px 12px;
        display: flex;
        align-items: center;
        gap: 7px;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        color: #64748b;
        font-size: 11.5px;
        font-weight: 500;
        margin-bottom: 5px;
    }
    #modal-studio-intro .phone-category-folder-strip {
        display: flex;
        align-items: flex-end;
        background: #047857;
        padding: 2px 6px 0;
        gap: 0;
        overflow-x: hidden;
        margin-bottom: -1px;
        transition: background 0.25s ease;
    }
    #modal-studio-intro .phone-category-folder-strip.food-mode { background: #7c3aed; }
    #modal-studio-intro .phone-folder-tab {
        position: relative;
        display: flex;
        align-items: center;
        cursor: pointer;
        height: 36px;
        padding: 0 9px;
        margin-left: -5px;
        flex-shrink: 0;
        transition: all 0.15s ease;
    }
    #modal-studio-intro .phone-folder-tab:first-child { margin-left: 0; }
    #modal-studio-intro .phone-folder-tab svg { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
    #modal-studio-intro .phone-folder-content { position: relative; z-index: 2; display: flex; align-items: center; gap: 5px; }
    #modal-studio-intro .phone-tab-squircle {
        width: 20px;
        height: 20px;
        border-radius: 6px;
        background: #ffffff;
        border: 1px solid rgba(0, 0, 0, 0.08);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 10px;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        flex-shrink: 0;
    }
    #modal-studio-intro .phone-tab-text { font-size: 10.5px; font-weight: 800; color: #0f172a; white-space: nowrap; }
    #modal-studio-intro .phone-folder-tab.inactive .phone-tab-text { color: #1e293b; font-weight: 700; }
    #modal-studio-intro .phone-shelf-viewport {
        flex: 1;
        background: #f8fafc;
        padding: 10px;
        overflow-y: hidden;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    #modal-studio-intro .auth-card-item {
        width: 142px;
        min-width: 142px;
        background: #ffffff;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.04);
        padding: 8px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        transition: all 0.25s ease;
    }
    #modal-studio-intro .auth-card-img-wrap {
        height: 84px;
        border-radius: 8px;
        background: #f1f5f9;
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 6px;
    }
    #modal-studio-intro .auth-card-img-wrap img { max-height: 100%; max-width: 100%; object-fit: contain; }
    #modal-studio-intro .auth-card-discount {
        position: absolute;
        top: 4px;
        left: 4px;
        background: #059669;
        color: #ffffff;
        font-size: 7.5px;
        font-weight: 800;
        padding: 1.5px 5px;
        border-radius: 4px;
    }
    #modal-studio-intro .auth-card-eta {
        position: absolute;
        top: 4px;
        right: 4px;
        background: rgba(15, 23, 42, 0.85);
        color: #fde047;
        font-size: 7.5px;
        font-weight: 800;
        padding: 1.5px 5px;
        border-radius: 4px;
    }
    #modal-studio-intro .auth-card-name {
        font-size: 10px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
        height: 25px;
        overflow: hidden;
        text-overflow: ellipsis;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
    }
    #modal-studio-intro .auth-card-price-row { display: flex; align-items: baseline; gap: 5px; margin-top: 4px; }
    #modal-studio-intro .auth-card-price { font-size: 12px; font-weight: 800; color: #0f172a; }
    #modal-studio-intro .auth-card-mrp { font-size: 9px; color: #94a3b8; text-decoration: line-through; }
    #modal-studio-intro .auth-card-add-btn {
        margin-top: 5px;
        width: 100%;
        background: #ffffff;
        border: 1.5px solid #059669;
        color: #059669;
        font-size: 9.5px;
        font-weight: 800;
        border-radius: 6px;
        padding: 3px 0;
        text-align: center;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    #modal-studio-intro .auth-card-add-btn:hover { background: #059669; color: #ffffff; }
    #modal-studio-intro .card-variant-retail { border: 2px solid #f59e0b !important; }
    #modal-studio-intro .card-variant-retail .auth-card-discount { background: #dc2626 !important; }
    #modal-studio-intro .card-variant-retail .auth-card-price { color: #dc2626 !important; }
    #modal-studio-intro .card-variant-retail .auth-card-add-btn {
        background: #2563eb !important;
        color: #ffffff !important;
        border-color: #2563eb !important;
    }
    #modal-studio-intro .card-variant-minimalist { border: 1px solid #94a3b8 !important; box-shadow: none !important; }
    #modal-studio-intro .card-variant-minimalist .auth-card-add-btn {
        border-color: #0f172a !important;
        color: #0f172a !important;
        background: #ffffff !important;
    }
    #modal-studio-intro .card-variant-glass {
        background: rgba(255, 255, 255, 0.85) !important;
        backdrop-filter: blur(8px) !important;
        border: 1px solid rgba(99, 102, 241, 0.3) !important;
        box-shadow: 0 8px 20px -4px rgba(99, 102, 241, 0.2) !important;
    }
    #modal-studio-intro .card-variant-glass .auth-card-add-btn {
        background: #6366f1 !important;
        color: #ffffff !important;
        border-color: #6366f1 !important;
    }

    /* Authentic Hero Canvas Designer Simulator (mirrors editor.blade.php #cvModal) */
    #modal-studio-intro .cv-sim-shell {
        width: 100%;
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #cbd5e1;
        box-shadow: 0 14px 34px -10px rgba(15, 23, 42, 0.22);
        overflow: hidden;
        user-select: none;
    }
    #modal-studio-intro .cv-sim-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 7px 11px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        font-size: 11px;
    }
    #modal-studio-intro .cv-sim-workspace {
        background: #e2e8f0;
        padding: 12px;
    }
    #modal-studio-intro .cv-sim-stage {
        position: relative;
        width: 100%;
        aspect-ratio: 16 / 9;
        border-radius: 12px;
        overflow: hidden;
        background: linear-gradient(135deg, #065f46 0%, #059669 55%, #10b981 100%);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.18);
    }
    #modal-studio-intro .cv-sim-layer {
        position: absolute;
        cursor: pointer;
        border: 1.5px dashed transparent;
        border-radius: 8px;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    #modal-studio-intro .cv-sim-layer.selected {
        border-color: #2563eb;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.22);
    }
    #modal-studio-intro .cv-sim-handle-resize {
        display: none;
        position: absolute;
        right: -5px;
        bottom: -5px;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #2563eb;
        border: 2px solid #ffffff;
    }
    #modal-studio-intro .cv-sim-handle-rotate {
        display: none;
        position: absolute;
        top: -13px;
        left: 50%;
        transform: translateX(-50%);
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: #10b981;
        border: 2px solid #ffffff;
    }
    #modal-studio-intro .cv-sim-layer.selected .cv-sim-handle-resize,
    #modal-studio-intro .cv-sim-layer.selected .cv-sim-handle-rotate {
        display: block;
    }
    #modal-studio-intro .cv-sim-timeline {
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
        padding: 9px 11px;
    }
    #modal-studio-intro .cv-tl-row {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 5px;
        cursor: pointer;
        font-size: 10.5px;
    }
    #modal-studio-intro .cv-tl-row:last-child { margin-bottom: 0; }
    #modal-studio-intro .cv-tl-name {
        width: 84px;
        color: #334155;
        font-weight: 600;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    #modal-studio-intro .cv-tl-row.active .cv-tl-name {
        color: #2563eb;
        font-weight: 800;
    }
    #modal-studio-intro .cv-tl-track {
        flex: 1;
        position: relative;
        height: 14px;
        background: #f1f5f9;
        border-radius: 4px;
        overflow: hidden;
    }
    #modal-studio-intro .cv-tl-in {
        position: absolute;
        top: 2px;
        bottom: 2px;
        border-radius: 3px;
        background: #2563eb;
    }
    #modal-studio-intro .cv-tl-loop {
        position: absolute;
        top: 4px;
        bottom: 4px;
        right: 0;
        border-radius: 3px;
        background: repeating-linear-gradient(90deg, #10b981 0 7px, #a7f3d0 7px 12px);
    }
    @keyframes cvFadeIn { from { opacity: 0; } to { opacity: 1; } }
    @keyframes cvSlideUp { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes cvZoomIn { from { opacity: 0; transform: scale(0.75); } to { opacity: 1; transform: scale(1); } }
    @keyframes cvBounceIn { 0% { opacity: 0; transform: scale(0.6); } 65% { opacity: 1; transform: scale(1.08); } 100% { transform: scale(1); } }
    @keyframes cvFloat { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-6px); } }
    @keyframes cvPulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.06); } }
    @keyframes cvSway { 0%, 100% { transform: rotate(-2deg); } 50% { transform: rotate(2deg); } }
    #modal-studio-intro .cv-anim-fade { animation: cvFadeIn 0.55s ease both; }
    #modal-studio-intro .cv-anim-slide { animation: cvSlideUp 0.55s cubic-bezier(0.16,1,0.3,1) both; }
    #modal-studio-intro .cv-anim-zoom { animation: cvZoomIn 0.55s cubic-bezier(0.16,1,0.3,1) both; }
    #modal-studio-intro .cv-anim-bounce { animation: cvBounceIn 0.65s ease both; }
    #modal-studio-intro .cv-loop-float { animation: cvFloat 2.4s ease-in-out infinite; }
    #modal-studio-intro .cv-loop-pulse { animation: cvPulse 1.8s ease-in-out infinite; }
    #modal-studio-intro .cv-loop-sway { animation: cvSway 2.6s ease-in-out infinite; }
</style>

<div class="modal fade" id="modal-studio-intro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">

            <!-- Modal Header -->
            <div class="modal-header py-3 px-4 bg-white border-bottom d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 p-2 d-flex align-items-center justify-content-center" style="background: #fff3ed; color: #ff5200; width: 38px; height: 38px;">
                        <i class="fas fa-wand-magic-sparkles"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h3 class="modal-title fw-bold text-dark mb-0" style="font-size: 17px; letter-spacing: -0.3px;">HyperDash Studio</h3>
                            <span class="badge rounded-pill" style="background: #ff5200; color: #fff; font-size: 9px; letter-spacing: 0.4px;">STUDIO TOUR</span>
                        </div>
                        <p class="text-secondary small mb-0" style="font-size: 11.5px;">Product Card Builder &amp; Home Layout Studio with Live App Sync</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-light border" id="introAutoplayBtn" onclick="window.introToggleAutoplay()">
                        <i class="fas fa-pause me-1" id="introAutoplayIcon"></i> <span id="introAutoplayText">Pause</span>
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <!-- Stepper Navigation Strip -->
            <div class="tour-stepper-strip" role="tablist">
                <button type="button" class="tour-step-tab active" id="introTab0" onclick="window.introGoToSlide(0)">
                    <span class="tour-step-num">1</span>
                    <span class="tour-step-title">Product Card Builder</span>
                    <div class="tour-step-progress-bar" id="introProgressBar0"></div>
                </button>
                <button type="button" class="tour-step-tab" id="introTab1" onclick="window.introGoToSlide(1)">
                    <span class="tour-step-num">2</span>
                    <span class="tour-step-title">Curved Folder Shelves</span>
                    <div class="tour-step-progress-bar" id="introProgressBar1"></div>
                </button>
                <button type="button" class="tour-step-tab" id="introTab2" onclick="window.introGoToSlide(2)">
                    <span class="tour-step-num">3</span>
                    <span class="tour-step-title">Wire Cards to Sections</span>
                    <div class="tour-step-progress-bar" id="introProgressBar2"></div>
                </button>
                <button type="button" class="tour-step-tab" id="introTab3" onclick="window.introGoToSlide(3)">
                    <span class="tour-step-num">4</span>
                    <span class="tour-step-title">Hero Canvas Builder</span>
                    <div class="tour-step-progress-bar" id="introProgressBar3"></div>
                </button>
                <button type="button" class="tour-step-tab" id="introTab4" onclick="window.introGoToSlide(4)">
                    <span class="tour-step-num">5</span>
                    <span class="tour-step-title">Live Preview &amp; Sync</span>
                    <div class="tour-step-progress-bar" id="introProgressBar4"></div>
                </button>
            </div>

            <!-- Carousel Viewport -->
            <div class="tour-carousel-viewport">

                <!-- SLIDE 1: PRODUCT CARD BUILDER STUDIO -->
                <div class="tour-slide active" id="introSlide0">
                    <div>
                        <span class="badge badge-soft-blue mb-2"><i class="fas fa-palette me-1"></i> Home Builder &gt; Product Card Builder</span>
                        <h2 class="fw-bold text-dark mb-2" style="font-size: 21px; letter-spacing: -0.4px;">
                            Design Custom Product Cards
                        </h2>
                        <p class="text-secondary small mb-3">
                            Tailor buttons, elevation shadows, discount badges, and corner radiuses. Use the live Card Studio or switch to Free-Style Drag &amp; Draw for custom layouts.
                        </p>

                        <div class="card border mb-3 shadow-none bg-white rounded-3">
                            <div class="card-header py-2 px-3 bg-light d-flex align-items-center justify-content-between">
                                <span class="fw-bold small text-dark"><i class="fas fa-sliders text-primary me-1"></i> Card Geometry &amp; Preset Styles</span>
                                <span class="badge badge-soft-blue">Live Form</span>
                            </div>
                            <div class="card-body p-3">
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Preset Design</label>
                                        <select class="form-select form-select-sm" id="introPresetSelector" onchange="window.introApplyCardPreset(this.value)">
                                            <option value="quick" selected>Quick Commerce Card (ADD +)</option>
                                            <option value="retail">Biggest Discount (BUY NOW)</option>
                                            <option value="minimalist">Modern Minimalist</option>
                                            <option value="glass">Glassmorphic 3D Float</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Corner Radius (<span id="introRadiusLabel">12px</span>)</label>
                                        <input type="range" class="form-range mt-1" min="4" max="28" value="12" oninput="window.introUpdateCardRadius(this.value)">
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-2">
                                    <span class="small fw-bold text-secondary me-1">Presets:</span>
                                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" onclick="window.introApplyCardPreset('quick')">Quick Card</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="window.introApplyCardPreset('retail')">Discount</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="window.introApplyCardPreset('minimalist')">Minimalist</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" onclick="window.introApplyCardPreset('glass')">Glassmorphic</button>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 text-secondary small">
                            <i class="fas fa-circle-check text-success"></i>
                            <span>Saved designs automatically populate the Product Card dropdown in all section forms.</span>
                        </div>
                    </div>

                    <!-- Right Column: 140px Live Card Preview -->
                    <div class="d-flex flex-column align-items-center justify-content-center p-3 bg-light rounded-4 border" style="border-style: dashed !important;">
                        <div class="d-flex align-items-center justify-content-between w-100 mb-2" style="max-width: 220px;">
                            <span class="badge badge-soft-dark fw-bold"><i class="fas fa-eye me-1"></i> Live Card Preview</span>
                            <span class="badge badge-soft-green">140px Rail</span>
                        </div>

                        <div class="auth-card-item" id="introDemoCard">
                            <div>
                                <div class="auth-card-img-wrap">
                                    <span class="auth-card-discount">SAVE 20%</span>
                                    <span class="auth-card-eta">10m</span>
                                    <img src="https://images.unsplash.com/photo-1556228720-195a672e8a03?w=350&auto=format&fit=crop&q=80" alt="Product">
                                </div>
                                <div class="auth-card-name">Nivea Nourishing Body Milk Lotion</div>
                                <div class="text-secondary" style="font-size: 8.5px;">400 ml bottle</div>
                            </div>
                            <div>
                                <div class="auth-card-price-row">
                                    <span class="auth-card-price">₹349</span>
                                    <span class="auth-card-mrp">₹435</span>
                                </div>
                                <button type="button" class="auth-card-add-btn" id="introDemoBtn">ADD +</button>
                            </div>
                        </div>

                        <div class="text-center text-secondary small mt-2" style="font-size: 11px;">
                            Exact reproduction as rendered on your customer apps.
                        </div>
                    </div>
                </div>

                <!-- SLIDE 2: CURVED FOLDER SHELVES & PHONE SIMULATOR -->
                <div class="tour-slide" id="introSlide1">
                    <div>
                        <span class="badge badge-soft-orange mb-2"><i class="fas fa-layer-group me-1"></i> Home Builder &gt; Layout Management</span>
                        <h2 class="fw-bold text-dark mb-2" style="font-size: 21px; letter-spacing: -0.4px;">
                            Curved Folder Shelves &amp; Multi-Service Modes
                        </h2>
                        <p class="text-secondary small mb-3">
                            Dynamic home feeds featuring curved folder tabs connecting categories seamlessly into the shelf body below, alongside multi-service switching (Express, Food, Ride &amp; Services).
                        </p>

                        <div class="card border mb-3 shadow-none bg-white rounded-3">
                            <div class="card-header py-2 px-3 bg-light d-flex align-items-center justify-content-between">
                                <span class="fw-bold small text-dark"><i class="fas fa-folder-open text-warning me-1"></i> Section Config: "Tabbed Product Shelf"</span>
                                <span class="badge" style="background: #ff5200; color: #fff;">Curved Mode</span>
                            </div>
                            <div class="card-body p-3">
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Active Service</label>
                                        <div class="btn-group w-100" role="group">
                                            <button type="button" class="btn btn-sm btn-success py-1" id="introModeBtnExpress" onclick="window.introSetPhoneMode('quick')">Express</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-1" id="introModeBtnFood" onclick="window.introSetPhoneMode('food')">Food</button>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Category Tabs</label>
                                        <select class="form-select form-select-sm" onchange="window.introSwitchPhoneCategory(this.value)">
                                            <option value="all">Tab 1: All ()</option>
                                            <option value="dairy" selected>Tab 2: Dairy &amp; Eggs ()</option>
                                            <option value="produce">Tab 3: Fruits &amp; Veg ()</option>
                                            <option value="snacks">Tab 4: Snacks ()</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="small text-secondary mt-1">
                                    <i class="fas fa-check text-success me-1"></i> Toggle service or categories to watch the live phone simulator respond!
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 text-secondary small">
                            <i class="fas fa-mobile-screen-button text-primary"></i>
                            <span>Exact 1:1 match with your Flutter Customer v2 mobile app.</span>
                        </div>
                    </div>

                    <!-- Right Column: 375px Phone Simulator -->
                    <div class="d-flex justify-content-center">
                        <div class="intro-phone-frame">
                            <div class="phone-status-bar" id="introPhoneBar">
                                <span>9:41</span>
                                <span>5G ●●●● 100%</span>
                            </div>

                            <div class="phone-mode-bar" id="introPhoneModeBar">
                                <div class="phone-mode-tab" onclick="window.introSetPhoneMode('quick')">
                                    <svg viewBox="0 0 160 36" preserveAspectRatio="none">
                                        <path id="introSvgPathExpress" d="M 0 36 L 0 12 Q 0 0 14 0 L 126 0 Q 142 0 145 10 L 149 24 Q 151 36 160 36 L 0 36 Z" fill="#047857" />
                                    </svg>
                                    <div class="phone-mode-tab-content" id="introTabExpressContent" style="color: #ffffff;">
                                        <span></span>
                                        <span>Express</span>
                                    </div>
                                </div>
                                <div class="phone-mode-tab" onclick="window.introSetPhoneMode('food')">
                                    <svg viewBox="0 0 160 36" preserveAspectRatio="none">
                                        <path id="introSvgPathFood" d="M 160 36 L 160 12 Q 160 0 146 0 L 34 0 Q 18 0 15 10 L 11 24 Q 9 36 0 36 L 160 36 Z" fill="rgba(255,255,255,0.92)" />
                                    </svg>
                                    <div class="phone-mode-tab-content" id="introTabFoodContent" style="color: #0f172a;">
                                        <span></span>
                                        <span>Food</span>
                                    </div>
                                </div>
                            </div>

                            <div class="phone-header-band" id="introPhoneHeader">
                                <div class="phone-brand-row">
                                    <div class="phone-logo-wrap">
                                        <div class="phone-logo-icon">
                                            <i class="fas fa-bolt text-success" id="introPhoneBrandIcon"></i>
                                        </div>
                                        <div>
                                            <div class="phone-brand-title">Hyper<span style="color:#fde047;">Dash</span></div>
                                            <div class="phone-brand-tagline">Deliver to Home · 10-15 mins</div>
                                        </div>
                                    </div>
                                    <div class="phone-header-icons">
                                        <span class="phone-icon-pill"><i class="fas fa-bag-shopping"></i></span>
                                        <span class="phone-icon-pill"><i class="fas fa-user"></i></span>
                                    </div>
                                </div>

                                <div class="phone-search-pill">
                                    <i class="fas fa-search text-secondary"></i>
                                    <span id="introPhonePlaceholder">Search groceries, essentials &amp; more...</span>
                                </div>
                            </div>

                            <div class="phone-category-folder-strip" id="introPhoneCategoryStrip">
                                <div class="phone-folder-tab inactive" id="introFolderTabAll" onclick="window.introSwitchPhoneCategory('all')" style="width: 72px;">
                                    <svg viewBox="0 0 72 36" preserveAspectRatio="none">
                                        <path d="M 0 36 L 2 10 Q 2 0 12 0 L 56 0 Q 64 0 67 8 L 69 24 Q 71 36 72 36 L 0 36 Z" fill="rgba(255,255,255,0.85)" />
                                    </svg>
                                    <div class="phone-folder-content">
                                        <div class="phone-tab-squircle"></div>
                                        <span class="phone-tab-text">All</span>
                                    </div>
                                </div>
                                <div class="phone-folder-tab active" id="introFolderTabDairy" onclick="window.introSwitchPhoneCategory('dairy')" style="width: 112px; z-index: 10;">
                                    <svg viewBox="0 0 112 36" preserveAspectRatio="none">
                                        <path d="M 0 36 L 2 10 Q 2 0 12 0 L 94 0 Q 102 0 105 8 L 107 24 Q 109 36 112 36 L 0 36 Z" fill="#FFFFFF" />
                                    </svg>
                                    <div class="phone-folder-content">
                                        <div class="phone-tab-squircle"></div>
                                        <span class="phone-tab-text" style="color: #000000;">Dairy &amp; Eggs</span>
                                    </div>
                                </div>
                                <div class="phone-folder-tab inactive" id="introFolderTabProduce" onclick="window.introSwitchPhoneCategory('produce')" style="width: 102px;">
                                    <svg viewBox="0 0 102 36" preserveAspectRatio="none">
                                        <path d="M 0 36 L 2 10 Q 2 0 12 0 L 86 0 Q 94 0 97 8 L 99 24 Q 100 36 102 36 L 0 36 Z" fill="rgba(255,255,255,0.85)" />
                                    </svg>
                                    <div class="phone-folder-content">
                                        <div class="phone-tab-squircle"></div>
                                        <span class="phone-tab-text">Produce</span>
                                    </div>
                                </div>
                                <div class="phone-folder-tab inactive" id="introFolderTabSnacks" onclick="window.introSwitchPhoneCategory('snacks')" style="width: 88px;">
                                    <svg viewBox="0 0 88 36" preserveAspectRatio="none">
                                        <path d="M 0 36 L 2 10 Q 2 0 12 0 L 72 0 Q 78 0 81 8 L 83 24 Q 84 36 88 36 L 0 36 Z" fill="rgba(255,255,255,0.85)" />
                                    </svg>
                                    <div class="phone-folder-content">
                                        <div class="phone-tab-squircle"></div>
                                        <span class="phone-tab-text">Snacks</span>
                                    </div>
                                </div>
                            </div>

                            <div class="phone-shelf-viewport">
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="fw-bold text-dark" style="font-size: 11px;" id="introShelfTitle">Popular in Dairy &amp; Eggs</span>
                                    <span class="badge badge-soft-green" style="font-size: 8px;">See All &gt;</span>
                                </div>

                                <div class="d-flex gap-2 overflow-hidden">
                                    <div class="auth-card-item">
                                        <div>
                                            <div class="auth-card-img-wrap">
                                                <span class="auth-card-discount">14% OFF</span>
                                                <img src="https://images.unsplash.com/photo-1550583724-b2692b85b150?w=300&auto=format&fit=crop&q=80" alt="Milk">
                                            </div>
                                            <div class="auth-card-name">Amul Full Cream Milk 1 L</div>
                                        </div>
                                        <div>
                                            <div class="auth-card-price-row">
                                                <span class="auth-card-price">₹68</span>
                                                <span class="auth-card-mrp">₹79</span>
                                            </div>
                                            <button type="button" class="auth-card-add-btn">ADD +</button>
                                        </div>
                                    </div>
                                    <div class="auth-card-item">
                                        <div>
                                            <div class="auth-card-img-wrap">
                                                <span class="auth-card-discount">20% OFF</span>
                                                <img src="https://images.unsplash.com/photo-1582722872445-44dc5f7e3c8f?w=300&auto=format&fit=crop&q=80" alt="Eggs">
                                            </div>
                                            <div class="auth-card-name">Farm Fresh Brown Eggs (12)</div>
                                        </div>
                                        <div>
                                            <div class="auth-card-price-row">
                                                <span class="auth-card-price">₹96</span>
                                                <span class="auth-card-mrp">₹120</span>
                                            </div>
                                            <button type="button" class="auth-card-add-btn">ADD +</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- SLIDE 3: WIRE CARD DESIGNS TO SECTIONS -->
                <div class="tour-slide" id="introSlide2">
                    <div>
                        <span class="badge badge-soft-green mb-2"><i class="fas fa-link me-1"></i> Section Form &gt; Product Card Selection</span>
                        <h2 class="fw-bold text-dark mb-2" style="font-size: 21px; letter-spacing: -0.4px;">
                            Wire Any Card Design to Any Shelf
                        </h2>
                        <p class="text-secondary small mb-3">
                            Every product section (Product Rail, Product Grid, Tabbed Shelf, or Gift Tiers) has a dedicated Product Card dropdown populated with your saved designs.
                        </p>

                        <div class="card border mb-3 shadow-none bg-white rounded-3" style="border: 2px solid #ff5200 !important;">
                            <div class="card-header py-2 px-3 d-flex align-items-center justify-content-between" style="background: #fff3ed;">
                                <span class="fw-bold small" style="color: #ea580c;"><i class="fas fa-id-card me-1"></i> Section Config: "Biggest Discounts"</span>
                                <span class="badge" style="background: #ff5200; color: #fff;">Live Wire</span>
                            </div>
                            <div class="card-body p-3">
                                <label class="form-label small fw-bold mb-1 text-dark">Selected Product Card Design</label>
                                <select class="form-select form-select-sm fw-bold" id="introWireCardSelect" onchange="window.introWireCardLive(this.value)" style="border-color: #fb923c; color: #c2410c;">
                                    <option value="quick">Design 1: Quick Commerce Card (Default)</option>
                                    <option value="retail" selected>Design 2: Biggest Discount (BUY NOW)</option>
                                    <option value="minimalist">Design 3: Modern Minimalist</option>
                                    <option value="glass">Design 4: Glassmorphic 3D Float</option>
                                </select>
                                <div class="small text-secondary mt-2">
                                    Selecting a new design transforms the shelf instantly in the live preview and on shopper mobile apps.
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 text-secondary small">
                            <i class="fas fa-sparkles text-warning"></i>
                            <span>Different shelves can use different cards: Discount Card for Flash Deals, Quick Card for Essentials!</span>
                        </div>
                    </div>

                    <!-- Right Column: Interactive Card Transformation -->
                    <div class="d-flex flex-column align-items-center justify-content-center p-3 bg-light rounded-4 border" style="border-style: dashed !important;">
                        <div class="d-flex align-items-center justify-content-between w-100 mb-2" style="max-width: 220px;">
                            <span class="badge badge-soft-danger fw-bold" id="introWireBadge">Discount Style Applied</span>
                            <span class="badge bg-success text-white">Reactive</span>
                        </div>

                        <div class="auth-card-item card-variant-retail" id="introWireDemoCard">
                            <div>
                                <div class="auth-card-img-wrap">
                                    <span class="auth-card-discount">25% OFF</span>
                                    <span class="auth-card-eta">10m</span>
                                    <img src="https://images.unsplash.com/photo-1592899677977-9c10ca588bbd?w=350&auto=format&fit=crop&q=80" alt="Product">
                                </div>
                                <div class="auth-card-name">Apple iPhone 15 128GB Black</div>
                            </div>
                            <div>
                                <div class="auth-card-price-row">
                                    <span class="auth-card-price">₹69,900</span>
                                    <span class="auth-card-mrp">₹79,900</span>
                                </div>
                                <button type="button" class="auth-card-add-btn" id="introWireBtn">BUY NOW</button>
                            </div>
                        </div>

                        <div class="alert alert-info py-1 px-3 mt-3 mb-0 small text-center" style="font-size: 11px;">
                            <i class="fas fa-hand-pointer me-1"></i> Change the dropdown to watch the card adapt live.
                        </div>
                    </div>
                </div>

                <!-- SLIDE 4: HERO CANVAS BUILDER (1:1 REAL #cvModal DESIGNER LAYOUT) -->
                <div class="tour-slide" id="introSlide3">
                    <div class="cv-sim-shell d-flex flex-column flex-grow-1" style="min-height: 446px;">
                        <!-- Exact #cvModal Top Toolbar -->
                        <div class="cv-sim-bar py-2 px-3">
                            <div class="d-flex align-items-center gap-2 text-truncate">
                                <strong style="font-size: 13px; color: #0f172a;">Hero Canvas Designer</strong>
                                <span class="text-muted small">· Express Banner</span>
                            </div>
                            <span class="ms-auto text-muted d-none d-lg-inline me-2" style="font-size: 10.5px;">
                                Drag to move · blue dot resizes · green dot rotates (Shift = snap 15°)
                            </span>
                            <div class="d-flex align-items-center gap-1">
                                <button type="button" class="btn btn-success btn-sm py-1 px-2 fw-bold" style="font-size: 11px;" onclick="window.introCvPlay()">▶ Play animation</button>
                                <button type="button" class="btn btn-primary btn-sm py-1 px-2 fw-bold" style="font-size: 11px;" onclick="window.introGoToSlide(4)">Done</button>
                            </div>
                        </div>

                        <!-- Exact #cvModal 2-Pane Split: Left Stage + Timeline | Right #cvProps Inspector -->
                        <div class="cv-sim-split">
                            <div class="cv-sim-left">
                                <div class="flex-grow-1 d-flex align-items-center justify-content-center p-3">
                                    <div class="cv-sim-stage" id="introCvStage" style="max-width: 500px;">
                                        <!-- Layer 0: Promo Pill -->
                                        <div class="cv-sim-layer" id="introCvLayer0" onclick="window.introCvSelect(0)" style="left: 5%; top: 10%; padding: 4px 10px; background: rgba(255,255,255,0.22); backdrop-filter: blur(6px); border-radius: 99px; color: #fef08a; font-size: 9.5px; font-weight: 800; letter-spacing: 0.4px;">
                                            EXPRESS 10 MIN
                                            <span class="cv-sim-handle-rotate"></span>
                                            <span class="cv-sim-handle-resize"></span>
                                        </div>

                                        <!-- Layer 1: Headline -->
                                        <div class="cv-sim-layer" id="introCvLayer1" onclick="window.introCvSelect(1)" style="left: 5%; top: 27%; width: 52%; color: #ffffff; font-size: 17px; font-weight: 900; line-height: 1.15; letter-spacing: -0.3px;">
                                            Fresh Groceries<br><span style="color: #fde047;">Delivered Fast</span>
                                            <span class="cv-sim-handle-rotate"></span>
                                            <span class="cv-sim-handle-resize"></span>
                                        </div>

                                        <!-- Layer 2: Hero Product Visual -->
                                        <div class="cv-sim-layer selected cv-loop-float" id="introCvLayer2" onclick="window.introCvSelect(2)" style="right: 5%; top: 12%; width: 38%; height: 76%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.14); border-radius: 14px; padding: 6px;">
                                            <img src="https://images.unsplash.com/photo-1542838132-92c53300491e?w=300&auto=format&fit=crop&q=80" alt="Hero Grocery" style="width: 100%; height: 100%; object-fit: cover; border-radius: 10px;">
                                            <span class="cv-sim-handle-rotate"></span>
                                            <span class="cv-sim-handle-resize"></span>
                                        </div>

                                        <!-- Layer 3: CTA Pill -->
                                        <div class="cv-sim-layer" id="introCvLayer3" onclick="window.introCvSelect(3)" style="left: 5%; bottom: 13%; padding: 5px 12px; background: #ffffff; color: #047857; border-radius: 99px; font-size: 10px; font-weight: 900; box-shadow: 0 4px 10px rgba(0,0,0,0.16);">
                                            Shop Now →
                                            <span class="cv-sim-handle-rotate"></span>
                                            <span class="cv-sim-handle-resize"></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Bottom #cvTimeline -->
                                <div class="cv-sim-timeline border-top px-3 py-2 bg-white">
                                    <div class="d-flex justify-content-between small text-muted mb-1" style="font-size: 10px;">
                                        <strong class="text-dark">Timeline</strong>
                                        <span>0 s — 2.8 s</span>
                                    </div>
                                    <div class="cv-tl-row active" id="introCvTl2" onclick="window.introCvSelect(2)">
                                        <div class="cv-tl-name">Hero Product</div>
                                        <div class="cv-tl-track">
                                            <div class="cv-tl-in" style="left: 14%; width: 24%;"></div>
                                            <div class="cv-tl-loop" id="introCvTlLoop2" style="left: 38%;"></div>
                                        </div>
                                    </div>
                                    <div class="cv-tl-row" id="introCvTl1" onclick="window.introCvSelect(1)">
                                        <div class="cv-tl-name">Headline Text</div>
                                        <div class="cv-tl-track">
                                            <div class="cv-tl-in" style="left: 6%; width: 22%;"></div>
                                        </div>
                                    </div>
                                    <div class="cv-tl-row" id="introCvTl0" onclick="window.introCvSelect(0)">
                                        <div class="cv-tl-name">Promo Pill</div>
                                        <div class="cv-tl-track">
                                            <div class="cv-tl-in" style="left: 0%; width: 18%;"></div>
                                        </div>
                                    </div>
                                    <div class="cv-tl-row" id="introCvTl3" onclick="window.introCvSelect(3)">
                                        <div class="cv-tl-name">CTA Button</div>
                                        <div class="cv-tl-track">
                                            <div class="cv-tl-in" style="left: 26%; width: 20%;"></div>
                                            <div class="cv-tl-loop" style="left: 46%;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Right Pane: Authentic #cvProps Layer Inspector -->
                            <div class="cv-sim-props">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <strong class="text-dark" style="font-size: 12px;">Layers (4)</strong>
                                    <span class="badge badge-soft-blue" id="introCvSelectedBadge">Hero Product</span>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 10.5px; min-height: 26px;" onclick="window.introCvSelect(2)">+ Image</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 10.5px; min-height: 26px;" onclick="window.introCvSelect(1)">+ Text</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 10.5px; min-height: 26px;" onclick="window.introCvSelect(0)">+ Pill</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 10.5px; min-height: 26px;" onclick="window.introCvSelect(3)">+ CTA</button>
                                </div>

                                <div class="border-top pt-2 mb-2">
                                    <div class="fw-bold text-secondary mb-1" style="font-size: 10.5px; text-transform: uppercase;">Position &amp; Size (%)</div>
                                    <div class="row g-1">
                                        <div class="col-4">
                                            <label class="form-label mb-0" style="font-size: 10px;">X %</label>
                                            <input type="text" class="form-control form-control-sm py-0 px-2" id="introCvX" value="57" readonly style="min-height: 28px; font-size: 11px;">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-0" style="font-size: 10px;">Y %</label>
                                            <input type="text" class="form-control form-control-sm py-0 px-2" id="introCvY" value="12" readonly style="min-height: 28px; font-size: 11px;">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-0" style="font-size: 10px;">W %</label>
                                            <input type="text" class="form-control form-control-sm py-0 px-2" id="introCvW" value="38" readonly style="min-height: 28px; font-size: 11px;">
                                        </div>
                                    </div>
                                </div>

                                <div class="border-top pt-2 mb-2">
                                    <div class="fw-bold text-secondary mb-1" style="font-size: 10.5px; text-transform: uppercase;">Animation</div>
                                    <div class="mb-2">
                                        <label class="form-label mb-1" style="font-size: 10.5px;">Entrance</label>
                                        <select class="form-select form-select-sm" id="introCvAnimIn" onchange="window.introCvUpdateAnim()" style="min-height: 30px; font-size: 11.5px;">
                                            <option value="slide">Slide Up</option>
                                            <option value="zoom" selected>Zoom In</option>
                                            <option value="bounce">Bounce In</option>
                                            <option value="fade">Fade In</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label mb-1" style="font-size: 10.5px;">Loop Motion</label>
                                        <select class="form-select form-select-sm" id="introCvAnimLoop" onchange="window.introCvUpdateAnim()" style="min-height: 30px; font-size: 11.5px;">
                                            <option value="float" selected>Float</option>
                                            <option value="pulse">Pulse</option>
                                            <option value="sway">Sway</option>
                                            <option value="none">None</option>
                                        </select>
                                    </div>
                                </div>

                                <button type="button" class="btn btn-success btn-sm w-100 fw-bold mt-1" onclick="window.introCvPlay()">
                                    <i class="fas fa-play me-1"></i> Preview Animation
                                </button>
                                <div class="text-muted mt-2" style="font-size: 10px; line-height: 1.35;">
                                    Click any layer on the canvas or timeline to inspect its coordinates &amp; motion.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SLIDE 5: MULTI-DEVICE PREVIEW & 1-CLICK PUBLISH -->
                <div class="tour-slide" id="introSlide4">
                    <div>
                        <span class="badge badge-soft-purple mb-2"><i class="fas fa-rocket me-1"></i> Multi-Device Storefront Sync</span>
                        <h2 class="fw-bold text-dark mb-2" style="font-size: 21px; letter-spacing: -0.4px;">
                            Simulate on Phone &amp; Tablet, Publish in 1-Click
                        </h2>
                        <p class="text-secondary small mb-3">
                            Inspect how cards, banners, and curved shelves adapt on Phone (375px), Tablet (768px), or Desktop. Hit Publish to push updates immediately to all customer devices.
                        </p>

                        <div class="card border mb-3 shadow-none bg-white rounded-3">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <span class="fw-bold small text-dark"><i class="fas fa-display me-1 text-primary"></i> Target Viewport</span>
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-sm btn-primary py-0 px-2" id="introDeviceBtnPhone" onclick="window.introSetDevice('phone')">Phone 375px</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="introDeviceBtnTablet" onclick="window.introSetDevice('tablet')">Tablet</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="introDeviceBtnWeb" onclick="window.introSetDevice('web')">Desktop</button>
                                    </div>
                                </div>

                                <button type="button" class="btn btn-primary w-100 py-2 fw-bold" id="introPublishBtn" onclick="window.introRunPublishSimulation()">
                                    <i class="fas fa-cloud-arrow-up me-1"></i> Publish Layout to Live App
                                </button>

                                <div id="introPublishToast" class="alert alert-success py-2 px-3 mt-2 mb-0 small d-none">
                                    <i class="fas fa-circle-check me-1"></i>
                                    <span><strong>Published</strong> Live layout &amp; cards synced across Android, iOS &amp; Web.</span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 text-secondary small">
                            <i class="fas fa-bolt text-warning"></i>
                            <span>Zero app store review delay: customers receive updates instantly via dynamic layout API.</span>
                        </div>
                    </div>

                    <!-- Right Column: Device Viewport Box -->
                    <div class="d-flex align-items-center justify-content-center">
                        <div class="card border rounded-4 p-4 bg-white shadow-sm text-center" id="introDeviceBox" style="width: 290px; transition: all 0.3s ease;">
                            <div class="badge badge-soft-green mb-2 mx-auto" id="introDeviceBadge"><i class="fas fa-check me-1"></i> 375px Mobile View</div>
                            <div style="font-size: 40px;" class="mb-2" id="introDeviceIcon"></div>
                            <h4 class="fw-bold text-dark mb-1" id="introDeviceTitle">Smartphone Customer App</h4>
                            <p class="text-secondary small mb-0" id="introDeviceDesc">
                                148px horizontal rails with curved folder shelves and multi-service mode switcher.
                            </p>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Modal Footer -->
            <div class="modal-footer py-2 px-4 bg-white border-top d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.introPrevSlide()" title="Previous">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <span class="small fw-bold text-secondary" id="introStepLabel" style="min-width: 80px; text-align: center;">
                        Step 1 of 5
                    </span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.introNextSlide()" title="Next">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>

                <div class="form-check form-switch mb-0 d-none d-md-flex align-items-center gap-2">
                    <input class="form-check-input" type="checkbox" id="introDontShowCheckbox" onchange="window.introToggleDontShow(this.checked)">
                    <label class="form-check-label text-secondary small" for="introDontShowCheckbox" style="font-size: 11px;">
                        Don't show automatically on login
                    </label>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Dismiss</button>
                    @if(Route::has('admin.product-cards.index'))
                        <a href="{{ route('admin.product-cards.index') }}" class="btn btn-sm btn-outline-primary fw-bold">
                            <i class="fas fa-palette me-1"></i> Card Builder
                        </a>
                    @endif
                    @if(Route::has('admin.home-layouts.index'))
                        <a href="{{ route('admin.home-layouts.index') }}" class="btn btn-sm btn-primary fw-bold">
                            <span>Open Layout Studio</span> <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    (function () {
        var currentSlide = 0;
        var totalSlides = 5;
        var autoplay = true;
        var progressPercent = 0;
        var progressInterval = null;
        var slideDurationMs = 7500;

        window.introUpdateSlideUI = function () {
            for (var i = 0; i < totalSlides; i++) {
                var tab = document.getElementById('introTab' + i);
                var slide = document.getElementById('introSlide' + i);
                var bar = document.getElementById('introProgressBar' + i);

                if (i === currentSlide) {
                    if (tab) tab.classList.add('active');
                    if (slide) {
                        slide.classList.add('active');
                        slide.classList.remove('prev');
                    }
                } else {
                    if (tab) tab.classList.remove('active');
                    if (slide) {
                        slide.classList.remove('active');
                        if (i < currentSlide) slide.classList.add('prev');
                        else slide.classList.remove('prev');
                    }
                    if (bar) bar.style.width = '0%';
                }
            }
            var label = document.getElementById('introStepLabel');
            if (label) label.textContent = 'Step ' + (currentSlide + 1) + ' of ' + totalSlides;
            progressPercent = 0;
        };

        window.introNextSlide = function () {
            currentSlide = (currentSlide + 1) % totalSlides;
            window.introUpdateSlideUI();
        };

        window.introPrevSlide = function () {
            currentSlide = (currentSlide - 1 + totalSlides) % totalSlides;
            window.introUpdateSlideUI();
        };

        window.introGoToSlide = function (idx) {
            currentSlide = idx;
            window.introUpdateSlideUI();
        };

        function startProgress() {
            clearInterval(progressInterval);
            progressPercent = 0;
            var stepIncrement = 100 / (slideDurationMs / 100);
            progressInterval = setInterval(function () {
                if (!autoplay) return;
                progressPercent += stepIncrement;
                var activeBar = document.getElementById('introProgressBar' + currentSlide);
                if (activeBar) activeBar.style.width = Math.min(100, progressPercent) + '%';
                if (progressPercent >= 100) window.introNextSlide();
            }, 100);
        }

        window.introToggleAutoplay = function () {
            autoplay = !autoplay;
            var icon = document.getElementById('introAutoplayIcon');
            var text = document.getElementById('introAutoplayText');
            if (autoplay) {
                if (icon) icon.className = 'fas fa-pause me-1';
                if (text) text.textContent = 'Pause';
            } else {
                if (icon) icon.className = 'fas fa-play me-1';
                if (text) text.textContent = 'Play';
            }
        };

        window.openStudioTourModal = function () {
            var modalEl = document.getElementById('modal-studio-intro');
            if (!modalEl) return;
            var modal = (window.bootstrap && window.bootstrap.Modal)
                ? window.bootstrap.Modal.getOrCreateInstance(modalEl)
                : null;
            if (modal) {
                modal.show();
                currentSlide = 0;
                window.introUpdateSlideUI();
                autoplay = true;
                startProgress();
            }
        };

        window.introToggleDontShow = function (checked) {
            try {
                if (checked) localStorage.setItem('hyperdash_studio_intro_dont_show', '1');
                else localStorage.removeItem('hyperdash_studio_intro_dont_show');
            } catch (e) {}
        };

        window.introApplyCardPreset = function (preset) {
            var card = document.getElementById('introDemoCard');
            var btn = document.getElementById('introDemoBtn');
            var selector = document.getElementById('introPresetSelector');
            if (selector) selector.value = preset;
            if (!card || !btn) return;

            card.classList.remove('card-variant-retail', 'card-variant-minimalist', 'card-variant-glass');
            if (preset === 'quick') {
                btn.textContent = 'ADD +';
                card.style.borderRadius = '12px';
            } else if (preset === 'retail') {
                card.classList.add('card-variant-retail');
                btn.textContent = 'BUY NOW';
                card.style.borderRadius = '14px';
            } else if (preset === 'minimalist') {
                card.classList.add('card-variant-minimalist');
                btn.textContent = '+ ADD';
                card.style.borderRadius = '6px';
            } else if (preset === 'glass') {
                card.classList.add('card-variant-glass');
                btn.textContent = 'ADD';
                card.style.borderRadius = '18px';
            }
        };

        window.introUpdateCardRadius = function (val) {
            var label = document.getElementById('introRadiusLabel');
            var card = document.getElementById('introDemoCard');
            if (label) label.textContent = val + 'px';
            if (card) card.style.borderRadius = val + 'px';
        };

        window.introSetPhoneMode = function (mode) {
            var bar = document.getElementById('introPhoneBar');
            var modeBar = document.getElementById('introPhoneModeBar');
            var header = document.getElementById('introPhoneHeader');
            var strip = document.getElementById('introPhoneCategoryStrip');
            var pathExpress = document.getElementById('introSvgPathExpress');
            var pathFood = document.getElementById('introSvgPathFood');
            var expressContent = document.getElementById('introTabExpressContent');
            var foodContent = document.getElementById('introTabFoodContent');
            var btnExpress = document.getElementById('introModeBtnExpress');
            var btnFood = document.getElementById('introModeBtnFood');
            var placeholder = document.getElementById('introPhonePlaceholder');

            if (mode === 'food') {
                if (bar) bar.classList.add('food-mode');
                if (modeBar) modeBar.classList.add('food-mode');
                if (header) header.classList.add('food-mode');
                if (strip) strip.classList.add('food-mode');
                if (pathExpress) pathExpress.setAttribute('fill', 'rgba(255,255,255,0.92)');
                if (pathFood) pathFood.setAttribute('fill', '#7c3aed');
                if (expressContent) expressContent.style.color = '#0f172a';
                if (foodContent) foodContent.style.color = '#ffffff';
                if (btnExpress) btnExpress.className = 'btn btn-sm btn-outline-secondary py-1';
                if (btnFood) btnFood.className = 'btn btn-sm btn-primary py-1';
                if (placeholder) placeholder.textContent = 'Search "Biryani, Pizza, Momos"...';
            } else {
                if (bar) bar.classList.remove('food-mode');
                if (modeBar) modeBar.classList.remove('food-mode');
                if (header) header.classList.remove('food-mode');
                if (strip) strip.classList.remove('food-mode');
                if (pathExpress) pathExpress.setAttribute('fill', '#047857');
                if (pathFood) pathFood.setAttribute('fill', 'rgba(255,255,255,0.92)');
                if (expressContent) expressContent.style.color = '#ffffff';
                if (foodContent) foodContent.style.color = '#0f172a';
                if (btnExpress) btnExpress.className = 'btn btn-sm btn-success py-1';
                if (btnFood) btnFood.className = 'btn btn-sm btn-outline-secondary py-1';
                if (placeholder) placeholder.textContent = 'Search groceries, essentials & more...';
            }
        };

        window.introSwitchPhoneCategory = function (cat) {
            var tabs = ['all', 'dairy', 'produce', 'snacks'];
            tabs.forEach(function (t) {
                var el = document.getElementById('introFolderTab' + t.charAt(0).toUpperCase() + t.slice(1));
                if (!el) return;
                var path = el.querySelector('path');
                var text = el.querySelector('.phone-tab-text');
                if (t === cat) {
                    el.classList.add('active');
                    el.classList.remove('inactive');
                    el.style.zIndex = '10';
                    if (path) path.setAttribute('fill', '#FFFFFF');
                    if (text) text.style.color = '#000000';
                } else {
                    el.classList.remove('active');
                    el.classList.add('inactive');
                    el.style.zIndex = '0';
                    if (path) path.setAttribute('fill', 'rgba(255,255,255,0.85)');
                    if (text) text.style.color = '#1e293b';
                }
            });
            var title = document.getElementById('introShelfTitle');
            if (title) {
                if (cat === 'all') title.textContent = 'Recommended For You';
                else if (cat === 'dairy') title.textContent = 'Popular in Dairy & Eggs';
                else if (cat === 'produce') title.textContent = 'Fresh Fruits & Vegetables';
                else if (cat === 'snacks') title.textContent = 'Snacks & Beverages';
            }
        };

        window.introWireCardLive = function (val) {
            var card = document.getElementById('introWireDemoCard');
            var btn = document.getElementById('introWireBtn');
            var badge = document.getElementById('introWireBadge');
            if (!card || !btn) return;

            card.classList.remove('card-variant-retail', 'card-variant-minimalist', 'card-variant-glass');
            if (val === 'quick') {
                btn.textContent = 'ADD +';
                if (badge) { badge.textContent = 'Quick Card Applied'; badge.className = 'badge badge-soft-green fw-bold'; }
            } else if (val === 'retail') {
                card.classList.add('card-variant-retail');
                btn.textContent = 'BUY NOW';
                if (badge) { badge.textContent = 'Discount Style Applied'; badge.className = 'badge badge-soft-danger fw-bold'; }
            } else if (val === 'minimalist') {
                card.classList.add('card-variant-minimalist');
                btn.textContent = '+ ADD';
                if (badge) { badge.textContent = 'Minimalist Applied'; badge.className = 'badge badge-soft-dark fw-bold'; }
            } else if (val === 'glass') {
                card.classList.add('card-variant-glass');
                btn.textContent = 'ADD';
                if (badge) { badge.textContent = 'Glassmorphic Applied'; badge.className = 'badge badge-soft-purple fw-bold'; }
            }
        };

        window.introSetDevice = function (dev) {
            var box = document.getElementById('introDeviceBox');
            var badge = document.getElementById('introDeviceBadge');
            var icon = document.getElementById('introDeviceIcon');
            var title = document.getElementById('introDeviceTitle');
            var desc = document.getElementById('introDeviceDesc');

            ['Phone', 'Tablet', 'Web'].forEach(function (k) {
                var b = document.getElementById('introDeviceBtn' + k);
                if (b) b.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
            });

            if (dev === 'phone') {
                var bp = document.getElementById('introDeviceBtnPhone');
                if (bp) bp.className = 'btn btn-sm btn-primary py-0 px-2';
                if (box) box.style.width = '290px';
                if (badge) badge.innerHTML = '<i class="fas fa-check me-1"></i> 375px Mobile View';
                if (icon) icon.textContent = '';
                if (title) title.textContent = 'Smartphone Customer App';
                if (desc) desc.textContent = '148px horizontal rails with curved folder shelves and multi-service mode switcher.';
            } else if (dev === 'tablet') {
                var bt = document.getElementById('introDeviceBtnTablet');
                if (bt) bt.className = 'btn btn-sm btn-primary py-0 px-2';
                if (box) box.style.width = '330px';
                if (badge) badge.innerHTML = '<i class="fas fa-check me-1"></i> 768px Tablet View';
                if (icon) icon.textContent = '';
                if (title) title.textContent = 'Tablet & Landscape View';
                if (desc) desc.textContent = 'Responsive 4–5 column product grids with balanced card proportions.';
            } else {
                var bw = document.getElementById('introDeviceBtnWeb');
                if (bw) bw.className = 'btn btn-sm btn-primary py-0 px-2';
                if (box) box.style.width = '370px';
                if (badge) badge.innerHTML = '<i class="fas fa-check me-1"></i> 1200px Desktop View';
                if (icon) icon.textContent = '';
                if (title) title.textContent = 'Desktop Web Storefront';
                if (desc) desc.textContent = 'Multi-column product catalog grid with persistent top navigation and filter sidebar.';
            }
        };

        // Slide 4: Hero Canvas Builder Interactive Simulator
        var cvSelected = 2;
        var cvLayerNames = ['Promo Pill', 'Headline Text', 'Hero Product', 'CTA Button'];
        var cvLayerAnims = [
            { in: 'fade', loop: 'none', x: 5, y: 10, w: 34 },
            { in: 'slide', loop: 'none', x: 5, y: 27, w: 52 },
            { in: 'zoom', loop: 'float', x: 57, y: 12, w: 38 },
            { in: 'bounce', loop: 'pulse', x: 5, y: 74, w: 28 }
        ];

        window.introCvSelect = function (idx) {
            cvSelected = idx;
            for (var i = 0; i < 4; i++) {
                var el = document.getElementById('introCvLayer' + i);
                var tl = document.getElementById('introCvTl' + i);
                if (el) el.classList.toggle('selected', i === idx);
                if (tl) tl.classList.toggle('active', i === idx);
            }
            var badge = document.getElementById('introCvSelectedBadge');
            var selIn = document.getElementById('introCvAnimIn');
            var selLoop = document.getElementById('introCvAnimLoop');
            var inX = document.getElementById('introCvX');
            var inY = document.getElementById('introCvY');
            var inW = document.getElementById('introCvW');
            if (badge) badge.textContent = cvLayerNames[idx] || 'Layer';
            if (selIn) selIn.value = cvLayerAnims[idx].in;
            if (selLoop) selLoop.value = cvLayerAnims[idx].loop;
            if (inX) inX.value = cvLayerAnims[idx].x;
            if (inY) inY.value = cvLayerAnims[idx].y;
            if (inW) inW.value = cvLayerAnims[idx].w;
        };

        window.introCvUpdateAnim = function () {
            var selIn = document.getElementById('introCvAnimIn');
            var selLoop = document.getElementById('introCvAnimLoop');
            if (selIn) cvLayerAnims[cvSelected].in = selIn.value;
            if (selLoop) cvLayerAnims[cvSelected].loop = selLoop.value;
            window.introCvPlay();
        };

        window.introCvPlay = function () {
            var animClasses = ['cv-anim-fade', 'cv-anim-slide', 'cv-anim-zoom', 'cv-anim-bounce', 'cv-loop-float', 'cv-loop-pulse', 'cv-loop-sway'];
            for (var i = 0; i < 4; i++) {
                var el = document.getElementById('introCvLayer' + i);
                if (!el) continue;
                el.classList.remove.apply(el.classList, animClasses);
                void el.offsetWidth;
                var cfg = cvLayerAnims[i];
                if (cfg.in && cfg.in !== 'none') el.classList.add('cv-anim-' + cfg.in);
                if (cfg.loop && cfg.loop !== 'none') {
                    (function (node, loopType) {
                        setTimeout(function () {
                            node.classList.remove('cv-anim-fade', 'cv-anim-slide', 'cv-anim-zoom', 'cv-anim-bounce');
                            node.classList.add('cv-loop-' + loopType);
                        }, 620);
                    })(el, cfg.loop);
                }
            }
        };

        window.introRunPublishSimulation = function () {
            var btn = document.getElementById('introPublishBtn');
            var toast = document.getElementById('introPublishToast');
            if (!btn) return;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Publishing to live app…';
            btn.disabled = true;

            setTimeout(function () {
                btn.innerHTML = '<i class="fas fa-check me-1"></i> Layout Published';
                btn.className = 'btn btn-success w-100 py-2 fw-bold';
                if (toast) toast.classList.remove('d-none');

                setTimeout(function () {
                    btn.innerHTML = '<i class="fas fa-cloud-arrow-up me-1"></i> Publish Layout to Live App';
                    btn.className = 'btn btn-primary w-100 py-2 fw-bold';
                    btn.disabled = false;
                }, 4000);
            }, 850);
        };

        document.addEventListener('DOMContentLoaded', function () {
            var autoShow = {{ !empty($enableStudioPopup) ? 'true' : 'false' }};
            var checkbox = document.getElementById('introDontShowCheckbox');
            try {
                var dontShow = localStorage.getItem('hyperdash_studio_intro_dont_show') === '1';
                if (checkbox) checkbox.checked = dontShow;
                if (autoShow && !dontShow) {
                    setTimeout(function () {
                        var switcher = document.getElementById('panelSwitcherModal');
                        if (switcher && switcher.classList.contains('show')) {
                            switcher.addEventListener('hidden.bs.modal', function () {
                                if (localStorage.getItem('hyperdash_studio_intro_dont_show') !== '1') {
                                    window.openStudioTourModal();
                                }
                            }, { once: true });
                            return;
                        }
                        if (!document.querySelector('.modal.show')) {
                            window.openStudioTourModal();
                        }
                    }, 550);
                }
            } catch (e) {}
        });
    })();
</script>
