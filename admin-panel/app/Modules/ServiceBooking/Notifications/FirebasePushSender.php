<?php

namespace App\Modules\ServiceBooking\Notifications;

use App\Helpers\FirebaseHelper;

/** Push through the Firebase set-up the platform already has (Settings > Firebase). A silent no-op when it is not configured. */
class FirebasePushSender implements PushSender
{
    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        $firebase = new FirebaseHelper();
        if (! $firebase->isConfigured()) {
            return false;
        }

        return (bool) $firebase->sendToDevice($token, $title, $body, $data);
    }
}
