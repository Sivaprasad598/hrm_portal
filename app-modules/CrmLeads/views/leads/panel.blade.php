@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    use AppModules\Crm\Support\Options;
    use AppModules\CrmLeads\Services\Leads;
    use AppModules\CrmLeads\Services\FitScore;
    use AppModules\CrmLeads\Services\Questionnaire;
    $l = $lead;
    $fmt = company()->date_format;
    $self = route('crm.leads.show', $l->id);
    $tabUrl = fn ($t) => $self . '?tab=' . $t;
    $today = now(company()->timezone)->toDateString();
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '--';
    [$done, $total] = Questionnaire::progress($answers, $lines);
    $kv = function (array $pairs) { $out = '<dl class="ld-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '' && $v !== '--') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . e($v) . '</dd>'; } } return $out . '</dl>'; };
@endphp
<div class="crm-panel" id="ld-panel">
    <div class="crm-panel-head">
        <h4>{{ $l->company_name }}</h4>
        <span class="ld-status" style="--c: {{ Leads::STATUSES[$l->status][1] }}">{{ __t(Leads::STATUSES[$l->status][0]) }}</span>
        <span class="ld-score {{ $l->fit_score >= $threshold ? 'is-ok' : '' }}" title="Fit score (needs {{ $threshold }} to qualify)">{{ $l->fit_score }}</span>
        @if ($l->rating)<span class="ld-rating" data-v="{{ $l->rating }}">{{ Options::show('lead_rating', $l->rating) }}</span>@endif
        @if (Route::has('crm-ai.desk') && in_array($l->status, \AppModules\CrmAi\Services\LeadPriority::OPEN, true))@include('crmai::lead-badge')@endif
        <span class="ml-auto d-inline-flex flex-wrap" style="gap: 6px">
            @if (Route::has('crm-ai.brief'))<a href="{{ route('crm-ai.brief', ['lead', $l->id]) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)" title="{{ __('Where it stands, risks and what to do next') }}"><i class="fa fa-magic mr-1"></i>{{ __('Brief me') }}</a>@endif
            @if (Route::has('crm.contact'))
                <a href="{{ route('crm.contact', ['lead', $l->id]) }}" class="btn btn-primary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)" title="{{ __('Call, WhatsApp or email') }}"><i class="fa fa-phone-alt mr-1"></i>{{ __('Contact') }}</a>
                @if ($canEdit && $l->status !== 'converted')
                    <a href="{{ route('crm.quick-log', ['lead', $l->id]) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)" title="{{ __('Log what happened and set the next step') }}"><i class="fa fa-check mr-1"></i>{{ __('Log') }}</a>
                @endif
            @endif
            @if ($canEdit)
                <a href="{{ route('crm.leads.edit', $l->id) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>
            @endif
            @if (Route::has('crm.leads.merge.form') && \AppModules\CrmLeads\Services\LeadAccess::isManager() && $l->status !== 'converted')
                <a href="{{ route('crm.leads.merge.form', $l->id) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)" title="{{ __('Merge a duplicate into this lead') }}"><i class="fa fa-compress-alt"></i></a>
            @endif
        </span>
    </div>
    <div class="crm-muted mb-3">{{ $l->number }} · {{ Leads::name($l) }}{{ $l->title ? ', ' . $l->title : '' }} · {{ Leads::lines()[$l->service_line] ?? $l->service_line }}
        · {{ __('Owner') }} {{ $l->owner_name ?: '--' }}
        @if ($account) · Account <a href="{{ route('crm.accounts.show', $account->user_id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $account->company_name }}{{ $account->client_code ? ' (' . $account->client_code . ')' : '' }}</a>@endif
        @if (class_exists(\AppModules\CrmEngage\Services\Engage::class) && in_array($l->status, Leads::OPEN, true))
            @php [$egBand, $egDays] = \AppModules\CrmEngage\Services\Engage::band(\AppModules\CrmEngage\Services\Engage::lastTouch([$l->id])[$l->id] ?? null, $l->created_at); @endphp
            @include('crmengage::styles')
            · <span class="eg-age" data-v="{{ $egBand }}">{{ \AppModules\CrmEngage\Services\Engage::bandLabel($egBand, $egDays) }}</span>
        @endif
        @if ($l->utm_source ?? null) · {{ __('from') }} {{ $l->utm_source }}{{ $l->utm_campaign ? ' / ' . $l->utm_campaign : '' }}@endif
    </div>

    @if ($flags)
        <div class="ld-flags">@foreach ($flags as [$k, $text])<span>{{ __m($text) }}</span>@endforeach</div>
    @endif

    {{-- hand-off: the sales person accepts or rejects --}}
    @if ($l->handoff_status === 'pending')
        <div class="ld-banner is-handoff">
            <i class="fa fa-inbox"></i>
            <span>{{ __('Qualified and handed to') }} <b>{{ $l->handoff_name ?: __('the Sales Manager queue') }}</b> to accept or reject
                @if ($l->handoff_due_at) by {{ \Carbon\Carbon::parse($l->handoff_due_at)->timezone(company()->timezone)->translatedFormat($fmt) }}@endif.</span>
            @if ($canAnswerHandoff)
                <span class="ml-auto d-inline-flex" style="gap: 8px">
                    <button type="button" class="btn btn-success btn-sm" id="ld-accept"><i class="fa fa-check mr-1"></i>{{ __('Accept') }}</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="ld-reject">{{ __('Reject') }}</button>
                </span>
            @endif
        </div>
    @endif

    @if (in_array($l->status, Leads::OPEN, true) && $l->next_action)
        @php $late = $l->next_action_date && $l->next_action_date < $today; @endphp
        <div class="ld-banner {{ $late ? 'is-late' : 'is-next' }}">
            <i class="fa fa-flag"></i><span><b>{{ __('Next:') }}</b> {{ $l->next_action }} · {{ $d($l->next_action_date) }}{{ $late ? ' (' . __('overdue') . ')' : '' }}</span>
        </div>
    @endif

    {{-- a lead whose procurement type is Tender has its tender record (SRS 3.9 / 3.12) --}}
    @if ($l->procurement_type === 'tender' && Route::has('crm.tenders.show'))
        @php $lTenders = DB::table('crm_tenders')->where('lead_id', $l->id)->whereNull('deleted_at')->orderByDesc('id')->get(['id', 'number', 'status', 'deadline_at']); @endphp
        <div class="ld-banner is-next"><i class="fa fa-file-contract"></i>
            @if ($lTenders->isNotEmpty())
                <span>Tender:
                    @foreach ($lTenders as $lt)<a href="{{ route('crm.tenders.show', $lt->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)" class="f-w-500">{{ $lt->number }}</a>
                        ({{ __t(\AppModules\CrmTenders\Services\Tenders::STATUSES[$lt->status][0] ?? $lt->status) }}, due {{ \Carbon\Carbon::parse($lt->deadline_at)->timezone(company()->timezone)->translatedFormat('d M') }}){{ !$loop->last ? ',' : '' }} @endforeach</span>
            @else
                <span>{{ __('This lead is a tender: register it to track the deadline, EMD, documents and the Go/No-Go.') }}</span>
                @if (\AppModules\CrmTenders\Services\TenderAccess::canAdd())
                    <a href="{{ route('crm.tenders.create', ['lead' => $l->id]) }}" class="btn btn-primary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-plus mr-1"></i>{{ __('Register the tender') }}</a>
                @endif
            @endif
        </div>
    @endif

    @if ($l->status === 'converted')
        <div class="ld-banner is-next"><i class="fa fa-check-circle text-success"></i>
            <span>Converted {{ $d($l->converted_at) }}. The lead is read-only.
                @if (View::exists('crmopportunities::opportunities.link') && Route::has('crm.opportunities.make'))
                    @include('crmopportunities::opportunities.link', ['kind' => 'lead', 'id' => $l->id, 'pending' => $l->pending_opportunity])
                @else{{ $l->pending_opportunity ? ' ' . __('Its opportunity is made when Opportunities is switched on.') : '' }}@endif</span></div>
    @endif

    @if ($next)
        <div class="ld-moves">
            @foreach ($next as $to)
                @if ($to === 'converted')
                    <a href="{{ route('crm.leads.convert.form', $l->id) }}" class="btn btn-primary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-exchange-alt mr-1"></i>{{ __('Convert') }}</a>
                @else
                    <a href="{{ route('crm.leads.move.form', [$l->id, $to]) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">
                        {{ $l->status === 'disqualified' ? __('Reopen') : __t(['qualified' => 'Qualify', 'disqualified' => 'Disqualify', 'nurture' => 'Nurture', 'returned' => 'Return to research'][$to] ?? null) ?? __('Mark :stage', ['stage' => __t(Leads::STATUSES[$to][0])]) }}
                    </a>
                @endif
            @endforeach
        </div>
    @endif

    <div class="crm-tabs">
        @foreach (['overview' => 'Overview', 'requirements' => 'Requirements', 'activities' => 'Activities', 'meetings' => 'Meetings', 'files' => 'Files', 'history' => 'History'] as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">{{ __t($label) }}
                @if ($key === 'requirements')<span class="crm-count">{{ $done }}/{{ $total }}</span>@endif
                @if ($key === 'activities')<span class="crm-count">{{ $activities->count() }}</span>@endif
                @if ($key === 'meetings')<span class="crm-count">{{ $meetings->where('status', 'planned')->count() }}</span>@endif
                @if ($key === 'files')<span class="crm-count">{{ $files->count() }}</span>@endif
            </a>
        @endforeach
    </div>

    @if ($tab === 'overview')
        <div class="row">
            <div class="col-lg-7">
                <div class="crm-section">{{ __('Contact') }}</div>
                {!! $kv(['Name' => trim(Options::show('salutation', $l->salutation) . ' ' . Leads::name($l)), 'Designation' => $l->title,
                    'Role' => Options::show('contact_role', $l->contact_role), 'Email' => trim($l->email . ($l->email2 ? ', ' . $l->email2 : ''), ', '),
                    'Mobile / phone' => trim($l->mobile . ($l->phone ? ' / ' . $l->phone : ''), ' /'), 'Prefers' => Options::show('preferred_contact', $l->preferred_contact)]) !!}
                <div class="crm-section mt-3">{{ __('Company') }}</div>
                {!! $kv(['Website' => $l->website, 'Industry' => Options::show('industry', $l->industry), 'Client type' => Options::show('client_type', $l->client_type),
                    'Address' => implode(', ', array_filter([$l->street, $l->city, $l->state, $l->postcode])), 'Source' => Options::show('lead_source', $l->source),
                    'Campaign' => $l->campaign]) !!}
                <div class="crm-section mt-3">{{ __('Decision') }}</div>
                {!! $kv(['Trigger' => $l->trigger, 'Decision maker' => trim($l->decision_maker_name . ($l->decision_maker_title ? ' (' . $l->decision_maker_title . ')' : '')),
                    'Budget' => Options::show('budget_status', $l->budget_status), 'Procurement' => Options::show('procurement_type', $l->procurement_type),
                    'Competitor' => $l->competitor, 'Expected decision' => $l->expected_decision_date ? $d($l->expected_decision_date) : null,
                    'Estimated value' => $l->estimated_value !== null ? $l->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $l->estimated_value, 2, $l->currency) : null,
                    'Timeline' => Options::show('expected_timeline', $l->expected_timeline)]) !!}
                @if ($l->status === 'disqualified' || $l->status === 'nurture' || $l->return_reason || $l->qualified_override)
                    <div class="crm-section mt-3">{{ __('Status notes') }}</div>
                    {!! $kv(['Disqualified for' => $l->status === 'disqualified' ? trim(Options::show('disqualify_reason', $l->disqualify_reason) . ' ' . $l->disqualify_note) : null,
                        'Nurture' => $l->status === 'nurture' ? trim(Options::show('nurture_reason', $l->nurture_reason) . ' ' . $l->nurture_note) . ' · re-check ' . $d($l->recheck_date) . ' · cycle ' . $l->nurture_cycles : null,
                        'Returned because' => $l->return_reason, 'Qualified below threshold' => $l->qualified_override]) !!}
                @endif
                @if ($l->description)
                    <div class="crm-section mt-3">{{ __('Description') }}</div><div class="f-13" style="white-space: pre-line">{{ $l->description }}</div>
                @endif
            </div>
            <div class="col-lg-5">
                <div class="crm-section">{{ __('Fit score :v1 / 100', ['v1' => $l->fit_score]) }} <span class="crm-muted text-none">({{ __('needs') }} {{ $threshold }})</span></div>
                <div class="ld-fit">
                    @foreach (FitScore::FACTORS as $k => [$label, $max])
                        <span>{{ __t($label) }}</span><b>{{ $breakdown[$k] ?? 0 }} / {{ $max }}</b>
                        <div class="bar"><span style="width: {{ round(($breakdown[$k] ?? 0) / $max * 100) }}%"></span></div>
                    @endforeach
                </div>
                @if (class_exists(\AppModules\CrmEngage\Services\Checklist::class) && in_array($l->status, ['new', 'researching', 'contacted', 'nurture', 'returned'], true))
                    @php $chk = \AppModules\CrmEngage\Services\Checklist::for($l); @endphp
                    @include('crmengage::styles')
                    <div class="crm-section mt-3">{{ $chk['ready'] ? __('Ready to qualify') : __('To qualify') }}</div>
                    <ul class="eg-check">
                        @foreach ($chk['items'] as $it)
                            <li class="{{ $it['done'] ? 'ok' : 'no' }}"><i class="fa {{ $it['done'] ? 'fa-check-circle' : 'fa-circle' }}"></i>
                                <span>{{ __t($it['label']) }}@if (!$it['done'] && $it['tip'])<span class="tip">{{ $it['tip'] }}
                                    @if ($canEdit) <a href="{{ $it['tab'] === 'activities' ? $tabUrl('activities') : route('crm.leads.edit', $l->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $it['tab'] === 'activities' ? __('Log it') : __('Fill it') }}</a>@endif</span>@endif</span></li>
                        @endforeach
                        @if ($chk['score'] < $chk['threshold'])
                            <li class="no"><i class="fa fa-circle"></i><span>Fit score {{ $chk['score'] }} - {{ $chk['threshold'] }} needed
                                @foreach (array_slice($chk['gaps'], 0, 3) as $g)<span class="tip">+{{ $g['gain'] }} {{ __t($g['label']) }}: {{ $g['tip'] }}</span>@endforeach</span></li>
                        @else
                            <li class="ok"><i class="fa fa-check-circle"></i><span>{{ __('Fit score :v1 (needs :v2)', ['v1' => $chk['score'], 'v2' => $chk['threshold']]) }}</span></li>
                        @endif
                    </ul>
                @endif
            </div>
        </div>
    @endif

    @if ($tab === 'requirements')
        @forelse ($lines as $line)
            <div class="crm-section">{{ Options::show('service_line', $line) }} {{ __('requirements') }}</div>
            @php $pairs = []; foreach (Questionnaire::for($line) as $k => [$label, $type]) { if (isset($answers[$line][$k])) { $pairs[$label] = Questionnaire::show($answers[$line][$k], $type); } } @endphp
            {!! $pairs ? $kv($pairs) : '<p class="crm-muted">' . e(__('Nothing answered yet.')) . '</p>' !!}
        @empty
            <p class="crm-muted">{{ __('No service line chosen.') }}</p>
        @endforelse
        @if ($canEdit)<a href="{{ route('crm.leads.edit', $l->id) }}" class="btn btn-outline-secondary btn-sm mt-2" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Answer / change') }}</a>@endif
    @endif

    @if ($tab === 'activities')
        @include('crm::partials.activities', ['activities' => $activities, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('activities')])
    @endif
    @if ($tab === 'meetings')
        @include('crm::partials.meetings', ['meetings' => $meetings, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('meetings'), 'staffList' => $staffList])
    @endif
    @if ($tab === 'files')
        @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('files')])
    @endif
    @if ($tab === 'history')
        @include('crm::partials.history', ['history' => $history, 'labels' => ['status' => 'Status', 'owner_id' => 'Owner', 'sdr_id' => 'SDR', 'handoff_to_id' => 'Handed to',
            'estimated_value' => 'Estimated value', 'currency' => 'Currency', 'expected_decision_date' => 'Expected decision', 'budget_status' => 'Budget',
            'service_line' => 'Service line', 'rating' => 'Rating', 'next_action_date' => 'Next follow-up', 'client_id' => 'Account',
            'disqualify_reason' => 'Disqualify reason', 'nurture_reason' => 'Nurture reason']])
    @endif
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json($l->number . ' · ' . $l->company_name)); @endif
        $('#ld-accept').on('click', function () {
            $.easyAjax({ url: '{{ route('crm.leads.accept', $l->id) }}', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' },
                success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ $self }}'); } } });
        });
        $('#ld-reject').on('click', function () {
            Swal.fire({ title: {!! json_encode(__('Reject this lead?')) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Why? It goes back to the SDR.')) !!}, showCancelButton: true, confirmButtonText: {!! json_encode(__('Reject')) !!},
                customClass: { confirmButton: 'btn btn-danger mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false,
                preConfirm: function (v) { if (!v || !v.trim()) { Swal.showValidationMessage('Give the reason'); return false; } return v; } })
                .then(function (res) {
                    if (!res.isConfirmed) { return; }
                    $.easyAjax({ url: '{{ route('crm.leads.reject', $l->id) }}', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', reason: res.value },
                        success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ $self }}'); } } });
                });
        });
    });
</script>
