<?php

namespace AppModules\CrmOpportunities\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Questionnaire;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Opportunities (ARO-CRM-SRS-001 5.1-5.3): the form's rules, saving (number, audit, requirement answers), the stages with
 * their gates, the technical review, and making an opportunity from a converted lead or an awarded tender.
 *
 * Gates (5.2): a stage change is blocked only for the essential evidence; softer gaps are listed as warnings and the
 * owner is told (a bell notice) so they get closed. AC-5.10: Propose needs a feasible technical review and a decision maker.
 */
class Opportunities
{
    /** stage => [label, colour, default probability] */
    public const STAGES = [
        'discover' => ['Discover', '#0ba5ec', 20],
        'solve' => ['Solve', '#6172f3', 40],
        'propose' => ['Propose', '#7a5af8', 60],
        'negotiate' => ['Negotiate', '#f79009', 80],
        'closed_won' => ['Closed Won', '#039855', 100],
        'closed_lost' => ['Closed Lost', '#667085', 0],
    ];

    public const OPEN = ['discover', 'solve', 'propose', 'negotiate'];

    public const WATCHED = ['stage', 'owner_id', 'followup_owner_id', 'reviewer_id', 'estimated_value', 'currency', 'probability', 'expected_close_date',
        'expected_start_date', 'client_id', 'decision_maker_id', 'service_line', 'loss_reason'];

    public const OUTCOMES = ['feasible' => 'Feasible', 'conditional' => 'Feasible with conditions', 'not_feasible' => 'Not feasible'];

    public static function query()
    {
        return DB::table('crm_opportunities as o')
            ->leftJoin('users as ow', 'ow.id', '=', 'o.owner_id')
            ->leftJoin('client_details as cd', 'cd.user_id', '=', 'o.client_id')
            ->where('o.company_id', company()->id)->whereNull('o.deleted_at')
            ->select('o.*', 'ow.name as owner_name', 'cd.company_name as client_name', 'cd.client_code');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('o.id', $id)->first();
    }

    public static function label(?string $stage): string
    {
        return self::STAGES[$stage][0] ?? (string) $stage;
    }

    public static function lineLabel(?string $line): ?string
    {
        return $line === 'multiple' ? 'Multiple' : Options::label('service_line', $line);
    }

    /** The default probability of a stage (CRM settings stage.<stage>, SRS 5.2). */
    public static function probability(string $stage): int
    {
        return in_array($stage, ['closed_won', 'closed_lost'], true) ? self::STAGES[$stage][2]
            : (int) CrmSettings::get('stage.' . $stage, self::STAGES[$stage][2] ?? 0);
    }

    public static function expected(object $o): float
    {
        return round((float) $o->estimated_value * (int) $o->probability / 100, 2);
    }

    /** The technical reviewer for a service line (CRM setting review.<line>), if one is set. */
    public static function defaultReviewer(?string $line): ?int
    {
        $id = (int) CrmSettings::get('review.' . $line, 0);

        return $id ?: null;
    }

    /** Where a stage may go next: the next stage, one back, Closed Lost from any open stage; Closed Won from Propose / Negotiate. */
    public static function next(object $o): array
    {
        return match ($o->stage) {
            'discover' => ['solve', 'closed_lost'],
            'solve' => ['propose', 'discover', 'closed_lost'],
            'propose' => ['negotiate', 'closed_won', 'solve', 'closed_lost'],
            'negotiate' => ['closed_won', 'propose', 'closed_lost'],
            'closed_lost' => OppAccess::isManager() ? ['discover'] : [],
            default => [],
        };
    }

    // ------------------------------------------------------------------ form

