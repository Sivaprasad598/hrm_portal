<?php

namespace AppModules\CrmOpportunities\Services;

use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Approvals;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\Crm\Support\TaxCodes;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Quotes (ARO-CRM-SRS-001 5.4, AC-5.11 / AC-5.12): versions QT-26-0042-v1, -v2 ... (a revision is a new version with its
 * reason; earlier versions are read-only), the money (lines, discount, value, GST split as the invoice does it, LUT exports
 * at 0%), cost and margin before tax, and the approval matrix (CRM Settings -> Approvals): a discount above the limit,
 * a margin below the floor, a value above the limit or contract terms other than our standard needs level 1; above the level-2 value level 2 as well.
 * Within all limits the quote is approved on submit. Approved quotes are locked; only approved quotes can be sent.
 */
class Quotes
{
    /** status => [label, colour] */
    public const STATUSES = [
        'draft' => ['Draft', '#667085'],
        'pending_approval' => ['Pending approval', '#f79009'],
        'approved' => ['Approved', '#039855'],
        'rejected' => ['Rejected', '#d92d20'],
        'sent' => ['Sent', '#6172f3'],
        'revised' => ['Revised', '#98a2b3'],
        'accepted' => ['Accepted', '#027a48'],
        'declined' => ['Declined', '#b42318'],
        'expired' => ['Expired', '#98a2b3'],
    ];

    public const EDITABLE = ['draft', 'rejected'];

    public const REVISABLE = ['approved', 'sent', 'rejected', 'declined', 'expired'];



    public static function label(?string $status): string
    {
        return self::STATUSES[$status][0] ?? (string) $status;
    }

    /** The roles that approve quotes (level 1, level 2). */
    public static function approverRoles(): array
    {
        return array_values(array_filter([(string) CrmSettings::get('approval.quote.level1', ''), (string) CrmSettings::get('approval.quote.level2', '')]));
    }

