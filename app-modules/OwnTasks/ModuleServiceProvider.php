<?php

namespace AppModules\OwnTasks;

use App\Models\Task;
use Illuminate\Support\ServiceProvider;

/**
 * Employees add their own tasks (asked for 2026-12-20, "for now, later we remove"): for themselves only.
 * The permission and the menus: migration 2026_12_31_100018_employees_add_own_tasks; its down() takes them back.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['router']->pushMiddlewareToGroup('web', Http\Middleware\OwnTasksOnly::class);

        // the add form lists tasks to depend on: only their own
        Task::addGlobalScope('own_tasks_form', function ($query) {
            if (request()->attributes->get('own_tasks')) {
                $query->where(fn ($q) => $q->where('tasks.added_by', user()->id)->orWhereHas('users', fn ($u) => $u->where('users.id', user()->id)));
            }
        });
    }
}
