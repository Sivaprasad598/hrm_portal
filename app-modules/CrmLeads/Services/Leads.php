<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Leads: the form's rules, saving (number, answers, fit score, audit), and the status moves with what each needs
 * (ARO-CRM-SRS-001 3.2, 3.4, 3.7, 3.8).
 */
class Leads
{
    /** status => [label, colour, allowed next] */
    public const STATUSES = [
        'new' => ['New', '#98a2b3', ['researching', 'contacted', 'disqualified']],
        'researching' => ['Researching', '#0ba5ec', ['contacted', 'disqualified']],
        'contacted' => ['Contacted', '#7a5af8', ['qualified', 'nurture', 'disqualified']],
        'qualified' => ['Qualified', '#12b76a', ['converted', 'returned']],
        'nurture' => ['Nurture', '#f79009', ['contacted', 'qualified', 'disqualified']],
        'returned' => ['Returned to research', '#f04438', ['researching']],
        'disqualified' => ['Disqualified', '#667085', []],
        'converted' => ['Converted', '#344054', []],
    ];

    public const OPEN = ['new', 'researching', 'contacted', 'qualified', 'nurture', 'returned'];

    /** Fields whose change is written to the audit trail. */
    public const WATCHED = ['status', 'owner_id', 'sdr_id', 'handoff_to_id', 'estimated_value', 'currency', 'expected_decision_date', 'budget_status',
        'service_line', 'rating', 'next_action_date', 'client_id', 'disqualify_reason', 'nurture_reason'];

