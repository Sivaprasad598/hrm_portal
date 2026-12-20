<?php

namespace AppModules\JoiningForms\Notifications;

use AppModules\JoiningForms\Models\JoiningForm;
use Illuminate\Notifications\Notification;

/** Bell only: the new employee has sent their joining form. */
class JoiningFormNotice extends Notification
{
    public function __construct(private JoiningForm $form)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return ['id' => $this->form->id, 'name' => $this->form->name, 'again' => (bool) $this->form->returned_at];
    }
}
