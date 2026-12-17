@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
@php
    use AppModules\CrmTenders\Services\Tenders;
    use AppModules\Crm\Support\Options;
    $t = $tender;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('crm.tenders.show', $t->id);
    $tabUrl = fn ($x) => $self . '?tab=' . $x;
    $dt = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone($tz)->translatedFormat('d M Y, H:i') : null;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : null;
    $money = fn ($v) => $v !== null ? $t->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 2, $t->currency) : null;
    [$band, $days] = Tenders::band($t);
    $ticked = array_filter(explode(',', (string) $t->checklist));
    $docs = Options::choices('tender_document');
    $kv = function (array $pairs) { $out = '<dl class="tn-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . e($v) . '</dd>'; } } return $out . '</dl>'; };
@endphp
<div class="crm-panel" id="tn-panel">
    <div class="crm-panel-head">
        <h4>{{ $t->title }}</h4>
        <span class="tn-status" style="--c: {{ Tenders::STATUSES[$t->status][1] }}">{{ __t(Tenders::STATUSES[$t->status][0]) }}</span>
        @if ($canEdit)<a href="{{ route('crm.tenders.edit', $t->id) }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>@endif
    </div>
    <div class="crm-muted mb-3">{{ $t->number }} · {{ __t(Tenders::TYPES[$t->type] ?? $t->type) }} · {{ $t->client_name ?: $t->authority }} · Bid owner {{ $t->owner_name ?: '--' }}
        @if ($lead) · Lead <a href="{{ route('crm.leads.show', $lead->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $lead->number }}</a>@endif
        @if ($t->client_id && Route::has('crm.accounts.360')) · <a href="{{ route('crm.accounts.360', $t->client_id) }}">{{ __('Company 360') }}</a>@endif</div>

    @if ($band === 'overdue' || $band === 'le3')
        <div class="tn-banner {{ $band === 'overdue' ? 'is-late' : 'is-soon' }}"><i class="fa fa-clock"></i>
            <span>{{ __(':v1 - :v2, not yet submitted.', ['v1' => $band === 'overdue' ? __('The submission deadline has passed') : __('Due in') . ' ' . ($days === 0 ? __('less than a day') : $days . ' day' . ($days === 1 ? '' : 's')), 'v2' => $dt($t->deadline_at)]) }}</span></div>
    @endif

    {{-- Go/No-Go: management decides (the approver themselves) --}}
    @if ($approval !== 'none')
        <div class="tn-banner is-{{ $approval }}">
            <i class="fa {{ $approval === 'approved' ? 'fa-check-circle' : ($approval === 'rejected' ? 'fa-times-circle' : 'fa-hourglass-half') }}"></i>
            <span>
                @if ($scorecard['score'] !== null)<b>{{ __('Bid / No-Bid score :v1 (:v2)', ['v1' => $scorecard['score'], 'v2' => \AppModules\CrmTenders\Services\Scorecard::recommendation($scorecard['score'])]) }}</b> ·
                @elseif ($approval === 'pending')<b>{{ __('No scorecard yet') }}</b> ·
                @endif
                @if ($approval === 'pending') {{ __('Go/No-Go waiting for') }} {{ $approvalRows->where('status', 'pending')->map(fn ($r) => $r->approver_id ? DB::table('users')->where('id', $r->approver_id)->value('name') : (DB::table('roles')->where('name', $r->approver_role)->value('display_name') ?: $r->approver_role))->implode(', ') }}.
                @elseif ($approval === 'approved') {{ __('Go approved - the bid can be prepared.') }}
                @else No-Go: {{ $approvalRows->firstWhere('status', 'rejected')->comment ?? '' }} @endif
            </span>
            @if ($myApproval)
                <span class="ml-auto d-inline-flex" style="gap: 8px">
                    <button type="button" class="btn btn-success btn-sm" id="tn-go"><i class="fa fa-check mr-1"></i>{{ __('Go') }}</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="tn-nogo">{{ __('No-Go') }}</button>
                </span>
            @endif
        </div>
    @endif

    @if ($next)
        <div class="d-flex flex-wrap mb-3" style="gap: 8px">
            @foreach ($next as $to)
                <a href="{{ route('crm.tenders.move.form', [$t->id, $to]) }}" class="btn btn-sm {{ in_array($to, ['cancelled', 'on_hold'], true) ? 'btn-outline-secondary' : 'btn-outline-primary' }}"
                   onclick="event.preventDefault(); crmReloadPanel(this.href)">
                    {{ $to === 'go_no_go' ? __('Request Go/No-Go approval') : ($t->status === 'on_hold' && $to !== 'cancelled' ? __('Resume (:stage)', ['stage' => __t(Tenders::STATUSES[$to][0])]) : __t(Tenders::STATUSES[$to][0])) }}</a>
            @endforeach
        </div>
    @endif

    <div class="crm-tabs">
        @foreach (['overview' => 'Overview', 'scorecard' => 'Bid / No-Bid', 'documents' => 'Documents', 'team' => 'Team tasks', 'emd' => 'EMD & guarantees',
            'amendments' => 'Corrigenda & queries', 'result' => 'Bidders & result', 'activities' => 'Activities', 'meetings' => 'Meetings', 'progress' => 'Progress', 'history' => 'History'] as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">{{ __t($label) }}
                @if ($key === 'scorecard' && $scorecard['score'] !== null)<span class="crm-count">{{ $scorecard['score'] }}</span>@endif
                @if ($key === 'team')<span class="crm-count">{{ $tasks->where('status', 'open')->count() }}</span>@endif
                @if ($key === 'emd')<span class="crm-count">{{ $securities->count() }}</span>@endif
                @if ($key === 'amendments')<span class="crm-count">{{ $corrigenda->count() + $queries->count() }}</span>@endif
                @if ($key === 'result' && $bidders->count())<span class="crm-count">{{ $bidders->count() }}</span>@endif
                @if ($key === 'documents')<span class="crm-count">{{ count($ticked) }}/{{ count($docs) }} · {{ $files->count() + $libraryDocs->count() }}</span>@endif
                @if ($key === 'activities')<span class="crm-count">{{ $activities->count() }}</span>@endif
                @if ($key === 'meetings')<span class="crm-count">{{ $meetings->where('status', 'planned')->count() }}</span>@endif</a>
        @endforeach
    </div>

    @if ($tab === 'overview')
        <div class="row">
            <div class="col-lg-7">
                <div class="crm-section">{{ __('Identity') }}</div>
                {!! $kv(['Reference no.' => $t->reference_no, 'Authority' => $t->authority, 'Account' => $t->client_name ? $t->client_name . ($t->client_code ? ' (' . $t->client_code . ')' : '') : null,
                    'Service line' => Options::show('service_line', $t->service_line), 'Portal' => $t->portal_url]) !!}
                <div class="crm-section mt-3">{{ __('Dates') }}</div>
                {!! $kv(['Published' => $d($t->publication_date), 'Pre-bid meeting' => $dt($t->prebid_at), 'Pre-bid link' => $t->prebid_link,
                    'Submission deadline' => $dt($t->deadline_at), 'Submitted' => $dt($t->submitted_at), 'Technical opening' => $dt($t->tech_opening_at),
                    'Financial opening' => $dt($t->fin_opening_at), 'Bid valid until' => $d($t->bid_validity_until)]) !!}
                @if ($t->description)<div class="crm-section mt-3">{{ __('Notes') }}</div><div class="f-13" style="white-space: pre-line">{{ $t->description }}</div>@endif
            </div>
            <div class="col-lg-5">
                <div class="crm-section">{{ __('Money') }}</div>
                {!! $kv(['Estimated value' => $money($t->estimated_value), 'Tender fee' => $money($t->tender_fee),
                    'EMD' => $t->emd_exempt ? 'Exempt - ' . $t->emd_exempt_details : $money($t->emd_amount)]) !!}
                <div class="crm-section mt-3">{{ __('Progress') }}</div>
                {!! $kv(['Pending action' => $t->next_action ? $t->next_action . ($t->next_action_date ? ' · ' . $d($t->next_action_date) : '') : null,
                    'Award reference' => $t->award_reference, 'Award value' => $money($t->award_value),
                    'Loss / cancel reason' => Options::show('tender_loss_reason', $t->loss_reason) ?: Options::show('tender_cancel_reason', $t->loss_reason),
                    'Competitor' => $t->competitor, 'Note' => $t->close_note,
                    'Opportunity' => $t->pending_opportunity && !Route::has('crm.opportunities.make') ? 'Made when Opportunities is switched on' : null]) !!}
                @if (Route::has('crm.opportunities.make') && ($t->status === 'awarded' || $t->lead_id))
                    <div class="f-13 mt-1">@include('crmopportunities::opportunities.link', ['kind' => 'tender', 'id' => $t->id, 'pending' => $t->pending_opportunity && $t->status === 'awarded'])</div>
                @endif
                @if ($t->portal_url)<a href="{{ $t->portal_url }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm mt-2"><i class="fa fa-external-link-alt mr-1"></i>{{ __('Open the portal') }}</a>@endif
                @if ($canEdit && \AppModules\CrmTenders\Services\TenderAccess::isManager())
                    <button type="button" class="btn btn-outline-danger btn-sm mt-2" onclick="crmDelete('{{ route('crm.tenders.destroy', $t->id) }}', '{{ __('The tender is removed from the register.') }}')">{{ __('Remove') }}</button>
                @endif
            </div>
        </div>
    @endif

    @if ($tab === 'documents')
        <div class="crm-section">{{ __('Checklist (:v1 of :v2)', ['v1' => count($ticked), 'v2' => count($docs)]) }}</div>
        <ul class="eg-check list-unstyled mb-3" style="columns: 2">
            @foreach ($docs as $k => $v)<li class="f-13 mb-1"><i class="fa {{ in_array($k, $ticked, true) ? 'fa-check-circle text-success' : 'fa-circle text-lightest' }} mr-1"></i>{{ $v }}</li>@endforeach
        </ul>
        @if ($canEdit)<a href="{{ route('crm.tenders.edit', $t->id) }}" class="f-13" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Tick documents') }}</a>@endif
        @if ($t->missing_docs_note)<div class="crm-warn mt-2">{{ __('Submitted without: :v1', ['v1' => $t->missing_docs_note]) }}</div>@endif
        @include('crmtenders::tenders.tabs.library')
        <div class="crm-section mt-3">{{ __('Uploads for this tender') }}</div>
        @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('documents')])
    @endif
    @if ($tab === 'scorecard') @include('crmtenders::tenders.tabs.scorecard') @endif
    @if ($tab === 'team') @include('crmtenders::tenders.tabs.team') @endif
    @if ($tab === 'emd') @include('crmtenders::tenders.tabs.emd') @endif
    @if ($tab === 'amendments') @include('crmtenders::tenders.tabs.amendments') @endif
    @if ($tab === 'result') @include('crmtenders::tenders.tabs.result') @endif
    @if ($tab === 'activities')
        @include('crm::partials.activities', ['activities' => $activities, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('activities')])
    @endif
    @if ($tab === 'meetings')
        @include('crm::partials.meetings', ['meetings' => $meetings, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('meetings'), 'staffList' => $staffList])
    @endif
    @if ($tab === 'progress')
        <ul class="crm-timeline">
            @foreach ($progress as $p)
                <li><span class="crm-dot"></span>
                    <div class="crm-when">{{ \Carbon\Carbon::parse($p->created_at)->timezone($tz)->translatedFormat('d M Y, H:i') }} · {{ $p->by_name ?: __('System') }}</div>
                    <div class="crm-what">@if ($p->from_status && $p->from_status !== $p->to_status){{ __t(Tenders::STATUSES[$p->from_status][0] ?? $p->from_status) }} → @endif<b>{{ __t(Tenders::STATUSES[$p->to_status][0] ?? $p->to_status) }}</b>{{ $p->note ? ' · ' . $p->note : '' }}</div>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($tab === 'history')
        @include('crm::partials.history', ['history' => $history, 'labels' => ['status' => 'Status', 'bid_owner_id' => 'Bid owner', 'deadline_at' => 'Deadline',
            'submitted_at' => 'Submitted', 'estimated_value' => 'Estimated value', 'currency' => 'Currency', 'emd_amount' => 'EMD', 'client_id' => 'Account', 'award_value' => 'Award value']])
    @endif
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json($t->number . ' · ' . $t->title)); @endif
        var decide = function (decision, comment) {
            $.easyAjax({ url: '{{ route('crm.tenders.decide', $t->id) }}', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', decision: decision, comment: comment || '' },
                success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ $self }}'); } } });
        };
        $('#tn-go').on('click', function () {
            Swal.fire({ title: {!! json_encode(__('Go ahead with this bid?')) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Comment (optional)')) !!}, showCancelButton: true, confirmButtonText: 'Go',
                customClass: { confirmButton: 'btn btn-success mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) { if (res.isConfirmed) { decide('approve', res.value); } });
        });
        $('#tn-nogo').on('click', function () {
            Swal.fire({ title: 'No-Go', input: 'text', inputPlaceholder: {!! json_encode(__('Why not? The bid owner sees this.')) !!}, showCancelButton: true, confirmButtonText: 'No-Go',
                customClass: { confirmButton: 'btn btn-danger mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false,
                preConfirm: function (v) { if (!v || !v.trim()) { Swal.showValidationMessage('Give the reason'); return false; } return v; } })
                .then(function (res) { if (res.isConfirmed) { decide('reject', res.value); } });
        });
    });
</script>
