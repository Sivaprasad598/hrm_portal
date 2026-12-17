<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmLeads\Services\Leads;
use AppModules\CrmOpportunities\Services\Opportunities;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Each night: for every open lead and deal that needs a push (next step overdue or missing, or quiet too long),
 * a suggested next step and when - from the rules, and for the biggest ones written by AI from the record and its
 * history (at most ai.nightly_max a night). Deals at risk are listed too. Nothing changes on the record until
 * its person accepts (they can change the words and date first) - see accept(). Added 2026-12-13 (phase 2).
 */
class NextSteps
{
    /** The plain next step for a lead status / deal stage. */
    public const LEAD_STEPS = [
        'new' => 'Make the first call and log it',
        'researching' => 'Find the decision maker and call them',
        'contacted' => 'Follow up and ask for a meeting',
        'qualified' => 'Fix a meeting to understand the scope',
        'nurture' => 'Send a useful update and check in',
        'returned' => 'Read why it came back and call the client',
    ];

    public const DEAL_STEPS = [
        'discover' => 'Hold a scope call with the client',
        'solve' => 'Share our approach and confirm the scope',
        'propose' => 'Send the proposal and fix a walkthrough',
        'negotiate' => 'Call to close the open points',
    ];

    /**
     * Build tonight's list for the current company (company() must be set). Returns counts.
     *
     * @return array{next_step: int, risk: int, ai: int}
     */
    public static function build(): array
    {
        $cid = (int) company()->id;
        $tz = company()->timezone;
        $today = now($tz)->toDateString();
        $stale = max(3, (int) CrmSettings::get('ai.stale_days', 14, $cid));
        $cutoff = now($tz)->subDays($stale)->toDateString();
        $aiMax = max(0, (int) CrmSettings::get('ai.nightly_max', 25, $cid));
        $counts = ['next_step' => 0, 'risk' => 0, 'ai' => 0];
        $items = [];

        // leads
        $leads = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('status', Leads::OPEN)->get();
        $lastLead = self::lastActivity('lead', $leads->pluck('id')->all());
        foreach ($leads as $l) {
            $last = $lastLead[$l->id] ?? null;
            $why = self::why($l->next_action, $l->next_action_date, $last, $l->created_at, $today, $cutoff);
            if ($why) {
                $items[] = ['type' => 'lead', 'row' => $l, 'owner' => (int) ($l->owner_id ?: $l->sdr_id), 'value' => (float) $l->estimated_value,
                    'text' => self::LEAD_STEPS[$l->status] ?? 'Follow up with the client', 'why' => $why];
            }
        }

        // deals
        $deals = Opportunities::query()->whereIn('o.stage', Opportunities::OPEN)->get();
        $lastDeal = self::lastActivity('opportunity', $deals->pluck('id')->all());
        $risk = DealRisk::many($deals);
        foreach ($deals as $o) {
            $last = $lastDeal[$o->id] ?? null;
            if ($why = self::why($o->next_step, $o->next_step_date, $last, $o->created_at, $today, $cutoff)) {
                $items[] = ['type' => 'opportunity', 'row' => $o, 'owner' => (int) $o->owner_id, 'value' => (float) $o->estimated_value,
                    'text' => self::DEAL_STEPS[$o->stage] ?? 'Follow up with the client', 'why' => $why];
            }
            $r = $risk[(int) $o->id];
            if ($r['level'] === 'high') {
                $counts['risk'] += self::store('opportunity', (int) $o->id, (int) $o->owner_id, 'risk', mb_substr($o->name, 0, 255), null,
                    implode('; ', $r['reasons']), $r['score'], 'basic', $today);
            }
        }

        // the biggest first get AI wording (when AI can be used); the rest keep the plain step
        usort($items, fn ($a, $b) => $b['value'] <=> $a['value']);
        $ai = Ai::make();
        foreach ($items as $i => $it) {
            $text = $it['text'];
            $due = self::nextWorkingDay($tz);
            $mode = 'basic';
            if ($counts['ai'] < $aiMax && $ai->why('next_step') === null) {
                try {
                    [$text, $due] = self::viaAi($ai, $it['type'], $it['row'], $text, $due);
                    $mode = 'ai';
                    $counts['ai']++;
                } catch (RuntimeException $e) {
                    // the plain step stays
                }
            }
            $counts['next_step'] += self::store($it['type'], (int) $it['row']->id, $it['owner'], 'next_step', $text, $due, __($it['why'][0], $it['why'][1]), null, $mode, $today);
        }

        return $counts;
    }

    /** Why a record needs a push, or null: [reason, params]. */
    private static function why(?string $step, ?string $date, ?string $last, $created, string $today, string $cutoff): ?array
    {
        if ($date && $date < $today) {
            return ['Next step overdue since :date.', ['date' => Carbon::parse($date)->format(company()->date_format)]];
        }
        if (!$step || !$date) {
            return ['No next step set.', []];
        }
        $since = substr((string) ($last ?: $created), 0, 10);
        if ($since && $since < $cutoff && $date > $today) {
            return ['No contact for :days days.', ['days' => (int) Carbon::parse($since)->diffInDays(Carbon::parse($today))]];
        }

        return null;
    }

    private static function lastActivity(string $type, array $ids): array
    {
        return $ids ? DB::table('crm_activities')->where('subject_type', $type)->whereIn('subject_id', $ids)->whereNull('deleted_at')
            ->groupBy('subject_id')->selectRaw('subject_id, max(happened_at) as at')->pluck('at', 'subject_id')->all() : [];
    }

