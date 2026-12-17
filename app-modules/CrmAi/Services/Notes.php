<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\FitScore;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Support\Facades\DB;

/**
 * "Tidy up" on "How did it go?": rough call / meeting notes become a clean summary, the outcome, the next step and its
 * date - and, for a lead, the facts the notes changed (budget, decision date, decision maker, value...) offered as
 * ticks to apply to the lead. Without AI: the notes tidied, the next step and date found by words ("will send ... by
 * Friday"), an amount found.
 */
class Notes
{
    /** Lead fields the notes may update, with their list (null = free text / date / number). */
    public const UPDATES = [
        'budget_status' => ['Budget status', 'budget_status'],
        'estimated_value' => ['Estimated value', null],
        'currency' => ['Currency', 'currency'],
        'expected_decision_date' => ['Expected decision date', null],
        'expected_timeline' => ['Expected timeline', 'expected_timeline'],
        'decision_maker_name' => ['Decision maker', null],
        'decision_maker_title' => ['Decision maker designation', null],
        'procurement_type' => ['Procurement type', 'procurement_type'],
        'competitor' => ['Competitor / incumbent', null],
        'preferred_meeting_date' => ['Preferred meeting date', null],
        'rating' => ['Rating', 'lead_rating'],
    ];

    /**
     * @return array{summary: string, outcome: ?string, next_action: ?string, next_action_date: ?string, updates: array, mode: string, note: ?string}
     */
    public static function tidy(string $notes, ?object $lead): array
    {
        $notes = trim($notes);
        $ai = Ai::make();
        $why = $ai->why('tidy');
        if ($why === null) {
            try {
                return self::tidyAi($ai, $notes, $lead);
            } catch (\RuntimeException $e) {
                $why = Ai::FAILED;
            }
        }
        {
            $out = ['summary' => Basic::tidy($notes), 'outcome' => null, 'next_action' => Basic::nextStep($notes), 'next_action_date' => Basic::date($notes), 'updates' => [], 'mode' => 'basic', 'note' => $why];
            if ($lead && ($amount = Basic::amount($notes)) && (float) $lead->estimated_value !== $amount) {
                $out['updates'][] = self::change($lead, 'estimated_value', $amount);
            }
            $out['updates'] = array_values(array_filter($out['updates']));

            return $out;
        }
    }

    private static function tidyAi(Ai $ai, string $notes, ?object $lead): array
    {
        $s = ['type' => ['string', 'null']];
        $props = ['summary' => ['type' => 'string'], 'outcome' => self::enum(array_keys(Options::pairs('activity_outcome'))), 'next_action' => $s, 'next_action_date' => $s];
        if ($lead) {
            foreach (self::UPDATES as $k => [, $list]) {
                $props[$k] = $list ? self::enum(array_keys(Options::pairs($list))) : ($k === 'estimated_value' ? ['type' => ['number', 'null']] : $s);
            }
        }
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];

