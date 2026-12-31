<?php

namespace AppModules\EmailLog\Notifications;

use Illuminate\Notifications\Notification;

/**
 * An alert written on Admin -> Email Log ("Send email / alert", "Send as: Alert"): it shows in the bell of the
 * website and in the mobile app's notices. Only the database channel; no email.
 */
class PortalAlert extends Notification
{
    public function __construct(private string $title, private string $text, private int $byId, private string $byName)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return ['title' => $this->title, 'text' => $this->text, 'by_id' => $this->byId, 'by_name' => $this->byName];
    }
}
