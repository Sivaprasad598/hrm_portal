<?php

namespace App\Services\Attendance;

use App\Helper\LeaveHelper;
use App\Models\EmployeeLeaveQuota;
use App\Models\LeaveType;
use App\Models\User;
use App\Scopes\ActiveScope;
use App\Services\Leaves\EarnedLeavePolicy;
use App\Services\Payroll\OtBank;
use App\Services\Payroll\OtCover;
use App\Services\Payroll\PayPeriod;
use Carbon\Carbon;
use RuntimeException;

/**
 * "L" in the Arowana sheet: one more day off in a month whose CL and SL are used. The sheet does not
 * say how it is paid, so the review lists those days with the employee's OT and leave balance and HR
 * ticks one for each day: OT (a day's hours from the OT balance), leave (CL, SL, EL), or neither = LOP.
 *
 * Nothing is chosen for HR. The monthly limit of a leave type does not stop it here (that is what L
 * is for); its balance does.
 */
trait SettlesLeaveDays
{
    /** The marks a sheet may use besides P, 0.5, A and the days off: the leave codes, and L. */
    public function marks(): array
    {
        $codes = array_keys($this->leaveTypes());

        return $this->takesL() ? array_merge($codes, ['L']) : $codes;
    }

    /** L is read when there is an LOP type to keep it under, and no leave type has the code L itself. */
    protected function takesL(): bool
    {
        return isset($this->leaveTypes()['LOP']) && !isset($this->leaveTypes()['L']);
    }

    /**
     * The L days HR has to settle, and what each of those employees has left.
     *
     * @param array $leaves the leave days this sheet adds already (they use the same balance)
     * @return array{0: array, 1: array} the list for the review, and the L days that are settled already
     */
    protected function planSettle(array $wanted, array $leaves, array $locks, PayPeriod $cycle, callable $problem): array
    {
        $days = [];
        $people = [];
        $same = [];
        $users = User::withoutGlobalScope(ActiveScope::class)->with('roles', 'employeeDetail')
            ->whereIn('id', array_unique(array_map(fn ($w) => (int) $w['employee']->id, $wanted)))->get()->keyBy('id');
        $covered = OtCover::ofLeaves(array_merge(...array_map(fn ($w) => array_map(fn ($l) => (int) $l->id, $w['leave']), $wanted) ?: [[]]));

        foreach ($wanted as $w) {
            [$employee, $date, $line] = [$w['employee'], $w['date'], $w['line']];
            $userId = (int) $employee->id;
            $person = $users[$userId] ?? null;
            $refuse = fn ($why) => $problem($line, (string) $employee->code, $date, 'L: ' . $why);
            $there = $w['leave'][0] ?? null;

            if ($there && count($w['leave']) === 1 && $there->status === 'approved' && $there->duration !== 'half day') {
                $same[] = ['line' => $line, 'code' => (string) $employee->code, 'name' => $employee->name, 'date' => $date,
                    'type_code' => isset($covered[(int) $there->id]) ? 'OT' : strtoupper(trim((string) $there->code)), 'type' => $there->type_name];
            } elseif (self::isLocked($locks, $userId, $date)) {
                $refuse('the payslip for ' . $cycle->describe() . ' is already approved for ' . $employee->name);
            } elseif ($there) {
                $refuse($there->type_name . ' leave (' . $there->status . ($there->duration === 'half day' ? ', half day' : '')
                    . ') is already on this day: approve, change or cancel it in Leave Requests first');
            } elseif (!$person || !$this->employed($employee, $date)) {
                $refuse('not employed on this day');
            } elseif ($this->isOff($person, $employee, $date)) {
                $refuse('a day off or holiday for ' . $employee->name . ', so no leave is needed');
            } else {
                $people[$userId] ??= $this->cover($person, $employee, $leaves, $cycle);
                $current = $w['current'];
                $days[$userId . '_' . $date] = ['line' => $line, 'user_id' => $userId, 'company_id' => (int) $employee->company_id,
                    'code' => (string) $employee->code, 'name' => $employee->name, 'date' => $date,
                    'from' => $current ? $this->markOf($current) . ' ' . $current['in'] . '–' . ($current['out'] ?? 'no clock-out') : null];
            }
        }

        return [['days' => $days, 'people' => $people], $same];
    }

