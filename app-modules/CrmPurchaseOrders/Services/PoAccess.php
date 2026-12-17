<?php

namespace AppModules\CrmPurchaseOrders\Services;

use AppModules\Crm\Services\CrmAccess;
use Illuminate\Support\Facades\DB;

/**
 * Who may see / change a PO: view_crm_purchase_orders and edit_crm_purchase_orders are "all" or "owned" (owned = the BD
 * member credited, whoever recorded it, or the opportunity's owner / follow-up owner; those of my team are for viewing); add_crm_purchase_orders (all / none).
 * Finance (the roles in the CRM setting po.verify.roles) see every PO and verify it. A project engineer sees the handoff
 * of their projects and answers it.
 */
class PoAccess
{
    public static function view(): string
    {
        return self::norm(CrmAccess::level('view_crm_purchase_orders'));
    }

    public static function edit(): string
    {
        return self::norm(CrmAccess::level('edit_crm_purchase_orders'));
    }

    public static function canSee(): bool
    {
        return self::view() !== 'none' || PurchaseOrders::canVerify() || self::isPeSomewhere();
    }

    public static function canAdd(): bool
    {
        return CrmAccess::level('add_crm_purchase_orders') === 'all';
    }

    public static function isManager(): bool
    {
        return self::edit() === 'all';
    }

    public static function isMine(object $po): bool
    {
        return in_array((int) user()->id, array_map('intval', [$po->bd_member_id, $po->created_by, $po->owner_id ?? 0, $po->followup_owner_id ?? 0]), true);
    }

    public static function canView(object $po): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($po->service_line ?? \Illuminate\Support\Facades\DB::table('crm_opportunities')->where('id', $po->opportunity_id ?? 0)->value('service_line'))) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canView($po));
        }

        return self::view() === 'all' || (self::view() === 'owned' && CrmAccess::inTeam($po->bd_member_id, $po->created_by, $po->owner_id ?? 0, $po->followup_owner_id ?? 0)) || PurchaseOrders::canVerify()
            || DB::table('crm_po_projects as pp')->join('crm_project_details as d', 'd.project_id', '=', 'pp.project_id')
                ->where('pp.po_id', $po->id)->where('d.pe_id', user()->id)->exists();
    }

    public static function canEdit(object $po): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($po->service_line ?? \Illuminate\Support\Facades\DB::table('crm_opportunities')->where('id', $po->opportunity_id ?? 0)->value('service_line'))) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canEdit($po));
        }

        return $po->status !== 'cancelled' && (self::edit() === 'all' || (self::edit() === 'owned' && self::isMine($po)));
    }

    public static function isPeSomewhere(): bool
    {
        return DB::table('crm_project_details')->where('company_id', company()->id)->where('pe_id', user()->id)->exists();
    }

    /** Restrict a PO query (alias p, opportunity o) to what this user may see. */
    public static function scope($query)
    {
        if (self::view() === 'all' || PurchaseOrders::canVerify()) {
            $lines = \AppModules\Crm\Services\CrmAccess::lines();
            if ($lines === null || self::view() !== 'all') {
                return $query;
            }

            // a manager of some service lines: those lines, and the rest as wide as their team
            return $query->where(fn ($q) => $q->whereIn('o.service_line', $lines)->orWhere(fn ($w) => \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::scope($w))));
        }

        $me = (int) user()->id;

        return $query->where(function ($q) use ($me) {
            if (self::view() === 'owned') {
                $team = CrmAccess::team();
                $q->whereIn('p.bd_member_id', $team)->orWhereIn('p.created_by', $team)->orWhereIn('o.owner_id', $team)->orWhereIn('o.followup_owner_id', $team);
            }

            $q->orWhereIn('p.id', DB::table('crm_po_projects as pp')->join('crm_project_details as d', 'd.project_id', '=', 'pp.project_id')
                ->where('d.pe_id', $me)->select('pp.po_id'));
        });
    }

    protected static function norm(string $level): string
    {
        return in_array($level, ['all', 'owned'], true) ? $level : (in_array($level, ['both', 'added'], true) ? 'owned' : 'none');
    }
}
