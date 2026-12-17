<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmLeads\Services\FitScore;
use Illuminate\Support\Facades\DB;

/**
 * "What is missing to qualify" (SRS 3.5, AC-3.03): the fields Qualify needs, and how the fit score could reach the
 * threshold - each line says what to do. Works on the lead as stored (the same checks as the Qualify move).
 */
class Checklist
{
    /** Points a factor can still gain, and the step that gets them. */
    private const TIPS = [
        'service' => 'Answer the services they need on the Requirements tab.',
        'budget' => 'Confirm the budget with the client (Confirmed scores best).',
        'timeline' => 'Get the expected decision date (within 3 months scores best).',
        'decision' => 'Name the decision maker and log a call or meeting with them.',
        'client' => 'Link the existing account, or set the procurement type (direct / RFQ score best).',
        'input' => 'Get sample or input files from the client and attach them (Files tab).',
    ];

    /** @return array{items: array<int, array{done: bool, label: string, tip: ?string, tab: ?string}>, score: int, threshold: int, ready: bool} */
    public static function for(object $lead): array
    {
        $items = [];
        $add = function (bool $done, string $label, ?string $tip = null, ?string $tab = 'edit') use (&$items) {
            $items[] = compact('done', 'label', 'tip', 'tab');
        };

        $add(trim((string) $lead->trigger) !== '', 'Trigger / buying signal', 'Why are they buying now? Note it on the lead.');
        $add($lead->estimated_value !== null, 'Estimated value', 'An estimate of the project value.');
        $add((bool) $lead->budget_status, 'Budget status', 'Confirmed, Estimated or Not decided.');
        $add(\AppModules\CrmLeads\Services\Leads::decisionMaker($lead) !== '', 'Decision maker', 'Who signs off - name and title.');
        $add((bool) ($lead->expected_timeline || $lead->expected_decision_date), 'Timeline', 'When they expect to decide or start.');
        $contacted = DB::table('crm_activities')->where('subject_type', 'lead')->where('subject_id', $lead->id)->whereNull('deleted_at')->exists();
        $add($contacted, 'At least one call, email or meeting logged', 'Log the first conversation.', 'activities');

        $threshold = CrmSettings::int('fit_threshold', 60);
        $score = (int) $lead->fit_score;
        $breakdown = json_decode((string) $lead->fit_breakdown, true) ?: [];
        $gaps = [];

        foreach (FitScore::FACTORS as $key => [$label, $max]) {
            $got = (int) ($breakdown[$key] ?? 0);

            if ($got < $max) {
                $gaps[] = ['label' => $label, 'gain' => $max - $got, 'tip' => self::TIPS[$key]];
            }
        }

        usort($gaps, fn ($a, $b) => $b['gain'] <=> $a['gain']);
        $required = collect($items)->every(fn ($i) => $i['done']);

        return ['items' => $items, 'gaps' => $gaps, 'score' => $score, 'threshold' => $threshold,
            'ready' => $required && $score >= $threshold, 'required_done' => $required];
    }
}
