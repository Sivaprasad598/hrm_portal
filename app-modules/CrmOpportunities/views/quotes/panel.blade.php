@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Quotes;
    use AppModules\Crm\Support\Options;
    $q = $quote;
    $o = $opportunity;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('crm.quotes.show', $q->id);
    $m = fn ($v) => $q->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 2, $q->currency);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $kv = function (array $pairs) { $out = '<dl class="op-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . e($v) . '</dd>'; } } return $out . '</dl>'; };
    $roleName = fn ($r) => $r->approver_id ? DB::table('users')->where('id', $r->approver_id)->value('name') : Quotes::roleName((string) $r->approver_role);
@endphp
<div class="crm-panel" id="qt-panel">
    <div class="crm-panel-head">
        <h4>{{ $q->number }}</h4>
        <span class="op-stage" style="--c: {{ Quotes::STATUSES[$q->status][1] }}">{{ __t(Quotes::label($q->status)) }}</span>
        <span class="ml-auto d-inline-flex" style="gap: 6px">
            <a href="{{ route('crm.quotes.pdf', $q->id) }}?view=1" target="_blank" class="btn btn-outline-secondary btn-sm no-swap"><i class="fa fa-eye mr-1"></i>{{ __('Preview') }}</a>
            <a href="{{ route('crm.quotes.pdf', $q->id) }}" class="btn btn-outline-secondary btn-sm no-swap" download><i class="fa fa-file-pdf mr-1"></i>PDF</a>
            @if ($canEdit)<a href="{{ route('crm.quotes.edit', $q->id) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>@endif
        </span>
    </div>
    <div class="crm-muted mb-3"><a href="{{ route('crm.opportunities.show', $o->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $o->number }}</a> · {{ $o->name }} · {{ $o->client_name }}
        · prepared by {{ $q->prepared_name ?: '--' }}</div>

    {{-- approval (AC-5.12) --}}
    @if ($q->status === 'pending_approval')
        <div class="op-banner is-pending"><i class="fa fa-hourglass-half"></i>
            <span><b>{{ __('Waiting for :v1', ['v1' => $approvalRows->where('status', 'pending')->map($roleName)->implode(', ')]) }}</b>{{ $approvalRows->count() > 1 ? ' (' . __('level') . ' ' . ($approvalRows->firstWhere('status', 'pending')->level ?? '') . ' of ' . $approvalRows->count() . ')' : '' }}: {{ $q->approval_reasons }}</span>
            @if ($myApproval)
                <span class="ml-auto d-inline-flex" style="gap: 8px">
                    <button type="button" class="btn btn-success btn-sm" id="qt-approve"><i class="fa fa-check mr-1"></i>{{ __('Approve') }}</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="qt-reject">{{ __('Reject') }}</button>
                </span>
            @endif
        </div>
    @elseif ($q->status === 'rejected')
        <div class="op-banner is-rejected"><i class="fa fa-times-circle"></i><span>{{ __('Rejected: :v1', ['v1' => $q->approval_comments]) }}</span></div>
    @elseif ($q->approved_at && in_array($q->status, ['approved', 'sent', 'accepted'], true))
        <div class="op-banner is-approved"><i class="fa fa-check-circle"></i><span>Approved {{ \Carbon\Carbon::parse($q->approved_at)->timezone($tz)->translatedFormat('d M Y') }}
            by {{ DB::table('users')->where('id', $q->approved_by)->value('name') }}{{ $q->approval_comments ? ' · ' . $q->approval_comments : '' }}{{ $q->sent_at ? ' · ' . __('sent') . ' ' . \Carbon\Carbon::parse($q->sent_at)->translatedFormat($fmt) : '' }}</span></div>
    @endif
    @if ($q->status === 'draft' && $submitProblems)
        <div class="op-banner is-warn"><i class="fa fa-lock"></i><span>{{ __('Before it can be submitted: :v1', ['v1' => implode(' ', $submitProblems)]) }}</span></div>
    @endif

    @if ($clientLink && ($clientLink->views || $clientLink->response))
        <div class="op-banner {{ $clientLink->response === 'accepted' ? 'is-approved' : ($clientLink->response ? 'is-rejected' : 'is-pending') }}"><i class="fa {{ $clientLink->response ? 'fa-user-check' : 'fa-eye' }}"></i>
            <span>@if ($clientLink->response)<b>{{ $clientLink->response === 'accepted' ? __('Accepted online by :v1', ['v1' => $clientLink->response_name]) : __('Declined online by :v1', ['v1' => $clientLink->response_name]) }}</b>{{ $clientLink->response_note ? ': ' . $clientLink->response_note : '' }} · @endif
                {{ __('Opened by the client: :n', ['n' => $clientLink->views]) }} · {{ __('last :v1', ['v1' => \Carbon\Carbon::parse($clientLink->last_viewed_at ?: $clientLink->responded_at)->timezone($tz)->format($fmt . ' H:i')]) }}</span></div>
    @endif
    @if ($canAct && $q->is_latest)
        <div class="d-flex flex-wrap mb-3" style="gap: 8px">
            @if ($q->status === 'draft')
                <button type="button" class="btn btn-primary btn-sm" onclick="opPost('{{ route('crm.quotes.submit', $q->id) }}')" @disabled($submitProblems)><i class="fa fa-paper-plane mr-1"></i>{{ __('Submit:v1', ['v1' => $reasons ? ' ' . __('for approval') : '']) }}</button>
                <button type="button" class="btn btn-outline-danger btn-sm" onclick="crmDelete('{{ route('crm.quotes.destroy', $q->id) }}', 'Remove the draft {{ $q->number }}?', '{{ route('crm.opportunities.show', $o->id) }}?tab=quotes')">{{ __('Remove draft') }}</button>
            @endif
            @if (in_array($q->status, ['approved', 'sent'], true))
                <a href="{{ route('crm.quotes.send', $q->id) }}" class="btn btn-primary btn-sm" id="qt-send-open"><i class="fa fa-paper-plane mr-1"></i>{{ $q->status === 'sent' ? __('Send again') : __('Send to client') }}</a>
            @endif
            @if ($q->status === 'approved')
                <button type="button" class="btn btn-outline-secondary btn-sm" id="qt-sent"><i class="fa fa-envelope mr-1"></i>{{ __('Mark as sent') }}</button>
            @endif
            @if (in_array($q->status, ['approved', 'sent'], true))
                <button type="button" class="btn btn-outline-success btn-sm qt-outcome" data-v="accepted">{{ __('Client accepted') }}</button>
                <button type="button" class="btn btn-outline-secondary btn-sm qt-outcome" data-v="declined">{{ __('Client declined') }}</button>
            @endif
            @if (in_array($q->status, Quotes::REVISABLE, true))
                <button type="button" class="btn btn-outline-primary btn-sm" id="qt-revise"><i class="fa fa-code-branch mr-1"></i>{{ __('Revise (new version)') }}</button>
            @endif
        </div>
    @endif

    <div class="table-responsive">
        <table class="crm-table">
            <thead><tr><th>{{ __('Service') }}</th><th>SAC</th><th class="text-right">{{ __('Qty') }}</th><th>{{ __('Unit') }}</th><th class="text-right">{{ __('Rate') }}</th><th class="text-right">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($lines as $l)
                    <tr><td class="f-w-500">{{ $l->service }}@if ($l->description)<div class="crm-muted" style="white-space: pre-line">{{ $l->description }}</div>@endif</td>
                        <td>{{ $l->sac }}</td><td class="text-right">{{ rtrim(rtrim(number_format((float) $l->qty, 3), '0'), '.') }}</td><td>{{ Options::show('unit', $l->unit) }}</td>
                        <td class="text-right text-nowrap">{{ \AppModules\Crm\Support\Money::num((float) $l->rate, 2, $q->currency) }}</td><td class="text-right text-nowrap">{{ \AppModules\Crm\Support\Money::num((float) $l->amount, 2, $q->currency) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="row mt-3">
        <div class="col-md-6">
            {!! $kv(['Valid until' => $q->validity_date ? \Carbon\Carbon::parse($q->validity_date)->translatedFormat($fmt) : null, 'Payment terms' => Options::show('payment_terms', $q->payment_terms),
                'Delivery terms' => $q->delivery_terms, 'Contract terms other than our standard' => $q->contract_deviation, 'Place of supply' => $q->supply_type === 'export' ? __('Export (LUT :v1)', ['v1' => $q->lut_reference]) : $q->place_of_supply,
                'Decision' => $q->decision_date ? __t(Quotes::label($q->status)) . ' · ' . \Carbon\Carbon::parse($q->decision_date)->translatedFormat($fmt) : null]) !!}
            @if ($margins)
                <div class="qt-margin mt-3">
                    {!! $kv(['Internal cost' => $q->cost_internal !== null ? $m($q->cost_internal) : '--', 'Outsourcing cost' => $q->cost_outsource !== null ? $m($q->cost_outsource) : null,
                        'Margin (before tax)' => $q->margin_pct !== null ? $pct($q->margin_pct) : '--', 'Approval needed for' => $reasons ? implode('; ', array_map('__m', $reasons)) : __('Nothing - within the limits')]) !!}
                </div>
            @endif
        </div>
        <div class="col-md-6">
            <div class="qt-sum">
                <span>{{ __('Lines') }}</span><span class="text-right">{{ \AppModules\Crm\Support\Money::num((float) $q->sub_total, 2, $q->currency) }}</span>
                @if ((float) $q->discount_amount > 0)<span>{{ __('Discount (:v1)', ['v1' => $pct($q->discount_pct)]) }}</span><span class="text-right">-{{ \AppModules\Crm\Support\Money::num((float) $q->discount_amount, 2, $q->currency) }}</span>@endif
                <span>{{ __('Value before tax') }}</span><span class="text-right">{{ \AppModules\Crm\Support\Money::num((float) $q->value, 2, $q->currency) }}</span>
                @if ($q->supply_type === 'intra')
                    <span>CGST {{ $pct($q->tax_pct / 2) }}</span><span class="text-right">{{ \AppModules\Crm\Support\Money::num((float) $q->cgst, 2, $q->currency) }}</span>
                    <span>SGST {{ $pct($q->tax_pct / 2) }}</span><span class="text-right">{{ \AppModules\Crm\Support\Money::num((float) $q->sgst, 2, $q->currency) }}</span>
                @elseif ($q->supply_type === 'inter')
                    <span>IGST {{ $pct($q->tax_pct) }}</span><span class="text-right">{{ \AppModules\Crm\Support\Money::num((float) $q->igst, 2, $q->currency) }}</span>
                @else
                    <span>{{ __('GST (export under LUT)') }}</span><span class="text-right">0.00</span>
                @endif
                <span class="grand">{{ __('Total (:v1)', ['v1' => $q->currency]) }}</span><span class="grand text-right">{{ \AppModules\Crm\Support\Money::num((float) $q->total, 2, $q->currency) }}</span>
            </div>
        </div>
    </div>

    @if ($versions->count() > 1)
        <div class="crm-section mt-3">{{ __('Versions') }}</div>
        <ul class="crm-timeline">
            @foreach ($versions as $v)
                <li><span class="crm-dot"></span>
                    <div class="crm-when">{{ \Carbon\Carbon::parse($v->created_at)->timezone($tz)->translatedFormat('d M Y') }} · {{ __t(Quotes::label($v->status)) }} · {{ $v->currency }} {{ \AppModules\Crm\Support\Money::num((float) $v->total, 2, $v->currency) }}</div>
                    <div class="crm-what">@if ((int) $v->id === (int) $q->id)<b>{{ $v->number }}</b>@else<a href="{{ route('crm.quotes.show', $v->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $v->number }}</a>@endif
                        {{ $v->revision_reason ? ' · ' . $v->revision_reason : '' }}</div></li>
            @endforeach
        </ul>
    @endif
    <div class="crm-section mt-3">{{ __('Files') }}</div>
    @include('crm::partials.files', ['files' => $files, 'canEdit' => $canAct, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $self])
    <div class="crm-section mt-3">{{ __('History') }}</div>
    @include('crm::partials.history', ['history' => $history, 'labels' => ['value' => 'Value', 'discount_pct' => 'Discount %', 'tax_pct' => 'GST %', 'total' => 'Total',
        'margin_pct' => 'Margin %', 'validity_date' => 'Valid until', 'payment_terms' => 'Payment terms', 'contract_deviation' => 'Contract terms other than our standard', 'status' => 'Status']])
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json($q->number . ' · ' . $o->name)); @endif
        var ask = function (opts, then) {
            Swal.fire($.extend({ showCancelButton: true, customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false }, opts))
                .then(function (res) { if (res.isConfirmed) { then(res.value); } });
        };
        $('#qt-approve').on('click', function () { ask({ title: {!! json_encode(__('Approve :v1?', ['v1' => $q->number])) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Comment (optional)')) !!}, confirmButtonText: {!! json_encode(__('Approve')) !!} },
            function (v) { opPost('{{ route('crm.quotes.decide', $q->id) }}', { decision: 'approve', comment: v || '' }); }); });
        $('#qt-reject').on('click', function () { ask({ title: {!! json_encode(__('Reject :v1', ['v1' => $q->number])) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Why? The preparer sees this.')) !!}, confirmButtonText: {!! json_encode(__('Reject')) !!},
            preConfirm: function (v) { if (!v || !v.trim()) { Swal.showValidationMessage('Give the reason'); return false; } return v; } },
            function (v) { opPost('{{ route('crm.quotes.decide', $q->id) }}', { decision: 'reject', comment: v }); }); });
        $('#qt-send-open').on('click', function (e) { if ($(RIGHT_MODAL).hasClass('in')) { e.preventDefault(); crmReloadPanel(this.href); } });
        $('#qt-sent').on('click', function () { ask({ title: {!! json_encode(__('Sent to the client on')) !!}, input: 'date', inputValue: '{{ now($tz)->toDateString() }}', confirmButtonText: {!! json_encode(__('Mark as sent')) !!} },
            function (v) { opPost('{{ route('crm.quotes.sent', $q->id) }}', { date: v }); }); });
        $('.qt-outcome').on('click', function () { var o = $(this).data('v');
            ask({ title: o === 'accepted' ? {!! json_encode(__('The client accepted')) !!} : {!! json_encode(__('The client declined')) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Note (optional)')) !!}, confirmButtonText: {!! json_encode(__('Save')) !!} },
                function (v) { opPost('{{ route('crm.quotes.outcome', $q->id) }}', { outcome: o, note: v || '' }); }); });
        $('#qt-revise').on('click', function () { ask({ title: {!! json_encode(__('Revise :v1', ['v1' => $q->number])) !!}, text: {!! json_encode(__('A new version is made from it; this one becomes read-only.')) !!}, input: 'textarea',
            inputPlaceholder: {!! json_encode(__('Reason for the revision (e.g. client asked for a 5% lower price)')) !!}, confirmButtonText: {!! json_encode(__('Make the new version')) !!},
            preConfirm: function (v) { if (!v || !v.trim()) { Swal.showValidationMessage('Give the reason'); return false; } return v; } },
            function (v) { opPost('{{ route('crm.quotes.revise', $q->id) }}', { reason: v }); }); });
    });
</script>
