<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tender figures for the Sales Dashboard (SRS 6.3 Tenders) and win / loss analysis: award rate by authority,
 * service line, value band and loss reason, the average gap to L1, and tenders by deadline month.
 */
class TenderAnalytics
{
    protected static function decided(?int $onlyUser, Carbon $from, Carbon $to)
    {
        return DB::table('crm_tenders as t')->leftJoin('client_details as cd', 'cd.user_id', '=', 't.client_id')
            ->where('t.company_id', company()->id)->whereNull('t.deleted_at')
            ->whereBetween('t.deadline_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when($onlyUser, fn ($q) => $q->where(fn ($w) => $w->where('t.bid_owner_id', $onlyUser)->orWhere('t.created_by', $onlyUser)));
    }

    public static function overview(?int $onlyUser, Carbon $from, Carbon $to): array
    {
        $rows = self::decided($onlyUser, $from, $to)->get(['t.id', 't.status', 't.hold_from', 't.type', 't.deadline_at', 't.estimated_value', 't.award_value', 't.currency',
            't.service_line', 't.authority', 't.loss_reason', 't.submitted_at', 'cd.company_name']);
        $won = $rows->where('status', 'awarded');
        $lost = $rows->whereIn('status', ['not_awarded', 'disqualified']);
        $decided = $won->count() + $lost->count();
        $rate = fn ($g) => ($d = $g->whereIn('status', ['awarded', 'not_awarded', 'disqualified'])->count()) ? (int) round($g->where('status', 'awarded')->count() / $d * 100) : null;
        $group = fn ($key, $label) => $rows->groupBy($key)->map(fn ($g, $k) => ['label' => $label($k, $g), 'total' => $g->count(),
            'submitted' => $g->whereNotNull('submitted_at')->count(), 'won' => $g->where('status', 'awarded')->count(), 'rate' => $rate($g)])
            ->sortByDesc('total')->values()->all();
        $band = fn ($v) => $v === null ? 'Not set' : ((float) $v < 1000000 ? 'Below ₹10 L' : ((float) $v < 5000000 ? '₹10 L - 50 L' : ((float) $v < 20000000 ? '₹50 L - 2 Cr' : '₹2 Cr and more')));
        $gaps = DB::table('crm_tender_bidders as b')->join('crm_tenders as t', 't.id', '=', 'b.tender_id')->where('t.company_id', company()->id)->whereNull('t.deleted_at')
            ->whereIn('t.id', $rows->pluck('id')->all() ?: [0])->where('b.is_us', 1)->pluck('t.id')->map(fn ($id) => BidWork::l1((int) $id)['gap_pct'])->filter(fn ($g) => $g !== null);

        return [
            'total' => $rows->count(), 'active' => $rows->whereIn('status', Tenders::OPEN)->count(),
            'submitted' => $rows->whereNotNull('submitted_at')->count(), 'awaiting' => $rows->where('status', 'go_no_go')->count(),
            'won' => $won->count(), 'lost' => $lost->count(), 'award_rate' => $decided ? (int) round($won->count() / $decided * 100) : null,
            'won_value' => $won->sum(fn ($t) => (float) ($t->award_value ?? $t->estimated_value ?? 0)),
            'government' => $rows->where('type', 'government')->count(), 'private' => $rows->where('type', 'private')->count(),
            'avg_gap' => $gaps->isNotEmpty() ? round($gaps->avg(), 1) : null, 'gap_count' => $gaps->count(),
            'by_authority' => array_slice($group(fn ($t) => $t->company_name ?: ($t->authority ?: 'Not set'), fn ($k) => $k), 0, 10),
            'by_line' => $group(fn ($t) => $t->service_line ?: '', fn ($k) => Options::label('service_line', $k) ?: 'Not set'),
            'by_value' => $group(fn ($t) => $band($t->estimated_value), fn ($k) => $k),
            'loss_reasons' => $lost->groupBy('loss_reason')->map(fn ($g, $k) => ['label' => Options::label('tender_loss_reason', $k) ?: 'Not given', 'n' => $g->count()])
                ->sortByDesc('n')->values()->all(),
            'by_month' => $rows->groupBy(fn ($t) => Carbon::parse($t->deadline_at)->timezone(company()->timezone)->format('Y-m'))->sortKeys()
                ->map(fn ($g, $m) => ['label' => Carbon::createFromFormat('Y-m', $m)->translatedFormat('M Y'), 'total' => $g->count(), 'won' => $g->where('status', 'awarded')->count()])->values()->all(),
        ];
    }
}
