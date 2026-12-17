<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Meetings on a CRM record (lead, account; later opportunities), after hrms-portal-crm-meetings' customer meetings:
 * online (link) or offline (place), staff attendees, who comes from the client, agenda; a reminder in the bell before
 * it starts (default 15 minutes, crm:reminders); afterwards the result - recorded as an activity on the record, with
 * the next action - or a cancellation with its reason.
 */
class Meetings
{
    /** What the client answered on WhatsApp => label, badge colour */
    public const CLIENT_REPLIES = ['confirmed' => ['Client is coming', 'active'], 'change' => ['Client asks for another time', 'prospect'], 'call' => ['Client asks for a call', 'prospect']];

    /** @return array{0: array, 1: array<string, string>} */
    public static function validate(array $in): array
    {
        $e = [];
        $tz = company()->timezone;
        $v = [
            'title' => mb_substr(trim((string) ($in['title'] ?? '')), 0, 191),
            'purpose' => trim((string) ($in['purpose'] ?? '')) ?: null,
            'mode' => ($in['mode'] ?? 'online') === 'offline' ? 'offline' : 'online',
            'location' => mb_substr(trim((string) ($in['location'] ?? '')), 0, 255) ?: null,
            'meeting_link' => mb_substr(trim((string) ($in['meeting_link'] ?? '')), 0, 500) ?: null,
            'client_attendees' => mb_substr(trim((string) ($in['client_attendees'] ?? '')), 0, 255) ?: null,
            'agenda' => mb_substr(trim((string) ($in['agenda'] ?? '')), 0, 4000) ?: null,
            'attendee_ids' => array_values(array_unique(array_filter(array_map('intval', (array) ($in['attendee_ids'] ?? []))))),
        ];

        if ($v['title'] === '') {
            $e['title'] = 'Give the meeting a title.';
        }

        if ($v['purpose'] && !Options::valid('meeting_purpose', $v['purpose'])) {
            $e['purpose'] = 'Choose a purpose from the list.';
        }

        try {
            $start = Carbon::parse(trim(($in['date'] ?? '') . ' ' . ($in['start'] ?? '')), $tz);
            $end = Carbon::parse(trim(($in['date'] ?? '') . ' ' . ($in['end'] ?? '')), $tz);

            if ($start->lt(now($tz)->subMinutes(5))) {
                $e['date'] = 'A meeting is scheduled for now or later.';
            }

            if ($end->lte($start)) {
                $e['end'] = 'The end time must be after the start.';
            }

            $v['starts_at'] = $start->copy()->setTimezone(config('app.timezone'));
            $v['ends_at'] = $end->copy()->setTimezone(config('app.timezone'));
        } catch (\Throwable $x) {
            $e['date'] = 'Give the date, start and end time.';
        }

        if ($v['mode'] === 'online' && $v['meeting_link'] && !filter_var($v['meeting_link'], FILTER_VALIDATE_URL)) {
            $e['meeting_link'] = 'Paste the full link (Google Meet, Teams, Zoom ...).';
        }

        if ($v['mode'] === 'offline' && !$v['location']) {
            $e['location'] = 'Where is it?';
        }

        return [$v, $e];
    }

