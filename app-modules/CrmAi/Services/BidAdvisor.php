<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Leads;
use AppModules\CrmTenders\Services\Scorecard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Bid / no-bid help (phase 2) for the tender's existing scorecard: a suggested 0-5 for each criterion with the reason.
 * Plain: from the CRM's own history (time to the deadline, past tenders with this authority, work done for the client,
 * whether we do this service line). With AI: also reads the tender (its details, and the pasted eligibility / scope
 * text or the uploaded tender PDF) against the company profile (CRM Settings -> AI helpers). Only suggestions:
 * the bid owner sees them in the scorecard, changes what they know better, and saves. Added 2026-12-13.
 */
class BidAdvisor
{
    /** @return array{ratings: array<string, int>, reasons: array<string, string>, summary: string, mode: string, note: ?string} */
    public static function suggest(object $t, string $text = '', ?array $file = null): array
    {
        $plain = self::plain($t);
        $ai = Ai::make();
        $why = $ai->why('bid');
        if ($why === null) {
            try {
                return self::viaAi($ai, $t, $plain, $text, $file);
            } catch (RuntimeException $e) {
                if ($file && trim($text) === '') {
                    throw $e;
                }
                $why = Ai::FAILED;
            }
        } elseif ($file) {
            throw new RuntimeException(__('Reading a photo or PDF needs AI.') . ' ' . __($why) . ' ' . __('Paste the text instead.'));
        }

        return $plain + ['mode' => 'basic', 'note' => $why];
    }

