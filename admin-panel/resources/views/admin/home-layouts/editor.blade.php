@extends('layouts.admin')

@section('title', 'Home Layout Builder — ' . $layout->name)

@section('content')
<style>
  .hb-section-row { cursor: grab; transition: background .12s, border-color .12s; }
  .hb-section-row.dragging { opacity: .4; }
  .hb-section-row.drop-target { border-color: #2563eb !important; box-shadow: 0 0 0 2px #2563eb33; }
  .hb-lbl { font-size: .78rem; font-weight: 700; margin-bottom: .2rem; display: block; }
  .hb-phone { width: 340px; height: 680px; background: #fff; border: 9px solid #0f172a; border-radius: 38px; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 18px 44px rgba(15, 23, 42, .26); position: relative; }
  .hb-phone-body { flex: 1; overflow-y: auto; background: #fff; scrollbar-width: thin; }
  .hb-sec-wrap { position: relative; cursor: pointer; }
  .hb-sec-wrap:hover { outline: 1.5px dashed #93c5fd; outline-offset: -2px; }
  .hb-sec-wrap.selected { outline: 2px solid #2563eb; outline-offset: -2px; }
  .hb-sec-wrap .hb-tag { position: absolute; top: 2px; right: 4px; z-index: 5; font-size: 8.5px; font-weight: 800; background: #2563eb; color: #fff; border-radius: 6px; padding: 1px 6px; display: none; }
  .hb-sec-wrap.selected .hb-tag, .hb-sec-wrap:hover .hb-tag { display: block; }
  .hb-rail { display: flex; gap: 8px; overflow-x: auto; padding: 2px 2px 8px; scrollbar-width: none; }
  .hb-rail::-webkit-scrollbar { display: none; }
  @keyframes ha-in-fade { from { opacity: 0; } to { opacity: 1; } }
  @keyframes ha-in-slide_left { from { opacity: 0; transform: translateX(-60%); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-slide_right { from { opacity: 0; transform: translateX(60%); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-slide_up { from { opacity: 0; transform: translateY(60%); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-slide_down { from { opacity: 0; transform: translateY(-60%); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-zoom { from { opacity: 0; transform: scale(.5); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-bounce { from { opacity: 0; transform: scale(0); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-rotate { from { opacity: 0; transform: rotate(-90deg); } to { opacity: 1; transform: none; } }
  @keyframes ha-loop-float { from { transform: translateY(0); } to { transform: translateY(-6%); } }
  @keyframes ha-loop-pulse { from { transform: scale(1); } to { transform: scale(1.07); } }
  @keyframes ha-loop-wiggle { from { transform: rotate(-4.5deg); } to { transform: rotate(4.5deg); } }
  @keyframes ha-loop-sway { from { transform: rotate(-3deg); } to { transform: rotate(3deg); } }
  @keyframes ha-loop-spin { from { transform: rotate(0); } to { transform: rotate(360deg); } }
  @keyframes ha-loop-shimmer { from { filter: brightness(1); } 50% { filter: brightness(1.5); } to { filter: brightness(1); } }
  @keyframes ha-in-flip { from { opacity: 0; transform: perspective(500px) rotateY(90deg); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-drop { from { opacity: 0; transform: translateY(-110%); } to { opacity: 1; transform: none; } }
  @keyframes ha-in-blur_in { from { opacity: 0; filter: blur(14px); } to { opacity: 1; filter: blur(0); } }
  @keyframes ha-in-swing { 0% { opacity: 0; transform: rotate(50deg); transform-origin: top center; } 60% { transform: rotate(-12deg); transform-origin: top center; } 100% { opacity: 1; transform: none; transform-origin: top center; } }
  @keyframes ha-in-wipe { from { clip-path: inset(0 100% 0 0); } to { clip-path: inset(0 0 0 0); } }
  @keyframes ha-loop-bounce { from { transform: translateY(0); } to { transform: translateY(-12%); } }
  @keyframes ha-loop-heartbeat { 0%, 40%, 100% { transform: scale(1); } 15% { transform: scale(1.14); } 30% { transform: scale(1); } 55% { transform: scale(1.1); } }
  @keyframes ha-loop-tada { 0%, 100% { transform: scale(1) rotate(0); } 20% { transform: scale(1.08) rotate(-4deg); } 40% { transform: scale(1.08) rotate(4deg); } 60% { transform: scale(1.08) rotate(-4deg); } 80% { transform: scale(1.08) rotate(4deg); } }
  @keyframes ha-loop-blink { from { opacity: 1; } to { opacity: .25; } }
  @keyframes ha-loop-glow { from { filter: brightness(1); } to { filter: brightness(1.45) saturate(1.2); } }
  @keyframes ha-loop-rubber { from { transform: scale(.93, 1.07); } to { transform: scale(1.07, .93); } }
  @keyframes hb360 { from { transform: rotateY(0deg); } to { transform: rotateY(-360deg); } }
  .hb-skel { background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 37%, #f1f5f9 63%); background-size: 400% 100%; animation: hbskel 1.2s ease infinite; border-radius: 10px; }
  @keyframes hbskel { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }
  .hb-chip-del { cursor: pointer; }
</style>

<div class="container-fluid py-3">
  {{-- ───────── Top bar ───────── --}}
  <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <a href="{{ route('admin.home-layouts.index', ['service' => $layout->service_slug]) }}" class="btn btn-outline-secondary btn-sm" title="All layouts"><i class="fas fa-arrow-left"></i></a>
      <input id="layoutName" class="form-control form-control-sm fw-bold" style="max-width:260px;" maxlength="120" value="{{ $layout->name }}" oninput="touch()">
      <span class="badge text-bg-primary text-uppercase">{{ $serviceInfo['name'] ?? $layout->service_slug }}</span>
      <span id="statusBadge" class="badge {{ $layout->status === 'published' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $layout->status === 'published' ? 'Published' : 'Draft' }}</span>
      <span id="unpubBadge" class="badge text-bg-warning {{ $hasUnpublished ? '' : 'd-none' }}">Unpublished changes</span>
      <span id="schedBadge" class="badge text-bg-info {{ $layout->scheduled_publish_at ? '' : 'd-none' }}"><i class="far fa-clock me-1"></i><span id="schedBadgeText">{{ $layout->scheduled_publish_at?->format('d M, H:i') }}</span></span>

      <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
        <span id="builderStatus" class="small text-muted"></span>
        <div class="position-relative">
          <button type="button" class="btn btn-outline-secondary btn-sm" onclick="toggleSchedule()"><i class="far fa-clock me-1"></i> Schedule</button>
          <div id="schedBox" class="card shadow border position-absolute end-0 mt-1 p-3 d-none" style="z-index:30;width:290px;">
            <label class="hb-lbl">Publish this draft at</label>
            <input id="schedAt" type="datetime-local" class="form-control form-control-sm mb-2" value="{{ $layout->scheduled_publish_at?->format('Y-m-d\TH:i') }}">
            <div class="d-flex gap-2">
              <button type="button" class="btn btn-primary btn-sm" onclick="setSchedule()">Set time</button>
              <button type="button" class="btn btn-link btn-sm text-secondary" onclick="clearSchedule()">Cancel schedule</button>
            </div>
            <p class="small text-muted mb-0 mt-2">The draft is saved first and goes live by itself at that time.</p>
          </div>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="revertDraft()" title="Throw the draft away and go back to what is live"><i class="fas fa-undo me-1"></i> Revert to live</button>
        <button type="button" class="btn btn-outline-dark btn-sm fw-semibold" id="btnSave" onclick="saveLayout(false)"><i class="fas fa-save me-1"></i> Save draft</button>
        <button type="button" class="btn btn-success btn-sm fw-bold" id="btnPublish" onclick="saveLayout(true)"><i class="fas fa-check me-1"></i> Publish live</button>
      </div>
    </div>
  </div>
  <div id="saveAlert" class="alert py-2 small d-none"></div>

  <div class="row g-3 align-items-start">
    {{-- ───────── Left: header look + sections ───────── --}}
    <div class="col-12 col-xl-3">
      <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-3">
          <h6 class="text-uppercase small fw-bold text-muted mb-2">Header look</h6>
          <div class="mb-2">
            <label class="hb-lbl">ETA / tagline pill</label>
            <input id="hdrEta" class="form-control form-control-sm" value="{{ $draft['header']['eta_label'] ?? '10-15 mins' }}" oninput="syncHeader()">
          </div>
          <div class="row g-2">
            <div class="col-6"><label class="hb-lbl">Header colour</label><input id="hdrBg" type="color" class="form-control form-control-color w-100" value="{{ $draft['header']['bg'] ?? '#059669' }}" oninput="syncHeader()"></div>
            <div class="col-6"><label class="hb-lbl">Text colour</label><input id="hdrText" type="color" class="form-control form-control-color w-100" value="{{ $draft['header']['text_color'] ?? '#FFFFFF' }}" oninput="syncHeader()"></div>
            <div class="col-6"><label class="hb-lbl">Tab &amp; icon colour</label><input id="hdrTabText" type="color" class="form-control form-control-color w-100" value="{{ $draft['header']['tab_text_color'] ?? '#0F172A' }}" oninput="syncHeader()" title="Quick / Food / Ride / Services labels"></div>
            <div class="col-6"><label class="hb-lbl">Selected tab text</label><input id="hdrTabActive" type="color" class="form-control form-control-color w-100" value="{{ $draft['header']['tab_active_text_color'] ?? '#FFFFFF' }}" oninput="syncHeader()"></div>
          </div>
        </div>
      </div>

      <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-3">
          <h6 class="text-uppercase small fw-bold text-muted mb-2">Home type</h6>
          <div id="tabsCard"></div>
        </div>
      </div>

      <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="text-uppercase small fw-bold text-muted mb-0"><span id="secTabName"></span> Sections <span id="secCount" class="badge text-bg-light border"></span></h6>
            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="toggleAddMenu()">+ Add</button>
          </div>
          <div id="addMenu" class="d-none border rounded-3 p-2 bg-light mb-2" style="max-height:340px;overflow:auto;"></div>
          <div id="sectionList" class="d-flex flex-column gap-2"></div>
        </div>
      </div>
    </div>

    {{-- ───────── Centre: inspector ───────── --}}
    <div class="col-12 col-xl-5">
      <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4" id="inspectorPane"></div>
      </div>
    </div>

    {{-- ───────── Right: real preview ───────── --}}
    <div class="col-12 col-xl-4">
      <div class="card border-0 shadow-sm rounded-4 position-sticky" style="top:84px;">
        <div class="card-header bg-white border-bottom py-2 px-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <strong class="small text-uppercase"><i class="fas fa-mobile-alt me-1 text-primary"></i> Real preview</strong>
            <span id="pvState" class="badge text-bg-light border small">Live data</span>
          </div>
          <div class="d-flex gap-2">
            <select id="pvPlatform" class="form-select form-select-sm" onchange="refreshPreview(true)" title="Which app to preview (sections can be hidden per platform)">
              <option value="app">Mobile app</option><option value="tablet">Tablet</option><option value="web">Web</option>
            </select>
            <select id="pvLocation" class="form-select form-select-sm" onchange="refreshPreview(true)" title="Preview as a customer standing here (stores and products are filtered by distance)">
              <option value="">Everywhere</option>
              <option value="25.5941,85.1376">Patna</option>
              <option value="17.9910,74.4350">Phaltan</option>
              <option value="28.6139,77.2090">Delhi</option>
            </select>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="refreshPreview(true)" title="Reload live data"><i class="fas fa-sync-alt"></i></button>
          </div>
        </div>
        <div class="card-body p-3 d-flex justify-content-center" style="background:#f1f5f9;">
          <div class="hb-phone">
            <div id="pvHeader"></div>
            <div id="pvBody" class="hb-phone-body"></div>
          </div>
        </div>
        <div class="card-footer bg-white small text-muted py-2 px-3">Rendered from your live catalogue by the same code the app uses. Click any section to edit it.</div>
      </div>
    </div>
  </div>
</div>


{{-- ───────── Hero Canvas Designer (full-screen popup) ───────── --}}
<div id="cvModal" style="display:none;position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.72);">
  <div style="position:absolute;inset:14px;background:#fff;border-radius:18px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 30px 80px rgba(0,0,0,.45);">
    <div class="d-flex align-items-center gap-2 px-3 py-2 border-bottom" style="background:#f8fafc;">
      <strong>🎨 Hero Canvas Designer</strong>
      <span id="cvName" class="small text-muted"></span>
      <span class="ms-auto small text-muted d-none d-lg-inline">Drag to move · blue dot resizes · green dot rotates (Shift = snap 15°)</span>
      <button type="button" class="btn btn-success btn-sm fw-bold" onclick="playHero(true)">▶ Play animation</button>
      <button type="button" class="btn btn-primary btn-sm fw-bold" onclick="closeCanvasDesigner()">Done</button>
    </div>
    <div class="d-flex flex-grow-1" style="min-height:0;">
      <div class="flex-grow-1 d-flex flex-column" style="min-width:0;background:#e2e8f0;">
        <div class="flex-grow-1 d-flex align-items-center justify-content-center p-3" style="min-height:0;overflow:auto;">
          <div id="cvStage" style="width:100%;max-width:860px;"></div>
        </div>
        <div id="cvTimeline" class="px-3 py-2 border-top bg-white" style="max-height:190px;overflow:auto;"></div>
      </div>
      <div id="cvProps" class="p-3 border-start" style="width:400px;max-width:44vw;overflow:auto;background:#fff;"></div>
    </div>
  </div>
</div>

@include('admin.partials._pcd-renderer')

<script>
const SERVICE_SLUG = @json($layout->service_slug);
const SERVICE_INFO = @json($serviceInfo);
const SECTION_LABELS = @json($sectionTypes);
const CARD_DESIGNS = @json($cardDesigns);
const CATEGORIES = @json($categories);
const CUISINES = @json($cuisines);
const BRANDS = @json($brands);
const RESTAURANTS = @json($restaurants ?? []);
const PROMOTIONS = @json($promotions ?? []);
const PROMO_CODES = @json($promoCodes ?? []);
const MENU_ITEMS = @json($menuItems ?? []);
let TEMPLATES = @json($templates);
const ROUTES = {
  save: @json(route('admin.home-layouts.save', $layout)),
  preview: @json(route('admin.home-layouts.preview', $layout)),
  revert: @json(route('admin.home-layouts.revert', $layout)),
  templates: @json(route('admin.home-layouts.templates.store')),
  templateDelete: @json(route('admin.home-layouts.templates.destroy', ['template' => '__ID__'])),
  cards: @json(route('admin.product-cards.index')),
  products: @json(route('admin.product-cards.sample-products')),
  upload: @json(route('admin.home-layouts.upload-media')),
  csrf: @json(csrf_token()),
};
let draft = @json($draft);
</script>

@verbatim
<script>
/* ===================================================================== */
/*  Section catalogue                                                      */
/* ===================================================================== */
const TYPE_META = {
  hero_carousel:     { group: 'Banners',    icon: '🖼️', kind: 'banner' },
  offers_banner:     { group: 'Banners',    icon: '🏷️', kind: 'banner' },
  bento_collage:     { group: 'Banners',    icon: '🧩', kind: 'banner' },
  tile_grid:         { group: 'Banners',    icon: '🔲', kind: 'banner' },
  info_strip:        { group: 'Banners',    icon: '✅', kind: 'info' },
  category_grid:     { group: 'Categories', icon: '🗂️', kind: 'category' },
  cuisine_grid:      { group: 'Categories', icon: '🍛', kind: 'category' },
  explore_aisles:    { group: 'Categories', icon: '🧭', kind: 'category' },
  category_group:    { group: 'Categories', icon: '📚', kind: 'category' },
  subcategories:     { group: 'Categories', icon: '🧩', kind: 'category' },
  brands_row:        { group: 'Brands',     icon: '🏷️', kind: 'brands' },
  brand_hero:        { group: 'Brands',     icon: '🏪', kind: 'brand_hero' },
  product_rail:      { group: 'Products',   icon: '🛒', kind: 'product' },
  product_grid:      { group: 'Products',   icon: '🧱', kind: 'product' },
  product_tabs:      { group: 'Products',   icon: '🗃️', kind: 'product' },
  bestseller_rail:   { group: 'Products',   icon: '🔥', kind: 'product' },
  new_arrivals_rail: { group: 'Products',   icon: '✨', kind: 'product' },
  recommended_rail:  { group: 'Products',   icon: '👍', kind: 'product' },
  frequently_bought: { group: 'Products',   icon: '🔁', kind: 'product' },
  recently_viewed:   { group: 'Products',   icon: '🕘', kind: 'product' },
  nearby_stores:     { group: 'Stores',     icon: '📍', kind: 'store' },
  restaurant_rail:   { group: 'Stores',     icon: '🍽️', kind: 'store' },
  restaurant_grid:   { group: 'Stores',     icon: '🍴', kind: 'store' },
  gift_tiers:        { group: 'Offers',     icon: '🎁', kind: 'gift' },
  deals_hero:            { group: 'Offers', icon: '🎉', kind: 'deals_hero' },
  deals_try_new:         { group: 'Offers', icon: '🔥', kind: 'deals' },
  deals_daily:           { group: 'Offers', icon: '⚡', kind: 'deals' },
  deals_best_for_you:    { group: 'Offers', icon: '⭐', kind: 'deals' },
  deals_offer_tags:      { group: 'Offers', icon: '🏷️', kind: 'deals' },
  deals_all_restaurants: { group: 'Offers', icon: '🍽️', kind: 'deals' },
  hero_cards:        { group: 'Banners',    icon: '🎴', kind: 'hero' },
  hero_canvas:       { group: 'Banners',    icon: '🎨', kind: 'canvas' },
  vehicle_tiers:     { group: 'Ride & parcel', icon: '🚕', kind: 'plain' },
  hourly_rentals:    { group: 'Ride & parcel', icon: '⏱️', kind: 'plain' },
  service_packages:  { group: 'Services',   icon: '🛠️', kind: 'service' },
};
const meta = (t) => TYPE_META[t] || { group: 'Other', icon: '▫️', kind: 'plain' };
const GROUP_ORDER = ['Banners', 'Categories', 'Brands', 'Products', 'Stores', 'Offers', 'Services', 'Ride & parcel', 'Other'];

const PRODUCT_SOURCES = {
  popular: 'Popular (most ordered)', top_rated: 'Top rated', bestseller: 'Best sellers', new: 'New arrivals',
  recommended: 'Recommended', discount: 'Biggest discounts', manual: 'Hand-picked products',
};
const FIXED_SOURCE = { bestseller_rail: 'bestseller', new_arrivals_rail: 'new', recommended_rail: 'recommended' };

function defaultsFor(type) {
  const k = meta(type).kind;
  const base = { limit: 8 };
  if (k === 'banner') return { ...base, limit: 5, carousel_style: 'full_width', auto_scroll: true, speed_ms: 3500, items: [{ id: 'm-' + Math.random().toString(36).slice(2, 7), image: '', title: 'New picture', subtitle: '', pill: '', cta_text: '', redirect_type: 'none', redirect_id: null, link: '', enabled: true }] };
  if (k === 'category') return { ...base, columns: 4, layout: 'grid', show_names: true };
  if (k === 'brands') return { ...base, limit: 10 };
  if (k === 'brand_hero') return { bg_color: '#0F766E', text_color: '#FFFFFF', banner_image: '' };
  if (k === 'product') return { ...base, limit: 10, source: FIXED_SOURCE[type] ? undefined : 'popular', layout: type === 'product_grid' ? 'grid' : 'rail', product_card_design_id: null };
  if (k === 'store') return { ...base, require_menu: true };
  if (k === 'gift') return { header_title: 'GIFT AT', header_badge_text: '₹1', tiers: [
    { id: 'tier-1', min_amount: 499, max_amount: 999, offer_price: 1, theme: 'yellow', product_ids: [] },
    { id: 'tier-2', min_amount: 1000, max_amount: null, offer_price: 1, theme: 'pink', product_ids: [] }] };
  if (k === 'canvas') return { aspect: '16:9', background_color: draft.header.bg || '#0F766E', radius: 18, layers: [
    newLayer('text', { text: 'Festive Sale', x: 8, y: 14, w: 60, h: 22, font_size: 26, anim_in: 'slide_left', anim_in_ms: 700 }),
    newLayer('shape', { x: 8, y: 44, w: 34, h: 12, shape: 'pill', fill: '#FACC15', anim_in: 'zoom', anim_after_prev: true }),
    newLayer('text', { text: 'UP TO 50% OFF', x: 8, y: 44, w: 34, h: 12, font_size: 13, color: '#1F2937', anim_in: 'fade', anim_after_prev: true, anim_loop: 'pulse' })] };
  if (k === 'hero') return { background_image: '', image_aspect: '16:9', background_color: '#C0392B', card_radius: 14, card_bg: '#ffffff', card_border: '#ffffff', card_title_color: '#8A1C1C', pill_bg: '#7A1010', pill_text_color: '#ffffff', cards: [
    { id: 'card-1', image: '', title: 'Card one', pill: '', redirect_type: 'none', redirect_id: null },
    { id: 'card-2', image: '', title: 'Card two', pill: '', redirect_type: 'none', redirect_id: null }] };
  if (k === 'info') return { items: [{ icon: 'bolt', label: '10-15 Min Delivery' }, { icon: 'verified', label: '100% Fresh & Sealed' }, { icon: 'local_offer', label: 'Everyday Low Prices' }] };
  if (k === 'deals_hero') return { title: 'GREAT OFFERS', subtitle: 'Handpicked restaurant deals & coupons', bg_color: '#BFDBFE', bg_color2: '#FFFFFF', accent_color: '#2563EB', banner_image: '' };
  if (k === 'deals') return { mode: 'auto', limit: type === 'deals_all_restaurants' ? 20 : 10, show_view_all: type === 'deals_try_new', promotion_ids: [], promo_code_ids: [], restaurant_ids: [], cuisine_ids: [], category_ids: [], menu_item_ids: [], card_colors: type === 'deals_offer_tags' ? [
    { bg_color: '#DBEAFE', text_color: '#1D4ED8' },
    { bg_color: '#FCE7F3', text_color: '#B91C1C' },
    { bg_color: '#FBCFE8', text_color: '#9D174D' },
    { bg_color: '#FED7AA', text_color: '#7C2D12' },
    { bg_color: '#EDE9FE', text_color: '#5B21B6' },
  ] : [] };
  return base;
}

/* ===================================================================== */
/*  State                                                                  */
/* ===================================================================== */
if (!draft || typeof draft !== 'object') draft = {};
if (!draft.header) draft.header = { bg: SERVICE_INFO.color || '#059669', text_color: '#FFFFFF', eta_label: '10-15 mins' };
if (!Array.isArray(draft.sections)) draft.sections = [];
let curTab = 'all';
let layerSel = 0;
let heroPlay = false;
let cvOpen = false;
let tabStore = {}; // sections of every tab that is not the one being edited
draft.sections.forEach(normSection);
initTabs();

let selectedIdx = draft.sections.length ? 0 : -1;
let dirty = false;
let lastPayload = null;
let previewTimer = null;
let previewSeq = 0;
let dragFrom = null;

const $ = (id) => document.getElementById(id);
const esc = PCD.esc;
const attr = (v) => String(v ?? '').replace(/"/g, '&quot;');

function normSection(s) {
  s.config = s.config && typeof s.config === 'object' ? s.config : {};
  if (s.enabled === undefined) s.enabled = true;
  if (!s.platforms) s.platforms = { app: true, tablet: true, web: true };
  if (!s.id) s.id = 'sec_' + Math.random().toString(36).slice(2, 9);
  if (!s.bg_type) s.bg_type = s.bg_color && s.bg_color.toLowerCase() !== '#ffffff' ? 'color' : 'none';
  if (s.type === 'gift_tiers') {
    // old slabs (threshold / label / reward) become tiers that can carry products
    s.config.tiers = (s.config.tiers || []).map((t, i) => (t.min_amount !== undefined ? t : { id: 'tier-' + (i + 1), min_amount: Number(t.threshold || 0), max_amount: null, offer_price: 1, theme: ['yellow', 'pink', 'green'][i % 3], product_ids: [] }));
    if (s.config.header_title === undefined) s.config.header_title = 'GIFT AT';
    if (s.config.header_badge_text === undefined) s.config.header_badge_text = '₹1';
  }
  if (s.type === 'hero_canvas' && !Array.isArray(s.config.layers)) s.config.layers = [];
  if (s.type === 'hero_cards') { if (!Array.isArray(s.config.cards)) s.config.cards = []; ensureHeroGeometry(s, false); }
}

function touch(refetch) {
  dirty = true;
  $('builderStatus').textContent = 'Unsaved changes';
  refetch ? refreshPreview() : renderPhone();
  if (typeof cvOpen !== 'undefined' && cvOpen) renderCanvasStage();
}
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && typeof cvOpen !== 'undefined' && cvOpen) closeCanvasDesigner(); });
window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); saveLayout(false); } });

/* ===================================================================== */
/*  Header                                                                 */
/* ===================================================================== */
function syncHeader() {
  draft.header = Object.assign({}, draft.header, { bg: $('hdrBg').value, text_color: $('hdrText').value, eta_label: $('hdrEta').value, tab_text_color: $('hdrTabText').value, tab_active_text_color: $('hdrTabActive').value });
  touch(false);
}


/* ===================================================================== */
/*  Category-wise home: one tab per category, each with its own sections    */
/*  and header look (draft.tabs + draft.tab_layouts; "All" lives in         */
/*  draft.sections).                                                        */
/* ===================================================================== */

function allTab() { return { key: 'all', kind: 'all', name: 'All', icon: '', image: '', active: true, header_bg: '', header_font: '', header_image: '' }; }
function initTabs() {
  draft.home_type = draft.home_type === 'category_wise' ? 'category_wise' : 'single';
  if (!Array.isArray(draft.tabs)) draft.tabs = [];
  if (!draft.tab_layouts || typeof draft.tab_layouts !== 'object' || Array.isArray(draft.tab_layouts)) draft.tab_layouts = {};
  Object.entries(draft.tab_layouts).forEach(([k, v]) => { tabStore[k] = (v && Array.isArray(v.sections)) ? v.sections : []; tabStore[k].forEach(normSection); });
  if (draft.home_type === 'category_wise' && !draft.tabs.some((t) => t.kind === 'all')) draft.tabs.unshift(allTab());
}
/** The draft as it is saved / previewed: "All" sections in sections, every other tab in tab_layouts. */
function assembleDraft() {
  const out = Object.assign({}, draft);
  if (draft.home_type !== 'category_wise') { delete out.tab_layouts; delete out.tabs; return out; }
  const store = Object.assign({}, tabStore);
  store[curTab] = draft.sections;
  out.sections = curTab === 'all' ? draft.sections : (store.all || []);
  out.tab_layouts = {};
  draft.tabs.filter((t) => t.kind !== 'all').forEach((t) => { out.tab_layouts[t.key] = { sections: store[t.key] || [] }; });
  return out;
}
function tabLabel(t) {
  if (t.name) return t.name;
  if (t.kind === 'category') { const c = (SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES).find((x) => String(x.id) === String(t.category_id)); return c ? c.name : 'Category'; }
  return t.kind === 'all' ? 'All' : 'Tab';
}
function curTabObj() { return draft.tabs.find((t) => t.key === curTab) || null; }
function effHeader() {
  const h = Object.assign({}, draft.header);
  const t = draft.home_type === 'category_wise' ? curTabObj() : null;
  if (t) { if (t.header_bg) h.bg = t.header_bg; if (t.header_font) h.text_color = t.header_font; if (t.header_image) h.image = t.header_image; }
  return h;
}
function switchTab(key) {
  if (key === curTab) return;
  tabStore[curTab] = draft.sections;
  draft.sections = tabStore[key] || (tabStore[key] = []);
  curTab = key;
  selectedIdx = draft.sections.length ? 0 : -1;
  renderAll(true);
}
function setHomeType(v) {
  if (v === 'single') { if (curTab !== 'all') switchTab('all'); draft.home_type = 'single'; }
  else { draft.home_type = 'category_wise'; if (!draft.tabs.some((t) => t.kind === 'all')) draft.tabs.unshift(allTab()); }
  touch(true); renderAll(true);
}
function addCategoryTab(id) {
  if (!id || draft.tabs.some((t) => t.key === String(id))) return;
  draft.tabs.push({ key: String(id), kind: 'category', category_id: Number(id), name: '', icon: '', image: '', active: true, header_bg: '', header_font: '', header_image: '' });
  touch(true); renderTabs();
}
function addAllCategoryTabs() {
  (SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES).forEach((c) => { if (!draft.tabs.some((t) => t.key === String(c.id))) draft.tabs.push({ key: String(c.id), kind: 'category', category_id: Number(c.id), name: '', icon: '', image: '', active: true, header_bg: '', header_font: '', header_image: '' }); });
  touch(true); renderTabs();
}
function addCustomTab() {
  const key = 'custom-' + Math.random().toString(36).slice(2, 7);
  draft.tabs.push({ key, kind: 'custom', name: 'New tab', icon: '', image: '', active: true, header_bg: '', header_font: '', header_image: '' });
  touch(true); switchTab(key); renderTabs();
}
function removeTab(key) {
  if (key === 'all' || !confirm('Remove this tab and its sections?')) return;
  if (curTab === key) switchTab('all');
  draft.tabs = draft.tabs.filter((t) => t.key !== key);
  delete tabStore[key];
  touch(true); renderTabs();
}
function moveTab(key, d) {
  const i = draft.tabs.findIndex((t) => t.key === key), n = i + d;
  if (i < 0 || n < 0 || n >= draft.tabs.length) return;
  [draft.tabs[i], draft.tabs[n]] = [draft.tabs[n], draft.tabs[i]];
  touch(true); renderTabs();
}
function setTab(key, field, val, refetch) {
  const t = draft.tabs.find((x) => x.key === key);
  if (!t) return;
  t[field] = val;
  touch(!!refetch);
  if (field === 'name' || field === 'active') renderTabs();
}
async function uploadTabImg(input, key, field) {
  const f = input.files && input.files[0];
  if (!f) return;
  const fd = new FormData();
  fd.append('image', f); fd.append('_token', ROUTES.csrf);
  try {
    const res = await fetch(ROUTES.upload, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
    const j = await res.json();
    if (!res.ok || !j.url) throw new Error(j.message || 'Upload failed');
    setTab(key, field, j.url, true); renderTabs();
  } catch (e) { flash(e.message || 'Upload failed', 'danger'); }
}
function copyAllInto(key) {
  const src = curTab === 'all' ? draft.sections : (tabStore.all || []);
  const copy = JSON.parse(JSON.stringify(src)).map((x) => Object.assign(x, { id: 'sec_' + Math.random().toString(36).slice(2, 9) }));
  if (curTab === key) draft.sections = copy; else tabStore[key] = copy;
  touch(true); renderAll(true);
}
function renderTabs() {
  const box = $('tabsCard');
  if (!box) return;
  const cw = draft.home_type === 'category_wise';
  $('secTabName').textContent = cw ? '· ' + tabLabel(curTabObj() || allTab()) : '';
  let html = `<div class="btn-group w-100 mb-2" role="group">
    <button type="button" class="btn btn-sm ${cw ? 'btn-outline-secondary' : 'btn-primary'}" onclick="setHomeType('single')">One home</button>
    <button type="button" class="btn btn-sm ${cw ? 'btn-primary' : 'btn-outline-secondary'}" onclick="setHomeType('category_wise')">Category-wise tabs</button></div>
    <div class="small text-muted mb-2">${cw ? 'Each tab in the app header opens its own home. Pick a tab to edit its sections and header look.' : 'One home for everyone. Switch on tabs to give every category its own home screen.'}</div>`;
  if (cw) {
    const pool = SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES;
    html += `<div class="d-flex flex-wrap gap-1 mb-2">${draft.tabs.map((t) => `<button type="button" class="btn btn-sm ${t.key === curTab ? 'btn-primary' : 'btn-outline-secondary'} ${t.active === false ? 'opacity-50' : ''}" onclick="switchTab('${t.key}');renderTabs()">${esc(tabLabel(t))}</button>`).join('')}</div>`;
    const t = curTabObj();
    if (t) {
      const idx = draft.tabs.indexOf(t);
      html += `<div class="border rounded-3 p-2 mb-2"><div class="d-flex align-items-center gap-2 mb-2">
        <div class="form-check form-switch mb-0 flex-grow-1"><input type="checkbox" class="form-check-input" ${t.active === false ? '' : 'checked'} onchange="setTab('${t.key}','active',this.checked,true)"><label class="form-check-label small fw-semibold">Show this tab</label></div>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" ${idx === 0 ? 'disabled' : ''} onclick="moveTab('${t.key}',-1)">←</button>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" ${idx === draft.tabs.length - 1 ? 'disabled' : ''} onclick="moveTab('${t.key}',1)">→</button>
        ${t.kind === 'all' ? '' : `<button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="removeTab('${t.key}')">Remove</button>`}</div>
        <label class="hb-lbl">Tab name ${t.kind === 'category' ? '(blank = category name)' : ''}</label>
        <input class="form-control form-control-sm mb-2" maxlength="30" value="${attr(t.name || '')}" oninput="setTab('${t.key}','name',this.value,false)">
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="hb-lbl">Header colour</label><div class="d-flex gap-1"><input type="color" class="form-control form-control-color" style="width:44px;" value="${attr(t.header_bg || draft.header.bg || '#059669')}" oninput="setTab('${t.key}','header_bg',this.value,false)"><button type="button" class="btn btn-outline-secondary btn-sm" onclick="setTab('${t.key}','header_bg','',false);renderTabs()">✕</button></div></div>
          <div class="col-6"><label class="hb-lbl">Header text</label><div class="d-flex gap-1"><input type="color" class="form-control form-control-color" style="width:44px;" value="${attr(t.header_font || draft.header.text_color || '#ffffff')}" oninput="setTab('${t.key}','header_font',this.value,false)"><button type="button" class="btn btn-outline-secondary btn-sm" onclick="setTab('${t.key}','header_font','',false);renderTabs()">✕</button></div></div>
        </div>
        <label class="hb-lbl">Header picture (optional)</label>
        <div class="d-flex gap-2 align-items-center mb-2">${t.header_image ? `<img src="${attr(t.header_image)}" style="width:40px;height:30px;object-fit:cover;border-radius:6px;">` : ''}<label class="btn btn-outline-secondary btn-sm mb-0">Upload<input type="file" accept="image/*" hidden onchange="uploadTabImg(this,'${t.key}','header_image')"></label>${t.header_image ? `<button type="button" class="btn btn-outline-secondary btn-sm" onclick="setTab('${t.key}','header_image','',true);renderTabs()">Clear</button>` : ''}</div>
        ${(t.kind !== 'all' && !(t.key === curTab ? draft.sections : (tabStore[t.key] || [])).length) ? `<button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="copyAllInto('${t.key}')">Start from a copy of the All tab</button>` : ''}
      </div>`;
    }
    html += `<div class="d-flex gap-1 mb-1"><select id="tabPick" class="form-select form-select-sm"><option value="">Add a ${SERVICE_SLUG === 'food' ? 'cuisine' : 'category'} tab…</option>${pool.filter((c) => !draft.tabs.some((x) => x.key === String(c.id))).map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('')}</select><button type="button" class="btn btn-sm btn-outline-primary" onclick="addCategoryTab($('tabPick').value)">Add</button></div>
      <div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-outline-secondary flex-grow-1" onclick="addAllCategoryTabs()">Add all</button><button type="button" class="btn btn-sm btn-outline-secondary flex-grow-1" onclick="addCustomTab()">+ Custom tab</button></div>`;
  }
  box.innerHTML = html;
}

/* ===================================================================== */
/*  Section list                                                           */
/* ===================================================================== */
function toggleAddMenu() {
  const box = $('addMenu');
  if (!box.classList.contains('d-none')) { box.classList.add('d-none'); return; }
  const groups = {};
  Object.entries(SECTION_LABELS).forEach(([type, label]) => { (groups[meta(type).group] = groups[meta(type).group] || []).push([type, label]); });
  let html = '';
  GROUP_ORDER.filter((g) => groups[g]).forEach((g) => {
    html += `<p class="small fw-bold text-uppercase text-muted mb-1 mt-2" style="font-size:.68rem;">${g}</p>`;
    html += groups[g].map(([t, l]) => `<button type="button" class="btn btn-sm btn-white text-start border small fw-semibold w-100 mb-1" onclick="addSection('${t}')">${meta(t).icon} ${esc(l)}</button>`).join('');
  });
  if (TEMPLATES.length) {
    html += `<p class="small fw-bold text-uppercase text-muted mb-1 mt-3" style="font-size:.68rem;">Saved templates</p>`;
    html += TEMPLATES.map((t) => `<div class="d-flex gap-1 mb-1"><button type="button" class="btn btn-sm btn-white text-start border small fw-semibold flex-grow-1" onclick="addTemplate(${t.id})">📌 ${esc(t.name)}</button><button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete template" onclick="deleteTemplate(${t.id})">×</button></div>`).join('');
  }
  box.innerHTML = html;
  box.classList.remove('d-none');
}

function insertSection(sec, at) {
  normSection(sec);
  const i = at == null ? draft.sections.length : at;
  draft.sections.splice(i, 0, sec);
  selectedIdx = i;
  $('addMenu').classList.add('d-none');
  touch(true);
  renderAll();
}

function addSection(type) {
  insertSection({
    id: 'sec_' + Date.now().toString(36), type, title: SECTION_LABELS[type] ? SECTION_LABELS[type].replace(/\s*\(.*\)\s*$/, '') : type,
    subtitle: '', badge: '', enabled: true, margin_top: 0, margin_bottom: 0, margin_h: 0, padding_v: 0, padding_h: 0, radius: 0,
    bg_type: type === 'bento_collage' ? 'color' : 'none', bg_color: type === 'bento_collage' ? (draft.header.bg || '#059669') : '', bg_color2: '', bg_gradient: 'vertical', bg_image: '', bg_fit: 'cover', bg_overlay: '#000000', bg_overlay_opacity: 0,
    text_color: '', view_all: true,
    platforms: { app: true, tablet: true, web: true }, starts_at: null, ends_at: null, config: defaultsFor(type),
  });
  if (type === 'hero_canvas') { layerSel = 0; setTimeout(openCanvasDesigner, 60); }
}

function addTemplate(id) {
  const t = TEMPLATES.find((x) => x.id === id);
  if (!t) return;
  const sec = JSON.parse(JSON.stringify(t.section));
  sec.id = 'sec_' + Date.now().toString(36);
  insertSection(sec);
}

async function deleteTemplate(id) {
  if (!confirm('Delete this saved template?')) return;
  await fetch(ROUTES.templateDelete.replace('__ID__', id), { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': ROUTES.csrf } });
  TEMPLATES = TEMPLATES.filter((t) => t.id !== id);
  $('addMenu').classList.add('d-none');
  toggleAddMenu();
}

async function saveAsTemplate(idx) {
  const s = draft.sections[idx];
  const name = prompt('Template name', s.title || SECTION_LABELS[s.type] || s.type);
  if (!name) return;
  const res = await fetch(ROUTES.templates, {
    method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': ROUTES.csrf },
    body: JSON.stringify({ name, service_slug: SERVICE_SLUG, section: s }),
  });
  const json = await res.json();
  if (json.template) { TEMPLATES.push(json.template); flash('Template saved.', 'success'); }
}

function selectSection(idx) { selectedIdx = idx; renderAll(false); }

function moveSection(idx, dir) {
  const n = idx + dir;
  if (n < 0 || n >= draft.sections.length) return;
  [draft.sections[idx], draft.sections[n]] = [draft.sections[n], draft.sections[idx]];
  if (selectedIdx === idx) selectedIdx = n; else if (selectedIdx === n) selectedIdx = idx;
  touch(false); renderAll(false);
}

function duplicateSection(idx) {
  const copy = JSON.parse(JSON.stringify(draft.sections[idx]));
  copy.id = 'sec_' + Date.now().toString(36);
  copy.title = (copy.title || '') + ' (copy)';
  insertSection(copy, idx + 1);
}

function removeSection(idx) {
  if (!confirm('Delete this section?')) return;
  draft.sections.splice(idx, 1);
  selectedIdx = Math.min(selectedIdx, draft.sections.length - 1);
  touch(true); renderAll();
}

function toggleEnabled(idx, ev) {
  ev && ev.stopPropagation();
  draft.sections[idx].enabled = draft.sections[idx].enabled === false;
  touch(true); renderAll();
}

function renderSectionList() {
  $('secCount').textContent = draft.sections.length;
  if (!draft.sections.length) {
    $('sectionList').innerHTML = '<div class="text-muted small text-center py-3">No sections yet. Click + Add above.</div>';
    return;
  }
  $('sectionList').innerHTML = draft.sections.map((s, i) => {
    const scheduled = s.starts_at || s.ends_at;
    const platformsOff = s.platforms && Object.values(s.platforms).some((v) => v === false);
    return `
    <div class="hb-section-row border rounded-3 p-2 d-flex align-items-center gap-2 ${i === selectedIdx ? 'border-primary bg-primary bg-opacity-10' : 'bg-white'}"
         draggable="true" data-i="${i}" onclick="selectSection(${i})"
         ondragstart="dragFrom=${i};this.classList.add('dragging')" ondragend="this.classList.remove('dragging');document.querySelectorAll('.drop-target').forEach(e=>e.classList.remove('drop-target'))"
         ondragover="event.preventDefault();this.classList.add('drop-target')" ondragleave="this.classList.remove('drop-target')"
         ondrop="event.preventDefault();dropOn(${i})">
      <span class="text-muted" title="Drag to reorder" style="cursor:grab;">⠿</span>
      <span style="font-size:15px;">${meta(s.type).icon}</span>
      <div class="flex-grow-1 overflow-hidden">
        <div class="small fw-bold text-truncate ${s.enabled === false ? 'text-decoration-line-through text-muted' : ''}">${esc(s.title || SECTION_LABELS[s.type] || s.type)}</div>
        <div class="text-muted text-truncate" style="font-size:10.5px;">${esc((SECTION_LABELS[s.type] || s.type).replace(/\s*\(.*\)\s*$/, ''))}${scheduled ? ' · 🕒' : ''}${platformsOff ? ' · 📵' : ''}</div>
      </div>
      <div class="btn-group btn-group-sm" onclick="event.stopPropagation()">
        <button type="button" class="btn btn-outline-secondary py-0 px-1" title="${s.enabled === false ? 'Show' : 'Hide'}" onclick="toggleEnabled(${i},event)">${s.enabled === false ? '🙈' : '👁'}</button>
        <button type="button" class="btn btn-outline-secondary py-0 px-1" onclick="moveSection(${i},-1)">↑</button>
        <button type="button" class="btn btn-outline-secondary py-0 px-1" onclick="moveSection(${i},1)">↓</button>
      </div>
    </div>`;
  }).join('');
}

function dropOn(to) {
  if (dragFrom == null || dragFrom === to) return;
  const [m] = draft.sections.splice(dragFrom, 1);
  draft.sections.splice(to, 0, m);
  selectedIdx = to; dragFrom = null;
  touch(false); renderAll(false);
}

/* ===================================================================== */
/*  Inspector                                                              */
/* ===================================================================== */
function setPath(obj, path, value) {
  const keys = path.split('.');
  let o = obj;
  keys.slice(0, -1).forEach((k) => { if (typeof o[k] !== 'object' || o[k] === null) o[k] = {}; o = o[k]; });
  o[keys[keys.length - 1]] = value;
}
function getPath(obj, path) { return path.split('.').reduce((o, k) => (o == null ? o : o[k]), obj); }

/** Generic input bound to the selected section by dotted path. mode: 'fetch' reloads real data, 'render' only redraws. */
function field(label, path, type, opts) {
  opts = opts || {};
  const s = draft.sections[selectedIdx];
  const v = getPath(s, path);
  const mode = opts.mode || 'render';
  const cls = opts.col || 'col-6';
  const on = `onfieldchange(this,'${path}','${type}','${mode}',${opts.rerender ? 'true' : 'false'})`;
  let input = '';
  if (type === 'select') {
    input = `<select class="form-select form-select-sm" onchange="${on}">${opts.options.map(([val, txt]) => `<option value="${attr(val)}" ${String(v ?? opts.empty ?? '') === String(val) ? 'selected' : ''}>${esc(txt)}</option>`).join('')}</select>`;
  } else if (type === 'check') {
    return `<div class="${cls} d-flex align-items-end pb-1"><div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" ${v === undefined ? (opts.def ? 'checked' : '') : (v !== false && v ? 'checked' : '')} onchange="${on}"><label class="form-check-label small fw-semibold">${esc(label)}</label></div></div>`;
  } else if (type === 'color') {
    input = `<div class="d-flex gap-1"><input type="color" class="form-control form-control-color" style="width:44px;" value="${attr(v || opts.def || '#ffffff')}" oninput="${on}"><button type="button" class="btn btn-outline-secondary btn-sm" title="Clear" onclick="clearField('${path}')">✕</button></div>`;
  } else if (type === 'number') {
    input = `<input type="number" class="form-control form-control-sm" min="${opts.min ?? 0}" max="${opts.max ?? 999}" step="${opts.step ?? 1}" value="${attr(v ?? opts.def ?? '')}" oninput="${on}">`;
  } else if (type === 'datetime') {
    input = `<input type="datetime-local" class="form-control form-control-sm" value="${attr(v || '')}" onchange="${on}">`;
  } else {
    input = `<input class="form-control form-control-sm" maxlength="${opts.max ?? 160}" placeholder="${attr(opts.ph || '')}" value="${attr(v ?? '')}" oninput="${on}">`;
  }
  return `<div class="${cls}"><label class="hb-lbl">${esc(label)}</label>${input}${opts.hint ? `<div class="form-text" style="font-size:.7rem;">${esc(opts.hint)}</div>` : ''}</div>`;
}

function onfieldchange(el, path, type, mode, rerender) {
  const s = draft.sections[selectedIdx];
  let v;
  if (type === 'check') v = el.checked;
  else if (type === 'number') v = el.value === '' ? null : Number(el.value);
  else if (type === 'datetime') v = el.value || null;
  else if (type === 'select') v = el.value === '' ? null : (/^\d+$/.test(el.value) && (path.endsWith('_id') || path === 'config.columns' || path === 'config.per_row') ? Number(el.value) : el.value);
  else v = el.value;
  setPath(s, path, v);
  touch(mode === 'fetch');
  if (path === 'title' || path === 'enabled') renderSectionList();
  if (rerender) renderInspector();
}
function clearField(path) { setPath(draft.sections[selectedIdx], path, ''); touch(false); renderInspector(); }

function cardSelect(path) {
  const s = draft.sections[selectedIdx];
  const cur = getPath(s, path);
  const design = CARD_DESIGNS.find((d) => String(d.id) === String(cur)) || CARD_DESIGNS.find((d) => d.is_default) || CARD_DESIGNS[0];
  const thumb = design ? `<div class="mt-2 d-flex justify-content-center" style="transform:scale(.78);transform-origin:top center;height:230px;">${PCD.card(design.config, PCD.SAMPLE[0], { width: 150 })}</div>` : '';
  return `
    <div class="col-12">
      <label class="hb-lbl d-flex justify-content-between"><span>Product card design (from the Product Card Builder)</span><a href="${ROUTES.cards}" target="_blank" class="text-decoration-none">Open builder ↗</a></label>
      <select class="form-select form-select-sm" onchange="onfieldchange(this,'${path}','select','fetch',true)">
        <option value="">Default storefront card${CARD_DESIGNS.find((d) => d.is_default) ? ' (' + esc(CARD_DESIGNS.find((d) => d.is_default).name) + ')' : ''}</option>
        ${CARD_DESIGNS.map((d) => `<option value="${d.id}" ${String(cur) === String(d.id) ? 'selected' : ''}>${esc(d.name)}${d.is_default ? ' — default' : ''}</option>`).join('')}
      </select>
      ${thumb}
    </div>`;
}

function canvasEditorHtml() {
  const s = draft.sections[selectedIdx];
  const c = s.config;
  let html = '';
    const layers = c.layers || [];
    if (layerSel >= layers.length) layerSel = Math.max(0, layers.length - 1);
    const L = layers[layerSel];
    const P = 'config.layers.' + layerSel + '.';
    const sel = (key, opts) => field(opts.label, P + key, 'select', Object.assign({ col: 'col-6', mode: 'render' }, opts));
    html += `<div class="row g-2 mb-2">
      ${field('Canvas shape', 'config.aspect', 'select', { col: 'col-md-4', options: [['16:9', 'Wide 16:9'], ['21:9', 'Ultra wide 21:9'], ['4:3', '4:3'], ['1:1', 'Square'], ['3:4', 'Portrait 3:4']], empty: '16:9' })}
      ${field('Canvas colour', 'config.background_color', 'color', { col: 'col-6 col-md-4', def: '#0F766E' })}
      ${field('Corners', 'config.radius', 'number', { col: 'col-6 col-md-4', max: 60, def: 18 })}
    </div>
    <div class="d-flex flex-wrap gap-1 mb-2 align-items-center"><span class="hb-lbl mb-0 me-1">Add layer</span>
      ${[['image', '🖼️ Picture / GIF'], ['lottie', '✨ Lottie'], ['text', '🔤 Text'], ['shape', '⬛ Shape'], ['card', '🏷️ Card']].map(([t, n]) => `<button type="button" class="btn btn-sm btn-outline-primary" onclick="addLayer('${t}')">${n}</button>`).join('')}
      <button type="button" class="btn btn-sm btn-success ms-auto" onclick="playHero()">▶ Play animation</button></div>
    <div class="small text-muted mb-2">Drag a layer on the canvas to move it; the blue dot resizes it. Later layers sit on top.</div>
    <div class="d-flex flex-column gap-1 mb-3">${layers.map((l, i) => `<div class="d-flex align-items-center gap-1 border rounded-2 px-2 py-1 ${i === layerSel ? 'border-primary bg-primary-subtle' : ''}" style="cursor:pointer;" onclick="selectLayer(${i})">
        <span style="width:22px;text-align:center;">${{ image: '🖼️', lottie: '✨', text: '🔤', shape: '⬛', card: '🏷️' }[l.type] || '▫️'}</span>
        <span class="small fw-semibold flex-grow-1 text-truncate ${l.visible === false ? 'text-decoration-line-through opacity-50' : ''}">${esc(l.name || l.text || l.title || l.type)}</span>
        ${l.anim_in && l.anim_in !== 'none' || l.anim_loop && l.anim_loop !== 'none' ? '<span title="Animated" class="small">🎬</span>' : ''}
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" onclick="event.stopPropagation();setLayer(${i},'visible',${l.visible === false});renderInspector()">${l.visible === false ? '🙈' : '👁'}</button>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" ${i === layers.length - 1 ? 'disabled' : ''} title="Bring forward" onclick="event.stopPropagation();moveLayer(${i},1)">↑</button>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" ${i === 0 ? 'disabled' : ''} title="Send backward" onclick="event.stopPropagation();moveLayer(${i},-1)">↓</button></div>`).reverse().join('') || '<div class="alert alert-light border small py-2">No layers yet — add one above.</div>'}</div>
    ${L ? `<div class="border rounded-3 p-2"><div class="d-flex align-items-center mb-2"><strong class="small flex-grow-1">${esc(L.type.toUpperCase())} layer</strong>
        <button type="button" class="btn btn-sm btn-outline-secondary me-1" onclick="duplicateLayer(${layerSel})">Duplicate</button>
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeLayer(${layerSel})">Delete</button></div>
      <div class="row g-2">
        ${field('Name (for your reference)', P + 'name', 'text', { col: 'col-12', max: 30 })}
        ${(L.type === 'image' || L.type === 'lottie' || L.type === 'card') ? imgField(L.type === 'lottie' ? 'Lottie animation file (.json)' : (L.type === 'card' ? 'Card picture' : 'Picture, GIF or animated WebP'), P + 'media', 'col-12') : ''}
        ${(L.type === 'image' || L.type === 'lottie') ? sel('fit', { label: 'Fit', empty: 'contain', options: [['contain', 'Whole picture'], ['cover', 'Fill (crop)'], ['fill', 'Stretch']] }) : ''}
        ${L.type === 'text' ? `<div class="col-12"><label class="hb-lbl">Pre-made styles</label><div class="d-flex flex-wrap gap-1">${TEXT_PRESETS.map((t, k) => `<button type="button" class="btn btn-sm border" style="background:#334155;min-width:76px;padding:3px 8px;font-size:12px;" onclick="applyTextPreset(${layerSel},${k})"><span style="display:inline-block;${t.css}">${esc(t.name)}</span></button>`).join('')}</div></div>
          ${field('Text', P + 'text', 'text', { col: 'col-12', max: 160 })}
          ${field('Size', P + 'font_size', 'number', { col: 'col-3', min: 8, max: 80, def: 18 })}
          ${sel('font_weight', { label: 'Weight', col: 'col-3', empty: '800', options: [[500, 'Regular'], [700, 'Bold'], [800, 'Extra bold'], [900, 'Black']] })}
          ${field('Colour', P + 'color', 'color', { col: 'col-3', def: '#ffffff' })}
          ${sel('align', { label: 'Align', col: 'col-3', empty: 'center', options: [['left', 'Left'], ['center', 'Centre'], ['right', 'Right']] })}
          <div class="col-12"><div class="hb-lbl mt-1">Fine-tune the style</div></div>
          ${field('Letter spacing', P + 'letter_spacing', 'number', { col: 'col-4', min: -2, max: 20, step: 0.5, def: 0 })}
          ${field('CAPITALS', P + 'uppercase', 'check', { col: 'col-4' })}
          ${field('Italic', P + 'italic', 'check', { col: 'col-4' })}
          ${field('Outline colour', P + 'stroke_color', 'color', { col: 'col-6', def: '#111827' })}
          ${field('Outline width', P + 'stroke_width', 'number', { col: 'col-6', min: 0, max: 12, step: 0.5, def: 0 })}
          ${field('Shadow colour', P + 'shadow_color', 'color', { col: 'col-4', def: '#000000' })}
          ${field('Shadow blur', P + 'shadow_blur', 'number', { col: 'col-4', min: 0, max: 40, def: 0 })}
          ${field('Shadow x', P + 'shadow_x', 'number', { col: 'col-2', min: -30, max: 30, def: 0 })}${field('y', P + 'shadow_y', 'number', { col: 'col-2', min: -30, max: 30, def: 0 })}
          ${field('Glow colour', P + 'glow_color', 'color', { col: 'col-6', def: '#22D3EE' })}
          ${field('Glow size', P + 'glow_blur', 'number', { col: 'col-6', min: 0, max: 40, def: 0 })}
          ${field('Gradient from', P + 'grad_from', 'color', { col: 'col-6', def: '#FDE68A' })}
          ${field('Gradient to', P + 'grad_to', 'color', { col: 'col-6', def: '#EF4444' })}
          ${field('Highlight box', P + 'text_bg', 'color', { col: 'col-6', def: '#FACC15' })}
          ${field('Box corners', P + 'text_bg_radius', 'number', { col: 'col-6', min: 0, max: 60, def: 0 })}` : ''}
        <div class="col-12"><div class="hb-lbl mt-1">Effects (any layer)</div></div>
        ${field('Drop shadow colour', P + 'fx_shadow_color', 'color', { col: 'col-4', def: '#000000' })}
        ${field('Shadow blur', P + 'fx_shadow_blur', 'number', { col: 'col-4', min: 0, max: 40, def: 0 })}
        ${field('Shadow x', P + 'fx_shadow_x', 'number', { col: 'col-2', min: -40, max: 40, def: 0 })}${field('y', P + 'fx_shadow_y', 'number', { col: 'col-2', min: -40, max: 40, def: 0 })}
        ${field('Glow colour', P + 'fx_glow_color', 'color', { col: 'col-6', def: '#FFFFFF' })}
        ${field('Glow size', P + 'fx_glow_blur', 'number', { col: 'col-3', min: 0, max: 40, def: 0 })}
        ${field('Blur', P + 'fx_blur', 'number', { col: 'col-3', min: 0, max: 20, def: 0 })}
        ${L.type === 'shape' ? `${sel('shape', { label: 'Shape', empty: 'rect', options: [['rect', 'Rounded box'], ['pill', 'Pill'], ['circle', 'Circle']] })}
          ${field('Fill', P + 'fill', 'color', { col: 'col-3', def: '#ffffff' })}
          ${field('Corners', P + 'radius', 'number', { col: 'col-3', max: 80, def: 12 })}
          ${field('Border colour', P + 'border_color', 'color', { col: 'col-6', def: '#ffffff' })}
          ${field('Border width', P + 'border_width', 'number', { col: 'col-6', max: 12, def: 0 })}` : ''}
        ${L.type === 'card' ? `${field('Card title', P + 'title', 'text', { col: 'col-6', max: 40 })}
          ${field('Label on band', P + 'pill', 'text', { col: 'col-6', max: 24 })}
          ${field('Card colour', P + 'fill', 'color', { col: 'col-3', def: '#ffffff' })}
          ${field('Title colour', P + 'color', 'color', { col: 'col-3', def: '#8A1C1C' })}
          ${field('Band colour', P + 'border_color', 'color', { col: 'col-3', def: '#7A1010' })}
          ${field('Corners', P + 'radius', 'number', { col: 'col-3', max: 40, def: 14 })}` : ''}
        <div class="col-12"><div class="hb-lbl mt-1">Position &amp; size (% of the canvas)</div></div>
        ${field('X', P + 'x', 'number', { col: 'col-3', min: -50, max: 150, step: 0.5 })}
        ${field('Y', P + 'y', 'number', { col: 'col-3', min: -50, max: 150, step: 0.5 })}
        ${field('Width', P + 'w', 'number', { col: 'col-3', min: 2, max: 200, step: 0.5 })}
        ${field('Height', P + 'h', 'number', { col: 'col-3', min: 2, max: 200, step: 0.5 })}
        ${field('Rotate °', P + 'rotation', 'number', { col: 'col-6', min: -360, max: 360, def: 0 })}
        ${field('Opacity %', P + 'opacity', 'number', { col: 'col-6', min: 0, max: 100, def: 100 })}
        <div class="col-12"><div class="hb-lbl mt-1">Animation</div></div>
        ${sel('anim_in', { label: 'Comes in', empty: 'none', options: ANIM_IN_OPTIONS })}
        ${sel('anim_loop', { label: 'Keeps playing', empty: 'none', options: ANIM_LOOP_OPTIONS })}
        ${field('Entrance (ms)', P + 'anim_in_ms', 'number', { col: 'col-3', min: 100, max: 5000, step: 50, def: 600 })}
        ${field('Delay (ms)', P + 'anim_delay_ms', 'number', { col: 'col-3', min: 0, max: 10000, step: 50, def: 0 })}
        ${field('Loop speed (ms)', P + 'anim_loop_ms', 'number', { col: 'col-3', min: 400, max: 10000, step: 100, def: 2200 })}
        ${sel('easing', { label: 'Easing', col: 'col-3', empty: 'smooth', options: [['smooth', 'Smooth'], ['bounce', 'Bouncy'], ['linear', 'Linear']] })}
        ${field('Start right after the previous layer', P + 'anim_after_prev', 'check', { col: 'col-12' })}
        <div class="col-12"><div class="hb-lbl mt-1">When tapped</div></div>
        ${sel('redirect_type', { label: 'Open', rerender: true, mode: 'fetch', empty: 'none', options: [['none', 'Nothing'], ['category', SERVICE_SLUG === 'food' ? 'A cuisine' : 'A category'], ['product', 'A product'], ['store', 'A store'], ['link', 'A web link']] })}
        ${L.redirect_type === 'category' ? field('Which', P + 'redirect_id', 'select', { col: 'col-6', empty: '', mode: 'fetch', options: [['', 'Choose…'], ...(SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES).map((x) => [x.id, x.name])] })
          : L.redirect_type === 'store' ? field('Store ID', P + 'redirect_id', 'number', { col: 'col-6', max: 999999, mode: 'fetch' })
          : L.redirect_type === 'link' ? field('Web address', P + 'link', 'text', { col: 'col-6', max: 300, ph: 'https://…', mode: 'fetch' })
          : L.redirect_type === 'product' ? `<div class="col-6"><label class="hb-lbl">Product ${L.redirect_id ? '#' + L.redirect_id + ' ' + esc(L.redirect_label || '') : ''}</label>${pickerBox('pickLayerProduct(' + layerSel + ',', 'Search product…')}</div>` : ''}
      </div></div>` : ''}`;
  return html;
}

function renderInspector() {
  const pane = $('inspectorPane');
  const s = draft.sections[selectedIdx];
  if (!s) { pane.innerHTML = '<div class="text-center text-muted py-5 small">Select a section on the left, or click one in the preview, to edit it.</div>'; return; }
  const m = meta(s.type);
  const c = s.config;
  const ST = (x) => x; // readability
  let html = `
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      <h6 class="fw-bold mb-0 flex-grow-1">${m.icon} ${esc((SECTION_LABELS[s.type] || s.type).replace(/\s*\(.*\)\s*$/, ''))}</h6>
      <div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" id="insEnabled" ${s.enabled !== false ? 'checked' : ''} onchange="draft.sections[${selectedIdx}].enabled=this.checked;touch(true);renderAll()"><label class="form-check-label small fw-semibold" for="insEnabled">Showing</label></div>
      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="duplicateSection(${selectedIdx})">Duplicate</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="saveAsTemplate(${selectedIdx})">Save as template</button>
      <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeSection(${selectedIdx})">Delete</button>
    </div>

    <div class="row g-2 mb-2">
      ${field('Heading', 'title', 'text', { col: 'col-md-6' })}
      ${field('Small line under it', 'subtitle', 'text', { col: 'col-md-6' })}
      ${field('Badge pill (e.g. HOT)', 'badge', 'text', { col: 'col-md-4', max: 14 })}
      ${field('Show "See all" link', 'view_all', 'check', { col: 'col-12 col-md-8', def: true })}
    </div>

    <h6 class="text-uppercase small fw-bold text-muted mb-2">Section look</h6>
    <div class="row g-2 mb-2">
      ${field('Background', 'bg_type', 'select', { col: 'col-md-4', rerender: true, empty: 'none', options: [['none', 'None (transparent)'], ['color', 'Solid colour'], ['gradient', 'Gradient'], ['image', 'Picture']] })}
      ${(s.bg_type === 'color' || s.bg_type === 'gradient' || s.bg_type === 'image') ? field(s.bg_type === 'image' ? 'Behind the picture' : (s.bg_type === 'gradient' ? 'From colour' : 'Colour'), 'bg_color', 'color', { col: 'col-6 col-md-4', def: '#ffffff' }) : ''}
      ${s.bg_type === 'gradient' ? field('To colour', 'bg_color2', 'color', { col: 'col-6 col-md-4', def: '#ffffff' }) : ''}
      ${s.bg_type === 'gradient' ? field('Direction', 'bg_gradient', 'select', { col: 'col-md-4', empty: 'vertical', options: [['vertical', 'Top to bottom'], ['horizontal', 'Left to right'], ['diagonal', 'Diagonal']] }) : ''}
      ${s.bg_type === 'image' ? imgField('Background picture', 'bg_image', 'col-12') : ''}
      ${s.bg_type === 'image' ? field('Picture fit', 'bg_fit', 'select', { col: 'col-md-4', empty: 'cover', options: [['cover', 'Fill (crop to fit)'], ['contain', 'Whole picture'], ['fill', 'Stretch'], ['repeat', 'Tile']] }) : ''}
      ${s.bg_type === 'image' ? field('Darken / tint colour', 'bg_overlay', 'color', { col: 'col-6 col-md-4', def: '#000000' }) : ''}
      ${s.bg_type === 'image' ? field('Tint strength %', 'bg_overlay_opacity', 'number', { col: 'col-6 col-md-4', max: 100, def: 0 }) : ''}
      ${field('Heading and text colour', 'text_color', 'color', { col: 'col-6 col-md-4', def: '#0f172a' })}
      ${field('Space above', 'margin_top', 'number', { col: 'col-4 col-md-2', max: 80, def: 0 })}
      ${field('Space below', 'margin_bottom', 'number', { col: 'col-4 col-md-2', max: 80, def: 0 })}
      ${field('Side margin', 'margin_h', 'number', { col: 'col-4 col-md-2', max: 40, def: 0 })}
      ${field('Inner top/bottom', 'padding_v', 'number', { col: 'col-4 col-md-2', max: 60, def: 0 })}
      ${field('Inner left/right', 'padding_h', 'number', { col: 'col-4 col-md-2', max: 40, def: 0 })}
      ${field('Corner radius', 'radius', 'number', { col: 'col-4 col-md-2', max: 60, def: 0 })}
    </div>
    <hr class="my-3">`;

  // ----- type specific -----
  if (m.kind === 'banner') {
    const items = c.items || [];
    const maxItems = s.type === 'bento_collage' ? 3 : 12;
    const carousel = s.type === 'hero_carousel' || s.type === 'offers_banner';
    html += `<div class="row g-2 mb-2">
      ${carousel ? `${field('Carousel style', 'config.carousel_style', 'select', { options: [['full_width', 'Full width'], ['peek', 'Peek next slide'], ['card', 'Rounded cards'], ['spotlight', 'Spotlight'], ['360', '360° rotating (3D)']] })}
      ${field('Banner size', 'config.banner_size', 'select', { rerender: true, empty: 'auto', options: [['auto', 'Standard (16:7)'], ['compact', 'Compact / Slim (3:1)'], ['medium', 'Medium (2:1)'], ['large', 'Large (16:9)'], ['tall', 'Tall (4:3)'], ['custom', 'Custom height (px)']] })}
      ${c.banner_size === 'custom' ? field('Banner height (px)', 'config.banner_height', 'number', { min: 80, max: 420, step: 4, def: 160 }) : ''}
      ${field('Slide interval (ms)', 'config.speed_ms', 'number', { min: 1500, max: 15000, step: 100, def: 3500 })}
      ${field('Auto-slide', 'config.auto_scroll', 'check', { def: true })}` : ''}
    </div>
    <div class="d-flex justify-content-between align-items-center mb-2"><span class="hb-lbl mb-0">Pictures (${items.length}/${maxItems})${s.type === 'bento_collage' ? ' — first is the big tile' : ''}</span><button type="button" class="btn btn-sm btn-outline-primary" ${items.length >= maxItems ? 'disabled' : ''} onclick="addMedia()">+ Add picture</button></div>
    ${items.map((it, i) => `<div class="border rounded-3 p-2 mb-2 ${it.enabled === false ? 'opacity-50' : ''}"><div class="row g-2">
      <div class="col-12 d-flex align-items-center gap-2">
        <span class="badge text-bg-light border">#${i + 1}</span>
        <div class="form-check form-switch mb-0 flex-grow-1"><input type="checkbox" class="form-check-input" ${it.enabled === false ? '' : 'checked'} onchange="setMedia(${i},'enabled',this.checked,true)"><label class="form-check-label small fw-semibold">Showing</label></div>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" ${i === 0 ? 'disabled' : ''} onclick="moveMedia(${i},-1)">↑</button>
        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" ${i === items.length - 1 ? 'disabled' : ''} onclick="moveMedia(${i},1)">↓</button>
        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="removeMedia(${i})">Remove</button>
      </div>
      ${imgField('Picture', 'config.items.' + i + '.image', 'col-12')}
      ${field('Title', 'config.items.' + i + '.title', 'text', { col: 'col-md-6', max: 60, mode: 'fetch' })}
      ${field('Small line', 'config.items.' + i + '.subtitle', 'text', { col: 'col-md-6', max: 90, mode: 'fetch' })}
      ${field('Pill (e.g. 50% OFF)', 'config.items.' + i + '.pill', 'text', { col: 'col-md-4', max: 16, mode: 'fetch' })}
      ${field('Button text (e.g. Shop now)', 'config.items.' + i + '.cta_text', 'text', { col: 'col-md-4', max: 24, mode: 'fetch' })}
      ${field('When tapped, open', 'config.items.' + i + '.redirect_type', 'select', { col: 'col-md-4', rerender: true, mode: 'fetch', empty: 'none', options: [['none', 'Nothing'], ['category', SERVICE_SLUG === 'food' ? 'A cuisine' : 'A category'], ['product', 'A product'], ['store', 'A store'], ['link', 'A web link']] })}
      ${it.redirect_type === 'category' ? field('Which', 'config.items.' + i + '.redirect_id', 'select', { col: 'col-12', empty: '', mode: 'fetch', options: [['', 'Choose…'], ...(SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES).map((x) => [x.id, x.name])] })
        : it.redirect_type === 'store' ? field('Store ID', 'config.items.' + i + '.redirect_id', 'number', { col: 'col-12', max: 999999, mode: 'fetch' })
        : it.redirect_type === 'link' ? field('Web address', 'config.items.' + i + '.link', 'text', { col: 'col-12', max: 300, ph: 'https://…', mode: 'fetch' })
        : it.redirect_type === 'product' ? `<div class="col-12"><label class="hb-lbl">Product ${it.redirect_id ? '#' + it.redirect_id + ' ' + esc(it.redirect_label || '') : ''}</label>${pickerBox('pickMediaProduct(' + i + ',', 'Search product…')}</div>` : ''}
      ${field('Show from', 'config.items.' + i + '.starts_at', 'datetime', { col: 'col-md-6', mode: 'fetch' })}
      ${field('Hide after', 'config.items.' + i + '.ends_at', 'datetime', { col: 'col-md-6', mode: 'fetch' })}
    </div></div>`).join('') || '<div class="alert alert-light border py-2 small">No pictures yet — add one above.</div>'}
    <div class="alert alert-light border py-2 small mb-0">Pictures belong to this section. Each one can be switched off, scheduled, and pointed at a category, product, store or web link.</div>`;
  } else if (m.kind === 'category') {
    html += `<div class="row g-2 mb-2">
      ${field('View as', 'config.layout', 'select', { options: [['grid', 'Grid'], ['scroll', 'Rail (Scrolls sideways)']], empty: s.type === 'subcategories' ? 'scroll' : 'grid' })}
      ${field('Columns (grid)', 'config.columns', 'select', { options: [[2, '2'], [3, '3'], [4, '4'], [5, '5']], empty: 4 })}
      ${field('How many', 'config.limit', 'number', { min: 1, max: 30, def: 12, mode: 'fetch' })}
      ${s.type === 'subcategories' ? field('Parent category', 'config.parent_category_id', 'select', { mode: 'fetch', col: 'col-md-6', options: [['', 'Auto (Current category tab)'], ...CATEGORIES.map((x) => [x.id, x.name])] }) : ''}
      ${field('Show names', 'config.show_names', 'check', { def: true })}
      ${s.type === 'explore_aisles' ? (() => {
        const map = c.brand_redirects || {};
        const pool = SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES;
        return `<div class="col-12 mt-1">
          <label class="hb-lbl">Redirect Aisle Tile to Brand Screen (Optional)</label>
          <div class="d-flex flex-column gap-1 p-2 border rounded-3 bg-light" style="max-height:170px;overflow-y:auto;">
            ${pool.slice(0, 20).map((cat) => `<div class="d-flex align-items-center gap-2 bg-white border rounded-2 px-2 py-1">
              <span class="small fw-semibold text-truncate" style="min-width:110px;max-width:130px;">${esc(cat.name)}</span>
              <select class="form-select form-select-sm py-0" onchange="setAisleBrandRedirect('${cat.id}', this.value)">
                <option value="">Default (Open Category)</option>
                ${BRANDS.map((b) => `<option value="${b.id}" ${String(map[String(cat.id)] || '') === String(b.id) ? 'selected' : ''}>Brand → ${esc(b.name)}</option>`).join('')}
              </select>
            </div>`).join('')}
          </div>
          <div class="form-text">Choose a brand for any aisle card to redirect taps straight to its Brand Screen.</div>
        </div>`;
      })() : ''}
      <div class="col-12"><div class="alert alert-light border py-2 small mb-0">${s.type === 'subcategories' ? 'Shows sub-categories of the active category tab (or the chosen parent category) as a Rail or Grid.' : (SERVICE_SLUG === 'food' ? 'Food shows <strong>cuisines</strong> automatically (Food → Cuisines).' : 'Shows the active categories mapped to this service (Catalogue → Global categories).')}</div></div>
    </div>`;
  } else if (m.kind === 'brand_hero') {
    html += `<div class="row g-2 mb-2">
      ${field('Background colour', 'config.bg_color', 'color', { col: 'col-6', def: '#0F766E', mode: 'fetch' })}
      ${field('Text colour', 'config.text_color', 'color', { col: 'col-6', def: '#FFFFFF', mode: 'fetch' })}
      ${imgField('Optional cover banner image', 'config.banner_image', 'col-12')}
      <div class="col-12"><div class="alert alert-light border py-2 small mb-0">Automatically shows the opened brand\'s logo, name, description, and product count. All product sections in this layout are strictly filtered to that brand.</div></div>
    </div>`;
  } else if (m.kind === 'brands') {
    html += `<div class="row g-2 mb-2">
      ${field('How many brands', 'config.limit', 'number', { min: 1, max: 30, def: 10, mode: 'fetch' })}
      ${field('Logo shape', 'config.shape', 'select', { options: [['round', 'Round'], ['square', 'Rounded square']] })}
    </div>`;
  } else if (m.kind === 'product') {
    const fixed = FIXED_SOURCE[s.type];
    html += `<div class="row g-2 mb-2">
      ${fixed ? `<div class="col-md-6"><label class="hb-lbl">Products</label><input class="form-control form-control-sm" disabled value="${esc(PRODUCT_SOURCES[fixed])} (set by this section type)"></div>`
              : field('Products to show', 'config.source', 'select', { mode: 'fetch', rerender: true, options: Object.entries(PRODUCT_SOURCES), empty: 'popular' })}
      ${field('How many', 'config.limit', 'number', { min: 1, max: 30, def: 10, mode: 'fetch' })}
      ${field('Layout', 'config.layout', 'select', { options: [['rail', 'Scrolls sideways'], ['grid', 'Grid']], empty: s.type === 'product_grid' ? 'grid' : 'rail' })}
      ${field('Per row (grid)', 'config.per_row', 'select', { options: [[2, '2'], [3, '3']], empty: 2 })}
      ${field('Only this category', 'config.category_id', 'select', { mode: 'fetch', options: [['', 'All categories'], ...CATEGORIES.map((x) => [x.id, x.name])] })}
      ${field('Only this brand', 'config.brand_id', 'select', { mode: 'fetch', options: [['', 'All brands'], ...BRANDS.map((x) => [x.id, x.name])] })}
      ${field('Vegetarian only', 'config.veg_only', 'check', { mode: 'fetch' })}
      ${(!fixed && c.source === 'manual') ? field('Product IDs (comma separated)', 'config.manual_product_ids_text', 'text', { col: 'col-12', ph: '12, 48, 301', hint: 'Find an ID in Catalogue → Products.' }) : ''}
      ${cardSelect('config.product_card_design_id')}
    </div>`;
  } else if (m.kind === 'store') {
    html += `<div class="row g-2 mb-2">
      ${field('How many', 'config.limit', 'number', { min: 1, max: 30, def: 8, mode: 'fetch' })}
      ${field('Only stores with a menu', 'config.require_menu', 'check', { def: true, mode: 'fetch', hint: 'Hides stores that cannot be ordered from yet.' })}
      ${s.type === 'restaurant_grid' ? cardSelect('config.product_card_design_id') : ''}
    </div>`;
  } else if (m.kind === 'canvas') {
    html += `<div class="p-3 rounded-3 mb-3 text-center" style="background:linear-gradient(135deg,#eef2ff,#fdf2f8);border:1.5px dashed #818cf8;">
      <div class="fw-bold mb-1">🎨 Hero Canvas Designer</div>
      <div class="small text-muted mb-2">Open the full-screen designer to place pictures, GIFs, Lottie, text, shapes and cards, and set their animation.</div>
      <button type="button" class="btn btn-primary fw-bold" onclick="openCanvasDesigner()">Open Canvas Designer</button></div>
      <div class="small text-muted mb-1">Quick edit (the designer has the same controls on a big canvas):</div>`;
    html += canvasEditorHtml();
  } else if (m.kind === 'hero') {
    const cards = c.cards || [];
    html += `<div class="p-3 rounded-3 mb-3 d-flex align-items-center gap-3" style="background:linear-gradient(135deg,#eef2ff,#fdf2f8);border:1.5px dashed #818cf8;">
      <div class="flex-grow-1"><div class="fw-bold">🎨 Want more than cards?</div><div class="small text-muted">Open the Canvas Designer to add pictures, GIFs, Lottie, text and shapes with animation. Your picture and cards come along as layers.</div></div>
      <button type="button" class="btn btn-primary fw-bold text-nowrap" onclick="convertHeroToCanvas()">Open Canvas Designer</button></div>
    <div class="row g-2 mb-2">
      ${imgField('Hero picture (festive art; cards sit over it)', 'config.background_image', 'col-12')}
      ${field('Hero shape', 'config.image_aspect', 'select', { options: [['16:9', 'Fit to screen (picture ratio)'], ['63:47', 'Classic (63:47)'], ['4:3', 'Landscape 4:3'], ['1:1', 'Square'], ['3:4', 'Portrait 3:4']], empty: '16:9', col: 'col-md-6' })}
      ${field('Canvas colour', 'config.background_color', 'color', { col: 'col-6 col-md-3', def: '#C0392B' })}
      ${field('Corners', 'config.card_radius', 'number', { max: 30, def: 14, col: 'col-6 col-md-3' })}
      ${field('Card colour', 'config.card_bg', 'color', { col: 'col-4', def: '#ffffff' })}
      ${field('Card border', 'config.card_border', 'color', { col: 'col-4', def: '#ffffff' })}
      ${field('Card title', 'config.card_title_color', 'color', { col: 'col-4', def: '#8A1C1C' })}
      ${field('Label band', 'config.pill_bg', 'color', { col: 'col-6', def: '#7A1010' })}
      ${field('Label text', 'config.pill_text_color', 'color', { col: 'col-6', def: '#ffffff' })}
    </div>
    <div class="d-flex justify-content-between align-items-center mb-1"><span class="hb-lbl mb-0">Cards (${cards.length}/12)</span>
      <span><button type="button" class="btn btn-sm btn-success" onclick="playHero()">▶ Play</button> <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetHeroGeometry()">Re-arrange neatly</button> <button type="button" class="btn btn-sm btn-outline-primary" onclick="addHeroCard()">+ Add card</button></span></div>
    <div class="small text-muted mb-2">Drag a card anywhere in the phone preview. Drag its top-right corner to resize it, or type exact X / Y / width / height below.</div>
    ${cards.map((cd, i) => `<div class="border rounded-3 p-2 mb-2"><div class="row g-2">
      ${imgField('Card picture', 'config.cards.' + i + '.image', 'col-12')}
      ${field('Card title', 'config.cards.' + i + '.title', 'text', { col: 'col-6', max: 40 })}
      ${field('Label on band', 'config.cards.' + i + '.pill', 'text', { col: 'col-6', max: 24, ph: 'Upto 65% Off' })}
      ${field('X (%)', 'config.cards.' + i + '.x_percent', 'number', { col: 'col-3', max: 100, step: 0.5, mode: 'render' })}
      ${field('Y (%)', 'config.cards.' + i + '.y_percent', 'number', { col: 'col-3', max: 100, step: 0.5, mode: 'render' })}
      ${field('Width (%)', 'config.cards.' + i + '.width_percent', 'number', { col: 'col-3', min: 8, max: 92, step: 0.5, mode: 'render' })}
      ${field('Height (%)', 'config.cards.' + i + '.height_percent', 'number', { col: 'col-3', min: 8, max: 92, step: 0.5, mode: 'render' })}
      ${field('When tapped, open', 'config.cards.' + i + '.redirect_type', 'select', { col: 'col-6', rerender: true, mode: 'fetch', empty: 'none', options: [['none', 'Nothing'], ['category', SERVICE_SLUG === 'food' ? 'A cuisine' : 'A category'], ['product', 'A product'], ['store', 'A store'], ['link', 'A web link']] })}
      ${cd.redirect_type === 'category' ? field('Which', 'config.cards.' + i + '.redirect_id', 'select', { col: 'col-6', empty: '', mode: 'fetch', options: [['', 'Choose…'], ...(SERVICE_SLUG === 'food' ? CUISINES : CATEGORIES).map((x) => [x.id, x.name])] })
        : cd.redirect_type === 'store' ? field('Store ID', 'config.cards.' + i + '.redirect_id', 'number', { col: 'col-6', max: 999999, mode: 'fetch' })
        : cd.redirect_type === 'link' ? field('Web address', 'config.cards.' + i + '.link', 'text', { col: 'col-6', max: 300, ph: 'https://…', mode: 'fetch' })
        : cd.redirect_type === 'product' ? `<div class="col-6"><label class="hb-lbl">Product ${cd.redirect_id ? '#' + cd.redirect_id + ' ' + esc(cd.redirect_label || '') : ''}</label>${pickerBox('pickHeroProduct(' + i + ',', 'Search product…')}</div>` : ''}
      <div class="col-12"><div class="hb-lbl mt-1">Animation</div></div>
      ${field('Comes in', 'config.cards.' + i + '.anim_in', 'select', { col: 'col-6', empty: 'none', options: ANIM_IN_OPTIONS })}
      ${field('Keeps playing', 'config.cards.' + i + '.anim_loop', 'select', { col: 'col-6', empty: 'none', options: ANIM_LOOP_OPTIONS })}
      ${field('Entrance (ms)', 'config.cards.' + i + '.anim_in_ms', 'number', { col: 'col-3', min: 100, max: 5000, step: 50, def: 600 })}
      ${field('Delay (ms)', 'config.cards.' + i + '.anim_delay_ms', 'number', { col: 'col-3', min: 0, max: 10000, step: 50, def: 0 })}
      ${field('Loop speed (ms)', 'config.cards.' + i + '.anim_loop_ms', 'number', { col: 'col-3', min: 400, max: 10000, step: 100, def: 2200 })}
      ${field('Easing', 'config.cards.' + i + '.easing', 'select', { col: 'col-3', empty: 'smooth', options: [['smooth', 'Smooth'], ['bounce', 'Bouncy'], ['linear', 'Linear']] })}
      ${field('Start right after the previous card', 'config.cards.' + i + '.anim_after_prev', 'check', { col: 'col-12' })}
      <div class="col-12 d-flex gap-3 small pt-1">
        <a href="#" class="text-decoration-none" onclick="moveHeroCard(${i},-1);return false;">Send backward</a>
        <a href="#" class="text-decoration-none" onclick="moveHeroCard(${i},1);return false;">Bring forward</a>
        <a href="#" class="text-danger text-decoration-none ms-auto" onclick="draft.sections[selectedIdx].config.cards.splice(${i},1);touch(true);renderInspector();return false;">Remove</a>
      </div>
    </div></div>`).join('')}`;
  } else if (m.kind === 'gift') {
    const tiers = c.tiers || [];
    html += `<div class="row g-2 mb-2">
      ${field('Header text', 'config.header_title', 'text', { col: 'col-md-6', ph: 'GIFT AT', max: 24, mode: 'fetch' })}
      ${field('Header badge', 'config.header_badge_text', 'text', { col: 'col-md-6', ph: '₹1', max: 10, mode: 'fetch' })}
    </div>
    <div class="d-flex justify-content-between align-items-center mb-2"><span class="hb-lbl mb-0">Spend slabs &amp; what each unlocks</span><button type="button" class="btn btn-sm btn-outline-primary" onclick="addTier()">+ Add slab</button></div>
    ${tiers.map((t, i) => `<div class="border rounded-3 p-2 mb-2"><div class="row g-2 align-items-end">
      ${field('Order from ₹', 'config.tiers.' + i + '.min_amount', 'number', { col: 'col-3', max: 99999, mode: 'fetch' })}
      ${field('Up to ₹ (blank = no limit)', 'config.tiers.' + i + '.max_amount', 'number', { col: 'col-3', max: 99999, mode: 'fetch' })}
      ${field('Item price ₹', 'config.tiers.' + i + '.offer_price', 'number', { col: 'col-3', max: 9999, mode: 'fetch' })}
      ${field('Colour', 'config.tiers.' + i + '.theme', 'select', { col: 'col-3', empty: 'yellow', mode: 'fetch', options: ['yellow', 'pink', 'green', 'purple', 'blue'].map((x) => [x, x]) })}
      <div class="col-12"><label class="hb-lbl">Items in this slab</label>
        <div class="d-flex flex-wrap gap-1 mb-1">${(t.product_ids || []).map((pid, k) => `<span class="badge text-bg-light border">${esc((t.product_names || {})[pid] || '#' + pid)} <a href="#" class="text-danger text-decoration-none ms-1" onclick="removeTierProduct(${i},${k});return false;">×</a></span>`).join('') || '<span class="small text-muted">No items yet — search below.</span>'}</div>
        ${pickerBox('pickTierProduct(' + i + ',', 'Search an item to add…')}</div>
      <div class="col-12 text-end"><button type="button" class="btn btn-sm btn-outline-danger" onclick="draft.sections[selectedIdx].config.tiers.splice(${i},1);touch(true);renderInspector()">Remove slab</button></div>
    </div></div>`).join('')}
    <div class="alert alert-light border py-2 small mb-0">Customers see these items at the slab price once their cart is inside the slab. Pick items from this service's catalogue.</div>`;
  } else if (m.kind === 'info') {
    const items = c.items || [];
    html += `<div class="mb-2"><div class="d-flex justify-content-between align-items-center mb-2"><span class="hb-lbl mb-0">Promise points</span><button type="button" class="btn btn-sm btn-outline-primary" onclick="addInfo()">+ Add</button></div>
      ${items.map((t, i) => `<div class="row g-2 align-items-end mb-2"><div class="col-4"><label class="hb-lbl">Icon</label><select class="form-select form-select-sm" onchange="draft.sections[selectedIdx].config.items[${i}].icon=this.value;touch(true)">${['bolt', 'verified', 'local_offer', 'favorite', 'delivery'].map((ic) => `<option ${t.icon === ic ? 'selected' : ''}>${ic}</option>`).join('')}</select></div><div class="col-7"><label class="hb-lbl">Text</label><input class="form-control form-control-sm" value="${attr(t.label)}" oninput="draft.sections[selectedIdx].config.items[${i}].label=this.value;touch(true)"></div><div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger" onclick="draft.sections[selectedIdx].config.items.splice(${i},1);touch(true);renderInspector()">×</button></div></div>`).join('')}
    </div>`;
  } else if (m.kind === 'deals_hero') {
    html += `<div class="row g-2 mb-2">
      ${field('Hero headline', 'config.title', 'text', { col: 'col-md-6', ph: 'GREAT OFFERS', mode: 'fetch' })}
      ${field('Subtitle (optional)', 'config.subtitle', 'text', { col: 'col-md-6', ph: 'Handpicked restaurant deals', mode: 'fetch' })}
      ${field('Top gradient colour', 'config.bg_color', 'color', { col: 'col-4', def: '#BFDBFE', mode: 'fetch' })}
      ${field('Bottom colour', 'config.bg_color2', 'color', { col: 'col-4', def: '#FFFFFF', mode: 'fetch' })}
      ${field('Accent colour', 'config.accent_color', 'color', { col: 'col-4', def: '#2563EB', mode: 'fetch' })}
      ${imgField('Custom hero graphic (optional)', 'config.banner_image', 'col-12')}
    </div>`;
  } else if (m.kind === 'deals') {
    const isTags = s.type === 'deals_offer_tags';
    const mode = c.mode || 'auto';
    const picker = (label, key, list, labelFn) => {
      const sel = new Set((c[key] || []).map(String));
      const opts = list.map((x) => `<label class="d-inline-flex align-items-center gap-1 border rounded-pill px-2 py-1 small ${sel.has(String(x.id)) ? 'bg-primary text-white border-primary' : 'bg-white'}" style="cursor:pointer;font-size:11px;">
        <input type="checkbox" class="d-none" ${sel.has(String(x.id)) ? 'checked' : ''} onchange="toggleDealId('${key}', ${Number(x.id)}, this.checked)">
        <span>${esc(labelFn(x))}</span></label>`).join('');
      return `<div class="col-12"><label class="hb-lbl">${label} <span class="text-muted fw-normal">(${sel.size} selected)</span></label>
        <div class="d-flex flex-wrap gap-1 p-2 border rounded-3 bg-light" style="max-height:115px;overflow-y:auto;">${opts || '<span class="small text-muted">None created yet.</span>'}</div></div>`;
    };
    html += `<div class="row g-2 mb-2">
      ${field('Data fetch mode', 'config.mode', 'select', { col: 'col-md-6', mode: 'fetch', rerender: true, options: [['auto', 'Automatic (Live offers & restaurants)'], ['manual', 'Manual (Only admin-selected below)']], empty: 'auto' })}
      ${field('How many items', 'config.limit', 'number', { col: 'col-md-6', min: 1, max: 30, def: 10, mode: 'fetch' })}
      ${s.type === 'deals_try_new' ? field('Show "View all >" button', 'config.show_view_all', 'check', { def: true, mode: 'fetch' }) : ''}
      <div class="col-12"><div class="alert alert-light border py-2 small mb-0">
        ${mode === 'auto' ? 'Automatically pulls active admin offers/coupons and matching food restaurants. Select items below only if you want to narrow/pin specific ones.' : 'Manual mode: displays only the offers, restaurants, categories, and items you select below.'}
      </div></div>
      ${picker('Existing Promotions / Offers', 'promotion_ids', PROMOTIONS, (x) => x.title + (x.status === 'active' ? '' : ' [' + x.status + ']'))}
      ${picker('Existing Promo Codes / Coupons', 'promo_code_ids', PROMO_CODES, (x) => x.code + (x.title ? ' — ' + x.title : ''))}
      ${isTags ? (() => {
        const defaults = [
          { bg_color: '#DBEAFE', text_color: '#1D4ED8' },
          { bg_color: '#FCE7F3', text_color: '#B91C1C' },
          { bg_color: '#FBCFE8', text_color: '#9D174D' },
          { bg_color: '#FED7AA', text_color: '#7C2D12' },
          { bg_color: '#EDE9FE', text_color: '#5B21B6' },
        ];
        const slots = Array.isArray(c.card_colors) && c.card_colors.length ? c.card_colors : defaults;
        return `<div class="col-12 mt-1">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="hb-lbl mb-0">Hanging Tag Card Colours (Per Card)</label>
            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="addDealColorSlot()">+ Add Card Colour</button>
          </div>
          <div class="d-flex flex-column gap-1">
            ${slots.map((sl, idx) => `<div class="d-flex align-items-center gap-2 border rounded-3 px-2 py-1 bg-white">
              <span class="badge text-bg-light border" style="min-width:54px;">Card ${idx + 1}</span>
              <label class="small text-muted mb-0">Bg</label>
              <input type="color" class="form-control form-control-color form-control-sm" value="${esc(sl.bg_color || '#DBEAFE')}" onchange="setDealColorSlot(${idx}, 'bg_color', this.value)">
              <label class="small text-muted mb-0">Text</label>
              <input type="color" class="form-control form-control-color form-control-sm" value="${esc(sl.text_color || '#1D4ED8')}" onchange="setDealColorSlot(${idx}, 'text_color', this.value)">
              <span class="ms-auto rounded-2 px-2 py-0.5 fw-bold" style="font-size:10px;background:${esc(sl.bg_color || '#DBEAFE')};color:${esc(sl.text_color || '#1D4ED8')};border:1px dashed ${esc(sl.text_color || '#1D4ED8')}55;">50% OFF</span>
              ${slots.length > 1 ? `<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeDealColorSlot(${idx})" title="Remove">✕</button>` : ''}
            </div>`).join('')}
          </div>
        </div>`;
      })() : ''}
      ${!isTags ? picker('Restaurants', 'restaurant_ids', RESTAURANTS.filter((r) => !r.service_type || r.service_type === 'food'), (x) => x.name) : ''}
      ${!isTags ? picker('Cuisines', 'cuisine_ids', CUISINES, (x) => x.name) : ''}
      ${!isTags ? picker('Categories', 'category_ids', CATEGORIES, (x) => x.name) : ''}
      ${!isTags ? picker('Menu Items (Optional)', 'menu_item_ids', MENU_ITEMS.slice(0, 80), (x) => x.name) : ''}
    </div>`;
  } else {
    html += `<div class="row g-2 mb-2">${field('How many', 'config.limit', 'number', { min: 1, max: 30, def: 8, mode: 'fetch' })}</div>`;
  }

  // ----- visibility -----
  html += `<hr class="my-3"><h6 class="text-uppercase small fw-bold text-muted mb-2">Visibility</h6>
    <div class="row g-2">
      <div class="col-12 d-flex flex-wrap gap-3">
        ${['app', 'tablet', 'web'].map((p) => `<div class="form-check form-switch"><input type="checkbox" class="form-check-input" ${!s.platforms || s.platforms[p] !== false ? 'checked' : ''} onchange="draft.sections[selectedIdx].platforms=Object.assign({app:true,tablet:true,web:true},draft.sections[selectedIdx].platforms,{${p}:this.checked});touch(false);renderSectionList()"><label class="form-check-label small fw-semibold">${p === 'app' ? 'Mobile app' : p === 'tablet' ? 'Tablet' : 'Web'}</label></div>`).join('')}
      </div>
      ${field('Show from', 'starts_at', 'datetime', { col: 'col-md-6', hint: 'Leave empty to show right away.' })}
      ${field('Hide after', 'ends_at', 'datetime', { col: 'col-md-6', hint: 'Leave empty to keep showing.' })}
    </div>`;

  pane.innerHTML = html;
  if (cvOpen) renderCanvasProps();
}

function addTier() {
  const t = draft.sections[selectedIdx].config.tiers = draft.sections[selectedIdx].config.tiers || [];
  const last = t[t.length - 1];
  t.push({ id: 'tier-' + (t.length + 1), min_amount: last ? Number(last.max_amount || last.min_amount) + 1 : 499, max_amount: null, offer_price: 1, theme: ['yellow', 'pink', 'green', 'purple', 'blue'][t.length % 5], product_ids: [] });
  touch(true); renderInspector();
}
function toggleDealId(key, id, checked) {
  const cfg = draft.sections[selectedIdx].config;
  const arr = Array.isArray(cfg[key]) ? cfg[key].map(Number) : [];
  const next = checked ? Array.from(new Set([...arr, Number(id)])) : arr.filter((x) => x !== Number(id));
  cfg[key] = next;
  touch(true); renderInspector();
}
function ensureDealColorSlots() {
  const cfg = draft.sections[selectedIdx].config;
  if (!Array.isArray(cfg.card_colors) || !cfg.card_colors.length) {
    cfg.card_colors = [
      { bg_color: '#DBEAFE', text_color: '#1D4ED8' },
      { bg_color: '#FCE7F3', text_color: '#B91C1C' },
      { bg_color: '#FBCFE8', text_color: '#9D174D' },
      { bg_color: '#FED7AA', text_color: '#7C2D12' },
      { bg_color: '#EDE9FE', text_color: '#5B21B6' },
    ];
  }
  return cfg.card_colors;
}
function setDealColorSlot(idx, key, val) {
  const slots = ensureDealColorSlots();
  if (!slots[idx]) slots[idx] = { bg_color: '#DBEAFE', text_color: '#1D4ED8' };
  slots[idx][key] = val;
  touch(true); renderInspector();
}
function addDealColorSlot() {
  const slots = ensureDealColorSlots();
  slots.push({ bg_color: '#DCFCE7', text_color: '#15803D' });
  touch(true); renderInspector();
}
function removeDealColorSlot(idx) {
  const slots = ensureDealColorSlots();
  slots.splice(idx, 1);
  touch(true); renderInspector();
}
function setAisleBrandRedirect(catId, brandId) {
  const cfg = draft.sections[selectedIdx].config;
  cfg.brand_redirects = cfg.brand_redirects && typeof cfg.brand_redirects === 'object' ? cfg.brand_redirects : {};
  if (brandId) cfg.brand_redirects[String(catId)] = Number(brandId);
  else delete cfg.brand_redirects[String(catId)];
  touch(true);
}
function addMedia() {
  const sec = draft.sections[selectedIdx];
  const it = sec.config.items = sec.config.items || [];
  it.push({ id: 'm-' + Math.random().toString(36).slice(2, 7), image: '', title: 'New picture', subtitle: '', pill: '', cta_text: '', redirect_type: 'none', redirect_id: null, link: '', enabled: true });
  touch(true); renderInspector();
}
function setMedia(i, key, val, rerender) { draft.sections[selectedIdx].config.items[i][key] = val; touch(true); if (rerender) renderInspector(); }
function moveMedia(i, d) {
  const it = draft.sections[selectedIdx].config.items;
  const n = i + d;
  if (n < 0 || n >= it.length) return;
  [it[i], it[n]] = [it[n], it[i]];
  touch(true); renderInspector();
}
function removeMedia(i) { draft.sections[selectedIdx].config.items.splice(i, 1); touch(true); renderInspector(); }
function pickMediaProduct(i, id, name) {
  const it = draft.sections[selectedIdx].config.items[i];
  it.redirect_id = id; it.redirect_label = name;
  touch(true); renderInspector();
}
/* ---- hero canvas: free-style layers with animation ---- */
function newLayer(type, over) {
  const base = { id: 'l-' + Math.random().toString(36).slice(2, 8), type, name: '', visible: true, x: 10, y: 10, w: 30, h: 30, rotation: 0, opacity: 100, anim_in: 'none', anim_in_ms: 600, anim_delay_ms: 0, anim_after_prev: false, anim_loop: 'none', anim_loop_ms: 2200, easing: 'smooth', redirect_type: 'none', redirect_id: null, link: '' };
  const per = {
    image: { media: '', fit: 'contain' }, lottie: { media: '', fit: 'contain', w: 30, h: 40 },
    text: { text: 'Your text', font_size: 20, font_weight: 800, color: '#ffffff', align: 'center', w: 50, h: 16 },
    shape: { shape: 'rect', fill: '#ffffff', border_color: '', border_width: 0, radius: 12, w: 30, h: 18 },
    card: { media: '', title: 'Card title', pill: 'Upto 50% Off', fill: '#ffffff', color: '#8A1C1C', border_color: '#7A1010', radius: 14, w: 26, h: 52, y: 40 },
  }[type] || {};
  return Object.assign(base, per, over || {});
}
/** Turns this Hero With Cards section into a Hero Canvas: the picture becomes a full-size layer and every card a card layer. */
function convertHeroToCanvas() {
  const sec = draft.sections[selectedIdx];
  if (!sec || sec.type !== 'hero_cards') return;
  if (!confirm('Switch this section to the Hero Canvas designer? Your picture and cards are kept as layers in the same positions, and the section then uses the canvas form instead of the cards form.')) return;
  const c = sec.config || {};
  const aspect = { '16:9': '16:9', fit_screen: '16:9', '63:47': '4:3', '4:3': '4:3', '1:1': '1:1', '3:4': '3:4' }[c.image_aspect || '16:9'] || '16:9';
  const layers = [];
  if (c.background_image) layers.push(newLayer('image', { name: 'Hero picture', media: c.background_image, fit: 'cover', x: 0, y: 0, w: 100, h: 100 }));
  (c.cards || []).forEach((cd) => layers.push(newLayer('card', {
    name: cd.title || 'Card', media: cd.image || '', title: cd.title || '', pill: cd.pill || '',
    fill: c.card_bg || '#ffffff', color: c.card_title_color || '#8A1C1C', border_color: c.pill_bg || '#7A1010', radius: c.card_radius ?? 14,
    x: Number(cd.x_percent) || 4, y: Number(cd.y_percent) || 30, w: Number(cd.width_percent) || 28, h: Number(cd.height_percent) || 60,
    redirect_type: cd.redirect_type || 'none', redirect_id: cd.redirect_id || null, redirect_label: cd.redirect_label, link: cd.link || '',
  })));
  sec.type = 'hero_canvas';
  sec.config = { aspect, background_color: c.background_color || draft.header.bg || '#0F766E', radius: 18, layers };
  layerSel = layers.length ? layers.length - 1 : 0;
  touch(true); renderAll(true);
  setTimeout(openCanvasDesigner, 80);
}

function addLayer(type) {
  const sec = draft.sections[selectedIdx];
  const ls = sec.config.layers = sec.config.layers || [];
  if (ls.length >= 20) { flash('A hero canvas can hold up to 20 layers.', 'warning'); return; }
  ls.push(newLayer(type));
  layerSel = ls.length - 1;
  touch(false); renderInspector();
}
function selectLayer(i) { layerSel = i; renderInspector(); renderPhone(); if (cvOpen) renderCanvasDesigner(); }
function setLayer(i, k, v) { draft.sections[selectedIdx].config.layers[i][k] = v; touch(false); }
function moveLayer(i, d) {
  const ls = draft.sections[selectedIdx].config.layers, n = i + d;
  if (n < 0 || n >= ls.length) return;
  [ls[i], ls[n]] = [ls[n], ls[i]];
  layerSel = n; touch(false); renderInspector();
}
function duplicateLayer(i) {
  const ls = draft.sections[selectedIdx].config.layers;
  const c = JSON.parse(JSON.stringify(ls[i]));
  c.id = 'l-' + Math.random().toString(36).slice(2, 8); c.x = Number(c.x) + 3; c.y = Number(c.y) + 3;
  ls.splice(i + 1, 0, c); layerSel = i + 1; touch(false); renderInspector();
}
function removeLayer(i) {
  draft.sections[selectedIdx].config.layers.splice(i, 1);
  layerSel = Math.max(0, i - 1); touch(false); renderInspector();
}
function pickLayerProduct(i, id, name) {
  const l = draft.sections[selectedIdx].config.layers[i];
  l.redirect_id = id; l.redirect_label = name;
  touch(true); renderInspector();
}
function playHero() {
  const draw = () => { renderPhone(); if (cvOpen) renderCanvasDesigner(); };
  heroPlay = false; draw();
  setTimeout(() => { heroPlay = true; draw(); setTimeout(() => { heroPlay = false; draw(); }, 8000); }, 60);
}


/* ---- Hero Canvas Designer popup ---- */
function openCanvasDesigner() {
  const sec = draft.sections[selectedIdx];
  if (!sec || sec.type !== 'hero_canvas') return;
  cvOpen = true;
  $('cvModal').style.display = 'block';
  document.body.style.overflow = 'hidden';
  renderCanvasDesigner();
}
function closeCanvasDesigner() {
  cvOpen = false; heroPlay = false;
  $('cvModal').style.display = 'none';
  document.body.style.overflow = '';
  renderInspector(); renderPhone();
}
/** Canvas + timeline only. Runs on every keystroke, so it must never touch the form the person is typing in. */
function renderCanvasStage() {
  if (!cvOpen) return;
  const sec = draft.sections[selectedIdx];
  if (!sec || sec.type !== 'hero_canvas') { closeCanvasDesigner(); return; }
  $('cvName').textContent = '· ' + (sec.title || 'Hero Canvas');
  $('cvStage').innerHTML = heroCanvasHtml(Object.assign({}, sec, { items: [] }), draft.header.bg || '#059669', true);
  renderTimeline(sec);
}
/** The right-hand form; redrawn only when the layer list or selection changes, never while typing. */
function renderCanvasProps() {
  if (!cvOpen) return;
  const top = $('cvProps').scrollTop;
  $('cvProps').innerHTML = canvasEditorHtml();
  $('cvProps').scrollTop = top;
}
function renderCanvasDesigner() { renderCanvasStage(); renderCanvasProps(); }
function renderTimeline(sec) {
  const ls = sec.config.layers || [];
  let prevEnd = 0;
  const rows = ls.map((l, i) => {
    const inMs = Number(l.anim_in_ms) || 600;
    const hasIn = l.anim_in && l.anim_in !== 'none';
    const start = l.anim_after_prev ? prevEnd : (Number(l.anim_delay_ms) || 0);
    if (hasIn) prevEnd = start + inMs;
    return { l, i, hasIn, start, inMs };
  });
  const total = Math.max(2000, ...rows.map((r) => r.start + r.inMs + 600));
  $('cvTimeline').innerHTML = `<div class="d-flex justify-content-between small text-muted mb-1"><strong class="text-dark">Timeline</strong><span>0 s — ${(total / 1000).toFixed(1)} s</span></div>` + (rows.slice().reverse().map(({ l, i, hasIn, start, inMs }) => {
    const loop = l.anim_loop && l.anim_loop !== 'none';
    return `<div class="d-flex align-items-center gap-2 mb-1" style="cursor:pointer;" onclick="selectLayer(${i})"><div class="small text-truncate ${i === layerSel ? 'fw-bold text-primary' : ''}" style="width:120px;">${esc(l.name || l.text || l.title || l.type)}</div>
      <div class="flex-grow-1 position-relative rounded" style="height:16px;background:#f1f5f9;">
        ${hasIn ? `<div title="${esc(l.anim_in)} ${inMs} ms" style="position:absolute;left:${start / total * 100}%;width:${inMs / total * 100}%;top:2px;bottom:2px;border-radius:4px;background:#2563eb;"></div>` : ''}
        ${loop ? `<div title="${esc(l.anim_loop)} loop" style="position:absolute;left:${(hasIn ? start + inMs : 0) / total * 100}%;right:0;top:5px;bottom:5px;border-radius:4px;background:repeating-linear-gradient(90deg,#10b981 0 8px,#a7f3d0 8px 14px);"></div>` : ''}
      </div></div>`;
  }).join('') || '<div class="small text-muted">Add layers, then give them an entrance or loop animation to see them here.</div>');
}

/* ---- hero with cards: free-style placement (percent of the hero picture, like HyperCom) ---- */
function heroDefaults(count) {
  const cols = Math.min(3, Math.max(1, count));
  const rows = Math.max(1, Math.ceil(count / cols));
  const w = Math.min(42, (100 - 8 - 4 * (cols - 1)) / cols);
  const h = Math.min(62, (100 - 10 - 4 * (rows - 1)) / rows);
  return (i) => ({
    x_percent: Math.round((cols === 1 ? (100 - w) / 2 : 4 + (i % cols) * (w + 4)) * 100) / 100,
    y_percent: Math.round((rows === 1 ? 96 - h : 4 + Math.floor(i / cols) * (h + 4)) * 100) / 100,
    width_percent: Math.round(w * 100) / 100,
    height_percent: Math.round(h * 100) / 100,
  });
}
function ensureHeroGeometry(sec, force) {
  const cards = sec.config.cards || [];
  const pos = heroDefaults(cards.length);
  cards.forEach((cd, i) => {
    const missing = ['x_percent', 'y_percent', 'width_percent', 'height_percent'].some((k) => cd[k] === undefined || cd[k] === null || cd[k] === '');
    if (force || missing) Object.assign(cd, pos(i));
  });
}
function resetHeroGeometry() { ensureHeroGeometry(draft.sections[selectedIdx], true); touch(true); renderInspector(); }
function moveHeroCard(i, d) {
  const cs = draft.sections[selectedIdx].config.cards, n = i + d;
  if (n < 0 || n >= cs.length) return;
  [cs[i], cs[n]] = [cs[n], cs[i]];
  touch(true); renderInspector();
}
function addHeroCard() {
  const sec = draft.sections[selectedIdx];
  const cs = sec.config.cards = sec.config.cards || [];
  if (cs.length >= 12) return;
  cs.push({ id: 'card-' + (cs.length + 1) + '-' + Math.random().toString(36).slice(2, 5), image: '', title: 'New card', pill: '', redirect_type: 'none', redirect_id: null });
  ensureHeroGeometry(sec, true);
  touch(true); renderInspector();
}

/* ---- picture upload + product search used by the hero / gift inspectors ---- */
function imgField(label, path, col) {
  const v = getPath(draft.sections[selectedIdx], path) || '';
  return `<div class="${col || 'col-12'}"><label class="hb-lbl">${esc(label)}</label><div class="d-flex gap-2 align-items-center">
    ${v ? `<img src="${attr(v)}" style="width:44px;height:44px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;" onerror="this.style.display='none'">` : ''}
    <input class="form-control form-control-sm" placeholder="https://… or upload" value="${attr(v)}" oninput="onfieldchange(this,'${path}','text','fetch',false)">
    <label class="btn btn-outline-secondary btn-sm mb-0">Upload<input type="file" accept="image/*" hidden onchange="uploadImg(this,'${path}')"></label></div></div>`;
}
async function uploadImg(input, path) {
  const f = input.files && input.files[0];
  if (!f) return;
  const fd = new FormData();
  fd.append('image', f);
  fd.append('_token', ROUTES.csrf);
  try {
    const res = await fetch(ROUTES.upload, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
    const j = await res.json();
    if (!res.ok || !j.url) throw new Error(j.message || 'Upload failed');
    setPath(draft.sections[selectedIdx], path, j.url);
    touch(true); renderInspector();
  } catch (e) { flash(e.message || 'Upload failed', 'danger'); }
}
function pickerBox(handlerPrefix, ph) {
  return `<div class="position-relative"><input class="form-control form-control-sm" placeholder="${attr(ph)}" oninput="searchProducts(this,'${handlerPrefix}')"><div class="list-group position-absolute w-100 shadow-sm" style="z-index:30;max-height:220px;overflow:auto;"></div></div>`;
}
let searchTimer = null;
function searchProducts(input, prefix) {
  clearTimeout(searchTimer);
  const box = input.nextElementSibling;
  const q = input.value.trim();
  if (q.length < 2) { box.innerHTML = ''; return; }
  searchTimer = setTimeout(async () => {
    const svc = SERVICE_SLUG === 'food' || SERVICE_SLUG === 'grocery' ? '&service=' + SERVICE_SLUG : '';
    try {
      const j = await (await fetch(ROUTES.products + '?q=' + encodeURIComponent(q) + svc, { headers: { Accept: 'application/json' } })).json();
      box.innerHTML = (j.data || []).slice(0, 10).map((p) => `<button type="button" class="list-group-item list-group-item-action py-1 small" onclick="${prefix}${p.id},${attr(JSON.stringify(p.name))});this.parentNode.innerHTML=''">${esc(p.name)} <span class="text-muted">· ${PCD.money(p.price)}</span></button>`).join('') || '<div class="list-group-item small text-muted">No match</div>';
    } catch (e) { box.innerHTML = ''; }
  }, 250);
}
function pickTierProduct(i, id, name) {
  const t = draft.sections[selectedIdx].config.tiers[i];
  t.product_ids = t.product_ids || [];
  t.product_names = t.product_names || {};
  if (!t.product_ids.includes(id)) t.product_ids.push(id);
  t.product_names[id] = name;
  touch(true); renderInspector();
}
function removeTierProduct(i, k) { draft.sections[selectedIdx].config.tiers[i].product_ids.splice(k, 1); touch(true); renderInspector(); }
function pickHeroProduct(i, id, name) {
  const cd = draft.sections[selectedIdx].config.cards[i];
  cd.redirect_id = id; cd.redirect_label = name;
  touch(true); renderInspector();
}
function addInfo() { draft.sections[selectedIdx].config.items = (draft.sections[selectedIdx].config.items || []).concat([{ icon: 'verified', label: 'New promise' }]); touch(true); renderInspector(); }

/* hand-picked ids are edited as text, stored as an array */
function syncManualIds() {
  draft.sections.forEach((s) => {
    if (typeof s.config.manual_product_ids_text === 'string') {
      s.config.manual_product_ids = s.config.manual_product_ids_text.split(/[,\s]+/).map(Number).filter(Boolean);
    } else if (Array.isArray(s.config.manual_product_ids) && s.config.manual_product_ids_text === undefined) {
      s.config.manual_product_ids_text = s.config.manual_product_ids.join(', ');
    }
  });
}

/* ===================================================================== */
/*  Real preview                                                           */
/* ===================================================================== */
function refreshPreview(immediate) {
  clearTimeout(previewTimer);
  previewTimer = setTimeout(loadPreview, immediate ? 0 : 450);
}

async function loadPreview() {
  const seq = ++previewSeq;
  syncManualIds();
  $('pvState').textContent = 'Loading…';
  if (!lastPayload) $('pvBody').innerHTML = '<div class="p-3"><div class="hb-skel mb-2" style="height:120px"></div><div class="hb-skel mb-2" style="height:70px"></div><div class="hb-skel" style="height:170px"></div></div>';
  const loc = $('pvLocation').value.split(',');
  try {
    const res = await fetch(ROUTES.preview, {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': ROUTES.csrf },
      body: JSON.stringify({ draft: assembleDraft(), tab: curTab, platform: $('pvPlatform').value, lat: loc[0] || null, lng: loc[1] || null }),
    });
    if (seq !== previewSeq) return;
    if (!res.ok) throw new Error('HTTP ' + res.status);
    lastPayload = await res.json();
    $('pvState').textContent = 'Live data · ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    renderPhone();
  } catch (e) {
    if (seq !== previewSeq) return;
    $('pvState').textContent = 'Preview failed';
    if (!lastPayload) $('pvBody').innerHTML = '<div class="p-4 text-center text-danger small">Could not load the preview. Check your connection and press ↻.</div>';
  }
}

const SERVICE_TABS = [['grocery', 'Quick'], ['food', 'Food'], ['parcel', 'Ride & Parcel'], ['services', 'Services']];

function renderHeader() {
  const eh = effHeader();
  const bg = eh.bg || '#059669', fg = eh.text_color || '#fff';
  const tabs = SERVICE_TABS.map(([slug, name]) => {
    const on = slug === SERVICE_SLUG;
    return `<span style="background:${on ? '#fff' : 'rgba(255,255,255,.3)'};color:${on ? (eh.tab_active_text_color || bg) : (eh.tab_text_color || fg)};font-size:10px;font-weight:800;padding:3px 9px;border-radius:10px 10px 0 0;">${name}</span>`;
  }).join('');
  $('pvHeader').innerHTML = `
    <div style="padding:10px 12px 10px;color:${fg};background:${bg}${eh.image ? ` url('${esc(eh.image)}') center / cover` : ''};">
      <div style="display:flex;gap:4px;margin-bottom:8px;">${tabs}</div>
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
        <div><div style="font-size:9px;opacity:.9;">Deliver to <span style="background:rgba(255,255,255,.25);padding:1px 6px;border-radius:99px;font-weight:800;">${esc(eh.eta_label || '')}</span></div>
        <div style="font-size:13px;font-weight:900;">Your location ▾</div></div>
        <div style="display:flex;gap:6px;"><span style="width:26px;height:26px;border-radius:50%;background:rgba(255,255,255,.22);display:inline-flex;align-items:center;justify-content:center;font-size:11px;">🛍️</span><span style="width:26px;height:26px;border-radius:50%;background:rgba(255,255,255,.22);display:inline-flex;align-items:center;justify-content:center;font-size:11px;">👤</span></div>
      </div>
      <div style="background:#fff;color:#64748b;border-radius:14px;padding:7px 11px;font-size:11px;font-weight:600;">🔍 Search products, dishes &amp; more…</div>
      ${draft.home_type === 'category_wise' ? `<div class="hb-rail" style="margin-top:8px;padding-bottom:0;">${draft.tabs.filter((t) => t.active !== false).map((t) => `<span style="flex:none;font-size:10px;font-weight:800;padding:3px 9px;border-radius:99px;cursor:pointer;${t.key === curTab ? 'background:#fff;color:' + bg + ';' : 'background:rgba(255,255,255,.25);color:' + fg + ';'}" onclick="switchTab('${t.key}');renderTabs()">${esc(tabLabel(t))}</span>`).join('')}</div>` : ''}
    </div>`;
}

const img = (url, w, h, r, extra) => url
  ? `<img src="${esc(url)}" alt="" loading="lazy" style="width:${w};height:${h};object-fit:cover;border-radius:${r}px;display:block;${extra || ''}" onerror="this.style.visibility='hidden'">`
  : `<div style="width:${w};height:${h};border-radius:${r}px;background:linear-gradient(135deg,#f1f5f9,#e2e8f0);${extra || ''}"></div>`;

function secHead(s, accent) {
  if (!s.title && !s.badge) return '';
  const fg = s.text_color || '#0f172a';
  return `<div style="display:flex;justify-content:space-between;align-items:flex-end;margin:0 2px 8px;">
    <div><div style="display:flex;align-items:center;gap:6px;"><strong style="font-size:14px;color:${fg};letter-spacing:-.2px;">${esc(s.title)}</strong>${s.badge ? `<span style="background:${accent};color:#fff;font-size:8.5px;font-weight:900;padding:2px 6px;border-radius:99px;">${esc(s.badge)}</span>` : ''}</div>${s.subtitle ? `<div style="font-size:10.5px;color:#64748b;">${esc(s.subtitle)}</div>` : ''}</div>
    ${s.view_all !== false ? `<span style="font-size:10.5px;font-weight:800;color:${accent};">See All ›</span>` : ''}
  </div>`;
}

function empty(msg) { return `<div style="padding:16px 8px;text-align:center;font-size:10.5px;color:#94a3b8;border:1.5px dashed #e2e8f0;border-radius:12px;">${esc(msg)}</div>`; }

const ANIM_IN_OPTIONS = [['none', 'No entrance'], ['fade', 'Fade in'], ['slide_left', 'Slide from left'], ['slide_right', 'Slide from right'], ['slide_up', 'Slide from bottom'], ['slide_down', 'Slide from top'], ['zoom', 'Zoom in'], ['bounce', 'Bounce in'], ['rotate', 'Rotate in'], ['flip', 'Flip in (3D)'], ['drop', 'Drop in'], ['blur_in', 'Blur into focus'], ['swing', 'Swing in'], ['wipe', 'Reveal (wipe)']];
const ANIM_LOOP_OPTIONS = [['none', 'Still'], ['float', 'Float up & down'], ['pulse', 'Pulse'], ['wiggle', 'Wiggle'], ['sway', 'Sway'], ['shimmer', 'Shimmer'], ['spin', 'Spin'], ['bounce', 'Bounce'], ['heartbeat', 'Heartbeat'], ['tada', 'Tada'], ['blink', 'Blink'], ['glow', 'Glow pulse'], ['rubber', 'Rubber band']];
const ANIM_EASE = { smooth: 'cubic-bezier(.22,1,.36,1)', bounce: 'cubic-bezier(.34,1.56,.64,1)', linear: 'linear' };
/** Adds _delay (ms) to each item: its own delay, or right after the previous animated one. */
function withDelays(list) {
  let prevEnd = 0;
  return list.map((l) => { const d = l.anim_after_prev ? prevEnd : (Number(l.anim_delay_ms) || 0); if (l.anim_in && l.anim_in !== 'none') prevEnd = d + (Number(l.anim_in_ms) || 600); return Object.assign({}, l, { _delay: d }); });
}
function animCssFor(l) {
  if (!heroPlay) return '';
  const parts = [];
  if (l.anim_in && l.anim_in !== 'none') parts.push(`ha-in-${l.anim_in} ${Number(l.anim_in_ms) || 600}ms ${ANIM_EASE[l.easing] || ANIM_EASE.smooth} ${Number(l._delay) || 0}ms both`);
  if (l.anim_loop && l.anim_loop !== 'none') parts.push(`ha-loop-${l.anim_loop} ${Number(l.anim_loop_ms) || 2200}ms ease-in-out ${(Number(l._delay) || 0) + (Number(l.anim_in_ms) || 600)}ms infinite ${['spin', 'shimmer'].includes(l.anim_loop) ? 'normal' : 'alternate'}`);
  return parts.length ? `animation:${parts.join(',')};` : '';
}
/** Pre-made text styles: one click fills the style fields of a text layer. */
const TEXT_STYLE_KEYS = ['color', 'font_weight', 'stroke_color', 'stroke_width', 'shadow_color', 'shadow_blur', 'shadow_x', 'shadow_y', 'glow_color', 'glow_blur', 'grad_from', 'grad_to', 'text_bg', 'text_bg_radius', 'letter_spacing', 'uppercase', 'italic'];
const TEXT_PRESETS = [
  { name: 'Bold Sale', css: 'color:#fff;font-weight:900;text-shadow:0 2px 5px rgba(0,0,0,.45);', set: { color: '#FFFFFF', font_weight: 900, shadow_color: '#00000073', shadow_blur: 6, shadow_y: 3 } },
  { name: 'Outline Pop', css: 'color:#fff;font-weight:900;-webkit-text-stroke:1.5px #111827;paint-order:stroke fill;', set: { color: '#FFFFFF', font_weight: 900, stroke_color: '#111827', stroke_width: 3 } },
  { name: 'Neon Glow', css: 'color:#fff;font-weight:800;text-shadow:0 0 6px #22d3ee,0 0 14px #22d3ee;', set: { color: '#FFFFFF', font_weight: 800, glow_color: '#22D3EE', glow_blur: 10 } },
  { name: 'Gold', css: 'font-weight:900;background:linear-gradient(#FDE68A,#D97706);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;', set: { color: '#FFFFFF', font_weight: 900, grad_from: '#FDE68A', grad_to: '#D97706', shadow_color: '#00000059', shadow_blur: 4, shadow_y: 2 } },
  { name: 'Fire', css: 'font-weight:900;background:linear-gradient(#FEF08A,#EF4444);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;', set: { color: '#FFFFFF', font_weight: 900, grad_from: '#FEF08A', grad_to: '#EF4444' } },
  { name: 'Sticker', css: 'color:#111827;font-weight:900;background:#FACC15;padding:2px 10px;border-radius:8px;text-transform:uppercase;', set: { color: '#111827', font_weight: 900, text_bg: '#FACC15', text_bg_radius: 10, uppercase: true } },
  { name: 'Ribbon', css: 'color:#fff;font-weight:800;background:#DC2626;padding:2px 10px;border-radius:4px;letter-spacing:1px;text-transform:uppercase;', set: { color: '#FFFFFF', font_weight: 800, text_bg: '#DC2626', text_bg_radius: 4, letter_spacing: 1.5, uppercase: true } },
  { name: 'Glass', css: 'color:#fff;font-weight:700;background:rgba(255,255,255,.28);padding:2px 10px;border-radius:12px;', set: { color: '#FFFFFF', font_weight: 700, text_bg: '#FFFFFF47', text_bg_radius: 14 } },
  { name: '3D Retro', css: 'color:#FDE047;font-weight:900;text-shadow:2px 2px 0 #7C2D12;', set: { color: '#FDE047', font_weight: 900, shadow_color: '#7C2D12', shadow_blur: 0, shadow_x: 3, shadow_y: 3 } },
  { name: 'Comic', css: 'color:#fff;font-weight:900;font-style:italic;-webkit-text-stroke:2px #1E3A8A;paint-order:stroke fill;text-shadow:2px 2px 0 #1E3A8A;', set: { color: '#FFFFFF', font_weight: 900, italic: true, stroke_color: '#1E3A8A', stroke_width: 3, shadow_color: '#1E3A8A', shadow_blur: 0, shadow_x: 3, shadow_y: 3 } },
  { name: 'Elegant', css: 'color:#fff;font-weight:500;letter-spacing:3px;text-transform:uppercase;', set: { color: '#FFFFFF', font_weight: 500, letter_spacing: 4, uppercase: true } },
  { name: 'Clean Dark', css: 'color:#111827;font-weight:800;', set: { color: '#111827', font_weight: 800 } },
];
function applyTextPreset(i, idx) {
  const L = draft.sections[selectedIdx].config.layers[i];
  TEXT_STYLE_KEYS.forEach((k) => { delete L[k]; });
  L.align = L.align || 'center';
  Object.assign(L, TEXT_PRESETS[idx].set);
  touch(false); renderInspector();
}
const cqw = (px) => ((Number(px) || 0) / 336 * 100).toFixed(2) + 'cqw';
function textHtml(l) {
  const sh = [];
  if (Number(l.shadow_blur) || Number(l.shadow_x) || Number(l.shadow_y)) sh.push(`${cqw(l.shadow_x)} ${cqw(l.shadow_y)} ${cqw(l.shadow_blur)} ${l.shadow_color || 'rgba(0,0,0,.4)'}`);
  if (Number(l.glow_blur)) { sh.push(`0 0 ${cqw(l.glow_blur)} ${l.glow_color || '#fff'}`); sh.push(`0 0 ${cqw(Number(l.glow_blur) * 2)} ${l.glow_color || '#fff'}`); }
  let css = `font-size:${cqw(l.font_size || 18)};font-weight:${l.font_weight || 800};line-height:1.15;letter-spacing:${cqw(l.letter_spacing)};white-space:pre-wrap;color:${l.color || '#fff'};`;
  if (l.uppercase) css += 'text-transform:uppercase;';
  if (l.italic) css += 'font-style:italic;';
  if (sh.length) css += `text-shadow:${sh.join(',')};`;
  if (Number(l.stroke_width)) css += `-webkit-text-stroke:${cqw(Number(l.stroke_width) * 2)} ${l.stroke_color || '#000'};paint-order:stroke fill;`;
  if (l.grad_from && l.grad_to) css += `background:linear-gradient(180deg,${l.grad_from},${l.grad_to});-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;`;
  const inner = l.text_bg ? `<span style="display:inline-block;padding:${cqw((Number(l.font_size) || 18) * 0.25)} ${cqw((Number(l.font_size) || 18) * 0.7)};background:${l.text_bg};border-radius:${cqw(l.text_bg_radius)};${css}">${esc(l.text || '')}</span>` : `<span style="${css}">${esc(l.text || '')}</span>`;
  return `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:${l.align === 'left' ? 'flex-start' : (l.align === 'right' ? 'flex-end' : 'center')};text-align:${l.align || 'center'};">${inner}</div>`;
}
function fxCss(l) {
  const f = [];
  if (Number(l.fx_shadow_blur) || Number(l.fx_shadow_x) || Number(l.fx_shadow_y)) f.push(`drop-shadow(${cqw(l.fx_shadow_x)} ${cqw(l.fx_shadow_y)} ${cqw(l.fx_shadow_blur / 2)} ${l.fx_shadow_color || 'rgba(0,0,0,.55)'})`);
  if (Number(l.fx_glow_blur)) f.push(`drop-shadow(0 0 ${cqw(l.fx_glow_blur / 2)} ${l.fx_glow_color || '#fff'})`);
  if (Number(l.fx_blur)) f.push(`blur(${cqw(l.fx_blur)})`);
  return f.length ? `filter:${f.join(' ')};` : '';
}
function heroCanvasHtml(s, accent, big) {
  const c = s.config || {};
    const layers = c.layers || [];
    const asp = String(c.aspect || '16:9').replace(':', '/');
    const si = draft.sections.findIndex((x) => x.id === s.id);
    const EASE = { smooth: 'cubic-bezier(.22,1,.36,1)', bounce: 'cubic-bezier(.34,1.56,.64,1)', linear: 'linear' };
    const body = (l) => {
      const url = l.media ? mediaUrl(l.media) : '';
      if (l.type === 'text') return textHtml(l);
      if (l.type === 'shape') return `<div style="width:100%;height:100%;background:${l.fill || '#fff'};border-radius:${l.shape === 'circle' ? '50%' : (l.shape === 'pill' ? '999px' : (Number(l.radius) || 12) + 'px')};${Number(l.border_width) && l.border_color ? `border:${l.border_width}px solid ${l.border_color};` : ''}"></div>`;
      if (l.type === 'card') return `<div style="width:100%;height:100%;background:${l.fill || '#fff'};border-radius:${(Number(l.radius) || 14)}px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 4px 10px rgba(0,0,0,.15);"><div style="padding:3px;text-align:center;font-size:3.4cqw;font-weight:800;color:${l.color || '#8A1C1C'};white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(l.title || '')}</div><div style="flex:1;min-height:0;padding:2px 4px;">${url ? `<img src="${esc(url)}" alt="" style="width:100%;height:100%;object-fit:contain;">` : ''}</div>${l.pill ? `<div style="background:${l.border_color || '#7A1010'};color:#fff;text-align:center;font-size:3.1cqw;font-weight:800;padding:.6cqw;">${esc(l.pill)}</div>` : ''}</div>`;
      if (l.type === 'lottie') return `<div style="width:100%;height:100%;border:1.5px dashed rgba(255,255,255,.7);border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:3cqw;font-weight:800;text-align:center;">✨ Lottie<br>plays in the app</div>`;
      return url ? `<img src="${esc(url)}" alt="" draggable="false" style="width:100%;height:100%;object-fit:${l.fit || 'contain'};">` : '<div style="width:100%;height:100%;border:1.5px dashed rgba(255,255,255,.7);border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:10px;">🖼️</div>';
    };
    const animCss = (l) => {
      if (!heroPlay) return '';
      const parts = [];
      if (l.anim_in && l.anim_in !== 'none') parts.push(`ha-in-${l.anim_in} ${Number(l.anim_in_ms) || 600}ms ${EASE[l.easing] || EASE.smooth} ${Number(l._delay) || 0}ms both`);
      if (l.anim_loop && l.anim_loop !== 'none') parts.push(`ha-loop-${l.anim_loop} ${Number(l.anim_loop_ms) || 2200}ms ease-in-out ${(Number(l._delay) || 0) + (Number(l.anim_in_ms) || 600)}ms infinite ${['spin', 'shimmer'].includes(l.anim_loop) ? 'normal' : 'alternate'}`);
      return parts.length ? `animation:${parts.join(',')};` : '';
    };
    let prevEnd = 0;
    const calc = layers.map((l) => { const d = l.anim_after_prev ? prevEnd : (Number(l.anim_delay_ms) || 0); if (l.anim_in && l.anim_in !== 'none') prevEnd = d + (Number(l.anim_in_ms) || 600); return Object.assign({}, l, { _delay: d }); });
    return `<div data-lcanvas data-sec="${si}" style="container-type:inline-size;position:relative;aspect-ratio:${asp};background:${c.background_color || accent};border-radius:${Number(c.radius) || 0}px;overflow:hidden;user-select:none;">
      ${calc.map((l, i) => l.visible === false ? '' : `<div data-layer="${i}" style="position:absolute;left:${Number(l.x) || 0}%;top:${Number(l.y) || 0}%;width:${Number(l.w) || 10}%;height:${Number(l.h) || 10}%;transform:rotate(${Number(l.rotation) || 0}deg);opacity:${(l.opacity ?? 100) / 100};cursor:move;${i === layerSel && si === selectedIdx ? 'outline:2px dashed #38bdf8;outline-offset:1px;' : ''}">
        <div style="width:100%;height:100%;pointer-events:none;${animCss(l)}"><div style="width:100%;height:100%;${fxCss(l)}">${body(l)}</div></div>
        ${i === layerSel && si === selectedIdx ? `<span data-lresize style="position:absolute;right:-7px;bottom:-7px;width:${big ? 16 : 12}px;height:${big ? 16 : 12}px;border-radius:50%;background:#2563eb;border:2px solid #fff;cursor:nwse-resize;"></span>${big ? '<span data-lrotate style="position:absolute;left:50%;top:-26px;margin-left:-8px;width:16px;height:16px;border-radius:50%;background:#10b981;border:2px solid #fff;cursor:grab;" title="Rotate"></span><span style="position:absolute;left:50%;top:-11px;width:1px;height:11px;background:#10b981;"></span>' : ''}` : ''}</div>`).join('')}
    </div>`;
}

function renderSectionBody(s, accent) {
  const items = s.items || [];
  const c = s.config || {};
  const k = meta(s.type).kind;
  const cols = Number(c.columns || 4);

  if (s.type === 'hero_carousel' || s.type === 'offers_banner') {
    if (!items.length) return empty('No pictures yet — add some in the panel on the left →');
    const first = items[0];
    const peek = c.carousel_style === 'peek' || c.carousel_style === 'card';
    const sz = c.banner_size || 'auto';
    const hPx = sz === 'compact' ? 98
      : sz === 'medium' ? 148
      : sz === 'large' ? 168
      : sz === 'tall' ? 218
      : sz === 'custom' ? Math.max(70, Math.min(280, Math.round((Number(c.banner_height) || 160) * 0.78)))
      : 132;
    const rad = c.carousel_style === 'full_width' ? 0 : 16;
    if (c.carousel_style === '360') {
      // True 3D turntable, like the app: the pictures sit on a cylinder that keeps turning.
      const n = items.length;
      const itemW = 168;
      const R = n >= 3 ? Math.round(itemW / (2 * Math.tan(Math.PI / n)) * 1.15) : Math.round(itemW * 0.7);
      const secs = Math.max(1.5, Number(c.speed_ms || 3500) / 1000) * n;
      return `<div style="position:relative;height:${hPx + 26}px;perspective:900px;overflow:hidden;">
        <div style="position:absolute;left:50%;top:6px;width:0;height:${hPx}px;transform-style:preserve-3d;animation:hb360 ${secs}s linear infinite;">
          ${items.map((it, i) => `<div style="position:absolute;left:${-itemW / 2}px;top:0;width:${itemW}px;height:${hPx}px;transform:rotateY(${(360 / n) * i}deg) translateZ(${R}px);backface-visibility:hidden;border-radius:14px;overflow:hidden;box-shadow:0 6px 16px rgba(0,0,0,.22);">${img(it.image, '100%', '100%', 0)}</div>`).join('')}
        </div>
        <div style="position:absolute;left:0;right:0;bottom:2px;text-align:center;font-size:9px;font-weight:800;color:#64748b;">360° · turns by itself in the app</div>
      </div>`;
    }
    return `<div style="position:relative;">
      <div style="display:flex;gap:8px;overflow:hidden;">
        <div style="flex:none;width:${peek ? '86%' : '100%'};position:relative;">${img(first.image, '100%', hPx + 'px', rad)}
          ${first.title ? `<div style="position:absolute;left:10px;bottom:10px;right:10px;color:#fff;text-shadow:0 1px 6px rgba(0,0,0,.55);font-weight:900;font-size:14px;">${esc(first.title)}</div>` : ''}</div>
        ${peek && items[1] ? `<div style="flex:none;width:86%;">${img(items[1].image, '100%', hPx + 'px', 16)}</div>` : ''}
      </div>
      <div style="display:flex;justify-content:center;gap:4px;margin-top:6px;">${items.slice(0, 5).map((_, i) => `<span style="width:${i ? 5 : 14}px;height:5px;border-radius:99px;background:${i ? '#cbd5e1' : accent};"></span>`).join('')}</div>
    </div>`;
  }
  if (s.type === 'bento_collage') {
    const a = items[0] || {}, b = items[1] || {}, d = items[2] || {};
    const tile = (it, h, tint) => `<div style="position:relative;border-radius:16px;overflow:hidden;height:${h}px;background:${tint};">${it.image ? img(it.image, '100%', '100%', 0) : ''}<div style="position:absolute;left:8px;bottom:6px;font-weight:900;font-size:11px;color:${it.image ? '#fff' : '#0f172a'};${it.image ? 'text-shadow:0 1px 5px rgba(0,0,0,.6);' : ''}">${esc(it.title || '')}</div></div>`;
    return `<div style="display:grid;grid-template-columns:1.15fr 1fr;gap:8px;">${tile(a, 150, '#fef3c7')}<div style="display:grid;gap:8px;">${tile(b, 71, '#dbeafe')}${tile(d, 71, '#fce7f3')}</div></div>`;
  }
  if (s.type === 'info_strip') {
    const list = (items.length ? items : (c.items || []));
    return `<div style="display:flex;justify-content:space-around;gap:4px;border:1.5px solid #e5e7eb;border-radius:14px;padding:8px 4px;background:#fff;">${list.map((i) => `<span style="font-size:9.5px;font-weight:800;color:#0f172a;text-align:center;">${i.icon === 'bolt' ? '⚡' : i.icon === 'verified' ? '✔️' : '🏷️'} ${esc(i.label)}</span>`).join('')}</div>`;
  }
  if (s.type === 'tile_grid') {
    if (!items.length) return empty('No tiles yet.');
    return `<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">${items.slice(0, 4).map((i) => `<div style="position:relative;border-radius:14px;overflow:hidden;height:80px;background:#eef2ff;">${img(i.image, '100%', '100%', 0)}<span style="position:absolute;left:6px;bottom:6px;background:${accent};color:#fff;font-size:9px;font-weight:900;padding:2px 7px;border-radius:99px;">${esc(i.title || i.tag || 'Offer')}</span></div>`).join('')}</div>`;
  }
  if (s.type === 'explore_aisles') {
    if (!items.length) return empty('No categories mapped to this service yet.');
    const tints = ['#fef9e7', '#eef6ff', '#f1fbf4', '#fdf2f8', '#f5f3ff', '#fff7ed'];
    return `<div class="hb-rail">${items.map((i, n) => `<div style="flex:none;width:118px;background:${tints[n % 6]};border:1.5px solid #e5e7eb;border-radius:18px;padding:8px;text-align:center;"><div style="background:#fff;border-radius:12px;height:74px;display:flex;align-items:center;justify-content:center;overflow:hidden;">${i.image ? img(i.image, '100%', '100%', 0, 'object-fit:contain;') : '🛒'}</div><div style="font-size:11px;font-weight:900;margin:6px 0 4px;color:#0f172a;line-height:1.15;">${esc(i.name)}</div><div style="background:#fff;border-radius:99px;font-size:9.5px;font-weight:900;color:${accent};padding:3px 0;">Explore →</div></div>`).join('')}</div>`;
  }
  if (s.type === 'category_group') {
    if (!items.length) return empty('No categories yet.');
    return items.slice(0, 4).map((i) => `<div style="margin-bottom:8px;"><div style="font-size:11.5px;font-weight:900;margin-bottom:4px;">${esc(i.name)}</div><div class="hb-rail">${(i.children || []).slice(0, 6).map((ch) => `<span style="flex:none;border:1.5px solid #e5e7eb;border-radius:99px;padding:3px 9px;font-size:10px;font-weight:700;background:#fff;">${esc(ch.name)}</span>`).join('') || '<span style="font-size:10px;color:#94a3b8;">No sub-categories</span>'}</div></div>`).join('');
  }
  if (k === 'category') {
    if (!items.length) return empty(s.type === 'subcategories' ? 'No sub-categories found for this category yet.' : (SERVICE_SLUG === 'food' ? 'No active cuisines yet.' : 'No categories mapped to this service yet.'));
    const scroll = c.layout === 'scroll' || c.layout === 'rail' || (s.type === 'subcategories' && !c.layout);
    const tile = (i) => `<div style="${scroll ? 'flex:none;width:72px;' : ''}text-align:center;"><div style="aspect-ratio:1/0.92;border-radius:12px;overflow:hidden;background:#fff;border:1px solid #e2e8f0;padding:5px;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 5px rgba(0,0,0,.04);">${i.image ? img(i.image, '100%', '100%', 0, 'object-fit:contain;') : '🛒'}</div>${c.show_names === false ? '' : `<div style="font-size:9.5px;font-weight:700;margin-top:4px;line-height:1.15;color:#1e293b;">${esc(i.name)}</div>`}</div>`;
    return scroll ? `<div class="hb-rail">${items.map(tile).join('')}</div>`
      : `<div style="display:grid;grid-template-columns:repeat(${cols},1fr);gap:8px;">${items.map(tile).join('')}</div>`;
  }
  if (s.type === 'brand_hero') {
    const b = items[0] || { name: 'Brand Store', product_count: 0, bg_color: c.bg_color || '#0F766E', text_color: c.text_color || '#FFFFFF' };
    return `<div style="border-radius:18px;padding:16px;background:${esc(b.bg_color || '#0F766E')};color:${esc(b.text_color || '#FFFFFF')};display:flex;align-items:center;gap:12px;">
      <div style="width:52px;height:52px;border-radius:14px;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;flex:none;">${b.logo ? img(b.logo, '80%', '80%', 0, 'object-fit:contain;') : '<span style="font-size:20px;">🏪</span>'}</div>
      <div style="min-width:0;flex:1;"><div style="font-size:15px;font-weight:900;">${esc(b.name)}</div><div style="font-size:10px;opacity:.85;">${b.product_count || 0} products</div></div>
    </div>`;
  }
  if (s.type === 'brands_row') {
    if (!items.length) return empty('No brands yet.');
    return `<div class="hb-rail">${items.map((b) => `<div style="flex:none;width:58px;height:58px;border:1.5px solid #e5e7eb;border-radius:${c.shape === 'square' ? 12 : 99}px;display:flex;align-items:center;justify-content:center;background:#fff;overflow:hidden;">${b.logo ? img(b.logo, '78%', '78%', 0, 'object-fit:contain;') : `<span style="font-size:9px;font-weight:800;">${esc(b.name)}</span>`}</div>`).join('')}</div>`;
  }
  if (s.type === 'gift_tiers') {
    const THEME = {
      yellow: ['linear-gradient(135deg,#FFFDF0,#FFF5C2,#FFE27A)', '#F1CA55', '#4C3200', '#F59E0B'],
      pink:   ['linear-gradient(135deg,#FFF5F9,#FFDCEB,#FFB8D4)', '#F497BC', '#8C001A', '#EC4899'],
      green:  ['linear-gradient(135deg,#F2FFF5,#D6FDE0,#9AF4A6)', '#6EE082', '#0E6018', '#10B981'],
      purple: ['linear-gradient(135deg,#FAF5FF,#EDE0FF,#D4B0FF)', '#B888F8', '#4C1D95', '#8B5CF6'],
      blue:   ['linear-gradient(135deg,#F0F9FF,#D4EEFE,#8CD6FC)', '#56C2F6', '#0C4A6E', '#0EA5E9'],
    };
    const tiers = items;
    if (tiers.length && tiers[0].products === undefined) {
      return `<div style="border:1.5px solid ${accent}55;border-radius:16px;padding:9px;background:${accent}12;font-size:10.5px;font-weight:900;">🎁 Old-style slabs — save this section once to convert them, then add items to each slab.</div>`;
    }
    const t0 = tiers[0] || { products: [], min_amount: 499, offer_price: 1 };
    const isGold = c.header_icon_type === 'gold_coin';
    const coinGrad = isGold ? 'linear-gradient(135deg,#FEF9C3,#F59E0B,#B45309)' : 'linear-gradient(135deg,#FFFFFF,#CBD5E1,#64748B)';
    const design = s.product_card_design || {};
    const giftSvg = `<svg width="54" height="44" viewBox="0 0 98 82" style="display:block;margin:0 auto;"><path d="M47 28 C27 2,10 10,18 25 C24 34,37 31,47 30 Z" fill="#fff"/><path d="M51 28 C71 2,88 10,80 25 C74 34,61 31,51 30 Z" fill="#e2e8f0"/><rect x="10" y="30" width="78" height="15" rx="3" fill="#1D68FF"/><rect x="14" y="45" width="70" height="37" fill="#0048E8"/><rect x="41" y="30" width="16" height="52" fill="#f8fafc"/></svg>`;
    const range0 = `₹${Math.round(t0.min_amount || 0)}${t0.max_amount ? '–₹' + Math.round(t0.max_amount) : '+'}`;
    return `<div style="background:${c.background_color || '#fff'};padding:8px 0;">
      <div style="display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:10px;">
        ${c.show_wings !== false ? '<div style="flex:1;height:1.5px;background:linear-gradient(90deg,transparent,#111827);"></div>' : ''}
        <span style="font-weight:900;font-size:17px;color:#fff;-webkit-text-stroke:1.4px #111827;text-shadow:0 2px 0 #111827;letter-spacing:.4px;">${esc((c.header_title ?? 'GIFT AT').toUpperCase())}</span>
        <span style="width:28px;height:28px;border-radius:50%;background:${coinGrad};border:1.5px solid ${isGold ? '#B45309' : '#475569'};display:inline-flex;align-items:center;justify-content:center;font-size:10px;font-weight:900;color:${isGold ? '#78350F' : '#1E293B'};box-shadow:0 2px 4px rgba(0,0,0,.25);">${esc(c.header_badge_text ?? '₹1')}</span>
        ${c.show_wings !== false ? '<div style="flex:1;height:1.5px;background:linear-gradient(270deg,transparent,#111827);"></div>' : ''}
      </div>
      <div style="display:grid;grid-template-columns:repeat(${Math.min(3, Math.max(1, tiers.length))},1fr);gap:6px;margin-bottom:10px;">
        ${tiers.slice(0, 3).map((t, i) => {
          const th = THEME[t.theme] || THEME[['yellow', 'pink', 'green'][i % 3]];
          const rng = `₹${Math.round(t.min_amount || 0)}${t.max_amount ? '–₹' + Math.round(t.max_amount) : '+'}`;
          return `<div style="background:${th[0]};border:1.5px solid ${i === 0 ? th[3] : th[1]};border-radius:14px;padding:7px 4px 0;text-align:center;box-shadow:${i === 0 ? '0 4px 10px ' + th[3] + '38' : '0 2px 5px rgba(0,0,0,.06)'};overflow:hidden;">
            <div style="font-size:7.5px;font-weight:800;color:#1e293b;letter-spacing:.4px;">SHOP FOR</div>
            <div style="font-size:11px;font-weight:900;color:${th[2]};line-height:1.25;">${rng}</div>
            <div style="font-size:7px;font-weight:700;color:#334155;margin-bottom:4px;">&amp; GET GIFT AT ₹${Math.round(t.offer_price || 1)}</div>
            ${giftSvg}
          </div>`;
        }).join('')}
      </div>
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
        <div><div style="font-size:11px;font-weight:800;color:#0f172a;">Eligible Gifts • ${range0}</div><div style="font-size:9.5px;font-weight:600;color:#b45309;">Shop ${range0} to unlock at ₹${Math.round(t0.offer_price || 1)}</div></div>
        <span style="background:#d1fae5;color:#047857;font-size:9.5px;font-weight:800;padding:3px 8px;border-radius:99px;">View all ›</span>
      </div>
      ${(t0.products || []).length ? `<div class="hb-rail">${t0.products.map((p) => PCD.card(design, { ...p, price: p.gift_offer_price ?? 1, mrp: p.original_price ?? p.mrp }, { width: 112 })).join('')}</div>` : '<div style="font-size:10px;color:#64748b;">Add items to the first slab to see them here.</div>'}
    </div>`;
  }
  if (s.type === 'deals_hero') {
    const h = items[0] || c;
    return `<div style="border-radius:18px;padding:18px 12px;text-align:center;background:linear-gradient(180deg,${h.bg_color || '#BFDBFE'},${h.bg_color2 || '#FFFFFF'});">
      ${h.banner_image ? img(h.banner_image, '100%', 84, 12, 'object-fit:contain;') : `<div style="font-size:20px;font-weight:900;color:${h.accent_color || '#2563EB'};letter-spacing:.5px;line-height:1.05;">${esc(h.title || 'GREAT OFFERS')}</div>`}
      ${h.subtitle ? `<div style="font-size:10px;font-weight:600;color:#475569;margin-top:4px;">${esc(h.subtitle)}</div>` : ''}
    </div>`;
  }
  if (s.type === 'deals_try_new' || s.type === 'deals_best_for_you') {
    if (!items.length) return empty('No restaurants with offers found yet.');
    const card = (r) => `<div style="flex:none;width:${s.type === 'deals_best_for_you' ? 104 : 124}px;">
      <div style="position:relative;height:${s.type === 'deals_best_for_you' ? 84 : 98}px;border-radius:14px;overflow:hidden;background:#f1f5f9;">
        ${r.image ? img(r.image, '100%', '100%', 0) : ''}
        ${r.offer_label ? `<div style="position:absolute;top:0;left:0;right:0;background:rgba(15,23,42,.74);color:#fff;font-size:8px;font-weight:800;padding:3px 5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(r.offer_label)}</div>` : ''}
        <span style="position:absolute;left:5px;bottom:5px;background:#16A34A;color:#fff;font-size:8.5px;font-weight:900;padding:1px 5px;border-radius:99px;">★ ${r.rating ? Number(r.rating).toFixed(1) : 'New'}</span>
      </div>
      <div style="font-size:10.5px;font-weight:800;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(r.name)}</div>
      <div style="font-size:9px;color:#64748b;">⚡ ${esc(r.delivery_time || '25-30 mins')}</div>
    </div>`;
    return `<div class="hb-rail">${items.slice(0, 6).map(card).join('')}</div>`;
  }
  if (s.type === 'deals_daily') {
    if (!items.length) return empty('No daily deal restaurants found yet.');
    return `<div class="hb-rail">${items.slice(0, 5).map((r) => `<div style="flex:none;width:136px;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;background:#fff;text-align:center;">
      <div style="height:82px;background:#f1f5f9;">${r.image ? img(r.image, '100%', '100%', 0) : ''}</div>
      <div style="padding:8px 6px;"><div style="font-size:10px;color:#475569;font-weight:700;">${esc(r.name)}</div><div style="font-size:11px;font-weight:900;color:#0f172a;margin:2px 0;">${esc(r.offer_headline || r.offer_label || 'Special Deal')}</div><div style="font-size:9px;font-weight:800;color:#0f172a;">Order now →</div></div>
    </div>`).join('')}</div>`;
  }
  if (s.type === 'deals_offer_tags') {
    if (!items.length) return empty('No active offers/coupons created yet.');
    const bgMap = { blue: '#DBEAFE', blush: '#FCE7F3', pink: '#FBCFE8', peach: '#FED7AA', purple: '#EDE9FE' };
    const fgMap = { blue: '#1D4ED8', blush: '#B91C1C', pink: '#9D174D', peach: '#7C2D12', purple: '#5B21B6' };
    return `<div style="border-top:1px solid #cbd5e1;padding-top:0;"><div class="hb-rail">${items.slice(0, 6).map((o) => {
      const bg = o.bg_color || bgMap[o.theme] || '#DBEAFE';
      const fg = o.text_color || fgMap[o.theme] || '#1D4ED8';
      return `<div style="flex:none;width:86px;display:flex;flex-direction:column;align-items:center;">
        <div style="width:1.5px;height:11px;background:#3B82F6;"></div>
        <div style="width:86px;border-radius:12px;padding:12px 6px 8px;text-align:center;background:${esc(bg)};border:1.5px dashed ${esc(fg)}55;box-shadow:0 4px 10px ${esc(fg)}22;">
          <div style="font-size:8.5px;font-weight:700;color:${esc(fg)};">${esc(o.kicker || 'offer')}</div>
          <div style="font-size:12px;font-weight:900;color:${esc(fg)};line-height:1.1;margin-top:2px;">${esc(o.headline || o.title)}</div>
        </div>
      </div>`;
    }).join('')}</div></div>`;
  }
  if (s.type === 'deals_all_restaurants') {
    const block = items[0] || { cuisines: [], restaurants: [] };
    const rests = block.restaurants || [];
    if (!rests.length) return empty('No restaurants with offers found yet.');
    return rests.slice(0, 3).map((r) => `<div style="border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;background:#fff;margin-bottom:8px;">
      <div style="height:92px;background:#f1f5f9;">${r.image ? img(r.image, '100%', '100%', 0) : ''}</div>
      <div style="padding:8px 10px;"><div style="display:flex;justify-content:space-between;align-items:center;"><strong style="font-size:11.5px;">${esc(r.name)}</strong><span style="background:#16A34A;color:#fff;font-size:9px;font-weight:900;padding:1px 6px;border-radius:99px;">★ ${r.rating ? Number(r.rating).toFixed(1) : 'New'}</span></div>
      ${r.offer_label ? `<div style="font-size:9.5px;font-weight:800;color:#2563EB;margin-top:3px;">🏷️ ${esc(r.offer_label)}</div>` : ''}</div>
    </div>`).join('');
  }
  if (s.type === 'hero_canvas') return heroCanvasHtml(s, accent, false);
  if (s.type === 'hero_cards') {
    const cards = withDelays(c.cards || []);
    const aspect = String(c.image_aspect || '16:9');
    const fit = aspect === '16:9' || aspect === 'fit_screen';
    const asp = fit ? '16/9' : aspect.replace(':', '/');
    const bgc = c.background_color || accent;
    const art = c.background_image ? mediaUrl(c.background_image) : '';
    const si = draft.sections.findIndex((x) => x.id === s.id);
    const radius = c.card_radius ?? 14;
    const ink = c.card_title_color || '#8A1C1C', band = c.pill_bg || '#7A1010', bandInk = c.pill_text_color || '#fff';
    const cardBg = c.card_bg || '#FFF5E8';
    const card = (cd, i) => {
      const g = (k, d) => (cd[k] === undefined || cd[k] === null || cd[k] === '' ? d : Number(cd[k]));
      const st = `left:${g('x_percent', 4)}%;top:${g('y_percent', 4)}%;width:${g('width_percent', 40)}%;height:${g('height_percent', 60)}%;`;
      return `<div data-hcard="${i}" style="position:absolute;${st}${animCssFor(cd)}background:${cardBg};border:1.2px solid ${c.card_border || 'rgba(255,255,255,.85)'};border-radius:${radius}px;display:flex;flex-direction:column;overflow:hidden;cursor:move;box-shadow:0 4px 10px rgba(0,0,0,.12);">
        <div style="padding:4px 4px 2px;text-align:center;font-size:9.5px;font-weight:800;color:${ink};white-space:nowrap;overflow:hidden;text-overflow:ellipsis;pointer-events:none;background:${cardBg};">${esc(cd.title || '')}</div>
        <div style="flex:1;min-height:0;padding:2px 4px;pointer-events:none;background:${cardBg};">${cd.image ? `<img src="${esc(mediaUrl(cd.image))}" alt="" style="width:100%;height:100%;object-fit:contain;mix-blend-mode:multiply;" onerror="this.style.visibility='hidden'">` : '<div style="height:100%;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:16px;">🏷️</div>'}</div>
        ${cd.pill ? `<div style="background:linear-gradient(${band},${band}dd);color:${bandInk};text-align:center;font-size:9px;font-weight:800;padding:3px 2px;pointer-events:none;">${esc(cd.pill)}</div>` : ''}
        <span data-hresize="${i}" title="Drag to resize" style="position:absolute;right:2px;top:2px;width:11px;height:11px;border-radius:50%;background:#2563eb;border:2px solid #fff;cursor:nesw-resize;"></span>
      </div>`;
    };
    return `<div data-hcanvas data-sec="${si}" style="position:relative;margin:-4px -10px 0;overflow:hidden;background:${bgc};${fit && art ? '' : 'aspect-ratio:' + asp + ';'}user-select:none;">
      ${art ? `<img src="${esc(art)}" alt="" draggable="false" style="${fit ? 'width:100%;display:block;min-height:110px;' : 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;'}">` : (fit ? '<div style="aspect-ratio:16/9;"></div>' : '')}
      ${cards.map(card).join('')}
    </div>`;
  }
  if (k === 'store') {
    if (!items.length) return empty('No orderable stores near here yet (a store needs at least one available menu item).');
    const design = s.product_card_design || {};
    if (s.type === 'nearby_stores' || s.type === 'restaurant_rail') {
      const isSpotlight = s.type === 'restaurant_rail';
      const bannerCard = (r) => {
        const pic = r.cover_image || r.banner_image || r.image_url || r.image || r.logo;
        const tagImg = r.tag_image || (r.tag && r.tag.image);
        const rating = Number(r.rating || r.average_rating || 0);
        const eta = [r.delivery_time || r.eta || '25-30 mins', r.distance_km != null ? r.distance_km + ' km' : ''].filter(Boolean).join(' · ');
        const cuisines = Array.isArray(r.cuisines) ? r.cuisines.join(' · ') : (r.cuisines || 'Freshly prepared · Fast delivery');
        return `<div style="flex:none;width:214px;overflow:hidden;border-radius:18px;border:1px solid #e2e8f0;background:#fff;box-shadow:0 4px 12px rgba(15,23,42,.07);">
          <div style="position:relative;height:106px;width:100%;overflow:hidden;background:linear-gradient(135deg,${accent}26,#FFF7ED);">
            ${pic ? img(pic, '100%', '100%', 0) : `<div style="display:flex;height:100%;width:100%;align-items:center;justify-content:center;font-size:26px;">🍽️</div>`}
            <div style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.22) 0%,transparent 48%,rgba(2,6,23,.72) 100%);pointer-events:none;"></div>
            <span style="position:absolute;left:8px;top:8px;display:inline-flex;align-items:center;gap:3px;border-radius:99px;border:1px solid rgba(255,255,255,.35);padding:2px 7px;font-size:8px;font-weight:900;letter-spacing:.5px;color:#fff;background:${isSpotlight ? accent + 'EB' : 'rgba(15,23,42,.74)'};">
              <span>${isSpotlight ? '✦' : '📍'}</span><span>${isSpotlight ? 'SPOTLIGHT' : 'NEARBY'}</span>
            </span>
            ${rating > 0 ? `<span style="position:absolute;right:8px;top:8px;display:inline-flex;align-items:center;gap:2px;border-radius:99px;background:#15803d;padding:2px 6px;font-size:9px;font-weight:900;color:#fff;box-shadow:0 1px 3px rgba(0,0,0,.2);"><span style="color:#fde047;">★</span><span>${rating.toFixed(1)}</span></span>` : ''}
            <span style="position:absolute;bottom:7px;left:8px;display:inline-flex;align-items:center;gap:3px;border-radius:99px;background:rgba(255,255,255,.95);padding:2px 8px;font-size:8.5px;font-weight:800;color:#0f172a;">
              <span style="color:${accent};">⚡</span><span>${esc(eta)}</span>
            </span>
            ${tagImg ? `<img src="${esc(tagImg)}" alt="" style="position:absolute;right:6px;bottom:4px;height:40px;width:40px;object-fit:contain;pointer-events:none;filter:drop-shadow(0 2px 4px rgba(0,0,0,.25));">` : ''}
          </div>
          <div style="padding:9px 10px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
              <div style="font-size:12px;font-weight:900;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(r.name)}</div>
              <span style="flex:none;border-radius:99px;padding:2px 7px;font-size:8.5px;font-weight:800;background:${accent}18;color:${accent};">Menu ›</span>
            </div>
            <div style="margin-top:3px;font-size:9.5px;font-weight:600;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(cuisines)}</div>
          </div>
        </div>`;
      };
      return `<div class="hb-rail">${items.map(bannerCard).join('')}</div>`;
    }
    const row = (r) => {
      const tagImg = r.tag_image || (r.tag && r.tag.image);
      return `<div style="position:relative;border:1.5px solid #e5e7eb;border-radius:16px;padding:9px;background:#fff;margin-bottom:8px;">
        ${tagImg ? `<img src="${esc(tagImg)}" alt="" style="position:absolute;right:6px;top:6px;height:40px;width:40px;object-fit:contain;pointer-events:none;">` : ''}
        <div style="display:flex;gap:9px;align-items:center;${tagImg ? 'padding-right:42px;' : ''}"><div style="width:48px;height:48px;border-radius:12px;overflow:hidden;background:${accent}1f;display:flex;align-items:center;justify-content:center;font-weight:900;color:${accent};font-size:20px;flex:none;">${(r.logo || r.image) ? img(r.logo || r.image, '100%', '100%', 0) : esc((r.name || '?')[0])}</div>
        <div style="min-width:0;flex:1;"><div style="font-size:12px;font-weight:900;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(r.name)}</div>
        <div style="font-size:10px;font-weight:700;margin-top:2px;"><span style="background:${r.rating ? '#16a34a' : '#e0f2fe'};color:${r.rating ? '#fff' : '#0369a1'};border-radius:5px;padding:1px 5px;font-weight:900;">${r.rating ? '★ ' + Number(r.rating).toFixed(1) : 'New'}</span> ${esc([r.delivery_time, r.distance_km != null ? r.distance_km + ' km' : ''].filter(Boolean).join(' · '))}</div>
        ${r.cuisines ? `<div style="font-size:9.5px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(r.cuisines)}</div>` : ''}${r.min_price ? `<div style="font-size:9.5px;font-weight:800;color:#16a34a;">Items from ₹${r.min_price}</div>` : ''}</div></div>
        ${(r.top_dishes || []).length ? `<div class="hb-rail" style="margin-top:8px;padding-bottom:2px;">${r.top_dishes.slice(0, 4).map((d) => PCD.card(design, d, { width: 104 })).join('')}</div>` : ''}</div>`;
    };
    return items.map(row).join('');
  }
  if (k === 'product') {
    if (!items.length) return empty('No products match this setting yet.');
    const design = s.product_card_design || {};
    const grid = c.layout === 'grid' || s.type === 'product_grid';
    if (grid) {
      const per = Number(c.per_row || 2);
      return `<div style="display:grid;grid-template-columns:repeat(${per},1fr);gap:8px;">${items.slice(0, per * 3).map((p) => `<div style="display:flex;justify-content:center;">${PCD.card(design, p, { width: per === 3 ? 96 : 150 })}</div>`).join('')}</div>`;
    }
    const tabs = s.type === 'product_tabs' ? `<div class="hb-rail" style="padding-bottom:6px;">${['All', ...[...new Set(items.map((p) => p.restaurant_name).filter(Boolean))].slice(0, 3)].map((t, i) => `<span style="flex:none;padding:5px 12px;border-radius:99px;font-size:10px;font-weight:800;${i ? 'background:#f1f5f9;color:#475569;' : 'background:' + accent + ';color:#fff;'}">${esc(t)}</span>`).join('')}</div>` : '';
    return tabs + `<div class="hb-rail">${items.map((p) => PCD.card(design, p)).join('')}</div>`;
  }
  if (s.type === 'vehicle_tiers') {
    return `<div class="hb-rail">${(items.length ? items : [{ name: 'Bike' }, { name: 'Auto' }, { name: 'Cab' }]).map((v) => `<div style="flex:none;width:100px;border:1.5px solid #e5e7eb;border-radius:14px;padding:8px;text-align:center;background:#fff;"><div style="font-size:20px;">🚕</div><div style="font-size:11px;font-weight:900;">${esc(v.name)}</div>${v.base_fare ? `<div style="font-size:9.5px;color:#64748b;">from ₹${v.base_fare}</div>` : ''}</div>`).join('')}</div>`;
  }
  if (s.type === 'hourly_rentals') return `<div style="border:1.5px solid #e5e7eb;border-radius:14px;padding:10px;font-size:11px;font-weight:800;">⏱️ Hourly rental packages from the Ride & Parcel panel</div>`;
  if (s.type === 'service_packages') {
    if (!items.length) return empty('No services in the catalogue yet.');
    return items.slice(0, 3).map((p) => `<div style="border:1.5px solid rgba(109,40,217,.22);border-radius:16px;padding:10px;margin-bottom:8px;background:linear-gradient(135deg,rgba(109,40,217,.10),rgba(255,255,255,.92));"><div style="display:flex;justify-content:space-between;font-size:9px;font-weight:800;color:#6d28d9;margin-bottom:4px;"><span>★ ${p.rating ? Number(p.rating).toFixed(1) : 'New'} · Verified Pro</span><span>⏱ ${esc(p.duration || p.eta || '60 mins')}</span></div><div style="font-size:11.5px;font-weight:900;">${esc(p.name)}</div><div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;"><strong style="font-size:12px;">${PCD.money(p.price || 0)}</strong><span style="background:#6d28d9;color:#fff;font-size:9.5px;font-weight:900;padding:4px 10px;border-radius:99px;">Book Now →</span></div></div>`).join('');
  }
  return empty(esc(SECTION_LABELS[s.type] || s.type));
}

function renderPhone() {
  renderHeader();
  const accent = draft.header.bg || '#059669';
  const body = $('pvBody');
  if (!lastPayload) return;

  // Overlay the live draft's presentation fields on the resolved data so typing feels instant.
  const byId = {};
  (lastPayload.sections || []).forEach((rs) => { byId[rs.id] = rs; });
  const rows = draft.sections.map((d, idx) => ({ d, idx, r: byId[d.id] })).filter((x) => x.d.enabled !== false);
  if (!rows.length) { body.innerHTML = '<div class="text-center text-muted small py-5">Add sections to see the preview.</div>'; return; }

  body.innerHTML = rows.map(({ d, idx, r }) => {
    const s = Object.assign({}, r || {}, d, { items: r ? r.items : [], product_card_design: r ? r.product_card_design : {} });
    const inner = r ? renderSectionBody(s, accent) : '<div class="hb-skel" style="height:90px"></div>';
    return `<div class="hb-sec-wrap ${idx === selectedIdx ? 'selected' : ''}" onclick="selectSection(${idx});scrollInspector()" style="${secCss(d)}">
      <span class="hb-tag">${meta(d.type).icon} ${esc((SECTION_LABELS[d.type] || d.type).replace(/\s*\(.*\)\s*$/, ''))}</span>
      <div style="padding:8px 10px;">${secHead(s, accent)}${inner}</div>
    </div>`;
  }).join('') + '<div style="height:24px"></div>';
}
/* Same rules the app applies: background colour / gradient / picture, spacing, radius, text colour. */
function hexRgba(hex, a) {
  const h = String(hex || '#000000').replace('#', '');
  const n = parseInt(h.length === 3 ? h.split('').map((c) => c + c).join('') : h.slice(0, 6), 16) || 0;
  return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${a})`;
}
function mediaUrl(u) { return !u ? '' : (/^https?:\/\//.test(u) ? u : '/storage/' + String(u).replace(/^\/+/, '')); }
function secCss(d) {
  const n = (v) => Number(v) || 0;
  let bg = '';
  if (d.bg_type === 'color' && d.bg_color) bg = `background:${d.bg_color};`;
  else if (d.bg_type === 'gradient') {
    const dir = d.bg_gradient === 'horizontal' ? 'to right' : (d.bg_gradient === 'diagonal' ? 'to bottom right' : 'to bottom');
    bg = `background:linear-gradient(${dir},${d.bg_color || '#ffffff'},${d.bg_color2 || d.bg_color || '#ffffff'});`;
  } else if (d.bg_type === 'image' && d.bg_image) {
    const op = n(d.bg_overlay_opacity) / 100;
    const tint = op > 0 ? `linear-gradient(${hexRgba(d.bg_overlay, op)},${hexRgba(d.bg_overlay, op)}),` : '';
    const fit = d.bg_fit === 'contain' ? 'center / contain no-repeat' : (d.bg_fit === 'fill' ? 'center / 100% 100% no-repeat' : (d.bg_fit === 'repeat' ? 'repeat' : 'center / cover no-repeat'));
    bg = `background:${tint}url('${mediaUrl(d.bg_image)}') ${fit}${d.bg_color ? ',' + d.bg_color : ''};`;
  }
  const color = d.text_color ? `color:${d.text_color};` : '';
  return `margin:${n(d.margin_top)}px ${n(d.margin_h)}px ${n(d.margin_bottom)}px;padding:${n(d.padding_v)}px ${n(d.padding_h)}px;border-radius:${n(d.radius)}px;overflow:hidden;${bg}${color}`;
}
let layerDrag = null;
document.addEventListener('mousedown', (e) => {
  const rot = e.target.closest && e.target.closest('[data-lrotate]');
  if (rot) {
    const lay = rot.closest('[data-layer]'), canvas = rot.closest('[data-lcanvas]');
    const L = draft.sections[Number(canvas.dataset.sec)].config.layers[Number(lay.dataset.layer)];
    const br = lay.getBoundingClientRect();
    e.preventDefault();
    layerDrag = { L, el: lay, rotate: true, cx: br.left + br.width / 2, cy: br.top + br.height / 2, moved: false };
    return;
  }
  const lay = e.target.closest && e.target.closest('[data-layer]');
  if (!lay) return;
  const canvas = lay.closest('[data-lcanvas]');
  if (!canvas) return;
  e.preventDefault();
  const si = Number(canvas.dataset.sec), li = Number(lay.dataset.layer);
  const L = draft.sections[si] && draft.sections[si].config.layers[li];
  if (!L) return;
  const resize = !!(e.target.closest && e.target.closest('[data-lresize]'));
  if (selectedIdx !== si) { selectedIdx = si; renderSectionList(); }
  if (layerSel !== li || selectedIdx !== si) { layerSel = li; renderInspector(); renderPhone(); }
  const el = canvas.querySelector(`[data-layer="${li}"]`);
  layerDrag = { L, el, resize, r: canvas.getBoundingClientRect(), sx: e.clientX, sy: e.clientY, x: Number(L.x) || 0, y: Number(L.y) || 0, w: Number(L.w) || 10, h: Number(L.h) || 10, moved: false };
});
document.addEventListener('mousemove', (e) => {
  if (!layerDrag) return;
  const d = layerDrag;
  if (d.rotate) {
    let ang = Math.atan2(e.clientY - d.cy, e.clientX - d.cx) * 180 / Math.PI + 90;
    if (ang > 180) ang -= 360;
    if (e.shiftKey) ang = Math.round(ang / 15) * 15;
    d.nr = Math.round(ang); d.moved = true;
    d.el.style.transform = `rotate(${d.nr}deg)`;
    return;
  }
  const dx = (e.clientX - d.sx) / d.r.width * 100, dy = (e.clientY - d.sy) / d.r.height * 100;
  d.moved = true;
  if (d.resize) { d.nw = Math.max(2, d.w + dx); d.nh = Math.max(2, d.h + dy); d.nx = d.x; d.ny = d.y; }
  else { d.nx = d.x + dx; d.ny = d.y + dy; d.nw = d.w; d.nh = d.h; }
  d.el.style.left = d.nx + '%'; d.el.style.top = d.ny + '%'; d.el.style.width = d.nw + '%'; d.el.style.height = d.nh + '%';
});
document.addEventListener('mouseup', () => {
  if (!layerDrag) return;
  const d = layerDrag; layerDrag = null;
  if (!d.moved) return;
  if (d.rotate) { d.L.rotation = d.nr; touch(false); renderInspector(); return; }
  const r1 = (v) => Math.round(v * 10) / 10;
  d.L.x = r1(d.nx); d.L.y = r1(d.ny); d.L.w = r1(d.nw); d.L.h = r1(d.nh);
  touch(false); renderInspector();
});

let heroDrag = null;
document.addEventListener('mousedown', (e) => {
  const resize = e.target.closest && e.target.closest('[data-hresize]');
  const card = e.target.closest && e.target.closest('[data-hcard]');
  if (!card) return;
  const canvas = card.closest('[data-hcanvas]');
  if (!canvas) return;
  e.preventDefault();
  const si = Number(canvas.dataset.sec), ci = Number(card.dataset.hcard);
  const cd = draft.sections[si] && draft.sections[si].config.cards[ci];
  if (!cd) return;
  if (selectedIdx !== si) { selectedIdx = si; renderSectionList(); renderInspector(); }
  const r = canvas.getBoundingClientRect();
  heroDrag = { mode: resize ? 'resize' : 'move', cd, el: card, r, sx: e.clientX, sy: e.clientY, x: Number(cd.x_percent) || 0, y: Number(cd.y_percent) || 0, w: Number(cd.width_percent) || 40, h: Number(cd.height_percent) || 60, nx: 0, ny: 0, nw: 0, nh: 0 };
});
document.addEventListener('mousemove', (e) => {
  if (!heroDrag) return;
  const d = heroDrag;
  const dx = (e.clientX - d.sx) / d.r.width * 100, dy = (e.clientY - d.sy) / d.r.height * 100;
  const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));
  if (d.mode === 'move') {
    d.nx = clamp(d.x + dx, 0, 100 - d.w); d.ny = clamp(d.y + dy, 0, 100 - d.h); d.nw = d.w; d.nh = d.h;
  } else {
    d.nw = clamp(d.w + dx, 8, 100 - d.x); d.nh = clamp(d.h - dy, 8, d.y + d.h); d.nx = d.x; d.ny = d.y + d.h - d.nh;
  }
  d.el.style.left = d.nx + '%'; d.el.style.top = d.ny + '%'; d.el.style.width = d.nw + '%'; d.el.style.height = d.nh + '%';
});
document.addEventListener('mouseup', () => {
  if (!heroDrag) return;
  const d = heroDrag; heroDrag = null;
  if (!d.nw) return;
  const r2 = (v) => Math.round(v * 100) / 100;
  d.cd.x_percent = r2(d.nx); d.cd.y_percent = r2(d.ny); d.cd.width_percent = r2(d.nw); d.cd.height_percent = r2(d.nh);
  touch(false); renderInspector();
});

function scrollInspector() { document.getElementById('inspectorPane').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }

/* ===================================================================== */
/*  Save / publish / schedule / revert                                     */
/* ===================================================================== */
function flash(msg, kind) {
  // The admin layout auto-dismisses .alert nodes (removing them), so recreate the box when needed.
  let a = $('saveAlert');
  if (!a) {
    a = document.createElement('div');
    a.id = 'saveAlert';
    document.querySelector('.row.g-3.align-items-start').before(a);
  }
  a.className = 'alert py-2 small alert-' + (kind || 'success');
  a.textContent = msg;
  setTimeout(() => a.remove(), 5000);
}

function toggleSchedule() { $('schedBox').classList.toggle('d-none'); }

async function persist(publish, scheduledAt) {
  syncHeader();
  syncManualIds();
  $('builderStatus').textContent = publish ? 'Publishing…' : 'Saving…';
  const body = { name: $('layoutName').value, draft: assembleDraft(), publish };
  if (scheduledAt !== undefined) body.scheduled_publish_at = scheduledAt;
  try {
    const res = await fetch(ROUTES.save, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': ROUTES.csrf }, body: JSON.stringify(body) });
    const json = await res.json();
    if (!res.ok) throw new Error(json.message || 'Could not save');
    dirty = false;
    $('builderStatus').textContent = '';
    $('statusBadge').textContent = json.status === 'published' ? 'Published' : 'Draft';
    $('statusBadge').className = 'badge ' + (json.status === 'published' ? 'text-bg-success' : 'text-bg-secondary');
    $('unpubBadge').classList.toggle('d-none', !json.has_unpublished);
    if (json.scheduled_publish_at !== undefined) {
      $('schedBadge').classList.toggle('d-none', !json.scheduled_publish_at);
      $('schedBadgeText').textContent = json.scheduled_publish_at ? json.scheduled_publish_at.replace('T', ' ') : '';
      $('schedAt').value = json.scheduled_publish_at || '';
    }
    flash(json.message || 'Saved.', 'success');
  } catch (e) {
    $('builderStatus').textContent = '';
    flash(e.message || 'Could not save', 'danger');
  }
}
function saveLayout(publish) {
  if (publish && !confirm('Publish this layout live? Customers will see it immediately.')) return;
  persist(publish, publish ? null : undefined);
}
function setSchedule() {
  const v = $('schedAt').value;
  if (!v) { flash('Pick a date and time first.', 'warning'); return; }
  $('schedBox').classList.add('d-none');
  persist(false, v);
}
function clearSchedule() { $('schedBox').classList.add('d-none'); persist(false, null); }

async function revertDraft() {
  if (!confirm('Throw away the draft and go back to what is live?')) return;
  const res = await fetch(ROUTES.revert, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': ROUTES.csrf } });
  const json = await res.json();
  if (json.draft) { draft = json.draft; draft.sections = draft.sections || []; draft.sections.forEach(normSection); selectedIdx = draft.sections.length ? 0 : -1; dirty = false; lastPayload = null; renderAll(true); flash('Draft reset to the live layout.', 'success'); }
}

/* ===================================================================== */
function renderAll(refetch) {
  renderTabs();
  renderSectionList();
  renderInspector();
  if (refetch === false) renderPhone(); else refreshPreview(true);
}
syncManualIds();
renderAll(true);
</script>
@endverbatim
@endsection
