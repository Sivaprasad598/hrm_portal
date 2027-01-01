<?php

namespace App\Listeners;

use App\Events\HolidayEvent;
use App\Notifications\NewHoliday;
use Illuminate\Support\Facades\Notification;

class HolidayListener
{

    /**
     * Create the event listener.
     *
     * @return void
     */

    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param HolidayEvent $event
     * @return void
     */
    public function handle(HolidayEvent $event)
    {
        $notify = $event->notifyUser;

        // a holiday for some branches only goes to the people in those branches (Holidays > Branches)
        $branches = $event->holiday->branch_id_json ?? null;

        if ($branches && !in_array(trim((string) $branches), ['[]', 'null'], true) && class_exists(\App\Services\Attendance\BranchCalendar::class)) {
            $date = substr((string) $event->holiday->date, 0, 10);
            $notify = collect($notify)->filter(fn ($u) => \App\Services\Attendance\BranchCalendar::holidayCovers($branches, (int) $u->id, $date))->values();
        }

        Notification::send($notify, new NewHoliday($event->holiday));
    }

}
