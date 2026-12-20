<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Finance\PayoutService;
use App\Modules\ServiceBooking\Finance\SettlementService;
use App\Modules\ServiceBooking\Http\Controllers\Api\Concerns\ResolvesProvider;
use App\Modules\ServiceBooking\Models\ProviderEarning;
use App\Modules\ServiceBooking\Models\ProviderPayout;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A provider's own money: what they are owed, what each job earned, and payouts. Only the account owner may see it. */
class ProviderFinanceApiController extends MarketplaceApiController
{
    use ResolvesProvider;

    public function __construct(private SettlementService $settlement, private PayoutService $payouts)
    {
    }

    public function earnings(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'finance');
        $v = $this->check($request, ['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $p = ProviderEarning::where('provider_id', $provider->id)->with('booking:id,booking_number,service_catalog_item_id,scheduled_at')->orderByDesc('id')->paginate((int) ($v['per_page'] ?? 20));
        $bal = $this->settlement->balance($provider);

        return $this->ok([
            'balance' => ['available' => Money::fromMinor($bal['available']), 'pending' => Money::fromMinor($bal['pending']), 'in_payout' => Money::fromMinor($bal['in_payout']), 'paid' => Money::fromMinor($bal['paid'])],
            'minimum_payout' => Money::fromMinor($this->payouts->minimumMinor()),
            'items' => $p->getCollection()->map(fn ($e) => [
                'id' => $e->id, 'kind' => $e->kind, 'booking_number' => $e->booking?->booking_number, 'collected_as' => $e->collected_as,
                'gross' => Money::fromMinor($e->gross_minor), 'commission' => Money::fromMinor($e->commission_minor), 'net' => Money::fromMinor($e->net_minor),
                'status' => $e->status, 'available_at' => $e->available_at?->toIso8601String(), 'at' => $e->created_at?->toIso8601String(),
            ])->values()->all(),
        ], ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()]);
    }

    public function payouts(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'finance');

        return $this->ok(ProviderPayout::where('provider_id', $provider->id)->orderByDesc('id')->limit(50)->get()->map(fn ($p) => $this->present($p))->values()->all());
    }

    public function requestPayout(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'finance');
        try {
            return $this->ok($this->present($this->payouts->request($provider)), [], 'Payout requested. We will pay it to your verified bank account.', 201);
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode, 'errors' => (object) ['rules' => $e->errors]], $e->httpStatus());
        }
    }

    private function present(ProviderPayout $p): array
    {
        return [
            'id' => $p->id, 'amount' => Money::fromMinor($p->amount_minor), 'status' => $p->status, 'reference' => $p->reference,
            'bank' => $p->bank_snapshot, 'requested_at' => $p->created_at?->toIso8601String(), 'paid_at' => $p->status === ProviderPayout::PAID ? $p->processed_at?->toIso8601String() : null,
        ];
    }

    private function ok(mixed $data, array $meta = [], string $message = 'Request completed successfully', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) $meta], $status);
    }
}
