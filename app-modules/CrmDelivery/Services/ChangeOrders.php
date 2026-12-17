<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Notices;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Change orders of a project (SRS 5.9): ARO-TK26-487-COR-01. Draft -> Internally approved (by the approver named on it) ->
 * Submitted to client -> Approved (client's date and document) or Rejected (with the reason). Only an approved one moves
 * the contract value and the scheduled date (AC-5.18).
 */
class ChangeOrders
{
    public const TYPES = ['scope' => 'Scope change', 'cost' => 'Cost change', 'timeline' => 'Timeline change', 'technical' => 'Technical change'];

    public const STATUSES = ['draft' => ['Draft', '#667085'], 'internal' => ['Internally approved', '#175cd3'], 'submitted' => ['Submitted to client', '#b54708'],
        'approved' => ['Approved', '#027a48'], 'rejected' => ['Rejected', '#b42318']];

    public static function of(int $projectId): \Illuminate\Support\Collection
    {
        return DB::table('crm_change_orders as c')->leftJoin('users as a', 'a.id', '=', 'c.approver_id')->leftJoin('users as ru', 'ru.id', '=', 'c.requested_user_id')
            ->leftJoin('client_contacts as rc', 'rc.id', '=', 'c.requested_contact_id')->leftJoin('crm_files as f', 'f.id', '=', 'c.document_id')
            ->where('c.company_id', company()->id)->where('c.project_id', $projectId)->whereNull('c.deleted_at')->orderBy('c.seq')
            ->get(['c.*', 'a.name as approver_name', 'f.name as document_name', DB::raw('COALESCE(rc.contact_name, ru.name) as requested_by')]);
    }

    public static function find(int $id): ?object
    {
        return DB::table('crm_change_orders')->where('company_id', company()->id)->where('id', $id)->whereNull('deleted_at')->first();
    }

    public static function approvedTotal(int $projectId): float
    {
        return (float) DB::table('crm_change_orders')->where('project_id', $projectId)->where('status', 'approved')->whereNull('deleted_at')->sum('amount');
    }

    /** @return array<int, float> project id => approved amount */
    public static function approvedTotals(array $projectIds): array
    {
        return DB::table('crm_change_orders')->whereIn('project_id', $projectIds ?: [0])->where('status', 'approved')->whereNull('deleted_at')
            ->groupBy('project_id')->selectRaw('project_id, sum(amount) as t')->pluck('t', 'project_id')->map(fn ($v) => (float) $v)->all();
    }

    /** @return array{0: array, 1: array<string, string>} */
    public static function validate(array $in, object $p): array
    {
        $e = [];
        $by = (string) ($in['requested_by'] ?? '');   // "c12" a contact, "u5" one of us
        $v = [
            'change_type' => (string) ($in['change_type'] ?? ''), 'description' => trim((string) ($in['description'] ?? '')),
            'requested_contact_id' => str_starts_with($by, 'c') ? (int) substr($by, 1) : null, 'requested_user_id' => str_starts_with($by, 'u') ? (int) substr($by, 1) : null,
            'requested_date' => null, 'amount' => 0.0, 'schedule_days' => 0, 'approver_id' => (int) ($in['approver_id'] ?? 0) ?: null,
        ];
        $amount = trim((string) ($in['amount'] ?? ''));
        $days = trim((string) ($in['schedule_days'] ?? ''));

        if (!isset(self::TYPES[$v['change_type']])) {
            $e['change_type'] = 'Choose the type of change.';
        }
        if ($v['description'] === '') {
            $e['description'] = 'Describe the change and why it is needed.';
        }
        $known = $v['requested_contact_id'] ? DB::table('client_contacts')->where('id', $v['requested_contact_id'])->where('user_id', $p->client_id)->exists()
            : ($v['requested_user_id'] && DB::table('users')->where('id', $v['requested_user_id'])->where('company_id', company()->id)->exists());
        if (!$known) {
            $e['requested_by'] = 'Choose who asked for the change.';
        }
        try {
            $v['requested_date'] = Carbon::parse($in['requested_date'] ?? 'x')->toDateString();
            if ($v['requested_date'] > Delivery::today()) {
                $e['requested_date'] = 'This date cannot be in the future.';
            }
        } catch (\Throwable) {
            $e['requested_date'] = 'Give the date it was asked for.';
        }
        if ($amount !== '' && !is_numeric($amount)) {
            $e['amount'] = 'Give an amount (with a minus when the price goes down).';
        } else {
            $v['amount'] = round((float) $amount, 2);
            if (in_array($v['change_type'], ['scope', 'cost'], true) && !$v['amount']) {
                $e['amount'] = 'A scope or cost change needs its amount.';
            }
        }
        if ($days !== '' && !preg_match('/^-?\d{1,4}$/', $days)) {
            $e['schedule_days'] = 'Give the number of days (with a minus when it gets shorter).';
        } else {
            $v['schedule_days'] = (int) $days;
            if ($v['change_type'] === 'timeline' && !$v['schedule_days']) {
                $e['schedule_days'] = 'A timeline change needs the number of days.';
            }
        }
        if (!$v['approver_id'] || !isset(DeliveryAccess::approvers()[$v['approver_id']])) {
            $e['approver_id'] = 'Choose who approves it on our side.';
        }

        return [$v, $e];
    }

    public static function save(object $p, ?object $current, array $v): int
    {
        return DB::transaction(function () use ($p, $current, $v) {
            if ($current) {
                if ($current->status !== 'draft') {
                    throw new \InvalidArgumentException('Only a draft can be changed.');
                }
                DB::table('crm_change_orders')->where('id', $current->id)->update($v + ['updated_by' => user()->id, 'updated_at' => now()]);
                Audit::changes('project', (int) $p->id, $current, $v, ['amount', 'schedule_days', 'change_type'], $current->number);

                return (int) $current->id;
            }

            DB::table('crm_project_details')->where('project_id', $p->id)->lockForUpdate()->first();
            $seq = (int) DB::table('crm_change_orders')->where('project_id', $p->id)->max('seq') + 1;
            $number = ($p->project_short_code ?: 'P' . $p->id) . '-COR-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $id = (int) DB::table('crm_change_orders')->insertGetId($v + ['company_id' => company()->id, 'project_id' => $p->id, 'seq' => $seq, 'number' => $number,
                'currency' => Delivery::code($p), 'status' => 'draft', 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::event('project', (int) $p->id, 'Change order added', $number . ' · ' . self::TYPES[$v['change_type']] . ' · ' . $v['amount']);

            if ($v['approver_id'] !== (int) user()->id) {
                Notices::send([$v['approver_id']], 'cor_approval', 'Change order to approve: ' . $number, $p->project_name . ' - ' . mb_substr($v['description'], 0, 120),
                    route('crm.delivery.show', $p->id) . '?tab=changes');
            }

            return $id;
        });
    }

    /** The approver named on it, or someone else allowed to approve. */
    public static function mayApprove(object $cor): bool
    {
        return DeliveryAccess::canApprove();
    }

    /**
     * internal (our approval), submitted (sent to the client), approved (client's date + document), rejected (reason).
     *
     * @return array<string, string> errors by field
     */
    public static function move(object $p, object $cor, string $to, array $in, ?UploadedFile $document): array
    {
        $allowed = ['draft' => ['internal', 'rejected'], 'internal' => ['submitted', 'rejected'], 'submitted' => ['approved', 'rejected']][$cor->status] ?? [];
        if (!in_array($to, $allowed, true)) {
            return ['cor' => 'This change order cannot become ' . (self::STATUSES[$to][0] ?? $to) . ' now.'];
        }

        $e = [];
        $set = ['status' => $to];

        if ($to === 'internal') {
            if (!self::mayApprove($cor)) {
                return ['cor' => 'You cannot approve change orders.'];
            }
            $set += ['internal_date' => Delivery::today(), 'approver_id' => user()->id];
        } elseif ($to === 'submitted') {
            $set += ['sent_date' => Delivery::today()];
        } elseif ($to === 'rejected') {
            $reason = mb_substr(trim((string) ($in['reject_reason'] ?? '')), 0, 1000);
            if ($reason === '') {
                $e['reject_reason'] = 'Give the reason.';
            }
            if ($cor->status === 'draft' && !self::mayApprove($cor)) {
                return ['cor' => 'You cannot approve or reject change orders.'];
            }
            $set += ['reject_reason' => $reason];
        } else {
            try {
                $set['client_date'] = Carbon::parse($in['client_date'] ?? 'x')->toDateString();
                if ($set['client_date'] > Delivery::today()) {
                    $e['client_date'] = 'This date cannot be in the future.';
                }
            } catch (\Throwable) {
                $e['client_date'] = 'Give the date the client approved it.';
            }
            if (!$document) {
                $e['document'] = 'Attach the approved change order.';
            } elseif ($problem = Files::problem($document, 'change_order')) {
                $e['document'] = $problem;
            }
        }

        if ($e) {
            return $e;
        }

        DB::transaction(function () use ($p, $cor, $to, &$set, $document) {
            DB::table('crm_project_details')->where('project_id', $p->id)->lockForUpdate()->first();
            $fresh = DB::table('crm_change_orders')->where('id', $cor->id)->lockForUpdate()->value('status');
            if ($fresh !== $cor->status) {
                throw new \InvalidArgumentException('Someone else changed this change order; open it again.');
            }

            if ($to === 'approved') {
                $set['document_id'] = Files::store('project_file', (int) $p->id, $document, 'change_order');
                $set['revised_value'] = round(Delivery::contractValue($p) + (float) $cor->amount, 2);
                $old = substr((string) $p->deadline, 0, 10);
                $set['revised_date'] = $old ? Carbon::parse($old)->addDays((int) $cor->schedule_days)->toDateString() : null;
                $project = ['updated_at' => now()];
                if ($old && (int) $cor->schedule_days) {
                    $project['deadline'] = $set['revised_date'];
                }
                if ((float) $cor->amount && $p->project_budget !== null) {
                    $project['project_budget'] = max(0, (float) $p->project_budget + (float) $cor->amount);
                }
                DB::table('projects')->where('id', $p->id)->update($project);
                Audit::changes('project', (int) $p->id, ['deadline' => $old, 'contract_value' => Delivery::contractValue($p)],
                    ['deadline' => $set['revised_date'], 'contract_value' => $set['revised_value']], ['deadline', 'contract_value'], $cor->number);
            }

            DB::table('crm_change_orders')->where('id', $cor->id)->update($set + ['updated_by' => user()->id, 'updated_at' => now()]);
            Audit::event('project', (int) $p->id, 'Change order: ' . self::STATUSES[$to][0], $cor->number . (isset($set['reject_reason']) ? ' · ' . $set['reject_reason'] : ''));
            self::tell($p, $cor, $to);
        });

        return [];
    }

    private static function tell(object $p, object $cor, string $to): void
    {
        $url = route('crm.delivery.show', $p->id) . '?tab=changes';
        $people = array_diff(array_map('intval', array_filter([$cor->created_by, $p->pe_id])), [(int) user()->id]);
        Notices::send($people, 'cor_' . $to, $cor->number . ': ' . strtolower(self::STATUSES[$to][0]), $p->project_name, $url);

        if ($to === 'approved' && (float) $cor->amount > 0) {
            Notices::send(Prompts::finance((int) company()->id), 'cor_invoice', 'To invoice: ' . $cor->number, $p->project_name . ' - ' . $cor->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $cor->amount, 2, $cor->currency)
                . ' approved by the client.', route('invoices.create', ['project' => $p->id, 'cor' => $cor->id]));
        }
    }

    public static function remove(object $cor): void
    {
        if ($cor->status !== 'draft') {
            throw new \InvalidArgumentException('Only a draft can be removed.');
        }
        DB::table('crm_change_orders')->where('id', $cor->id)->update(['deleted_at' => now()]);
        Audit::event('project', (int) $cor->project_id, 'Change order removed', $cor->number);
    }

    /** Which approved change orders have a bill (id => invoice number). */
    public static function billed(array $ids): array
    {
        return DB::table('invoice_items as it')->join('invoices as i', 'i.id', '=', 'it.invoice_id')->whereIn('it.cor_id', $ids ?: [0])->where('i.status', '!=', 'canceled')
            ->pluck('i.invoice_number', 'it.cor_id')->map(fn ($n) => $n ?: 'draft')->all();
    }

    /** New invoice from a change order: the form values and its line (Finance's invoice form asks for it). */
    public static function invoiceLine(int $corId, int $projectId): ?array
    {
        $cor = self::find($corId);
        $p = $cor ? Delivery::find((int) $cor->project_id) : null;
        if (!$p || $cor->status !== 'approved' || (float) $cor->amount <= 0 || ($projectId && $projectId !== (int) $p->id) || self::billed([$corId])) {
            return null;
        }
        $foreign = $cor->currency !== 'INR';
        $settings = \AppModules\Finance\Services\GstInvoice::settings();

        return [
            'form' => ['project_id' => (int) $p->id, 'po' => $cor->number] + ($foreign ? ['invoice_kind' => 'export_lut', 'currency' => $cor->currency, 'exchange_rate' => Delivery::rate($p),
                'place_of_supply' => '96'] + ($settings->bank_foreign ? ['bank' => $settings->bank_foreign] : []) : []),
            'line' => ['name' => 'Change order ' . $cor->number, 'description' => $p->project_name . "\n" . mb_substr((string) $cor->description, 0, 300), 'hsn' => \AppModules\Crm\Support\TaxCodes::sacOfProject((int) $p->id), 'unit' => 'Job', 'qty' => 1,
                'rate' => (float) $cor->amount, 'gst' => $foreign ? 0 : 18, 'cor_id' => (int) $cor->id],
        ];
    }
}
