<?php

namespace AppModules\UserActivity\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * HR -> User Activity: writes one narrow row per action. Rows are collected during the request and written in one
 * insert after the answer has gone to the browser, so pages are not slowed down. Page names, labels and devices are
 * stored once (user_activity_texts / user_activity_clients); old rows are deleted once a day after "keep days".
 */
class ActivityLog
{
    /** kind => [key, label, colour] */
    public const KINDS = [
        1 => ['login', 'Logged in', '#039855'],
        2 => ['logout', 'Logged out', '#667085'],
        3 => ['failed', 'Login failed', '#d92d20'],
        4 => ['page', 'Opened page', '#175cd3'],
        5 => ['reload', 'Reloaded page', '#6172f3'],
        6 => ['click', 'Clicked', '#475467'],
        7 => ['panel', 'Opened / loaded', '#0e9384'],
        8 => ['list', 'Filtered / paged list', '#7a5af8'],
        9 => ['save', 'Saved', '#dc6803'],
        10 => ['delete', 'Deleted', '#b42318'],
        11 => ['download', 'Downloaded / exported', '#155eef'],
        12 => ['leave', 'Closed or left page', '#98a2b3'],
    ];

    /** chips on the page: key => [label, kinds] */
    public const GROUPS = [
        'sign' => ['Sign in / out', [1, 2, 3, 12]],
        'pages' => ['Pages', [4, 5, 7, 8]],
        'clicks' => ['Clicks', [6]],
        'changes' => ['Saves and deletes', [9, 10]],
        'downloads' => ['Downloads', [11]],
    ];

    public const LOGIN = 1, LOGOUT = 2, FAILED = 3, PAGE = 4, RELOAD = 5, CLICK = 6, PANEL = 7, LIST = 8, SAVE = 9, DELETE = 10, DOWNLOAD = 11, LEAVE = 12;

    private static array $rows = [];
    private static bool $hooked = false;
    private static array $texts = [];
    private static array $clients = [];
    private static array $paths = [];

    public static function kindOf(string $key): ?int
    {
        foreach (self::KINDS as $id => $k) {
            if ($k[0] === $key) {
                return $id;
            }
        }

        return null;
    }

    /** Note one action; written after the answer has gone out. */
    public static function add(?int $userId, ?int $companyId, int $kind, ?string $page, ?string $detail, ?int $clientId, ?int $status = null, $at = null): void
    {
        if (!self::ready()) {
            return;
        }

        self::$rows[] = ['company_id' => $companyId, 'user_id' => $userId, 'at' => ($at ?: now())->format('Y-m-d H:i:s'), 'kind' => $kind,
            'page' => $page, 'detail' => $detail, 'client_id' => $clientId, 'status' => $status];

        if (!self::$hooked) {
            self::$hooked = true;
            app()->terminating(fn () => self::flush());
        }
    }

    public static function flush(): void
    {
        $rows = self::$rows;
        self::$rows = [];
        self::$hooked = false;

        if (!$rows) {
            return;
        }

        rescue(function () use ($rows) {
            DB::table('user_activity_logs')->insert(array_map(function ($r) {
                $r['page_id'] = self::text($r['page']);
                $r['detail_id'] = self::text($r['detail']);
                unset($r['page'], $r['detail']);

                return $r;
            }, $rows));

            self::prune();
        }, null, false);
    }

