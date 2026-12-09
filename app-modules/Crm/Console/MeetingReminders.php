<?php

namespace AppModules\Crm\Console;

use AppModules\Crm\Services\Meetings;
use AppModules\Crm\Services\Notices;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Meeting reminders (after hrms-portal-crm-meetings' send-customer-meeting-reminders): a bell notice to the organiser
 * and invited colleagues N minutes before (CRM setting, default 15; sent once, never after the start), and to the
 * organiser once a day while a past meeting still has no result. Runs every 5 minutes from the scheduler.
 */
class MeetingReminders extends Command
{
    protected $signature = 'crm:meeting-reminders';

    protected $description = 'CRM: remind people of meetings about to start, and organisers of results still to record';

    public function handle(): int
    {
        $reminded = 0;
        $due = 0;

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $tz = $company->timezone ?: config('app.timezone');
            $minutes = Meetings::reminderMinutes((int) $company->id);
            $now = now();

            $soon = DB::table('crm_meetings')->where('company_id', $company->id)->where('status', 'planned')->whereNull('reminder_sent_at')
                ->where('starts_at', '>', $now)->where('starts_at', '<=', $now->copy()->addMinutes($minutes))->get();

            foreach ($soon as $m) {
                $at = Carbon::parse($m->starts_at)->timezone($tz)->format('H:i');
                Notices::send(Meetings::people($m), 'meeting_reminder', 'Starts at ' . $at . ': ' . $m->title,
                    $m->mode === 'online' ? ($m->meeting_link ? 'Join: ' . $m->meeting_link : 'Online') : 'At ' . $m->location, route('crm.meetings.index'));
                DB::table('crm_meetings')->where('id', $m->id)->update(['reminder_sent_at' => now()]);
                $reminded++;
            }

            $open = DB::table('crm_meetings')->where('company_id', $company->id)->where('status', 'planned')->where('ends_at', '<', $now->copy()->subHour())->get();

            foreach ($open as $m) {
                $due += (int) Notices::once((int) $m->organiser_id, 'meeting_result', (string) $m->id, 'Result due: ' . $m->title,
                    'Record what came out of the meeting (or cancel it).', route('crm.meetings.index'), now($tz)->toDateString());
            }
        }

        $this->info("Meeting reminders: $reminded sent, $due result reminders.");

        return self::SUCCESS;
    }
}
