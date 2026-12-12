<?php

namespace AppModules\WorkSchedule\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A Schedule & Map alert in the bell only (never e-mail, never queued): a project running late, overdue work, a leave
 * clash, someone overbooked, a long blocker. Title and text are English with :placeholders, translated when the bell is
 * shown (views/notifications/all/work_alert.blade.php). Sent by WorkAlerts::notify, once per person and alert.
 */
class WorkAlert extends Notification
{
    public function __construct(private string $kind, private string $title, private string $text, private array $params, private string $url)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'text' => $this->text, 'params' => $this->params, 'url' => $this->url];
    }
}