    /** The tables are there (the migration has run). */
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= rescue(fn () => \Illuminate\Support\Facades\Schema::hasTable('user_activity_logs'), false, false);
    }

    /** Id of a stored text (page name, label, address), stored the first time it is seen. */
    public static function text(?string $text): ?int
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

        if ($text === '') {
            return null;
        }

        $text = mb_substr($text, 0, 255);
        $hash = md5($text);

        if (isset(self::$texts[$hash])) {
            return self::$texts[$hash];
        }

        $id = DB::table('user_activity_texts')->where('hash', $hash)->value('id');

        if (!$id) {
            DB::table('user_activity_texts')->insertOrIgnore(['hash' => $hash, 'text' => $text]);
            $id = DB::table('user_activity_texts')->where('hash', $hash)->value('id');
        }

        return self::$texts[$hash] = $id ? (int) $id : null;
    }

    /** Id of the device + IP the request came from. */
    public static function client(Request $request, bool $app = false): ?int
    {
        $ua = mb_substr((string) $request->userAgent(), 0, 400);
        $ip = (string) $request->ip();
        $hash = md5(($app ? 'app|' : '') . $ip . '|' . $ua);

        if (isset(self::$clients[$hash])) {
            return self::$clients[$hash];
        }

        return self::$clients[$hash] = rescue(function () use ($hash, $ua, $ip, $app) {
            $id = DB::table('user_activity_clients')->where('hash', $hash)->value('id');

            if (!$id) {
                [$device, $browser, $os] = self::device($ua, $app);
                DB::table('user_activity_clients')->insertOrIgnore(['hash' => $hash, 'ip' => $ip ?: null, 'user_agent' => $ua ?: null,
                    'device' => $device, 'browser' => $browser, 'os' => $os, 'created_at' => now()]);
                $id = DB::table('user_activity_clients')->where('hash', $hash)->value('id');
            }

            return $id ? (int) $id : null;
        }, null, false);
    }

    /** [device, browser, os] from a browser's user agent. */
    public static function device(string $ua, bool $app = false): array
    {
        $os = match (true) {
            (bool) preg_match('/Windows NT/i', $ua) => 'Windows',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => null,
        };

        $browser = match (true) {
            (bool) preg_match('/Edg\//i', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/Firefox\//i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome\//i', $ua) => 'Chrome',
            (bool) preg_match('/Safari\//i', $ua) => 'Safari',
            (bool) preg_match('/okhttp|Dart|Dalvik|CFNetwork|PostmanRuntime/i', $ua) => 'App',
            default => null,
        };

        $device = $app ? 'Mobile app' : match (true) {
            (bool) preg_match('/iPad|Tablet/i', $ua) || (preg_match('/Android/i', $ua) && !preg_match('/Mobile/i', $ua)) => 'Tablet',
            (bool) preg_match('/Mobile|iPhone|Android/i', $ua) => 'Phone',
            default => 'Computer',
        };

        return [$device, $browser, $os];
    }

    /** The route name behind an address of this site (for clicks the browser reports), else the path. */
    public static function pageFor(string $path): string
    {
        $path = '/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/');

        return self::$paths[$path] ??= rescue(function () use ($path) {
            // the site may sit in a folder (/hrm_portal locally): take it off before matching
            $local = $path;

            foreach ([request()->getBasePath(), parse_url(url('/'), PHP_URL_PATH), parse_url((string) config('app.url'), PHP_URL_PATH)] as $base) {
                $base = rtrim((string) $base, '/');

                if ($base !== '' && str_starts_with($local, $base . '/')) {
                    $local = substr($local, strlen($base));
                    break;
                }
            }

            $route = Route::getRoutes()->match(Request::create($local ?: '/', 'GET'));

            return $route->getName() ?: $route->uri();
        }, $path, false);
    }

    public static function settings(?int $companyId): object
    {
        $row = $companyId ? rescue(fn () => DB::table('user_activity_settings')->where('company_id', $companyId)->first(), null, false) : null;

        return (object) ['keep_days' => (int) ($row->keep_days ?? 180) ?: 180, 'track_clicks' => (bool) ($row->track_clicks ?? true)];
    }

    /** Once a day: rows older than the longest "keep days" go, a few thousand at a time. */
    public static function prune(): void
    {
        if (!Cache::add('user-activity-pruned-' . now()->toDateString(), 1, now()->addDay())) {
            return;
        }

        foreach (DB::table('user_activity_logs')->whereNotNull('company_id')->distinct()->pluck('company_id') as $companyId) {
            $before = now()->subDays(self::settings((int) $companyId)->keep_days);

            do {
                $gone = DB::table('user_activity_logs')->where('company_id', $companyId)->where('at', '<', $before)->limit(5000)->delete();
            } while ($gone === 5000);
        }

        DB::table('user_activity_logs')->whereNull('company_id')->where('at', '<', now()->subDays(180))->limit(5000)->delete();
    }
}
