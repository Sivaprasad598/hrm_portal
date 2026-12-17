<?php

namespace AppModules\Crm\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A CRM notice in the bell (never queued; CrmMailNotice is the e-mail, when switched on): hand-offs, follow-ups due, meeting reminders,
 * web enquiries. Shown by views-global/notifications/all/crm_notice.blade.php.
 */
class CrmNotice extends Notification
{
    public function __construct(private string $kind, private string $title, private string $text, private string $url)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'text' => $this->text, 'url' => $this->url];
    }
}
