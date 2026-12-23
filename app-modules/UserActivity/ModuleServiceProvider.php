<?php

namespace AppModules\UserActivity;

use AppModules\UserActivity\Services\ActivityLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * HR -> User Activity (2026-12-22): everything a person does, from signing in to signing out - pages opened and
 * reloaded, buttons and links clicked, saves, deletes, downloads - on the web and in the mobile app, by day and
 * device. It only watches: a middleware on the web and api groups (plus RequestHandled for requests refused before
 * the middleware is reached), the sign-in events, and a small click tracker
 * added to full pages. No other screen is changed.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views', 'useractivity');

        $this->app['router']->pushMiddlewareToGroup('web', Http\Middleware\TrackActivity::class);
        $this->app['router']->pushMiddlewareToGroup('api', Http\Middleware\TrackActivity::class);

        // a request refused before the middleware was reached (record not found, expired form ...) is noted too
        Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, fn ($e) => Http\Middleware\TrackActivity::afterwards($e->request, $e->response));

        $web = fn () => !$this->app->runningInConsole() && !request()->is('api/*');

        Event::listen(Login::class, function (Login $e) use ($web) {
            if ($web() && $e->user) {
                rescue(fn () => ActivityLog::add((int) $e->user->id, $e->user->company_id ? (int) $e->user->company_id : null, ActivityLog::LOGIN, 'login',
                    $e->remember ? 'remember me' : null, ActivityLog::client(request()), 200), null, false);
            }
        });

        Event::listen(Logout::class, function (Logout $e) use ($web) {
            if ($web() && $e->user) {
                rescue(fn () => ActivityLog::add((int) $e->user->id, $e->user->company_id ? (int) $e->user->company_id : null, ActivityLog::LOGOUT, 'logout',
                    null, ActivityLog::client(request()), 200), null, false);
            }
        });

        Event::listen(Failed::class, function (Failed $e) use ($web) {
            if ($web()) {
                $typed = (string) ($e->credentials['email'] ?? $e->credentials['username'] ?? '');
                rescue(fn () => ActivityLog::add($e->user?->id ? (int) $e->user->id : null, $e->user?->company_id ? (int) $e->user->company_id : null, ActivityLog::FAILED, 'login',
                    $e->user ? null : mb_substr($typed, 0, 120), ActivityLog::client(request()), 401), null, false);
            }
        });
    }
}
