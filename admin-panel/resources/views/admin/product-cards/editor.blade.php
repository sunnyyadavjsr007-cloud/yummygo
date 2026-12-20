@extends('layouts.admin')

@section('title', 'Product Card Builder — ' . $design->name)

@section('content')
<div class="container-fluid py-3">
  {{-- Top Studio Bar --}}
  <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <a href="{{ route('admin.product-cards.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i> Back
      </a>
      <input id="cardName" class="form-control form-control-sm fw-bold" style="max-width:240px;" value="{{ $design->name }}" placeholder="Card design name">

      <div class="btn-group btn-group-sm" role="group">
        <button type="button" id="btnModeStudio" class="btn btn-primary fw-semibold" onclick="switchMode('studio')">
          <i class="fas fa-palette me-1"></i> Card &amp; Button Studio
        </button>
        <button type="button" id="btnModeFree" class="btn btn-outline-secondary fw-semibold" onclick="switchMode('freedraw')">
          <i class="fas fa-up-down-left-right me-1"></i> Free-Style Drag &amp; Draw
        </button>
      </div>

      <select id="presetPicker" class="form-select form-select-sm" style="max-width:170px;" onchange="applyPreset(this.value)">
        <option value="">Load Preset…</option>
        <option value="hypercom_clean">HyperCom Clean</option>
        <option value="blinkit_green">Blinkit Green</option>
        <option value="toing_pink">Toing Food Pink</option>
        <option value="dark_luxe">Dark Luxe</option>
      </select>

      @if($design->is_default)
        <span class="badge text-bg-success"><i class="fas fa-star me-1"></i>Default Storefront</span>
      @else
        <form method="POST" action="{{ route('admin.product-cards.default', $design) }}" class="m-0">
          @csrf
          <button type="submit" class="btn btn-outline-warning btn-sm fw-semibold">
            <i class="fas fa-star me-1"></i> Set Default
          </button>
        </form>
      @endif

      <form method="POST" action="{{ route('admin.product-cards.clone', $design) }}" class="m-0">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-sm fw-semibold" title="Make a copy to tweak without touching this one">
          <i class="fas fa-clone me-1"></i> Duplicate
        </button>
      </form>

      <div class="ms-auto d-flex align-items-center gap-2">
        <span id="cardStatus" class="small text-muted"></span>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="importJson()">
          <i class="fas fa-file-import me-1"></i> Paste JSON
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="copyJson()">
          <i class="fas fa-copy me-1"></i> Export JSON
        </button>
        <button type="button" class="btn btn-primary btn-sm fw-bold" onclick="saveCard()">
          <i class="fas fa-check me-1"></i> Save Design
        </button>
      </div>
    </div>
  </div>

  <div id="cardAlert" class="alert alert-success py-2 small d-none"></div>

  <div class="row g-4 align-items-start">
    {{-- LEFT COLUMN: Full HyperCom Studio Controls (7 Cols) --}}
    <div class="col-12 col-xl-7">
      {{-- MODE A: Auto-Layout Card & Button Studio --}}
      <div id="studioPane" class="d-flex flex-column gap-3">
        {{-- 1. Card Geometry, Surface & Elevation --}}
        <div class="card border-0 shadow-sm rounded-4">
          <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center gap-2">
            <span class="badge text-bg-primary">1</span>
            <strong class="small text-uppercase">Card Geometry, Surface &amp; Elevation</strong>
          </div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Corner Radius (<span id="lblRadius">16</span>px)</label>
                <input id="cRadius" type="range" min="0" max="32" class="form-range" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Border Width (<span id="lblBorderW">1</span>px)</label>
                <input id="cBorderW" type="range" min="0" max="4" class="form-range" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Border Color</label>
                <input id="cBorder" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Card Background</label>
                <input id="cBg" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-4">
                <label class="form-label small fw-bold mb-1">Shadow Elevation</label>
                <select id="cShadow" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="none">Flat (No shadow)</option>
                  <option value="xs">Extra subtle (1px)</option>
                  <option value="sm">Soft drop shadow (4px)</option>
                  <option value="md">Elevated float (8px)</option>
                  <option value="glow">Ambient coloured glow</option>
                </select>
              </div>
              <div class="col-6 col-md-4">
                <label class="form-label small fw-bold mb-1">Card Width (Rail)</label>
                <select id="cWidth" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="142">Compact (142px)</option>
                  <option value="156">Standard (156px)</option>
                  <option value="172">Roomy (172px)</option>
                  <option value="full">Full width grid</option>
                </select>
              </div>
              <div class="col-12 col-md-4">
                <label class="form-label small fw-bold mb-1">Internal Padding (<span id="lblPad">10</span>px)</label>
                <input id="cPad" type="range" min="6" max="18" class="form-range" oninput="syncStudio()">
              </div>
            </div>
          </div>
        </div>

        {{-- 2. Product Image, Badges & ETA Tag --}}
        <div class="card border-0 shadow-sm rounded-4">
          <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center gap-2">
            <span class="badge text-bg-info text-white">2</span>
            <strong class="small text-uppercase">Product Image, Badges &amp; ETA Tag</strong>
          </div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Image Aspect</label>
                <select id="iAspect" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="square">Square (1:1)</option>
                  <option value="tall">Tall (3:4)</option>
                  <option value="compact">Compact (4:3)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Image Container</label>
                <select id="iContainer" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="inset">Inset rounded box</option>
                  <option value="floating">Floating transparent</option>
                  <option value="bleed">Full width bleed</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Discount Badge</label>
                <select id="iBadgeStyle" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="pill">Floating pill</option>
                  <option value="ribbon">Corner ribbon</option>
                  <option value="subtle">Subtle tag</option>
                  <option value="hidden">Hidden</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Badge Color</label>
                <input id="iBadgeBg" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-12 col-md-4 d-flex align-items-center">
                <div class="form-check form-switch mb-0">
                  <input id="iShowEta" type="checkbox" class="form-check-input" onchange="syncStudio()">
                  <label class="form-check-label small fw-bold" for="iShowEta">Show ETA Pill (10 MINS)</label>
                </div>
              </div>
              <div class="col-6 col-md-4">
                <label class="form-label small fw-bold mb-1">ETA Background</label>
                <input id="iEtaBg" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-4">
                <label class="form-label small fw-bold mb-1">ETA Text Color</label>
                <input id="iEtaColor" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
            </div>
          </div>
        </div>

        {{-- 3. Button Designer --}}
        <div class="card border border-primary-subtle shadow-sm rounded-4">
          <div class="card-header bg-primary bg-opacity-10 border-bottom py-3 px-4 d-flex align-items-center gap-2">
            <span class="badge text-bg-primary">3</span>
            <strong class="small text-uppercase text-primary">Button Designer (Action &amp; Counter)</strong>
          </div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Button Style</label>
                <select id="bType" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="pill">Compact pill</option>
                  <option value="full">Full-width bottom bar</option>
                  <option value="floating_icon">Floating "+" on image</option>
                  <option value="outline">Outlined high contrast</option>
                  <option value="soft">Soft pastel tinted</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Button Label</label>
                <input id="bLabel" type="text" class="form-control form-control-sm fw-bold" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Button Radius (<span id="lblBtnRad">10</span>px)</label>
                <input id="bRadius" type="range" min="0" max="99" class="form-range" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Button Height</label>
                <select id="bHeight" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="26">Slim (26px)</option>
                  <option value="32">Standard (32px)</option>
                  <option value="38">Chunky (38px)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Button Bg</label>
                <input id="bBg" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Text &amp; Icon</label>
                <input id="bText" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Border Stroke</label>
                <input id="bBorder" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Counter Active</label>
                <input id="bCounter" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
            </div>
          </div>
        </div>

        {{-- 4. Typography & Price Layout --}}
        <div class="card border-0 shadow-sm rounded-4">
          <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center gap-2">
            <span class="badge text-bg-warning">4</span>
            <strong class="small text-uppercase">Typography, Details &amp; Price Layout</strong>
          </div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Price Layout</label>
                <select id="tPriceLayout" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="standard">Standard (bottom left)</option>
                  <option value="retail">Retail (price first)</option>
                  <option value="compact">Compact single row</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Title Max Lines</label>
                <select id="tTitleLines" class="form-select form-select-sm" onchange="syncStudio()">
                  <option value="1">1 Line</option>
                  <option value="2">2 Lines (standard)</option>
                  <option value="3">3 Lines</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Price Color</label>
                <input id="tPriceColor" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-6 col-md-3">
                <label class="form-label small fw-bold mb-1">Title Color</label>
                <input id="tTitleColor" type="color" class="form-control form-control-color w-100" oninput="syncStudio()">
              </div>
              <div class="col-4">
                <div class="form-check form-switch mb-0">
                  <input id="tShowBrand" type="checkbox" class="form-check-input" onchange="syncStudio()">
                  <label class="form-check-label small fw-bold" for="tShowBrand">Show Brand</label>
                </div>
              </div>
              <div class="col-4">
                <div class="form-check form-switch mb-0">
                  <input id="tShowRating" type="checkbox" class="form-check-input" onchange="syncStudio()">
                  <label class="form-check-label small fw-bold" for="tShowRating">Show Rating</label>
                </div>
              </div>
              <div class="col-4">
                <div class="form-check form-switch mb-0">
                  <input id="tShowPack" type="checkbox" class="form-check-input" onchange="syncStudio()">
                  <label class="form-check-label small fw-bold" for="tShowPack">Show Pack/Unit</label>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {{-- MODE B: Free-Style Drag & Draw Inspector --}}
      <div id="freePane" class="d-none">
        <div class="card border-0 shadow-sm rounded-4 mb-3">
          <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <label class="form-label small fw-bold mb-0">Select Element Layer</label>
              <button type="button" class="btn btn-outline-primary btn-sm" onclick="addFreeTag()">+ Add Custom Tag</button>
            </div>
            <select id="fdLayerSelect" class="form-select form-select-sm" onchange="selectFdLayer(this.value)"></select>
          </div>
        </div>
        <div class="card border-0 shadow-sm rounded-4">
          <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
            <strong class="small text-primary"><i class="fas fa-ruler-combined me-1"></i> Pixels &amp; Dimensions Inspector</strong>
            <span class="small text-muted">Drag elements on the canvas or use sliders</span>
          </div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-6"><label class="form-label small fw-bold">X (<span id="fdLblX">0</span>px)</label><input id="fdX" type="range" min="0" max="200" class="form-range" oninput="updateFdFromForm()"></div>
              <div class="col-6"><label class="form-label small fw-bold">Y (<span id="fdLblY">0</span>px)</label><input id="fdY" type="range" min="0" max="260" class="form-range" oninput="updateFdFromForm()"></div>
              <div class="col-6"><label class="form-label small fw-bold">Width (<span id="fdLblW">60</span>px)</label><input id="fdW" type="range" min="20" max="200" class="form-range" oninput="updateFdFromForm()"></div>
              <div class="col-6"><label class="form-label small fw-bold">Height (<span id="fdLblH">24</span>px)</label><input id="fdH" type="range" min="14" max="180" class="form-range" oninput="updateFdFromForm()"></div>
              <div class="col-4"><label class="form-label small fw-bold">Radius</label><input id="fdR" type="range" min="0" max="50" class="form-range" oninput="updateFdFromForm()"></div>
              <div class="col-4"><label class="form-label small fw-bold">Font Size</label><input id="fdFs" type="range" min="8" max="22" class="form-range" oninput="updateFdFromForm()"></div>
              <div class="col-4"><label class="form-label small fw-bold">Text Color</label><input id="fdColor" type="color" class="form-control form-control-color w-100" oninput="updateFdFromForm()"></div>
              <div class="col-6"><label class="form-label small fw-bold">Layer Bg</label><input id="fdBg" type="color" class="form-control form-control-color w-100" oninput="updateFdFromForm()"></div>
              <div class="col-6"><label class="form-label small fw-bold">Label Text</label><input id="fdText" type="text" class="form-control form-control-sm" oninput="updateFdFromForm()"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- RIGHT COLUMN: Sticky Live Interactive Preview (5 Cols) --}}
    <div class="col-12 col-xl-5">
      <div class="card border-0 shadow-sm rounded-4 position-sticky" style="top:84px;">
        <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
          <strong class="small text-uppercase"><i class="fas fa-mobile-screen me-1 text-primary"></i> Live App Card Preview</strong>
          <div class="btn-group btn-group-sm">
            <button type="button" id="pvQtyZero" class="btn btn-primary" onclick="setPreviewQty(0)">Default State</button>
            <button type="button" id="pvQtyActive" class="btn btn-outline-secondary" onclick="setPreviewQty(2)">In Cart (2)</button>
          </div>
        </div>
        <div class="card-body p-4 d-flex flex-column align-items-center" style="background:#f8fafc;">
          {{-- Real products picker (shared by both modes) --}}
          <div class="w-100 d-flex gap-2 mb-3">
            <select id="pvService" class="form-select form-select-sm" style="max-width:130px;" onchange="loadPreviewProducts()">
              <option value="">All stores</option><option value="grocery">Quick</option><option value="food">Food</option>
            </select>
            <select id="pvProduct" class="form-select form-select-sm" onchange="renderPreviewAll()"><option value="">Loading real products…</option></select>
          </div>
          {{-- Studio Preview --}}
          <div id="studioPreviewWrap" class="w-100 d-flex flex-column align-items-center gap-3">
            <div class="small text-muted fw-semibold">As it appears in the app (real catalogue items)</div>
            <div id="liveGridPreview" class="d-flex gap-3 justify-content-center flex-wrap"></div>
          </div>
          {{-- Free-Draw Canvas Preview --}}
          <div id="freePreviewWrap" class="d-none flex-column align-items-center gap-2">
            <div class="small text-muted fw-semibold">Drag any element directly on the canvas</div>
            <div class="d-flex gap-3 small">
              <label class="form-check form-switch mb-0"><input id="fdSnap" type="checkbox" class="form-check-input" checked><span class="form-check-label fw-semibold">Snap to 4px</span></label>
              <label class="form-check form-switch mb-0"><input id="fdGrid" type="checkbox" class="form-check-input" checked onchange="renderFreeCanvas()"><span class="form-check-label fw-semibold">Grid &amp; rulers</span></label>
            </div>
            <div id="freeRulerWrap" style="position:relative;padding:16px 0 0 16px;">
              <div id="rulerTop" style="position:absolute;left:16px;top:0;height:14px;width:180px;"></div>
              <div id="rulerLeft" style="position:absolute;left:0;top:16px;width:14px;height:270px;"></div>
              <div id="freeCanvas" style="width:180px;height:270px;background:#fff;border:2px solid #cbd5e1;border-radius:16px;position:relative;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,.08);"></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

