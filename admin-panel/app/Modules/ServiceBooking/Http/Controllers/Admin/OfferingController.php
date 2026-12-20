<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Modules\ServiceBooking\Models\ServiceAddon;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceMedia;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServicePackage;
use App\Modules\ServiceBooking\Models\ServicePolicy;
use App\Modules\ServiceBooking\Models\ServiceQuestion;
use App\Modules\ServiceBooking\Models\ServiceTaxRule;
use App\Modules\ServiceBooking\Models\ServiceVariant;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin: the marketplace service catalog (service, pricing by booking type, variants, packages, add-ons, questions, policy). */
class OfferingController extends Controller
{
    public function index(Request $request)
    {
        $items = ServiceOffering::with('category')
            ->when($request->filled('status'), fn ($q) => $q->where('publication_status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('booking_type', $request->query('type')))
            ->when($request->filled('category'), fn ($q) => $q->where('service_category_id', (int) $request->query('category')))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $request->query('q')) . '%'))
            ->orderBy('service_category_id')->orderBy('sort_order')->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('panels.service.market.offerings', [
            'items' => $items,
            'categories' => ServiceCategory::orderBy('sort_order')->get(),
        ]);
    }

    public function create()
    {
        return view('panels.service.market.offering', $this->formData(new ServiceOffering(['booking_type' => 'fixed', 'duration_mins' => 60, 'publication_status' => ServiceOffering::DRAFT, 'is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->coreData($request);
        $d['slug'] = $this->uniqueSlug($d['name']);
        $d['publication_status'] = ServiceOffering::DRAFT; // new services are drafts until they pass the publish checks
        $offering = ServiceOffering::create($d);
        AdminAudit::record('offering.created', 'service_offering', $offering->id, null, ['name' => $offering->name, 'booking_type' => $offering->booking_type]);

        return redirect()->route('admin.service-panel.market.offerings.edit', $offering)
            ->with('success', 'Service saved as a draft. Add variants, packages, add-ons and questions, then publish.');
    }

    public function edit(ServiceOffering $offering)
    {
        return view('panels.service.market.offering', $this->formData($offering));
    }

    public function update(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $before = $offering->only(['booking_type', 'price', 'is_active', 'publication_status']);
        $offering->update($this->coreData($request, $offering));

        // A published service must stay valid: an edit that breaks the rules sends it back to draft.
        $note = '';
        if ($offering->publication_status === ServiceOffering::PUBLISHED && $offering->fresh()->publishErrors()) {
            $offering->update(['publication_status' => ServiceOffering::DRAFT]);
            $note = ' It no longer meets the publish checks, so it was moved back to draft.';
        }
        AdminAudit::record('offering.updated', 'service_offering', $offering->id, $before, $offering->fresh()->only(array_keys($before)));

        return back()->with('success', 'Service updated.' . $note);
    }

    public function publish(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $errors = $offering->fresh(['category'])->publishErrors();
        if ($errors) {
            return back()->with('error', 'Not ready to publish: ' . implode(' ', $errors));
        }
        $offering->update(['publication_status' => ServiceOffering::PUBLISHED, 'is_active' => true]);
        AdminAudit::record('offering.published', 'service_offering', $offering->id);

        return back()->with('success', 'Published. Customers can now see and book this service.');
    }

    public function unpublish(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $offering->update(['publication_status' => $request->input('to') === 'archived' ? ServiceOffering::ARCHIVED : ServiceOffering::DRAFT]);
        AdminAudit::record('offering.unpublished', 'service_offering', $offering->id, null, ['status' => $offering->publication_status], $request->input('reason'));

        return back()->with('success', 'Service hidden from customers.');
    }

    public function destroy(ServiceOffering $offering): RedirectResponse
    {
        if (ServiceBooking::where('service_catalog_item_id', $offering->id)->exists()) {
            $offering->update(['publication_status' => ServiceOffering::ARCHIVED, 'is_active' => false]);
            AdminAudit::record('offering.archived', 'service_offering', $offering->id, null, null, 'has bookings');

            return redirect()->route('admin.service-panel.market.offerings')->with('success', 'The service has bookings, so it was archived instead of deleted.');
        }
        try {
            $offering->delete();
        } catch (\Illuminate\Database\QueryException) {
            return back()->with('error', 'This service is part of a package and cannot be deleted. Remove it from the package first.');
        }
        AdminAudit::record('offering.deleted', 'service_offering', $offering->id);

        return redirect()->route('admin.service-panel.market.offerings')->with('success', 'Service deleted.');
    }

    // ───────────── parts ─────────────

    public function storeVariant(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $offering->variants()->create($this->variantData($request));

        return $this->saved('Variant added.');
    }

    public function updateVariant(Request $request, ServiceOffering $offering, ServiceVariant $variant): RedirectResponse
    {
        abort_unless($variant->service_id === $offering->id, 404);
        $variant->update($this->variantData($request));

        return $this->saved('Variant updated.');
    }

    public function destroyVariant(ServiceOffering $offering, ServiceVariant $variant): RedirectResponse
    {
        abort_unless($variant->service_id === $offering->id, 404);
        $variant->delete();

        return $this->saved('Variant removed.');
    }

    public function storeAddon(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $offering->addons()->create($this->addonData($request));

        return $this->saved('Add-on added.');
    }

    public function updateAddon(Request $request, ServiceOffering $offering, ServiceAddon $addon): RedirectResponse
    {
        abort_unless($addon->service_id === $offering->id, 404);
        $addon->update($this->addonData($request));

        return $this->saved('Add-on updated.');
    }

    public function destroyAddon(ServiceOffering $offering, ServiceAddon $addon): RedirectResponse
    {
        abort_unless($addon->service_id === $offering->id, 404);
        $addon->delete();

        return $this->saved('Add-on removed.');
    }

    public function storeQuestion(Request $request, ServiceOffering $offering): RedirectResponse
    {
        [$data, $options] = $this->questionData($request);
        DB::transaction(function () use ($offering, $data, $options) {
            $q = $offering->questions()->create($data);
            $this->syncOptions($q, $options);
        });

        return $this->saved('Question added.');
    }

    public function updateQuestion(Request $request, ServiceOffering $offering, ServiceQuestion $question): RedirectResponse
    {
        abort_unless($question->service_id === $offering->id, 404);
        [$data, $options] = $this->questionData($request);
        DB::transaction(function () use ($question, $data, $options) {
            $question->update($data);
            $this->syncOptions($question, $options);
        });

        return $this->saved('Question updated.');
    }

    public function destroyQuestion(ServiceOffering $offering, ServiceQuestion $question): RedirectResponse
    {
        abort_unless($question->service_id === $offering->id, 404);
        $question->delete();

        return $this->saved('Question removed.');
    }

    public function storePackage(Request $request, ServiceOffering $offering): RedirectResponse
    {
        [$data, $items] = $this->packageData($request, $offering);
        DB::transaction(function () use ($offering, $data, $items) {
            $package = $offering->packages()->create($data);
            $package->items()->createMany($items);
        });

        return $this->saved('Package added.');
    }

    public function updatePackage(Request $request, ServiceOffering $offering, ServicePackage $package): RedirectResponse
    {
        abort_unless($package->service_id === $offering->id, 404);
        [$data, $items] = $this->packageData($request, $offering);
        DB::transaction(function () use ($package, $data, $items) {
            $package->update($data);
            $package->items()->delete();
            $package->items()->createMany($items);
        });

        return $this->saved('Package updated.');
    }

    public function destroyPackage(ServiceOffering $offering, ServicePackage $package): RedirectResponse
    {
        abort_unless($package->service_id === $offering->id, 404);
        $package->delete();

        return $this->saved('Package removed.');
    }

    public function updatePolicy(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $d = $request->validate([
            'free_cancel_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'late_cancel_fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'reschedule_cutoff_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'cancellation_policy' => ['nullable', 'string', 'max:2000'],
            'reschedule_policy' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:4000'],
        ]);
        $d['reschedule_allowed'] = $request->boolean('reschedule_allowed');
        ServicePolicy::updateOrCreate(['service_id' => $offering->id], $d);

        return $this->saved('Policy saved.');
    }

    public function storeMedia(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4', 'max:20480']]);
        $file = $request->file('file');
        $offering->media()->create([
            'file_path' => MediaStorage::store($file, 'service-media'),
            'media_type' => str_starts_with((string) $file->getMimeType(), 'video') ? 'video' : 'image',
            'sort_order' => (int) $offering->media()->max('sort_order') + 1,
        ]);

        return $this->saved('Media added.');
    }

    public function destroyMedia(ServiceOffering $offering, ServiceMedia $media): RedirectResponse
    {
        abort_unless($media->service_id === $offering->id, 404);
        $media->delete();

        return $this->saved('Media removed.');
    }

    public function syncAreas(Request $request, ServiceOffering $offering): RedirectResponse
    {
        $ids = $request->validate(['areas' => ['nullable', 'array'], 'areas.*' => ['integer', 'exists:service_areas,id']])['areas'] ?? [];
        $offering->areas()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['is_active' => true]])->all());
        \App\Modules\ServiceBooking\Support\CatalogCache::bump();

        return $this->saved('Service areas saved. (Empty means everywhere the marketplace serves.)');
    }

    // ───────────── tax rules ─────────────

    public function taxRules()
    {
        $inUse = \DB::table('service_catalog_items')->whereNotNull('tax_rule_id')->selectRaw('tax_rule_id, count(*) as n')->groupBy('tax_rule_id')->pluck('n', 'tax_rule_id');

        return view('panels.service.market.tax-rules', ['rules' => ServiceTaxRule::orderBy('name')->get(), 'inUse' => $inUse]);
    }

    public function taxRuleForm(?ServiceTaxRule $rule = null)
    {
        return view('panels.service.market.tax-rule-form', ['rule' => $rule, 'services' => $rule ? ServiceOffering::where('tax_rule_id', $rule->id)->orderBy('name')->get(['id', 'name']) : collect()]);
    }

    public function saveTaxRule(Request $request, ?ServiceTaxRule $rule = null): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        $d['tax_inclusive'] = $request->boolean('tax_inclusive');
        $d['is_active'] = $request->boolean('is_active');
        $rule ? $rule->update($d) : ServiceTaxRule::create($d);

        return redirect()->route('admin.service-panel.market.tax')->with('success', 'Tax rule saved.');
    }

    public function deleteTaxRule(ServiceTaxRule $rule): RedirectResponse
    {
        $rule->delete(); // services using it fall back to "no tax" (FK is set null)

        return redirect()->route('admin.service-panel.market.tax')->with('success', 'Tax rule removed.');
    }

    // ───────────── helpers ─────────────

    private function saved(string $message): RedirectResponse
    {
        return back()->with('success', $message);
    }

    private function formData(ServiceOffering $offering): array
    {
        $offering->loadMissing(['variants', 'addons', 'questions.options', 'packages.items', 'policy', 'media', 'areas']);

        return [
            'o' => $offering,
            'categories' => ServiceCategory::orderBy('sort_order')->orderBy('name')->get(),
            'taxRules' => ServiceTaxRule::where('is_active', true)->orderBy('name')->get(),
            'allServices' => ServiceOffering::where('id', '!=', $offering->id ?? 0)->orderBy('name')->get(['id', 'name']),
            'areas' => ServiceArea::with('city')->where('is_active', true)->orderBy('name')->get(),
            'errors_to_publish' => $offering->exists ? $offering->publishErrors() : [],
        ];
    }

    private function coreData(Request $request, ?ServiceOffering $existing = null): array
    {
        $type = $request->input('booking_type', 'fixed');
        $d = $request->validate([
            'service_category_id' => ['required', 'integer', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:4000'],
            'booking_type' => ['required', Rule::in(['fixed', 'hourly', 'quotation', 'package'])],
            'duration_mins' => ['required', 'integer', 'min:10', 'max:1440'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'mrp' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'gte:min_price'],
            'tax_rule_id' => ['nullable', 'integer', 'exists:service_tax_rules,id'],
            'min_hours' => [$type === 'hourly' ? 'required' : 'nullable', 'numeric', 'min:0.25', 'max:24'],
            'max_hours' => ['nullable', 'numeric', 'max:24', 'gte:min_hours'],
            'hour_increment' => [$type === 'hourly' ? 'required' : 'nullable', 'numeric', 'min:0.25', 'max:24'],
            'advance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'inspection_fee' => [$type === 'quotation' ? 'required' : 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'required_skills' => ['nullable', 'string', 'max:500'],
            'inclusions' => ['nullable', 'string', 'max:2000'],
            'exclusions' => ['nullable', 'string', 'max:2000'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $list = fn (?string $v) => collect(preg_split('/\r?\n|,/', (string) $v))->map('trim')->filter()->values()->all();
        foreach (['required_skills', 'inclusions', 'exclusions'] as $k) {
            $d[$k] = $list($d[$k] ?? null);
        }
        $d['price'] = $d['price'] ?? 0;
        $d['warranty_days'] = $d['warranty_days'] ?? 0;
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_active'] = $request->boolean('is_active');
        $d['is_popular'] = $request->boolean('is_popular');
        $d['inspection_fee_credited'] = $request->boolean('inspection_fee_credited');
        // fields that do not belong to this booking type are cleared, so stale values never leak into pricing
        if ($type !== 'hourly') {
            $d['min_hours'] = $d['max_hours'] = $d['hour_increment'] = $d['advance_percent'] = null;
        }
        if ($type !== 'quotation') {
            $d['inspection_fee'] = null;
            $d['inspection_fee_credited'] = false;
        }
        unset($d['image']);
        if ($request->hasFile('image')) {
            $d['image'] = MediaStorage::store($request->file('image'), 'service-items');
        }

        return $d;
    }

    private function variantData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:1440'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_active'] = $request->boolean('is_active', true);

        return $d;
    }

    private function addonData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'pricing_type' => ['required', Rule::in(ServiceAddon::PRICING_TYPES)],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'max_quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $d['duration_minutes'] = $d['duration_minutes'] ?? 0;
        $d['max_quantity'] = $d['max_quantity'] ?? 1;
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_active'] = $request->boolean('is_active', true);

        return $d;
    }

    /** @return array{0:array,1:list<array{label:string,value:string}>} */
    private function questionData(Request $request): array
    {
        $d = $request->validate([
            'question' => ['required', 'string', 'max:255'],
            'question_type' => ['required', Rule::in(ServiceQuestion::TYPES)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'options' => ['nullable', 'string', 'max:2000'],
        ]);
        $isChoice = in_array($d['question_type'], ['select', 'multiselect'], true);
        // options: one per line, "Label" or "Label|value"
        $options = collect(preg_split('/\r?\n/', (string) ($d['options'] ?? '')))
            ->map('trim')->filter()
            ->map(function ($line) {
                [$label, $value] = array_pad(explode('|', $line, 2), 2, null);

                return ['label' => trim($label), 'value' => trim($value ?? '') !== '' ? trim($value) : Str::slug($label, '_')];
            })->values()->all();
        if ($isChoice && count($options) < 2) {
            throw \Illuminate\Validation\ValidationException::withMessages(['options' => 'A choice question needs at least two options (one per line).']);
        }
        unset($d['options']);
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_required'] = $request->boolean('is_required');

        return [$d, $isChoice ? $options : []];
    }

    private function syncOptions(ServiceQuestion $q, array $options): void
    {
        $q->options()->delete();
        foreach ($options as $i => $o) {
            $q->options()->create(['option_label' => $o['label'], 'option_value' => $o['value'], 'sort_order' => $i]);
        }
    }

    /** @return array{0:array,1:list<array{included_service_id:int,quantity:int}>} */
    private function packageData(Request $request, ServiceOffering $offering): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'package_price' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:1440'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['nullable', 'integer', 'exists:service_catalog_items,id', Rule::notIn([$offering->id])],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], ['items.required' => 'Add at least one included service.']);
        $items = collect($d['items'])
            ->filter(fn ($r) => ! empty($r['service_id']))
            ->groupBy('service_id')
            ->map(fn ($rows, $id) => ['included_service_id' => (int) $id, 'quantity' => (int) $rows->sum(fn ($r) => (int) ($r['quantity'] ?? 1))])
            ->values()->all();
        if (! $items) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Add at least one included service.']);
        }
        unset($d['items']);
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_active'] = $request->boolean('is_active', true);

        return [$d, $items];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'service';
        $slug = $base;
        for ($i = 2; ServiceOffering::where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }
}
