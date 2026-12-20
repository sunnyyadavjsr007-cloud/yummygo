<?php

namespace App\Services;

use App\Models\DriverCashCollectionBatch;
use App\Models\DriverCashCollectionItem;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DriverCashCollectionService
{
    public function outstandingOrdersForDriver(User $driver, ?int $branchId = null): Collection
    {
        return $this->outstandingOrderQuery($branchId)
            ->where('driver_id', $driver->id)
            ->with(['restaurant:id,name', 'branch:id,name,code'])
            ->orderBy('cash_collected_at')
            ->get()
            ->map(function (Order $order) {
                $order->cod_outstanding_amount = $this->outstandingAmount($order);

                return $order;
            });
    }

    public function summaryForDriver(User $driver, ?int $branchId = null): array
    {
        return $this->summaryFromQuery(
            $this->cashOrderQuery($branchId)->where('driver_id', $driver->id)
        );
    }

    public function summaryForScope(?int $branchId = null): array
    {
        return $this->summaryFromQuery($this->cashOrderQuery($branchId));
    }

    public function batchQuery(array $filters = [], ?int $branchId = null): Builder
    {
        return DriverCashCollectionBatch::query()
            ->with(['branch:id,name,code', 'driver:id,name,phone,branch_id', 'collector:id,name'])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when(! empty($filters['branch_id']), fn ($query) => $query->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['driver_id']), fn ($query) => $query->where('driver_id', $filters['driver_id']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['from_date']), fn ($query) => $query->whereDate('collected_at', '>=', $filters['from_date']))
            ->when(! empty($filters['to_date']), fn ($query) => $query->whereDate('collected_at', '<=', $filters['to_date']))
            ->latest('collected_at')
            ->latest();
    }

    public function collect(
        User $driver,
        User $collector,
        array $orderIds,
        float $receivedAmount,
        ?int $branchId,
        array $attributes = []
    ): DriverCashCollectionBatch {
        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));
        if ($orderIds === []) {
            throw ValidationException::withMessages(['order_ids' => 'Select at least one COD order.']);
        }

        $receivedAmount = round($receivedAmount, 2);

        return DB::transaction(function () use ($driver, $collector, $orderIds, $receivedAmount, $branchId, $attributes) {
            $orders = $this->outstandingOrderQuery($branchId)
                ->where('driver_id', $driver->id)
                ->whereIn('id', $orderIds)
                ->lockForUpdate()
                ->orderBy('cash_collected_at')
                ->get();

            if ($orders->count() !== count($orderIds)) {
                throw ValidationException::withMessages([
                    'order_ids' => 'One or more selected orders are not available for COD collection.',
                ]);
            }

            $expectedAmount = round($orders->sum(fn (Order $order) => $this->outstandingAmount($order)), 2);
            if ($receivedAmount > $expectedAmount) {
                throw ValidationException::withMessages([
                    'received_amount' => 'Received amount cannot be greater than selected outstanding cash.',
                ]);
            }

            $difference = round($expectedAmount - $receivedAmount, 2);
            $batch = DriverCashCollectionBatch::create([
                'collection_number' => $this->nextCollectionNumber(),
                'branch_id' => $branchId ?: $driver->branch_id,
                'driver_id' => $driver->id,
                'collected_by' => $collector->id,
                'collector_role' => $collector->hasAnyRole(['branch_owner', 'branch_manager', 'branch_staff']) ? 'branch' : 'admin',
                'expected_amount' => $expectedAmount,
                'received_amount' => $receivedAmount,
                'difference_amount' => $difference,
                'status' => $difference <= 0 ? DriverCashCollectionBatch::STATUS_SETTLED : ($receivedAmount > 0 ? DriverCashCollectionBatch::STATUS_PARTIAL : DriverCashCollectionBatch::STATUS_SHORT),
                'payment_mode' => $attributes['payment_mode'] ?? 'cash',
                'reference' => $attributes['reference'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'collected_at' => now(),
            ]);

            $remaining = $receivedAmount;
            foreach ($orders as $order) {
                $outstanding = $this->outstandingAmount($order);
                $allocated = round(min($remaining, $outstanding), 2);
                $remaining = round(max(0, $remaining - $allocated), 2);

                $itemStatus = $allocated >= $outstanding
                    ? DriverCashCollectionBatch::STATUS_SETTLED
                    : ($allocated > 0 ? DriverCashCollectionBatch::STATUS_PARTIAL : DriverCashCollectionBatch::STATUS_SHORT);

                DriverCashCollectionItem::create([
                    'batch_id' => $batch->id,
                    'order_id' => $order->id,
                    'expected_amount' => $outstanding,
                    'received_amount' => $allocated,
                    'status' => $itemStatus,
                    'notes' => $attributes['notes'] ?? null,
                ]);

                $newDeposited = round((float) ($order->cod_deposited_amount ?? 0) + $allocated, 2);
                $order->forceFill([
                    'cod_deposited_amount' => $newDeposited,
                    'cod_deposited_at' => $allocated > 0 ? now() : $order->cod_deposited_at,
                    'cod_deposited_by' => $allocated > 0 ? $collector->id : $order->cod_deposited_by,
                    'cod_reconciliation_status' => $itemStatus,
                ])->save();
            }

            return $batch->fresh(['branch', 'driver', 'collector', 'items.order']);
        });
    }

    public function void(DriverCashCollectionBatch $batch, User $actor, string $reason): DriverCashCollectionBatch
    {
        return DB::transaction(function () use ($batch, $actor, $reason) {
            $lockedBatch = DriverCashCollectionBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($lockedBatch->isVoided()) {
                throw ValidationException::withMessages(['batch' => 'This collection is already voided.']);
            }

            $lockedBatch->load('items.order');
            foreach ($lockedBatch->items as $item) {
                $order = Order::whereKey($item->order_id)->lockForUpdate()->first();
                if (! $order) {
                    continue;
                }

                $newDeposited = round(max(0, (float) ($order->cod_deposited_amount ?? 0) - (float) $item->received_amount), 2);
                $cashCollected = round((float) ($order->cash_collected_amount ?? 0), 2);
                $status = $newDeposited <= 0
                    ? 'pending'
                    : ($newDeposited >= $cashCollected ? DriverCashCollectionBatch::STATUS_SETTLED : DriverCashCollectionBatch::STATUS_PARTIAL);

                $order->forceFill([
                    'cod_deposited_amount' => $newDeposited,
                    'cod_deposited_at' => $newDeposited > 0 ? $order->cod_deposited_at : null,
                    'cod_deposited_by' => $newDeposited > 0 ? $order->cod_deposited_by : null,
                    'cod_reconciliation_status' => $status,
                ])->save();
            }

            $lockedBatch->forceFill([
                'status' => DriverCashCollectionBatch::STATUS_VOIDED,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ])->save();

            return $lockedBatch->fresh(['branch', 'driver', 'collector', 'voidedBy', 'items.order']);
        });
    }

    public function exportRows(array $filters = [], ?int $branchId = null): Collection
    {
        return $this->batchQuery($filters, $branchId)
            ->get()
            ->map(fn (DriverCashCollectionBatch $batch) => [
                $batch->collection_number,
                $batch->branch?->name ?? '-',
                $batch->driver?->name ?? '-',
                $batch->collector?->name ?? '-',
                (float) $batch->expected_amount,
                (float) $batch->received_amount,
                (float) $batch->difference_amount,
                ucfirst($batch->status),
                ucfirst($batch->payment_mode),
                $batch->reference,
                optional($batch->collected_at)->format('Y-m-d H:i:s'),
            ]);
    }

    private function cashOrderQuery(?int $branchId = null): Builder
    {
        return Order::query()
            ->whereNotNull('driver_id')
            ->where('payment_status', 'success')
            ->whereNotNull('cash_collected_at')
            ->whereRaw('COALESCE(cash_collected_amount, 0) > 0')
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId));
    }

    private function outstandingOrderQuery(?int $branchId = null): Builder
    {
        return $this->cashOrderQuery($branchId)
            ->whereRaw('COALESCE(cash_collected_amount, 0) > COALESCE(cod_deposited_amount, 0)');
    }

    private function summaryFromQuery(Builder $query): array
    {
        $row = $query
            ->selectRaw('COALESCE(SUM(cash_collected_amount), 0) as collected')
            ->selectRaw('COALESCE(SUM(cod_deposited_amount), 0) as deposited')
            ->selectRaw('COALESCE(SUM(CASE WHEN cash_collected_amount > COALESCE(cod_deposited_amount, 0) THEN cash_collected_amount - COALESCE(cod_deposited_amount, 0) ELSE 0 END), 0) as outstanding')
            ->selectRaw('COUNT(*) as cash_orders')
            ->selectRaw('SUM(CASE WHEN COALESCE(cash_collected_amount, 0) > COALESCE(cod_deposited_amount, 0) THEN 1 ELSE 0 END) as pending_orders')
            ->first();

        return [
            'collected' => round((float) ($row->collected ?? 0), 2),
            'deposited' => round((float) ($row->deposited ?? 0), 2),
            'outstanding' => round((float) ($row->outstanding ?? 0), 2),
            'cash_orders' => (int) ($row->cash_orders ?? 0),
            'pending_orders' => (int) ($row->pending_orders ?? 0),
        ];
    }

    private function outstandingAmount(Order $order): float
    {
        return round(max(0, (float) ($order->cash_collected_amount ?? 0) - (float) ($order->cod_deposited_amount ?? 0)), 2);
    }

    private function nextCollectionNumber(): string
    {
        do {
            $number = 'COD' . now()->format('YmdHis') . strtoupper(Str::random(4));
        } while (DriverCashCollectionBatch::where('collection_number', $number)->exists());

        return $number;
    }
}
