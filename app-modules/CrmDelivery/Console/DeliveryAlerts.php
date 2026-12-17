<?php

namespace AppModules\CrmDelivery\Console;

use AppModules\Crm\Services\Notices;
use AppModules\CrmDelivery\Services\Prompts;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Delivery alerts, each morning (SRS 5.17); in the bell, each once:
 *  - a scheduled date within 3 days: the project engineer;
 *  - a scheduled date passed: the project is Delayed - the engineer gives the reason, their manager is told;
 *  - a PO payment milestone with a date that has come: Finance;
 *  - an invoice 7 and 30 days past due: the account owner and Finance.
 */
class DeliveryAlerts extends Command
{
    protected $signature = 'crm:delivery-alerts';

    protected $description = 'CRM: scheduled dates, delayed projects, dated payment milestones, overdue invoices';

    public function handle(): int
    {
        $n = ['due' => 0, 'delayed' => 0, 'milestones' => 0, 'invoices' => 0];

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $cid = (int) $company->id;
            $now = now($company->timezone ?: config('app.timezone'));
            $today = $now->toDateString();
            $finance = Prompts::finance($cid);
            $managers = Notices::roleHolders('bd_master', $cid);
            $open = DB::table('projects as p')->join('crm_project_details as d', 'd.project_id', '=', 'p.id')->where('p.company_id', $cid)->whereNull('p.deleted_at')
                ->where('d.per_client', 0)->whereNotNull('p.deadline')->whereNotIn('p.status', ['finished', 'canceled']);
            $columns = ['p.id', 'p.project_name', 'p.project_short_code', 'p.deadline', 'p.status', 'd.pe_id', 'd.delay_reason'];

            foreach ((clone $open)->where('p.status', 'in progress')->whereBetween('p.deadline', [$today, $now->copy()->addDays(3)->toDateString()])->get($columns) as $p) {
                $day = substr((string) $p->deadline, 0, 10);
                $n['due'] += (int) Notices::once((int) $p->pe_id, 'delivery_due', 'project:' . $p->id, 'Due ' . Carbon::parse($day)->format('d M') . ': ' . ($p->project_short_code ?: $p->project_name),
                    $p->project_name . ' is scheduled for ' . Carbon::parse($day)->format('d M Y') . '.', route('crm.delivery.show', $p->id), $day);
            }

            foreach ((clone $open)->where('p.deadline', '<', $today)->get($columns) as $p) {
                $day = substr((string) $p->deadline, 0, 10);
                $boss = (int) DB::table('employee_details')->where('user_id', $p->pe_id)->value('reporting_to');
                $title = 'Delayed: ' . ($p->project_short_code ?: $p->project_name);
                $n['delayed'] += (int) Notices::once((int) $p->pe_id, 'delivery_late', 'project:' . $p->id, $title, $p->project_name . ' was due on ' . Carbon::parse($day)->format('d M Y') . '.'
                    . ($p->delay_reason ? '' : ' Give the reason of the delay.'), route('crm.delivery.show', $p->id), $day);

                foreach (array_diff($boss ? [$boss] : $managers, [(int) $p->pe_id]) as $m) {
                    $n['delayed'] += (int) Notices::once((int) $m, 'delivery_late', 'project:' . $p->id, $title, $p->project_name . ' was due on ' . Carbon::parse($day)->format('d M Y') . '.',
                        route('crm.delivery.show', $p->id), $day);
                }
            }

            $stones = DB::table('crm_po_milestones as m')->join('crm_purchase_orders as po', 'po.id', '=', 'm.po_id')->where('po.company_id', $cid)->whereNull('po.deleted_at')
                ->whereNotIn('po.status', ['cancelled', 'closed', 'fully_invoiced'])->whereNull('m.reached_at')
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('m.trigger', 'date')->whereNotNull('m.due_date')->where('m.due_date', '<=', $today))
                    ->orWhere(fn ($w) => $w->where('m.trigger', 'advance')->where('po.verification', 'verified')))
                ->get(['m.*', 'po.number', 'po.currency', 'po.company_id']);
            foreach ($stones as $m) {
                Prompts::reached($m, $m->trigger === 'advance' ? 'The PO is verified' : 'The date of this payment milestone has come');
                $n['milestones']++;
            }

            $late = DB::table('invoices as i')->leftJoin('client_details as cd', 'cd.user_id', '=', 'i.client_id')->where('i.company_id', $cid)->whereIn('i.status', ['unpaid', 'partial'])
                ->whereNotNull('i.due_date')->whereBetween('i.due_date', [$now->copy()->subDays(45)->toDateString(), $now->copy()->subDays(7)->toDateString()])
                ->where(fn ($q) => $q->whereNull('i.details')->orWhere('i.details', 'not like', '%"title":"Proforma Invoice"%'))
                ->get(['i.id', 'i.invoice_number', 'i.due_date', 'i.due_amount', 'i.currency_code', 'cd.company_name', 'cd.account_owner_id']);
            foreach ($late as $i) {
                $days = (int) Carbon::parse(substr((string) $i->due_date, 0, 10))->diffInDays(Carbon::parse($today));
                $mark = $days >= 30 ? 30 : 7;
                foreach (array_unique(array_filter(array_merge([(int) $i->account_owner_id], $finance))) as $u) {
                    $n['invoices'] += (int) Notices::once((int) $u, 'invoice_overdue', 'invoice:' . $i->id, 'Overdue ' . $mark . ' days: ' . $i->invoice_number,
                        ($i->company_name ?: 'A client') . ' owes ' . ($i->currency_code ?: 'INR') . ' ' . \AppModules\Crm\Support\Money::num((float) $i->due_amount, 2, $i->currency_code) . '; it was due on '
                        . Carbon::parse($i->due_date)->format('d M Y') . '.', route('invoices.show', $i->id), Carbon::parse($i->due_date)->addDays($mark)->toDateString());
                }
            }
        }

        $this->info('Delivery alerts: ' . collect($n)->map(fn ($v, $k) => "$k $v")->implode(', '));

        return self::SUCCESS;
    }
}