@include('admin.partials._pcd-renderer')

<script>
const PRESETS = {
  hypercom_clean: {
    layout_mode: 'auto',
    container: { radius: 16, border_width: 1, border_color: '#E2E8F0', background: '#FFFFFF', shadow: 'sm', width: '156', padding: 10 },
    image: { aspect: 'square', container: 'inset', badge_style: 'pill', badge_bg: '#059669', show_eta: true, eta_bg: '#EAF7EF', eta_color: '#059669' },
    button: { type: 'pill', label: 'ADD', radius: 10, height: 32, bg: '#059669', text_color: '#FFFFFF', border: '#059669', counter_bg: '#059669' },
    typography: { price_layout: 'standard', title_lines: 2, price_color: '#0F172A', title_color: '#0F172A', show_brand: false, show_rating: true, show_pack: true },
  },
  blinkit_green: {
    layout_mode: 'auto',
    container: { radius: 14, border_width: 1, border_color: '#E5E7EB', background: '#FFFFFF', shadow: 'xs', width: '142', padding: 9 },
    image: { aspect: 'compact', container: 'inset', badge_style: 'ribbon', badge_bg: '#2563EB', show_eta: true, eta_bg: '#ECFDF5', eta_color: '#059669' },
    button: { type: 'outline', label: 'ADD', radius: 8, height: 26, bg: '#16A34A', text_color: '#16A34A', border: '#16A34A', counter_bg: '#16A34A' },
    typography: { price_layout: 'standard', title_lines: 2, price_color: '#0F172A', title_color: '#111827', show_brand: false, show_rating: false, show_pack: true },
  },
  toing_pink: {
    layout_mode: 'auto',
    container: { radius: 18, border_width: 1, border_color: '#FCE7F3', background: '#FFFFFF', shadow: 'sm', width: '156', padding: 10 },
    image: { aspect: 'square', container: 'bleed', badge_style: 'pill', badge_bg: '#D81B60', show_eta: true, eta_bg: '#FDF2F8', eta_color: '#D81B60' },
    button: { type: 'floating_icon', label: 'ADD', radius: 99, height: 32, bg: '#D81B60', text_color: '#FFFFFF', border: '#D81B60', counter_bg: '#D81B60' },
    typography: { price_layout: 'retail', title_lines: 2, price_color: '#111827', title_color: '#111827', show_brand: true, show_rating: true, show_pack: false },
  },
  dark_luxe: {
    layout_mode: 'auto',
    container: { radius: 20, border_width: 1, border_color: '#334155', background: '#0F172A', shadow: 'md', width: '172', padding: 12 },
    image: { aspect: 'tall', container: 'inset', badge_style: 'subtle', badge_bg: '#F59E0B', show_eta: true, eta_bg: '#1E293B', eta_color: '#FBBF24' },
    button: { type: 'full', label: 'ADD TO BAG', radius: 12, height: 38, bg: '#F59E0B', text_color: '#0F172A', border: '#F59E0B', counter_bg: '#F59E0B' },
    typography: { price_layout: 'standard', title_lines: 2, price_color: '#FFFFFF', title_color: '#F8FAFC', show_brand: true, show_rating: true, show_pack: true },
  },
};

