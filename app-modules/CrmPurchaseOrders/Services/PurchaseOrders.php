<?php

namespace AppModules\CrmPurchaseOrders\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmOpportunities\Services\Opportunities;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Purchase orders (SRS 5.5): the record, its payment milestones (AC-5.13: 100 %), Finance verification, and what saving
 * one does - the opportunity is Closed Won, the account Active, a Work project is made with the next number of its series
 * (AC-5.15) and the handoff checklist starts (5.7). Invoiced amounts are worked out from the issued invoices of the
 * projects the PO funds; an invoice cannot be issued on a CRM project without a Verified PO (AC-5.14).
 */
class PurchaseOrders
{
    public const VERIFICATION = ['pending' => ['Verification pending', '#b54708'], 'verified' => ['Verified', '#027a48'], 'rejected' => ['Rejected', '#b42318']];

    public const STATUSES = ['received' => ['Received', '#175cd3'], 'partially_invoiced' => ['Partially invoiced', '#b54708'],
        'fully_invoiced' => ['Fully invoiced', '#027a48'], 'closed' => ['Closed', '#475467'], 'cancelled' => ['Cancelled', '#b42318']];

    /** Stages from which a PO may be recorded (Closed Won comes with the PO when it is not there yet). */
    public const FROM_STAGES = ['propose', 'negotiate', 'closed_won'];

    public const WATCHED = ['client_po_number', 'po_date', 'received_date', 'expiry_date', 'value', 'currency', 'exchange_rate', 'payment_terms',
        'bd_member_id', 'verification', 'status', 'contact_id', 'billing_address'];

