<?php

namespace App\Modules\ServiceBooking\Notifications;

use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells a person something. The message is saved first (so it is in their app even if push fails or they have no
 * device), then pushed if their phone is registered. The same event never tells the same person twice.
 */
class NotificationFeed
{
    public function __construct(private PushSender $push)
    {
    }

    public function notify(int $userId, string $type, string $title, ?string $body = null, array $data = [], ?int $bookingId = null, ?string $dedupeKey = null): ?ServiceNotification
    {
        if ($dedupeKey && ServiceNotification::where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }
        try {
            $n = ServiceNotification::create([
                'user_id' => $userId, 'type' => $type, 'title' => mb_substr($title, 0, 160), 'body' => $body ? mb_substr($body, 0, 500) : null,
                'data' => $data ?: null, 'booking_id' => $bookingId, 'dedupe_key' => $dedupeKey,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null; // a parallel worker got there first
        }

        $token = User::whereKey($userId)->value('fcm_token');
        if ($token) {
            try {
                $payload = array_map('strval', ['type' => $type, 'booking_id' => $bookingId ?? '', 'notification_id' => $n->id] + $data);
                if ($this->push->send((string) $token, $title, (string) $body, $payload)) {
                    $n->forceFill(['pushed_at' => now()])->save();
                }
            } catch (Throwable $e) {
                Log::warning('Service push failed.', ['user' => $userId, 'error' => $e->getMessage()]);
            }
        }

        return $n;
    }
}