        $tz = company()->timezone;
        $lists = collect(['outcome' => 'activity_outcome'] + ($lead ? collect(self::UPDATES)->filter(fn ($u) => $u[1])->map(fn ($u) => $u[1])->all() : []))
            ->map(fn ($list, $f) => $f . ': ' . collect(Options::pairs($list))->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; '))->implode("\n");
        $known = $lead ? "\nWhat the lead says now: " . json_encode(collect(self::UPDATES)->keys()->mapWithKeys(fn ($k) => [$k => $lead->{$k} ?? null])->all(), JSON_UNESCAPED_UNICODE) : '';

        $instructions = 'You tidy a salesperson\'s rough notes of a call, meeting or message with a client. Keep every fact; add none. '
            . 'summary: clear, short sentences (or "- " lines for several points) in English, names and numbers kept. '
            . 'outcome: from the list, or null. next_action: the next step "we" take, short (e.g. "Send revised proposal"), or null. '
            . 'next_action_date: when it is due, YYYY-MM-DD; today is ' . now($tz)->format('l j F Y') . '; relative dates turned into dates. '
            . ($lead ? 'The other fields: only what the notes newly say (null when they do not say it or it is the same as now). '
                . 'Amounts as plain numbers (1 lakh = 100000, 1 crore = 10000000). Dates YYYY-MM-DD.' : '')
            . "\nLists (answer with the key, left of =):\n" . $lists . $known;

        $d = $ai->json('tidy', $instructions, $notes, $schema);
        $date = isset($d['next_action_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['next_action_date']) && $d['next_action_date'] >= now($tz)->toDateString() ? $d['next_action_date'] : null;
        $out = [
            'summary' => mb_substr(trim((string) ($d['summary'] ?? '')) ?: Basic::tidy($notes), 0, 4000),
            'outcome' => !empty($d['outcome']) && Options::find('activity_outcome', (string) $d['outcome']) ? (string) $d['outcome'] : null,
            'next_action' => !empty($d['next_action']) ? mb_substr(trim((string) $d['next_action']), 0, 191) : null,
            'next_action_date' => $date,
            'updates' => [], 'mode' => 'ai', 'note' => null,
        ];
        if ($lead) {
            foreach (self::UPDATES as $k => $u) {
                if (array_key_exists($k, $d) && $d[$k] !== null && $d[$k] !== '') {
                    $out['updates'][] = self::change($lead, $k, $d[$k]);
                }
            }
            $out['updates'] = array_values(array_filter($out['updates']));
        }

        return $out;
    }

    /** One offered change, checked; null when it is not valid or not a change. */
    public static function change(object $lead, string $field, $value): ?array
    {
        if (!isset(self::UPDATES[$field])) {
            return null;
        }
        [$label, $list] = self::UPDATES[$field];
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '') {
            return null;
        }
        if ($list && !Options::find($list, $value)) {
            return null;
        }
        if ($field === 'estimated_value') {
            if (!is_numeric($value) || (float) $value <= 0) {
                return null;
            }
            $value = (string) round((float) $value, 2);
            if ((float) $lead->estimated_value === (float) $value) {
                return null;
            }
        } elseif (in_array($field, ['expected_decision_date', 'preferred_meeting_date'], true)) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || $value < now(company()->timezone)->toDateString()) {
                return null;
            }
        } else {
            $value = mb_substr($value, 0, $field === 'competitor' ? 191 : 150);
        }
        $now = $lead->{$field} ?? null;
        if ((string) $now === $value) {
            return null;
        }
        $show = fn ($v) => $v === null || $v === '' ? '—' : ($list ? (Options::label($list, (string) $v) ?? $v)
            : ($field === 'estimated_value' ? \AppModules\Crm\Support\Money::num((float) $v, 0) : (preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? \Carbon\Carbon::parse($v)->format(company()->date_format) : $v)));

        return ['field' => $field, 'label' => $label, 'value' => $value, 'from' => $show($now), 'to' => $show($value)];
    }

    /**
     * Apply ticked changes to a lead (each checked again), with the audit trail and the fit score refreshed.
     *
     * @return array<int, string> labels of what changed
     */
    public static function apply(object $lead, array $changes): array
    {
        $set = [];
        $labels = [];
        foreach ($changes as $field => $value) {
            if ($c = self::change($lead, (string) $field, $value)) {
                $set[$c['field']] = $c['value'];
                $labels[] = $c['label'];
            }
        }
        if (!$set) {
            return [];
        }
        if (isset($set['estimated_value']) && !$lead->currency && !isset($set['currency'])) {
            $set['currency'] = \AppModules\Crm\Support\CrmSettings::get('default_currency', 'INR');
        }
        DB::transaction(function () use ($lead, $set) {
            $before = DB::table('crm_leads')->where('id', $lead->id)->lockForUpdate()->first();
            DB::table('crm_leads')->where('id', $lead->id)->update($set + ['updated_by' => user()?->id, 'updated_at' => now()]);
            Audit::changes('lead', (int) $lead->id, $before, $set, array_keys($set), 'From the call notes');
            FitScore::refresh((int) $lead->id);
        });

        return $labels;
    }

    private static function enum(array $keys): array
    {
        $keys = array_values(array_map('strval', $keys));

        return $keys ? ['type' => ['string', 'null'], 'enum' => array_merge($keys, [null])] : ['type' => ['string', 'null']];
    }
}