const DEFAULT_FREE_DRAW = {
  card: { width: 180, height: 270, radius: 16, bg: '#FFFFFF', borderColor: '#E2E8F0', borderWidth: 1 },
  elements: {
    image: { id: 'image', type: 'image', name: 'Product Image', x: 10, y: 10, w: 160, h: 120, radius: 12, bg: '#F8FAFC', color: '#0F172A', fontSize: 12, text: '🥛' },
    badge: { id: 'badge', type: 'badge', name: 'Discount Badge', x: 14, y: 14, w: 66, h: 20, radius: 99, bg: '#059669', color: '#FFFFFF', fontSize: 10, text: 'SAVE 20%' },
    eta: { id: 'eta', type: 'eta', name: 'ETA Pill', x: 10, y: 138, w: 68, h: 18, radius: 6, bg: '#EAF7EF', color: '#059669', fontSize: 9, text: '⚡ 10 MINS' },
    title: { id: 'title', type: 'text', name: 'Product Title', x: 10, y: 160, w: 160, h: 36, radius: 0, bg: 'transparent', color: '#0F172A', fontSize: 13, text: 'Amul Gold Milk' },
    pack: { id: 'pack', type: 'text', name: 'Pack / Unit', x: 10, y: 196, w: 80, h: 18, radius: 0, bg: 'transparent', color: '#64748B', fontSize: 11, text: '500 ml' },
    price: { id: 'price', type: 'price', name: 'Price', x: 10, y: 226, w: 68, h: 28, radius: 0, bg: 'transparent', color: '#0F172A', fontSize: 16, text: '₹34' },
    button: { id: 'button', type: 'button', name: 'Add Button', x: 96, y: 224, w: 74, h: 32, radius: 10, bg: '#059669', color: '#FFFFFF', fontSize: 12, text: 'ADD +' },
  },
};

