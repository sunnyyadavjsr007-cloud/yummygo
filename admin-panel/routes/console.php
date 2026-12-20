<?php

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\DB;
use App\Models\Order;
use App\Models\DriverGig;
use App\Jobs\AutoMarkOrderPreparingJob;
use App\Services\AutoAssignDriverService;
use App\Services\GigIncentiveService;
use App\Services\PrescriptionService;
use App\Models\AppSetting;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\AssistantSession;
use App\Models\AssistantMessage;
use App\Models\AssistantToolCall;
use App\Models\AssistantUsageLog;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Services\OrderStatusPushService;
use Illuminate\Support\Facades\Storage;

// Auto-cancel orders that are still pending 15 minutes after creation and were
// never actually paid: unpaid online-gateway attempts and abandoned wallet
// carts. Paid orders (online success or wallet), COD orders (payment is
// collected at handoff, not upfront), and future-scheduled orders are left
// alone - they are not "payment not completed", just not confirmed/started yet.
Schedule::call(function () {
    Order::where('status', 'pending')
        ->where('payment_status', '!=', 'success')
        ->where('payment_method', '!=', 'cod')
        ->whereNull('scheduled_time')
        ->where('created_at', '<', now()->subMinutes(15))
        ->select('id')
        ->chunkById(100, function ($orders) {
            foreach ($orders as $orderRow) {
                DB::transaction(function () use ($orderRow) {
                    $order = Order::whereKey($orderRow->id)->lockForUpdate()->first();
                    if (! $order || $order->status !== 'pending' || $order->payment_status === 'success') {
                        return;
                    }

                    $order->update([
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancellation_reason' => 'Auto-cancelled: Payment not completed',
                    ]);

                    OrderItem::where('order_id', $order->id)
                        ->get()
                        ->each(function (OrderItem $item) {
                            MenuItem::whereKey($item->menu_item_id)->lockForUpdate()->first()?->restoreInventory((int) $item->quantity);
                        });

                    try {
                        app(OrderStatusPushService::class)->notifyCustomer(
                            $order->fresh(['customer']),
                            "Your order #{$order->order_number} was auto-cancelled because payment was not completed in time."
                        );
                    } catch (\Throwable $e) {
                        \Log::warning('Auto-cancel notification failed.', ['order_id' => $order->id, 'message' => $e->getMessage()]);
                    }
                });
            }
        });
})->everyFiveMinutes();

// Retry unassigned or unanswered delivery assignments.
Schedule::call(function () {
    app(AutoAssignDriverService::class)->retryPendingAssignments();
})->everyMinute();

// Move accepted orders to preparing after the 2-minute customer grace window.
Schedule::call(function () {
    Order::where('status', 'confirmed')
        ->whereNotNull('confirmed_at')
        ->where('confirmed_at', '<=', now()->subMinutes(2))
        ->limit(100)
        ->pluck('id')
        ->each(fn ($orderId) => AutoMarkOrderPreparingJob::dispatch((int) $orderId));
})->everyMinute();

// Mark completed gigs
Schedule::call(function () {
    DriverGig::where('status', 'booked')
        ->where('end_time', '<', now())
        ->get()
        ->each(function (DriverGig $gig) {
            DB::transaction(function () use ($gig) {
                $gig->update(['status' => 'completed']);

                $incentive = app(GigIncentiveService::class)->calculateGigEarnings($gig->fresh());
                $amount = (float) ($incentive->total_earned ?? 0);
                if ($amount <= 0 || !$gig->driver_id) {
                    return;
                }

                $wallet = Wallet::where('user_id', $gig->driver_id)->lockForUpdate()->first()
                    ?: Wallet::create([
                        'user_id' => $gig->driver_id,
                        'balance' => 0,
                        'locked_balance' => 0,
                        'currency' => strtoupper(AppSetting::getValue('currency_code', 'INR') ?: 'INR'),
                        'is_active' => true,
                    ]);

                $exists = WalletTransaction::where('wallet_id', $wallet->id)
                    ->where('reference_type', 'driver_gig_incentive')
                    ->where('reference_id', $gig->id)
                    ->exists();

                if ($exists) {
                    return;
                }

                $wallet->increment('balance', $amount);
                $wallet->refresh();

                WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'user_id' => $wallet->user_id,
                    'type' => 'credit',
                    'amount' => $amount,
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'driver_gig_incentive',
                    'reference_id' => $gig->id,
                    'description' => 'Gig incentive for ' . ($gig->title ?: 'scheduled gig'),
                    'meta' => [
                        'source' => 'gig',
                        'orders_completed' => $incentive->orders_completed ?? [],
                    ],
                ]);
            });
        });
})->hourly();

// Cleanup old notifications
Schedule::call(function () {
    DB::table('notifications')
        ->where('created_at', '<', now()->subDays(30))
        ->delete();
})->daily();

// Cleanup assistant transcripts, tool logs, and inactive sessions by admin retention policy.
Schedule::call(function () {
    $days = max(1, min(3650, (int) AppSetting::getValue('assistant_log_retention_days', 90)));
    $cutoff = now()->subDays($days);

    AssistantMessage::where('created_at', '<', $cutoff)->delete();
    AssistantToolCall::where('created_at', '<', $cutoff)->delete();
    AssistantUsageLog::where('created_at', '<', $cutoff)->delete();
    AssistantSession::where('status', '!=', 'active')
        ->where('updated_at', '<', $cutoff)
        ->delete();
})->dailyAt('03:20');

// Sweep verification uploads left behind by an interrupted panDocument/aadhaarDocument request.
Schedule::call(function () {
    $disk = Storage::disk('local');
    foreach (['partner_documents/pan-live', 'partner_documents/aadhaar-live'] as $dir) {
        foreach ($disk->files($dir) as $file) {
            if ($disk->lastModified($file) < now()->subHour()->timestamp) {
                $disk->delete($file);
            }
        }
    }
})->hourly();

Schedule::command('payouts:generate --auto')->dailyAt('02:00');
Schedule::command('payouts:process-scheduled')->everyThirtyMinutes();
Schedule::command('payouts:sync-status')->hourly();
Schedule::command('payouts:retry-failed --max-retries=3')->hourly();
Schedule::command('payouts:check-balance --alert-threshold=10000')->dailyAt('08:45');
Schedule::call(fn () => app(\App\Services\PayoutScheduleService::class)->sendAdminSummary())->dailyAt('09:00');

// Pharmacy prescriptions: expire stale requests/quotes and purge old Rx images.
Schedule::call(fn () => app(PrescriptionService::class)->expireStale())->everyMinute();
Schedule::call(fn () => app(PrescriptionService::class)->escalateUnquoted())->everyMinute();
Schedule::call(fn () => app(PrescriptionService::class)->purgeOldFiles())->daily();

// Vehicle documents: warn ahead of expiry, suspend the vehicle on the day it expires
Schedule::command('drivers:check-vehicle-documents')->dailyAt('00:10');
