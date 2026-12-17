@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    use AppModules\CrmOpportunities\Services\Quotes;
    use AppModules\Crm\Support\Options;
    $o = $opportunity;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('crm.opportunities.show', $o->id);
    $tabUrl = fn ($x) => $self . '?tab=' . $x;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : null;
    $money = fn ($v) => $v !== null ? $o->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 2, $o->currency) : null;
    $kv = function (array $pairs) { $out = '<dl class="op-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . e($v) . '</dd>'; } } return $out . '</dl>'; };
    $open = in_array($o->stage, Opportunities::OPEN, true);
    $late = $open && $o->next_step_date && $o->next_step_date < now($tz)->toDateString();
    $latest = $quotes->firstWhere('is_latest', 1);
@endphp
<div class="crm-panel" id="op-panel">
    <div class="crm-panel-head">
        <h4>{{ $o->name }}</h4>
        <span class="op-stage" style="--c: {{ Opportunities::STAGES[$o->stage][1] }}">{{ __t(Opportunities::label($o->stage)) }} · {{ $o->probability }}%</span>
        @if (Route::has('crm-ai.desk') && in_array($o->stage, Opportunities::OPEN, true))@include('crmai::risk-badge')@endif
        @if (Route::has('crm-ai.brief'))<a href="{{ route('crm-ai.brief', ['opportunity', $o->id]) }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-magic mr-1"></i>{{ __('Brief me') }}</a>@endif
        @if ($canEdit)<a href="{{ route('crm.opportunities.edit', $o->id) }}" class="btn btn-outline-secondary btn-sm {{ Route::has('crm-ai.brief') ? '' : 'ml-auto' }}" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>@endif
    </div>
    <div class="crm-muted mb-3">{{ $o->number }} · {{ Options::show('opportunity_type', $o->opp_type) }} · {{ $o->client_name ?: '--' }} · Owner {{ $o->owner_name ?: '--' }}
        @if ($lead) · Lead <a href="{{ route('crm.leads.show', $lead->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $lead->number }}</a>@endif
        @if ($tender && Route::has('crm.tenders.show')) · Tender <a href="{{ route('crm.tenders.show', $tender->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $tender->number }}</a>@endif
        @if ($parent) · Part of <a href="{{ route('crm.opportunities.show', $parent->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $parent->number }}</a>@endif
        @if ($o->client_id && Route::has('crm.accounts.360')) · <a href="{{ route('crm.accounts.360', $o->client_id) }}">{{ __('Company 360') }}</a>@endif</div>

    @if ($late)
        <div class="op-banner is-late"><i class="fa fa-clock"></i><span>{{ __('Next step overdue since :v1: :v2', ['v1' => $d($o->next_step_date), 'v2' => $o->next_step]) }}</span></div>
    @endif
    @if ($o->stage === 'solve' && $review && $review->status === 'pending')
        <div class="op-banner is-pending"><i class="fa fa-hourglass-half"></i><span>{{ __('Technical review with :v1 since :v2.', ['v1' => $review->reviewer_name ?: __('the reviewer'), 'v2' => \Carbon\Carbon::parse($review->created_at)->timezone($tz)->translatedFormat('d M')]) }}</span>
            @if ($canReview)<a href="#" class="btn btn-primary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl('review') }}')">{{ __('Record the review') }}</a>@endif</div>
    @endif
    @if ($o->stage === 'closed_won')
        <div class="op-banner is-ok"><i class="fa fa-trophy"></i><span>Won {{ $o->closed_at ? \Carbon\Carbon::parse($o->closed_at)->timezone($tz)->translatedFormat('d M Y') : '' }}
            · {{ $money($o->estimated_value) }}{{ $o->award_reference ? ' · ' . $o->award_reference : '' }}.
            @if ($o->pending_po && !Route::has('crm.pos.create')) The purchase order and project hand-off follow when Purchase Orders is switched on.@endif</span>
            @if ($o->pending_po && Route::has('crm.pos.create') && \AppModules\CrmPurchaseOrders\Services\PoAccess::canAdd())
                <a href="{{ route('crm.pos.create', ['opportunity' => $o->id]) }}" class="btn btn-primary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-file-signature mr-1"></i>{{ __('Record PO') }}</a>
            @elseif ($o->pending_po && Route::has('crm.pos.create'))<span class="crm-muted">{{ __('Waiting for the PO.') }}</span>@endif</div>
    @elseif ($o->stage === 'closed_lost')
        <div class="op-banner is-rejected"><i class="fa fa-times-circle"></i><span>Lost: {{ Options::show('opportunity_loss_reason', $o->loss_reason) }}{{ $o->competitor ? ' · to ' . $o->competitor : '' }}{{ $o->loss_note ? ' · ' . $o->loss_note : '' }}
            {{ $o->reengage_date ? ' · ' . __('re-engage') . ' ' . $d($o->reengage_date) : '' }}</span></div>
    @endif
    @if (Route::has('crm.pos.show') && ($pos = \AppModules\CrmPurchaseOrders\Services\PurchaseOrders::forOpportunity((int) $o->id))->count())
        <div class="op-banner is-info"><i class="fa fa-file-signature"></i><span>{{ $pos->count() === 1 ? 'PO' : __('POs') }}:
            @foreach ($pos as $x)<a href="{{ route('crm.pos.show', $x->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $x->number }}</a>
                ({{ $x->client_po_number }}, {{ __t(\AppModules\CrmPurchaseOrders\Services\PurchaseOrders::VERIFICATION[$x->verification][0]) }}){{ !$loop->last ? ',' : '' }}@endforeach</span>
            @if (\AppModules\CrmPurchaseOrders\Services\PoAccess::canAdd() && $o->stage === 'closed_won')<a href="{{ route('crm.pos.create', ['opportunity' => $o->id]) }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Another PO') }}</a>@endif</div>
    @endif

    @if ($next)
        <div class="d-flex flex-wrap mb-3" style="gap: 8px">
            @foreach ($next as $to)
                <a href="{{ route('crm.opportunities.move.form', [$o->id, $to]) }}" class="btn btn-sm {{ $to === 'closed_lost' ? 'btn-outline-secondary' : ($to === 'closed_won' ? 'btn-outline-success' : 'btn-outline-primary') }}"
                   onclick="event.preventDefault(); crmReloadPanel(this.href)">
                    {{ $o->stage === 'closed_lost' ? __('Reopen') : (array_search($to, array_keys(Opportunities::STAGES)) < array_search($o->stage, array_keys(Opportunities::STAGES)) && $to !== 'closed_lost' ? __('Back to :stage', ['stage' => __t(Opportunities::label($to))]) : __t(Opportunities::label($to))) }}</a>
            @endforeach
            @if ($canEdit && $open)
                <a href="{{ $latest && !in_array($latest->status, Quotes::EDITABLE, true) ? route('crm.quotes.show', $latest->id) : ($latest ? route('crm.quotes.edit', $latest->id) : route('crm.quotes.create', ['opportunity' => $o->id])) }}"
                   class="btn btn-sm btn-outline-secondary ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-file-invoice mr-1"></i>{{ $latest ? __('Quote') . ' ' . $latest->number : __('Prepare quote') }}</a>
            @endif
        </div>
    @endif

    <div class="crm-tabs">
        @foreach (['overview' => 'Overview', 'requirements' => 'Requirements', 'documents' => 'Documents', 'review' => 'Technical review', 'quotes' => 'Quotes',
            'activities' => 'Activities', 'meetings' => 'Meetings', 'gates' => 'Stage gates', 'progress' => 'Progress', 'history' => 'History'] as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">{{ __t($label) }}
                @if ($key === 'documents')<span class="crm-count">{{ $files->count() }}</span>@endif
                @if ($key === 'review' && $review)<span class="crm-count">{{ $review->status === 'done' ? (Opportunities::OUTCOMES[$review->outcome] ?? '') : 'pending' }}</span>@endif
                @if ($key === 'quotes')<span class="crm-count">{{ $quotes->count() }}</span>@endif
                @if ($key === 'activities')<span class="crm-count">{{ $activities->count() }}</span>@endif
                @if ($key === 'meetings')<span class="crm-count">{{ $meetings->where('status', 'planned')->count() }}</span>@endif
                @if ($key === 'gates' && $gaps)<span class="crm-count">{{ count($gaps) }}</span>@endif</a>
        @endforeach
    </div>

    @if ($tab === 'overview')
        <div class="row">
            <div class="col-lg-7">
                <div class="crm-section">{{ __('The requirement') }}</div>
                @if ($o->description)<div class="f-13 mb-2" style="white-space: pre-line">{{ $o->description }}</div>@else<p class="crm-muted">{{ __('No description yet (needed before Solve).') }}</p>@endif
                {!! $kv(['Account' => $o->client_name ? $o->client_name . ($o->client_code ? ' (' . $o->client_code . ')' : '') : null,
                    'Primary contact' => $contacts[$o->contact_id] ?? null, 'Decision maker' => $contacts[$o->decision_maker_id] ?? null,
                    'Other contacts' => collect(explode(',', (string) $o->other_contact_ids))->map(fn ($id) => $contacts[$id] ?? null)->filter()->implode(', ') ?: null,
                    'Service line' => Opportunities::lineLabel($o->service_line), 'Procurement' => Options::show('procurement_type', $o->procurement_type),
                    'Location' => $o->location, 'Competitor' => $o->competitor]) !!}
                @if ($children->count())
                    <div class="crm-section mt-3">{{ __('Expansions / change orders') }}</div>
                    @foreach ($children as $c)<div class="f-13"><a href="{{ route('crm.opportunities.show', $c->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $c->number }}</a> · {{ $c->name }} · {{ __t(Opportunities::label($c->stage)) }}</div>@endforeach
                @endif
            </div>
            <div class="col-lg-5">
                <div class="crm-section">{{ __('Value and dates') }}</div>
                {!! $kv(['Estimated value' => $money($o->estimated_value), 'Rate to INR' => $o->currency !== 'INR' ? $o->exchange_rate : null,
                    'Probability' => $o->probability . '%', 'Expected revenue' => $money(Opportunities::expected($o)), 'Budget' => Options::show('budget_status', $o->budget_status),
                    'Expected close' => $d($o->expected_close_date), 'Expected start' => $d($o->expected_start_date),
                    'Next step' => $o->next_step ? $o->next_step . ($o->next_step_date ? ' · ' . $d($o->next_step_date) : '') : null]) !!}
                <div class="crm-section mt-3">{{ __('People') }}</div>
                {!! $kv(['Owner' => $o->owner_name, 'Follow-up owner' => $people[$o->followup_owner_id] ?? null, 'Technical reviewer' => $people[$o->reviewer_id] ?? null,
                    'Hand-off to' => $people[$o->handoff_owner_id] ?? null, 'Created by' => $people[$o->created_by] ?? null]) !!}
                <div class="d-flex flex-wrap mt-2" style="gap: 8px">
                    @if ($canEdit && $o->stage === 'closed_won' && \AppModules\CrmOpportunities\Services\OppAccess::canAdd())
                        <a href="{{ route('crm.opportunities.create', ['parent' => $o->id]) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-plus mr-1"></i>{{ __('Expansion / change order') }}</a>
                    @endif
                    @if ($canEdit && \AppModules\CrmOpportunities\Services\OppAccess::isManager())
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="crmDelete('{{ route('crm.opportunities.destroy', $o->id) }}', '{{ __('The opportunity is removed from the pipeline.') }}')">{{ __('Remove') }}</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
    @if ($tab === 'requirements') @include('crmopportunities::opportunities.tabs.requirements') @endif
    @if ($tab === 'documents')
        <p class="crm-muted">{{ __('Requirement documents (RFP, BOQ, drawings), the quote sent, and the PO / award document go here; the lead\'s documents were copied over.') }}</p>
        @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit || $canReview, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('documents')])
    @endif
    @if ($tab === 'review') @include('crmopportunities::opportunities.tabs.review') @endif
    @if ($tab === 'quotes') @include('crmopportunities::opportunities.tabs.quotes') @endif
    @if ($tab === 'activities')
        @include('crm::partials.activities', ['activities' => $activities, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('activities')])
    @endif
    @if ($tab === 'meetings')
        @include('crm::partials.meetings', ['meetings' => $meetings, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('meetings'), 'staffList' => $staffList])
    @endif
    @if ($tab === 'gates')
        @if ($gaps)<div class="op-banner is-warn"><i class="fa fa-exclamation-triangle"></i><span>{{ __('Gaps to close at :v1: :v2.', ['v1' => __t(Opportunities::label($o->stage)), 'v2' => implode('; ', $gaps)]) }}</span></div>@endif
        <p class="crm-muted">{{ __('Bold items block the move; the others are warnings - the move goes ahead and the owner is told.') }}</p>
        <div class="op-gates">
            @foreach ($gates as $title => $items)
                <div class="op-gate"><h6>{{ $title }}</h6><ul>
                    @foreach ($items as [$label, $ok, $hard])
                        <li class="{{ $hard ? 'f-w-500' : 'soft' }}"><i class="fa {{ $ok ? 'fa-check-circle text-success' : ($hard ? 'fa-times-circle text-danger' : 'fa-circle text-lightest') }} mr-1"></i>{{ __t($label) }}</li>
                    @endforeach
                </ul></div>
            @endforeach
        </div>
    @endif
    @if ($tab === 'progress')
        <ul class="crm-timeline">
            @foreach ($progress as $p)
                <li><span class="crm-dot"></span>
                    <div class="crm-when">{{ \Carbon\Carbon::parse($p->created_at)->timezone($tz)->translatedFormat('d M Y, H:i') }} · {{ $p->by_name ?: __('System') }}</div>
                    <div class="crm-what">@if ($p->from_stage && $p->from_stage !== $p->to_stage){{ __t(Opportunities::label($p->from_stage)) }} → @endif<b>{{ __t(Opportunities::label($p->to_stage)) }}</b>{{ $p->note ? ' · ' . $p->note : '' }}</div>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($tab === 'history')
        @include('crm::partials.history', ['history' => $history, 'labels' => ['stage' => 'Stage', 'owner_id' => 'Owner', 'followup_owner_id' => 'Follow-up owner',
            'reviewer_id' => 'Technical reviewer', 'estimated_value' => 'Estimated value', 'currency' => 'Currency', 'probability' => 'Probability',
            'expected_close_date' => 'Expected close date', 'expected_start_date' => 'Expected start date', 'client_id' => 'Account', 'decision_maker_id' => 'Decision maker',
            'service_line' => 'Service line', 'loss_reason' => 'Loss reason']])
    @endif
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json($o->number . ' · ' . $o->name)); @endif
    });
</script>