let cfg = Object.assign({}, PRESETS.hypercom_clean, @json($config) || {});
cfg.container = Object.assign({}, PRESETS.hypercom_clean.container, cfg.container || {});
cfg.image = Object.assign({}, PRESETS.hypercom_clean.image, cfg.image || {});
cfg.button = Object.assign({}, PRESETS.hypercom_clean.button, cfg.button || {});
cfg.typography = Object.assign({}, PRESETS.hypercom_clean.typography, cfg.typography || {});
if (!cfg.free_draw) cfg.free_draw = JSON.parse(JSON.stringify(DEFAULT_FREE_DRAW));

let previewQty = 0;
let activeFdId = 'image';

function hydrateControls() {
  cRadius.value = cfg.container.radius;
  cBorderW.value = cfg.container.border_width;
  cBorder.value = cfg.container.border_color;
  cBg.value = cfg.container.background;
  cShadow.value = cfg.container.shadow;
  cWidth.value = String(cfg.container.width || '156');
  cPad.value = cfg.container.padding;

  iAspect.value = cfg.image.aspect;
  iContainer.value = cfg.image.container;
  iBadgeStyle.value = cfg.image.badge_style;
  iBadgeBg.value = cfg.image.badge_bg;
  iShowEta.checked = cfg.image.show_eta !== false;
  iEtaBg.value = cfg.image.eta_bg;
  iEtaColor.value = cfg.image.eta_color;

  bType.value = cfg.button.type;
  bLabel.value = cfg.button.label;
  bRadius.value = cfg.button.radius;
  bHeight.value = String(cfg.button.height || 32);
  bBg.value = cfg.button.bg;
  bText.value = cfg.button.text_color;
  bBorder.value = cfg.button.border;
  bCounter.value = cfg.button.counter_bg;

  tPriceLayout.value = cfg.typography.price_layout;
  tTitleLines.value = String(cfg.typography.title_lines || 2);
  tPriceColor.value = cfg.typography.price_color;
  tTitleColor.value = cfg.typography.title_color;
  tShowBrand.checked = !!cfg.typography.show_brand;
  tShowRating.checked = cfg.typography.show_rating !== false;
  tShowPack.checked = cfg.typography.show_pack !== false;

  switchMode(cfg.layout_mode === 'freedraw' ? 'freedraw' : 'studio', true);
}

