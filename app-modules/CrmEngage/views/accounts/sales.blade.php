{{-- Company 360: opportunities by stage, with their quotes, and the purchase orders - what this person may see of them. --}}
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    use AppModules\CrmOpportunities\Services\OppAccess;
    use AppModules\CrmOpportunities\Services\Quotes;
    use AppModules\CrmPurchaseOrders\Services\PoAccess;
    use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
    $sum = fn ($rows, $field) => $rows->groupBy(fn ($r) => $r->currency ?: 'INR')->map(fn ($g, $c) => $c . ' ' . \AppModules\Crm\Support\Money::num((float) $g->sum($field), 0, $c))->implode(' + ');
@endphp
@if (class_exists(Opportunities::class) && \Illuminate\Support\Facades\Schema::hasTable('crm_opportunities') && OppAccess::canSee())
    @php
        $acOpps = OppAccess::scope(Opportunities::query())->where('o.client_id', $a->user_id)->orderByDesc('o.updated_at')->get();
        $acQuotes = \Illuminate\Support\Facades\DB::table('crm_quotes')->whereIn('opportunity_id', $acOpps->pluck('id'))->where('is_latest', 1)->whereNull('deleted_at')->orderByDesc('id')->get()->unique('opportunity_id')->keyBy('opportunity_id');
        $acOpen = $acOpps->whereIn('stage', Opportunities::OPEN);
    @endphp
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Opportunities') }}</h5>
            <p>{{ __(':v1 open · :v2 won · :v3 lost', ['v1' => $acOpen->count(), 'v2' => $acOpps->where('stage', 'closed_won')->count(), 'v3' => $acOpps->where('stage', 'closed_lost')->count()]) }}{{ $acOpen->isNotEmpty() ? ' · ' . __('open value') . ' ' . $sum($acOpen, 'estimated_value') : '' }}</p></div>
        <div class="crm-card-body">
            @foreach (Opportunities::STAGES as $k => [$label, $colour])
                @php $in = $acOpps->where('stage', $k); @endphp
                @continue($in->isEmpty())
                <div class="mb-1 mt-2"><span class="ld-status" style="--c: {{ $colour }}">{{ __t($label) }}</span> <span class="crm-muted">{{ $in->count() }} · {{ $sum($in, 'estimated_value') }}</span></div>
                @foreach ($in->take(5) as $o)
                    @php $qt = $acQuotes[$o->id] ?? null; @endphp
                    <div class="d-flex flex-wrap align-items-center mb-1" style="gap: 8px">
                        <a href="{{ route('crm.opportunities.show', $o->id) }}" class="openRightModal f-w-500">{{ $o->number }}</a>
                        <span class="crm-muted text-truncate" style="max-width: 220px">{{ $o->name }}</span>
                        @if ($qt)<a href="{{ route('crm.quotes.show', $qt->id) }}" class="openRightModal f-13">{{ $qt->number }}</a><span class="crm-muted">{{ __t(Quotes::label($qt->status)) }}</span>@endif
                        <span class="crm-muted ml-auto">{{ $o->currency }} {{ \AppModules\Crm\Support\Money::num((float) $o->estimated_value, 0, $o->currency) }}</span>
                    </div>
                @endforeach
                @if ($in->count() > 5)<div class="crm-muted">{{ __(':v1 more', ['v1' => $in->count() - 5]) }}</div>@endif
            @endforeach
            @if ($acOpps->isEmpty())<p class="crm-muted mb-0">{{ __('No opportunities with this account.') }}</p>@endif
        </div>
    </div>
@endif
@if (class_exists(PurchaseOrders::class) && \Illuminate\Support\Facades\Schema::hasTable('crm_purchase_orders') && PoAccess::canSee())
    @php
        $acPos = PoAccess::scope(PurchaseOrders::query())->where('p.client_id', $a->user_id)->orderByDesc('p.po_date')->get();
        $acLive = $acPos->where('status', '!=', 'cancelled');
    @endphp
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Purchase orders') }}</h5>
            <p>{{ $acLive->isNotEmpty() ? __(':v1 PO(s), :v2 before tax', ['v1' => $acLive->count(), 'v2' => $sum($acLive, 'value')]) : __('The orders this account placed with us.') }}</p></div>
        <div class="crm-card-body">
            @forelse ($acPos->take(10) as $po)
                <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 8px">
                    <a href="{{ route('crm.pos.show', $po->id) }}" class="openRightModal f-w-500">{{ $po->client_po_number }}</a>
                    <span class="ld-status" style="--c: {{ PurchaseOrders::STATUSES[$po->status][1] ?? '#667085' }}">{{ __t(PurchaseOrders::label($po->status)) }}</span>
                    @if ($po->verification !== 'verified' && $po->status !== 'cancelled')<span class="ld-status" style="--c: {{ PurchaseOrders::VERIFICATION[$po->verification][1] ?? '#667085' }}">{{ __t(PurchaseOrders::label($po->verification)) }}</span>@endif
                    <span class="crm-muted ml-auto">{{ $po->currency }} {{ \AppModules\Crm\Support\Money::num((float) $po->value, 0, $po->currency) }} · {{ $d($po->po_date) }}</span>
                </div>
            @empty
                <p class="crm-muted mb-0">{{ __('No purchase orders yet.') }}</p>
            @endforelse
            @if ($acPos->count() > 10)<div class="crm-muted">{{ __(':v1 more', ['v1' => $acPos->count() - 10]) }}</div>@endif
        </div>
    </div>
@endif
