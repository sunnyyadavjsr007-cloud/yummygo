<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin: how the marketplace is doing, over a chosen period, and CSV exports for accounting. Everything is read-only
 * and worked out from the same records the rest of the system uses, so it always agrees with the booking pages.
 */
class ReportsAdminController extends Controller
{
    private const EXPORTS = ['bookings', 'payments', 'refunds', 'earnings', 'payouts', 'ledger'];

    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);
        $b = fn () => DB::table('service_bookings')->where('service_bookings.engine', 'marketplace')->whereBetween('service_bookings.created_at', [$from, $to]);

        $created = $b()->count();
        $completed = $b()->whereIn('service_bookings.status', ['completed', 'closed'])->count();
        $cancelled = $b()->where('service_bookings.status', 'cancelled')->count();
        $finished = $completed + $cancelled;

        $summary = [
            'Bookings made' => $created,
            'Completed' => $completed,
            'Cancelled' => $cancelled,
            'Completion rate' => $finished ? round($completed / $finished * 100) . '%' : '–',
            'Value of completed jobs' => \App\Support\Currency::symbol() . number_format((float) $b()->whereIn('service_bookings.status', ['completed', 'closed'])->sum('service_bookings.total'), \App\Models\AppSetting::currencyDecimals()),
            'Paid online' => \App\Support\Currency::symbol() . number_format(DB::table('service_payments')->where('status', 'paid')->whereBetween('paid_at', [$from, $to])->sum('amount_minor') / 100, \App\Models\AppSetting::currencyDecimals()),
            'Refunded' => \App\Support\Currency::symbol() . number_format(DB::table('service_refunds')->where('status', 'processed')->whereBetween('processed_at', [$from, $to])->sum('amount_minor') / 100, \App\Models\AppSetting::currencyDecimals()),
            'Commission earned' => \App\Support\Currency::symbol() . number_format(DB::table('service_earnings')->where('kind', 'booking')->whereBetween('created_at', [$from, $to])->sum('commission_minor') / 100, \App\Models\AppSetting::currencyDecimals()),
            'Disputes raised' => DB::table('service_booking_issues')->where('type', 'dispute')->whereBetween('created_at', [$from, $to])->count(),
            'Average rating' => ($avg = DB::table('service_reviews')->where('status', 'published')->whereBetween('created_at', [$from, $to])->avg('rating')) ? number_format((float) $avg, 2) : '–',
        ];

        $perDay = $b()->selectRaw('date(service_bookings.created_at) as d, count(*) as n')->groupBy('d')->orderBy('d')->pluck('n', 'd');
        $byStatus = $b()->selectRaw('service_bookings.status as status, count(*) as n')->groupBy('service_bookings.status')->orderByDesc('n')->pluck('n', 'status');

        $byService = $b()->join('service_catalog_items as s', 's.id', '=', 'service_bookings.service_catalog_item_id')
            ->selectRaw("s.name, count(*) as bookings, sum(case when service_bookings.status in ('completed','closed') then 1 else 0 end) as completed, sum(case when service_bookings.status in ('completed','closed') then service_bookings.total else 0 end) as revenue")
            ->groupBy('s.id', 's.name')->orderByDesc('bookings')->limit(15)->get();

        return view('panels.service.market.reports', [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'summary' => $summary, 'perDay' => $perDay, 'byStatus' => $byStatus, 'byService' => $byService,
            'providers' => $this->providerPerformance($from, $to), 'cancelledBy' => DB::table('service_booking_cancellations')->whereBetween('created_at', [$from, $to])->selectRaw('actor_type, count(*) as n')->groupBy('actor_type')->pluck('n', 'actor_type'),
            'coupons' => DB::table('service_coupon_redemptions as r')->join('service_coupons as c', 'c.id', '=', 'r.coupon_id')->where('r.status', 'reserved')->whereBetween('r.created_at', [$from, $to])
                ->selectRaw('c.code, count(*) as uses, sum(r.discount_minor) as discount')->groupBy('c.id', 'c.code')->orderByDesc('uses')->limit(10)->get(),
            'exports' => self::EXPORTS,
        ]);
    }

    /** One row per provider: how reliable and how well liked they are in the period. */
    private function providerPerformance(Carbon $from, Carbon $to)
    {
        $offers = DB::table('service_dispatch_offers')->whereBetween('created_at', [$from, $to])
            ->selectRaw("provider_id, count(*) as offered, sum(case when response_status = 'accepted' then 1 else 0 end) as accepted")->groupBy('provider_id')->get()->keyBy('provider_id');
        $jobs = DB::table('service_bookings')->where('engine', 'marketplace')->whereNotNull('provider_id')->whereBetween('created_at', [$from, $to])
            ->selectRaw("provider_id, sum(case when status in ('completed','closed') then 1 else 0 end) as completed, sum(case when status = 'no_show' then 1 else 0 end) as no_shows")->groupBy('provider_id')->get()->keyBy('provider_id');
        $earned = DB::table('service_earnings')->whereBetween('created_at', [$from, $to])->selectRaw('provider_id, sum(net_minor) as net')->groupBy('provider_id')->pluck('net', 'provider_id');
        $released = DB::table('service_booking_assignments')->where('status', 'released')->whereBetween('created_at', [$from, $to])->selectRaw('provider_id, count(*) as n')->groupBy('provider_id')->pluck('n', 'provider_id');

        return DB::table('service_providers')->select('id', 'display_name', 'rating_avg', 'rating_count')->orderBy('display_name')->get()->map(function ($p) use ($offers, $jobs, $earned, $released) {
            $o = $offers[$p->id] ?? null;
            $j = $jobs[$p->id] ?? null;

            return [
                'name' => $p->display_name, 'offered' => (int) ($o->offered ?? 0), 'accepted' => (int) ($o->accepted ?? 0),
                'acceptance' => ($o && $o->offered) ? round($o->accepted / $o->offered * 100) . '%' : '–',
                'completed' => (int) ($j->completed ?? 0), 'handed_back' => (int) ($released[$p->id] ?? 0), 'no_shows' => (int) ($j->no_shows ?? 0),
                'rating' => $p->rating_avg !== null ? number_format((float) $p->rating_avg, 2) . " ({$p->rating_count})" : '–', 'earned' => (int) ($earned[$p->id] ?? 0),
            ];
        })->filter(fn ($r) => $r['offered'] || $r['completed'] || $r['handed_back'] || $r['no_shows'] || $r['earned'])->values();
    }

    public function export(Request $request, string $type): StreamedResponse
    {
        abort_unless(in_array($type, self::EXPORTS, true), 404);
        [$from, $to] = $this->range($request);

        [$headers, $query] = match ($type) {
            'bookings' => [['Id', 'Booking', 'Created', 'Scheduled', 'Service', 'Status', 'Payment method', 'Payment status', 'Subtotal', 'Discount', 'Tax', 'Total'],
                DB::table('service_bookings as b')->leftJoin('service_catalog_items as s', 's.id', '=', 'b.service_catalog_item_id')->where('b.engine', 'marketplace')->whereBetween('b.created_at', [$from, $to])->orderBy('b.id')
                    ->select('b.id as id', 'b.booking_number', 'b.created_at', 'b.scheduled_at', 's.name', 'b.status', 'b.payment_method', 'b.payment_status', 'b.subtotal', 'b.discount', 'b.tax', 'b.total')],
            'payments' => [['Payment', 'Created', 'Paid at', 'Booking id', 'Gateway', 'Amount', 'Status', 'Gateway reference'],
                DB::table('service_payments')->whereBetween('created_at', [$from, $to])->orderBy('id')->select('id', 'created_at', 'paid_at', 'booking_id', 'gateway', DB::raw('amount_minor / 100.0 as amount'), 'status', DB::raw('coalesce(gateway_payment_id, gateway_order_id) as ref'))],
            'refunds' => [['Refund', 'Created', 'Processed at', 'Booking id', 'Amount', 'Status', 'Reason', 'By'],
                DB::table('service_refunds')->whereBetween('created_at', [$from, $to])->orderBy('id')->select('id', 'created_at', 'processed_at', 'booking_id', DB::raw('amount_minor / 100.0 as amount'), 'status', 'reason', 'initiated_by')],
            'earnings' => [['Earning', 'Created', 'Booking id', 'Provider id', 'Type', 'Collected', 'Price', 'Commission', 'Provider gets', 'Status'],
                DB::table('service_earnings')->whereBetween('created_at', [$from, $to])->orderBy('id')->select('id', 'created_at', 'booking_id', 'provider_id', 'kind', 'collected_as', DB::raw('gross_minor / 100.0 as gross'), DB::raw('commission_minor / 100.0 as commission'), DB::raw('net_minor / 100.0 as net'), 'status')],
            'payouts' => [['Payout', 'Requested', 'Provider id', 'Amount', 'Status', 'Bank reference', 'Paid at'],
                DB::table('service_payouts')->whereBetween('created_at', [$from, $to])->orderBy('id')->select('id', 'created_at', 'provider_id', DB::raw('amount_minor / 100.0 as amount'), 'status', 'reference', 'processed_at')],
            'ledger' => [['Entry', 'When', 'Booking id', 'Account', 'Account id', 'Type', 'Credit', 'Debit', 'Note'],
                DB::table('service_ledger_entries')->whereBetween('created_at', [$from, $to])->orderBy('id')
                    ->select('id', 'created_at', 'booking_id', 'account', 'account_id', 'entry_type', DB::raw("case when direction = 'credit' then amount_minor / 100.0 else null end as credit"), DB::raw("case when direction = 'debit' then amount_minor / 100.0 else null end as debit"), 'note')],
        };

        return response()->streamDownload(function () use ($headers, $query, $type) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the file as UTF-8
            fputcsv($out, $headers);
            $query->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, array_map([$this, 'safeCell'], array_values((array) $r)));
                }
            }, $type === 'bookings' ? 'b.id' : 'id', $type === 'bookings' ? 'id' : null);
            fclose($out);
        }, "service-{$type}-{$from->toDateString()}-to-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A spreadsheet runs a cell that starts with = + - or @ as a formula. Text typed by customers must never do that. */
    private function safeCell(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        // a date typed wrongly in the address bar falls back to the default instead of breaking the page
        $parse = function (?string $v) {
            try {
                return $v !== null && $v !== '' ? Carbon::parse($v) : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $to = ($parse($request->query('to')) ?? now())->endOfDay();
        $from = ($parse($request->query('from')) ?? $to->copy()->subDays(29))->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }
        // a year at most, so a typo cannot make the page scan everything
        if ($from->lt($to->copy()->subDays(366))) {
            $from = $to->copy()->subDays(366)->startOfDay();
        }

        return [$from, $to];
    }
}