function switchMode(mode, skipRender) {
  cfg.layout_mode = mode === 'freedraw' ? 'freedraw' : 'auto';
  studioPane.classList.toggle('d-none', mode === 'freedraw');
  freePane.classList.toggle('d-none', mode !== 'freedraw');
  studioPreviewWrap.classList.toggle('d-none', mode === 'freedraw');
  freePreviewWrap.classList.toggle('d-none', mode !== 'freedraw');
  freePreviewWrap.classList.toggle('d-flex', mode === 'freedraw');
  btnModeStudio.className = 'btn fw-semibold ' + (mode === 'studio' ? 'btn-primary' : 'btn-outline-secondary');
  btnModeFree.className = 'btn fw-semibold ' + (mode === 'freedraw' ? 'btn-primary' : 'btn-outline-secondary');
  if (!skipRender) mode === 'freedraw' ? renderFreeCanvas() : renderStudioPreview();
}

function applyPreset(key) {
  if (!key || !PRESETS[key]) return;
  const p = JSON.parse(JSON.stringify(PRESETS[key]));
  cfg = Object.assign({}, cfg, p);
  hydrateControls();
  syncStudio();
}

function setPreviewQty(q) {
  previewQty = q;
  pvQtyZero.className = 'btn ' + (q === 0 ? 'btn-primary' : 'btn-outline-secondary');
  pvQtyActive.className = 'btn ' + (q > 0 ? 'btn-primary' : 'btn-outline-secondary');
  renderStudioPreview();
}

