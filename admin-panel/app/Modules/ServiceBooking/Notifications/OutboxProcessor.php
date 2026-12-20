<?php

namespace App\Modules\ServiceBooking\Notifications;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Delivers what the booking code wrote to the outbox. An event is claimed (so two workers cannot send it twice),
 * turned into messages, and marked done. A failure is retried with a growing delay, then parked as "failed" for
 * an admin to see. Because the event was saved with the change that caused it, nothing is lost if this is slow or down.
 */
class OutboxProcessor
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private EventMessages $messages, private NotificationFeed $feed)
    {
    }

    /** @return int how many events were handled */
    public function process(int $limit = 100): int
    {
        $handled = 0;
        $events = DB::table('service_outbox_events')->where('status', 'pending')->where('available_at', '<=', now())->orderBy('id')->limit($limit)->get();

        foreach ($events as $e) {
            // claim it: only the worker whose update changes a row may send
            $claimed = DB::table('service_outbox_events')->where('id', $e->id)->where('status', 'pending')->update(['status' => 'processing', 'updated_at' => now()]);
            if (! $claimed) {
                continue;
            }
            try {
                $payload = json_decode((string) $e->payload, true) ?: [];
                foreach ($this->messages->for($e->event_type, $e->aggregate_type, $e->aggregate_id ? (int) $e->aggregate_id : null, $payload) as [$userId, $type, $title, $body, $data, $bookingId]) {
                    $this->feed->notify($userId, $type, $title, $body, $data, $bookingId, "evt-{$e->id}-{$userId}");
                }
                DB::table('service_outbox_events')->where('id', $e->id)->update(['status' => 'done', 'processed_at' => now(), 'updated_at' => now(), 'last_error' => null]);
                $handled++;
            } catch (Throwable $ex) {
                $attempts = (int) $e->attempts + 1;
                DB::table('service_outbox_events')->where('id', $e->id)->update([
                    'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', 'attempts' => $attempts,
                    'available_at' => now()->addMinutes($attempts * 2), 'last_error' => mb_substr($ex->getMessage(), 0, 500), 'updated_at' => now(),
                ]);
                report($ex);
            }
        }

        return $handled;
    }

    /** Events left in "processing" by a worker that died are given another chance. */
    public function recoverStuck(): int
    {
        return DB::table('service_outbox_events')->where('status', 'processing')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'pending']);
    }
}
