<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Services\Audit;
use AppModules\CrmLeads\Services\FitScore;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Support\Facades\DB;

/**
 * Merge two leads that are the same enquiry (an import and a web form, say): the one kept gets every activity,
 * meeting, file and questionnaire answer of the other, and its empty fields filled from it; the other is closed
 * (removed from the lists, marked merged into the kept one). Both histories note the merge. Sales Manager / admin.
 */
class LeadMerge
{
    /** Fields copied onto the kept lead when it has none. */
    private const FILL = ['salutation', 'first_name', 'title', 'contact_role', 'email', 'email2', 'phone', 'mobile', 'preferred_contact', 'website',
        'industry', 'client_type', 'employees_count', 'annual_revenue', 'country_id', 'state', 'city', 'street', 'postcode', 'campaign', 'trigger',
        'decision_maker_name', 'decision_maker_title', 'budget_status', 'procurement_type', 'competitor', 'expected_decision_date', 'rating',
        'estimated_value', 'expected_timeline', 'next_action', 'next_action_date', 'preferred_meeting_date', 'description', 'client_id',
        'utm_source', 'utm_medium', 'utm_campaign', 'referrer'];

    public static function problems(object $keep, object $other): ?string
    {
        if ((int) $keep->id === (int) $other->id) {
            return 'Choose another lead to merge.';
        }

        if ($keep->status === 'converted' && $other->status === 'converted') {
            return 'Both leads are converted; there is nothing to merge.';
        }

        if ($other->status === 'converted') {
            return 'The lead merged away cannot be a converted one - keep the converted lead and merge the other into it.';
        }

        return null;
    }

    public static function merge(object $keep, object $other): void
    {
        DB::transaction(function () use ($keep, $other) {
            $fill = [];

            foreach (self::FILL as $f) {
                if (($keep->$f === null || $keep->$f === '') && $other->$f !== null && $other->$f !== '') {
                    $fill[$f] = $other->$f;
                }
            }

            if ($fill) {
                DB::table('crm_leads')->where('id', $keep->id)->update($fill + ['updated_by' => user()->id, 'updated_at' => now()]);
            }

            foreach (['crm_activities', 'crm_files', 'crm_meetings'] as $table) {
                DB::table($table)->where('subject_type', 'lead')->where('subject_id', $other->id)->update(['subject_id' => $keep->id]);
            }

            // answers: the kept lead's own win; the others fill the gaps
            $have = DB::table('crm_lead_answers')->where('lead_id', $keep->id)->get(['line', 'question'])->map(fn ($a) => $a->line . '|' . $a->question)->flip();

            foreach (DB::table('crm_lead_answers')->where('lead_id', $other->id)->get() as $a) {
                if (!isset($have[$a->line . '|' . $a->question])) {
                    DB::table('crm_lead_answers')->where('id', $a->id)->update(['lead_id' => $keep->id]);
                }
            }

            DB::table('crm_leads')->where('id', $other->id)->update(['merged_into_id' => $keep->id, 'deleted_at' => now(), 'updated_by' => user()->id, 'updated_at' => now()]);

            Audit::event('lead', (int) $keep->id, 'merged', 'Merged ' . $other->number . ' (' . $other->company_name . ') into this lead'
                . ($fill ? '; filled: ' . implode(', ', array_keys($fill)) : ''));
            Audit::event('lead', (int) $other->id, 'merged', 'Merged into ' . $keep->number);
        });

        FitScore::refresh((int) $keep->id);
    }

    /** Leads that look like the same one (same email, phone, company name or website), for the merge picker. */
    public static function candidates(object $lead): \Illuminate\Support\Collection
    {
        $phone = substr(preg_replace('/\D/', '', (string) ($lead->mobile ?: $lead->phone)), -10);
        $domain = strtolower(preg_replace('#^(https?://)?(www\.)?#', '', (string) $lead->website));
        $domain = $domain ? explode('/', $domain)[0] : '';
        $name = strtolower(trim(preg_replace('/\b(pvt|private|ltd|limited|llp|inc|co)\b\.?/i', '', (string) $lead->company_name)));

        return Leads::query()->where('l.id', '!=', $lead->id)->where('l.status', '!=', 'converted')
            ->where(function ($q) use ($lead, $phone, $domain, $name) {
                $q->whereRaw('1 = 0');

                if ($lead->email) {
                    $q->orWhereRaw('LOWER(l.email) = ?', [strtolower($lead->email)]);
                }

                if (strlen($phone) === 10) {
                    $q->orWhere('l.mobile', 'like', '%' . $phone)->orWhere('l.phone', 'like', '%' . $phone);
                }

                if ($domain) {
                    $q->orWhere('l.website', 'like', '%' . $domain . '%');
                }

                if (strlen($name) >= 3) {
                    $q->orWhereRaw('LOWER(l.company_name) LIKE ?', ['%' . $name . '%']);
                }
            })
            ->orderByDesc('l.id')->limit(20)->get();
    }
}
