<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-system notification stored in the database channel.
 */
class SystemNotification extends Notification
{
    public function __construct(
        public string $title,
        public string $message,
        public ?string $url = null,
        public string $category = 'general',
        public string $icon = 'bi-bell',
        public string $color = 'primary',
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'category' => $this->category,
            'icon' => $this->icon,
            'color' => $this->color,
        ];
    }
}
