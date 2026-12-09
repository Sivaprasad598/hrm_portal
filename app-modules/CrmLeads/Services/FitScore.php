<?php

namespace AppModules\CrmLeads\Services;

use Illuminate\Support\Facades\DB;

/**
 * The lead fit score, 0-100 (ARO-CRM-SRS-001 3.5). Advisory: the threshold to qualify is a CRM setting
 * (default 60); a Sales Manager can qualify below it with a reason.
 *
 *   Service match            25  required services chosen = 25; line chosen but no services yet = 12
 *   Budget                   20  confirmed 20, estimated 12, not decided 5
 *   Timeline                 15  decision within 3 months 15, 3-6 months 10, later / not set 0
 *   Decision maker reached   15  named and at least one activity logged 15, named only 8
 *   Client type / procurement 15 existing account or direct contract / RFQ 15, tender 10, subcontract 8
 *   Input data available     10  sample / input files or data named (not "None"), or a file on the lead
 */
class FitScore
{
    public const FACTORS = [
        'service' => ['Service match', 25],
        'budget' => ['Budget', 20],
        'timeline' => ['Timeline', 15],
        'decision' => ['Decision maker reached', 15],
        'client' => ['Client type / procurement', 15],
        'input' => ['Input data available', 10],
    ];

    /** @return array{0: int, 1: array<string, int>} score and points per factor */
    public static function score(object $lead, array $answers): array
    {
        $lines = Questionnaire::linesOf($lead);
        $points = [];

        $servicesChosen = collect($lines)->contains(fn ($l) => !empty($answers[$l]['services']) || !empty($answers[$l]['disciplines']));
        $points['service'] = $servicesChosen ? 25 : ($lines ? 12 : 0);

        $points['budget'] = ['confirmed' => 20, 'estimated' => 12, 'not_decided' => 5][$lead->budget_status ?? ''] ?? 0;

        $points['timeline'] = 0;

        if (!empty($lead->expected_decision_date)) {
            $months = now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($lead->expected_decision_date), false) / 30.4;
            $points['timeline'] = $months <= 3 ? 15 : ($months <= 6 ? 10 : 0);
        } elseif (in_array($lead->expected_timeline ?? '', ['1w', '1m', '3m'], true)) {
            $points['timeline'] = 15;
        } elseif (($lead->expected_timeline ?? '') === '6m') {
            $points['timeline'] = 10;
        }

        $named = trim((string) ($lead->decision_maker_name ?? '')) !== '';
        $reached = !empty($lead->id) && DB::table('crm_activities')->where('subject_type', 'lead')->where('subject_id', $lead->id)->whereNull('deleted_at')->exists();
        $points['decision'] = $named ? ($reached ? 15 : 8) : 0;

        $points['client'] = !empty($lead->client_id) ? 15
            : (['direct' => 15, 'rfq' => 15, 'tender' => 10, 'subcontract' => 8][$lead->procurement_type ?? ''] ?? 0);

        $input = false;

        foreach ($lines as $line) {
            foreach (['sample_files', 'input_files', 'data_available'] as $key) {
                $v = (array) ($answers[$line][$key] ?? []);

                if ($v && $v !== ['None']) {
                    $input = true;
                }
            }
        }

        $input = $input || (!empty($lead->id) && DB::table('crm_files')->where('subject_type', 'lead')->where('subject_id', $lead->id)->whereNull('deleted_at')->exists());
        $points['input'] = $input ? 10 : 0;

        return [(int) min(100, array_sum($points)), $points];
    }

    /** Work it out again and store it on the lead. */
    public static function refresh(int $leadId): int
    {
        $lead = DB::table('crm_leads')->where('id', $leadId)->first();

        if (!$lead) {
            return 0;
        }

        [$score, $points] = self::score($lead, Questionnaire::answers($leadId));
        DB::table('crm_leads')->where('id', $leadId)->update(['fit_score' => $score, 'fit_breakdown' => json_encode($points)]);

        return $score;
    }
}