function syncStudio() {
  cfg.container = {
    radius: Number(cRadius.value),
    border_width: Number(cBorderW.value),
    border_color: cBorder.value,
    background: cBg.value,
    shadow: cShadow.value,
    width: cWidth.value,
    padding: Number(cPad.value),
  };
  cfg.image = {
    aspect: iAspect.value,
    container: iContainer.value,
    badge_style: iBadgeStyle.value,
    badge_bg: iBadgeBg.value,
    show_eta: iShowEta.checked,
    eta_bg: iEtaBg.value,
    eta_color: iEtaColor.value,
  };
  cfg.button = {
    type: bType.value,
    label: bLabel.value || 'ADD',
    radius: Number(bRadius.value),
    height: Number(bHeight.value),
    bg: bBg.value,
    text_color: bText.value,
    border: bBorder.value,
    counter_bg: bCounter.value,
  };
  cfg.typography = {
    price_layout: tPriceLayout.value,
    title_lines: Number(tTitleLines.value),
    price_color: tPriceColor.value,
    title_color: tTitleColor.value,
    show_brand: tShowBrand.checked,
    show_rating: tShowRating.checked,
    show_pack: tShowPack.checked,
  };

  lblRadius.textContent = cfg.container.radius;
  lblBorderW.textContent = cfg.container.border_width;
  lblPad.textContent = cfg.container.padding;
  lblBtnRad.textContent = cfg.button.radius;
  renderStudioPreview();
}

