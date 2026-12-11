<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Services\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Bid / No-Bid scorecard: each criterion rated 0-5 by the bid owner, weighted to a score out of 100, shown to the
 * Go/No-Go approver with the recommendation (70+ Bid, 50-69 Review, below 50 No-Bid). Advisory: management decides.
 */
class Scorecard
{
    /** key => [label, weight, what 5 means] */
    public const CRITERIA = [
        'eligibility' => ['Eligibility', 25, 'We meet every pre-qualification: turnover, similar work, certifications'],
        'capability' => ['Technical fit', 20, 'Core work we do every day, with people free to do it'],
        'competition' => ['Competition', 15, 'Few or weak competitors (5 = little competition)'],
        'margin' => ['Expected margin', 15, 'A healthy margin at a price that can win'],
        'relationship' => ['Client relationship', 10, 'A client we know and who knows us'],
        'risk' => ['Risk', 10, 'Low risk: clear scope, fair terms, reliable payment (5 = low risk)'],
        'timeline' => ['Time to prepare', 5, 'Enough time to prepare a good bid'],
    ];

    /** @return array{0: int, 1: string} score 0-100 and the recommendation */
    public static function score(array $ratings): array
    {
        $sum = 0.0;

        foreach (self::CRITERIA as $k => [, $weight]) {
            $sum += max(0, min(5, (int) ($ratings[$k] ?? 0))) / 5 * $weight;
        }

        $score = (int) round($sum);

        return [$score, self::recommendation($score)];
    }

    public static function recommendation(?int $score): string
    {
        return $score === null ? '' : ($score >= 70 ? 'Bid' : ($score >= 50 ? 'Review' : 'No-Bid'));
    }

    /** @return array<string, string> errors */
    public static function save(object $tender, array $in): array
    {
        $ratings = [];

        foreach (self::CRITERIA as $k => [$label]) {
            $v = $in['rating'][$k] ?? null;

            if ($v === null || $v === '' || !in_array((int) $v, [0, 1, 2, 3, 4, 5], true)) {
                return ["rating.$k" => 'Rate ' . mb_strtolower($label) . ' from 0 to 5.'];
            }

            $ratings[$k] = (int) $v;
        }

        [$score] = self::score($ratings);
        $data = ['ratings' => $ratings, 'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 1000)];
        DB::table('crm_tenders')->where('id', $tender->id)->update(['scorecard' => json_encode($data), 'scorecard_score' => $score,
            'scorecard_by' => user()->id, 'scorecard_at' => now(), 'updated_at' => now()]);
        Audit::event('tender', (int) $tender->id, 'scorecard', 'Bid / No-Bid score ' . $score . ' (' . self::recommendation($score) . ')');

        return [];
    }

    public static function of(object $tender): array
    {
        $data = json_decode((string) $tender->scorecard, true) ?: [];

        return ['ratings' => $data['ratings'] ?? [], 'notes' => $data['notes'] ?? '', 'score' => $tender->scorecard_score !== null ? (int) $tender->scorecard_score : null];
    }
}
