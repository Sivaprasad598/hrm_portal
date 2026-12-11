<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Services\Approvals;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tenders (ARO-CRM-SRS-001 3.9): the form's rules, saving (number, audit), the status moves with what each needs, and
 * the deadline bands. Go/No-Go Review asks management (CRM setting approval.tender_go.roles, the CEO by default) and
 * Documents in Preparation waits for that approval (AC-3.07).
 */
class Tenders
{
    /** status => [label, colour, allowed next] - Cancelled and On Hold are added for every open status */
    public const STATUSES = [
        'identified' => ['Identified', '#98a2b3', ['go_no_go']],
        'go_no_go' => ['Go/No-Go Review', '#f79009', ['documents']],
        'documents' => ['Documents in Preparation', '#0ba5ec', ['submitted']],
        'submitted' => ['Submitted', '#7a5af8', ['under_evaluation', 'clarification', 'qualified', 'disqualified']],
        'under_evaluation' => ['Under Evaluation', '#6172f3', ['clarification', 'qualified', 'disqualified']],
        'clarification' => ['Clarification Requested', '#ee46bc', ['under_evaluation', 'qualified', 'disqualified']],
        'qualified' => ['Qualified', '#12b76a', ['financial_bid', 'awarded', 'not_awarded']],
        'financial_bid' => ['Financial Bid', '#16b364', ['awarded', 'not_awarded']],
        'disqualified' => ['Technically Disqualified', '#f04438', []],
        'awarded' => ['Awarded', '#039855', []],
        'not_awarded' => ['Not Awarded', '#667085', []],
        'cancelled' => ['Cancelled', '#475467', []],
        'on_hold' => ['On Hold', '#98a2b3', []],
    ];

    public const OPEN = ['identified', 'go_no_go', 'documents', 'submitted', 'under_evaluation', 'clarification', 'qualified', 'financial_bid', 'on_hold'];

    /** Before submission: the deadline still matters (bands, alerts). */
    public const PRE_SUBMISSION = ['identified', 'go_no_go', 'documents'];

    public const TYPES = ['government' => 'Government', 'private' => 'Private'];

    public const WATCHED = ['status', 'bid_owner_id', 'deadline_at', 'submitted_at', 'estimated_value', 'currency', 'emd_amount', 'client_id', 'award_value'];

    public static function query()
    {
        return DB::table('crm_tenders as t')
            ->leftJoin('users as o', 'o.id', '=', 't.bid_owner_id')
            ->leftJoin('client_details as cd', 'cd.user_id', '=', 't.client_id')
            ->where('t.company_id', company()->id)->whereNull('t.deleted_at')
            ->select('t.*', 'o.name as owner_name', 'cd.company_name as client_name', 'cd.client_code');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('t.id', $id)->first();
    }

    /** Where a status may go: its own moves, plus Cancelled / On Hold from any open status; On Hold back to where it was. */
    public static function next(object $t): array
    {
        if ($t->status === 'on_hold') {
            return array_values(array_filter([$t->hold_from ?: 'identified', 'cancelled']));
        }

        $moves = self::STATUSES[$t->status][2] ?? [];

        return in_array($t->status, self::OPEN, true) ? array_merge($moves, ['on_hold', 'cancelled']) : [];
    }

    /** @return array{0: string, 1: ?int} band (overdue / le3 / d4_5 / gt5 / done) and whole days to the deadline */
    public static function band(object $t): array
    {
        if (!in_array($t->status, self::PRE_SUBMISSION, true) && !($t->status === 'on_hold' && in_array($t->hold_from, self::PRE_SUBMISSION, true))) {
            return ['done', null];
        }

        $deadline = Carbon::parse($t->deadline_at);
        $days = (int) floor(now()->diffInMinutes($deadline, false) / 1440);

        if ($deadline->isPast()) {
            return ['overdue', $days];
        }

        return [$days <= 3 ? 'le3' : ($days <= 5 ? 'd4_5' : 'gt5'), $days];
    }

    public const BANDS = ['overdue' => ['Overdue', '#d92d20'], 'le3' => ['3 days or less', '#f04438'], 'd4_5' => ['4-5 days', '#f79009'],
        'gt5' => ['More than 5 days', '#12b76a'], 'done' => ['Submitted / closed', '#98a2b3']];

