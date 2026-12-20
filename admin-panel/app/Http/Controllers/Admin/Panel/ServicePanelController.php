<?php

namespace App\Http\Controllers\Admin\Panel;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCategory;
use App\Models\ServiceProfessional;
use App\Models\ServiceSlotTemplate;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Service Booking panel — the "services" vertical (home & professional services). */
class ServicePanelController extends Controller
{
    // ───────────── dashboard ─────────────
    public function dashboard()
    {
        $today = now()->toDateString();
        $stats = [
            'today' => ServiceBooking::whereDate('scheduled_date', $today)->whereNotIn('status', ['cancelled'])->count(),
            'upcoming' => ServiceBooking::whereDate('scheduled_date', '>', $today)->whereNotIn('status', ['cancelled', 'completed'])->count(),
            'unassigned' => ServiceBooking::where('status', 'confirmed')->whereNull('service_professional_id')->count(),
            'in_progress' => ServiceBooking::whereIn('status', ['pro_assigned', 'arrived', 'in_progress'])->count(),
            'completed' => ServiceBooking::where('status', 'completed')->count(),
            'revenue' => (float) ServiceBooking::where('status', 'completed')->sum('amount'),
            'pros' => ServiceProfessional::where('is_active', true)->count(),
            'catalog' => ServiceCatalogItem::where('is_active', true)->count(),
        ];
        $recent = ServiceBooking::with(['user', 'item', 'professional'])->latest()->limit(8)->get();

        return view('panels.service.dashboard', compact('stats', 'recent'));
    }