    public static function query()
    {
        return DB::table('crm_purchase_orders as p')
            ->join('crm_opportunities as o', 'o.id', '=', 'p.opportunity_id')
            ->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')
            ->leftJoin('users as bd', 'bd.id', '=', 'p.bd_member_id')
            ->where('p.company_id', company()->id)->whereNull('p.deleted_at')
            ->select('p.*', 'o.number as opp_number', 'o.name as opp_name', 'o.owner_id', 'o.followup_owner_id', 'o.service_line',
                'cd.company_name as client_name', 'cd.client_code', 'bd.name as bd_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('p.id', $id)->first();
    }

    public static function label(string $status): string
    {
        return self::STATUSES[$status][0] ?? self::VERIFICATION[$status][0] ?? $status;
    }

    public static function forOpportunity(int $opportunityId): \Illuminate\Support\Collection
    {
        return self::query()->where('p.opportunity_id', $opportunityId)->orderBy('p.id')->get();
    }

    /** The quote the PO follows: accepted, else the latest sent / approved one. */
    public static function quoteFor(int $opportunityId): ?object
    {
        $quotes = DB::table('crm_quotes')->where('opportunity_id', $opportunityId)->whereNull('deleted_at')->orderByDesc('id')->get();

        return $quotes->firstWhere('status', 'accepted') ?? $quotes->first(fn ($q) => in_array($q->status, ['sent', 'approved'], true));
    }

    public static function milestones(int $poId): \Illuminate\Support\Collection
    {
        return DB::table('crm_po_milestones')->where('po_id', $poId)->orderBy('sort_order')->orderBy('id')->get();
    }

    public static function projects(int $poId): \Illuminate\Support\Collection
    {
        return DB::table('crm_po_projects as pp')->join('projects as pr', 'pr.id', '=', 'pp.project_id')
            ->leftJoin('crm_project_details as d', 'd.project_id', '=', 'pr.id')
            ->leftJoin('users as pe', 'pe.id', '=', 'd.pe_id')
            ->where('pp.po_id', $poId)->whereNull('pr.deleted_at')->orderBy('pp.id')
            ->get(['pr.id', 'pr.project_name', 'pr.project_short_code', 'pr.status', 'pr.start_date', 'd.handoff_status', 'd.pe_id', 'pe.name as pe_name', 'd.po_id as made_from']);
    }

    /** POs funding a project. */
    public static function ofProject(int $projectId): \Illuminate\Support\Collection
    {
        return self::query()->join('crm_po_projects as pp', 'pp.po_id', '=', 'p.id')->where('pp.project_id', $projectId)->orderBy('p.po_date')->orderBy('p.id')->get();
    }

    public static function inr(object $po, ?float $amount = null): float
    {
        $amount ??= (float) $po->value;

        return $po->currency === 'INR' || !$po->currency ? $amount : round($amount * (float) ($po->exchange_rate ?: 0), 2);
    }

    // ------------------------------------------------------------------ the form

    /**
     * @return array{0: array, 1: array} [clean values, field errors]. $in['milestones'] = [[name, percent, trigger, due_date], ...]
     */
    public static function validate(array $in, object $o, ?object $current, ?UploadedFile $document): array
    {
        $e = [];
        $money = fn ($v) => ($v = str_replace(',', '', trim((string) $v))) === '' ? null : (is_numeric($v) ? round((float) $v, 2) : false);
        $date = function ($v) {
            try {
                return $v ? Carbon::parse($v)->toDateString() : null;
            } catch (\Throwable $x) {
                return false;
            }
        };

        $v = [
            'client_po_number' => mb_substr(trim((string) ($in['client_po_number'] ?? '')), 0, 120),
            'award_evidence' => !empty($in['award_evidence']) ? 1 : 0,
            'contact_id' => (int) ($in['contact_id'] ?? 0) ?: null,
            'po_date' => $date($in['po_date'] ?? null),
            'received_date' => $date($in['received_date'] ?? null),
            'expiry_date' => $date($in['expiry_date'] ?? null),
            'value' => $money($in['value'] ?? ''),
            'currency' => strtoupper((string) ($in['currency'] ?? 'INR')),
            'exchange_rate' => $money($in['exchange_rate'] ?? ''),
            'billing_address' => mb_substr(trim((string) ($in['billing_address'] ?? '')), 0, 1000) ?: null,
            'payment_terms' => (string) ($in['payment_terms'] ?? '') ?: null,
            'source' => (string) ($in['source'] ?? '') ?: null,
            'bd_member_id' => (int) ($in['bd_member_id'] ?? 0) ?: null,
            'notes' => trim((string) ($in['notes'] ?? '')) ?: null,
        ];

        if ($v['client_po_number'] === '') {
            $e['client_po_number'] = $v['award_evidence'] ? 'Give the client\'s award reference.' : 'Give the client\'s PO number.';
        } elseif (DB::table('crm_purchase_orders')->where('company_id', company()->id)->where('client_id', $o->client_id)->whereNull('deleted_at')
            ->where('client_po_number', $v['client_po_number'])->when($current, fn ($q) => $q->where('id', '!=', $current->id))->exists()) {
            $e['client_po_number'] = 'This account already has a PO with this number.';
        }

        foreach (['po_date' => 'PO date', 'received_date' => 'Received date'] as $k => $label) {
            if ($v[$k] === false || !$v[$k]) {
                $e[$k] = 'Give the ' . strtolower($label) . '.';
            }
        }

        if ($v['expiry_date'] === false) {
            $e['expiry_date'] = 'Check the date.';
        } elseif ($v['expiry_date'] && $v['po_date'] && $v['expiry_date'] < $v['po_date']) {
            $e['expiry_date'] = 'The PO cannot expire before its date.';
        }

        if ($v['po_date'] && $v['received_date'] && $v['received_date'] < $v['po_date']) {
            $e['received_date'] = 'It cannot reach us before the PO date.';
        }

        if ($v['value'] === false || !$v['value'] || $v['value'] <= 0) {
            $e['value'] = 'Give the PO value (before tax).';
        }

        if (!Options::valid('currency', $v['currency'])) {
            $e['currency'] = 'Choose the currency.';
        } elseif ($v['currency'] !== 'INR' && (!$v['exchange_rate'] || $v['exchange_rate'] <= 0)) {
            $e['exchange_rate'] = 'Give the rate to INR.';
        }

        if ($v['currency'] === 'INR') {
            $v['exchange_rate'] = null;
        }

        if ($v['payment_terms'] && !Options::valid('payment_terms', $v['payment_terms'])) {
            $e['payment_terms'] = 'Choose from the list.';
        }

        if ($v['source'] && !Options::valid('lead_source', $v['source'])) {
            $e['source'] = 'Choose from the list.';
        }

        if (!$v['bd_member_id'] || !DB::table('users')->where('company_id', company()->id)->where('id', $v['bd_member_id'])->exists()) {
            $e['bd_member_id'] = 'Choose who is credited.';
        }

        if ($v['contact_id'] && !DB::table('client_contacts')->where('id', $v['contact_id'])->where('user_id', $o->client_id)->exists()) {
            $e['contact_id'] = 'Choose a contact of this account.';
        }

        // the PO / award document: needed with a new PO (an earlier upload counts when editing)
        if ($document) {
            if ($problem = Files::problem($document, 'po_award')) {
                $e['document'] = $problem;
            }
        } elseif (!$current || !DB::table('crm_files')->where('subject_type', 'po')->where('subject_id', $current->id)->where('category', 'po_award')->whereNull('deleted_at')->exists()) {
            $e['document'] = $v['award_evidence'] ? 'Attach the award evidence (email / letter).' : 'Attach the PO document.';
        }

        // payment milestones (AC-5.13)
        $rows = [];

        foreach (array_values((array) ($in['milestones'] ?? [])) as $i => $m) {
            $name = mb_substr(trim((string) ($m['name'] ?? '')), 0, 191);
            $pct = trim((string) ($m['percent'] ?? ''));

            if ($name === '' && $pct === '') {
                continue;
            }

            $due = $date($m['due_date'] ?? null);
            $trigger = (string) ($m['trigger'] ?? '') ?: null;

            if ($name === '' || !is_numeric($pct) || (float) $pct <= 0 || (float) $pct > 100) {
                $e['milestones'] = 'Each milestone needs a name and a share between 0 and 100 %.';
            } elseif ($trigger && !Options::valid('milestone_trigger', $trigger)) {
                $e['milestones'] = 'Choose each milestone\'s trigger from the list.';
            } elseif ($trigger === 'date' && !$due) {
                $e['milestones'] = '"On a date" milestones need the date.';
            } elseif ($due === false) {
                $e['milestones'] = 'Check the milestone dates.';
            }

            $rows[] = ['name' => $name, 'percent' => round((float) $pct, 2), 'trigger' => $trigger, 'due_date' => $due ?: null];
        }

        if (!$rows) {
            $e['milestones'] = $e['milestones'] ?? 'Add the payment milestones (one row of 100 % if paid at once).';
        } elseif (!isset($e['milestones']) && abs(array_sum(array_column($rows, 'percent')) - 100) > 0.001) {
            $e['milestones'] = 'The milestones add up to ' . rtrim(rtrim(number_format(array_sum(array_column($rows, 'percent')), 2), '0'), '.') . ' %; they must total 100 % of the PO value.';
        }

        $v['milestones'] = $rows;

        // the project made with a new PO (or the project it is added to)
        if (!$current) {
            $v['project'] = [
                'mode' => ($in['project_mode'] ?? 'new') === 'existing' ? 'existing' : 'new',
                'existing_id' => (int) ($in['existing_project'] ?? 0) ?: null,
                'line' => (string) ($in['project_line'] ?? '') ?: ($o->service_line !== 'multiple' ? $o->service_line : null),
                'name' => mb_substr(trim((string) ($in['project_name'] ?? '')), 0, 191) ?: $o->name,
                'pe_id' => (int) ($in['pe_id'] ?? 0) ?: null,
                'priority' => (string) ($in['priority'] ?? 'medium'),
                'start_date' => $date($in['start_date'] ?? null),
            ];
            $p = $v['project'];

            if ($p['mode'] === 'existing') {
                if (!$p['existing_id'] || !self::linkableProjects((int) $o->client_id)->contains('id', $p['existing_id'])) {
                    $e['existing_project'] = 'Choose the account\'s project.';
                }
            } else {
                if (!$p['line'] || !Projects::prefix($p['line'])) {
                    $e['project_line'] = 'Choose the service line (it gives the project number).';
                }

                if (!$p['pe_id'] || !DB::table('users')->where('company_id', company()->id)->where('id', $p['pe_id'])->where('status', 'active')->exists()) {
                    $e['pe_id'] = 'Choose the project engineer.';
                }

                if (!Options::valid('project_priority', $p['priority'])) {
                    $e['priority'] = 'Choose the priority.';
                }

                if ($p['start_date'] === false || !$p['start_date']) {
                    $e['start_date'] = 'Give the planned start date.';
                }
            }
        }

        return [$v, $e];
    }

    /** The account's open Work projects a PO may also fund. */
    public static function linkableProjects(int $clientId): \Illuminate\Support\Collection
    {
        return DB::table('projects')->where('company_id', company()->id)->where('client_id', $clientId)->whereNull('deleted_at')
            ->whereNotIn('status', ['finished', 'canceled'])->orderByDesc('id')->get(['id', 'project_name', 'project_short_code', 'status']);
    }

    /** Save a PO. A new one closes the opportunity won, makes (or links) the project and starts its handoff. Returns [po id, message]. */
    public static function save(object $o, ?object $current, array $v, ?UploadedFile $document): array
    {
        return DB::transaction(function () use ($o, $current, $v, $document) {
            $milestones = $v['milestones'];
            $project = $v['project'] ?? null;
            unset($v['milestones'], $v['project']);
            $message = [];

            if ($current) {
                $set = array_merge($v, ['updated_by' => user()->id, 'updated_at' => now()]);

                // a changed value or currency goes back to Finance
                if ($current->verification === 'verified' && ((float) $current->value !== (float) $v['value'] || $current->currency !== $v['currency'])) {
                    $set += ['verification' => 'pending', 'verified_by' => null, 'verified_at' => null, 'verification_note' => 'Value changed; verify again.'];
                    $message[] = 'The value changed, so the PO waits for Finance again.';
                }

                DB::table('crm_purchase_orders')->where('id', $current->id)->update($set);
                Audit::changes('po', (int) $current->id, $current, $set, self::WATCHED);
                $id = (int) $current->id;
                $number = $current->number;
            } else {
                $quote = self::quoteFor((int) $o->id);
                $number = Numbering::next('po', Carbon::parse($v['received_date']));
                $id = (int) DB::table('crm_purchase_orders')->insertGetId(array_merge($v, [
                    'company_id' => company()->id, 'number' => $number, 'client_id' => $o->client_id, 'opportunity_id' => $o->id,
                    'quote_id' => $quote->id ?? null, 'verification' => 'pending', 'status' => 'received',
                    'created_by' => user()->id, 'updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]));
                Audit::event('po', $id, 'created', $number . ' · client PO ' . $v['client_po_number']);
                Audit::event('opportunity', (int) $o->id, 'po_recorded', $number);
                Audit::event('account', (int) $o->client_id, 'po_recorded', $number . ' · ' . $o->name);
            }

            DB::table('crm_po_milestones')->where('po_id', $id)->delete();

            foreach ($milestones as $i => $m) {
                DB::table('crm_po_milestones')->insert($m + ['po_id' => $id, 'sort_order' => $i + 1, 'amount' => round((float) $v['value'] * $m['percent'] / 100, 2),
                    'created_at' => now(), 'updated_at' => now()]);
            }

            if ($document) {
                Files::store('po', $id, $document, 'po_award');
            }

            if (!$current) {
                // the opportunity is won (with the PO as the award evidence) and no longer waits for a PO
                $fresh = DB::table('crm_opportunities')->find($o->id);

                if ($fresh->stage !== 'closed_won') {
                    Opportunities::move($fresh, 'closed_won', ['award_reference' => 'PO ' . $v['client_po_number'],
                        'expected_start_date' => $project['start_date'] ?? $v['po_date'], 'handoff_owner_id' => $project['pe_id'] ?? $fresh->handoff_owner_id ?? user()->id,
                        'final_value' => $v['value'], 'note' => 'PO ' . $number . ' recorded']);
                    $message[] = $fresh->number . ' is Closed Won.';
                }

                DB::table('crm_opportunities')->where('id', $o->id)->update(['pending_po' => 0, 'award_reference' => DB::raw("COALESCE(award_reference, " . DB::getPdo()->quote('PO ' . $v['client_po_number']) . ")")]);

                $po = DB::table('crm_purchase_orders')->find($id);

                if ($project['mode'] === 'existing') {
                    Projects::link($po, (int) $project['existing_id']);
                    $code = DB::table('projects')->where('id', $project['existing_id'])->value('project_short_code');
                    $message[] = 'Linked to project ' . ($code ?: '#' . $project['existing_id']) . '.';
                } else {
                    $projectId = Projects::make($po, $o, $project);
                    $message[] = 'Project ' . DB::table('projects')->where('id', $projectId)->value('project_short_code') . ' made; its handoff checklist is open.';
                }

                // Finance verifies it
                $verifiers = self::verifiers();
                Notices::send($verifiers, 'po_verify', 'PO to verify: ' . $number, ($o->client_name ?? '') . ' · ' . $v['currency'] . ' ' . \AppModules\Crm\Support\Money::num((float) $v['value'], 2, $v['currency'])
                    . ' · client PO ' . $v['client_po_number'], route('crm.pos.show', $id));
            }

            return [$id, trim(($current ? 'Saved ' : 'Recorded ') . $number . '. ' . implode(' ', $message))];
        });
    }

    // ------------------------------------------------------------------ Finance verification

    public static function verifierRoles(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) CrmSettings::get('po.verify.roles', 'cfo')))));
    }

    public static function canVerify(): bool
    {
        return (bool) array_intersect(self::verifierRoles(), user_roles() ?: []) || in_array('admin', user_roles() ?: [], true);
    }

    public static function verifiers(): array
    {
        $ids = [];

        foreach (self::verifierRoles() as $role) {
            $ids = array_merge($ids, Notices::roleHolders($role, (int) company()->id));
        }

        return array_values(array_unique($ids));
    }

    public static function verify(object $po, string $decision, ?string $note): string
    {
        $note = mb_substr(trim((string) $note), 0, 500) ?: null;

        if (!in_array($decision, ['verified', 'rejected', 'pending'], true)) {
            throw new \InvalidArgumentException('Choose Verified or Rejected.');
        }

        if ($decision === 'rejected' && !$note) {
            throw new \InvalidArgumentException('Give the reason for rejecting it.');
        }

        if ($po->status === 'cancelled') {
            throw new \InvalidArgumentException('The PO is cancelled.');
        }

        return DB::transaction(function () use ($po, $decision, $note) {
            $set = ['verification' => $decision, 'verified_by' => $decision === 'pending' ? null : user()->id, 'verified_at' => $decision === 'pending' ? null : now(),
                'verification_note' => $note, 'updated_by' => user()->id, 'updated_at' => now()];
            DB::table('crm_purchase_orders')->where('id', $po->id)->update($set);
            Audit::changes('po', (int) $po->id, $po, $set, ['verification'], $note);

            // AC-5.06 "PO verified by Finance" on the projects it funds follows the verification
            foreach (DB::table('crm_po_projects')->where('po_id', $po->id)->pluck('project_id') as $projectId) {
                Handoff::syncVerified((int) $projectId);
            }

            $people = array_filter([(int) $po->created_by, (int) $po->bd_member_id, (int) $po->owner_id]);
            Notices::send($people, 'po_verified', $po->number . ': ' . self::label($decision), $note ?: ($po->client_name ?? ''), route('crm.pos.show', $po->id));

            return $po->number . ': ' . self::label($decision) . '.';
        });
    }

    public static function cancel(object $po, ?string $reason): string
    {
        $reason = mb_substr(trim((string) $reason), 0, 500);

        if ($reason === '') {
            throw new \InvalidArgumentException('Give the reason for cancelling it.');
        }

        if (self::invoiced($po) > 0) {
            throw new \InvalidArgumentException('Invoices are already issued against it; close it instead.');
        }

        $set = ['status' => 'cancelled', 'cancel_reason' => $reason, 'updated_by' => user()->id, 'updated_at' => now()];
        DB::table('crm_purchase_orders')->where('id', $po->id)->update($set);
        Audit::changes('po', (int) $po->id, $po, $set, ['status'], $reason);

        foreach (DB::table('crm_po_projects')->where('po_id', $po->id)->pluck('project_id') as $projectId) {
            Handoff::syncVerified((int) $projectId);
        }

        return $po->number . ' cancelled.';
    }

    public static function close(object $po, bool $reopen = false): string
    {
        $status = $reopen ? self::computedStatus($po) : 'closed';
        $set = ['status' => $status, 'updated_by' => user()->id, 'updated_at' => now()];
        DB::table('crm_purchase_orders')->where('id', $po->id)->update($set);
        Audit::changes('po', (int) $po->id, $po, $set, ['status']);

        return $po->number . ($reopen ? ' reopened.' : ' closed.');
    }

    // ------------------------------------------------------------------ invoicing (from Finance's issued invoices)

    /**
     * Invoiced amount (INR, before tax) per PO. A project's issued invoices are spread over the POs that fund it, oldest PO
     * first, each up to its value; what is left stays with the newest PO. An invoice attached to a PO counts on that PO alone.
     *
     * @return array<int, float>
     */
    public static function invoicedAll(): array
    {
        $companyId = (int) company()->id;
        $pos = DB::table('crm_purchase_orders')->where('company_id', $companyId)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->orderBy('po_date')->orderBy('id')->get(['id', 'value', 'currency', 'exchange_rate'])->keyBy('id');
        $links = DB::table('crm_po_projects')->whereIn('po_id', $pos->keys()->all() ?: [0])->get(['po_id', 'project_id'])->groupBy('project_id');
        $attached = PoItems::ready();
        $invoices = DB::table('invoices')->where('company_id', $companyId)
            ->where(fn ($q) => $q->where(fn ($w) => \AppModules\Finance\Services\ProjectShares::on($w, $links->keys()->all()))->when($attached, fn ($w) => $w->orWhereIn('crm_po_id', $pos->keys()->all() ?: [0])))
            ->whereNotIn('status', ['draft', 'canceled'])->where(fn ($q) => $q->whereNull('credit_note')->orWhere('credit_note', 0))
            ->orderBy('issue_date')->orderBy('id')->get(array_merge(['id', 'project_id', 'sub_total', 'exchange_rate', 'currency_code'], $attached ? ['crm_po_id'] : []));
        $out = array_fill_keys($pos->keys()->all(), 0.0);

        [$direct, $invoices] = $invoices->partition(fn ($inv) => !empty($inv->crm_po_id) && isset($pos[$inv->crm_po_id]));

        // an invoice in the PO's own currency counts at the PO's rate, so a full bill fills the PO whatever the day's rate was
        $rate = fn ($inv, $po) => $inv->currency_code !== 'INR' && $inv->currency_code === $po->currency && (float) $po->exchange_rate > 0
            ? (float) $po->exchange_rate : ((float) $inv->exchange_rate ?: 1);
        // what an invoice bills for change orders is on top of the PO: it does not use the PO up
        $cors = \Illuminate\Support\Facades\Schema::hasColumn('invoice_items', 'cor_id') ? DB::table('invoice_items as it')->join('invoices as i', 'i.id', '=', 'it.invoice_id')->where('i.company_id', $companyId)
            ->whereNotNull('it.cor_id')->where('it.type', 'item')->groupBy('it.invoice_id', 'p')->selectRaw('it.invoice_id, COALESCE(it.project_id, i.project_id, 0) as p, sum(it.amount) as v')->get()->groupBy('invoice_id') : collect();
        foreach ($direct as $inv) {
            $inv->sub_total = (float) $inv->sub_total - (float) (isset($cors[$inv->id]) ? $cors[$inv->id]->sum('v') : 0);
            $out[$inv->crm_po_id] = round($out[$inv->crm_po_id] + (float) $inv->sub_total * $rate($inv, $pos[$inv->crm_po_id]), 2);
        }

        // one invoice can bill several projects: each project's lines go to that project's POs
        $parts = \AppModules\Finance\Services\ProjectShares::parts($invoices->pluck('id')->all());
        $invoices = $invoices->flatMap(fn ($inv) => collect($parts[$inv->id] ?? [])->filter(fn ($part, $project) => isset($links[$project]))
            ->map(fn ($part, $project) => (object) ['project_id' => $project, 'sub_total' => (float) $inv->sub_total * $part - (float) (($cors[$inv->id] ?? collect())->firstWhere('p', $project)->v ?? 0), 'exchange_rate' => $inv->exchange_rate,
                'currency_code' => $inv->currency_code])->values());

        foreach ($invoices as $inv) {
            $amount = round((float) $inv->sub_total * $rate($inv, $pos[$links[$inv->project_id]->first()->po_id]), 2);
            $ids = $links[$inv->project_id]->pluck('po_id')->sortBy(fn ($id) => array_search($id, $pos->keys()->all(), true))->values();

            foreach ($ids as $i => $poId) {
                $room = max(0, self::inr($pos[$poId]) - $out[$poId]);
                $take = $i === $ids->count() - 1 ? $amount : min($room, $amount);
                $out[$poId] = round($out[$poId] + $take, 2);
                $amount = round($amount - $take, 2);

                if ($amount <= 0) {
                    break;
                }
            }
        }

        return $out;
    }

    public static function invoiced(object $po, ?array $all = null): float
    {
        return ($all ?? self::invoicedAll())[(int) $po->id] ?? 0.0;
    }

    /** Received / partially / fully invoiced from the issued invoices (closed and cancelled are set by hand). */
    public static function computedStatus(object $po, ?array $all = null): string
    {
        $invoiced = self::invoiced($po, $all);
        $value = self::inr($po);

        return $invoiced <= 0 ? 'received' : ($invoiced + 0.5 >= $value ? 'fully_invoiced' : 'partially_invoiced');
    }

    /** Bring the stored statuses in line with the invoices (the register and the daily alerts call this). */
    public static function syncStatuses(): void
    {
        $rows = DB::table('crm_purchase_orders')->where('company_id', company()->id)->whereNull('deleted_at')
            ->whereIn('status', ['received', 'partially_invoiced', 'fully_invoiced'])->get();

        $all = self::invoicedAll();

        foreach ($rows as $po) {
            $status = self::computedStatus($po, $all);

            if ($status !== $po->status) {
                DB::table('crm_purchase_orders')->where('id', $po->id)->update(['status' => $status, 'updated_at' => now()]);
                Audit::changes('po', (int) $po->id, $po, ['status' => $status], ['status'], 'From the issued invoices');
            }
        }
    }

    /** Each milestone with what of it is invoiced (milestones fill in order). */
    public static function milestonesWithInvoiced(object $po): \Illuminate\Support\Collection
    {
        $left = self::invoiced($po) / max(0.0001, $po->currency === 'INR' || !$po->currency ? 1 : (float) ($po->exchange_rate ?: 1));

        // a milestone named on an invoice is billed by that invoice; the rest of the money fills the others in order
        $named = DB::table('invoices')->whereNotIn('status', ['draft', 'canceled'])->whereIn('crm_milestone_id', self::milestones((int) $po->id)->pluck('id')->all() ?: [0])
            ->where('details', 'not like', '%"title":"Proforma Invoice"%')->pluck('invoice_number', 'crm_milestone_id');
        $left -= self::milestones((int) $po->id)->whereIn('id', $named->keys())->sum(fn ($m) => (float) $m->amount);

        return self::milestones((int) $po->id)->map(function ($m) use (&$left, $named) {
            $m->invoice_number = $named[$m->id] ?? null;
            if ($m->invoice_number) {
                $m->invoiced = (float) $m->amount;
            } else {
                $m->invoiced = round(min((float) $m->amount, max(0, $left)), 2);
                $left -= (float) $m->amount;
            }
            $m->state = $m->invoiced <= 0 ? 'open' : ($m->invoiced + 0.5 >= (float) $m->amount ? 'invoiced' : 'part');

            return $m;
        });
    }

    /**
     * AC-5.14: a project made or funded through CRM POs takes invoices only when one of its POs is Verified.
     * Projects with no CRM link are not touched. Returns the problem, or null.
     */
    public static function invoiceProblem(?int $projectId): ?string
    {
        if (!$projectId) {
            return null;
        }

        $crm = DB::table('crm_project_details')->where('project_id', $projectId)->exists();
        $pos = DB::table('crm_po_projects as pp')->join('crm_purchase_orders as p', 'p.id', '=', 'pp.po_id')->where('pp.project_id', $projectId)
            ->whereNull('p.deleted_at')->where('p.status', '!=', 'cancelled')->get(['p.number', 'p.verification']);

        if (!$crm && $pos->isEmpty()) {
            return null;
        }

        if ($pos->contains('verification', 'verified')) {
            return null;
        }

        // a project from the old register has the client's PO number only
        if ($pos->isEmpty() && \Illuminate\Support\Facades\Schema::hasColumn('crm_project_details', 'po_ref')
            && DB::table('crm_project_details')->where('project_id', $projectId)->whereNotNull('po_ref')->where('po_ref', '!=', '')->exists()) {
            return null;
        }

        return $pos->isEmpty() ? 'This project has no purchase order yet; record the PO (Sales → Purchase Orders) and have Finance verify it before invoicing.'
            : 'The project\'s PO (' . $pos->pluck('number')->implode(', ') . ') is not verified by Finance yet; an invoice can be issued only against a Verified PO.';
    }
}