    /** @return array{0: string, 1: string} step, due date */
    private static function viaAi(Ai $ai, string $type, object $row, string $plain, string $due): array
    {
        $record = $type === 'lead' ? Leads::find((int) $row->id) : $row;
        $f = Brief::facts($type, $record);
        $tz = company()->timezone;
        $text = "Type: $type\n" . collect($f['facts'])->map(fn ($v, $k) => $k . ': ' . $v)->implode("\n")
            . collect($f['lists'])->map(fn ($rows, $k) => "\n$k:\n- " . implode("\n- ", $rows))->implode('')
            . ($f['signals'] ? "\nWarnings:\n- " . implode("\n- ", $f['signals']) : '');
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['next_step', 'due_date'],
            'properties' => ['next_step' => ['type' => 'string'], 'due_date' => ['type' => 'string']]];
        $d = $ai->json('next_step', 'You suggest the single most useful next step for a salesperson on this CRM record, from the facts only. '
            . 'next_step: one short action in English that starts with a verb and names the person or document when known (at most 12 words), e.g. "Call Ravi to confirm the survey area". '
            . 'due_date: YYYY-MM-DD, today or later; today is ' . now($tz)->format('l j F Y') . '. Weekdays only.', $text, $schema, null, 300);
        $step = mb_substr(trim((string) ($d['next_step'] ?? '')), 0, 191);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d['due_date'] ?? '')) && $d['due_date'] >= now($tz)->toDateString() ? $d['due_date'] : $due;

        return [$step !== '' ? $step : $plain, $date];
    }

    private static function store(string $type, int $id, int $owner, string $kind, string $text, ?string $due, ?string $reason, ?int $score, string $mode, string $day): int
    {
        if (DB::table('crm_ai_suggestions')->where(['subject_type' => $type, 'subject_id' => $id, 'kind' => $kind, 'for_date' => $day])->exists()) {
            return 0;
        }
        // yesterday's open one for the same record is replaced by tonight's
        DB::table('crm_ai_suggestions')->where(['subject_type' => $type, 'subject_id' => $id, 'kind' => $kind, 'status' => 'open'])
            ->update(['status' => 'dismissed', 'handled_at' => now(), 'updated_at' => now()]);
        DB::table('crm_ai_suggestions')->insert(['company_id' => company()->id, 'user_id' => $owner ?: null, 'subject_type' => $type, 'subject_id' => $id,
            'kind' => $kind, 'text' => mb_substr($text, 0, 255), 'due_date' => $due, 'reason' => $reason ? mb_substr($reason, 0, 1000) : null, 'score' => $score,
            'mode' => $mode, 'status' => 'open', 'for_date' => $day, 'created_at' => now(), 'updated_at' => now()]);

        return 1;
    }

    public static function nextWorkingDay(string $tz): string
    {
        $d = now($tz)->addDay();
        while ($d->isWeekend()) {
            $d->addDay();
        }

        return $d->toDateString();
    }

    /** Open suggestions the person sees (managers: anyone's, or one person's). */
    public static function open(?int $ownerId, bool $all): \Illuminate\Support\Collection
    {
        if (!Schema::hasTable('crm_ai_suggestions')) {
            return collect();
        }
        $q = DB::table('crm_ai_suggestions as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('crm_leads as l', fn ($j) => $j->on('l.id', '=', 's.subject_id')->where('s.subject_type', 'lead'))
            ->leftJoin('crm_opportunities as o', fn ($j) => $j->on('o.id', '=', 's.subject_id')->where('s.subject_type', 'opportunity'))
            ->where('s.company_id', company()->id)->where('s.status', 'open')
            ->select('s.*', 'u.name as owner_name', 'l.number as lead_number', 'l.company_name as lead_company', 'l.next_action as lead_next', 'l.next_action_date as lead_next_date',
                'o.number as opp_number', 'o.name as opp_name', 'o.client_id as opp_client', 'o.next_step as opp_next', 'o.next_step_date as opp_next_date');
        if ($ownerId) {
            $q->where('s.user_id', $ownerId);
        } elseif (!$all) {
            $q->where('s.user_id', user()->id);
        }

        return $q->orderByRaw("s.kind = 'risk' desc")->orderByDesc('s.score')->orderBy('s.due_date')->limit(300)->get();
    }

    /** Use the suggestion (with the person's words / date): it becomes the record's next step. */
    public static function accept(object $s, string $text, string $date): void
    {
        $text = mb_substr(trim($text), 0, 191);
        if ($s->subject_type === 'lead') {
            $before = DB::table('crm_leads')->where('id', $s->subject_id)->first();
            DB::table('crm_leads')->where('id', $s->subject_id)->update(['next_action' => $text, 'next_action_date' => $date, 'updated_at' => now()]);
            Audit::changes('lead', (int) $s->subject_id, (array) $before, ['next_action' => $text, 'next_action_date' => $date], ['next_action', 'next_action_date'], 'From the AI desk');
        } else {
            $before = DB::table('crm_opportunities')->where('id', $s->subject_id)->first();
            DB::table('crm_opportunities')->where('id', $s->subject_id)->update(['next_step' => $text, 'next_step_date' => $date, 'updated_at' => now()]);
            Audit::changes('opportunity', (int) $s->subject_id, (array) $before, ['next_step' => $text, 'next_step_date' => $date], ['next_step', 'next_step_date'], 'From the AI desk');
        }
        DB::table('crm_ai_suggestions')->where('id', $s->id)->update(['status' => 'done', 'handled_by' => user()->id, 'handled_at' => now(), 'updated_at' => now()]);
    }
}
