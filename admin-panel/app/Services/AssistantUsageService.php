<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\AssistantSession;
use App\Models\AssistantUsageCredit;
use App\Models\AssistantUsageLog;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class AssistantUsageService
{
    public function summary(User $user): array
    {
        if (! Schema::hasTable('assistant_usage_credits')) {
            return $this->emptySummary($user);
        }
        $this->ensureBaseAllowance($user);
        $seconds = (int) AssistantUsageCredit::where('user_id', $user->id)
            ->where('remaining_seconds', '>', 0)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->sum('remaining_seconds');
        $nextExpiry = AssistantUsageCredit::where('user_id', $user->id)
            ->where('remaining_seconds', '>', 0)
            ->where('expires_at', '>', now())
            ->min('expires_at');

        return [
            'remaining_free_seconds' => $seconds,
            'remaining_free_minutes' => round($seconds / 60, 2),
            'next_expiry_at' => $nextExpiry,
            'free_minutes_per_order' => $this->number('assistant_free_minutes_per_order', 0),
            'session_limit_minutes' => $this->number('assistant_gemini_session_limit_minutes', 0),
            'usage_reset_hours' => $this->number('assistant_usage_reset_hours', 0),
            'next_reset_at' => $this->nextResetAt(),
            'charge_mode' => AppSetting::getValue('assistant_charge_mode', 'fixed'),
            'per_minute_charge' => $this->number('assistant_per_minute_charge', 0),
            'fixed_order_charge' => $this->number('assistant_fixed_order_charge', 0),
            'wallet_balance' => (float) (Wallet::where('user_id', $user->id)->value('balance') ?? 0),
        ];
    }

    public function reserveForSession(AssistantSession $session): array
    {
        $context = $session->context ?? [];
        if (isset($context['usage_entitlement'])) {
            return $context['usage_entitlement'];
        }

        $summary = $this->summary($session->user);
        $limitSeconds = max(0, (int) round($summary['session_limit_minutes'] * 60));
        $reserved = $this->consume($session->user_id, min($limitSeconds, $summary['remaining_free_seconds']));
        $entitlement = [
            'reserved_free_seconds' => $reserved,
            'session_limit_seconds' => $limitSeconds,
            'fallback_at' => ($reserved > 0 ? now()->addSeconds($reserved) : now())->toIso8601String(),
            'started_at' => now()->toIso8601String(),
        ];
        $context['usage_entitlement'] = $entitlement;
        $session->update(['context' => $context]);
        AssistantUsageLog::create([
            'assistant_session_id' => $session->id,
            'user_id' => $session->user_id,
            'event' => 'live_entitlement_reserved',
            'metadata' => $entitlement,
        ]);

        return $entitlement + $this->summary($session->user);
    }

    public function orderFee(?AssistantSession $session): float
    {
        if (! $session) {
            return 0.0;
        }
        $quotedFee = data_get($session->context, 'ai_fee_quote.amount');
        $quotedUntil = data_get($session->context, 'ai_fee_quote.expires_at');
        if ($quotedFee !== null && $quotedUntil && now()->lt($quotedUntil)) {
            return (float) $quotedFee;
        }
        $mode = (string) AppSetting::getValue('assistant_charge_mode', 'fixed');
        if ($mode === 'per_minute') {
            $started = data_get($session->context, 'usage_entitlement.started_at');
            $seconds = $started ? max(1, now()->diffInSeconds($started)) : 60;
            $fee = round(max(1, (int) ceil($seconds / 60)) * $this->number('assistant_per_minute_charge', 0), 2);
        } else {
            $fee = round($this->number('assistant_fixed_order_charge', 0), 2);
        }
        $context = $session->context ?? [];
        $context['ai_fee_quote'] = ['amount' => $fee, 'expires_at' => now()->addMinutes(3)->toIso8601String()];
        $session->update(['context' => $context]);
        return $fee;
    }

    public function awardDeliveredOrder(Order $order): void
    {
        if (! Schema::hasTable('assistant_usage_credits')) {
            return;
        }
        $minutes = $this->number('assistant_free_minutes_per_order', 0);
        if ($minutes <= 0 || ! $order->customer_id) {
            return;
        }
        AssistantUsageCredit::firstOrCreate(
            ['reference' => 'delivered-order:' . $order->id],
            [
                'user_id' => $order->customer_id,
                'order_id' => $order->id,
                'source' => 'delivered_order',
                'granted_seconds' => (int) round($minutes * 60),
                'remaining_seconds' => (int) round($minutes * 60),
                'expires_at' => now()->addDays((int) $this->number('assistant_credit_expiry_days', 30)),
            ]
        );
    }

    private function ensureBaseAllowance(User $user): void
    {
        $minutes = $this->number('assistant_initial_free_minutes', 0);
        if ($minutes <= 0) {
            return;
        }
        $resetHours = $this->number('assistant_usage_reset_hours', 0);
        if ($resetHours > 0) {
            $intervalSeconds = max(3600, (int) round($resetHours * 3600));
            $period = intdiv(now()->timestamp, $intervalSeconds);
            $expiresAt = Carbon::createFromTimestamp(($period + 1) * $intervalSeconds, config('app.timezone'));
            AssistantUsageCredit::firstOrCreate(
                ['reference' => "usage-reset:{$user->id}:{$period}"],
                [
                    'user_id' => $user->id,
                    'source' => 'scheduled_reset',
                    'granted_seconds' => (int) round($minutes * 60),
                    'remaining_seconds' => (int) round($minutes * 60),
                    'expires_at' => $expiresAt,
                ]
            );
            return;
        }
        AssistantUsageCredit::firstOrCreate(
            ['reference' => 'welcome-user:' . $user->id],
            [
                'user_id' => $user->id,
                'source' => 'welcome',
                'granted_seconds' => (int) round($minutes * 60),
                'remaining_seconds' => (int) round($minutes * 60),
                'expires_at' => now()->addDays((int) $this->number('assistant_credit_expiry_days', 30)),
            ]
        );
    }

    private function consume(int $userId, int $seconds): int
    {
        if ($seconds <= 0) {
            return 0;
        }
        return DB::transaction(function () use ($userId, $seconds) {
            $remaining = $seconds;
            $consumed = 0;
            $credits = AssistantUsageCredit::where('user_id', $userId)
                ->where('remaining_seconds', '>', 0)
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderByRaw('expires_at IS NULL, expires_at')
                ->lockForUpdate()
                ->get();
            foreach ($credits as $credit) {
                $take = min($remaining, $credit->remaining_seconds);
                $credit->decrement('remaining_seconds', $take);
                $consumed += $take;
                $remaining -= $take;
                if ($remaining <= 0) break;
            }
            return $consumed;
        });
    }

    private function number(string $key, float $default): float
    {
        return max(0, (float) AppSetting::getValue($key, $default));
    }

    private function nextResetAt(): ?string
    {
        $resetHours = $this->number('assistant_usage_reset_hours', 0);
        if ($resetHours <= 0) {
            return null;
        }
        $intervalSeconds = max(3600, (int) round($resetHours * 3600));
        $period = intdiv(now()->timestamp, $intervalSeconds);
        return Carbon::createFromTimestamp(($period + 1) * $intervalSeconds, config('app.timezone'))->toIso8601String();
    }

    private function emptySummary(User $user): array
    {
        return [
            'remaining_free_seconds' => 0,
            'remaining_free_minutes' => 0,
            'next_expiry_at' => null,
            'free_minutes_per_order' => $this->number('assistant_free_minutes_per_order', 0),
            'session_limit_minutes' => $this->number('assistant_gemini_session_limit_minutes', 0),
            'usage_reset_hours' => $this->number('assistant_usage_reset_hours', 0),
            'next_reset_at' => $this->nextResetAt(),
            'charge_mode' => AppSetting::getValue('assistant_charge_mode', 'fixed'),
            'per_minute_charge' => $this->number('assistant_per_minute_charge', 0),
            'fixed_order_charge' => $this->number('assistant_fixed_order_charge', 0),
            'wallet_balance' => (float) (Wallet::where('user_id', $user->id)->value('balance') ?? 0),
        ];
    }
}
