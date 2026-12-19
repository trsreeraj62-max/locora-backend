<?php

namespace App\Services;

use App\Models\AppNotification;

class NotificationService
{
    public function send(int $userId, string $type, string $title, string $message, array $data = []): AppNotification
    {
        return AppNotification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
        ]);
    }
}
