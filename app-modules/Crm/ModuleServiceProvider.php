<?php

namespace AppModules\Crm;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM (Sales): phase 1 foundation - CRM settings and lists, numbering, accounts (the clients with their
 * CRM details), activities, files, audit trail and approvals. Leads, Tenders, Opportunities, Quotes and
 * Purchase Orders are added by their own phases. Spec: docs/crm/CRM_BUILD_SPEC.md.
 * Loaded by App\Providers\AppModulesServiceProvider when this folder is present.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crm', __DIR__ . '/views');
        View::addLocation(__DIR__ . '/views-global');   // the bell: notifications/all/crm_notice

        if ($this->app->runningInConsole()) {
            $this->commands([Console\MeetingReminders::class, Console\CalendarSyncCommand::class, Console\IntegrationsCommand::class]);
        }

        // meeting reminders every 5 minutes (runs only where the server's scheduler runs)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:meeting-reminders')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('crm:calendar-sync')->everyFiveMinutes()->withoutOverlapping();   // does nothing until switched on
            $schedule->command('crm:integrations erp-push')->everyFiveMinutes()->withoutOverlapping();   // likewise
            $schedule->command('crm:integrations books-sync')->everyFiveMinutes()->withoutOverlapping();   // Zoho Books, likewise
        });
        Services\Subjects::register('account', Services\AccountSubject::class);
        Support\Options::register('meeting_purpose', 'Meeting purposes', 'Why a meeting is held (Introduction, Discovery ...).');

        // a contact added or renamed in Clients (one name box) keeps its first and last name in step
        \App\Models\ClientContact::saving(function ($c) {
            if ($c->isDirty('contact_name') && !$c->isDirty('last_name') && \Illuminate\Support\Facades\Schema::hasColumn('client_contacts', 'last_name')) {
                $c->forceFill(Services\Contacts::nameParts((string) $c->contact_name));
                $c->owner_id = $c->owner_id ?: \Illuminate\Support\Facades\DB::table('client_details')->where('user_id', $c->user_id)->value('account_owner_id');
            }
        });

        // the "Sales" row in Settings -> Roles & Permissions (module "sales"), without touching the core language files
        foreach (array_unique([app()->getLocale(), 'eng', 'en']) as $locale) {
            // load the language files first: addLines alone marks the whole group as loaded and the files are then never read
            foreach (['modules', 'permissions'] as $group) {
                app('translator')->load('*', $group, $locale);
            }

            app('translator')->addLines([
                'modules.module.sales' => 'Sales',
                'permissions.view_crm_accounts' => 'View CRM Accounts',
                'permissions.edit_crm_accounts' => 'Edit CRM Accounts',
                'permissions.manage_crm_settings' => 'CRM Settings',
                'permissions.view_crm_leads' => 'View Leads',
                'permissions.add_crm_leads' => 'Add Leads',
                'permissions.edit_crm_leads' => 'Edit Leads (status, hand-off, convert)',
            ], $locale);
        }
    }
}
