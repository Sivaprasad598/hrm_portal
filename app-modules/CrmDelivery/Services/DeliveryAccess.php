<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\CrmAccess;
use Illuminate\Support\Facades\DB;

/**
 * Who sees / changes the delivery of a project. view_crm_projects and edit_crm_projects are "all" or "owned":
 * owned for a project engineer = the projects they run, for sales = the ones they or their team sold or whose account they own.
 * Whoever runs the project (PE, project admin) can always see and work on it. Files of a project whose data security
 * level is Confidential or Restricted are for its team (Restricted: not for the other managers either).
 */
class DeliveryAccess
{
    public static function view(): string
    {
        return self::norm(CrmAccess::level('view_crm_projects'));
    }

    public static function edit(): string
    {
        return self::norm(CrmAccess::level('edit_crm_projects'));
    }

    public static function isManager(): bool
    {
        return self::edit() === 'all';
    }

    public static function canApprove(): bool
    {
        return CrmAccess::level('approve_crm_change_orders') === 'all';
    }

    /** People who may approve change orders (id => name). */
    public static function approvers(): array
    {
        return DB::table('user_permissions as up')->join('permissions as p', 'p.id', '=', 'up.permission_id')->join('users as u', 'u.id', '=', 'up.user_id')
            ->where('p.name', 'approve_crm_change_orders')->where('up.permission_type_id', 4)->where('u.company_id', company()->id)->where('u.status', 'active')
            ->orderBy('u.name')->pluck('u.name', 'u.id')->all();
    }

    public static function canSee(): bool
    {
        return self::view() !== 'none' || self::runsSome();
    }

    public static function runsSome(): bool
    {
        $me = (int) user()->id;

        return DB::table('crm_project_details as d')->join('projects as p', 'p.id', '=', 'd.project_id')->where('d.company_id', company()->id)
            ->where(fn ($q) => $q->where('d.pe_id', $me)->orWhere('p.project_admin', $me))->exists();
    }

    public static function runs(object $p): bool
    {
        return in_array((int) user()->id, [(int) $p->pe_id, (int) $p->project_admin], true);
    }

    public static function canView(object $p): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($p->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canView($p));
        }

        return self::view() === 'all' || self::runs($p) || self::scope(Delivery::query())->where('p.id', $p->id)->exists();
    }

    /** Change the delivery: status, dates, submissions, change orders. */
    public static function canEdit(object $p): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($p->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canEdit($p));
        }

        return !Delivery::locked($p) && self::mayWork($p);
    }

    public static function mayWork(object $p): bool
    {
        return self::edit() === 'all' || self::runs($p);
    }

    /** Cost and margin of the project. */
    public static function canSeeCost(object $p): bool
    {
        return self::runs($p) || CrmAccess::level('view_crm_margins') === 'all' || \App\Services\Tracker\ProjectFinance::canSee();
    }

    public static function scope($query)
    {
        if (self::view() === 'all') {
            $lines = \AppModules\Crm\Services\CrmAccess::lines();
            if ($lines === null || self::view() !== 'all') {
                return $query;
            }

            // a manager of some service lines: those lines, and the rest as wide as their team
            return $query->where(fn ($q) => $q->whereIn('d.service_line', $lines)->orWhere(fn ($w) => \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::scope($w))));
        }

        $me = (int) user()->id;

        return $query->where(function ($q) use ($me) {
            $q->where('d.pe_id', $me)->orWhere('p.project_admin', $me);
            if (self::view() === 'owned') {
                $team = CrmAccess::team();
                $q->orWhereIn('cd.account_owner_id', $team)->orWhereIn('d.pe_id', $team)
                    ->orWhereExists(fn ($x) => $x->from('crm_opportunities as so')->whereColumn('so.id', 'd.opportunity_id')
                        ->where(fn ($w) => $w->whereIn('so.owner_id', $team)->orWhereIn('so.followup_owner_id', $team))->selectRaw('1'))
                    ->orWhereExists(fn ($x) => $x->from('crm_purchase_orders as sp')->whereColumn('sp.id', 'd.po_id')->whereIn('sp.bd_member_id', $team)->selectRaw('1'))
                    ->orWhereExists(fn ($x) => $x->from('project_members as sm')->whereColumn('sm.project_id', 'p.id')->where('sm.user_id', $me)->selectRaw('1'));
            }
        });
    }

    /** May this person open the project's files (data security level)? */
    public static function canSeeFiles(int $projectId, ?object $user = null): bool
    {
        $user ??= user();
        $level = DB::table('crm_project_details')->where('project_id', $projectId)->value('security_level');

        if (!in_array($level, ['confidential', 'restricted'], true)) {
            return true;
        }

        return $user && ($user->hasRole('admin') || ($level === 'confidential' && $user->permission('edit_crm_projects') === 'all') || self::onTeam($projectId, (int) $user->id));
    }

    public static function onTeam(int $projectId, int $userId): bool
    {
        return DB::table('project_members')->where('project_id', $projectId)->where('user_id', $userId)->exists()
            || DB::table('projects as p')->leftJoin('crm_project_details as d', 'd.project_id', '=', 'p.id')->where('p.id', $projectId)
                ->where(fn ($q) => $q->where('p.project_admin', $userId)->orWhere('d.pe_id', $userId))->exists();
    }

    /** Projects whose files this person may not open. */
    public static function closedFiles(object $user): array
    {
        $ids = DB::table('crm_project_details')->whereIn('security_level', ['confidential', 'restricted'])->pluck('project_id')->all();

        return array_values(array_filter($ids, fn ($id) => !self::canSeeFiles((int) $id, $user)));
    }

    private static function norm(string $level): string
    {
        return in_array($level, ['all', 'owned'], true) ? $level : (in_array($level, ['both', 'added'], true) ? 'owned' : 'none');
    }
}
