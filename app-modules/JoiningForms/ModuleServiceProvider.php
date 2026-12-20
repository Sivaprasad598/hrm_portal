<?php

namespace AppModules\JoiningForms;

use AppModules\JoiningForms\Http\Middleware\CarryJoiningForm;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Joining forms (2026-12-19): a new employee gets a personal link, fills in their own details and attaches their
 * documents; HR checks, adds the official details on Add Employee and saves. Only that save makes the employee.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views/joiningforms', 'joiningforms');
        View::addLocation(__DIR__ . '/views');   // the bell: notifications/all/joining_form_notice

        // Add Employee saved from a joining form: its documents go along (only looks at that one request)
        $this->app['router']->pushMiddlewareToGroup('web', CarryJoiningForm::class);
    }
}
