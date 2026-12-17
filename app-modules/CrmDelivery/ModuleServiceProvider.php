<?php

namespace AppModules\CrmDelivery;

use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Project delivery (Sales -> Project Delivery): the project register, statuses with what each needs, change orders, the
 * submissions log, the client's feedback. Needs Purchase Orders (its crm_project_details). ARO-CRM-SRS-001 5.6, 5.8 - 5.10,
 * 5.15 - 5.17. Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(Subjects::class) || !class_exists(\AppModules\CrmPurchaseOrders\Services\PurchaseOrders::class)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmdelivery', __DIR__ . '/views');
        Subjects::register('project', Services\ProjectSubject::class);
        Subjects::register('project_file', Services\ProjectFileSubject::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\DeliveryAlerts::class]);
        }

        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:delivery-alerts')->dailyAt('08:30')->withoutOverlapping();
        });

        // the same status rules on Work's own project pages (Work's code is not changed)
        \App\Models\Project::updating(function ($project) {
            if (self::ready()) {
                Services\Delivery::guard($project);
            }
        });
        \App\Models\Project::updated(function ($project) {
            if (self::ready()) {
                Services\Delivery::started($project);
            }
        });

        // Work's Files tab: files of a Confidential / Restricted project are for its team
        \App\Models\ProjectFile::addGlobalScope('crm_security', function ($query) {
            if (!app()->runningInConsole() && auth()->check() && session('company') && self::ready() && ($closed = Services\DeliveryAccess::closedFiles(user() ?? auth()->user()))) {
                $query->whereNotIn('project_files.project_id', $closed);
            }
        });

        Options::register('office_location', 'Office locations', 'Where a project is worked on.');
        Options::register('software_version', 'Software versions', 'Tekla, Revit and GIS software a project uses.');
        Options::register('environment_standard', 'Environments and standards', 'The Tekla environment or the standard of a project.');

        foreach (array_unique([app()->getLocale(), 'eng', 'en']) as $locale) {
            foreach (['modules', 'permissions'] as $group) {
                app('translator')->load('*', $group, $locale);
            }
            app('translator')->addLines([
                'permissions.view_crm_projects' => 'View Project Delivery',
                'permissions.edit_crm_projects' => 'Edit Project Delivery',
                'permissions.approve_crm_change_orders' => 'Approve change orders',
            ], $locale);
        }
    }

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('crm_change_orders');
    }
}
