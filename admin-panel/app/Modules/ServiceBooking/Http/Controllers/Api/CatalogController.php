<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Models\ServiceCategory;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer catalog API: /api/v1/service/categories, /categories/{id}, /catalog, /catalog/{id}.
 * Public (browsing needs no sign-in). Only published, active services in active categories are ever returned.
 * Responses use the common envelope { success, message, data, meta } and are cached (see CatalogCache).
 */
class CatalogController extends MarketplaceApiController
{
    private const TTL = 300;

    public function categories(Request $request): JsonResponse
    {
        $data = CatalogCache::remember('categories:' . ($request->boolean('featured') ? 'f' : 'a'), self::TTL, function () use ($request) {
            $rows = ServiceCategory::active()
                ->whereNull('parent_id')
                ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
                ->with(['children' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('sort_order')->orderBy('name')->get();

            return $rows->map(fn (ServiceCategory $c) => $this->categoryPayload($c, true))->values()->all();
        });

        return $this->ok($data);
    }

    public function category(int $id): JsonResponse
    {
        $data = CatalogCache::remember("category:$id", self::TTL, function () use ($id) {
            $c = ServiceCategory::active()->with(['children' => fn ($q) => $q->where('is_active', true)])->find($id);

            return $c ? $this->categoryPayload($c, true) : null;
        });

        return $data ? $this->ok($data) : $this->error('Category not found.', 'CATEGORY_NOT_FOUND', 404);
    }

    public function index(Request $request): JsonResponse
    {
        $v = $this->check($request, [
            'category_id' => ['nullable', 'integer'],
            'booking_type' => ['nullable', 'in:fixed,hourly,quotation,package'],
            'q' => ['nullable', 'string', 'max:80'],
            'featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:popular,price_asc,price_desc,rating,name'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $perPage = (int) ($v['per_page'] ?? 20);
        $page = (int) ($v['page'] ?? 1);
        $key = 'catalog:' . md5(json_encode([$v, $perPage, $page]));

        $payload = CatalogCache::remember($key, self::TTL, function () use ($v, $perPage, $page) {
            $query = ServiceOffering::visibleToCustomers()
                ->with(['variants' => fn ($q) => $q->where('is_active', true), 'packages' => fn ($q) => $q->where('is_active', true)])
                ->when(! empty($v['category_id']), function ($q) use ($v) {
                    // a parent category includes its sub-categories
                    $ids = ServiceCategory::where('id', $v['category_id'])->orWhere('parent_id', $v['category_id'])->pluck('id');
                    $q->whereIn('service_category_id', $ids);
                })
                ->when(! empty($v['booking_type']), fn ($q) => $q->where('booking_type', $v['booking_type']))
                ->when(! empty($v['q']), fn ($q) => $q->where('name', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $v['q']) . '%'))
                ->when(! empty($v['featured']), fn ($q) => $q->where('is_popular', true));

            match ($v['sort'] ?? 'popular') {
                'price_asc' => $query->orderBy('price'),
                'price_desc' => $query->orderByDesc('price'),
                'rating' => $query->orderByDesc('rating'),
                'name' => $query->orderBy('name'),
                default => $query->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('name'),
            };

            $p = $query->paginate($perPage, ['*'], 'page', $page);

            return [
                'data' => $p->getCollection()->map(fn (ServiceOffering $s) => $this->summary($s))->values()->all(),
                'meta' => ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()],
            ];
        });

        return $this->ok($payload['data'], $payload['meta']);
    }

    public function show(int $id): JsonResponse
    {
        $data = CatalogCache::remember("offering:$id", self::TTL, function () use ($id) {
            $s = ServiceOffering::visibleToCustomers()
                ->with([
                    'category', 'taxRule', 'policy', 'media',
                    'variants' => fn ($q) => $q->where('is_active', true),
                    'addons' => fn ($q) => $q->where('is_active', true),
                    'questions.options',
                    'packages' => fn ($q) => $q->where('is_active', true),
                    'packages.items.includedService:id,name',
                ])
                ->find($id);

            return $s ? $this->detail($s) : null;
        });

        return $data ? $this->ok($data) : $this->error('Service not found.', 'SERVICE_NOT_FOUND', 404);
    }

    // ---------- payloads ----------

    private function categoryPayload(ServiceCategory $c, bool $withChildren): array
    {
        return array_filter([
            'id' => $c->id,
            'parent_id' => $c->parent_id,
            'name' => $c->name,
            'slug' => $c->slug,
            'icon' => $c->icon,
            'image' => $c->image_url,
            'card_color' => $c->card_color,
            'description' => $c->description,
            'is_featured' => (bool) $c->is_featured,
            'children' => $withChildren ? $c->children->map(fn ($k) => $this->categoryPayload($k, false))->values()->all() : null,
        ], fn ($v) => $v !== null);
    }

    private function summary(ServiceOffering $s): array
    {
        return [
            'id' => $s->id,
            'category_id' => $s->service_category_id,
            'name' => $s->name,
            'slug' => $s->slug,
            'booking_type' => $s->type()->value,
            'description' => $s->description,
            'image' => $s->image_url,
            'duration_minutes' => (int) $s->duration_mins,
            'starting_price' => $s->startingPrice(),
            'mrp' => $s->mrp !== null ? (float) $s->mrp : null,
            'rating' => (float) $s->rating,
            'is_popular' => (bool) $s->is_popular,
        ];
    }

    private function detail(ServiceOffering $s): array
    {
        return $this->summary($s) + [
            'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name] : null,
            'warranty_days' => (int) $s->warranty_days,
            'inclusions' => (array) $s->inclusions,
            'exclusions' => (array) $s->exclusions,
            'required_skills' => (array) $s->required_skills,
            'pricing' => [
                'base_price' => (float) $s->price,
                'min_price' => $s->min_price !== null ? (float) $s->min_price : null,
                'max_price' => $s->max_price !== null ? (float) $s->max_price : null,
                'hourly' => $s->type()->value === 'hourly' ? [
                    'min_hours' => (float) $s->min_hours, 'max_hours' => $s->max_hours !== null ? (float) $s->max_hours : null,
                    'increment' => (float) $s->hour_increment, 'advance_percent' => $s->advance_percent !== null ? (float) $s->advance_percent : null,
                ] : null,
                'inspection' => $s->type()->value === 'quotation' ? [
                    'fee' => (float) $s->inspection_fee, 'fee_credited_to_work' => (bool) $s->inspection_fee_credited,
                ] : null,
                'tax' => $s->taxRule && $s->taxRule->is_active ? [
                    'name' => $s->taxRule->name, 'rate' => (float) $s->taxRule->rate, 'inclusive' => (bool) $s->taxRule->tax_inclusive,
                ] : null,
            ],
            'variants' => $s->variants->map(fn ($v) => [
                'id' => $v->id, 'name' => $v->name, 'price' => (float) $v->price, 'duration_minutes' => $v->duration_minutes,
            ])->values()->all(),
            'packages' => $s->packages->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'price' => (float) $p->package_price,
                'duration_minutes' => $p->duration_minutes,
                'items' => $p->items->map(fn ($i) => [
                    'service_id' => $i->included_service_id, 'name' => $i->includedService?->name, 'quantity' => (int) $i->quantity,
                ])->values()->all(),
            ])->values()->all(),
            'addons' => $s->addons->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'price' => (float) $a->price, 'pricing_type' => $a->pricing_type,
                'duration_minutes' => (int) $a->duration_minutes, 'max_quantity' => (int) $a->max_quantity,
            ])->values()->all(),
            'questions' => $s->questions->map(fn ($q) => [
                'id' => $q->id, 'question' => $q->question, 'type' => $q->question_type, 'required' => (bool) $q->is_required,
                'options' => $q->options->map(fn ($o) => ['label' => $o->option_label, 'value' => $o->option_value])->values()->all(),
            ])->values()->all(),
            'policy' => $s->policy ? $s->policy->snapshot() : null,
            'media' => $s->media->map(fn ($m) => ['type' => $m->media_type, 'url' => $m->url])->values()->all(),
            'seo' => ['title' => $s->seo_title ?: $s->name, 'description' => $s->seo_description],
        ];
    }

    // ---------- envelope ----------

    private function ok(mixed $data, array $meta = []): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Request completed successfully', 'data' => $data, 'meta' => (object) $meta]);
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code, 'errors' => (object) []], $status);
    }
}
