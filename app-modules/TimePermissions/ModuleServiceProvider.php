<?php

namespace AppModules\TimePermissions;

use App\Models\Attendance;
use AppModules\TimePermissions\Services\PermissionTime;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Permissions (2026-12-20): short time off within a working day. The employee asks, HR decides; the approved time
 * counts as worked (PermissionTime, read by AttendanceDays and the Daily Review), so it costs no pay and no leave.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views/timepermissions', 'timepermissions');
        View::addLocation(__DIR__ . '/views');   // the bell: notifications/all/permission_notice

        // in after an approved permission: not marked late
        Attendance::created(function ($a) {
            if ($a->late === 'yes' && $a->user_id && $a->clock_in_time) {
                rescue(fn () => PermissionTime::clearLate((int) $a->user_id, $a->clock_in_time->copy()->timezone(company()?->timezone ?: 'Asia/Kolkata')->toDateString()));
            }
        });
    }
}
