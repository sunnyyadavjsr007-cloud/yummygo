{{--
  Shared product-card renderer for the admin builders.
  PCD.card(config, product, {qty, width}) returns the HTML of one card exactly as the app draws it from the same
  design config (studio settings or free-draw layout), filled with a real product. Used by the Product Card Builder
  and by the Home Layout Builder's real preview so both always agree.
--}}
<script>
window.PCD = (function () {
  const SHADOWS = {
    none: 'none',
    xs: '0 1px 3px rgba(15,23,42,.08)',
    sm: '0 4px 12px rgba(15,23,42,.07)',
    md: '0 10px 24px rgba(15,23,42,.12)',
  };

  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const money = (n) => (window.currencySymbol || '₹') + Number(n || 0).toFixed(Number.isFinite(Number(window.currencyDecimals)) ? Number(window.currencyDecimals) : 2);

  /** A product as every card needs it, from either an API item or a sample. */
  function norm(p) {
    p = p || {};
    const price = Number(p.price ?? 0);
    const mrp = Number(p.mrp ?? price);
    const save = p.discount_percent != null ? Number(p.discount_percent) : (mrp > price && mrp > 0 ? Math.round((mrp - price) / mrp * 100) : 0);
    return {
      name: p.name || 'Product name',
      brand: p.brand || p.restaurant_name || '',
      pack: p.unit || p.pack || '',
      price, mrp, save,
      rating: Number(p.rating) > 0 ? Number(p.rating).toFixed(1) : '',
      eta: p.eta || '10 MINS',
      image: p.image || '',
      veg: p.is_veg !== false,
    };
  }

  function fallbackArt(name) {
    const initial = esc((name || '?').trim().charAt(0).toUpperCase());
    return `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#f1f5f9,#e2e8f0);font-weight:900;font-size:30px;color:#94a3b8;">${initial}</div>`;
  }

  function pic(p, radius) {
    if (!p.image) return fallbackArt(p.name);
    return `<img src="${esc(p.image)}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover;border-radius:${radius || 0}px;" onerror="this.outerHTML=PCD.fallback('${esc(p.name).replace(/'/g, '')}')">`;
  }

  /** What one free-draw element shows for a given (normalised) product. */
  function freeInner(el, p, qty) {
    let inner = esc(el.text || '');
    let extra = '';
    switch (el.type) {
      case 'image': inner = pic(p, el.radius); extra = 'overflow:hidden;padding:0;'; break;
      case 'badge': inner = p.save > 0 ? 'SAVE ' + p.save + '%' : esc(el.text); break;
      case 'eta': inner = '⚡ ' + esc(p.eta).toUpperCase(); break;
      case 'price': inner = money(p.price); break;
      case 'button': inner = qty > 0 ? '− ' + qty + ' +' : esc(el.text || 'ADD'); break;
      case 'text':
        if (el.id === 'title') inner = esc(p.name);
        else if (el.id === 'pack') inner = esc(p.pack || '');
        break;
    }
    return { inner, extra };
  }

  function freeDraw(cfg, p, qty) {
    const fd = cfg.free_draw || {};
    const c = fd.card || { width: 180, height: 270, radius: 16, bg: '#FFFFFF', borderColor: '#E2E8F0', borderWidth: 1 };
    const els = Object.values(fd.elements || {}).map((el) => {
      const { inner, extra } = freeInner(el, p, qty);
      return `<div style="position:absolute;left:${el.x}px;top:${el.y}px;width:${el.w}px;height:${el.h}px;background:${el.bg};color:${el.color};border-radius:${el.radius}px;font-size:${el.fontSize}px;font-weight:800;display:flex;align-items:center;justify-content:${el.type === 'text' ? 'flex-start' : 'center'};text-align:${el.type === 'text' ? 'left' : 'center'};line-height:1.2;overflow:hidden;${extra}">${inner}</div>`;
    }).join('');
    return `<div style="position:relative;flex:none;width:${c.width}px;height:${c.height}px;background:${c.bg};border:${c.borderWidth}px solid ${c.borderColor};border-radius:${c.radius}px;overflow:hidden;">${els}</div>`;
  }

  function studio(cfg, p, qty, widthOverride) {
    const C = cfg.container || {}, I = cfg.image || {}, B = cfg.button || {}, T = cfg.typography || {};
    const shadow = C.shadow === 'glow' ? `0 8px 24px ${(B.bg || '#059669')}44` : (SHADOWS[C.shadow] || SHADOWS.sm);
    const imgH = I.aspect === 'compact' ? 104 : (I.aspect === 'tall' ? 142 : 122);
    const w = widthOverride || (C.width === 'full' ? 180 : Number(C.width || 156));
    const isFull = B.type === 'full', isOutline = B.type === 'outline', isSoft = B.type === 'soft', isFloat = B.type === 'floating_icon';
    const accent = B.bg || '#059669';
    const btnBg = isOutline ? '#ffffff' : (isSoft ? accent + '22' : accent);
    const btnTxt = (isOutline || isSoft) ? accent : (B.text_color || '#fff');
    const btnLabel = isFloat ? '+' : ((B.label || 'ADD') + (isFull ? '' : ' +'));
    const btnH = Number(B.height || 32);
    const btn = qty > 0
      ? `<div style="height:${btnH}px;background:${B.counter_bg || accent};color:#fff;border-radius:${B.radius ?? 10}px;display:inline-flex;align-items:center;gap:8px;padding:0 10px;font-weight:900;font-size:12px;"><span>−</span><span>${qty}</span><span>+</span></div>`
      : `<button type="button" style="height:${btnH}px;${isFull ? 'width:100%;margin-top:8px;' : ''}background:${btnBg};color:${btnTxt};border:1.5px solid ${B.border || accent};border-radius:${isFloat ? 99 : (B.radius ?? 10)}px;padding:0 ${isFloat ? 10 : 11}px;font-size:11px;font-weight:900;white-space:nowrap;">${esc(btnLabel)}</button>`;
    const badgeRadius = I.badge_style === 'ribbon' ? '2px' : (I.badge_style === 'subtle' ? '6px' : '99px');
    const badge = (I.badge_style === 'hidden' || p.save <= 0) ? '' : `<span style="position:absolute;top:7px;left:7px;z-index:2;background:${I.badge_bg || '#059669'};color:#fff;font-size:9px;font-weight:900;padding:2px 7px;border-radius:${badgeRadius};">SAVE ${p.save}%</span>`;
    const bleed = I.container === 'bleed';
    const imgBg = I.container === 'floating' ? 'transparent' : '#ffffff';
    return `
      <div style="flex:none;width:${w}px;background:${C.background || '#fff'};border:${C.border_width ?? 1}px solid ${C.border_color || '#e2e8f0'};border-radius:${C.radius ?? 16}px;overflow:hidden;box-shadow:${shadow};">
        <div style="height:${imgH}px;background:${imgBg};position:relative;overflow:hidden;${bleed ? '' : 'margin:' + (C.padding ?? 9) + 'px ' + (C.padding ?? 9) + 'px 0;border-radius:' + Math.max(0, (C.radius ?? 16) - 6) + 'px;height:' + (imgH - (C.padding ?? 9)) + 'px;'}">
          ${badge}
          ${pic(p, 0)}
          ${!isFull ? `<div style="position:absolute;right:7px;bottom:7px;z-index:2;">${btn}</div>` : ''}
        </div>
        <div style="padding:${C.padding ?? 9}px;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;min-height:16px;">
            ${I.show_eta !== false ? `<span style="background:${I.eta_bg || '#eaf7ef'};color:${I.eta_color || '#059669'};font-size:9px;font-weight:900;padding:2px 6px;border-radius:5px;white-space:nowrap;">⚡ ${esc(p.eta).toUpperCase()}</span>` : '<span></span>'}
            ${T.show_rating !== false && p.rating ? `<span style="font-size:10px;font-weight:800;color:#475569;">★ ${p.rating}</span>` : ''}
          </div>
          ${T.show_brand && p.brand ? `<div style="font-size:10px;font-weight:700;color:#64748b;">${esc(p.brand)}</div>` : ''}
          <div style="font-size:12.5px;font-weight:800;color:${T.title_color || '#0f172a'};line-height:1.25;display:-webkit-box;-webkit-line-clamp:${T.title_lines || 2};-webkit-box-orient:vertical;overflow:hidden;">${esc(p.name)}</div>
          ${T.show_pack !== false && p.pack ? `<div style="font-size:11px;color:#64748b;margin-top:2px;">${esc(p.pack)}</div>` : ''}
          <div style="margin-top:6px;display:flex;align-items:baseline;gap:5px;${T.price_layout === 'retail' ? 'flex-direction:column;align-items:flex-start;gap:0;' : ''}">
            <strong style="font-size:${T.price_layout === 'retail' ? '16.5' : '14.5'}px;color:${T.price_color || '#0f172a'};">${money(p.price)}</strong>
            ${p.mrp > p.price ? `<span style="font-size:11px;color:#94a3b8;text-decoration:line-through;">${money(p.mrp)}</span>` : ''}
          </div>
          ${isFull ? btn : ''}
        </div>
      </div>`;
  }

  /** One product card in the given design. */
  function card(cfg, product, opts) {
    opts = opts || {};
    const p = norm(product);
    const qty = opts.qty || 0;
    return cfg && cfg.layout_mode === 'freedraw' && cfg.free_draw ? freeDraw(cfg, p, qty) : studio(cfg || {}, p, qty, opts.width);
  }

  /** Sample products for when the catalogue is empty or still loading. */
  const SAMPLE = [
    { name: 'Amul Gold Full Cream Milk', brand: 'Amul', unit: '500 ml', price: 34, mrp: 42, rating: 4.8 },
    { name: 'Fresh Farm Tomatoes', brand: 'FarmFresh', unit: '1 kg', price: 48, mrp: 60, rating: 4.6 },
    { name: 'Brown Bread Loaf', brand: 'Harvest', unit: '400 g', price: 45, mrp: 50, rating: 4.4 },
    { name: 'Farm Fresh Eggs', brand: 'Eggoz', unit: '6 pcs', price: 54, mrp: 60, rating: 4.7 },
  ];

  return { card, norm, esc, money, fallback: fallbackArt, freeInner, SAMPLE, SHADOWS };
})();
</script>
