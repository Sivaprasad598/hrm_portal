<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Services\CrmAccess;

/**
 * Who may see / change a tender: view_crm_tenders and edit_crm_tenders are "all" or "owned" (owned = the bid owner or
 * the person who registered it; those of my team are for viewing); add_crm_tenders (all / none). Approvers of a Go/No-Go may always open the tender.
 */
class TenderAccess
{
    public static function view(): string
    {
        return self::norm(CrmAccess::level('view_crm_tenders'));
    }

    public static function edit(): string
    {
        return self::norm(CrmAccess::level('edit_crm_tenders'));
    }

    public static function canSee(): bool
    {
        return self::view() !== 'none' || self::isApprover()
            || (\Illuminate\Support\Facades\Schema::hasTable('crm_tender_tasks') && \Illuminate\Support\Facades\DB::table('crm_tender_tasks')->where('assignee_id', user()->id)->exists());
    }

    public static function canAdd(): bool
    {
        return CrmAccess::level('add_crm_tenders') === 'all';
    }

    public static function canView(object $t): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($t->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canView($t));
        }

        return self::view() === 'all' || (self::view() === 'owned' && CrmAccess::inTeam($t->bid_owner_id, $t->created_by)) || self::isApprover() || self::isTeam($t);
    }

    /** Given a bid task on this tender: may open it (to see and tick their task). */
    public static function isTeam(object $t): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('crm_tender_tasks')
            && \Illuminate\Support\Facades\DB::table('crm_tender_tasks')->where('tender_id', $t->id)->where('assignee_id', user()->id)->exists();
    }

    public static function canEdit(object $t): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($t->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canEdit($t));
        }

        return self::edit() === 'all' || (self::edit() === 'owned' && self::isMine($t));
    }

    public static function isManager(): bool
    {
        return self::edit() === 'all';
    }

    public static function isMine(object $t): bool
    {
        return in_array((int) user()->id, [(int) $t->bid_owner_id, (int) $t->created_by], true);
    }

    /** Holds a role that approves Go/No-Go decisions (the CEO by default). */
    public static function isApprover(): bool
    {
        return (bool) array_intersect(Tenders::approvers(), user_roles() ?: []);
    }

    /** Restrict a query (alias t) to what this user may see. */
    public static function scope($query)
    {
        if (self::view() === 'all') {
            $lines = \AppModules\Crm\Services\CrmAccess::lines();
            if ($lines === null || self::view() !== 'all') {
                return $query;
            }

            // a manager of some service lines: those lines, and the rest as wide as their team
            return $query->where(fn ($q) => $q->whereIn('t.service_line', $lines)->orWhere(fn ($w) => \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::scope($w))));
        }

        $me = (int) user()->id;

        return $query->where(function ($q) use ($me) {
            $team = self::view() === 'owned' ? CrmAccess::team() : [$me];
            $q->whereIn('t.bid_owner_id', $team)->orWhereIn('t.created_by', $team);

            if (\Illuminate\Support\Facades\Schema::hasTable('crm_tender_tasks')) {
                $q->orWhereIn('t.id', \Illuminate\Support\Facades\DB::table('crm_tender_tasks')->where('assignee_id', $me)->select('tender_id'));
            }

            if (self::isApprover()) {
                $q->orWhere('t.status', 'go_no_go');
            }
        });
    }

    protected static function norm(string $level): string
    {
        return in_array($level, ['all', 'owned'], true) ? $level : (in_array($level, ['both', 'added'], true) ? 'owned' : 'none');
    }
}
