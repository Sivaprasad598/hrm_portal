<?php

namespace AppModules\CrmLeads\Services;

use Illuminate\Support\Facades\DB;

/** The GIS / Tekla / Revit requirement questions (Support/questionnaire.php) and a lead's answers. */
class Questionnaire
{
    protected static ?array $questions = null;

    /** line => [key => [label, type, options, gate]] */
    public static function all(): array
    {
        return self::$questions ??= require __DIR__ . '/../Support/questionnaire.php';
    }

    public static function for(string $line): array
    {
        return self::all()[$line] ?? [];
    }

    /** The lines a lead asks about: its own, or each of "multiple". */
    public static function linesOf(object|array $lead): array
    {
        $lead = (object) $lead;

        if (($lead->service_line ?? '') === 'multiple') {
            return array_values(array_intersect(array_filter(explode(',', (string) ($lead->service_lines ?? ''))), array_keys(self::all())));
        }

        return isset(self::all()[$lead->service_line ?? '']) ? [$lead->service_line] : [];
    }

    /** @return array<string, array<string, mixed>> line => key => value (arrays for multi-select) */
    public static function answers(int $leadId): array
    {
        $out = [];

        foreach (DB::table('crm_lead_answers')->where('lead_id', $leadId)->get() as $a) {
            $value = $a->value;
            $decoded = json_decode((string) $value, true);
            $out[$a->line][$a->question] = is_array($decoded) ? $decoded : $value;
        }

        return $out;
    }

    /**
     * Clean the posted answers of the given lines (answers[line][key]); unknown keys / options are dropped.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function clean(array $posted, array $lines): array
    {
        $out = [];

        foreach ($lines as $line) {
            foreach (self::for($line) as $key => [$label, $type, $options]) {
                $value = $posted[$line][$key] ?? null;

                $value = match ($type) {
                    'multi' => array_values(array_intersect((array) $value, $options)),
                    'select' => in_array($value, $options, true) ? $value : null,
                    'number' => is_numeric($value) ? (float) $value : null,
                    'bool' => $value === null || $value === '' ? null : ((string) $value === '1' ? '1' : '0'),
                    'date' => self::date($value),
                    default => ($v = trim((string) $value)) === '' ? null : mb_substr($v, 0, $type === 'long' ? 4000 : 255),
                };

                if ($value !== null && $value !== []) {
                    $out[$line][$key] = $value;
                }
            }

            // asked for among the deliverables: the two questions about these drawings are answered with it (SRS 3.3)
            foreach (['Fabrication' => 'fabrication_drawings', 'Erection' => 'erection_drawings'] as $drawing => $key) {
                if ($line === 'tekla' && !isset($out[$line][$key]) && in_array($drawing, $out[$line]['deliverables'] ?? [], true)) {
                    $out[$line][$key] = 'Yes';
                }
            }
        }

        return $out;
    }

    /** Replace a lead's answers for these lines. */
    public static function save(int $leadId, array $answers, array $lines): void
    {
        DB::table('crm_lead_answers')->where('lead_id', $leadId)->whereIn('line', $lines)->delete();
        $rows = [];

        foreach ($answers as $line => $values) {
            foreach ($values as $key => $value) {
                $rows[] = ['lead_id' => $leadId, 'line' => $line, 'question' => $key,
                    'value' => is_array($value) ? json_encode(array_values($value)) : (string) $value, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        if ($rows) {
            DB::table('crm_lead_answers')->insert($rows);
        }
    }

    /** How many questions of the lines are answered ("12 of 32"). */
    public static function progress(array $answers, array $lines): array
    {
        $total = 0;
        $done = 0;

        foreach ($lines as $line) {
            $total += count(self::for($line));
            $done += count($answers[$line] ?? []);
        }

        return [$done, $total];
    }

    public static function show($value, string $type): string
    {
        if (is_array($value)) {
            return implode(', ', $value);
        }

        if ($type === 'bool') {
            return $value === '1' ? 'Yes' : 'No';
        }

        if ($type === 'number' && is_numeric($value)) {
            return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
        }

        return (string) $value;
    }

    protected static function date($value): ?string
    {
        try {
            return $value ? \Carbon\Carbon::parse($value)->toDateString() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
