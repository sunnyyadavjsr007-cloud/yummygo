<?php

namespace App\Services;

use App\Models\Address;
use App\Models\AssistantMemory;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Arr;

class AssistantPreferenceService
{
    public function profile(User $user): array
    {
        $memories = AssistantMemory::where('user_id', $user->id)->pluck('value', 'key')->all();
        $lastOrder = Order::with('orderItems.menuItem', 'restaurant')
            ->where('customer_id', $user->id)
            ->latest()
            ->first();
        $defaultAddress = Address::where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->latest()
            ->first();
        $payment = Order::where('customer_id', $user->id)
            ->selectRaw('payment_method, COUNT(*) as total')
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->value('payment_method') ?: 'cod';

        return [
            'default_address_id' => $memories['default_address_id'] ?? $defaultAddress?->id,
            'default_payment_method' => $memories['default_payment_method'] ?? $payment,
            'delivery_preference' => $memories['delivery_preference'] ?? ($lastOrder?->order_type ?: 'delivery'),
            'budget_range' => $this->decodeMemory($memories['budget_range'] ?? null),
            'veg_preference' => $memories['veg_preference'] ?? null,
            'preferred_language' => $memories['preferred_language'] ?? null,
            'usual_order_id' => $memories['usual_order_id'] ?? $lastOrder?->id,
            'usual_restaurant_id' => $memories['usual_restaurant_id'] ?? $lastOrder?->restaurant_id,
        ];
    }

    public function update(User $user, array $preferences): array
    {
        $allowed = [
            'default_address_id',
            'default_payment_method',
            'delivery_preference',
            'budget_range',
            'veg_preference',
            'preferred_language',
            'usual_order_id',
            'usual_restaurant_id',
        ];

        foreach (Arr::only($preferences, $allowed) as $key => $value) {
            AssistantMemory::updateOrCreate(
                ['user_id' => $user->id, 'key' => $key],
                [
                    'value' => is_array($value) ? json_encode($value) : (string) $value,
                    'source' => 'preference',
                    'last_used_at' => now(),
                ]
            );
        }

        return $this->profile($user);
    }

    private function decodeMemory(?string $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
