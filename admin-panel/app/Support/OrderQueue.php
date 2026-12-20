<?php

namespace App\Support;

/**
 * How the order queue reads an order: which of four steps it is on, how long it has been waiting, and whether that is too long.
 * Both the admin and the store panel use it, so a late order looks the same in both.
 */
class OrderQueue
{
    /** Minutes an order may sit in a step before the queue marks it late. */
    private const LIMITS = [1 => 10, 2 => 45, 3 => 90];

    /** @return array{n:int,label:string,cancelled:bool} */
    public static function stage(?string $status): array
    {
        $status = strtolower((string) $status);

        return match (true) {
            in_array($status, ['cancelled', 'canceled', 'rejected', 'failed'], true) => ['n' => 0, 'label' => ucfirst($status === 'canceled' ? 'cancelled' : $status), 'cancelled' => true],
            in_array($status, ['delivered', 'completed'], true) => ['n' => 4, 'label' => 'Delivered', 'cancelled' => false],
            in_array($status, ['picked_up', 'out_for_delivery', 'on_the_way', 'in_transit', 'arrived'], true) => ['n' => 3, 'label' => 'On the way', 'cancelled' => false],
            in_array($status, ['confirmed', 'accepted', 'preparing', 'ready', 'ready_for_pickup', 'assigned'], true) => ['n' => 2, 'label' => $status === 'preparing' ? 'Preparing' : (str_starts_with($status, 'ready') ? 'Ready' : 'Accepted'), 'cancelled' => false],
            default => ['n' => 1, 'label' => 'Placed', 'cancelled' => false],
        };
    }

    /** @return array{text:string,late:bool,minutes:int} */
    public static function age($order): array
    {
        $stage = self::stage($order->status ?? 'pending');
        $minutes = (int) max(0, $order->created_at?->diffInMinutes(now()) ?? 0);
        $open = $stage['n'] >= 1 && $stage['n'] <= 3 && ! $stage['cancelled'];
        $late = $open && $minutes > (self::LIMITS[$stage['n']] ?? 60);

        $text = match (true) {
            $minutes < 60 => $minutes . ' min',
            $minutes < 1440 => intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min',
            default => intdiv($minutes, 1440) . ' d',
        };

        return ['text' => $open ? $text . ($late ? ' · late' : '') : ($stage['n'] === 4 ? 'Done' : '-'), 'late' => $late, 'minutes' => $minutes];
    }
}
