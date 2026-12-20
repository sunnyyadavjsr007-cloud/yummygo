<?php

namespace App\Notifications\Channels;

use App\Helpers\FirebaseHelper;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;

class FirebasePushChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toArray')) {
            return;
        }

        $payload = $notification->toArray($notifiable);
        if (! is_array($payload) || Arr::get($payload, 'push') === false) {
            return;
        }

        $targetApp = $this->targetApp($payload);
        if ($targetApp === null) {
            return;
        }

        $token = method_exists($notifiable, 'fcmTokenForApp')
            ? $notifiable->fcmTokenForApp($targetApp)
            : ($notifiable->fcm_token ?? null);

        if (blank($token)) {
            return;
        }

        $title = (string) (Arr::get($payload, 'notification_title') ?: Arr::get($payload, 'title') ?: config('app.name', 'Notification'));
        $body = (string) (Arr::get($payload, 'notification_body') ?: Arr::get($payload, 'body') ?: Arr::get($payload, 'message') ?: 'You have a new notification.');

        $data = array_merge($payload, [
            'type' => (string) (Arr::get($payload, 'type') ?: Arr::get($payload, 'event') ?: 'app_notification'),
            'target_app' => $targetApp,
            'role' => (string) (Arr::get($payload, 'role') ?: $targetApp),
        ]);

        unset($data['push']);

        (new FirebaseHelper())->sendToDevice($token, $title, $body, $data);
    }

    private function targetApp(array $payload): ?string
    {
        $value = strtolower(str_replace('-', '_', (string) (Arr::get($payload, 'target_app') ?: Arr::get($payload, 'role') ?: '')));

        if (str_contains($value, 'customer') || str_contains($value, 'user')) {
            return 'customer';
        }

        if (str_contains($value, 'restaurant') || str_contains($value, 'store') || str_contains($value, 'seller') || str_contains($value, 'owner') || str_contains($value, 'staff')) {
            return 'restaurant';
        }

        if (str_contains($value, 'driver') || str_contains($value, 'delivery')) {
            return 'driver';
        }

        return null;
    }
}