    /** What one employee can cover a day with: OT hours, and each paid leave type with what is left of it. */
    protected function cover(User $person, object $employee, array $leaves, PayPeriod $cycle): array
    {
        $userId = (int) $person->id;
        $companyId = (int) $employee->company_id;
        $ot = new OtCover();
        $types = [];

        foreach (LeaveType::whereIn('id', array_map(fn ($t) => (int) $t->id, $this->leaveTypes()))->orderBy('id')->get() as $type) {
            $code = strtoupper(trim((string) $type->code));

            if ($code === 'LOP' || !$type->paid) {
                continue;
            }

            $earned = new EarnedLeavePolicy($companyId);
            $why = null;
            $left = null;   // null: no limit

            if ($earned->isEarnedLeave((int) $type->id) && !$earned->canUse($userId)) {
                $why = $earned->refusal($userId);
            } elseif (!$type->leaveTypeCondition($type, $person)) {
                $why = __('Not allowed now (probation, notice or the leave type\'s own rules)');
            }

            if ($type->over_utilization === 'not_allowed' && !$type->isUnlimited()) {
                $quota = EmployeeLeaveQuota::where('user_id', $userId)->where('leave_type_id', $type->id)->first();
                $left = $quota ? (float) LeaveHelper::effectiveLeavesRemaining($quota, $type, company(), $person) : 0.0;
                $left -= count(array_filter($leaves, fn ($l) => (int) $l['user_id'] === $userId && (int) $l['type_id'] === (int) $type->id));
                $left = max(0.0, $left);
            }

            $types[(int) $type->id] = ['code' => $code, 'name' => $type->type_name, 'left' => $left, 'why' => $why];
        }

        $why = $ot->refusal($userId, $companyId, $cycle);

        return ['ot' => $ot->free($userId), 'ot_why' => $why, 'hours' => (new OtBank())->dayHours($companyId), 'types' => $types];
    }

    /**
     * HR's ticks as leave days to save with the rest: 'ot', a leave type's id, or nothing (LOP).
     *
     * @param array<string, mixed> $choices "user_date" => choice
     */
    public function settle(array $preview, array $choices): array
    {
        $lop = $this->leaveTypes()['LOP'] ?? null;
        $people = $preview['settle']['people'] ?? [];

        foreach ($preview['settle']['days'] ?? [] as $key => $day) {
            $choice = (string) ($choices[$key] ?? '');
            $mine = &$people[$day['user_id']];
            $who = $day['name'] . ', ' . Carbon::parse($day['date'])->format('d M');
            $entry = $day + ['pending' => null, 'l' => true, 'type_id' => (int) $lop->id, 'type_code' => 'LOP', 'type' => $lop->type_name, 'paid' => 0, 'ot' => 0.0];

            if ($choice === 'ot') {
                if ($mine['ot_why'] || $mine['ot'] < $mine['hours']) {
                    throw new RuntimeException($who . ': ' . ($mine['ot_why'] ?: __('not enough OT balance for this day')));
                }

                $mine['ot'] = round($mine['ot'] - $mine['hours'], 2);
                $entry['ot'] = $mine['hours'];
            } elseif ($choice !== '' && $choice !== 'lop') {
                $type = $mine['types'][(int) $choice] ?? null;

                if (!$type || $type['why'] || ($type['left'] !== null && $type['left'] < 1)) {
                    throw new RuntimeException($who . ': ' . ($type['why'] ?? __('not enough leave balance for this day')));
                }

                if ($type['left'] !== null) {
                    $mine['types'][(int) $choice]['left']--;
                }

                $entry = ['type_id' => (int) $choice, 'type_code' => $type['code'], 'type' => $type['name'], 'paid' => 1] + $entry;
            }

            $preview['leaves'][] = $entry;
            unset($mine);
        }

        unset($preview['settle']);

        return $preview;
    }
}