    public static function schedule(string $subjectType, int $subjectId, ?int $clientId, array $v, string $label, string $url): int
    {
        $id = (int) DB::table('crm_meetings')->insertGetId([
            'company_id' => company()->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'client_id' => $clientId,
            'title' => $v['title'], 'purpose' => $v['purpose'], 'mode' => $v['mode'], 'starts_at' => $v['starts_at'], 'ends_at' => $v['ends_at'],
            'location' => $v['location'], 'meeting_link' => $v['meeting_link'], 'attendee_ids' => $v['attendee_ids'] ? json_encode($v['attendee_ids']) : null,
            'client_attendees' => $v['client_attendees'], 'agenda' => $v['agenda'], 'status' => 'planned',
            'organiser_id' => user()->id, 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::event($subjectType, $subjectId, 'meeting_scheduled', $v['title'] . ' · ' . Carbon::parse($v['starts_at'])->timezone(company()->timezone)->format('d-m-Y H:i'));

        $others = array_diff($v['attendee_ids'], [(int) user()->id]);
        Notices::send($others, 'meeting_scheduled', 'Meeting: ' . $v['title'],
            user()->name . ' invited you · ' . Carbon::parse($v['starts_at'])->timezone(company()->timezone)->format('d M, H:i') . ' · ' . $label, $url);

        return $id;
    }

    /** Record what came of it: an activity on the record (and the next action), the meeting marked done. */
    public static function complete(object $meeting, array $in): array
    {
        $e = [];
        $notes = trim((string) ($in['result_notes'] ?? ''));
        $outcome = trim((string) ($in['outcome'] ?? ''));

        if ($notes === '') {
            $e['result_notes'] = 'Write what came out of the meeting.';
        }

        if ($outcome !== '' && !Options::valid('activity_outcome', $outcome)) {
            $e['outcome'] = 'Choose an outcome from the list.';
        }

        if (Carbon::parse($meeting->starts_at)->isFuture()) {
            $e['result_notes'] = 'The meeting has not started yet.';
        }

        [$activity, $ae] = Activities::validate([
            'type' => 'meeting', 'summary' => $notes ?: 'x', 'outcome' => $outcome ?: null,
            'date' => Carbon::parse($meeting->starts_at)->timezone(company()->timezone)->toDateString(),
            'time' => Carbon::parse($meeting->starts_at)->timezone(company()->timezone)->format('H:i'),
            'next_action' => $in['next_action'] ?? null, 'next_action_date' => $in['next_action_date'] ?? null,
        ]);
        unset($ae['type']);   // "meeting" may have been renamed in the list; the activity is still a meeting
        $e += $ae;

        if ($e) {
            return [false, $e];
        }

        DB::transaction(function () use ($meeting, $activity, $notes, $outcome) {
            $activity['type'] = Options::valid('activity_type', 'meeting') ? 'meeting' : (Options::of('activity_type')->first()->value ?? 'meeting');
            $activity['summary'] = $meeting->title . "\n" . $notes;
            $activityId = Activities::add($meeting->subject_type, (int) $meeting->subject_id, $meeting->client_id ? (int) $meeting->client_id : null, $activity);
            DB::table('crm_meetings')->where('id', $meeting->id)->update(['status' => 'done', 'outcome' => $outcome ?: null, 'result_notes' => $notes,
                'activity_id' => $activityId, 'updated_at' => now()]);

            // the record's next action follows the meeting, when the record keeps one (a lead)
            if ($activity['next_action'] && $meeting->subject_type === 'lead') {
                DB::table('crm_leads')->where('id', $meeting->subject_id)->update(['next_action' => $activity['next_action'],
                    'next_action_date' => $activity['next_action_date'], 'updated_at' => now()]);
            }
        });

        return [true, []];
    }

    /** Another time (and link / place): colleagues are told, they are reminded again, the client's old answer goes. @return array<string, string> errors */
    public static function move(object $meeting, array $in): array
    {
        [$v, $e] = self::validate(['date' => $in['date'] ?? '', 'start' => $in['start'] ?? '', 'end' => $in['end'] ?? '', 'title' => $meeting->title, 'mode' => $meeting->mode,
            'location' => $meeting->mode === 'offline' ? ($in['where'] ?? '') : $meeting->location, 'meeting_link' => $meeting->mode === 'online' ? ($in['where'] ?? '') : $meeting->meeting_link]);

        if ($e) {
            $where = $e['location'] ?? $e['meeting_link'] ?? null;

            return array_diff_key($e, ['location' => 1, 'meeting_link' => 1]) + ($where ? ['where' => $where] : []);
        }

        $tz = company()->timezone;
        $new = Carbon::parse($v['starts_at']);
        $moved = !$new->equalTo(Carbon::parse($meeting->starts_at));
        DB::table('crm_meetings')->where('id', $meeting->id)->update(['starts_at' => $v['starts_at'], 'ends_at' => $v['ends_at'], 'location' => $v['location'], 'meeting_link' => $v['meeting_link'], 'updated_at' => now()]
            + ($moved ? ['reminder_sent_at' => null, 'client_reply' => null, 'client_replied_at' => null] : []));

        if ($moved) {
            $when = Carbon::parse($meeting->starts_at)->timezone($tz)->format('d-m-Y H:i') . ' → ' . $new->copy()->timezone($tz)->format('d-m-Y H:i');
            Audit::event($meeting->subject_type, (int) $meeting->subject_id, 'meeting_moved', $meeting->title . ' · ' . $when);
            Notices::send(array_diff(self::people($meeting), [(int) user()->id]), 'meeting_moved', 'New time: ' . $meeting->title, $when, route('crm.meetings.index'));
        }

        return [];
    }

    public static function cancel(object $meeting, string $reason): void
    {
        DB::table('crm_meetings')->where('id', $meeting->id)->update(['status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 255), 'updated_at' => now()]);
        Audit::event($meeting->subject_type, (int) $meeting->subject_id, 'meeting_cancelled', $meeting->title . ': ' . $reason);
        Notices::send(array_diff(self::people($meeting), [(int) user()->id]), 'meeting_cancelled', 'Cancelled: ' . $meeting->title, $reason, route('crm.meetings.index'));
    }

    /** Organiser and staff attendees. */
    public static function people(object $meeting): array
    {
        return array_values(array_unique(array_merge([(int) $meeting->organiser_id], json_decode((string) $meeting->attendee_ids, true) ?: [])));
    }

    public static function for(string $subjectType, int $subjectId): \Illuminate\Support\Collection
    {
        return self::query()->where(fn ($q) => $subjectType === 'account'
            ? $q->where('m.client_id', $subjectId)->orWhere(fn ($w) => $w->where('m.subject_type', 'account')->where('m.subject_id', $subjectId))
            : $q->where('m.subject_type', $subjectType)->where('m.subject_id', $subjectId))
            ->orderByRaw("m.status = 'planned' desc")->orderBy('m.starts_at')->get();
    }

    public static function query()
    {
        return DB::table('crm_meetings as m')->leftJoin('users as o', 'o.id', '=', 'm.organiser_id')
            ->where('m.company_id', company()->id)->select('m.*', 'o.name as organiser_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('m.id', $id)->first();
    }

    public static function reminderMinutes(?int $companyId = null): int
    {
        return max(1, (int) CrmSettings::get('meeting.reminder_minutes', 15, $companyId));
    }
}
