<?php

namespace AppModules\TimePermissions\Notifications;

use Illuminate\Notifications\Notification;

/** About a permission, in the bell only. Title and text are English with :placeholders, translated when shown. */
class PermissionNotice extends Notification
{
    public function __construct(public string $title, public string $text, public array $params, public string $url)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    // phpcs:ignore
    public function toArray($notifiable)
    {
        return ['title' => $this->title, 'text' => $this->text, 'params' => $this->params, 'url' => $this->url];
    }
}