    public static function query()
    {
        return DB::table('crm_leads as l')
            ->leftJoin('users as o', 'o.id', '=', 'l.owner_id')
            ->leftJoin('users as h', 'h.id', '=', 'l.handoff_to_id')
            ->where('l.company_id', company()->id)->whereNull('l.deleted_at')
            ->select('l.*', 'o.name as owner_name', 'h.name as handoff_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('l.id', $id)->first();
    }

    public static function name(object $lead): string
    {
        return trim(($lead->first_name ? $lead->first_name . ' ' : '') . $lead->last_name);
    }

    /** Who decides: the name given, or the contact when their role is the decision maker. */
    public static function decisionMaker(object $lead): string
    {
        return trim((string) ($lead->decision_maker_name ?? '')) ?: (($lead->contact_role ?? '') === 'economic_buyer_decision_maker' ? self::name($lead) : '');
    }

    public static function lines(): array
    {
        return Options::pairs('service_line') + ['multiple' => 'Multiple'];
    }

    /**
     * The form, cleaned and checked.
     *
     * @return array{0: array, 1: array<string, string>}
     */
    public static function validate(array $in, ?object $lead = null): array
    {
        $e = [];
        $s = fn ($k, $len = 191) => ($t = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($t, 0, $len);
        $opt = function ($k, $list) use ($in, &$e) {
            $v = trim((string) ($in[$k] ?? ''));

            if ($v === '') {
                return null;
            }

            if (!Options::find($list, $v)) {
                $e[$k] = 'Choose a value from the list.';
            }

            return $v;
        };

        $v = [
            'salutation' => $opt('salutation', 'salutation'),
            'first_name' => $s('first_name', 100), 'last_name' => $s('last_name', 100), 'title' => $s('title', 120),
            'contact_role' => $opt('contact_role', 'contact_role'),
            'email' => $s('email') ? mb_strtolower($s('email')) : null, 'email2' => $s('email2') ? mb_strtolower($s('email2')) : null,
            'phone' => $s('phone', 30), 'mobile' => $s('mobile', 30), 'preferred_contact' => $opt('preferred_contact', 'preferred_contact'),
            'company_name' => $s('company_name'), 'website' => $s('website'), 'industry' => $opt('industry', 'industry'),
            'client_type' => $opt('client_type', 'client_type'),
            'employees_count' => is_numeric($in['employees_count'] ?? null) ? max(0, (int) $in['employees_count']) : null,
            'annual_revenue' => is_numeric($in['annual_revenue'] ?? null) ? (float) $in['annual_revenue'] : null,
            'country_id' => (int) ($in['country_id'] ?? 0) ?: null, 'state' => $s('state', 120), 'city' => $s('city', 120),
            'street' => $s('street', 255), 'postcode' => $s('postcode', 20),
            'latitude' => is_numeric($in['latitude'] ?? null) ? (float) $in['latitude'] : null,
            'longitude' => is_numeric($in['longitude'] ?? null) ? (float) $in['longitude'] : null,
            'service_line' => trim((string) ($in['service_line'] ?? '')),
            'service_lines' => null,
            'source' => $opt('source', 'lead_source'), 'campaign' => $s('campaign'), 'trigger' => $s('trigger', 4000),
            'decision_maker_name' => $s('decision_maker_name', 150), 'decision_maker_title' => $s('decision_maker_title', 150),
            'budget_status' => $opt('budget_status', 'budget_status'), 'procurement_type' => $opt('procurement_type', 'procurement_type'),
            'competitor' => $s('competitor'), 'expected_decision_date' => null,
            'rating' => $opt('rating', 'lead_rating'),
            'estimated_value' => is_numeric($in['estimated_value'] ?? null) ? round((float) $in['estimated_value'], 2) : null,
            'currency' => $opt('currency', 'currency'), 'expected_timeline' => $opt('expected_timeline', 'expected_timeline'),
            'next_action' => $s('next_action'), 'next_action_date' => null, 'preferred_meeting_date' => null,
            'description' => $s('description', 4000), 'email_opt_out' => !empty($in['email_opt_out']) ? 1 : 0,
            'owner_id' => (int) ($in['owner_id'] ?? 0) ?: null,
        ];

        // required on save (AC-3.01): company, service line, source, owner; last name; email or phone
        if (!$v['company_name']) { $e['company_name'] = 'Company name is required.'; }
        if (!$v['last_name']) { $e['last_name'] = 'Last name is required.'; }
        if (!$v['email'] && !$v['phone'] && !$v['mobile']) { $e['email'] = 'Give an email or a phone number.'; }

        // the form sends it (imports, web enquiries and business cards may not know it)
        if (array_key_exists('country_id', $in) && !$v['country_id']) { $e['country_id'] = 'Choose the country.'; }

        foreach (['email', 'email2'] as $k) {
            if ($v[$k] && !filter_var($v[$k], FILTER_VALIDATE_EMAIL)) { $e[$k] = 'Not a valid email address.'; }
        }

        if (!array_key_exists($v['service_line'], self::lines())) {
            $e['service_line'] = 'Choose the service line.';
        } elseif ($v['service_line'] === 'multiple') {
            $chosen = array_values(array_intersect((array) ($in['service_lines'] ?? []), array_keys(Options::pairs('service_line'))));

            if (count($chosen) < 2) {
                $e['service_lines'] = 'Choose at least two service lines.';
            }

            $v['service_lines'] = implode(',', $chosen);
        }

        if (!$v['source']) { $e['source'] = $e['source'] ?? 'Choose the lead source.'; }

        if (!$v['owner_id']) {
            $e['owner_id'] = 'Choose the lead owner.';
        } elseif (!DB::table('users')->where('id', $v['owner_id'])->where('company_id', company()->id)->where('status', 'active')->exists()) {
            $e['owner_id'] = 'The owner must be an active user.';
        }

        if ($v['estimated_value'] !== null && $v['estimated_value'] < 0) { $e['estimated_value'] = 'Cannot be negative.'; }
        if ($v['estimated_value'] !== null && !$v['currency']) { $v['currency'] = CrmSettings::get('default_currency', 'INR'); }

        $today = now(company()->timezone)->startOfDay();

        foreach (['expected_decision_date', 'next_action_date', 'preferred_meeting_date'] as $k) {
            if (!empty($in[$k])) {
                try {
                    $d = Carbon::parse($in[$k], company()->timezone)->startOfDay();
                    $v[$k] = $d->toDateString();

                    // a date already set and not changed may stay in the past; a new one may not
                    $unchanged = $lead && (string) $lead->{$k} === $v[$k];

                    if ($d->lt($today) && !$unchanged) {
                        $e[$k] = 'Cannot be in the past.';
                    }
                } catch (\Throwable $x) {
                    $e[$k] = 'Not a valid date.';
                }
            }
        }

        // every open lead has its next action and date (3.2 Follow-up)
        $status = $lead->status ?? 'new';

        if (in_array($status, self::OPEN, true)) {
            if (!$v['next_action']) { $e['next_action'] = 'Say what happens next.'; }
            if (!$v['next_action_date']) { $e['next_action_date'] = 'Give the next follow-up date.'; }
        }

        return [$v, $e];
    }

    /** Create or update; returns the lead id. Answers and fit score are saved with it. */
    public static function save(?object $lead, array $v, array $answers, ?int $accountId, ?string $duplicateNote): int
    {
        return DB::transaction(function () use ($lead, $v, $answers, $accountId, $duplicateNote) {
            $v['client_id'] = $accountId ?? ($lead->client_id ?? null);

            if ($duplicateNote) {
                $v['duplicate_flag'] = 1;
                $v['duplicate_note'] = mb_substr($duplicateNote, 0, 255);
            }

            if ($lead) {
                $before = DB::table('crm_leads')->where('id', $lead->id)->lockForUpdate()->first();
                DB::table('crm_leads')->where('id', $lead->id)->update($v + ['updated_by' => user()?->id, 'updated_at' => now()]);
                Audit::changes('lead', (int) $lead->id, $before, $v, self::WATCHED);
                $id = (int) $lead->id;
            } else {
                $v['number'] = Numbering::next('lead');
                $v['status'] = 'new';
                $v['sdr_id'] = $v['sdr_id'] ?? user()?->id;   // who found it (nobody for a web enquiry): kept after the hand-off
                $id = (int) DB::table('crm_leads')->insertGetId($v + ['company_id' => company()->id, 'created_by' => user()?->id,
                    'created_at' => now(), 'updated_at' => now()]);
                Audit::event('lead', $id, 'created', $v['number']);
            }

            $lines = Questionnaire::linesOf($v);
            Questionnaire::save($id, Questionnaire::clean($answers, $lines), array_keys(Questionnaire::all()));
            FitScore::refresh($id);

            return $id;
        });
    }

    /**
     * What a move to $to needs, as field => message (empty = it can go). $in carries the move's own fields
     * (reasons, dates, override).
     *
     * @return array<string, string>
     */
    public static function moveProblems(object $lead, string $to, array $in): array
    {
        $e = [];

        if (!in_array($to, self::STATUSES[$lead->status][2] ?? [], true) && !($lead->status === 'disqualified' && $to === 'researching' && LeadAccess::isManager())) {
            return ['status' => 'A lead that is ' . self::STATUSES[$lead->status][0] . ' cannot move to ' . (self::STATUSES[$to][0] ?? $to) . '.'];
        }

        $today = now(company()->timezone)->startOfDay();
        $date = function ($k) use ($in, $today, &$e) {
            try {
                $d = !empty($in[$k]) ? Carbon::parse($in[$k], company()->timezone)->startOfDay() : null;
            } catch (\Throwable $x) {
                $d = null;
            }

            if (!$d) {
                $e[$k] = 'Give the date.';
            } elseif ($d->lt($today)) {
                $e[$k] = 'Cannot be in the past.';
            }

            return $d;
        };

        switch ($to) {
            case 'researching':
                if (!$lead->next_action || !$lead->next_action_date) {
                    $e['status'] = 'Set the next action and its date on the lead first.';
                }
                break;

            case 'contacted':
                if (!DB::table('crm_activities')->where('subject_type', 'lead')->where('subject_id', $lead->id)->whereNull('deleted_at')->exists()) {
                    $e['status'] = 'Log at least one activity (call, email, meeting) before marking the lead Contacted.';
                }
                break;

            case 'qualified':
                $missing = [];
                if (!trim((string) $lead->trigger)) { $missing[] = 'trigger / buying signal'; }
                if ($lead->estimated_value === null) { $missing[] = 'estimated value'; }
                if (!$lead->budget_status) { $missing[] = 'budget status'; }
                if (!self::decisionMaker($lead)) { $missing[] = 'decision maker'; }
                if (!$lead->expected_timeline && !$lead->expected_decision_date) { $missing[] = 'timeline'; }

                if ($missing) {
                    $e['status'] = 'Fill these on the lead before qualifying it: ' . implode(', ', $missing) . '.';
                }

                $threshold = CrmSettings::int('fit_threshold', 60);

                if ((int) $lead->fit_score < $threshold) {
                    if (!LeadAccess::isManager()) {
                        $e['override'] = "The fit score is {$lead->fit_score}; {$threshold} is needed to qualify. A Sales Manager can qualify it below that, with a reason.";
                    } elseif (trim((string) ($in['override'] ?? '')) === '') {
                        $e['override'] = "The fit score is {$lead->fit_score} (below {$threshold}): give the reason for qualifying it anyway.";
                    }
                }

                if (!empty($in['handoff_to_id']) && !DB::table('users')->where('id', (int) $in['handoff_to_id'])->where('status', 'active')->exists()) {
                    $e['handoff_to_id'] = 'Choose an active user.';
                }
                break;

            case 'nurture':
                if (!Options::valid('nurture_reason', $in['nurture_reason'] ?? null)) {
                    $e['nurture_reason'] = 'Choose why the lead goes to nurture.';
                }
                $date('recheck_date');
                break;

            case 'disqualified':
                if (!Options::valid('disqualify_reason', $in['disqualify_reason'] ?? null)) {
                    $e['disqualify_reason'] = 'Choose why the lead is disqualified.';
                }
                break;

            case 'returned':
                if (trim((string) ($in['return_reason'] ?? '')) === '') {
                    $e['return_reason'] = 'Give the reason for sending it back.';
                }
                break;

            case 'converted':
                $e['status'] = 'Use Convert to make the account, contact and opportunity.';
                break;
        }

        return $e;
    }

    /** Make the move (already checked). Returns a message for the user. */
    public static function move(object $lead, string $to, array $in): string
    {
        return DB::transaction(function () use ($lead, $to, $in) {
            $before = DB::table('crm_leads')->where('id', $lead->id)->lockForUpdate()->first();
            $set = ['status' => $to, 'updated_by' => user()->id, 'updated_at' => now()];
            $msg = 'Lead moved to ' . self::STATUSES[$to][0] . '.';

            if ($to === 'nurture') {
                $set += ['nurture_reason' => $in['nurture_reason'], 'nurture_note' => mb_substr(trim((string) ($in['nurture_note'] ?? '')), 0, 255) ?: null,
                    'recheck_date' => Carbon::parse($in['recheck_date'])->toDateString(), 'nurture_cycles' => (int) $before->nurture_cycles + 1,
                    'next_action' => 'Re-check: ' . (Options::label('nurture_reason', $in['nurture_reason']) ?? 'nurture'),
                    'next_action_date' => Carbon::parse($in['recheck_date'])->toDateString()];

                if ($set['nurture_cycles'] >= 3) {
                    $msg .= ' This is the third nurture cycle: decide whether to disqualify or keep it at the re-check.';
                }
            }

            if ($to === 'disqualified') {
                $set += ['disqualify_reason' => $in['disqualify_reason'], 'disqualify_note' => mb_substr(trim((string) ($in['disqualify_note'] ?? '')), 0, 255) ?: null,
                    'handoff_status' => $before->handoff_status === 'pending' ? null : $before->handoff_status];
            }

            if ($to === 'qualified') {
                if ((int) $before->fit_score < CrmSettings::int('fit_threshold', 60)) {
                    $set['qualified_override'] = mb_substr(trim((string) $in['override']), 0, 255);
                }

                // the hand-off to Sales: the chosen person, else the assignment rules
                $to_id = (int) ($in['handoff_to_id'] ?? 0) ?: Assignment::salesOwner($before);
                $set['handoff_to_id'] = $to_id;
                $set['handoff_at'] = now();

                if ($to_id && $to_id === (int) $before->owner_id) {
                    $set['handoff_status'] = 'accepted';   // the owner is already the sales person
                } else {
                    $set['handoff_status'] = 'pending';
                    $set['handoff_due_at'] = Assignment::dueAt(now(), CrmSettings::int('lead_accept_sla_days', 2));
                    $msg .= $to_id ? ' Handed to ' . DB::table('users')->where('id', $to_id)->value('name') . ' to accept or reject.' : ' Waiting in the Sales Manager queue for a sales owner.';
                }
            }

            if ($to === 'returned') {
                $set += ['return_reason' => mb_substr(trim((string) $in['return_reason']), 0, 255), 'handoff_status' => 'rejected'];
            }

            if ($to === 'researching' && $before->status === 'disqualified') {
                $msg = 'Lead reopened.';
            }

            DB::table('crm_leads')->where('id', $lead->id)->update($set);
            Audit::changes('lead', (int) $lead->id, $before, $set, self::WATCHED,
                $in['override'] ?? $in['return_reason'] ?? $in['disqualify_note'] ?? $in['nurture_note'] ?? null);

            if ($to === 'contacted' || $to === 'qualified') {
                FitScore::refresh((int) $lead->id);
            }

            // tell the people concerned, in the bell
            if ($to === 'qualified' && ($set['handoff_status'] ?? null) === 'pending') {
                $who = $set['handoff_to_id'] ? [$set['handoff_to_id']] : Notices::roleHolders('bd_master', (int) company()->id);
                Notices::send($who, 'lead_handoff', 'Lead for you: ' . $before->number,
                    $before->company_name . ' - qualified by ' . user()->name . '. Accept or reject it.', route('crm.leads.show', $lead->id));
            }

            if ($to === 'returned' && $before->sdr_id && (int) $before->sdr_id !== (int) user()->id) {
                Notices::send([(int) $before->sdr_id], 'lead_rejected', 'Returned to you: ' . $before->number,
                    $before->company_name . ' - ' . ($in['return_reason'] ?? ''), route('crm.leads.show', $lead->id));
            }

            return $msg;
        });
    }

    /** The sales person accepts the hand-off: they become the owner, with a "Book discovery" next action. */
    public static function accept(object $lead): void
    {
        DB::transaction(function () use ($lead) {
            $before = DB::table('crm_leads')->where('id', $lead->id)->lockForUpdate()->first();
            $set = ['owner_id' => user()->id, 'handoff_to_id' => user()->id, 'handoff_status' => 'accepted',
                'next_action' => 'Book discovery' . ($before->preferred_contact ? ' (' . Options::label('preferred_contact', $before->preferred_contact) . ')' : ''),
                'next_action_date' => $before->preferred_meeting_date && $before->preferred_meeting_date >= now()->toDateString()
                    ? $before->preferred_meeting_date : now(company()->timezone)->addWeekday()->toDateString(),
                'updated_by' => user()->id, 'updated_at' => now()];
            DB::table('crm_leads')->where('id', $lead->id)->update($set);
            Audit::changes('lead', (int) $lead->id, $before, $set, self::WATCHED, 'Hand-off accepted');

            if ($before->sdr_id && (int) $before->sdr_id !== (int) user()->id) {
                Notices::send([(int) $before->sdr_id], 'lead_accepted', 'Accepted: ' . $before->number,
                    $before->company_name . ' - accepted by ' . user()->name . '.', route('crm.leads.show', $lead->id));
            }
        });
    }

    /** The sales person rejects it: back to the SDR as "Returned to research", with the reason. */
    public static function reject(object $lead, string $reason): void
    {
        self::move($lead, 'returned', ['return_reason' => $reason]);
        DB::table('crm_leads')->where('id', $lead->id)->update(['owner_id' => $lead->sdr_id ?: $lead->owner_id]);
    }

    /** Overdue follow-up (stale after N days), and hand-offs past their SLA. */
    public static function flags(object $lead): array
    {
        $today = now(company()->timezone)->toDateString();
        $stale = CrmSettings::int('followup_stale_days', 3);
        $flags = [];

        if (in_array($lead->status, self::OPEN, true) && $lead->next_action_date && $lead->next_action_date < $today) {
            $days = Carbon::parse($lead->next_action_date)->diffInDays(Carbon::parse($today));
            $flags[] = $days >= $stale ? ['stale', 'Stale: follow-up ' . $days . ' days overdue'] : ['overdue', 'Follow-up overdue'];
        }

        if ($lead->handoff_status === 'pending' && $lead->handoff_due_at && $lead->handoff_due_at < now()) {
            $flags[] = ['sla', 'Hand-off not answered in time'];
        }

        if (in_array($lead->status, self::OPEN, true) && $lead->expected_decision_date && $lead->expected_decision_date < $today) {
            $flags[] = ['decision', 'Expected decision date has passed'];
        }

        if ($lead->duplicate_flag) {
            $flags[] = ['duplicate', 'Possible duplicate: ' . $lead->duplicate_note];
        }

        return $flags;
    }
}
