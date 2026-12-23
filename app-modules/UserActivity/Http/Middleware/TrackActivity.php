<?php

namespace AppModules\UserActivity\Http\Middleware;

use AppModules\UserActivity\Services\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HR -> User Activity: notes every request a signed-in person makes (web and the mobile app) and adds the small
 * click tracker to full pages. Only notes; it never changes what a page does. Any fault here is swallowed.
 */
class TrackActivity
{
    /** covered by the sign-in / sign-out events, or the tracker's own calls */
    private const SKIP = ['login', 'logout', 'user-activity.beacon'];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        try {
            $this->note($request, $response);

            return $this->tracker($request, $response);
        } catch (\Throwable $e) {
            return $response;
        }
    }

    /**
     * After every request (RequestHandled): one this middleware never saw - refused before it was reached (record not
     * found, expired form, a page that stops in its first step) - is noted here, so refused attempts are on record too.
     */
    public static function afterwards(Request $request, $response): void
    {
        if ($request->attributes->get('ua_noted') || !$response) {
            return;
        }

        try {
            (new self())->note($request, $response);
        } catch (\Throwable $e) {
        }
    }

    private function note(Request $request, $response): void
    {
        $request->attributes->set('ua_noted', true);

        $route = $request->route();
        $name = $route && is_object($route) ? (string) $route->getName() : '';
        $app = $request->is('api/*');

        if (in_array($name, self::SKIP, true) || str_starts_with($name, 'password.') || str_starts_with($name, 'two-factor')) {
            return;
        }

        $status = $response->getStatusCode();
        $path = '/' . ltrim($request->path(), '/');

        if ($app) {
            $this->noteApp($request, $route, $path, $status);

            return;
        }

        $user = auth()->user();

        if (!$user) {
            return;
        }

        $kind = $this->kind($request, $response, $name);

        if (!$kind) {
            return;
        }

        $query = $request->getQueryString();
        $detail = match ($kind) {
            ActivityLog::DOWNLOAD => $this->fileName($response) ?: $path . ($query ? '?' . $query : ''),
            ActivityLog::LIST => $path . (is_string($request->input('search.value')) && $request->input('search.value') !== '' ? ' · search: ' . mb_substr($request->input('search.value'), 0, 80) : ''),
            default => $path . ($query && $kind === ActivityLog::PAGE ? '?' . $query : ''),
        };

        ActivityLog::add((int) $user->id, $user->company_id ? (int) $user->company_id : null, $kind, $name ?: ($route ? $route->uri() : $path), $detail,
            ActivityLog::client($request), $status);
    }

    /** What a web request was, or null when it is not worth a line (a redirect, a picture, a style sheet). */
    private function kind(Request $request, $response, string $name): ?int
    {
        $method = $request->method();
        $status = $response->getStatusCode();

        if ($method === 'DELETE' || ($method === 'POST' && preg_match('/(^|[.\-])(destroy|delete|remove|bulk-delete|bulk-destroy)/', $name))) {
            return ActivityLog::DELETE;
        }

        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            return ActivityLog::SAVE;
        }

        if ($method !== 'GET') {
            return null;
        }

        if ($this->isFile($response)) {
            return ActivityLog::DOWNLOAD;
        }

        if ($status >= 300 && $status < 400) {
            return null;
        }

        if ($request->headers->get('X-Page-Swap') === '1') {
            return ActivityLog::PAGE;
        }

        if ($request->ajax() || $request->expectsJson()) {
            return $request->has('draw') ? ActivityLog::LIST : ActivityLog::PANEL;
        }

        $type = (string) $response->headers->get('Content-Type');

        return $type === '' || str_contains($type, 'text/html') ? ActivityLog::PAGE : null;
    }

    private function noteApp(Request $request, $route, string $path, int $status): void
    {
        $uri = $route && is_object($route) ? $route->uri() : ltrim($path, '/');

        if (!str_contains($uri, 'mobile/')) {
            return;
        }

        $page = 'app: ' . preg_replace('#^api/mobile/v\d+/#', '', $uri);

        if (str_ends_with($uri, 'auth/login') && $request->isMethod('POST')) {
            $email = trim((string) $request->input('email'));
            $user = $email !== '' ? \App\Models\User::withoutGlobalScopes()->where('email', $email)->first(['id', 'company_id']) : null;
            ActivityLog::add($user?->id, $user?->company_id, $status === 200 ? ActivityLog::LOGIN : ActivityLog::FAILED, $page,
                $user ? null : ($email !== '' ? mb_substr($email, 0, 120) : null), ActivityLog::client($request, true), $status);

            return;
        }

        $user = $request->user('sanctum') ?: $request->user();

        if (!$user) {
            return;
        }

        $kind = match (true) {
            str_ends_with($uri, 'auth/logout') => ActivityLog::LOGOUT,
            $request->isMethod('DELETE') => ActivityLog::DELETE,
            !$request->isMethod('GET') => ActivityLog::SAVE,
            str_contains($uri, 'download') || str_contains($uri, 'pdf') => ActivityLog::DOWNLOAD,
            default => ActivityLog::PAGE,
        };

        ActivityLog::add((int) $user->id, $user->company_id ? (int) $user->company_id : null, $kind, $page, $path, ActivityLog::client($request, true), $status);
    }

    private function isFile($response): bool
    {
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return true;
        }

        return str_contains(strtolower((string) $response->headers->get('Content-Disposition')), 'attachment');
    }

    private function fileName($response): ?string
    {
        if (preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', (string) $response->headers->get('Content-Disposition'), $m)) {
            return rawurldecode($m[1]);
        }

        return $response instanceof BinaryFileResponse ? $response->getFile()->getFilename() : null;
    }

    /** The click tracker, added once to every full page a signed-in person opens. */
    private function tracker(Request $request, $response)
    {
        if (!$response instanceof Response || $response->getStatusCode() !== 200 || $request->ajax() || $request->headers->get('X-Page-Swap') === '1'
            || $request->is('api/*') || !auth()->check()) {
            return $response;
        }

        $type = (string) $response->headers->get('Content-Type');

        if ($type !== '' && !str_contains($type, 'text/html')) {
            return $response;
        }

        $html = (string) $response->getContent();
        $at = strripos($html, '</body>');

        if ($at === false || !ActivityLog::ready() || !ActivityLog::settings(auth()->user()->company_id)->track_clicks) {
            return $response;
        }

        $script = view('useractivity::tracker', ['url' => route('user-activity.beacon')])->render();
        $response->setContent(substr($html, 0, $at) . $script . substr($html, $at));

        return $response;
    }
}
