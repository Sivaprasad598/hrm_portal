<?php

namespace AppModules\CrmAi\Console;

use AppModules\Crm\Services\Notices;
use AppModules\CrmAi\Services\Inbox;
use AppModules\CrmAi\Services\MonthlyReview;
use AppModules\CrmAi\Services\NextSteps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * CRM AI desk jobs, per company (where the server's scheduler runs; never e-mail - bell notices only):
 *   crm-ai:desk nightly  - tonight's next steps and deals at risk; each person gets one bell notice with their count
 *   crm-ai:desk mailbox  - read new enquiry e-mails (when the mailbox is switched on)
 *   crm-ai:desk monthly  - last month's review for the company and each sales person; managers get a bell notice
 * Added 2026-12-13.
 */
class AiDeskCommand extends Command
{
    protected $signature = 'crm-ai:desk {job : nightly | mailbox | monthly}';

    protected $description = 'CRM AI desk: nightly next steps, the enquiry mailbox, the monthly review';

    public function handle(): int
    {
        $job = $this->argument('job');
        if (!in_array($job, ['nightly', 'mailbox', 'monthly'], true) || !class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class)) {
            $this->error('Unknown job, or the Opportunities module is missing.');

            return self::FAILURE;
        }

        foreach (\App\Models\Company::all() as $company) {
            session(['company' => $company]);
            try {
                $this->{$job}($company);
            } catch (\Throwable $e) {
                report($e);
                $this->error($company->id . ': ' . $e->getMessage());
            }
        }
        session()->forget('company');

        return self::SUCCESS;
    }

    private function nightly($company): void
    {
        $c = NextSteps::build();
        $this->info($company->id . ': ' . json_encode($c));
        $day = now($company->timezone)->toDateString();
        $per = DB::table('crm_ai_suggestions')->where('company_id', $company->id)->where('for_date', $day)->where('status', 'open')->whereNotNull('user_id')
            ->groupBy('user_id', 'kind')->selectRaw('user_id, kind, count(*) as n')->get()->groupBy('user_id');
        foreach ($per as $userId => $rows) {
            $steps = (int) $rows->firstWhere('kind', 'next_step')?->n;
            $risk = (int) $rows->firstWhere('kind', 'risk')?->n;
            Notices::once((int) $userId, 'ai_desk', 'day', 'AI desk: ' . $steps . ' next steps' . ($risk ? ', ' . $risk . ' deals at risk' : ''),
                'Suggested next steps for leads and deals that need a push today. Accept, change or remove each one.', route('crm-ai.desk'), $day);
        }
    }

    private function mailbox($company): void
    {
        if (\AppModules\CrmAi\Services\MailLog::ready((int) $company->id)) {
            $this->info($company->id . ': ' . json_encode(\AppModules\CrmAi\Services\MailLog::run()));
        }
        if (Inbox::ready((int) $company->id)) {
            $this->info($company->id . ': ' . json_encode(Inbox::fetch()));
        }
    }

    private function monthly($company): void
    {
        $month = now($company->timezone)->subMonth()->format('Y-m');
        MonthlyReview::build($month, 0);
        $sellers = DB::table('crm_opportunities')->where('company_id', $company->id)->whereNull('deleted_at')
            ->where('created_at', '>=', now()->subMonths(6))->distinct()->pluck('owner_id')
            ->merge(DB::table('crm_leads')->where('company_id', $company->id)->whereNull('deleted_at')->where('created_at', '>=', now()->subMonths(6))->distinct()->pluck('owner_id'))
            ->filter()->unique();
        foreach ($sellers as $id) {
            MonthlyReview::build($month, (int) $id);
        }
        $managers = array_unique(array_merge(Notices::roleHolders('bd_master', (int) $company->id), Notices::roleHolders('admin', (int) $company->id)));
        foreach ($managers as $userId) {
            Notices::once($userId, 'ai_review', $month, 'Sales review for ' . \Carbon\Carbon::parse($month . '-01')->format('F Y') . ' is ready',
                'The month\'s figures against the month before, what went well, what to watch and what to do next.', route('crm-ai.desk', ['tab' => 'review', 'month' => $month]));
        }
        $this->info($company->id . ': review ' . $month . ' + ' . $sellers->count() . ' people');
    }
}
