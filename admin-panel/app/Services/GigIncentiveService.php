<?php

namespace App\Services;

use App\Models\DriverGig;
use App\Models\GigIncentive;
use App\Models\Order;

class GigIncentiveService
{
    public function calculateGigEarnings(DriverGig $gig)
    {
        // Get orders completed during this gig
        $orders = Order::where('driver_id', $gig->driver_id)
            ->where('status', 'delivered')
            ->whereBetween('created_at', [$gig->start_time, $gig->end_time])
            ->get();
            
        $activeMinutes = $gig->start_time->diffInMinutes($gig->end_time);
        $ordersCount = $orders->count();
        $meetsOrderTarget = (int) ($gig->min_orders_required ?? 0) === 0
            || $ordersCount >= (int) $gig->min_orders_required;
        $meetsLoginTarget = (int) ($gig->min_login_minutes ?? 0) === 0
            || $activeMinutes >= (int) $gig->min_login_minutes;

        $basePay = $meetsLoginTarget ? (float) ($gig->base_pay ?? 0) : 0.0;
        $orderIncentive = $meetsOrderTarget
            ? $ordersCount * (float) ($gig->order_incentive ?? 0)
            : 0.0;
        $activeTimeIncentive = $meetsLoginTarget ? (float) ($gig->login_incentive ?? 0) : 0.0;
        
        $totalEarned = $basePay + $orderIncentive + $activeTimeIncentive;
        
        $incentive = GigIncentive::updateOrCreate(
            ['driver_gig_id' => $gig->id],
            [
                'base_pay' => $basePay,
                'order_incentive' => $orderIncentive,
                'active_time_incentive' => $activeTimeIncentive,
                'total_earned' => $totalEarned,
                'orders_completed' => $orders->pluck('id'),
                'active_minutes' => $activeMinutes
            ]
        );
        
        return $incentive;
    }
    
    public function applyPenalty(DriverGig $gig, $reason, $amount = 50)
    {
        $incentive = GigIncentive::firstOrCreate(['driver_gig_id' => $gig->id]);
        
        $incentive->update([
            'is_penalty_applied' => true,
            'penalty_amount' => $amount,
            'penalty_reason' => $reason,
            'total_earned' => max(0, $incentive->total_earned - $amount)
        ]);
        
        return $incentive;
    }
    
    public function checkGigServed(DriverGig $gig)
    {
        // Check if driver actually served the gig
        $ordersCount = Order::where('driver_id', $gig->driver_id)
            ->whereBetween('created_at', [$gig->start_time, $gig->end_time])
            ->count();
            
        if ($ordersCount == 0 && $gig->status === 'booked') {
            // Driver booked but didn't serve any order
            $this->applyPenalty($gig, 'Gig booked but not served', 100);
            $gig->update(['status' => 'cancelled']);
            return false;
        }
        
        if ($gig->status === 'available' && $ordersCount > 0) {
            $gig->update(['status' => 'completed']);
            $this->calculateGigEarnings($gig);
        }
        
        return true;
    }
}
