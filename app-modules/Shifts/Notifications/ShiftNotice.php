<?php

namespace AppModules\Shifts\Notifications;

use Illuminate\Notifications\Notification;

/**
 * About shifts, in the bell only (no e-mail, not queued). Title and text are English with :placeholders, translated
 * when the bell is shown (views/notifications/all/shift_notice.blade.php).
 */
class ShiftNotice extends Notification
{
    public function __construct(public string $kind, public string $title, public string $text, public array $params, public string $url)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    // phpcs:ignore
    public function toArray($notifiable)
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'text' => $this->text, 'params' => $this->params, 'url' => $this->url];
    }
}