    /** @return array{0: array, 1: array<string, string>} clean values, errors */
    public static function validate(array $in, ?object $current = null): array
    {
        $e = [];
        $stage = $current->stage ?? 'discover';
        $money = fn ($v) => ($v = str_replace(',', '', trim((string) $v))) === '' ? null : (is_numeric($v) ? round((float) $v, 2) : false);
        $date = function ($v) {
            try {
                return $v ? Carbon::parse($v)->toDateString() : null;
            } catch (\Throwable $x) {
                return false;
            }
        };

        $v = [
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 255),
            'description' => trim((string) ($in['description'] ?? '')) ?: null,
            'location' => mb_substr(trim((string) ($in['location'] ?? '')), 0, 191) ?: null,
            'client_id' => (int) ($in['client_id'] ?? 0) ?: null,
            'contact_id' => (int) ($in['contact_id'] ?? 0) ?: null,
            'decision_maker_id' => (int) ($in['decision_maker_id'] ?? 0) ?: null,
            'other_contact_ids' => implode(',', array_filter(array_map('intval', (array) ($in['other_contact_ids'] ?? [])))) ?: null,
            'service_line' => (string) ($in['service_line'] ?? '') ?: null,
            'opp_type' => (string) ($in['opp_type'] ?? 'new_business'),
            'procurement_type' => (string) ($in['procurement_type'] ?? '') ?: null,
            'parent_id' => (int) ($in['parent_id'] ?? 0) ?: null,
            'owner_id' => (int) ($in['owner_id'] ?? 0) ?: null,
            'followup_owner_id' => (int) ($in['followup_owner_id'] ?? 0) ?: null,
            'reviewer_id' => (int) ($in['reviewer_id'] ?? 0) ?: null,
            'estimated_value' => $money($in['estimated_value'] ?? ''),
            'currency' => strtoupper((string) ($in['currency'] ?? 'INR')),
            'exchange_rate' => $money($in['exchange_rate'] ?? ''),
            'budget_status' => (string) ($in['budget_status'] ?? '') ?: null,
            'probability' => ($in['probability'] ?? '') === '' ? self::probability($stage) : (int) $in['probability'],
            'expected_close_date' => $date($in['expected_close_date'] ?? null),
            'expected_start_date' => $date($in['expected_start_date'] ?? null),
            'next_step' => mb_substr(trim((string) ($in['next_step'] ?? '')), 0, 191) ?: null,
            'next_step_date' => $date($in['next_step_date'] ?? null),
            'competitor' => mb_substr(trim((string) ($in['competitor'] ?? '')), 0, 191) ?: null,
        ];
        $v['followup_owner_id'] ??= $v['owner_id'];

        if ($v['name'] === '') {
            $e['name'] = 'Give the opportunity a name, e.g. IRONLINE - Bus Duct Supports BDS-9.';
        }

        if (!$v['client_id'] || !DB::table('client_details')->where('company_id', company()->id)->where('user_id', $v['client_id'])->exists()) {
            $e['client_id'] = 'Choose the account.';
        }

        foreach (['contact_id', 'decision_maker_id'] as $f) {
            if ($v[$f] && !DB::table('client_contacts')->where('id', $v[$f])->where('user_id', (int) $v['client_id'])->exists()) {
                $e[$f] = 'Choose a contact of this account.';
            }
        }

        if (!$v['service_line'] || (!Options::valid('service_line', $v['service_line']) && $v['service_line'] !== 'multiple')) {
            $e['service_line'] = 'Choose the service line.';
        }

        if (!Options::valid('opportunity_type', $v['opp_type'])) {
            $e['opp_type'] = 'Choose the opportunity type.';
        }

        if (in_array($v['opp_type'], ['expansion', 'change_order'], true) && !$v['parent_id']) {
            $e['parent_id'] = 'An expansion or change order links to its parent opportunity.';
        }

        if ($v['parent_id'] && ($v['parent_id'] === (int) ($current->id ?? 0)
            || !DB::table('crm_opportunities')->where('company_id', company()->id)->where('id', $v['parent_id'])->whereNull('deleted_at')->exists())) {
            $e['parent_id'] = 'Choose another opportunity as the parent.';
        }

        if (!$v['owner_id']) {
            $e['owner_id'] = 'Choose the owner.';
        }

        if ($v['estimated_value'] === false || $v['estimated_value'] === null || $v['estimated_value'] <= 0) {
            $e['estimated_value'] = 'Enter the estimated value (total contract value).';
        }

        if (!Options::valid('currency', $v['currency'])) {
            $e['currency'] = 'Choose the currency.';
        }

        if ($v['currency'] !== 'INR' && (!$v['exchange_rate'] || $v['exchange_rate'] <= 0)) {
            $e['exchange_rate'] = 'Enter the exchange rate to INR (used for the INR figures and approvals).';
        }

        if ($v['currency'] === 'INR') {
            $v['exchange_rate'] = null;
        }

        $default = self::probability($stage);

        if (!in_array($stage, ['closed_won', 'closed_lost'], true) && abs($v['probability'] - $default) > 20) {
            $e['probability'] = 'Probability can move at most 20 points from the stage default (' . $default . '%).';
        }

        if ($v['expected_close_date'] === false || !$v['expected_close_date']) {
            $e['expected_close_date'] = 'Enter the expected close date.';
        }

        if ($v['expected_start_date'] === false) {
            $e['expected_start_date'] = 'Enter a valid date.';
        }

        if (in_array($stage, self::OPEN, true) && (!$v['next_step'] || !$v['next_step_date'])) {
            $e['next_step'] = 'An open opportunity needs its next step and date.';
        }

        if ($v['next_step_date'] === false) {
            $e['next_step_date'] = 'Enter a valid date.';
        }

        if ($stage !== 'discover' && !$v['reviewer_id']) {
            $e['reviewer_id'] = 'From Solve on, the technical reviewer is needed.';
        }

        if ($v['budget_status'] && !Options::valid('budget_status', $v['budget_status'])) {
            $e['budget_status'] = 'Choose the budget status.';
        }

