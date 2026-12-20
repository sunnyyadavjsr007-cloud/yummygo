<?php

namespace App\Modules\ServiceBooking\Notifications;

/** Sends one push message to one phone. Behind an interface so tests (and other channels) can replace it. */
interface PushSender
{
    /** @param array<string, string> $data @return bool whether the message was handed over to the push service */
    public function send(string $token, string $title, string $body, array $data = []): bool;
}
