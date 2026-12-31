<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Services\Access\SystemAccounts;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Celebrations in the app (2026-12-31): colleagues' birthdays and work anniversaries in the coming
 * days, as the website's dashboard lists them (names, photo, division; no birth year, no age).
 */
class CelebrationsController extends MobileController
{
    public function index(Request $request)
    {
        $request->validate(['days' => 'nullable|integer|between:1,31']);

        $tz = $this->tz();
        $today = now($tz)->startOfDay();
        $span = (int) ($request->days ?: 7);
        $days = [];

        for ($i = 0; $i < $span; $i++) {
            $days[$today->copy()->addDays($i)->format('m-d')] = $i;
        }

        $rows = DB::table('employee_details as e')->join('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('teams as t', 't.id', '=', 'e.department_id')
            ->where('u.status', 'active')
            ->whereNotIn('u.id', SystemAccounts::hidden())
            ->where(fn ($q) => $q->whereIn(DB::raw("DATE_FORMAT(e.date_of_birth, '%m-%d')"), array_keys($days))
                ->orWhereIn(DB::raw("DATE_FORMAT(e.joining_date, '%m-%d')"), array_keys($days)))
            ->get(['u.id', 'u.name', 'u.image', 'e.date_of_birth', 'e.joining_date', 't.team_name']);

        $me = (int) $this->me()->id;
        $photos = \App\Models\User::withoutGlobalScopes()->whereIn('id', $rows->pluck('id')->all() ?: [0])->get(['id', 'image', 'email'])->keyBy('id');
        $out = [];

        foreach ($rows as $row) {
            if (SystemAccounts::is((int) $row->id)) {
                continue;
            }

            $base = ['id' => (int) $row->id, 'name' => $row->name, 'photo_url' => $photos[$row->id]?->image_url, 'division' => $row->team_name, 'is_me' => (int) $row->id === $me];

            if ($row->date_of_birth && isset($days[$mmdd = Carbon::parse($row->date_of_birth)->format('m-d')])) {
                $out[] = $base + ['type' => 'birthday', 'what' => 'Birthday', 'years' => null, 'date' => $this->dateIn($today, $days[$mmdd]), 'in_days' => $days[$mmdd]];
            }

            if ($row->joining_date && isset($days[$mmdd = Carbon::parse($row->joining_date)->format('m-d')])) {
                $joined = Carbon::parse($row->joining_date);
                $on = $today->copy()->addDays($days[$mmdd]);
                $years = $on->year - $joined->year;

                if ($years >= 1) {
                    $out[] = $base + ['type' => 'work_anniversary', 'what' => $years . ' ' . ($years === 1 ? 'year' : 'years') . ' at work', 'years' => $years,
                        'date' => $on->toDateString(), 'in_days' => $days[$mmdd]];
                }
            }
        }

        usort($out, fn ($a, $b) => [$a['in_days'], $a['type'], $a['name']] <=> [$b['in_days'], $b['type'], $b['name']]);

        return $this->ok([
            'from' => $today->toDateString(),
            'to' => $today->copy()->addDays($span - 1)->toDateString(),
            'today' => array_values(array_filter($out, fn ($c) => $c['in_days'] === 0)),
            'upcoming' => array_values(array_filter($out, fn ($c) => $c['in_days'] > 0)),
        ]);
    }

    private function dateIn(Carbon $today, int $in): string
    {
        return $today->copy()->addDays($in)->toDateString();
    }
}