let PV_PRODUCTS = [];

async function loadPreviewProducts() {
  const svc = pvService.value;
  pvProduct.innerHTML = '<option value="">Loading real products…</option>';
  try {
    const res = await fetch(@json(route('admin.product-cards.sample-products')) + (svc ? '?service=' + svc : ''), { headers: { 'Accept': 'application/json' } });
    PV_PRODUCTS = (await res.json()).data || [];
  } catch (e) { PV_PRODUCTS = []; }
  const list = PV_PRODUCTS.length ? PV_PRODUCTS : PCD.SAMPLE;
  pvProduct.innerHTML = list.map((p, i) => `<option value="${i}">${PCD.esc(p.name)} — ${PCD.money(p.price)}${p.image ? '' : ' (no photo)'}</option>`).join('');
  if (!PV_PRODUCTS.length) pvProduct.insertAdjacentHTML('afterbegin', '<option value="" disabled>No catalogue items yet — showing samples</option>');
  renderPreviewAll();
}

function previewList() {
  const list = PV_PRODUCTS.length ? PV_PRODUCTS : PCD.SAMPLE;
  const first = Math.max(0, Number(pvProduct.value) || 0);
  return [list[first], ...list.filter((_, i) => i !== first)].filter(Boolean);
}

function renderPreviewAll() {
  renderStudioPreview();
  if (cfg.layout_mode === 'freedraw') renderFreeCanvas();
}

function renderStudioPreview() {
  const items = previewList().slice(0, 4);
  liveGridPreview.innerHTML = items.map((p, i) => PCD.card(cfg, p, { qty: i === 0 ? previewQty : 0 })).join('');
}

function drawRulers() {
  const on = fdGrid.checked;
  const tick = (dir) => `repeating-linear-gradient(${dir}, #94a3b8 0 1px, transparent 1px 10px), repeating-linear-gradient(${dir}, #475569 0 1px, transparent 1px 50px)`;
  rulerTop.style.cssText += `;background:${on ? tick('90deg') : 'none'};opacity:.7;`;
  rulerLeft.style.cssText += `;background:${on ? tick('180deg') : 'none'};opacity:.7;`;
  freeCanvas.style.backgroundImage = on ? 'linear-gradient(#f1f5f9 1px, transparent 1px), linear-gradient(90deg, #f1f5f9 1px, transparent 1px)' : 'none';
  freeCanvas.style.backgroundSize = '10px 10px';
}

function renderFreeCanvas() {
  const els = cfg.free_draw.elements;
  const p = PCD.norm(previewList()[0] || PCD.SAMPLE[0]);
  const snap = (v) => (fdSnap.checked ? Math.round(v / 4) * 4 : v);
  fdLayerSelect.innerHTML = Object.keys(els).map(id => `<option value="${id}" ${id === activeFdId ? 'selected' : ''}>${els[id].name}</option>`).join('');
  freeCanvas.innerHTML = '';
  drawRulers();
  Object.values(els).forEach(el => {
    const node = document.createElement('div');
    const { inner, extra } = PCD.freeInner(el, p, previewQty);
    node.style.cssText = `position:absolute;left:${el.x}px;top:${el.y}px;width:${el.w}px;height:${el.h}px;background:${el.bg};color:${el.color};border-radius:${el.radius}px;font-size:${el.fontSize}px;font-weight:800;display:flex;align-items:center;justify-content:${el.type === 'text' ? 'flex-start' : 'center'};cursor:move;user-select:none;line-height:1.2;overflow:hidden;${extra}outline:${el.id === activeFdId ? '2px dashed #2563eb' : 'none'};`;
    node.innerHTML = inner;
    node.querySelectorAll('img').forEach((i) => { i.draggable = false; });
    node.onmousedown = (e) => {
      e.preventDefault();
      selectFdLayer(el.id);
      const startX = e.clientX, startY = e.clientY, origX = el.x, origY = el.y;
      const move = (ev) => {
        el.x = snap(Math.max(0, Math.min(180 - el.w, origX + (ev.clientX - startX))));
        el.y = snap(Math.max(0, Math.min(270 - el.h, origY + (ev.clientY - startY))));
        node.style.left = el.x + 'px';
        node.style.top = el.y + 'px';
        syncFdForm();
      };
      const up = () => { window.removeEventListener('mousemove', move); window.removeEventListener('mouseup', up); renderFreeCanvas(); };
      window.addEventListener('mousemove', move);
      window.addEventListener('mouseup', up);
    };
    freeCanvas.appendChild(node);
  });
  syncFdForm();
}

