<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll access cleanup (requested 2026-12-23).
 *
 *  - Five people lose the Admin (manager_admin) role and keep normal employee
 *    access only: ACPL0041, ACPL0295, ACPL0367, ACPL0625, ACPL0710.
 *  - The Vice President role loses Payroll (its four payroll switches and the
 *    Payroll menus). My Payslips stays.
 *  - Super Admin, Test Admin, HR, CEO and CFO keep Payroll as they are.
 *
 * Safe to run again: it only removes what is still there. People whose role
 * changes are signed out, as the app does when HR changes a role, because the
 * signed-in session keeps the old roles.
 */
return new class extends Migration
{
    private const CODES = ['ACPL0041', 'ACPL0295', 'ACPL0367', 'ACPL0625', 'ACPL0710'];

    private const PAYROLL_PERMS = ['payroll_prepare', 'payroll_approve', 'payroll_revoke', 'payroll_settings'];

    private const PAYROLL_ROUTES = [
        'payroll-dashboard.index', 'payroll-run.index', 'payslips.index', 'payslips.generated',
        'payroll-register.index', 'statutory-returns.index', 'payroll-import.index',
        'salary-revisions.index', 'payslip-settings.index',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('role_user') || !Schema::hasTable('employee_details')) {
            return;
        }

        $roles = DB::table('roles')->whereIn('name', ['employee', 'manager_admin', 'vice_president'])->get()->groupBy('name');
        $signOut = [];

        // 1. Admins back to employee only.
        $employeeRoleIds = isset($roles['employee']) ? $roles['employee']->pluck('id')->all() : [];
        $adminRoleIds = isset($roles['manager_admin']) ? $roles['manager_admin']->pluck('id')->all() : [];

        if ($employeeRoleIds && $adminRoleIds) {
            $ids = DB::table('employee_details')->whereIn('employee_id', self::CODES)->pluck('user_id')->filter()->all();

            foreach ($ids as $userId) {
                if (!DB::table('role_user')->where('user_id', $userId)->whereIn('role_id', $adminRoleIds)->exists()) {
                    continue;
                }

                $user = User::withoutGlobalScopes()->find($userId);
                if (!$user) {
                    continue;
                }

                // The employee role of this person's company.
                $employeeRoleId = DB::table('roles')->where('name', 'employee')
                    ->where('company_id', $user->company_id)->value('id') ?? $employeeRoleIds[0];

                DB::table('role_user')->where('user_id', $userId)->delete();
                DB::table('role_user')->insert(['user_id' => $userId, 'role_id' => $employeeRoleId]);
                $user->assignUserRolePermission($employeeRoleId);
                $signOut[] = $userId;
            }
        }

        // 2. Vice President: no payroll.
        $vpRoleIds = isset($roles['vice_president']) ? $roles['vice_president']->pluck('id')->all() : [];
        $permIds = DB::table('permissions')->whereIn('name', self::PAYROLL_PERMS)->pluck('id')->all();
        $noneId = DB::table('permission_types')->where('name', 'none')->value('id');

        if ($vpRoleIds && $permIds && $noneId) {
            DB::table('permission_role')->whereIn('role_id', $vpRoleIds)->whereIn('permission_id', $permIds)
                ->update(['permission_type_id' => $noneId]);

            $vpUsers = DB::table('role_user')->whereIn('role_id', $vpRoleIds)->pluck('user_id')->unique()->all();

            foreach ($vpUsers as $userId) {
                // Someone who also holds a role that keeps payroll is left alone.
                $keeps = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                    ->where('role_user.user_id', $userId)
                    ->whereIn('roles.name', ['admin', 'manager_admin', 'hr', 'ceo', 'cfo'])->exists();
                if ($keeps) {
                    continue;
                }

                $changed = DB::table('user_permissions')->where('user_id', $userId)->whereIn('permission_id', $permIds)
                    ->where('permission_type_id', '<>', $noneId)->update(['permission_type_id' => $noneId]);

                if ($changed) {
                    User::forgetPermissionMemo((int) $userId);
                    $signOut[] = (int) $userId;
                }
            }

            if (Schema::hasTable('role_menus') && Schema::hasTable('sidebar_menus')) {
                $menuIds = DB::table('sidebar_menus')->whereIn('route', self::PAYROLL_ROUTES)->pluck('id');
                // The Payroll heading itself (parent of the payroll pages, no route).
                $parents = DB::table('sidebar_menus')->whereIn('id', $menuIds)->whereNotNull('parent_id')->pluck('parent_id');
                $headings = DB::table('sidebar_menus')->whereIn('id', $parents)->whereNull('route')->where('name', 'Payroll')->pluck('id');

                DB::table('role_menus')->whereIn('role_id', $vpRoleIds)
                    ->whereIn('menu_id', $menuIds->merge($headings)->unique()->all())->delete();
            }
        }

        // 3. Fresh sidebars and permissions; sign the changed people out.
        $signOut = array_values(array_unique($signOut));

        foreach ($signOut as $userId) {
            foreach (['sidebar_menus_', 'sidebar_user_perms_', 'user_modules_'] as $key) {
                cache()->forget($key . $userId);
            }
        }

        if (method_exists(User::class, 'forgetAllMenuCaches')) {
            User::forgetAllMenuCaches();
        }

        $this->signOut($signOut);
    }

    private function signOut(array $userIds): void
    {
        if (!$userIds) {
            return;
        }

        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
        }

        if (config('session.driver') !== 'file') {
            return;
        }

        $dir = config('session.files');
        if (!$dir || !is_dir($dir)) {
            return;
        }

        foreach (new DirectoryIterator($dir) as $file) {
            if (!$file->isFile() || $file->getFilename()[0] === '.') {
                continue;
            }

            $body = @file_get_contents($file->getPathname(), false, null, 0, 65536);
            if ($body && preg_match('/login_web_[0-9a-f]{40}";i:(\d+);/', $body, $m) && in_array((int) $m[1], $userIds, true)) {
                @unlink($file->getPathname());
            }
        }
    }

    public function down(): void
    {
        // Access changes are not undone automatically; grant again through
        // Employees (role) and Settings -> Access if needed.
    }
};
