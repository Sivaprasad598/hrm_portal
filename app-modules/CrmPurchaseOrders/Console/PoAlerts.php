<?php

namespace AppModules\CrmPurchaseOrders\Console;

use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Purchase order alerts, daily; in the bell, each at most once a day per person and record:
 *  - a PO expiring within po.expiry_days (30) and not fully invoiced: to the BD member and whoever recorded it
 *    (on the day it enters the window and again 7 days before);
 *  - a PO waiting for Finance verification more than a day: to the verifier roles (po.verify.roles);
 *  - a handoff with the PE more than 2 days: to the PE.
 */
class PoAlerts extends Command
{
    protected $signature = 'crm:po-alerts';

    protected $description = 'CRM: PO expiry reminders, verification and handoffs waiting';

    public function handle(): int
    {
        $sent = 0;

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $cid = (int) $company->id;
            $tz = $company->timezone ?: config('app.timezone');
            $today = now($tz)->startOfDay();
            $days = max(1, (int) CrmSettings::get('po.expiry_days', 30, $cid));

            // expiry reminder (SRS 5.5: 30 days before)
            $expiring = DB::table('crm_purchase_orders')->where('company_id', $cid)->whereNull('deleted_at')
                ->whereNotIn('status', ['closed', 'cancelled', 'fully_invoiced'])->whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [$today->toDateString(), $today->copy()->addDays($days)->toDateString()])->get();

            foreach ($expiring as $po) {
                $left = (int) $today->diffInDays(Carbon::parse($po->expiry_date, $tz));

                if ($left !== $days && $left !== 7 && $left !== min($days, 7) && !$this->firstSight($po)) {
                    continue;
                }

                foreach (array_unique(array_filter([(int) $po->bd_member_id, (int) $po->created_by])) as $userId) {
                    $sent += (int) Notices::once($userId, 'po_expiry', 'po:' . $po->id . ':' . $left, 'PO expiring: ' . $po->number,
                        'Client PO ' . $po->client_po_number . ' expires on ' . Carbon::parse($po->expiry_date)->format('d M Y') . ' (' . $left . ' days); ask for an extension or a new PO.',
                        route('crm.pos.show', $po->id), $today->toDateString());
                }
            }

            // verification waiting
            $roles = array_filter(array_map('trim', explode(',', (string) CrmSettings::get('po.verify.roles', 'cfo', $cid))));
            $verifiers = [];

            foreach ($roles as $role) {
                $verifiers = array_merge($verifiers, Notices::roleHolders($role, $cid));
            }

            $waiting = DB::table('crm_purchase_orders')->where('company_id', $cid)->whereNull('deleted_at')->where('verification', 'pending')
                ->where('status', '!=', 'cancelled')->where('created_at', '<', now()->subDay())->get(['id', 'number', 'client_po_number']);

            foreach ($waiting as $po) {
                foreach (array_unique($verifiers) as $userId) {
                    $sent += (int) Notices::once($userId, 'po_verify_wait', 'po:' . $po->id, 'PO waiting for verification: ' . $po->number,
                        'Client PO ' . $po->client_po_number . ' - invoices wait until it is verified.', route('crm.pos.show', $po->id), $today->toDateString());
                }
            }

            // handoffs with the PE
            $handoffs = DB::table('crm_project_details as d')->join('projects as p', 'p.id', '=', 'd.project_id')->where('d.company_id', $cid)
                ->where('d.handoff_status', 'submitted')->where('d.handoff_submitted_at', '<', now()->subDays(2))->whereNull('p.deleted_at')
                ->get(['d.project_id', 'd.pe_id', 'p.project_short_code']);

            foreach ($handoffs as $h) {
                $sent += (int) Notices::once((int) $h->pe_id, 'po_handoff_wait', 'project:' . $h->project_id, 'Handoff waiting: ' . $h->project_short_code,
                    'Accept the delivery handoff (or return it) so the project can start.', route('crm.pos.handoff', $h->project_id), $today->toDateString());
            }
        }

        $this->info('PO alerts sent: ' . $sent);

        return self::SUCCESS;
    }

    /** A PO recorded with less time left than the window is reminded once, the first day it is seen. */
    protected function firstSight(object $po): bool
    {
        return !DB::table('crm_notices_sent')->where('kind', 'po_expiry')->where('ref', 'like', 'po:' . $po->id . ':%')->exists();
    }
}
