<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which branches an HR person looks after (Settings > Branch Attendance > HR branch access).
 *
 * No rows = every branch, so nothing changes until HR limits someone. A limited person still sees
 * themselves. People with no branch are seen only by those who cover every branch.
 */
class BranchScope
{
    protected static array $cache = [];

    public static function ready(): bool
    {
        static $ready;

        return $ready ??= Schema::hasTable('hr_branch_access');
    }

    public static function reset(): void
    {
        self::$cache = [];
    }

    /** The branch ids this person covers, or null for every branch. */
    public static function branchesFor(?int $viewerId = null): ?array
    {
        $viewerId ??= auth()->id();

        if (!$viewerId || !self::ready()) {
            return null;
        }

        if (!array_key_exists($viewerId, self::$cache)) {
            $ids = DB::table('hr_branch_access')->where('user_id', $viewerId)->pluck('branch_id')->map(fn ($b) => (int) $b)->all();
            self::$cache[$viewerId] = $ids ?: null;
        }

        return self::$cache[$viewerId];
    }

    /**
     * Keep only the people in the viewer's branches (and the viewer). $column holds a user id.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function limit($query, string $column = 'users.id', ?int $viewerId = null)
    {
        $viewerId ??= auth()->id();
        $branches = self::branchesFor($viewerId);

        if ($branches === null) {
            return $query;
        }

        return $query->where(function ($q) use ($column, $branches, $viewerId) {
            $q->whereIn($column, DB::table('employee_details')->whereIn('branch_id', $branches)->select('user_id'))
                ->orWhere($column, $viewerId);
        });
    }

    /** Whether the viewer looks after this person. */
    public static function covers(int $employeeId, ?int $viewerId = null): bool
    {
        $viewerId ??= auth()->id();
        $branches = self::branchesFor($viewerId);

        if ($branches === null || $employeeId === $viewerId) {
            return true;
        }

        $branch = DB::table('employee_details')->where('user_id', $employeeId)->value('branch_id');

        return $branch !== null && in_array((int) $branch, $branches, true);
    }
}
