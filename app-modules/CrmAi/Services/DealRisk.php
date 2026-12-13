<?php

namespace AppModules\CrmAi\Services;

use AppModules\CrmOpportunities\Services\Opportunities;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How likely an open deal (opportunity) is to slip, from what the CRM already knows - no AI, so it is free,
 * instant and the same for everyone. 0-100: 60+ high, 30-59 medium, below 30 low; each point has its reason.
 * Added 2026-12-13 (CRM AI phase 2).
 */
class DealRisk
{
    public const HIGH = 60;

    public const MEDIUM = 30;

    /**
     * Risk for many deals at once (rows from Opportunities::query()).
     *
     * @return array<int, array{score: int, level: string, reasons: string[]}> by opportunity id
     */
    public static function many(Collection $deals): array
    {
        if ($deals->isEmpty()) {
            return [];
        }
        $ids = $deals->pluck('id')->all();
        $tz = company()->timezone;
        $today = now($tz)->startOfDay();
        $fmt = company()->date_format;

        $lastActivity = DB::table('crm_activities')->where('subject_type', 'opportunity')->whereIn('subject_id', $ids)->whereNull('deleted_at')
            ->groupBy('subject_id')->selectRaw('subject_id, max(happened_at) as at')->pluck('at', 'subject_id')->all();
        $stageSince = Schema::hasTable('crm_opportunity_progress')
            ? DB::table('crm_opportunity_progress')->whereIn('opportunity_id', $ids)->groupBy('opportunity_id')->selectRaw('opportunity_id, max(created_at) as at')->pluck('at', 'opportunity_id')->all()
            : [];
        $quotes = Schema::hasTable('crm_quotes')
            ? DB::table('crm_quotes')->whereIn('opportunity_id', $ids)->where('is_latest', 1)->whereNull('deleted_at')->orderBy('id')->get()->keyBy('opportunity_id')
            : collect();

        $out = [];
        foreach ($deals as $o) {
            $score = 0;
            $why = [];
            $add = function (int $points, string $reason, array $r = []) use (&$score, &$why) {
                $score += $points;
                $why[] = __($reason, $r);
            };
            $days = fn ($v) => $v ? (int) Carbon::parse($v)->timezone($tz)->startOfDay()->diffInDays($today, false) : null;

            if ($o->next_step_date && $o->next_step_date < $today->toDateString()) {
                $late = $days($o->next_step_date);
                $add($late > 7 ? 25 : 15, 'Next step overdue by :days days.', ['days' => $late]);
            } elseif (!$o->next_step) {
                $add(15, 'No next step set.');
            }

            $last = $lastActivity[$o->id] ?? null;
            $quiet = $days($last ?: $o->created_at);
            if ($quiet !== null && $quiet >= 45) {
                $add(30, 'No contact for :days days.', ['days' => $quiet]);
            } elseif ($quiet !== null && $quiet >= 21) {
                $add(20, 'No contact for :days days.', ['days' => $quiet]);
            }

            if ($o->expected_close_date && $o->expected_close_date < $today->toDateString()) {
                $add(20, 'Expected close date has passed (:date).', ['date' => Carbon::parse($o->expected_close_date)->format($fmt)]);
            }

            $inStage = $days($stageSince[$o->id] ?? $o->created_at);
            if ($inStage !== null && $inStage >= 45) {
                $add(15, 'In the same stage for :days days.', ['days' => $inStage]);
            }

            if ($q = $quotes[$o->id] ?? null) {
                if (in_array($q->status, ['approved', 'sent'], true) && $q->validity_date && $q->validity_date < $today->toDateString()) {
                    $add(15, 'Quote :number validity ended on :date.', ['number' => $q->number, 'date' => Carbon::parse($q->validity_date)->format($fmt)]);
                } elseif ($q->status === 'sent' && $q->sent_at && $days($q->sent_at) >= 14) {
                    $add(10, 'Quote sent :days days ago with no decision yet.', ['days' => $days($q->sent_at)]);
                }
            } elseif (in_array($o->stage, ['propose', 'negotiate'], true)) {
                $add(10, 'At :stage but no quote yet.', ['stage' => __(Opportunities::STAGES[$o->stage][0] ?? $o->stage)]);
            }

            if (!$o->decision_maker_id) {
                $add(10, 'Decision maker not known yet.');
            }
            if ($o->competitor) {
                $add(5, 'Competing with :name.', ['name' => $o->competitor]);
            }

            $score = min(100, $score);
            $out[(int) $o->id] = ['score' => $score, 'level' => self::level($score), 'reasons' => $why];
        }

        return $out;
    }

    public static function of(object $deal): array
    {
        return self::many(collect([$deal]))[(int) $deal->id] ?? ['score' => 0, 'level' => 'low', 'reasons' => []];
    }

    public static function level(int $score): string
    {
        return $score >= self::HIGH ? 'high' : ($score >= self::MEDIUM ? 'medium' : 'low');
    }

    /** Open deals the person may see, riskiest first, with their risk. */
    public static function board(?int $ownerId = null): Collection
    {
        $q = Opportunities::query()->whereIn('o.stage', Opportunities::OPEN);
        \AppModules\CrmOpportunities\Services\OppAccess::scope($q);
        if ($ownerId) {
            $q->where('o.owner_id', $ownerId);
        }
        $deals = $q->get();
        $risk = self::many($deals);

        return $deals->map(fn ($o) => (object) ((array) $o + ['risk' => $risk[(int) $o->id]]))
            ->sortByDesc(fn ($o) => $o->risk['score'] * 1e12 + (float) $o->estimated_value)->values();
    }
}
