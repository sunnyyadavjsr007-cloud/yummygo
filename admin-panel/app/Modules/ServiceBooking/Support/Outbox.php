<?php

namespace App\Modules\ServiceBooking\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Transactional outbox: an event is written in the SAME transaction as the change that caused it, and delivered later
 * (push / SMS / email arrive with the notifications milestone). A failed notification can therefore never roll back,
 * or be lost from, a booking that was committed.
 */
final class Outbox
{
    public static function emit(string $eventType, string $aggregateType, int $aggregateId, array $payload = []): void
    {
        DB::table('service_outbox_events')->insert([
            'uuid' => (string) Str::uuid(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => json_encode($payload),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
