<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * A team member's attendance in the app (My Team, 2026-12-31): their month calendar, any period,
 * and one day in full - exactly the employee's own screens (AttendanceController), read for the
 * member. Only the read calls are routed here; clocking in or out for somebody else is not possible.
 */
class TeamMemberAttendanceController extends AttendanceController
{
    use TeamScope;

    private ?User $member = null;

    /** The member whose attendance is read; every helper of the parent reads "me". */
    protected function me(): User
    {
        return $this->member ?? auth()->user();
    }

    public function memberCalendar(Request $request, int $user)
    {
        return $this->as($user, fn () => $this->calendar($request));
    }

    public function memberIndex(Request $request, int $user)
    {
        return $this->as($user, fn () => $this->index($request));
    }

    public function memberDay(int $user, string $date)
    {
        return $this->as($user, fn () => $this->day($date));
    }

    private function as(int $user, \Closure $call)
    {
        if ($refusal = $this->teamRefusal()) {
            return $refusal;
        }

        abort_unless($this->inTeam($user), 404);
        $this->member = User::withoutGlobalScopes()->where('status', 'active')->find($user);
        abort_if(!$this->member, 404);

        try {
            $answer = $call();
        } finally {
            $this->member = null;
        }

        // Who it is, for the screen's title
        $data = $answer->getData(true);
        $data['data'] = ['employee' => ['id' => $user, 'name' => User::withoutGlobalScopes()->find($user)?->name]] + (array) ($data['data'] ?? []);

        return response()->json($data, $answer->getStatusCode());
    }
}
