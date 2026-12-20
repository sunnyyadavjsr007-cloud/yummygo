<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Models\ServiceCoupon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin: discount codes for service bookings. */
class CouponAdminController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $now = now();
        $coupons = ServiceCoupon::withCount(['redemptions as used' => fn ($w) => $w->where('status', 'reserved')])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', '%' . strtoupper($q) . '%')->orWhere('title', 'like', "%{$q}%")))
            ->when($status === 'on', fn ($w) => $w->where('is_active', true)->where(fn ($x) => $x->whereNull('ends_at')->orWhere('ends_at', '>=', $now)))
            ->when($status === 'off', fn ($w) => $w->where('is_active', false))
            ->when($status === 'expired', fn ($w) => $w->whereNotNull('ends_at')->where('ends_at', '<', $now))
            ->when(in_array($request->query('funded_by'), ['platform', 'provider'], true), fn ($w) => $w->where('funded_by', $request->query('funded_by')))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        $given = (int) \DB::table('service_coupon_redemptions')->where('status', 'reserved')->sum('discount_minor');

        return view('panels.service.market.coupons', [
            'coupons' => $coupons, 'q' => $q, 'status' => $status, 'funded_by' => (string) $request->query('funded_by', ''),
            'kpi' => [
                'total' => ServiceCoupon::count(), 'live' => ServiceCoupon::where('is_active', true)->where(fn ($x) => $x->whereNull('ends_at')->orWhere('ends_at', '>=', $now))->count(),
                'uses' => (int) \DB::table('service_coupon_redemptions')->where('status', 'reserved')->count(), 'given' => $given / 100,
            ],
        ]);
    }

    public function form(?ServiceCoupon $coupon = null)
    {
        return view('panels.service.market.coupon-form', ['coupon' => $coupon, 'services' => ServiceOffering::orderBy('name')->get(['id', 'name'])]);
    }

    public function show(ServiceCoupon $coupon)
    {
        $rows = \DB::table('service_coupon_redemptions as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')->leftJoin('service_bookings as b', 'b.id', '=', 'r.booking_id')
            ->where('r.coupon_id', $coupon->id)->orderByDesc('r.id')->limit(100)
            ->get(['r.id', 'r.created_at', 'r.status', 'r.discount_minor', 'r.booking_id', 'b.booking_number', 'u.name as customer']);

        return view('panels.service.market.coupon-show', [
            'coupon' => $coupon, 'rows' => $rows,
            'used' => $coupon->usedCount(), 'given' => (int) $rows->where('status', 'reserved')->sum('discount_minor') / 100,
            'services' => $coupon->service_ids ? ServiceOffering::whereIn('id', $coupon->service_ids)->pluck('name')->all() : [],
        ]);
    }

    public function save(Request $request, ?ServiceCoupon $coupon = null): RedirectResponse
    {
        // codes are kept in capitals, so "summer" and "SUMMER" are the same code (and the duplicate check must see that)
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $d = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('service_coupons', 'code')->ignore($coupon?->id)],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', 'in:percent,flat'],
            'value' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'max_discount' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'], 'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'first_booking_only' => ['nullable', 'boolean'], 'funded_by' => ['required', 'in:platform,provider'],
            'service_ids' => ['nullable', 'array'], 'service_ids.*' => ['integer', 'exists:service_catalog_items,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if ($d['discount_type'] === 'percent' && $d['value'] > 100) {
            return back()->withInput()->withErrors(['value' => 'A percentage cannot be more than 100.']);
        }

        $attrs = [
            'code' => $d['code'], 'title' => $d['title'], 'description' => $d['description'] ?? null, 'discount_type' => $d['discount_type'], 'value' => $d['value'],
            'max_discount_minor' => isset($d['max_discount']) ? Money::toMinor($d['max_discount']) : null, 'min_order_minor' => Money::toMinor($d['min_order'] ?? 0),
            'starts_at' => $d['starts_at'] ?? null, 'ends_at' => $d['ends_at'] ?? null, 'usage_limit' => $d['usage_limit'] ?? null, 'per_user_limit' => $d['per_user_limit'] ?? 1,
            'first_booking_only' => (bool) ($d['first_booking_only'] ?? false), 'funded_by' => $d['funded_by'],
            'service_ids' => ! empty($d['service_ids']) ? array_map('intval', $d['service_ids']) : null, 'is_active' => (bool) ($d['is_active'] ?? true),
        ];
        $coupon ? $coupon->update($attrs) : ($coupon = ServiceCoupon::create($attrs));
        AdminAudit::record('coupon.saved', 'service_coupon', $coupon->id, null, ['code' => $coupon->code], null, $request->user()->id);

        return redirect()->route('admin.service-panel.market.coupons.show', $coupon)->with('success', 'Code ' . $coupon->code . ' saved.');
    }

    public function toggle(Request $request, ServiceCoupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);
        AdminAudit::record('coupon.toggled', 'service_coupon', $coupon->id, null, ['is_active' => $coupon->is_active], null, $request->user()->id);

        return back()->with('success', $coupon->code . ($coupon->is_active ? ' is on.' : ' is off.'));
    }
}
