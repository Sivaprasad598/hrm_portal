<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Notifications\CrmMailNotice;
use AppModules\Crm\Notifications\CrmNotice;
use Illuminate\Support\Facades\DB;

/**
 * Bell notices for the CRM. once() sends a notice to a person at most once per kind / record / day, so the
 * scheduled reminders can run every few minutes without repeating themselves. A failed notice never stops a save.
 */
class Notices
{
    /** @param iterable<int>|int $userIds */
    public static function send($userIds, string $kind, string $title, string $text, string $url): int
    {
        $sent = 0;

        foreach (array_unique(array_filter(array_map('intval', is_iterable($userIds) ? (array) collect($userIds)->all() : [$userIds]))) as $userId) {
            try {
                $user = \App\Models\User::find($userId);

                if ($user && $user->status === 'active') {
                    $user->notify(new CrmNotice($kind, $title, $text, $url));
                    $sent++;

                    if (CrmMailNotice::wanted($kind, $user)) {   // in its own try: a mail problem never costs the bell notice
                        rescue(fn () => $user->notify(new CrmMailNotice($title, $text, $url)));
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('CRM notice not sent: ' . $e->getMessage());
            }
        }

        return $sent;
    }

    /** Send unless this person already had this kind of notice about this record today. */
    public static function once(int $userId, string $kind, string $ref, string $title, string $text, string $url, ?string $day = null): bool
    {
        $day ??= now()->toDateString();
        $fresh = DB::table('crm_notices_sent')->insertOrIgnore(['user_id' => $userId, 'kind' => $kind, 'ref' => $ref, 'day' => $day, 'created_at' => now()]);

        return $fresh ? self::send($userId, $kind, $title, $text, $url) > 0 : false;
    }

    /** People holding a role (Sales Manager queue, approvers). */
    public static function roleHolders(string $role, int $companyId): array
    {
        return DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->join('users as u', 'u.id', '=', 'ru.user_id')
            ->where('r.name', $role)->where('u.company_id', $companyId)->where('u.status', 'active')->pluck('u.id')->map(fn ($id) => (int) $id)->all();
    }
}