function selectFdLayer(id) {
  activeFdId = id;
  renderFreeCanvas();
}
function syncFdForm() {
  const el = cfg.free_draw.elements[activeFdId];
  if (!el) return;
  fdX.value = el.x; fdLblX.textContent = el.x;
  fdY.value = el.y; fdLblY.textContent = el.y;
  fdW.value = el.w; fdLblW.textContent = el.w;
  fdH.value = el.h; fdLblH.textContent = el.h;
  fdR.value = el.radius || 0;
  fdFs.value = el.fontSize || 12;
  fdColor.value = el.color && el.color.startsWith('#') ? el.color : '#0F172A';
  fdBg.value = el.bg && el.bg.startsWith('#') ? el.bg : '#FFFFFF';
  fdText.value = el.text || '';
}
function updateFdFromForm() {
  const el = cfg.free_draw.elements[activeFdId];
  if (!el) return;
  el.x = Number(fdX.value); el.y = Number(fdY.value);
  el.w = Number(fdW.value); el.h = Number(fdH.value);
  el.radius = Number(fdR.value); el.fontSize = Number(fdFs.value);
  el.color = fdColor.value; el.bg = fdBg.value; el.text = fdText.value;
  renderFreeCanvas();
}
function addFreeTag() {
  const id = 'tag_' + Date.now();
  cfg.free_draw.elements[id] = { id, type: 'text', name: 'Custom Tag', x: 14, y: 40, w: 68, h: 20, radius: 99, bg: '#F59E0B', color: '#111827', fontSize: 10, text: 'NEW' };
  activeFdId = id;
  renderFreeCanvas();
}
function importJson() {
  const txt = prompt('Paste a card design JSON (from "Export JSON") to load it into this design:');
  if (!txt) return;
  try {
    const j = JSON.parse(txt);
    if (!j.container && !j.free_draw) throw new Error('not a card design');
    cfg = Object.assign({}, PRESETS.hypercom_clean, j);
    if (!cfg.free_draw) cfg.free_draw = JSON.parse(JSON.stringify(DEFAULT_FREE_DRAW));
    hydrateControls(); syncStudio();
    cardStatus.textContent = 'JSON loaded — press Save Design to keep it.';
  } catch (e) { alert('That is not a valid card design JSON.'); }
}

/* collapsible panels */
document.querySelectorAll('#studioPane > .card > .card-header').forEach((h) => {
  h.style.cursor = 'pointer';
  h.innerHTML += '<i class="fas fa-chevron-up ms-auto small text-muted"></i>';
  h.addEventListener('click', () => {
    const body = h.nextElementSibling;
    const hidden = body.classList.toggle('d-none');
    h.querySelector('.fa-chevron-up, .fa-chevron-down').className = 'fas ms-auto small text-muted ' + (hidden ? 'fa-chevron-down' : 'fa-chevron-up');
  });
});

function copyJson() {
  navigator.clipboard?.writeText(JSON.stringify(cfg, null, 2));
  cardStatus.textContent = 'JSON copied!';
}
async function saveCard() {
  cardStatus.textContent = 'Saving…';
  const res = await fetch(@json(route('admin.product-cards.update', $design)), {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
    body: JSON.stringify({ name: cardName.value, config: cfg }),
  });
  const json = await res.json();
  cardStatus.textContent = '';
  cardAlert.textContent = json.message || 'Product card design saved!';
  cardAlert.classList.remove('d-none');
}

hydrateControls();
syncStudio();
loadPreviewProducts();
</script>
@endsection
