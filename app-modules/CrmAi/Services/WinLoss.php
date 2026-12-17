<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Won / lost over the last 12 months (phase 5, 2026-12-17): why deals and tenders were lost, to whom, and the win rate per service line. No AI. */
class WinLoss
{
    public static function board(int $ownerId = 0): array
    {
        $cid = (int) company()->id;
        $from = now(company()->timezone)->subMonths(12)->startOfDay()->utc();
        $rows = collect();

        $opps = DB::table('crm_opportunities')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('stage', ['closed_won', 'closed_lost'])
            ->where('closed_at', '>=', $from)->when($ownerId, fn ($q) => $q->where('owner_id', $ownerId))->get(['stage', 'loss_reason', 'competitor', 'service_line']);
        foreach ($opps as $o) {
            $rows->push(['won' => $o->stage === 'closed_won', 'reason' => $o->loss_reason ? (Options::label('opportunity_loss_reason', $o->loss_reason) ?: $o->loss_reason) : null,
                'competitor' => $o->competitor, 'line' => $o->service_line, 'what' => 'deal']);
        }
        if (Schema::hasTable('crm_tenders')) {
            $cols = array_values(array_filter(['status', 'service_line', Schema::hasColumn('crm_tenders', 'loss_reason') ? 'loss_reason' : null, Schema::hasColumn('crm_tenders', 'competitor') ? 'competitor' : null]));
            $tn = DB::table('crm_tenders')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('status', ['awarded', 'not_awarded', 'disqualified'])
                ->where('updated_at', '>=', $from)->when($ownerId, fn ($q) => $q->where('bid_owner_id', $ownerId))->get($cols);
            foreach ($tn as $t) {
                $reason = $t->loss_reason ?? null;
                $rows->push(['won' => $t->status === 'awarded', 'reason' => $reason ? (Options::label('tender_loss_reason', $reason) ?: $reason) : ($t->status === 'disqualified' ? 'Technically disqualified' : null),
                    'competitor' => $t->competitor ?? null, 'line' => $t->service_line, 'what' => 'tender']);
            }
        }

        $lost = $rows->where('won', false);
        $count = fn ($c, $key) => $c->groupBy(fn ($r) => trim((string) $r[$key]) !== '' ? trim((string) $r[$key]) : '--')->map->count()->sortDesc();
        $lines = Options::pairs('service_line', false);

        return [
            'won' => $rows->where('won', true)->count(), 'lost' => $lost->count(),
            'reasons' => $count($lost, 'reason')->take(8)->all(),
            'competitors' => $count($lost->filter(fn ($r) => trim((string) $r['competitor']) !== ''), 'competitor')->take(8)->all(),
            'lines' => $rows->groupBy(fn ($r) => $lines[$r['line']] ?? ($r['line'] ?: '--'))->map(fn ($g) => ['won' => $g->where('won', true)->count(), 'lost' => $g->where('won', false)->count()])->all(),
        ];
    }
}
