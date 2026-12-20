<?php

namespace App\Modules\ServiceBooking\Console;

use App\Modules\ServiceBooking\Finance\BookingPaymentService;
use App\Modules\ServiceBooking\Finance\RefundService;
use App\Modules\ServiceBooking\Finance\SettlementService;

/**
 * service:tick task for money: close payments nobody completed, retry refunds that did not go through, and make
 * earnings payable once their waiting period is over. Each step is independent so one failure cannot block the rest.
 */
class FinanceTick
{
    public function handle(): void
    {
        foreach ([
            fn () => app(BookingPaymentService::class)->expireStale(),
            fn () => app(RefundService::class)->processDue(),
            fn () => app(SettlementService::class)->releaseDue(),
        ] as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
