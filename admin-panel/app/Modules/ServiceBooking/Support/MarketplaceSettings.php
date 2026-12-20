<?php

namespace App\Modules\ServiceBooking\Support;

use App\Models\AppSetting;

/**
 * Marketplace rules that the business can tune (stored as app settings, with safe defaults). Nothing here is
 * hard-coded in the booking logic. Each setting is described once, here: its default, what it is called, the range
 * the admin screen accepts, and a line of help. The admin screen (Marketplace settings) is built from this list.
 */
final class MarketplaceSettings
{
    /**
     * key => [default, group, label, type (int|float|bool), min, max, help]
     * @var array<string, array{0: int|float, 1: string, 2: string, 3: string, 4: int|float, 5: int|float, 6: string}>
     */
    private const SCHEMA = [
        // booking and scheduling
        'service_min_lead_minutes' => [120, 'Booking and scheduling', 'Earliest booking from now (minutes)', 'int', 0, 10080, 'A customer cannot book a slot sooner than this.'],
        'service_max_advance_days' => [30, 'Booking and scheduling', 'Furthest booking ahead (days)', 'int', 1, 365, 'How far ahead customers can book.'],
        'service_slot_step_minutes' => [30, 'Booking and scheduling', 'Time slot step (minutes)', 'int', 5, 240, 'Slots start on this grid, for example every 30 minutes.'],
        'service_travel_buffer_minutes' => [15, 'Booking and scheduling', 'Travel gap between jobs (minutes)', 'int', 0, 240, 'Kept free after each job of the same provider or technician.'],
        'service_visit_charge' => [0, 'Booking and scheduling', 'Visiting charge', 'float', 0, 100000, 'A flat amount added to every booking (0 for none).'],
        'service_hold_minutes' => [15, 'Booking and scheduling', 'Unpaid booking holds its slot (minutes)', 'int', 1, 1440, 'An online booking that is not paid within this time lapses.'],
        // finding a provider
        'service_offer_window_seconds' => [120, 'Finding a provider', 'Time to answer a job request (seconds)', 'int', 30, 3600, 'How long a provider has to accept before the next one is asked.'],
        'service_dispatch_batch_size' => [3, 'Finding a provider', 'Providers asked at once', 'int', 1, 20, 'Each round asks this many providers; the first to accept wins.'],
        'service_dispatch_max_rounds' => [3, 'Finding a provider', 'Rounds before an admin steps in', 'int', 1, 10, 'After this many rounds with no taker, the booking goes to the Dispatch center.'],
        'service_unassigned_escalation_minutes' => [30, 'Finding a provider', 'Unassigned booking escalation (minutes)', 'int', 1, 1440, 'A booking nobody has taken for this long is flagged for the operations team.'],
        // technician visit
        'service_on_the_way_window_minutes' => [120, 'The visit', 'Technician may set off this early (minutes)', 'int', 0, 1440, 'Before this the "on my way" button is refused.'],
        'service_arrival_code_length' => [4, 'The visit', 'Arrival code length (digits)', 'int', 4, 8, 'The code the customer reads out when the technician arrives.'],
        'service_arrival_code_max_attempts' => [5, 'The visit', 'Wrong arrival codes before a lock', 'int', 1, 20, 'After this many wrong tries the job is locked for a while.'],
        'service_arrival_code_lock_minutes' => [10, 'The visit', 'Arrival code lock (minutes)', 'int', 1, 1440, 'How long the lock lasts.'],
        'service_evidence_max_per_job' => [12, 'The visit', 'Photos per job', 'int', 1, 50, 'The most photos a technician can add to one job.'],
        'service_completion_requires_photo' => [1, 'The visit', 'Require a photo of the finished work', 'bool', 0, 1, 'A technician cannot finish a job without an "after" photo.'],
        // finishing, disputes and no-shows
        'service_auto_confirm_hours' => [24, 'Finishing and problems', 'Finished work confirms itself after (hours)', 'int', 1, 720, 'If the customer does not answer, the booking completes after this long.'],
        'service_dispute_window_hours' => [48, 'Finishing and problems', 'Customer can report a problem for (hours)', 'int', 1, 720, 'Counted from completion. Provider earnings also wait this long.'],
        'service_no_show_wait_minutes' => [20, 'Finishing and problems', 'Wait before a no-show can be reported (minutes)', 'int', 1, 240, 'Counted from the booking start time.'],
        'service_review_window_days' => [14, 'Finishing and problems', 'Customer can review for (days)', 'int', 1, 365, 'Counted from completion.'],
        // keeping an eye on jobs
        'service_no_one_set_off_minutes' => [60, 'Keeping an eye on jobs', 'Flag a job nobody set off for (minutes after start)', 'int', 5, 1440, 'A job whose start time passed with nobody on the way goes to the Dispatch center.'],
        'service_unstaffed_reminder_hours' => [3, 'Keeping an eye on jobs', 'Remind a provider to choose a technician (hours before)', 'int', 1, 48, 'Providers with technicians are reminded once when an accepted job still has nobody assigned.'],
        'service_tracking_min_interval_seconds' => [10, 'Keeping an eye on jobs', 'Location update spacing (seconds)', 'int', 1, 300, 'The technician app sends its position at most this often.'],
        'service_tracking_stale_minutes' => [5, 'Keeping an eye on jobs', 'Location counts as out of date after (minutes)', 'int', 1, 120, 'The customer sees "location not updating" instead of an old pin.'],
        'service_location_retention_days' => [2, 'Keeping an eye on jobs', 'Keep location points for (days)', 'int', 1, 30, 'Location points are personal data and are deleted after this long.'],
        // money
        'service_cod_enabled' => [1, 'Payments and payouts', 'Allow pay after service', 'bool', 0, 1, 'Turn off to require online payment for every booking.'],
        'service_default_commission_percent' => [15, 'Payments and payouts', 'Default commission (%)', 'float', 0, 100, 'What the platform keeps unless a commission rule says otherwise (Finance > Commission).'],
        'service_payout_hold_hours' => [48, 'Payments and payouts', 'Earnings wait before payout (hours)', 'int', 0, 2160, 'After a job completes, its earning becomes payable after this long.'],
        'service_min_payout' => [500, 'Payments and payouts', 'Smallest payout', 'float', 0, 1000000, 'In the platform currency.'],
    ];

    public static function schema(): array
    {
        return self::SCHEMA;
    }

    public static function default(string $key): int|float
    {
        return self::SCHEMA[$key][0] ?? 0;
    }

    public static function int(string $key): int
    {
        return (int) AppSetting::getValue($key, self::default($key));
    }

    public static function float(string $key): float
    {
        return (float) AppSetting::getValue($key, self::default($key));
    }

    public static function bool(string $key): bool
    {
        return (bool) (int) AppSetting::getValue($key, self::default($key));
    }

    /** The business timezone: the whole app stores local time in the configured application timezone. */
    public static function timezone(): string
    {
        return (string) config('app.timezone');
    }
}