        return [$v, $e];
    }

    public static function save(?object $current, array $v, ?array $answers = null): int
    {
        return DB::transaction(function () use ($current, $v, $answers) {
            if ($current) {
                $set = array_merge($v, ['updated_by' => user()->id, 'updated_at' => now()]);
                DB::table('crm_opportunities')->where('id', $current->id)->update($set);
                Audit::changes('opportunity', (int) $current->id, $current, $set, self::WATCHED);
                $id = (int) $current->id;
            } else {
                $id = (int) DB::table('crm_opportunities')->insertGetId(array_merge($v, [
                    'company_id' => company()->id, 'number' => Numbering::next('opportunity'), 'stage' => $v['stage'] ?? 'discover',
                    'created_by' => user()->id, 'updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]));
                $o = DB::table('crm_opportunities')->find($id);
                DB::table('crm_opportunity_progress')->insert(['opportunity_id' => $id, 'from_stage' => null, 'to_stage' => $o->stage,
                    'note' => 'Created', 'created_by' => user()->id, 'created_at' => now()]);
                Audit::event('opportunity', $id, 'created', $o->number);

                if ($o->client_id) {
                    Audit::event('account', (int) $o->client_id, 'opportunity_created', $o->number . ' · ' . $o->name);
                }
            }

            if ($answers !== null) {
                self::saveAnswers($id, $answers);
            }

            return $id;
        });
    }

    // ------------------------------------------------------------------ requirement answers (5.1 "copied from the lead, editable")

    public static function lines(object $o): array
    {
        if ($o->service_line === 'multiple') {
            $lead = $o->lead_id ? DB::table('crm_leads')->where('id', $o->lead_id)->first(['service_line', 'service_lines']) : null;
            $lines = array_merge(DB::table('crm_opportunity_answers')->where('opportunity_id', $o->id)->pluck('line')->all(), $lead ? Questionnaire::linesOf($lead) : []);

            return array_values(array_intersect(array_keys(Questionnaire::all()), $lines));
        }

        return $o->service_line && Questionnaire::for($o->service_line) ? [$o->service_line] : [];
    }

    public static function answers(int $id): array
    {
        $out = [];

        foreach (DB::table('crm_opportunity_answers')->where('opportunity_id', $id)->get() as $a) {
            $decoded = json_decode((string) $a->value, true);
            $out[$a->line][$a->question] = is_array($decoded) ? $decoded : $a->value;
        }

        return $out;
    }

    /** The questionnaire's "gate" questions (needed before Discover is left) still unanswered. @return string[] their labels */
    public static function missingGateAnswers(object $o): array
    {
        $answers = self::answers((int) $o->id);
        $missing = [];

        foreach (self::lines($o) as $line) {
            foreach (Questionnaire::for($line) as $key => [$label, $type, $options, $gate]) {
                $a = $answers[$line][$key] ?? null;

                if ($gate && ($a === null || $a === '' || $a === [])) {
                    $missing[] = $label;
                }
            }

            // our connection design needs the loads (SRS 3.3)
            if ($line === 'tekla' && ($answers[$line]['connection_design'] ?? null) === 'Yes' && empty($answers[$line]['design_loads'])) {
                $missing[] = 'Design loads available';
            }
        }

        return $missing;
    }

    public static function saveAnswers(int $id, array $answers): void
    {
        DB::table('crm_opportunity_answers')->where('opportunity_id', $id)->whereIn('line', array_keys($answers) ?: ['-'])->delete();
        $rows = [];

        foreach ($answers as $line => $values) {
            foreach ($values as $key => $value) {
                $rows[] = ['opportunity_id' => $id, 'line' => $line, 'question' => $key,
                    'value' => is_array($value) ? json_encode(array_values($value)) : (string) $value, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        if ($rows) {
            DB::table('crm_opportunity_answers')->insert($rows);
        }
    }

    // ------------------------------------------------------------------ stages and gates

    /** Essential evidence missing for a move (blocks it). @return array<string, string> field => message */
    public static function moveProblems(object $o, string $to, array $in): array
    {
        $e = [];

        if (!in_array($to, self::next($o), true)) {
            return ['to' => 'The opportunity cannot move from ' . self::label($o->stage) . ' to ' . self::label($to) . '.'];
        }

        $back = array_search($to, array_keys(self::STAGES), true) < array_search($o->stage, array_keys(self::STAGES), true) && $to !== 'closed_lost' && $to !== 'closed_won';

        if ($back) {
            if (trim((string) ($in['note'] ?? '')) === '') {
                $e['note'] = 'Say why it goes back a stage.';
            }

            return $e;
        }

        switch ($to) {
            case 'solve':   // Discover exit: problem, scope, timeline and buying process understood
                foreach (['description' => 'the description of the requirement', 'estimated_value' => 'the estimated value', 'expected_close_date' => 'the expected close date'] as $f => $what) {
                    if (empty($o->$f)) {
                        $e['to'] = 'Before Solve, add ' . $what . ' (Edit).';
                    }
                }

                if ($missing = self::missingGateAnswers($o)) {
                    $e['to'] = trim(($e['to'] ?? '') . ' Answer the requirement questions needed before Solve (Requirements tab): ' . implode(', ', array_slice($missing, 0, 4))
                        . (count($missing) > 4 ? ' and ' . (count($missing) - 4) . ' more' : '') . '.');
                }

                $reviewer = (int) ($in['reviewer_id'] ?? $o->reviewer_id);

                if (!$reviewer || !DB::table('users')->where('id', $reviewer)->where('status', 'active')->exists()) {
                    $e['reviewer_id'] = 'Choose the technical reviewer for the Solve review.';
                }
                break;
            case 'propose':   // AC-5.10
                $review = self::review((int) $o->id);

                if (!$review || $review->status !== 'done' || !in_array($review->outcome, ['feasible', 'conditional'], true)) {
                    $e['to'] = 'Propose needs a feasible technical review (the reviewer records it on the Technical review tab).';
                }

                if (!$o->decision_maker_id) {
                    $e['to'] = ($e['to'] ?? '') . ($e ? ' ' : '') . 'Name the client\'s decision maker (Edit).';
                }
                break;
            case 'negotiate':   // Propose exit: the client holds an approved, version-controlled offer
                $q = Quotes::latestFor((int) $o->id);

                if (!$q || !in_array($q->status, ['approved', 'sent', 'accepted'], true)) {
                    $e['to'] = 'Negotiate needs the latest quote approved (and normally sent).';
                }

                if (!$o->next_step_date) {
                    $e['to'] = ($e['to'] ?? '') . ' Set the next follow-up date.';
                }
                break;
            case 'closed_won':   // formal award or documented commitment
                $evidence = trim((string) ($in['award_reference'] ?? ''));
                $file = DB::table('crm_files')->where('subject_type', 'opportunity')->where('subject_id', $o->id)->where('category', 'po_award')->whereNull('deleted_at')->exists();

                if ($evidence === '' && !$file) {
                    $e['award_reference'] = 'Give the PO / award reference, or upload the PO / award document first.';
                }

                try {
                    if (empty($in['expected_start_date'])) {
                        throw new \Exception();
                    }
                    Carbon::parse($in['expected_start_date']);
                } catch (\Throwable $x) {
                    $e['expected_start_date'] = 'Enter the expected project start date.';
                }

                if (!(int) ($in['handoff_owner_id'] ?? 0)) {
                    $e['handoff_owner_id'] = 'Choose who takes the hand-off to delivery.';
                }

                $value = str_replace(',', '', (string) ($in['final_value'] ?? ''));

                if (!is_numeric($value) || (float) $value <= 0) {
                    $e['final_value'] = 'Enter the final contract value.';
                }
                break;
            case 'closed_lost':
                if (!Options::valid('opportunity_loss_reason', (string) ($in['loss_reason'] ?? ''))) {
                    $e['loss_reason'] = 'Choose the loss reason.';
                }

                if (($in['loss_reason'] ?? '') === 'lost_to_competitor' && trim((string) ($in['competitor'] ?? '')) === '') {
                    $e['competitor'] = 'Name the competitor it was lost to.';
                }

                if (!empty($in['reengage_date'])) {
                    try {
                        Carbon::parse($in['reengage_date']);
                    } catch (\Throwable $x) {
                        $e['reengage_date'] = 'Enter a valid date.';
                    }
                }
                break;
        }

        return $e;
    }

    /** Softer gaps for the stage being left (warnings: they do not block the move). */
    public static function gaps(object $o, ?string $stage = null): array
    {
        $stage ??= $o->stage;
        $gaps = [];
        $files = DB::table('crm_files')->where('subject_type', 'opportunity')->where('subject_id', $o->id)->whereNull('deleted_at')->pluck('category')->all();

        if ($stage === 'discover') {
            if (!$o->location) {
                $gaps[] = 'Location / site not recorded';
            }
            if (!$o->competitor) {
                $gaps[] = 'Competitor / incumbent not recorded';
            }
            if (!in_array('requirement', $files, true)) {
                $gaps[] = 'No requirement document (RFP, BOQ, drawings) uploaded';
            }
            if (!$o->contact_id) {
                $gaps[] = 'No primary contact';
            }
            if (!$o->decision_maker_id) {
                $gaps[] = 'No decision maker yet';
            }
        }

        if ($stage === 'solve' && ($r = self::review((int) $o->id)) && $r->status === 'done') {
            if (!$r->assumptions) {
                $gaps[] = 'Assumptions not written down';
            }
            if (!$r->risks) {
                $gaps[] = 'Risks not written down';
            }
            if (!$r->input_data) {
                $gaps[] = 'Input data received not recorded';
            }
        }

        if ($stage === 'propose' && ($q = Quotes::latestFor((int) $o->id))) {
            if (!$q->sent_at) {
                $gaps[] = 'The quote is not marked as sent';
            }
            if (!$q->validity_date) {
                $gaps[] = 'The quote has no validity date';
            }
        }

        return $gaps;
    }

    public static function move(object $o, string $to, array $in): string
    {
        return DB::transaction(function () use ($o, $to, $in) {
            $o = DB::table('crm_opportunities')->where('id', $o->id)->lockForUpdate()->first();
            $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 500) ?: null;
            $gaps = in_array($to, ['closed_lost'], true) ? [] : self::gaps($o);
            $set = ['stage' => $to, 'probability' => self::probability($to), 'updated_by' => user()->id, 'updated_at' => now()];
            $message = 'Moved to ' . self::label($to) . '.';

            switch ($to) {
                case 'solve':
                    $set['reviewer_id'] = (int) ($in['reviewer_id'] ?? $o->reviewer_id);
                    break;
                case 'closed_won':
                    $set['award_reference'] = mb_substr(trim((string) ($in['award_reference'] ?? '')), 0, 191) ?: $o->award_reference;
                    $set['expected_start_date'] = Carbon::parse($in['expected_start_date'])->toDateString();
                    $set['handoff_owner_id'] = (int) $in['handoff_owner_id'];
                    $set['estimated_value'] = round((float) str_replace(',', '', (string) $in['final_value']), 2);
                    $set['closed_at'] = now();
                    $set['pending_po'] = 1;
                    $set['next_step'] = null;
                    $set['next_step_date'] = null;
                    $message = \Illuminate\Support\Facades\Route::has('crm.pos.create') ? 'Closed Won. Record the PO next (it makes the project and its handoff).'
                        : 'Closed Won. The purchase order and project hand-off follow when Purchase Orders is switched on.';
                    break;
                case 'closed_lost':
                    $set['loss_reason'] = (string) $in['loss_reason'];
                    $set['competitor'] = mb_substr(trim((string) ($in['competitor'] ?? '')), 0, 191) ?: $o->competitor;
                    $set['loss_note'] = $note;
                    $set['reengage_date'] = !empty($in['reengage_date']) ? Carbon::parse($in['reengage_date'])->toDateString() : null;
                    $set['closed_at'] = now();
                    $set['next_step'] = $set['reengage_date'] ? 'Re-engage' : null;
                    $set['next_step_date'] = $set['reengage_date'];
                    break;
                case 'discover':
                    if ($o->stage === 'closed_lost') {   // reopened
                        $set += ['loss_reason' => null, 'loss_note' => null, 'closed_at' => null];
                    }
                    break;
            }

            DB::table('crm_opportunities')->where('id', $o->id)->update($set);
            DB::table('crm_opportunity_progress')->insert(['opportunity_id' => $o->id, 'from_stage' => $o->stage, 'to_stage' => $to,
                'note' => mb_substr(trim(($note ?? '') . ($gaps ? ' [gaps: ' . implode('; ', $gaps) . ']' : '')), 0, 500) ?: null,
                'created_by' => user()->id, 'created_at' => now()]);
            Audit::changes('opportunity', (int) $o->id, $o, $set, self::WATCHED, $note);
            $url = route('crm.opportunities.show', $o->id);

            // Solve: the technical review task goes to the reviewer (SRS 5.17)
            if ($to === 'solve') {
                $last = self::review((int) $o->id);

                if (!$last || $last->status === 'done' && $last->outcome === 'not_feasible' || (int) $last->reviewer_id !== (int) $set['reviewer_id'] && $last->status === 'pending') {
                    if ($last && $last->status === 'pending') {
                        DB::table('crm_technical_reviews')->where('id', $last->id)->delete();
                    }

                    DB::table('crm_technical_reviews')->insert(['company_id' => company()->id, 'opportunity_id' => $o->id, 'reviewer_id' => $set['reviewer_id'],
                        'status' => 'pending', 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
                }

                Notices::send([$set['reviewer_id']], 'opp_review_request', 'Technical review: ' . $o->number, $o->name . ' - scope, effort, risks; Feasible or not.', $url . '?tab=review');
                $message .= ' The technical review is with ' . DB::table('users')->where('id', $set['reviewer_id'])->value('name') . '.';
            }

            // softer gaps: the owner is told, so they get closed (a warning, not a block)
            if ($gaps) {
                Notices::send(array_unique(array_filter([(int) $o->owner_id, (int) $o->followup_owner_id])), 'opp_gaps',
                    'Gaps to close: ' . $o->number, implode('; ', $gaps), $url . '?tab=gates');
                $message .= ' Gaps to close: ' . implode('; ', $gaps) . '.';
            }

            if (in_array($to, ['closed_won', 'closed_lost'], true) && $o->client_id) {
                Audit::event('account', (int) $o->client_id, 'opportunity_' . ($to === 'closed_won' ? 'won' : 'lost'), $o->number . ' · ' . $o->name);
            }

            if ($to === 'closed_won') {
                self::customerWon((int) $o->client_id, (string) $o->number);
            }

            // the tender it came from closes too
            if ($to === 'closed_won' && $o->tender_id) {
                DB::table('crm_tenders')->where('id', $o->tender_id)->update(['pending_opportunity' => 0]);
            }

            return $message;
        });
    }

    /** The first won opportunity makes a prospect an active customer, a dormant one is back (SRS 4.6, AC-4.06). */
    protected static function customerWon(int $clientId, string $number): void
    {
        $cd = $clientId && \Illuminate\Support\Facades\Schema::hasColumn('client_details', 'lifecycle_status') ? DB::table('client_details')->where('user_id', $clientId)->first() : null;

        if (!$cd || !in_array($cd->lifecycle_status, [null, '', 'prospect', 'dormant'], true)) {
            return;
        }

        $up = ['lifecycle_status' => $cd->lifecycle_status === 'dormant' ? 'reactivated' : 'active'];

        if (\Illuminate\Support\Facades\Schema::hasColumn('client_details', 'customer_since') && !$cd->customer_since) {
            $up['customer_since'] = now()->toDateString();
        }

        DB::table('client_details')->where('user_id', $clientId)->update($up);
        Audit::event('account', $clientId, 'lifecycle', 'Automatic: ' . ucfirst($up['lifecycle_status']) . ' (won ' . $number . ')');
    }

    public static function progress(int $id): \Illuminate\Support\Collection
    {
        return DB::table('crm_opportunity_progress as p')->leftJoin('users as u', 'u.id', '=', 'p.created_by')
            ->where('p.opportunity_id', $id)->orderByDesc('p.id')->get(['p.*', 'u.name as by_name']);
    }

    // ------------------------------------------------------------------ technical review (5.3)

    public static function review(int $id): ?object
    {
        return DB::table('crm_technical_reviews as r')->leftJoin('users as u', 'u.id', '=', 'r.reviewer_id')
            ->where('r.opportunity_id', $id)->orderByDesc('r.id')->first(['r.*', 'u.name as reviewer_name']);
    }

    /** @return array{0: array, 1: array<string, string>} */
    public static function validateReview(array $in): array
    {
        $e = [];
        $text = fn ($k, $max = 4000) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max) ?: null;
        $v = ['outcome' => (string) ($in['outcome'] ?? ''), 'scope' => $text('scope'), 'input_data' => $text('input_data'), 'accuracy' => $text('accuracy', 255),
            'software' => $text('software', 191), 'line_notes' => $text('line_notes'), 'capacity' => $text('capacity', 500),
            'outsourcing' => !empty($in['outsourcing']) ? 1 : 0, 'outsourcing_note' => $text('outsourcing_note', 500), 'risks' => $text('risks'),
            'assumptions' => $text('assumptions'), 'conditions' => $text('conditions'),
            'man_hours' => is_numeric($in['man_hours'] ?? null) ? round((float) $in['man_hours'], 1) : null];

        if (!isset(self::OUTCOMES[$v['outcome']])) {
            $e['outcome'] = 'Choose Feasible, Feasible with conditions or Not feasible.';
        }

        if (!$v['scope']) {
            $e['scope'] = 'Describe the scope and deliverables reviewed.';
        }

        if ($v['outcome'] !== 'not_feasible' && (!$v['man_hours'] || $v['man_hours'] <= 0)) {
            $e['man_hours'] = 'Estimate the man-hours.';
        }

        if ($v['outcome'] === 'conditional' && !$v['conditions']) {
            $e['conditions'] = 'List the conditions.';
        }

        if ($v['outcome'] === 'not_feasible' && !$v['risks']) {
            $e['risks'] = 'Say why it is not feasible.';
        }

        if ($v['outsourcing'] && !$v['outsourcing_note']) {
            $e['outsourcing_note'] = 'Say what would be outsourced.';
        }

        return [$v, $e];
    }

    public static function saveReview(object $o, array $v): void
    {
        DB::transaction(function () use ($o, $v) {
            $r = self::review((int) $o->id);
            $set = array_merge($v, ['status' => 'done', 'reviewed_at' => now(), 'reviewer_id' => $r && $r->status === 'pending' ? $r->reviewer_id : user()->id, 'updated_at' => now()]);

            if ($r && $r->status === 'pending') {
                DB::table('crm_technical_reviews')->where('id', $r->id)->update($set);
            } else {
                DB::table('crm_technical_reviews')->insert(array_merge($set, ['company_id' => company()->id, 'opportunity_id' => $o->id, 'created_by' => user()->id, 'created_at' => now()]));
            }

            Audit::event('opportunity', (int) $o->id, 'technical_review', self::OUTCOMES[$v['outcome']] . ($v['man_hours'] ? ' · ' . $v['man_hours'] . ' man-hours' : ''));
            Notices::send(array_unique(array_filter([(int) $o->owner_id, (int) $o->followup_owner_id])), 'opp_review_done',
                'Technical review ' . strtolower(self::OUTCOMES[$v['outcome']]) . ': ' . $o->number, $o->name, route('crm.opportunities.show', $o->id) . '?tab=review');
        });
    }

    // ------------------------------------------------------------------ made from a converted lead / an awarded tender

    /** The opportunity of a converted lead (SRS 3.10): account, contact, line, value, answers copied. @return int its id */
    public static function fromLead(int $leadId): int
    {
        $lead = DB::table('crm_leads')->where('company_id', company()->id)->where('id', $leadId)->first();

        if (!$lead || $lead->status !== 'converted') {
            throw new \InvalidArgumentException('Only a converted lead makes an opportunity.');
        }

        if ($existing = DB::table('crm_opportunities')->where('company_id', company()->id)->where('lead_id', $leadId)->whereNull('deleted_at')->value('id')) {
            DB::table('crm_leads')->where('id', $leadId)->update(['pending_opportunity' => 0]);

            return (int) $existing;
        }

        $dm = $lead->client_id ? DB::table('client_contacts')->where('user_id', $lead->client_id)->whereRaw("FIND_IN_SET('economic_buyer_decision_maker', contact_roles)")->orderByDesc('id')->value('id') : null;
        $line = $lead->service_line ?: null;
        $tz = company()->timezone;

        $id = self::save(null, [
            'name' => mb_substr($lead->company_name . ' - ' . (self::lineLabel($line) ?: 'requirement'), 0, 255),
            'description' => $lead->trigger ?: $lead->description,
            'location' => trim(implode(', ', array_filter([$lead->city, $lead->state]))) ?: null,
            'client_id' => $lead->client_id, 'contact_id' => $lead->contact_id, 'decision_maker_id' => $dm,
            'service_line' => $line, 'opp_type' => $lead->procurement_type === 'tender' ? 'tender' : ($lead->client_id && DB::table('projects')->where('client_id', $lead->client_id)->exists() ? 'repeat' : 'new_business'),
            'procurement_type' => $lead->procurement_type, 'lead_id' => $lead->id,
            'owner_id' => $lead->owner_id ?: user()->id, 'followup_owner_id' => $lead->owner_id ?: user()->id,
            'reviewer_id' => self::defaultReviewer($line),
            'estimated_value' => $lead->estimated_value, 'currency' => $lead->currency ?: 'INR', 'budget_status' => $lead->budget_status,
            'probability' => self::probability('discover'),
            'expected_close_date' => $lead->expected_decision_date ?: now($tz)->addDays(60)->toDateString(),
            'next_step' => 'Discovery: confirm scope, timeline and buying process', 'next_step_date' => now($tz)->addDays(3)->toDateString(),
            'competitor' => $lead->competitor,
        ]);

        // the requirement answers come along (editable on the opportunity)
        $answers = Questionnaire::answers($leadId);

        if ($answers) {
            self::saveAnswers($id, $answers);
        }

        // its planned meetings go on with the opportunity (the held ones stay in the lead's history)
        DB::table('crm_meetings')->where('company_id', company()->id)->where('subject_type', 'lead')->where('subject_id', $leadId)->where('status', 'planned')
            ->update(['subject_type' => 'opportunity', 'subject_id' => $id, 'client_id' => $lead->client_id, 'updated_at' => now()]);

        // the lead's documents show on the opportunity too
        foreach (DB::table('crm_files')->where('subject_type', 'lead')->where('subject_id', $leadId)->whereNull('deleted_at')->get() as $f) {
            DB::table('crm_files')->insert(array_merge((array) $f, ['id' => null, 'subject_type' => 'opportunity', 'subject_id' => $id]));
        }

        DB::table('crm_leads')->where('id', $leadId)->update(['pending_opportunity' => 0]);
        Audit::event('lead', $leadId, 'opportunity_created', DB::table('crm_opportunities')->where('id', $id)->value('number'));

        return $id;
    }

    /** An awarded tender: its opportunity at Closed Won (an open one linked to it is moved; else one is made). @return int its id */
    public static function fromTender(int $tenderId): int
    {
        $t = DB::table('crm_tenders')->where('company_id', company()->id)->where('id', $tenderId)->first();

        if (!$t || $t->status !== 'awarded') {
            throw new \InvalidArgumentException('Only an awarded tender makes a won opportunity.');
        }

        $value = (float) ($t->award_value ?: $t->estimated_value);
        $existing = DB::table('crm_opportunities')->where('company_id', company()->id)->where('tender_id', $tenderId)->whereNull('deleted_at')->first()
            ?: ($t->lead_id ? DB::table('crm_opportunities')->where('company_id', company()->id)->where('lead_id', $t->lead_id)->whereNull('tender_id')
                ->whereIn('stage', self::OPEN)->whereNull('deleted_at')->orderByDesc('id')->first() : null);

        if ($existing && $existing->stage === 'closed_won') {
            DB::table('crm_tenders')->where('id', $tenderId)->update(['pending_opportunity' => 0]);

            return (int) $existing->id;
        }

        $won = ['stage' => 'closed_won', 'tender_id' => $tenderId, 'probability' => 100, 'award_reference' => $t->award_reference ?: 'Tender ' . $t->number . ' awarded',
            'estimated_value' => $value ?: null, 'closed_at' => now(), 'pending_po' => 1, 'next_step' => null, 'next_step_date' => null,
            'handoff_owner_id' => $t->bid_owner_id, 'updated_by' => user()->id, 'updated_at' => now()];

        if ($existing) {
            DB::table('crm_opportunities')->where('id', $existing->id)->update($won);
            DB::table('crm_opportunity_progress')->insert(['opportunity_id' => $existing->id, 'from_stage' => $existing->stage, 'to_stage' => 'closed_won',
                'note' => 'Tender ' . $t->number . ' awarded', 'created_by' => user()->id, 'created_at' => now()]);
            Audit::changes('opportunity', (int) $existing->id, $existing, $won, self::WATCHED, 'Tender awarded');
            $id = (int) $existing->id;
        } else {
            $id = self::save(null, array_merge([
                'name' => mb_substr($t->title, 0, 255), 'description' => $t->description, 'client_id' => $t->client_id,
                'service_line' => $t->service_line, 'opp_type' => 'tender', 'procurement_type' => 'tender', 'lead_id' => $t->lead_id, 'tender_id' => $t->id,
                'owner_id' => $t->bid_owner_id, 'followup_owner_id' => $t->bid_owner_id, 'currency' => $t->currency ?: 'INR',
                'expected_close_date' => now()->toDateString(),
            ], $won));
            DB::table('crm_opportunity_progress')->where('opportunity_id', $id)->update(['note' => 'Created from awarded tender ' . $t->number]);

            if ($t->lead_id) {
                $answers = Questionnaire::answers((int) $t->lead_id);

                if ($answers) {
                    self::saveAnswers($id, $answers);
                }
            }
        }

        self::customerWon((int) DB::table('crm_opportunities')->where('id', $id)->value('client_id'), (string) DB::table('crm_opportunities')->where('id', $id)->value('number'));
        DB::table('crm_tenders')->where('id', $tenderId)->update(['pending_opportunity' => 0]);
        Audit::event('tender', $tenderId, 'opportunity_created', DB::table('crm_opportunities')->where('id', $id)->value('number'));

        return $id;
    }

    /** A tender not awarded / cancelled / disqualified: its open opportunity closes as Lost (no gate: the tender holds the reason). */
    public static function tenderLost(int $tenderId, string $status, ?string $competitor): void
    {
        $o = DB::table('crm_opportunities')->where('company_id', company()->id)->where('tender_id', $tenderId)->whereIn('stage', self::OPEN)->whereNull('deleted_at')->first();

        if (!$o) {
            return;
        }

        $reason = match ($status) {
            'cancelled' => 'client_cancelled',
            'disqualified' => 'disqualified',
            default => $competitor ? 'lost_to_competitor' : 'no_decision',
        };
        $number = DB::table('crm_tenders')->where('id', $tenderId)->value('number');
        $set = ['stage' => 'closed_lost', 'probability' => 0, 'loss_reason' => $reason, 'competitor' => $competitor ?: $o->competitor,
            'loss_note' => 'Tender ' . $number . ' ' . str_replace('_', ' ', $status), 'closed_at' => now(), 'next_step' => null, 'next_step_date' => null,
            'updated_by' => user()->id, 'updated_at' => now()];
        DB::table('crm_opportunities')->where('id', $o->id)->update($set);
        DB::table('crm_opportunity_progress')->insert(['opportunity_id' => $o->id, 'from_stage' => $o->stage, 'to_stage' => 'closed_lost',
            'note' => $set['loss_note'], 'created_by' => user()->id, 'created_at' => now()]);
        Audit::changes('opportunity', (int) $o->id, $o, $set, self::WATCHED, $set['loss_note']);
    }

    /** An amount of this opportunity in INR (by its entered exchange rate). */
    public static function inr(object $o, ?float $amount = null): float
    {
        $amount ??= (float) $o->estimated_value;

        return $o->currency === 'INR' || !$o->currency ? $amount : round($amount * (float) ($o->exchange_rate ?: 0), 2);
    }
}
