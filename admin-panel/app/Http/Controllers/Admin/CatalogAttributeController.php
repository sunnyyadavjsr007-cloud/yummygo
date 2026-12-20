<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttributeSet;
use App\Models\ProductAttribute;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Attributes (Weight, Colour...) and attribute sets (the attributes a kind of product asks for), per service. */
class CatalogAttributeController extends Controller
{
    private function services()
    {
        return Service::query()->whereIn('slug', Service::CATEGORY_ENABLED_SLUGS)->where('is_active', true)->orderBy('sort_order')->get(['name', 'slug']);
    }

    public function index(Request $request)
    {
        $service = (string) $request->query('service_type', '');
        $q = trim((string) $request->query('q', ''));
        $attributes = ProductAttribute::query()
            ->when($service !== '', fn ($w) => $w->where(fn ($x) => $x->where('service_type', $service)->orWhereNull('service_type')))
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
            ->orderBy('sort_order')->orderBy('name')->get();
        $sets = AttributeSet::query()
            ->when($service !== '', fn ($w) => $w->where(fn ($x) => $x->where('service_type', $service)->orWhereNull('service_type')))
            ->orderBy('name')->get();
        $byId = ProductAttribute::pluck('name', 'id');

        return view('admin.attributes.index', ['attributes' => $attributes, 'sets' => $sets, 'services' => $this->services(), 'service' => $service, 'q' => $q, 'names' => $byId]);
    }

    public function create()
    {
        return view('admin.attributes.form', ['attribute' => new ProductAttribute(['input_type' => 'text', 'is_active' => true]), 'services' => $this->services()]);
    }

    public function edit(ProductAttribute $attribute)
    {
        return view('admin.attributes.form', ['attribute' => $attribute, 'services' => $this->services()]);
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'input_type' => ['required', 'in:' . implode(',', array_keys(ProductAttribute::TYPES))],
            'options_text' => ['nullable', 'string', 'max:4000'],
            'unit' => ['nullable', 'string', 'max:30'],
            'service_type' => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $options = collect(preg_split('/[\r\n,]+/', (string) ($v['options_text'] ?? '')))->map(fn ($o) => trim($o))->filter()->unique()->values()->all();
        if (in_array($v['input_type'], ['select', 'multiselect', 'color'], true) && ! $options) {
            throw \Illuminate\Validation\ValidationException::withMessages(['options_text' => 'Add at least one choice, one per line.']);
        }

        return [
            'name' => trim($v['name']),
            'slug' => Str::slug($v['name']),
            'input_type' => $v['input_type'],
            'options' => in_array($v['input_type'], ['select', 'multiselect', 'color'], true) ? $options : null,
            'unit' => $v['unit'] ?? null,
            'service_type' => ($v['service_type'] ?? null) ?: null,
            'sort_order' => (int) ($v['sort_order'] ?? 0),
            'is_required' => $request->boolean('is_required'),
            'is_filterable' => $request->boolean('is_filterable'),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        ProductAttribute::create($this->validated($request));

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute created.');
    }

    public function update(Request $request, ProductAttribute $attribute): RedirectResponse
    {
        $attribute->update($this->validated($request));

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute updated.');
    }

    public function destroy(ProductAttribute $attribute): RedirectResponse
    {
        foreach (AttributeSet::all() as $set) {
            $ids = array_values(array_diff(array_map('intval', $set->attribute_ids ?? []), [$attribute->id]));
            $set->update(['attribute_ids' => $ids]);
        }
        $attribute->delete();

        return back()->with('success', 'Attribute removed. Products keep the values they already saved.');
    }

    // ───────────── sets ─────────────

    public function createSet()
    {
        return view('admin.attributes.set-form', ['set' => new AttributeSet(['is_active' => true, 'attribute_ids' => []]), 'services' => $this->services(), 'attributes' => ProductAttribute::where('is_active', true)->orderBy('name')->get()]);
    }

    public function editSet(AttributeSet $set)
    {
        return view('admin.attributes.set-form', ['set' => $set, 'services' => $this->services(), 'attributes' => ProductAttribute::where('is_active', true)->orderBy('name')->get()]);
    }

    private function validatedSet(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'service_type' => ['nullable', 'string', 'max:60'],
            'attribute_ids' => ['nullable', 'array'],
            'attribute_ids.*' => ['integer', 'exists:product_attributes,id'],
        ]);

        return ['name' => trim($v['name']), 'service_type' => ($v['service_type'] ?? null) ?: null, 'attribute_ids' => array_map('intval', $v['attribute_ids'] ?? []), 'is_active' => $request->boolean('is_active')];
    }

    public function storeSet(Request $request): RedirectResponse
    {
        AttributeSet::create($this->validatedSet($request));

        return redirect()->route('admin.attributes.index', ['tab' => 'sets'])->with('success', 'Attribute set created.');
    }

    public function updateSet(Request $request, AttributeSet $set): RedirectResponse
    {
        $set->update($this->validatedSet($request));

        return redirect()->route('admin.attributes.index', ['tab' => 'sets'])->with('success', 'Attribute set updated.');
    }

    public function destroySet(AttributeSet $set): RedirectResponse
    {
        $set->delete();

        return back()->with('success', 'Attribute set removed.');
    }
}