    /** @return array{0: array, 1: array<string, string>} */
    public static function validate(array $in, ?object $current = null): array
    {
        $e = [];
        $tz = company()->timezone;
        $s = fn ($k, $len = 191) => ($t = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($t, 0, $len);
        $num = function ($k) use ($in, &$e) {
            $raw = trim(str_replace([',', '₹'], '', (string) ($in[$k] ?? '')));

            if ($raw === '') {
                return null;
            }

            if (!is_numeric($raw) || (float) $raw < 0) {
                $e[$k] = 'A number, 0 or more.';

                return null;
            }

            return round((float) $raw, 2);
        };
        $when = function ($k, bool $withTime = false) use ($in, $tz, &$e) {
            $raw = trim((string) ($in[$k] ?? ''));

            if ($raw === '') {
                return null;
            }

            try {
                $d = Carbon::parse($raw, $tz);

                return $withTime ? $d->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : $d->toDateString();
            } catch (\Throwable $x) {
                $e[$k] = 'Not a valid date.';

                return null;
            }
        };

        $v = [
            'title' => $s('title', 255), 'type' => array_key_exists($in['type'] ?? '', self::TYPES) ? $in['type'] : 'government',
            'client_id' => (int) ($in['client_id'] ?? 0) ?: null, 'authority' => $s('authority'), 'reference_no' => $s('reference_no', 120),
            'portal_url' => $s('portal_url', 500),
            'service_line' => ($in['service_line'] ?? '') !== '' && Options::valid('service_line', $in['service_line']) ? $in['service_line'] : null,
            'lead_id' => (int) ($in['lead_id'] ?? 0) ?: null,
            'publication_date' => $when('publication_date'), 'prebid_at' => $when('prebid_at', true), 'prebid_link' => $s('prebid_link', 500),
            'deadline_at' => $when('deadline_at', true),
            'tech_opening_at' => $when('tech_opening_at', true), 'fin_opening_at' => $when('fin_opening_at', true),
            'bid_validity_until' => $when('bid_validity_until'),
            'estimated_value' => $num('estimated_value'), 'currency' => Options::valid('currency', $in['currency'] ?? '') ? $in['currency'] : CrmSettings::get('default_currency', 'INR'),
            'tender_fee' => $num('tender_fee'), 'emd_amount' => $num('emd_amount'), 'emd_exempt' => !empty($in['emd_exempt']) ? 1 : 0,
            'emd_exempt_details' => $s('emd_exempt_details', 255),
            'bid_owner_id' => (int) ($in['bid_owner_id'] ?? 0) ?: null,
            'checklist' => implode(',', array_values(array_intersect((array) ($in['checklist'] ?? []), array_keys(Options::pairs('tender_document'))))) ?: null,
            'next_action' => $s('next_action'), 'next_action_date' => $when('next_action_date'),
            'description' => $s('description', 4000),
        ];

        if (!$v['title']) {
            $e['title'] = 'Give the tender title.';
        }

        if (!$v['deadline_at']) {
            $e['deadline_at'] = $e['deadline_at'] ?? 'The submission deadline is required.';
        }

        if (!$v['bid_owner_id']) {
            $e['bid_owner_id'] = 'Choose the bid owner.';
        } elseif (!DB::table('users')->where('id', $v['bid_owner_id'])->where('company_id', company()->id)->where('status', 'active')->exists()) {
            $e['bid_owner_id'] = 'The bid owner must be an active user.';
        }

        if ($v['client_id'] && !DB::table('client_details')->where('company_id', company()->id)->where('user_id', $v['client_id'])->exists()) {
            $e['client_id'] = 'Choose an account from the list.';
        }

        if (!$v['client_id'] && !$v['authority']) {
            $e['authority'] = 'Give the tendering authority, or choose the department / client account.';
        }

        if ($v['portal_url'] && !filter_var($v['portal_url'], FILTER_VALIDATE_URL)) {
            $e['portal_url'] = 'Paste the full link (https://...).';
        }

        if ($v['prebid_link'] && !filter_var($v['prebid_link'], FILTER_VALIDATE_URL)) {
            $e['prebid_link'] = 'Paste the full link (https://...).';
        }

        if ($v['emd_exempt'] && !$v['emd_exempt_details']) {
            $e['emd_exempt_details'] = 'Say why the EMD is exempt (MSME, startup ...).';
        }

        if ($v['next_action_date'] && !$v['next_action']) {
            $e['next_action'] = 'Say what the pending action is.';
        }

        if ($v['lead_id'] && !DB::table('crm_leads')->where('company_id', company()->id)->where('id', $v['lead_id'])->whereNull('deleted_at')->exists()) {
            $v['lead_id'] = null;
        }

        // a new tender: the deadline is still ahead (an existing one may keep a passed deadline)
        if (!$current && $v['deadline_at'] && Carbon::parse($v['deadline_at'])->isPast()) {
            $e['deadline_at'] = 'The submission deadline has already passed.';
        }

        return [$v, $e];
    }

    /** Duplicates: the same reference number, or the same title for the same authority / account. */
    public static function duplicate(array $v, ?int $exceptId = null): ?object
    {
        $q = DB::table('crm_tenders')->where('company_id', company()->id)->whereNull('deleted_at')->when($exceptId, fn ($w) => $w->where('id', '!=', $exceptId));

        if ($v['reference_no'] && ($d = (clone $q)->whereRaw('LOWER(reference_no) = ?', [mb_strtolower($v['reference_no'])])->first(['id', 'number', 'title']))) {
            return $d;
        }

        return (clone $q)->whereRaw('LOWER(title) = ?', [mb_strtolower((string) $v['title'])])
            ->where(fn ($w) => $w->when($v['client_id'], fn ($x) => $x->where('client_id', $v['client_id']), fn ($x) => $x->whereRaw('LOWER(authority) = ?', [mb_strtolower((string) $v['authority'])])))
            ->first(['id', 'number', 'title']);
    }

    public static function save(?object $current, array $v): int
    {
        $id = self::write($current, $v);
        BidWork::syncPrebid($id);   // the pre-bid meeting in the calendar, with its reminder

        return $id;
    }

    protected static function write(?object $current, array $v): int
    {
        return DB::transaction(function () use ($current, $v) {
            if ($current) {
                DB::table('crm_tenders')->where('id', $current->id)->update($v + ['updated_by' => user()->id, 'updated_at' => now()]);
                Audit::changes('tender', (int) $current->id, $current, $v, self::WATCHED);

                return (int) $current->id;
            }

            $v['number'] = Numbering::next('tender');
            $v['status'] = 'identified';
            $id = (int) DB::table('crm_tenders')->insertGetId($v + ['company_id' => company()->id, 'created_by' => user()->id, 'updated_by' => user()->id,
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('crm_tender_progress')->insert(['tender_id' => $id, 'from_status' => null, 'to_status' => 'identified', 'note' => 'Registered',
                'created_by' => user()->id, 'created_at' => now()]);
            Audit::event('tender', $id, 'created', $v['number']);

            if ($v['bid_owner_id'] && (int) $v['bid_owner_id'] !== (int) user()->id) {
                Notices::send([(int) $v['bid_owner_id']], 'tender_assigned', 'Tender for you: ' . $v['number'], $v['title'], route('crm.tenders.show', $id));
            }

            return $id;
        });
    }

    public static function approvalState(int $id): string
    {
        return Approvals::state('tender_go', 'tender', $id);
    }

    /** What a move needs (field => message; empty = it can go). */
    public static function moveProblems(object $t, string $to, array $in): array
    {
        if (!in_array($to, self::next($t), true)) {
            return ['status' => 'A tender that is ' . (self::STATUSES[$t->status][0] ?? $t->status) . ' cannot move to ' . (self::STATUSES[$to][0] ?? $to) . '.'];
        }

        $e = [];

        switch ($to) {
            case 'go_no_go':
                if (!self::approvers()) {
                    $e['status'] = 'No Go/No-Go approver is set (CRM Settings -> Approvals).';
                }
                break;

            case 'documents':
                $state = self::approvalState((int) $t->id);

                if ($state !== 'approved') {
                    $e['status'] = $state === 'rejected'
                        ? 'Management rejected the Go/No-Go. Ask again from Go/No-Go Review, or cancel the tender.'
                        : 'Documents in Preparation needs management approval of the Go/No-Go first.';
                }
                break;

            case 'submitted':
                try {
                    $at = !empty($in['submitted_at']) ? Carbon::parse($in['submitted_at'], company()->timezone) : null;
                } catch (\Throwable $x) {
                    $at = null;
                }

                if (!$at) {
                    $e['submitted_at'] = 'Give the actual submission date.';
                } elseif ($at->isFuture()) {
                    $e['submitted_at'] = 'The submission date cannot be in the future.';
                }

                // every checklist document in the bid, or a note on what is missing and why
                $missing = self::missingDocuments($t);

                if ($missing && CrmSettings::get('tender.require_checklist', '1') === '1' && trim((string) ($in['missing_docs_note'] ?? '')) === '') {
                    $e['missing_docs_note'] = 'Not ticked on the checklist: ' . implode(', ', $missing) . '. Tick them, or say why they are not in the bid.';
                }
                break;

            case 'not_awarded':
                if (!Options::valid('tender_loss_reason', $in['loss_reason'] ?? null)) {
                    $e['loss_reason'] = 'Choose why it was not awarded.';
                }

                if (trim((string) ($in['competitor'] ?? '')) === '') {
                    $e['competitor'] = 'Name the competitor it went to (or "Not known").';
                }
                break;

            case 'cancelled':
                if (!Options::valid('tender_cancel_reason', $in['cancel_reason'] ?? null)) {
                    $e['cancel_reason'] = 'Choose why it is cancelled.';
                }
                break;

            case 'disqualified':
                if (trim((string) ($in['close_note'] ?? '')) === '') {
                    $e['close_note'] = 'Note why it was disqualified.';
                }
                break;

            case 'awarded':
                if (($in['award_value'] ?? '') !== '' && (!is_numeric(str_replace(',', '', (string) $in['award_value'])) || (float) str_replace(',', '', (string) $in['award_value']) < 0)) {
                    $e['award_value'] = 'A number, 0 or more.';
                }
                break;
        }

        return $e;
    }

    /** Make the move (after moveProblems). Returns a message for the person. */
    public static function move(object $t, string $to, array $in): string
    {
        return DB::transaction(function () use ($t, $to, $in) {
            $set = ['status' => $to, 'updated_by' => user()->id, 'updated_at' => now()];
            $note = trim((string) ($in['note'] ?? '')) ?: null;
            $message = 'Moved to ' . self::STATUSES[$to][0] . '.';

            if ($to === 'on_hold') {
                $set['hold_from'] = $t->status;
            } elseif ($t->status === 'on_hold') {
                $set['hold_from'] = null;
            }

            switch ($to) {
                case 'submitted':
                    $set['submitted_at'] = Carbon::parse($in['submitted_at'], company()->timezone)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
                    $note = mb_substr(trim((string) ($in['missing_docs_note'] ?? '')), 0, 500);
                    $set['missing_docs_note'] = self::missingDocuments($t) && $note !== '' ? $note : null;
                    break;
                case 'not_awarded':
                    $set['loss_reason'] = $in['loss_reason'];
                    $set['competitor'] = mb_substr(trim((string) $in['competitor']), 0, 191);
                    $set['close_note'] = $note;
                    break;
                case 'cancelled':
                    $set['loss_reason'] = $in['cancel_reason'];
                    $set['close_note'] = $note;
                    break;
                case 'disqualified':
                    $set['close_note'] = mb_substr(trim((string) $in['close_note']), 0, 500);
                    break;
                case 'awarded':
                    $set['award_reference'] = mb_substr(trim((string) ($in['award_reference'] ?? '')), 0, 120) ?: null;
                    $set['award_value'] = ($in['award_value'] ?? '') !== '' ? round((float) str_replace(',', '', (string) $in['award_value']), 2) : null;
                    // phase 4 makes the opportunity at Closed Won; until then the award waits for it
                    $set['pending_opportunity'] = 1;
                    $message = 'Awarded. The opportunity and project hand-off follow when Opportunities and Purchase Orders are switched on.';
                    break;
            }

            DB::table('crm_tenders')->where('id', $t->id)->update($set);
            DB::table('crm_tender_progress')->insert(['tender_id' => $t->id, 'from_status' => $t->status, 'to_status' => $to,
                'note' => mb_substr((string) ($note ?? ($set['close_note'] ?? '')), 0, 500) ?: null, 'created_by' => user()->id, 'created_at' => now()]);
            Audit::changes('tender', (int) $t->id, $t, $set, self::WATCHED, $note);

            // leaving Go/No-Go Review (cancelled, put on hold): its open request is withdrawn, so it leaves the approvers' lists
            if ($t->status === 'go_no_go' && $to !== 'documents') {
                DB::table('crm_approvals')->where('company_id', company()->id)->where('kind', 'tender_go')->where('subject_type', 'tender')
                    ->where('subject_id', $t->id)->whereIn('status', ['pending', 'waiting'])->update(['status' => 'cancelled', 'updated_at' => now()]);
            }

            // Go/No-Go: management approval is asked at once (Save & Request Management Approval)
            if ($to === 'go_no_go') {
                Approvals::request('tender_go', 'tender', (int) $t->id, self::approvers(), 'Go/No-Go: ' . mb_substr($t->title, 0, 200));
                $approvers = [];

                foreach (self::approvers() as $role) {
                    $approvers = array_merge($approvers, Notices::roleHolders($role, (int) company()->id));
                }

                Notices::send($approvers, 'tender_go_request', 'Go/No-Go approval: ' . $t->number, $t->title . ' - deadline ' . Carbon::parse($t->deadline_at)->timezone(company()->timezone)->format('d M Y, H:i'),
                    route('crm.tenders.show', $t->id));
                $message = 'Sent to management for Go/No-Go approval.';
            }

            // the result is out: a held EMD / bid security is due back
            if (in_array($to, ['awarded', 'not_awarded', 'disqualified', 'cancelled'], true)) {
                BidWork::setRefundDue($t);
            }

            // phase 4: an awarded tender's opportunity goes to Closed Won (made if there is none); a lost / cancelled one closes it as Lost
            if (class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class) && \Illuminate\Support\Facades\Schema::hasTable('crm_opportunities')) {
                if ($to === 'awarded') {
                    \AppModules\CrmOpportunities\Services\Opportunities::fromTender((int) $t->id);
                    $message = \Illuminate\Support\Facades\Route::has('crm.pos.create') ? 'Awarded. Its opportunity is Closed Won; record the PO / award letter next (Sales → Purchase Orders).'
                        : 'Awarded. Its opportunity is Closed Won; the purchase order and project hand-off follow when Purchase Orders is switched on.';
                } elseif (in_array($to, ['not_awarded', 'cancelled', 'disqualified'], true)) {
                    \AppModules\CrmOpportunities\Services\Opportunities::tenderLost((int) $t->id, $to, $set['competitor'] ?? null);
                }
            }

            // a lead that was this tender: it follows the outcome on its timeline
            if ($t->lead_id && in_array($to, ['awarded', 'not_awarded', 'cancelled'], true)) {
                Audit::event('lead', (int) $t->lead_id, 'tender_' . $to, $t->number . ' ' . self::STATUSES[$to][0]);
            }

            return $message;
        });
    }

    /** Checklist documents not ticked (labels). */
    public static function missingDocuments(object $t): array
    {
        $ticked = array_filter(explode(',', (string) DB::table('crm_tenders')->where('id', $t->id)->value('checklist')));

        return array_values(array_diff_key(Options::pairs('tender_document'), array_flip($ticked)));
    }

    /** The roles that approve a Go/No-Go (CRM Settings -> Approvals; the CEO by default, D13). */
    public static function approvers(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) CrmSettings::get('approval.tender_go.roles', 'ceo')))));
    }

    public static function progress(int $id): \Illuminate\Support\Collection
    {
        return DB::table('crm_tender_progress as p')->leftJoin('users as u', 'u.id', '=', 'p.created_by')
            ->where('p.tender_id', $id)->orderByDesc('p.id')->get(['p.*', 'u.name as by_name']);
    }

    /** Figures for the register's header (SRS 6.3 Tenders): totals, deadline bands, government vs private, award rate. */
    public static function summary($scoped): array
    {
        $all = (clone $scoped)->get(['t.id', 't.status', 't.hold_from', 't.type', 't.deadline_at']);
        $bands = ['overdue' => 0, 'le3' => 0, 'd4_5' => 0, 'gt5' => 0];

        foreach ($all as $t) {
            [$band] = self::band($t);

            if (isset($bands[$band])) {
                $bands[$band]++;
            }
        }

        $decided = $all->whereIn('status', ['awarded', 'not_awarded', 'disqualified'])->count();

        return [
            'total' => $all->count(), 'active' => $all->whereIn('status', self::OPEN)->count(),
            'submitted' => $all->whereIn('status', ['submitted', 'under_evaluation', 'clarification', 'qualified', 'financial_bid'])->count(),
            'awaiting' => $all->where('status', 'go_no_go')->count(),
            'government' => $all->where('type', 'government')->count(), 'private' => $all->where('type', 'private')->count(),
            'awarded' => $all->where('status', 'awarded')->count(),
            'award_rate' => $decided ? (int) round($all->where('status', 'awarded')->count() / $decided * 100) : null,
            'bands' => $bands,
        ];
    }
}
