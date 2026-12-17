<?php

namespace AppModules\CrmAi\Services;

use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Call first": which open leads deserve a call today, from what the CRM already knows - no AI, so it is free,
 * instant and the same for everyone. 0-100 (60+ call today, 35-59 this week, below that later); every point has its
 * reason. It uses the lead's fit score and adds timing: a fresh enquiry, a follow-up due, a decision date coming,
 * a recent good conversation, the value - and takes points off a lead going cold. Added 2026-12-14 (CRM AI phase 4).
 */
class LeadPriority
{
    public const HOT = 60;

    public const WARM = 35;

    public const OPEN = ['new', 'researching', 'contacted', 'qualified', 'nurture', 'returned'];

    /** Sources where the client came to us (they expect a quick answer). */
    public const INBOUND = ['website_enquiry', 'email_enquiry', 'referral_client', 'referral_partner', 'existing_client_new_project', 'existing_client_new_division', 'whatsapp_card'];

    /**
     * @return array<int, array{score: int, level: string, reasons: string[]}> by lead id
     */
    public static function many(Collection $leads): array
    {
        if ($leads->isEmpty()) {
            return [];
        }
        $ids = $leads->pluck('id')->all();
        $tz = company()->timezone;
        $today = now($tz)->startOfDay();
        $fmt = company()->date_format;

        $acts = DB::table('crm_activities')->where('subject_type', 'lead')->whereIn('subject_id', $ids)->whereNull('deleted_at')
            ->groupBy('subject_id')->selectRaw("subject_id, max(happened_at) as last_at, count(*) as n, max(case when outcome = 'positive' then happened_at end) as good_at")
            ->get()->keyBy('subject_id');

        $out = [];
        foreach ($leads as $l) {
            $score = 0;
            $why = [];
            $add = function (int $points, string $reason, array $r = []) use (&$score, &$why) {
                $score += $points;
                $why[] = __($reason, $r);
            };
            $days = fn ($v) => $v ? (int) Carbon::parse($v)->timezone($tz)->startOfDay()->diffInDays($today, false) : null;
            $a = $acts[$l->id] ?? null;

            // how good a lead it is (the lead's own fit score, up to 30)
            $fit = (int) ($l->fit_score ?? 0);
            if ($fit > 0) {
                $add((int) round(min(100, $fit) * 0.3), 'Fit score :fit.', ['fit' => $fit]);
            }
            if (($l->rating ?? null) === 'hot') {
                $add(10, 'Marked hot.');
            }

            // a new enquiry nobody has spoken to yet
            $age = $days($l->created_at);
            if (!$a && $age !== null && $age <= 3 && in_array($l->source, self::INBOUND, true)) {
                $add(25, 'New enquiry (:days days old) and not contacted yet - call within the day.', ['days' => max(0, $age)]);
            } elseif (!$a && $l->status === 'new') {
                $add(10, 'Not contacted yet.');
            } elseif (in_array($l->source, self::INBOUND, true)) {
                $add(5, 'The client came to us.');
            }

            // the follow-up the owner promised
            if ($l->next_action_date) {
                $d = $days($l->next_action_date);
                if ($d > 0) {
                    $add(15, 'Follow-up overdue by :days days.', ['days' => $d]);
                } elseif ($d === 0) {
                    $add(12, 'Follow-up due today.');
                }
            }

            // the client's own timing
            if ($l->expected_decision_date) {
                $left = -$days($l->expected_decision_date);
                if ($left >= 0 && $left <= 30) {
                    $add(12, 'Client decides by :date.', ['date' => Carbon::parse($l->expected_decision_date)->format($fmt)]);
                }
            }
            if ($l->preferred_meeting_date && $l->preferred_meeting_date >= $today->toDateString() && $days($l->preferred_meeting_date) >= -7) {
                $add(8, 'Wants to meet on :date.', ['date' => Carbon::parse($l->preferred_meeting_date)->format($fmt)]);
            }
            if ($a && $a->good_at && $days($a->good_at) <= 14) {
                $add(10, 'Good conversation :days days ago.', ['days' => max(0, $days($a->good_at))]);
            }

            // the money
            $value = (float) ($l->estimated_value ?? 0);
            if ($value >= 5000000) {
                $add(12, 'Big value (:value).', ['value' => \AppModules\Crm\Support\Money::num($value)]);
            } elseif ($value >= 1000000) {
                $add(8, 'Good value (:value).', ['value' => \AppModules\Crm\Support\Money::num($value)]);
            }
            if (($l->budget_status ?? null) === 'confirmed') {
                $add(6, 'Budget confirmed.');
            }

            // going cold
            $quiet = $a ? $days($a->last_at) : null;
            if ($quiet !== null && $quiet >= 30) {
                $add(-10, 'No contact for :days days - going cold.', ['days' => $quiet]);
            }
            if ($l->status === 'nurture') {
                $add(-15, 'In nurture until :date.', ['date' => $l->recheck_date ? Carbon::parse($l->recheck_date)->format($fmt) : '--']);
            }

            $score = max(0, min(100, $score));
            $out[(int) $l->id] = ['score' => $score, 'level' => self::level($score), 'reasons' => $why];
        }

        return $out;
    }

    public static function of(object $lead): array
    {
        return self::many(collect([$lead]))[(int) $lead->id] ?? ['score' => 0, 'level' => 'later', 'reasons' => []];
    }

    public static function level(int $score): string
    {
        return $score >= self::HOT ? 'today' : ($score >= self::WARM ? 'week' : 'later');
    }

    public const LEVELS = ['today' => 'Call today', 'week' => 'This week', 'later' => 'Later'];

    /** Open leads the person may see (owned by $ownerId when given), the ones to call first on top. */
    public static function board(?int $ownerId = null, int $limit = 60): Collection
    {
        $q = Leads::query()->whereIn('l.status', self::OPEN);
        LeadAccess::scope($q);
        if ($ownerId) {
            $q->where('l.owner_id', $ownerId);
        }
        $leads = $q->get();
        $score = self::many($leads);

        return $leads->map(fn ($l) => (object) ((array) $l + ['priority' => $score[(int) $l->id]]))
            ->sortByDesc(fn ($l) => $l->priority['score'] * 1e12 + (float) $l->estimated_value)->take($limit)->values();
    }
}
