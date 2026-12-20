<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\HomeLayoutApiController;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\HomeBuilderLayout;
use App\Models\HomeBuilderTemplate;
use App\Models\MenuItem;
use App\Models\ProductCardDesign;
use App\Models\PromoCode;
use App\Models\Promotion;
use App\Models\Restaurant;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeLayoutController extends Controller
{
    private function availableServices(): array
    {
        $services = Service::query()
            ->whereIn('slug', Service::CORE_SLUGS)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['slug', 'name', 'header_label', 'header_color', 'is_active'])
            ->mapWithKeys(fn (Service $s) => [
                $s->slug => [
                    'slug' => $s->slug,
                    'name' => $s->name,
                    'color' => $s->header_color ?: '#059669',
                    'is_active' => (bool) $s->is_active,
                ],
            ])
            ->all();

        $services['food_deals'] = [
            'slug' => 'food_deals',
            'name' => 'Restaurant Deals Screen',
            'color' => '#2563EB',
            'is_active' => true,
        ];

        $services['brand_screen'] = [
            'slug' => 'brand_screen',
            'name' => 'Brand Screen Layout',
            'color' => '#0F766E',
            'is_active' => true,
        ];

        return $services;
    }

    public function index(Request $request): View
    {
        $services = $this->availableServices();
        $selectedService = $request->string('service', '')->toString();

        $layouts = HomeBuilderLayout::query()
            ->when($selectedService !== '', fn ($q) => $q->where('service_slug', $selectedService))
            ->orderByDesc('is_active')
            ->orderByDesc('updated_at')
            ->get();

        return view('admin.home-layouts.index', [
            'layouts' => $layouts,
            'services' => $services,
            'selectedService' => $selectedService,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'service_slug' => ['required', 'string', 'max:60'],
            'home_type' => ['nullable', 'in:normal,category_wise'],
        ]);

        $starter = HomeBuilderLayout::starterConfig($data['service_slug']);

        $layout = HomeBuilderLayout::create([
            'name' => $data['name'],
            'service_slug' => $data['service_slug'],
            'home_type' => $data['home_type'] ?? 'normal',
            'status' => 'draft',
            'is_active' => true,
            'draft_json' => $starter,
            'published_json' => $starter,
            'published_at' => now(),
            'created_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.home-layouts.edit', $layout)
            ->with('success', 'Home layout created for service "' . $layout->service_slug . '". Customize sections and publish.');
    }

    public function edit(HomeBuilderLayout $homeLayout): View
    {
        $cardDesigns = ProductCardDesign::orderByDesc('is_default')->get(['id', 'name', 'slug', 'config', 'is_default']);
        if ($cardDesigns->isEmpty()) {
            ProductCardDesign::seedDefault();
            $cardDesigns = ProductCardDesign::orderByDesc('is_default')->get(['id', 'name', 'slug', 'config', 'is_default']);
        }
        $services = $this->availableServices();

        return view('admin.home-layouts.editor', [
            'layout' => $homeLayout,
            'services' => $services,
            'serviceInfo' => $services[$homeLayout->service_slug] ?? ['slug' => $homeLayout->service_slug, 'name' => ucfirst($homeLayout->service_slug), 'color' => '#059669'],
            'sectionTypes' => HomeBuilderLayout::sectionTypesForService($homeLayout->service_slug),
            'cardDesigns' => $cardDesigns,
            'categories' => GlobalMenuCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'cuisines' => Cuisine::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'restaurants' => Restaurant::query()->where('is_verified', true)->orderBy('name')->get(['id', 'name', 'service_type']),
            'promotions' => Promotion::query()->orderByDesc('id')->limit(100)->get(['id', 'title', 'status', 'restaurant_id']),
            'promoCodes' => PromoCode::query()->orderByDesc('id')->limit(100)->get(['id', 'code', 'title', 'is_active', 'restaurant_id']),
            'menuItems' => MenuItem::query()->where('is_available', true)->orderBy('name')->limit(200)->get(['id', 'name', 'restaurant_id']),
            'templates' => HomeBuilderTemplate::query()
                ->where(fn ($q) => $q->whereNull('service_slug')->orWhere('service_slug', $homeLayout->service_slug))
                ->orderBy('name')->get(['id', 'name', 'section']),
            'draft' => $homeLayout->draft_json ?: HomeBuilderLayout::starterConfig($homeLayout->service_slug),
            'hasUnpublished' => $homeLayout->hasUnpublishedChanges(),
        ]);
    }

    public function save(Request $request, HomeBuilderLayout $homeLayout): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'draft' => ['required', 'array'],
            'publish' => ['nullable', 'boolean'],
            'scheduled_publish_at' => ['nullable', 'date'],
        ]);

        $payload = [
            'name' => $data['name'],
            'draft_json' => $data['draft'],
        ];

        if ($request->has('scheduled_publish_at')) {
            $payload['scheduled_publish_at'] = $data['scheduled_publish_at'] ?? null;
        }

        $homeLayout->update($payload);

        if ($request->boolean('publish')) {
            $homeLayout->publishDraft();
        }

        $message = $request->boolean('publish')
            ? 'Layout published live.'
            : (($payload['scheduled_publish_at'] ?? null) ? 'Draft saved and scheduled to go live.' : 'Draft saved.');

        if ($request->wantsJson()) {
            $fresh = $homeLayout->fresh();

            return response()->json([
                'success' => true,
                'message' => $message,
                'status' => $fresh->status,
                'has_unpublished' => $fresh->hasUnpublishedChanges(),
                'scheduled_publish_at' => $fresh->scheduled_publish_at?->format('Y-m-d\TH:i'),
            ]);
        }

        return back()->with('success', $message);
    }

    /** Real preview: the draft resolved by the very same code the apps use, with live catalogue data. */
    public function preview(Request $request, HomeBuilderLayout $homeLayout): JsonResponse
    {
        $data = $request->validate([
            'draft' => ['required', 'array'],
            'lat' => ['nullable', 'numeric'],
            'lng' => ['nullable', 'numeric'],
            'platform' => ['nullable', 'in:app,tablet,web'],
            'tab' => ['nullable', 'string', 'max:80'],
        ]);

        $payload = app(HomeLayoutApiController::class)->payloadFor(
            $homeLayout->service_slug,
            $data['draft'],
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
            15.0,
            $data['platform'] ?? 'app',
            true,
            $data['tab'] ?? null,
        );

        return response()->json($payload);
    }

    /** Throw the draft away and start again from what is live. */
    public function revert(HomeBuilderLayout $homeLayout): JsonResponse
    {
        if ($homeLayout->published_json) {
            $homeLayout->update(['draft_json' => $homeLayout->published_json, 'scheduled_publish_at' => null]);
        }

        return response()->json(['success' => true, 'draft' => $homeLayout->fresh()->draft_json]);
    }

    public function duplicate(HomeBuilderLayout $homeLayout): RedirectResponse
    {
        $copy = $homeLayout->replicate(['published_at', 'scheduled_publish_at']);
        $copy->name = $homeLayout->name . ' (copy)';
        $copy->status = 'draft';
        $copy->is_active = false;
        $copy->published_json = null;
        $copy->tabs_published = null;
        $copy->draft_json = $homeLayout->draft_json;
        $copy->save();

        return redirect()->route('admin.home-layouts.edit', $copy)->with('success', 'Layout duplicated. It is hidden until you switch it on.');
    }

    public function toggle(HomeBuilderLayout $homeLayout): RedirectResponse
    {
        $homeLayout->update(['is_active' => ! $homeLayout->is_active]);

        return back()->with('success', 'Layout visibility updated.');
    }

    public function destroy(HomeBuilderLayout $homeLayout): RedirectResponse
    {
        $homeLayout->delete();

        return redirect()->route('admin.home-layouts.index')->with('success', 'Home layout deleted.');
    }

    /**
     * Picture types the builder accepts. They are checked by the file's extension: the server's guess at a file's content
     * type is wrong for many ordinary SVG and AVIF files, which made good uploads fail with a 422.
     */
    private const PICTURE_TYPES = ['jpg', 'jpeg', 'jfif', 'png', 'gif', 'webp', 'avif', 'bmp', 'svg'];

    private function validateUpload(Request $request, array $types, int $maxKb): void
    {
        $request->validate(
            ['image' => ['required', 'file', 'extensions:' . implode(',', $types), "max:{$maxKb}"]],
            [
                'image.required' => 'Choose a file to upload.',
                'image.extensions' => 'That file type is not supported. Use ' . strtoupper(implode(', ', array_slice($types, 0, 6))) . ' or similar.',
                'image.max' => 'That file is too large. The limit is ' . round($maxKb / 1024) . ' MB.',
                'image.uploaded' => 'The file could not be uploaded. Try again, or use a smaller file.',
            ]
        );
    }

    /** Picture upload for builder sections (hero background, hero cards, banners). Returns a public URL. */
    public function uploadImage(Request $request): JsonResponse
    {
        $this->validateUpload($request, self::PICTURE_TYPES, 8192);
        $path = \App\Services\MediaStorage::store($request->file('image'), 'home-builder');

        return response()->json(['success' => true, 'url' => \App\Services\MediaStorage::url($path)]);
    }

    /** Media for hero canvas layers and banners: pictures, animated GIF / WebP, Lottie JSON. */
    public function uploadMedia(Request $request): JsonResponse
    {
        $this->validateUpload($request, [...self::PICTURE_TYPES, 'json'], 10240);
        $path = \App\Services\MediaStorage::store($request->file('image'), 'home-builder');

        return response()->json(['success' => true, 'url' => \App\Services\MediaStorage::url($path)]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'service_slug' => ['nullable', 'string', 'max:60'],
            'section' => ['required', 'array'],
        ]);

        $template = HomeBuilderTemplate::create($data + ['created_by' => $request->user()?->id]);

        return response()->json(['success' => true, 'template' => $template->only(['id', 'name', 'section'])]);
    }

    public function destroyTemplate(HomeBuilderTemplate $template): JsonResponse
    {
        $template->delete();

        return response()->json(['success' => true]);
    }
}
