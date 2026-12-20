<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells an employee, in the bell only (no e-mail, not queued), that the system added approved leave for them from an
 * attendance sheet HR uploaded (AttendanceRegisterImport). Shown by notifications/all/leave_from_sheet_notice.blade.php.
 */
class LeaveFromSheetNotice extends Notification
{
    /** @param string $days "CL 16 Dec, SL 02 Dec" */
    public function __construct(private string $days)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    // phpcs:ignore
    public function toArray($notifiable)
    {
        return ['days' => $this->days];
    }
}
