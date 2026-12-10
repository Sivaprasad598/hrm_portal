<?php

namespace AppModules\CrmEngage\Console;

use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmEngage\Services\MyDay;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The morning digest in the bell (never e-mail): from 9:00 company time, once a day, to everyone with something on
 * their My Day - "Today: 5 follow-ups, 2 overdue, 1 meeting, 1 hand-off waiting" - linking to My Day.
 * Switch: CRM setting digest.enabled (on). While it is on, crm:lead-reminders leaves out its own follow-up summary.
 */
class DailyDigest extends Command
{
    protected $signature = 'crm:daily-digest {--now : ignore the 9:00 start} {--user= : only this user (for a check)}';

    protected $description = 'CRM: the morning digest of each person\'s day, in the bell';

    public function handle(): int
    {
        $sent = 0;

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $cid = (int) $company->id;
            $local = now($company->timezone ?: config('app.timezone'));

            if (CrmSettings::get('digest.enabled', '1', $cid) !== '1' || (!$this->option('now') && $local->hour < 9)) {
                continue;
            }

            $people = $this->option('user') ? [(int) $this->option('user')] : $this->people($cid);

            foreach ($people as $userId) {
                $user = \App\Models\User::find($userId);

                if (!$user || $user->status !== 'active' || (int) $user->company_id !== $cid) {
                    continue;
                }

                // work as that person: My Day reads their access and their company
                session()->forget(['user', 'company', 'user_roles', 'user_role_ids', 'permissions']);
                auth()->setUser($user);
                \App\Models\User::forgetPermissionMemo($userId);

                try {
                    $c = MyDay::counts($userId);
                } catch (\Throwable $e) {
                    $this->warn("User $userId: " . $e->getMessage());
                    continue;
                }

                $parts = array_filter([
                    $c['today'] ? $c['today'] . ' follow-up' . ($c['today'] === 1 ? '' : 's') : null,
                    $c['overdue'] ? $c['overdue'] . ' overdue' : null,
                    $c['meetings'] ? $c['meetings'] . ' meeting' . ($c['meetings'] === 1 ? '' : 's') : null,
                    $c['waiting'] ? $c['waiting'] . ' hand-off' . ($c['waiting'] === 1 ? '' : 's') . ' waiting' : null,
                    $c['results'] ? $c['results'] . ' meeting result' . ($c['results'] === 1 ? '' : 's') . ' to record' : null,
                    $c['accounts'] ? $c['accounts'] . ' account follow-up' . ($c['accounts'] === 1 ? '' : 's') : null,
                    $c['vendor'] ? $c['vendor'] . ' vendor registration' . ($c['vendor'] === 1 ? '' : 's') : null,
                    ($c['approvals'] ?? 0) ? $c['approvals'] . ' approval' . ($c['approvals'] === 1 ? '' : 's') . ' waiting' : null,
                    ($c['tenders'] ?? 0) ? $c['tenders'] . ' tender deadline' . ($c['tenders'] === 1 ? '' : 's') : null,
                ]);

                if (!$parts) {
                    continue;
                }

                $sent += (int) Notices::once($userId, 'crm_daily_digest', 'digest', 'Your day: ' . implode(', ', array_slice($parts, 0, 3)),
                    implode(' · ', $parts), route('crm.my-day'), $local->toDateString());
            }
        }

        session()->forget(['user', 'company', 'user_roles', 'user_role_ids']);
        $this->info("Daily digests sent: $sent");

        return self::SUCCESS;
    }

    /** Everyone who owns an open lead, has a hand-off, organises or attends a meeting, or owns a vendor registration. */
    protected function people(int $cid): array
    {
        $ids = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->whereNotIn('status', ['converted', 'disqualified'])
            ->pluck('owner_id')->merge(DB::table('crm_leads')->where('company_id', $cid)->where('handoff_status', 'pending')->pluck('handoff_to_id'))
            ->merge(DB::table('crm_meetings')->where('company_id', $cid)->where('status', 'planned')->where('starts_at', '>=', now()->subDays(30))->pluck('organiser_id'))
            ->merge(\AppModules\Crm\Services\Notices::roleHolders('bd_master', $cid));

        if (DB::getSchemaBuilder()->hasTable('crm_empanelments')) {
            $ids = $ids->merge(DB::table('crm_empanelments')->where('company_id', $cid)->whereNull('deleted_at')->pluck('bd_owner_id'));
        }

        return $ids->filter()->map(fn ($i) => (int) $i)->unique()->values()->all();
    }
}
