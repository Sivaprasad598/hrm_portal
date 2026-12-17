<?php

namespace AppModules\CrmOpportunities\Services;

use AppModules\Crm\Services\CrmAccess;
use Illuminate\Support\Facades\DB;

/**
 * Who may see / change an opportunity and its quotes: view_crm_opportunities and edit_crm_opportunities are "all" or
 * "owned" (owned = the owner, the follow-up owner or whoever created it; those of my team are for viewing); add_crm_opportunities (all / none).
 * The technical reviewer may always open the opportunity (and record the review); quote approvers may open what waits
 * for them. Cost and margin show only with view_crm_margins (SRS 8: Finance, Management, Sales Manager).
 */
class OppAccess
{
    public static function view(): string
    {
        return self::norm(CrmAccess::level('view_crm_opportunities'));
    }

    public static function edit(): string
    {
        return self::norm(CrmAccess::level('edit_crm_opportunities'));
    }

    public static function canSee(): bool
    {
        return self::view() !== 'none' || self::isApprover()
            || DB::table('crm_opportunities')->where('company_id', company()->id)->whereNull('deleted_at')->where('reviewer_id', user()->id)->exists();
    }

    public static function canAdd(): bool
    {
        return CrmAccess::level('add_crm_opportunities') === 'all';
    }

    public static function canView(object $o): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($o->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canView($o));
        }

        return self::view() === 'all' || (self::view() === 'owned' && CrmAccess::inTeam($o->owner_id, $o->followup_owner_id, $o->created_by)) || self::isReviewer($o) || self::isApprover();
    }

    public static function canEdit(object $o): bool
    {
        if (!\AppModules\Crm\Services\CrmAccess::lineOk($o->service_line ?? null)) {
            return \AppModules\Crm\Services\CrmAccess::asOwned(fn () => self::canEdit($o));
        }

        return self::edit() === 'all' || (self::edit() === 'owned' && self::isMine($o));
    }

    public static function isManager(): bool
    {
        return self::edit() === 'all';
    }

    public static function isMine(object $o): bool
    {
        return in_array((int) user()->id, [(int) $o->owner_id, (int) $o->followup_owner_id, (int) $o->created_by], true);
    }

    public static function isReviewer(object $o): bool
    {
        return (int) $o->reviewer_id === (int) user()->id;
    }

    /** May record the technical review: the reviewer, or a manager. */
    public static function canReview(object $o): bool
    {
        return self::isReviewer($o) || self::isManager();
    }

    public static function canSeeMargins(): bool
    {
        return CrmAccess::level('view_crm_margins') === 'all';
    }

    /** Cost and margin of this opportunity's quotes: with view_crm_margins, or as its editor when the setting
     *  "The quote preparer sees the margin" is on (CRM Settings -> Approvals). */
    public static function canSeeMarginsOf(?object $o): bool
    {
        return self::canSeeMargins() || ($o && \AppModules\Crm\Support\CrmSettings::get('quote.margin_to_preparer', '0') === '1' && self::canEdit($o));
    }

    /** Holds a role that approves quotes (CRM setting approval.quote.level1 / level2). */
    public static function isApprover(): bool
    {
        return (bool) array_intersect(Quotes::approverRoles(), user_roles() ?: []);
    }

    /** Restrict a query (alias o) to what this user may see. */
    public static function scope($query)
    {
        if (self::view() === 'all') {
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
                $q->whereIn('o.owner_id', $team)->orWhereIn('o.followup_owner_id', $team)->orWhereIn('o.created_by', $team);
            }

            $q->orWhere('o.reviewer_id', $me);

            if (self::isApprover()) {
                $q->orWhereIn('o.id', DB::table('crm_quotes')->where('company_id', company()->id)->where('status', 'pending_approval')->select('opportunity_id'));
            }
        });
    }

    protected static function norm(string $level): string
    {
        return in_array($level, ['all', 'owned'], true) ? $level : (in_array($level, ['both', 'added'], true) ? 'owned' : 'none');
    }
}