    // ───────────── bookings ─────────────
    public function bookings(Request $request)
    {
        $status = $request->query('status');
        $bookings = ServiceBooking::query()
            ->with(['user', 'item.category', 'professional'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->query('date'), fn ($q, $d) => $q->whereDate('scheduled_date', $d))
            ->when($request->query('q'), fn ($q, $s) => $q->where('booking_number', 'like', "%{$s}%"))
            ->orderByDesc('scheduled_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();
        $professionals = ServiceProfessional::where('is_active', true)->orderBy('name')->get();

        return view('panels.service.bookings', compact('bookings', 'status', 'professionals'));
    }

    public function updateBooking(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $v = $request->validate([
            'status' => ['required', 'in:' . implode(',', ServiceBooking::STATUSES)],
            'service_professional_id' => ['nullable', 'integer', 'exists:service_professionals,id'],
            'cancel_reason' => ['nullable', 'string', 'max:250'],
        ]);

        $u = ['status' => $v['status']];
        if (! empty($v['service_professional_id'])) {
            $u['service_professional_id'] = $v['service_professional_id'];
            if ($v['status'] === 'confirmed') {
                $u['status'] = 'pro_assigned';
            }
            if (! $booking->assigned_at) {
                $u['assigned_at'] = now();
            }
        }
        $wasCompleted = $booking->status === 'completed';
        match ($u['status']) {
            'arrived' => $u['arrived_at'] = $booking->arrived_at ?: now(),
            'in_progress' => $u['started_at'] = $booking->started_at ?: now(),
            'completed' => $u += ['completed_at' => $booking->completed_at ?: now(), 'payment_status' => $booking->payment_method === 'cash' ? 'paid' : $booking->payment_status],
            'cancelled' => $u += ['cancelled_at' => $booking->cancelled_at ?: now(), 'cancel_reason' => $v['cancel_reason'] ?? $booking->cancel_reason],
            default => null,
        };
        $booking->update($u);

        if ($u['status'] === 'completed' && ! $wasCompleted) {
            $booking->professional?->increment('jobs_completed');
            $booking->item?->increment('bookings_count');
        }

        return back()->with('success', "Booking {$booking->booking_number} updated.");
    }

    // ───────────── categories ─────────────
    public function categories()
    {
        return view('panels.service.categories', ['categories' => ServiceCategory::withCount('items')->orderBy('sort_order')->get()]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $d = $this->categoryData($request);
        $d['slug'] = $this->uniqueSlug(ServiceCategory::class, $d['name']);
        ServiceCategory::create($d);

        return back()->with('success', 'Category created.');
    }

    public function updateCategory(Request $request, ServiceCategory $category): RedirectResponse
    {
        $category->update($this->categoryData($request, $category));

        return back()->with('success', 'Category updated.');
    }

    public function destroyCategory(ServiceCategory $category): RedirectResponse
    {
        if ($category->items()->exists()) {
            return back()->with('error', 'Remove or move its services first.');
        }
        $category->delete();

        return back()->with('success', 'Category removed.');
    }

    private function categoryData(Request $request, ?ServiceCategory $existing = null): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:64'],
            'card_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'max:4096'],
            'parent_id' => ['nullable', 'integer', 'exists:service_categories,id'],
        ]);
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['is_active'] = $request->boolean('is_active');
        $d['is_featured'] = $request->boolean('is_featured');
        // two levels only (category > sub-category); a category cannot be its own parent
        $d['parent_id'] = $d['parent_id'] ?? null;
        if ($d['parent_id']) {
            $parent = ServiceCategory::find($d['parent_id']);
            if (($existing && (int) $existing->id === (int) $d['parent_id']) || ($parent && $parent->parent_id)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'Choose a top-level category as the parent.']);
            }
            if ($existing && $existing->children()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'This category has sub-categories, so it cannot become a sub-category itself.']);
            }
        }
        unset($d['image']);
        if ($request->hasFile('image')) {
            $d['image'] = MediaStorage::store($request->file('image'), 'service-categories');
        }

        return $d;
    }

    // ───────────── catalogue ─────────────
    public function catalog(Request $request)
    {
        $items = ServiceCatalogItem::with('category')
            ->when($request->query('category'), fn ($q, $c) => $q->where('service_category_id', $c))
            ->orderBy('service_category_id')->orderBy('sort_order')->orderBy('name')
            ->paginate(30)->withQueryString();

        return view('panels.service.catalog', ['items' => $items, 'categories' => ServiceCategory::orderBy('sort_order')->get()]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $d = $this->itemData($request);
        $d['slug'] = $this->uniqueSlug(ServiceCatalogItem::class, $d['name']);
        ServiceCatalogItem::create($d);

        return back()->with('success', 'Service added to the catalogue.');
    }

    public function updateItem(Request $request, ServiceCatalogItem $item): RedirectResponse
    {
        $item->update($this->itemData($request));

        return back()->with('success', 'Service updated.');
    }

    public function destroyItem(ServiceCatalogItem $item): RedirectResponse
    {
        if (ServiceBooking::where('service_catalog_item_id', $item->id)->exists()) {
            $item->update(['is_active' => false]);

            return back()->with('success', 'Service has bookings, so it was deactivated instead of deleted.');
        }
        $item->delete();

        return back()->with('success', 'Service removed.');
    }

    private function itemData(Request $request): array
    {
        $d = $request->validate([
            'service_category_id' => ['required', 'integer', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_mins' => ['required', 'integer', 'min:10', 'max:1440'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'mrp' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'gte:price'],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'inclusions' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);
        $d['warranty_days'] = $d['warranty_days'] ?? 0;
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $d['inclusions'] = collect(preg_split('/\r?\n|,/', (string) ($d['inclusions'] ?? '')))->map('trim')->filter()->values()->all();
        $d['is_active'] = $request->boolean('is_active');
        $d['is_popular'] = $request->boolean('is_popular');
        unset($d['image']);
        if ($request->hasFile('image')) {
            $d['image'] = MediaStorage::store($request->file('image'), 'service-items');
        }

        return $d;
    }

    // ───────────── professionals ─────────────
    public function professionals()
    {
        return view('panels.service.professionals', [
            'pros' => ServiceProfessional::withCount('bookings')->orderBy('name')->get(),
            'categories' => ServiceCategory::orderBy('sort_order')->get(),
        ]);
    }

    public function storePro(Request $request): RedirectResponse
    {
        ServiceProfessional::create($this->proData($request));

        return back()->with('success', 'Professional added.');
    }

    public function updatePro(Request $request, ServiceProfessional $pro): RedirectResponse
    {
        $pro->update($this->proData($request));

        return back()->with('success', 'Professional updated.');
    }

    public function destroyPro(ServiceProfessional $pro): RedirectResponse
    {
        if ($pro->bookings()->exists()) {
            $pro->update(['is_active' => false]);

            return back()->with('success', 'Professional has job history, so was deactivated instead of deleted.');
        }
        $pro->delete();

        return back()->with('success', 'Professional removed.');
    }

    private function proData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:service_categories,id'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $d['category_ids'] = array_map('intval', $d['category_ids'] ?? []);
        $d['is_active'] = $request->boolean('is_active');
        unset($d['photo']);
        if ($request->hasFile('photo')) {
            $d['photo'] = MediaStorage::store($request->file('photo'), 'service-pros');
        }

        return $d;
    }

    // ───────────── slots ─────────────
    public function slots()
    {
        return view('panels.service.slots', ['slots' => ServiceSlotTemplate::orderBy('start_time')->get()]);
    }

    public function storeSlot(Request $request): RedirectResponse
    {
        ServiceSlotTemplate::create($this->slotData($request));

        return back()->with('success', 'Time slot added.');
    }

    public function updateSlot(Request $request, ServiceSlotTemplate $slot): RedirectResponse
    {
        $slot->update($this->slotData($request));

        return back()->with('success', 'Time slot updated.');
    }

    public function destroySlot(ServiceSlotTemplate $slot): RedirectResponse
    {
        $slot->delete();

        return back()->with('success', 'Time slot removed.');
    }

    private function slotData(Request $request): array
    {
        $d = $request->validate([
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
        ]);
        $d['label'] = date('g:i A', strtotime($d['start_time'])) . ' - ' . date('g:i A', strtotime($d['end_time']));
        $d['is_active'] = $request->boolean('is_active');

        return $d;
    }

    private function uniqueSlug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $i = 2;
        while ($model::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
