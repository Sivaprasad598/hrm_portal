<?php

namespace AppModules\Language;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * English / Telugu / Hindi: the switch in the top bar (sections.topbar includes language::switcher).
 * The language is the user's own (users.locale), set on each page by AccountBaseController.
 * Texts: resources/lang/te (+ te.json), resources/lang/hi (+ hi.json); language rows: migrations 2026_12_13_100001 (te), 2026_12_16_100001 (hi).
 * Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once __DIR__ . '/helpers.php';
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('language', __DIR__ . '/views');
        // the messages a save answers with, in the user's language
        $this->app['router']->pushMiddlewareToGroup('web', Http\Middleware\TranslateReplies::class);
        $this->app['router']->pushMiddlewareToGroup('web', Http\Middleware\TranslateHrPages::class);   // HR pages: text translated as sent (2026-12-17)
    }
}