    /** What the CRM's own records say. */
    public static function plain(object $t): array
    {
        $r = [];
        $why = [];
        $cid = (int) company()->id;
        $tz = company()->timezone;

        // time to prepare
        $days = $t->deadline_at ? (int) now($tz)->startOfDay()->diffInDays(Carbon::parse($t->deadline_at)->timezone($tz)->startOfDay(), false) : null;
        $r['timeline'] = $days === null ? 3 : ($days >= 21 ? 5 : ($days >= 14 ? 4 : ($days >= 7 ? 3 : ($days >= 3 ? 2 : ($days >= 0 ? 1 : 0)))));
        $why['timeline'] = $days === null ? __('No deadline given.') : ($days < 0 ? __('The deadline has passed.') : __(':days days to the deadline.', ['days' => $days]));

        // relationship: work done for the client, past results with the authority
        $past = DB::table('crm_tenders')->where('company_id', $cid)->whereNull('deleted_at')->where('id', '!=', $t->id)
            ->where(function ($q) use ($t) {
                $q->when($t->client_id, fn ($q) => $q->orWhere('client_id', $t->client_id))
                    ->when($t->authority, fn ($q) => $q->orWhere('authority', $t->authority));
            })->when(!$t->client_id && !$t->authority, fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw("sum(status = 'awarded') as won, sum(status in ('not_awarded', 'disqualified')) as lost")->first();
        $won = (int) ($past->won ?? 0);
        $lost = (int) ($past->lost ?? 0);
        $projects = $t->client_id && Schema::hasTable('projects') ? DB::table('projects')->where('client_id', $t->client_id)->whereNull('deleted_at')->count() : 0;
        $r['relationship'] = min(5, ($projects > 0 ? 3 : 1) + min(2, $won));
        $why['relationship'] = __(':projects projects done for this client; :won won and :lost lost tenders with them before.', ['projects' => $projects, 'won' => $won, 'lost' => $lost]);

        // competition from past results with them
        $r['competition'] = $won + $lost === 0 ? 3 : (int) round(1 + 4 * $won / ($won + $lost));
        $why['competition'] = $won + $lost === 0 ? __('No past results with this client to judge by.') : __('Won :won of :n past tenders with this client.', ['won' => $won, 'n' => $won + $lost]);
        if ($t->competitor) {
            $r['competition'] = max(0, $r['competition'] - 1);
            $why['competition'] .= ' ' . __('Competing with :name.', ['name' => $t->competitor]);
        }

        // technical fit: a service line we work in
        $lines = Leads::lines();
        $r['capability'] = $t->service_line && isset($lines[$t->service_line]) ? 4 : 2;
        $why['capability'] = $t->service_line && isset($lines[$t->service_line]) ? __(':line is one of our service lines.', ['line' => $lines[$t->service_line]])
            : __('Service line not set or not one of ours.');

        // the rest needs the documents: middle until someone checks
        $r['eligibility'] = 3;
        $why['eligibility'] = __('Check the pre-qualification in the documents (turnover, similar work, certificates).');
        $r['margin'] = 3;
        $why['margin'] = __('Not known yet - depends on our estimate.');
        $r['risk'] = $t->emd_amount && $t->estimated_value && (float) $t->emd_amount > 0.05 * (float) $t->estimated_value ? 2 : 3;
        $why['risk'] = $r['risk'] === 2 ? __('EMD is high for the tender value.') : __('Read the terms (penalties, payment) before rating.');

        [$score, $rec] = Scorecard::score($r);

        return ['ratings' => $r, 'reasons' => $why, 'summary' => __('Suggested score :score (:rec) from the CRM records.', ['score' => $score, 'rec' => __($rec)])];
    }

    private static function viaAi(Ai $ai, object $t, array $plain, string $text, ?array $file): array
    {
        $tz = company()->timezone;
        $profile = trim((string) CrmSettings::get('ai.company_profile', ''));
        $facts = [
            'Title' => $t->title, 'Authority' => $t->authority, 'Type' => $t->type, 'Service line' => Options::label('service_line', $t->service_line),
            'Estimated value' => $t->estimated_value ? $t->currency . ' ' . number_format((float) $t->estimated_value) : null,
            'EMD' => $t->emd_exempt ? 'exempt' : ($t->emd_amount ? number_format((float) $t->emd_amount) : null),
            'Deadline' => $t->deadline_at ? Carbon::parse($t->deadline_at)->timezone($tz)->format('d M Y H:i') : null,
            'Competitor' => $t->competitor, 'Description' => $t->description ? mb_substr($t->description, 0, 3000) : null,
        ];
        $input = collect(array_filter($facts))->map(fn ($v, $k) => $k . ': ' . $v)->implode("\n")
            . "\n\nFrom our CRM records:\n" . collect($plain['reasons'])->map(fn ($v, $k) => '- ' . $k . ': ' . $v . ' (rule rating ' . $plain['ratings'][$k] . ')')->implode("\n")
            . "\n\nOur company profile:\n" . ($profile !== '' ? mb_substr($profile, 0, 4000) : '(not given - say eligibility cannot be checked without it)')
            . (trim($text) !== '' ? "\n\nFrom the tender document:\n" . mb_substr($text, 0, 20000) : '');

        $props = [];
        foreach (Scorecard::CRITERIA as $k => $c) {
            $props[$k] = ['type' => 'object', 'additionalProperties' => false, 'required' => ['rating', 'reason'],
                'properties' => ['rating' => ['type' => 'integer'], 'reason' => ['type' => 'string']]];
        }
        $props['summary'] = ['type' => 'string'];
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
        $criteria = collect(Scorecard::CRITERIA)->map(fn ($c, $k) => $k . ' (' . $c[0] . ', weight ' . $c[1] . '): 5 = ' . $c[2])->implode("\n");
        $lang = ['te' => 'Telugu', 'hi' => 'Hindi'][app()->getLocale()] ?? 'English';

        $d = $ai->json('bid', 'You help a bid team decide whether to bid for a tender. Rate each criterion 0-5 from the facts, the CRM records and the tender text; '
            . 'where nothing is known keep the rule rating. Never invent facts. Each reason one short sentence in ' . $lang . ' naming the fact used '
            . '(e.g. the turnover asked vs ours). summary: one or two sentences: bid or not and the main reason.' . "\nCriteria:\n" . $criteria,
            $input, $schema, $file, 2500);

        $ratings = [];
        $reasons = [];
        foreach (Scorecard::CRITERIA as $k => $c) {
            $v = $d[$k]['rating'] ?? null;
            $ratings[$k] = is_numeric($v) ? max(0, min(5, (int) $v)) : $plain['ratings'][$k];
            $reasons[$k] = mb_substr(trim((string) ($d[$k]['reason'] ?? '')), 0, 300) ?: $plain['reasons'][$k];
        }

        return ['ratings' => $ratings, 'reasons' => $reasons, 'summary' => mb_substr(trim((string) ($d['summary'] ?? '')), 0, 500), 'mode' => 'ai', 'note' => null];
    }
}