    public static function query()
    {
        return DB::table('crm_quotes as q')
            ->join('crm_opportunities as o', 'o.id', '=', 'q.opportunity_id')
            ->leftJoin('client_details as cd', 'cd.user_id', '=', 'o.client_id')
            ->leftJoin('users as pb', 'pb.id', '=', 'q.prepared_by')
            ->where('q.company_id', company()->id)->whereNull('q.deleted_at')->whereNull('o.deleted_at')
            ->select('q.*', 'o.number as opp_number', 'o.name as opp_name', 'o.client_id', 'o.owner_id', 'o.followup_owner_id', 'o.reviewer_id',
                'o.created_by as opp_created_by', 'o.stage', 'cd.company_name as client_name', 'pb.name as prepared_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('q.id', $id)->first();
    }

    public static function latestFor(int $opportunityId): ?object
    {
        return DB::table('crm_quotes')->where('opportunity_id', $opportunityId)->whereNull('deleted_at')->where('is_latest', 1)->orderByDesc('id')->first();
    }

    public static function forOpportunity(int $opportunityId): \Illuminate\Support\Collection
    {
        return DB::table('crm_quotes as q')->leftJoin('users as pb', 'pb.id', '=', 'q.prepared_by')
            ->where('q.opportunity_id', $opportunityId)->whereNull('q.deleted_at')
            ->orderByDesc('q.is_latest')->orderBy('q.base_number')->orderByDesc('q.version')->get(['q.*', 'pb.name as prepared_name']);
    }

    public static function lines(int $quoteId): \Illuminate\Support\Collection
    {
        return DB::table('crm_quote_lines')->where('quote_id', $quoteId)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** The opportunity of a quote, as the access rules want it. */
    public static function opportunity(object $q): ?object
    {
        return Opportunities::find((int) $q->opportunity_id);
    }

    public static function canEdit(object $q, ?object $o = null): bool
    {
        $o ??= self::opportunity($q);

        return $o && in_array($q->status, self::EDITABLE, true) && (int) $q->is_latest === 1 && OppAccess::canEdit($o);
    }

    // ------------------------------------------------------------------ the money

    /**
     * Lines, discount, value, GST and margin worked out from the form.
     * Worked example (SRS 5.4): lines 150000, discount 10000, 18% intra-state -> value 140000, CGST 12600 + SGST 12600, total 165200.
     */
    public static function compute(array $in, object $o): array
    {
        $lines = [];
        $sac = TaxCodes::sac($o->service_line ?? null);

        foreach (array_values((array) ($in['lines'] ?? [])) as $i => $row) {
            $service = mb_substr(trim((string) ($row['service'] ?? '')), 0, 191);

            if ($service === '') {
                continue;
            }

            $qty = round(max(0, (float) str_replace(',', '', (string) ($row['qty'] ?? 0))), 3);
            $rate = round(max(0, (float) str_replace(',', '', (string) ($row['rate'] ?? 0))), 2);
            $lines[] = ['sort_order' => $i + 1, 'service' => $service, 'description' => trim((string) ($row['description'] ?? '')) ?: null,
                'sac' => mb_substr(trim((string) ($row['sac'] ?? '')), 0, 20) ?: $sac,
                'unit' => Options::valid('unit', (string) ($row['unit'] ?? '')) ? (string) $row['unit'] : null,
                'qty' => $qty, 'rate' => $rate, 'amount' => round($qty * $rate, 2)];
        }

        $sub = round(array_sum(array_column($lines, 'amount')), 2);
        $discountAmount = round(max(0, (float) str_replace(',', '', (string) ($in['discount_amount'] ?? 0))), 2);
        $discountPct = round(max(0, (float) ($in['discount_pct'] ?? 0)), 2);

        if ($discountAmount > 0) {   // an amount given wins; the % follows from it
            $discountPct = $sub > 0 ? round($discountAmount / $sub * 100, 2) : 0.0;
        } else {
            $discountAmount = round($sub * $discountPct / 100, 2);
        }

        $value = round($sub - $discountAmount, 2);
        $lut = !empty($in['export_lut']);
        $taxPct = $lut ? 0.0 : TaxCodes::rate($in['tax_pct'] ?? 18);
        $tax = round($value * $taxPct / 100, 2);

        // place of supply: the account's billing state; same as ours -> CGST + SGST, else IGST (as the invoice does it)
        $ours = class_exists(\AppModules\Finance\Services\GstInvoice::class) ? \AppModules\Finance\Services\GstInvoice::settings()->state_code : null;
        $account = $o->client_id ? Accounts::find((int) $o->client_id) : null;
        $pos = $account ? Accounts::stateCode($account) : null;
        $pos = $pos ?: $ours;
        $type = $lut ? 'export' : ($pos && $pos === $ours ? 'intra' : 'inter');
        $cgst = $type === 'intra' ? round($tax / 2, 2) : 0.0;
        $sgst = $type === 'intra' ? round($tax - $cgst, 2) : 0.0;
        $igst = $type === 'inter' ? $tax : 0.0;

        $costIn = ($in['cost_internal'] ?? '') === '' ? null : round(max(0, (float) str_replace(',', '', (string) $in['cost_internal'])), 2);
        $costOut = ($in['cost_outsource'] ?? '') === '' ? null : round(max(0, (float) str_replace(',', '', (string) $in['cost_outsource'])), 2);
        $cost = (float) $costIn + (float) $costOut;
        $margin = $value > 0 && $costIn !== null ? round(($value - $cost) / $value * 100, 2) : null;

        return [
            'lines' => $lines,
            'sub_total' => $sub, 'discount_pct' => $discountPct, 'discount_amount' => $discountAmount, 'value' => $value,
            'tax_pct' => $taxPct, 'export_lut' => $lut ? 1 : 0, 'lut_reference' => $lut ? (mb_substr(trim((string) ($in['lut_reference'] ?? '')), 0, 120) ?: null) : null,
            'place_of_supply' => $lut ? null : $pos, 'supply_type' => $type,
            'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'tax_amount' => $tax, 'total' => round($value + $tax, 2),
            'cost_internal' => $costIn, 'cost_outsource' => $costOut, 'margin_pct' => $margin,
            'contract_deviation' => mb_substr(trim((string) ($in['contract_deviation'] ?? '')), 0, 1000) ?: null,
        ];
    }

    /** @return array{0: array, 1: array<string, string>} the quote's values (money included), errors */
    public static function validate(array $in, object $o, ?object $current = null): array
    {
        $e = [];
        $v = self::compute($in, $o);
        $tz = company()->timezone;

        try {
            $v['validity_date'] = !empty($in['validity_date']) ? Carbon::parse($in['validity_date'])->toDateString() : null;
        } catch (\Throwable $x) {
            $v['validity_date'] = false;
        }

        $v['payment_terms'] = (string) ($in['payment_terms'] ?? '') ?: null;
        $v['delivery_terms'] = mb_substr(trim((string) ($in['delivery_terms'] ?? '')), 0, 500) ?: null;
        $v['intro'] = trim((string) ($in['intro'] ?? '')) ?: null;
        $v['notes'] = trim((string) ($in['notes'] ?? '')) ?: null;
        $v['currency'] = $o->currency ?: 'INR';
        $v['exchange_rate'] = $o->exchange_rate;

        if (!$v['lines']) {
            $e['lines'] = 'Add at least one line (service, quantity, rate).';
        }

        foreach ($v['lines'] as $i => $l) {
            if ($l['qty'] <= 0 || $l['rate'] <= 0) {
                $e['lines'] = 'Line ' . ($i + 1) . ' needs a quantity and a rate above 0.';
                break;
            }
        }

        if ($v['discount_amount'] > $v['sub_total'] && $v['sub_total'] > 0) {
            $e['discount_amount'] = 'The discount is more than the lines add up to.';
        }

        if ($v['cost_internal'] === null) {
            $e['cost_internal'] = 'Enter the estimated internal cost (it gives the margin; 0 if none).';
        }

        if ($v['export_lut'] && !$v['lut_reference']) {
            $e['lut_reference'] = 'An export under LUT needs the LUT reference.';
        }

        if ($v['validity_date'] === false || !$v['validity_date']) {
            $e['validity_date'] = 'Enter how long the quote is valid (date).';
        } elseif (!$current && $v['validity_date'] < now($tz)->toDateString()) {
            $e['validity_date'] = 'The validity date is already past.';
        }

        if (!$v['payment_terms'] || !Options::valid('payment_terms', $v['payment_terms'])) {
            $e['payment_terms'] = 'Choose the payment terms.';
        }

        return [$v, $e];
    }

    /** Why this quote needs approval (empty: it is within every limit). */
    public static function approvalReasons(object|array $q, ?object $o = null): array
    {
        $q = (object) $q;
        $reasons = [];
        $maxDiscount = CrmSettings::get('approval.quote.discount_pct', '');
        $minMargin = CrmSettings::get('approval.quote.margin_pct', '');
        $maxValue = CrmSettings::get('approval.quote.value', '');
        $inr = self::inr($q);

        if ($maxDiscount !== '' && $maxDiscount !== null && (float) $q->discount_pct > (float) $maxDiscount) {
            $reasons[] = 'Discount ' . rtrim(rtrim(number_format((float) $q->discount_pct, 2), '0'), '.') . '% is above ' . $maxDiscount . '%';
        }

        if ($minMargin !== '' && $minMargin !== null && ($q->margin_pct === null || (float) $q->margin_pct < (float) $minMargin)) {
            $reasons[] = 'Margin ' . ($q->margin_pct === null ? 'unknown' : rtrim(rtrim(number_format((float) $q->margin_pct, 2), '0'), '.') . '%') . ' is below ' . $minMargin . '%';
        }

        if ($maxValue !== '' && $maxValue !== null && $inr > (float) $maxValue) {
            $reasons[] = 'Value ₹' . \AppModules\Crm\Support\Money::num($inr) . ' is above ₹' . \AppModules\Crm\Support\Money::num((float) $maxValue);
        }

        if (!empty($q->contract_deviation)) {
            $reasons[] = 'The contract terms differ from our standard';
        }

        return $reasons;
    }

    /** The approver roles this quote goes to: level 1, and level 2 above the level-2 value. */
    public static function levels(object|array $q): array
    {
        $q = (object) $q;
        $levels = [(string) CrmSettings::get('approval.quote.level1', '')];
        $l2 = (string) CrmSettings::get('approval.quote.level2', '');
        $l2value = CrmSettings::get('approval.quote.level2_value', '');

        if ($l2 && ($l2value === '' || $l2value === null || self::inr($q) > (float) $l2value)) {
            $levels[] = $l2;
        }

        return array_values(array_unique(array_filter($levels)));
    }

    /** The value before tax in INR (by the entered exchange rate). */
    public static function inr(object $q): float
    {
        return ($q->currency ?? 'INR') === 'INR' ? (float) $q->value : round((float) $q->value * (float) ($q->exchange_rate ?: 0), 2);
    }

    // ------------------------------------------------------------------ saving, versions

    public static function save(object $o, ?object $current, array $v): int
    {
        return DB::transaction(function () use ($o, $current, $v) {
            $lines = $v['lines'];
            unset($v['lines']);
            $v['approval_reasons'] = implode('; ', self::approvalReasons($v)) ?: null;

            if ($current) {
                $set = array_merge($v, ['updated_by' => user()->id, 'updated_at' => now()]);

                if ($current->status === 'rejected') {   // edited after a rejection: a draft again, to be submitted again
                    $set['status'] = 'draft';
                }

                DB::table('crm_quotes')->where('id', $current->id)->update($set);
                Audit::changes('quote', (int) $current->id, $current, $set, ['value', 'discount_pct', 'tax_pct', 'total', 'margin_pct', 'validity_date', 'payment_terms', 'contract_deviation', 'status']);
                $id = (int) $current->id;
            } else {
                $base = Numbering::next('quote');
                $id = (int) DB::table('crm_quotes')->insertGetId(array_merge($v, [
                    'company_id' => company()->id, 'opportunity_id' => $o->id, 'base_number' => $base, 'version' => 1, 'number' => $base . '-v1',
                    'is_latest' => 1, 'prepared_by' => user()->id, 'status' => 'draft',
                    'created_by' => user()->id, 'updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]));

                // an earlier quote series on the same opportunity stops being the latest
                DB::table('crm_quotes')->where('opportunity_id', $o->id)->where('id', '!=', $id)->where('is_latest', 1)->update(['is_latest' => 0]);
                Audit::event('quote', $id, 'created', $base . '-v1');
                Audit::event('opportunity', (int) $o->id, 'quote_created', $base . '-v1 · ' . \AppModules\Crm\Support\Money::num((float) $v['total'], 2, $v['currency'] ?? null));
            }

            DB::table('crm_quote_lines')->where('quote_id', $id)->delete();

            foreach ($lines as $l) {
                DB::table('crm_quote_lines')->insert(array_merge($l, ['quote_id' => $id]));
            }

            return $id;
        });
    }

    /** AC-5.11: a revision is a new version (with its reason); the earlier one becomes Revised and read-only. @return int the new version's id */
    public static function revise(object $q, string $reason): int
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new \InvalidArgumentException('Give the reason for the revision.');
        }

        if (!in_array($q->status, self::REVISABLE, true) || (int) $q->is_latest !== 1) {
            throw new \InvalidArgumentException('Only the latest quote, once approved, sent, rejected, declined or expired, can be revised.');
        }

        return DB::transaction(function () use ($q, $reason) {
            $row = (array) DB::table('crm_quotes')->where('id', $q->id)->lockForUpdate()->first();
            $version = (int) DB::table('crm_quotes')->where('company_id', company()->id)->where('base_number', $row['base_number'])->max('version') + 1;
            $new = array_merge($row, [
                'id' => null, 'version' => $version, 'number' => $row['base_number'] . '-v' . $version, 'is_latest' => 1,
                'revision_reason' => mb_substr($reason, 0, 1000), 'prepared_by' => user()->id, 'status' => 'draft',
                'approved_by' => null, 'approved_at' => null, 'approval_comments' => null, 'sent_at' => null, 'decision_date' => null,
                'validity_date' => max((string) $row['validity_date'], now(company()->timezone)->addDays(CrmSettings::int('quote.validity_days', 30))->toDateString()),
                'created_by' => user()->id, 'updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null,
            ]);
            unset($new['id']);
            $id = (int) DB::table('crm_quotes')->insertGetId($new);

            foreach (self::lines((int) $q->id) as $l) {
                $line = (array) $l;
                unset($line['id']);
                DB::table('crm_quote_lines')->insert(array_merge($line, ['quote_id' => $id]));
            }

            DB::table('crm_quotes')->where('id', $q->id)->update(['is_latest' => 0, 'updated_at' => now(),
                'status' => in_array($q->status, ['approved', 'sent', 'rejected'], true) ? 'revised' : $q->status]);
            $open = DB::table('crm_approvals')->where('company_id', company()->id)->where('subject_type', 'quote')->where('subject_id', $q->id)->whereIn('status', ['pending', 'waiting']);
            $open->update(['status' => 'cancelled', 'updated_at' => now()]);
            Audit::event('quote', (int) $q->id, 'revised', 'v' . $version . ': ' . $reason);
            Audit::event('quote', $id, 'created', $new['number'] . ' (revision: ' . $reason . ')');
            Audit::event('opportunity', (int) $q->opportunity_id, 'quote_revised', $new['number'] . ': ' . $reason);

            return $id;
        });
    }

    // ------------------------------------------------------------------ approval, sending, the outcome

    /** Problems that stop a submit (a feasible review first, a complete quote). */
    public static function submitProblems(object $q): array
    {
        $e = [];

        if ($q->status !== 'draft' || (int) $q->is_latest !== 1) {
            $e[] = 'Only the latest draft can be submitted.';
        }

        $review = Opportunities::review((int) $q->opportunity_id);

        if (!$review || $review->status !== 'done' || !in_array($review->outcome, ['feasible', 'conditional'], true)) {
            $e[] = 'The technical review must be Feasible (or Feasible with conditions) before a quote is approved.';
        }

        if (!DB::table('crm_quote_lines')->where('quote_id', $q->id)->exists()) {
            $e[] = 'The quote has no lines.';
        }

        if ($q->cost_internal === null) {
            $e[] = 'Enter the estimated cost.';
        }

        return $e;
    }

    /** Submit: within every limit -> Approved; else to the approvers (AC-5.12). @return string a message */
    public static function submit(object $q): string
    {
        if ($problems = self::submitProblems($q)) {
            throw new \InvalidArgumentException(implode(' ', $problems));
        }

        return DB::transaction(function () use ($q) {
            $reasons = self::approvalReasons($q);
            $url = route('crm.quotes.show', $q->id);

            if (!$reasons) {
                DB::table('crm_quotes')->where('id', $q->id)->update(['status' => 'approved', 'approved_by' => user()->id, 'approved_at' => now(),
                    'approval_reasons' => null, 'approval_comments' => 'Within the approval limits', 'updated_at' => now()]);
                Audit::event('quote', (int) $q->id, 'approved', 'Within the approval limits');

                return 'Approved: within the discount, margin and value limits. It can be sent to the client.';
            }

            $levels = self::levels($q);

            if (!$levels) {
                throw new \InvalidArgumentException('Nobody is set to approve quotes yet: CRM Settings, Approvals.');
            }

            Approvals::request('quote', 'quote', (int) $q->id, $levels, implode('; ', $reasons));
            DB::table('crm_quotes')->where('id', $q->id)->update(['status' => 'pending_approval', 'approval_reasons' => implode('; ', $reasons), 'updated_at' => now()]);

            $first = $levels[0];
            Notices::send(Notices::roleHolders($first, company()->id), 'quote_approval', 'Quote approval: ' . $q->number,
                implode('; ', $reasons) . ' · ' . \AppModules\Crm\Support\Money::num((float) $q->total, 2, $q->currency) . ' ' . $q->currency, $url);

            return 'Sent for approval (' . implode(' then ', array_map(fn ($r) => self::roleName($r), $levels)) . '): ' . implode('; ', $reasons) . '.';
        });
    }

    /** The approval row this user can decide now, if any. */
    public static function pendingFor(object $q): ?object
    {
        return Approvals::latest('quote', 'quote', (int) $q->id)->first(fn ($r) => Approvals::canDecide($r));
    }

    public static function decide(object $q, bool $approve, ?string $comment): string
    {
        $row = self::pendingFor($q);

        if (!$row || $q->status !== 'pending_approval') {
            throw new \RuntimeException('This quote is not waiting for your approval.');
        }

        return DB::transaction(function () use ($q, $row, $approve, $comment) {
            $state = Approvals::decide((int) $row->id, $approve, $comment);
            $url = route('crm.quotes.show', $q->id);
            $o = DB::table('crm_opportunities')->where('id', $q->opportunity_id)->first();
            $tell = array_unique(array_filter([(int) $q->prepared_by, (int) $o->owner_id]));

            if ($state === 'approved') {
                DB::table('crm_quotes')->where('id', $q->id)->update(['status' => 'approved', 'approved_by' => user()->id, 'approved_at' => now(),
                    'approval_comments' => $comment ? mb_substr($comment, 0, 1000) : null, 'updated_at' => now()]);
                Notices::send($tell, 'quote_approved', 'Quote approved: ' . $q->number, $comment ?: 'It can be sent to the client.', $url);

                return 'Approved. ' . $q->number . ' can be sent to the client.';
            }

            if ($state === 'rejected') {
                DB::table('crm_quotes')->where('id', $q->id)->update(['status' => 'rejected', 'approval_comments' => mb_substr((string) $comment, 0, 1000), 'updated_at' => now()]);
                Notices::send($tell, 'quote_rejected', 'Quote rejected: ' . $q->number, (string) $comment, $url);

                return 'Rejected. ' . $q->number . ' goes back to ' . (DB::table('users')->where('id', $q->prepared_by)->value('name') ?: 'its preparer') . ' to change.';
            }

            // level 1 approved, the next level now decides
            $next = Approvals::latest('quote', 'quote', (int) $q->id)->firstWhere('status', 'pending');

            if ($next && $next->approver_role) {
                Notices::send(Notices::roleHolders($next->approver_role, company()->id), 'quote_approval', 'Quote approval: ' . $q->number,
                    ($q->approval_reasons ?: '') . ' · level ' . $next->level, $url);
            }

            return 'Approved at your level. It now goes to ' . ($next ? self::roleName((string) $next->approver_role) : 'the next approver') . '.';
        });
    }

    /** AC-5.12: only an approved quote is sent. */
    public static function markSent(object $q, ?string $date): void
    {
        if ($q->status !== 'approved' || (int) $q->is_latest !== 1) {
            throw new \InvalidArgumentException('Only the latest approved quote can be sent (one needing approval waits for it).');
        }

        $day = $date ? Carbon::parse($date)->toDateString() : now(company()->timezone)->toDateString();
        DB::table('crm_quotes')->where('id', $q->id)->update(['status' => 'sent', 'sent_at' => $day, 'updated_at' => now()]);
        Audit::event('quote', (int) $q->id, 'sent', $day);
        Audit::event('opportunity', (int) $q->opportunity_id, 'quote_sent', $q->number . ' on ' . $day);
    }

    public static function outcome(object $q, string $outcome, ?string $date, ?string $note): void
    {
        if (!in_array($outcome, ['accepted', 'declined'], true) || !in_array($q->status, ['sent', 'approved'], true)) {
            throw new \InvalidArgumentException('Only an approved or sent quote is accepted or declined.');
        }

        $day = $date ? Carbon::parse($date)->toDateString() : now(company()->timezone)->toDateString();
        DB::table('crm_quotes')->where('id', $q->id)->update(['status' => $outcome, 'decision_date' => $day,
            'sent_at' => $q->sent_at ?: $day, 'notes' => trim(($q->notes ? $q->notes . "\n" : '') . ($note ? ucfirst($outcome) . ': ' . $note : '')) ?: null, 'updated_at' => now()]);
        Audit::event('quote', (int) $q->id, $outcome, $note ?: $day);
        Audit::event('opportunity', (int) $q->opportunity_id, 'quote_' . $outcome, $q->number);
    }

    /** Approved / sent quotes past their validity date become Expired. @return int how many */
    public static function expire(int $companyId): int
    {
        $today = now(DB::table('companies')->where('id', $companyId)->value('timezone') ?: config('app.timezone'))->toDateString();
        $rows = DB::table('crm_quotes')->where('company_id', $companyId)->whereNull('deleted_at')->whereIn('status', ['approved', 'sent'])
            ->whereNotNull('validity_date')->where('validity_date', '<', $today)->get(['id', 'number']);

        foreach ($rows as $r) {
            DB::table('crm_quotes')->where('id', $r->id)->update(['status' => 'expired', 'updated_at' => now()]);
            DB::table('crm_audits')->insert(['company_id' => $companyId, 'subject_type' => 'quote', 'subject_id' => $r->id, 'field' => 'expired',
                'old_value' => null, 'new_value' => null, 'note' => 'Validity ended', 'user_id' => null, 'created_at' => now()]);
        }

        return $rows->count();
    }

    public static function roleName(string $role): string
    {
        return DB::table('roles')->where('name', $role)->value('display_name') ?: ucwords(str_replace('_', ' ', $role));
    }
}
