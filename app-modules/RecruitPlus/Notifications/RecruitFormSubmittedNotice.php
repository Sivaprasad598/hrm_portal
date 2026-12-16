<?php

namespace AppModules\RecruitPlus\Notifications;

use AppModules\RecruitPlus\Models\FormLink;
use Illuminate\Notifications\Notification;

/** Bell notice: the candidate filled in the form from the link. Shown by notifications/all/recruit_form_submitted_notice. */
class RecruitFormSubmittedNotice extends Notification
{
    public function __construct(private FormLink $link)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return ['id' => $this->link->candidate_id, 'candidate' => $this->link->candidate->name];
    }
}
