<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Quote helper (phase 2), on the quote builder:
 *  - rates(): what we charged before for the same kind of work (approved / sent / accepted quotes, same service line
 *    first): per service the usual (median) rate, the range, how often, the last use - one click adds the line;
 *    the builder warns when a rate is far from the usual one;
 *  - write(): the introduction, line descriptions and terms - by AI from the deal, its lead's requirement and the
 *    lines; without AI a plain introduction. Nothing is saved: the text goes into the form to check.
 * Added 2026-12-13.
 */
class QuoteHelper
{
    public const DONE = ['approved', 'sent', 'accepted'];

    /** @return array<int, array{service: string, unit: ?string, sac: ?string, rate: float, low: float, high: float, n: int, last: string, description: ?string, same_line: bool}> */
    public static function rates(object $o, int $limit = 25): array
    {
        $rows = DB::table('crm_quote_lines as l')->join('crm_quotes as q', 'q.id', '=', 'l.quote_id')
            ->join('crm_opportunities as o', 'o.id', '=', 'q.opportunity_id')
            ->where('q.company_id', company()->id)->whereNull('q.deleted_at')->whereIn('q.status', self::DONE)->where('q.currency', $o->currency)
            ->where('q.opportunity_id', '!=', $o->id)->where('l.rate', '>', 0)
            ->orderByDesc('q.id')->limit(2000)
            ->get(['l.service', 'l.unit', 'l.sac', 'l.rate', 'l.description', 'q.created_at', 'o.service_line']);

        $groups = [];
        foreach ($rows as $r) {
            $key = mb_strtolower(preg_replace('/\s+/', ' ', trim($r->service))) . '|' . ($r->unit ?? '');
            $g = &$groups[$key];
            $g ??= ['service' => trim($r->service), 'unit' => $r->unit, 'sac' => $r->sac, 'rates' => [], 'last' => (string) $r->created_at,
                'description' => $r->description, 'same_line' => false];
            $g['rates'][] = (float) $r->rate;
            $g['same_line'] = $g['same_line'] || ($r->service_line && $r->service_line === $o->service_line);
            unset($g);
        }

        $out = [];
        foreach ($groups as $g) {
            sort($g['rates']);
            $n = count($g['rates']);
            $mid = intdiv($n, 2);
            $median = $n % 2 ? $g['rates'][$mid] : ($g['rates'][$mid - 1] + $g['rates'][$mid]) / 2;
            $out[] = ['service' => $g['service'], 'unit' => $g['unit'], 'unit_label' => $g['unit'] ? Options::label('unit', $g['unit']) : null, 'sac' => $g['sac'],
                'rate' => round($median, 2), 'low' => $g['rates'][0], 'high' => $g['rates'][$n - 1], 'n' => $n,
                'last' => substr($g['last'], 0, 10), 'description' => $g['description'] ? mb_substr($g['description'], 0, 400) : null, 'same_line' => $g['same_line']];
        }
        usort($out, fn ($a, $b) => [$b['same_line'], $b['n']] <=> [$a['same_line'], $a['n']]);

        return array_slice($out, 0, $limit);
    }

    /**
     * Introduction, a description for each line, and terms.
     *
     * @param  array<int, array{service: string, description: ?string, qty: mixed, unit: ?string}>  $lines
     * @return array{intro: string, descriptions: array<int, string>, notes: string, mode: string, note: ?string}
     */
    public static function write(object $o, array $lines): array
    {
        $lead = $o->lead_id ? DB::table('crm_leads')->where('id', $o->lead_id)->first() : null;
        $client = $o->client_name ?: ($lead->company_name ?? 'the client');
        $line = Options::label('service_line', $o->service_line) ?: 'the work';
        $plainIntro = 'Thank you for the opportunity to quote for ' . $o->name . '. Please find below our commercial proposal for the '
            . $line . ' work for ' . $client . ', based on our discussions.';
        $ai = Ai::make();
        $why = $ai->why('quote');
        if ($why === null) {
            try {
                $text = 'Deal: ' . $o->name . "\nClient: " . $client . "\nService line: " . $line
                    . ($o->description ? "\nAbout the deal: " . mb_substr($o->description, 0, 1500) : '')
                    . ($lead && $lead->description ? "\nClient's requirement: " . mb_substr($lead->description, 0, 1500) : '')
                    . "\nLines:\n" . collect($lines)->map(fn ($l, $i) => $i . '. ' . $l['service'] . ' (' . ($l['qty'] ?? 1) . ' ' . ($l['unit'] ?? '') . ')'
                        . (trim((string) ($l['description'] ?? '')) !== '' ? ' - now: ' . $l['description'] : ''))->implode("\n");
                $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['intro', 'descriptions', 'notes'], 'properties' => [
                    'intro' => ['type' => 'string'], 'notes' => ['type' => 'string'],
                    'descriptions' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['line', 'text'],
                        'properties' => ['line' => ['type' => 'integer'], 'text' => ['type' => 'string']]]]]];
                $d = $ai->json('quote', 'You help a salesperson of ' . (company()->company_name ?? 'our company') . ' (GIS, survey, CAD / BIM and engineering services) word a quotation. '
                    . 'Use only the facts given; never invent prices, dates, quantities or promises. The client reads this: leave out our own remarks about them (budget, chances, competitors). English, plain and professional. '
                    . 'intro: 2-3 sentences addressed to the client about this work. descriptions: for each line number, 1-2 sentences on what is delivered '
                    . '(scope, deliverable format) - only for lines without a good description. notes: 4-6 short standard terms as "- " lines '
                    . '(scope assumptions, client inputs needed, what is not included, validity, revisions) - no payment percentages or prices.', $text, $schema, null, 1500);
                $desc = [];
                foreach ((array) ($d['descriptions'] ?? []) as $x) {
                    if (isset($x['line'], $x['text']) && array_key_exists((int) $x['line'], $lines) && trim((string) $x['text']) !== '') {
                        $desc[(int) $x['line']] = mb_substr(trim((string) $x['text']), 0, 1000);
                    }
                }

                return ['intro' => mb_substr(trim((string) ($d['intro'] ?? '')) ?: $plainIntro, 0, 2000), 'descriptions' => $desc,
                    'notes' => mb_substr(trim((string) ($d['notes'] ?? '')), 0, 3000), 'mode' => 'ai', 'note' => null];
            } catch (RuntimeException $e) {
                $why = Ai::FAILED;
            }
        }
        // plain: the introduction, and each empty description from the last time we quoted that service
        $known = collect(self::rates($o, 200))->keyBy(fn ($r) => mb_strtolower($r['service']));
        $desc = [];
        foreach ($lines as $i => $l) {
            if (trim((string) ($l['description'] ?? '')) === '' && ($k = $known[mb_strtolower(trim((string) $l['service']))] ?? null) && $k['description']) {
                $desc[$i] = $k['description'];
            }
        }

        return ['intro' => $plainIntro, 'descriptions' => $desc, 'notes' => '', 'mode' => 'basic', 'note' => $why];
    }
}
