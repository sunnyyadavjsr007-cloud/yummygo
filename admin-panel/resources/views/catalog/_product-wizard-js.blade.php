@php
    $globalPayload = $globalCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'set' => $c->default_attribute_set_id, 'subcategories' => $c->children->map(fn ($k) => ['id' => $k->id, 'name' => $k->name, 'set' => $k->default_attribute_set_id])->values()])->values();
    $setsPayload = $attributeSets->mapWithKeys(fn ($s) => [$s->id => $s->attributes()->pluck('id')->all()]);
    $attrPayload = $attributes->mapWithKeys(fn ($a) => [$a->id => ['name' => $a->name, 'type' => $a->input_type, 'options' => $a->options ?? [], 'unit' => $a->unit, 'required' => $a->is_required]]);
    $saved = $product->custom_fields ?? [];
@endphp
<script>
(function () {
  const panes = [...document.querySelectorAll('.pw-pane')], steps = [...document.querySelectorAll('.pw-step')];
  const prev = document.getElementById('pwPrev'), next = document.getElementById('pwNext');
  let at = 0;
  function show(i) {
    at = Math.max(0, Math.min(panes.length - 1, i));
    panes.forEach((p, k) => p.classList.toggle('on', k === at));
    steps.forEach((s, k) => { s.classList.toggle('on', k === at); s.classList.toggle('done', k < at); });
    prev.style.visibility = at === 0 ? 'hidden' : 'visible';
    next.style.display = at === panes.length - 1 ? 'none' : '';
    if (at === panes.length - 1) review();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  steps.forEach(s => s.addEventListener('click', () => show(+s.dataset.go)));
  prev.addEventListener('click', () => show(at - 1)); next.addEventListener('click', () => show(at + 1));

  // categories
  const cats = @json($globalPayload), gc = document.getElementById('gcat'), gs = document.getElementById('gsub'), sc = document.querySelector('#storeCatBox select');
  function subs() {
    const sel = gs.value || gs.dataset.selected || ''; const c = cats.find(x => String(x.id) === String(gc.value));
    gs.innerHTML = '<option value="">Select sub category</option>';
    (c ? c.subcategories : []).forEach(k => { const o = document.createElement('option'); o.value = k.id; o.textContent = k.name; o.selected = String(k.id) === String(sel); gs.appendChild(o); });
    if (sc) { sc.disabled = !!gc.value; if (gc.value) sc.value = ''; }
  }
  function defaultSet() {
    const c = cats.find(x => String(x.id) === String(gc.value)); const k = c && c.subcategories.find(x => String(x.id) === String(gs.value));
    const id = (k && k.set) || (c && c.set); const a = document.getElementById('aset');
    if (id && a && !a.value && [...a.options].some(o => o.value == id)) { a.value = id; a.dispatchEvent(new Event('change')); }
  }
  gc.addEventListener('change', () => { gs.dataset.selected = ''; subs(); defaultSet(); }); gs.addEventListener('change', () => { gs.dataset.selected = gs.value; defaultSet(); }); subs();

  // store mode: the admin category follows from the store's own category, and a restaurant's cuisine follows the category
  const mine = document.getElementById('myCat');
  if (mine) {
    const note = document.getElementById('myCatMap'), cu = document.querySelector('select[name="cuisine_id"]');
    const sync = () => { const o = mine.selectedOptions[0]; if (!o || !o.value) return; if (note) note.textContent = 'Filed under the admin category: ' + (o.dataset.global || 'not mapped yet'); if (cu && !cu.value && o.dataset.cuisine) cu.value = o.dataset.cuisine; };
    mine.addEventListener('change', sync); sync();
  }

  // attribute set -> attribute fields
  const sets = @json($setsPayload), defs = @json($attrPayload), saved = @json($saved), box = document.getElementById('attrFields'), aset = document.getElementById('aset');
  const old = @json(old('attr', []));
  function field(id, a) {
    const val = old[id] !== undefined ? old[id] : (saved[a.name] ?? ''); const name = `attr[${id}]`;
    let input = '';
    if (a.type === 'select' || a.type === 'color') input = `<select class="form-select" name="${name}"><option value="">Select</option>${a.options.map(o => `<option ${String(val) === o ? 'selected' : ''}>${o}</option>`).join('')}</select>`;
    else if (a.type === 'multiselect') { const have = Array.isArray(val) ? val : String(val).split(',').map(x => x.trim()); input = a.options.map(o => `<label class="me-3 small"><input type="checkbox" name="${name}[]" value="${o}" ${have.includes(o) ? 'checked' : ''}> ${o}</label>`).join(''); }
    else if (a.type === 'yesno') input = `<select class="form-select" name="${name}"><option value="">Select</option>${['Yes', 'No'].map(o => `<option ${String(val) === o ? 'selected' : ''}>${o}</option>`).join('')}</select>`;
    else input = `<div class="input-group"><input class="form-control" type="${a.type === 'number' ? 'number' : 'text'}" step="any" name="${name}" value="${String(val).replace(/"/g, '&quot;')}">${a.unit ? `<span class="input-group-text">${a.unit}</span>` : ''}</div>`;
    return `<div class="col-md-6"><label class="form-label">${a.name}${a.required ? ' *' : ''}</label>${input}</div>`;
  }
  function renderAttrs() {
    const ids = aset.value ? (sets[aset.value] || []) : [];
    box.innerHTML = ids.map(id => defs[id] ? field(id, defs[id]) : '').join('');
  }
  aset.addEventListener('change', renderAttrs); renderAttrs();

  // seo preview + review
  const nm = document.getElementById('pname'), st = document.getElementById('seot'), sd = document.getElementById('seod'), sl = document.getElementById('pslug');
  const slug = s => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  function preview() { document.getElementById('pvTitle').textContent = st.value || nm.value || 'Page title'; document.getElementById('pvDesc').textContent = sd.value || 'Add a short description so shoppers know what to expect.'; document.getElementById('pvUrl').textContent = '/products/' + (sl.value || slug(nm.value || 'product')); }
  [nm, st, sd, sl].forEach(e => e.addEventListener('input', preview)); preview();
  function review() {
    const f = new FormData(document.getElementById('pwForm')), row = (k, v) => `<dt>${k}</dt><dd>${v || '–'}</dd>`;
    document.getElementById('reviewList').innerHTML = row('Name', f.get('name')) + row('Price', f.get('price')) + row('Discounted', f.get('discounted_price')) + row('SKU', f.get('sku')) + (f.get('approval_status') ? row('Approval', f.get('approval_status')) : '');
  }
  show(0);
})();
</script>
