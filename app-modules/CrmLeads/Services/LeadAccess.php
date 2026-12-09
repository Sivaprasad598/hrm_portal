<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Services\CrmAccess;

/**
 * Who may see / change a lead: view_crm_leads and edit_crm_leads are "all" or "owned"; owned = the lead owner,
 * the SDR who found it, or the sales person it is handed to. add_crm_leads (all / none).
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
        return self::view() === 'all' || (self::view() === 'owned' && self::isMine($lead));
    }

    public static function canEdit(object $lead): bool
    {
        return self::edit() === 'all' || (self::edit() === 'owned' && self::isMine($lead));
    }

    /** Sales Manager / admin: override the fit score, reopen a disqualified lead, assign anyone. */
    public static function isManager(): bool
    {
        return self::edit() === 'all';
    }

    public static function isMine(object $lead): bool
    {
        $me = (int) user()->id;

        return in_array($me, [(int) $lead->owner_id, (int) $lead->sdr_id, (int) $lead->handoff_to_id], true);
    }

    /** Restrict a query (alias l) to what this user may see. */
    public static function scope($query)
    {
        if (self::view() === 'all') {
            return $query;
        }

        $me = (int) user()->id;

        return $query->where(fn ($q) => $q->where('l.owner_id', $me)->orWhere('l.sdr_id', $me)->orWhere('l.handoff_to_id', $me));
    }

    protected static function norm(string $level): string
    {
        return in_array($level, ['all', 'owned'], true) ? $level : (in_array($level, ['both', 'added'], true) ? 'owned' : 'none');
    }
}
