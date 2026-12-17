<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use Illuminate\Support\Facades\DB;

/** Telling Finance when something can be billed (SRS 5.17): a PO payment milestone's trigger is reached. */
class Prompts
{
    /** Finance people: the roles that verify POs (CRM setting po.verify.roles). */
    public static function finance(int $companyId): array
    {
        $ids = [];
        foreach (array_filter(array_map('trim', explode(',', (string) CrmSettings::get('po.verify.roles', 'cfo', $companyId)))) as $role) {
            $ids = array_merge($ids, Notices::roleHolders($role, $companyId));
        }

        return array_values(array_unique($ids));
    }

    /** Mark the project's PO milestones with one of these triggers as reached and tell Finance. Returns their names. */
    public static function milestones(object $p, array $triggers, string $why): string
    {
        $rows = DB::table('crm_po_milestones as m')->join('crm_purchase_orders as po', 'po.id', '=', 'm.po_id')->join('crm_po_projects as pp', 'pp.po_id', '=', 'po.id')
            ->where('pp.project_id', $p->id)->whereNull('po.deleted_at')->where('po.status', '!=', 'cancelled')->whereIn('m.trigger', $triggers)->whereNull('m.reached_at')
            ->orderBy('m.sort_order')->get(['m.*', 'po.number', 'po.currency', 'po.company_id']);

        return $rows->each(fn ($m) => self::reached($m, ($p->project_short_code ?: $p->project_name) . ': ' . $why))->pluck('name')->implode(', ');
    }

    /** One milestone (row with the PO's number, currency, company_id). */
    public static function reached(object $m, string $why): void
    {
        DB::table('crm_po_milestones')->where('id', $m->id)->update(['reached_at' => now(), 'updated_at' => now()]);
        if (DB::table('invoices')->where('crm_milestone_id', $m->id)->whereNotIn('status', ['canceled'])->exists()) {
            return;
        }
        Notices::send(self::finance((int) $m->company_id), 'milestone_invoice', 'To invoice: ' . $m->number . ' · ' . $m->name,
            $why . '. ' . $m->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $m->amount, 2, $m->currency) . ' can be billed.', route('invoices.create', ['po' => $m->po_id, 'stone' => $m->id]));
    }
}
