<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductCardDesign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductCardDesignController extends Controller
{
    public function index(): View
    {
        $designs = ProductCardDesign::orderByDesc('is_default')->orderByDesc('updated_at')->get();
        if ($designs->isEmpty()) {
            ProductCardDesign::seedDefault();
            $designs = ProductCardDesign::orderByDesc('is_default')->orderByDesc('updated_at')->get();
        }

        // Where each design is mapped: design id => ["food · Popular Dishes", ...]
        $usage = [];
        foreach (\App\Models\HomeBuilderLayout::all() as $layout) {
            foreach ((array) data_get($layout->draft_json, 'sections', []) as $sec) {
                $did = data_get($sec, 'config.product_card_design_id');
                if ($did) {
                    $usage[(int) $did][] = $layout->service_slug . ' · ' . ($sec['title'] ?? $sec['type'] ?? 'section');
                }
            }
        }

        return view('admin.product-cards.index', [
            'usage' => $usage,
            'designs' => $designs,
            'presets' => ProductCardDesign::presets(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'preset' => ['nullable', 'string'],
        ]);

        $presets = ProductCardDesign::presets();
        $config = $presets[$data['preset'] ?? 'hypercom_clean'] ?? $presets['hypercom_clean'];

        $slug = Str::slug($data['name']);
        if (ProductCardDesign::where('slug', $slug)->exists()) {
            $slug .= '-' . Str::random(5);
        }

        $design = ProductCardDesign::create([
            'name' => $data['name'],
            'slug' => $slug,
            'layout_mode' => $config['layout_mode'] ?? 'auto',
            'is_default' => ProductCardDesign::count() === 0,
            'config' => $config,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.product-cards.edit', $design)
            ->with('success', 'Product card design created.');
    }

    public function edit(ProductCardDesign $productCardDesign): View
    {
        return view('admin.product-cards.editor', [
            'design' => $productCardDesign,
            'config' => $productCardDesign->config ?: ProductCardDesign::presets()['hypercom_clean'],
            'presets' => ProductCardDesign::presets(),
        ]);
    }

    public function update(Request $request, ProductCardDesign $productCardDesign): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'config' => ['required', 'array'],
        ]);

        $productCardDesign->update([
            'name' => $data['name'],
            'config' => $data['config'],
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Product card design saved.',
                'design' => $productCardDesign->fresh(),
            ]);
        }

        return back()->with('success', 'Product card design saved.');
    }

    /** Copy a design (keeps every setting) so it can be tweaked without touching the original. */
    public function clone(ProductCardDesign $productCardDesign): RedirectResponse
    {
        $name = $productCardDesign->name . ' (copy)';
        $copy = ProductCardDesign::create([
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(5),
            'layout_mode' => $productCardDesign->layout_mode,
            'is_default' => false,
            'config' => $productCardDesign->config,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('admin.product-cards.edit', $copy)->with('success', 'Design duplicated.');
    }

    /** Create a design from pasted/exported JSON. */
    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'json' => ['required', 'string'],
        ]);

        $config = json_decode($data['json'], true);
        if (! is_array($config) || (! isset($config['container']) && ! isset($config['free_draw']))) {
            return back()->withErrors(['json' => 'That is not a valid card design JSON (expected container / image / button / typography settings).'])->withInput();
        }

        $design = ProductCardDesign::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']) . '-' . Str::random(5),
            'layout_mode' => $config['layout_mode'] ?? 'auto',
            'is_default' => false,
            'config' => $config,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('admin.product-cards.edit', $design)->with('success', 'Design imported.');
    }

    /** Real catalogue items for the designer's live preview, so a card is judged on real names, prices and pictures. */
    public function sampleProducts(Request $request): JsonResponse
    {
        $service = $request->string('service', '')->toString();
        $q = \App\Models\MenuItem::query()
            ->where('is_available', true)
            ->when($service === 'food', fn ($x) => $x->whereHas('restaurant', fn ($r) => $r->where('service_type', 'food')))
            ->when($service === 'grocery', fn ($x) => $x->whereHas('restaurant', fn ($r) => $r->where('service_type', 'grocery')))
            ->when($request->filled('q'), fn ($x) => $x->where('name', 'like', '%' . $request->string('q') . '%'))
            ->orderByDesc('is_bestseller')
            ->orderByDesc('total_orders')
            ->limit(24)
            ->get();

        $items = $q->map(fn ($m) => [
            'id' => $m->id,
            'name' => $m->name,
            'price' => (float) ($m->discounted_price ?: $m->price),
            'mrp' => (float) $m->price,
            'image' => $m->image ? \App\Services\MediaStorage::url($m->image) : null,
            'pack' => $m->unit ?? null,
            'rating' => $m->rating > 0 ? (float) $m->rating : null,
            'is_veg' => (bool) ($m->is_veg ?? true),
            'brand' => $m->brand?->name,
        ])->values();

        return response()->json(['success' => true, 'data' => $items]);
    }

    public function setDefault(ProductCardDesign $productCardDesign): RedirectResponse
    {
        ProductCardDesign::where('is_default', true)->update(['is_default' => false]);
        $productCardDesign->update(['is_default' => true]);

        return back()->with('success', '"' . $productCardDesign->name . '" is now the default product card design.');
    }

    public function destroy(ProductCardDesign $productCardDesign): RedirectResponse
    {
        $wasDefault = $productCardDesign->is_default;
        $productCardDesign->delete();

        if ($wasDefault && ($next = ProductCardDesign::first())) {
            $next->update(['is_default' => true]);
        }

        return redirect()->route('admin.product-cards.index')->with('success', 'Product card design deleted.');
    }
}
