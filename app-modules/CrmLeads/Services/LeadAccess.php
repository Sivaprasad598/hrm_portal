<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Services\CrmAccess;

/**
 * Who may see / change a lead: view_crm_leads and edit_crm_leads are "all" or "owned"; owned = the lead owner,
 * the SDR who found it, or the sales person it is handed to - me or somebody in my team (SRS 2.3). add_crm_leads (all / none).
 * Sales Manager and admins (edit = all) may also qualify below the fit-score threshold and reopen disqualified leads.
 */
class LeadAccess
{
    public static function view(): string
    {
        return self::norm(CrmAccess::level('view_crm_leads'));
    }

    public static function edit(): string
    {
        return self::norm(CrmAccess::level('edit_crm_leads'));
    }

    public static function canSeeLeads(): bool
    {
        return self::view() !== 'none';
    }

    public static function canAdd(): bool
    {
        return CrmAccess::level('add_crm_leads') === 'all';
    }

    public static function canView(object $lead): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($lead->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canView($lead));
        }

        return self::view() === 'all' || (self::view() === 'owned' && self::isMine($lead));
    }

    public static function canEdit(object $lead): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($lead->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canEdit($lead));
        }

        return self::edit() === 'all' || (self::edit() === 'owned' && self::isMine($lead));
    }

    /** Sales Manager / admin: override the fit score, reopen a disqualified lead, assign anyone. */
    public static function isManager(): bool
    {
        return self::edit() === 'all';
    }

    public static function isMine(object $lead): bool
    {
        return CrmAccess::inTeam($lead->owner_id, $lead->sdr_id, $lead->handoff_to_id);
    }

    /** Restrict a query (alias l) to what this user may see. */
    public static function scope($query)
    {
        if (self::view() === 'all') {
            $lines = \AppModules\Crm\Services\CrmAccess::lines();
            if ($lines === null || self::view() !== 'all') {
                return $query;
            }

            // a manager of some service lines: those lines, and the rest as wide as their team
            return $query->where(fn ($q) => $q->whereIn('l.service_line', $lines)->orWhere(fn ($w) => \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::scope($w))));
        }

        $team = CrmAccess::team();

        return $query->where(fn ($q) => $q->whereIn('l.owner_id', $team)->orWhereIn('l.sdr_id', $team)->orWhereIn('l.handoff_to_id', $team));
    }

    protected static function norm(string $level): string
    {
        return in_array($level, ['all', 'owned'], true) ? $level : (in_array($level, ['both', 'added'], true) ? 'owned' : 'none');
    }
}
