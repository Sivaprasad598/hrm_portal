@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@include('crmpurchaseorders::pos.styles')
@php
    use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
    use AppModules\CrmPurchaseOrders\Services\Handoff;
    use AppModules\Crm\Support\Options;
    $p = $po;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('crm.pos.show', $p->id);
    $tabUrl = fn ($x) => $self . '?tab=' . $x;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : null;
    $money = fn ($v) => $v !== null ? $p->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 2, $p->currency) : null;
    $kv = function (array $pairs) { $out = '<dl class="op-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . e($v) . '</dd>'; } } return $out . '</dl>'; };
    $valueInr = PurchaseOrders::inr($p);
    $pct = $valueInr > 0 ? min(100, round($invoicedInr / $valueInr * 100)) : 0;
    $expiring = $p->expiry_date && !in_array($p->status, ['closed', 'cancelled', 'fully_invoiced'], true)
        && $p->expiry_date <= now($tz)->addDays(\AppModules\Crm\Support\CrmSettings::int('po.expiry_days', 30))->toDateString();
@endphp
<div class="crm-panel" id="po-panel">
    <div class="crm-panel-head">
        <h4>{{ $p->number }}</h4>
        <span class="op-stage" style="--c: {{ PurchaseOrders::VERIFICATION[$p->verification][1] }}">{{ __t(PurchaseOrders::VERIFICATION[$p->verification][0]) }}</span>
        <span class="op-stage" style="--c: {{ PurchaseOrders::STATUSES[$p->status][1] }}">{{ __t(PurchaseOrders::label($p->status)) }}</span>
        @if ($canEdit)<a href="{{ route('crm.pos.edit', $p->id) }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>@endif
    </div>
    <div class="crm-muted mb-3">{{ $p->award_evidence ? __('Award ref.') : __('Client PO') }} {{ $p->client_po_number }} · {{ $p->client_name ?: '--' }}
        · <a href="{{ route('crm.opportunities.show', $p->opportunity_id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $p->opp_number }}</a>
        @if ($quote) · <a href="{{ route('crm.quotes.show', $quote->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $quote->number }}</a>@endif
        @if ($p->client_id && Route::has('crm.accounts.360')) · <a href="{{ route('crm.accounts.360', $p->client_id) }}">{{ __('Company 360') }}</a>@endif</div>

    @if ($p->status === 'cancelled')
        <div class="op-banner is-rejected"><i class="fa fa-ban"></i><span>{{ __('Cancelled: :v1', ['v1' => $p->cancel_reason]) }}</span></div>
    @elseif ($p->verification === 'pending')
        <div class="op-banner is-pending"><i class="fa fa-hourglass-half"></i><span>{{ __('Waiting for Finance to verify it:v1. No invoice can be issued on its projects until then.', ['v1' => $p->verification_note ? ' (' . $p->verification_note . ')' : '']) }}</span></div>
    @elseif ($p->verification === 'rejected')
        <div class="op-banner is-rejected"><i class="fa fa-times-circle"></i><span>{{ __('Rejected by :v1:v2: :v3. Correct the PO and Finance verifies it again.', ['v1' => $people[$p->verified_by] ?? __('Finance'), 'v2' => $p->verified_at ? ' on ' . \Carbon\Carbon::parse($p->verified_at)->timezone($tz)->translatedFormat('d M Y') : '', 'v3' => $p->verification_note]) }}</span></div>
    @else
        <div class="op-banner is-ok"><i class="fa fa-check-circle"></i><span>{{ __('Verified by :v1:v2:v3.', ['v1' => $people[$p->verified_by] ?? __('Finance'), 'v2' => $p->verified_at ? ' on ' . \Carbon\Carbon::parse($p->verified_at)->timezone($tz)->translatedFormat('d M Y') : '', 'v3' => $p->verification_note ? ' · ' . $p->verification_note : '']) }}</span></div>
    @endif
    @if ($expiring)
        <div class="op-banner {{ $p->expiry_date < now($tz)->toDateString() ? 'is-late' : 'is-warn' }}"><i class="fa fa-clock"></i><span>{{ __('The PO :v1 on :v2; :v3% is invoiced.', ['v1' => $p->expiry_date < now($tz)->toDateString() ? 'expired' : 'expires', 'v2' => $d($p->expiry_date), 'v3' => $pct]) }}</span></div>
    @endif

    @if ($canVerify)
        <div class="crm-card p-3 mb-3">
            <div class="crm-section mt-0">{{ __('Finance verification') }}</div>
            <textarea id="po-vnote" class="form-control mb-2" rows="2" maxlength="500" placeholder="{{ __('Note (needed to reject: what is wrong with the PO)') }}"></textarea>
            <div class="d-flex flex-wrap" style="gap: 8px">
                @if ($p->verification !== 'verified')<button type="button" class="btn btn-success btn-sm" onclick="opPost('{{ route('crm.pos.verify', $p->id) }}', { decision: 'verified', note: $('#po-vnote').val() })"><i class="fa fa-check mr-1"></i>{{ __('Verify') }}</button>@endif
                @if ($p->verification !== 'rejected')<button type="button" class="btn btn-outline-danger btn-sm" onclick="opPost('{{ route('crm.pos.verify', $p->id) }}', { decision: 'rejected', note: $('#po-vnote').val() })">{{ __('Reject') }}</button>@endif
                @if ($p->verification !== 'pending')<button type="button" class="btn btn-outline-secondary btn-sm" onclick="opPost('{{ route('crm.pos.verify', $p->id) }}', { decision: 'pending', note: $('#po-vnote').val() })">{{ __('Back to pending') }}</button>@endif
            </div>
        </div>
    @endif

    <div class="op-kpis">
        <div class="op-kpi"><b>{{ $money($p->value) }}</b><span>{{ __('PO value (before tax):v1', ['v1' => $p->currency !== 'INR' ? ' · ₹' . \AppModules\Crm\Support\Money::num($valueInr, 0) : '']) }}</span></div>
        <div class="op-kpi"><b>{{ $pct }}%</b><span>{{ __('Invoiced · ₹:v1', ['v1' => \AppModules\Crm\Support\Money::num($invoicedInr, 0)]) }}</span><div class="po-bar"><span style="width: {{ $pct }}%"></span></div></div>
        <div class="op-kpi"><b>₹{{ \AppModules\Crm\Support\Money::num(max(0, $valueInr - $invoicedInr), 0) }}</b><span>{{ __('Left to invoice') }}</span></div>
        <div class="op-kpi"><b>{{ $projects->count() }}</b><span>{{ $projects->count() === 1 ? __('Project') : __('Projects') }}</span></div>
    </div>

    <div class="crm-tabs">
        @foreach (['overview' => 'Overview', 'lines' => 'Lines', 'milestones' => 'Milestones', 'projects' => 'Projects', 'documents' => 'Documents', 'activities' => 'Activities', 'history' => 'History'] as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">{{ __t($label) }}
                @if ($key === 'lines')<span class="crm-count">{{ $poItems->count() }}</span>@endif
                @if ($key === 'milestones')<span class="crm-count">{{ $milestones->count() }}</span>@endif
                @if ($key === 'projects')<span class="crm-count">{{ $projects->count() }}</span>@endif
                @if ($key === 'documents')<span class="crm-count">{{ $files->count() }}</span>@endif
                @if ($key === 'activities')<span class="crm-count">{{ $activities->count() }}</span>@endif</a>
        @endforeach
    </div>

    @if ($tab === 'overview')
        <div class="row">
            <div class="col-lg-6">
                <div class="crm-section">{{ __('The PO') }}</div>
                {!! $kv([($p->award_evidence ? 'Award reference' : 'Client PO number') => $p->client_po_number, 'PO date' => $d($p->po_date), 'Received' => $d($p->received_date),
                    'Valid until' => $d($p->expiry_date), 'Value' => $money($p->value), 'Rate to INR' => $p->currency !== 'INR' ? $p->exchange_rate : null,
                    'Payment terms' => $p->payment_terms ? Options::show('payment_terms', $p->payment_terms) : null]) !!}
            </div>
            <div class="col-lg-6">
                <div class="crm-section">{{ __('Account and people') }}</div>
                {!! $kv(['Account' => $p->client_name ? $p->client_name . ($p->client_code ? ' (' . $p->client_code . ')' : '') : null,
                    'PO contact' => $contact ? $contact->contact_name . ($contact->email ? ' · ' . $contact->email : '') : null, 'Billing address' => $p->billing_address,
                    'BD member credited' => $p->bd_name, 'Business through' => $p->source ? Options::show('lead_source', $p->source) : null,
                    'Recorded by' => $people[$p->created_by] ?? null, 'Computed status' => $computed !== $p->status && !in_array($p->status, ['closed', 'cancelled'], true) ? PurchaseOrders::label($computed) : null]) !!}
                @if ($p->notes)<div class="f-13 mt-2" style="white-space: pre-line">{{ $p->notes }}</div>@endif
            </div>
        </div>
        @if ($canEdit || $p->status === 'closed')
            <div class="d-flex flex-wrap mt-3" style="gap: 8px">
                @if ($canEdit && $p->status !== 'closed')<button type="button" class="btn btn-outline-secondary btn-sm" onclick="opPost('{{ route('crm.pos.close', $p->id) }}')">{{ __('Close the PO') }}</button>@endif
                @if ($p->status === 'closed' && \AppModules\CrmPurchaseOrders\Services\PoAccess::isManager())<button type="button" class="btn btn-outline-secondary btn-sm" onclick="opPost('{{ route('crm.pos.close', $p->id) }}', { reopen: 1 })">{{ __('Reopen') }}</button>@endif
                @if ($canEdit && $invoicedInr <= 0)<button type="button" class="btn btn-outline-danger btn-sm" id="po-cancel">{{ __('Cancel the PO') }}</button>@endif
            </div>
        @endif
    @endif

    @if ($tab === 'lines')
        @include('crmpurchaseorders::pos.items-tab')
    @endif
    @if ($tab === 'milestones')
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Milestone') }}</th><th class="text-right">%</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Trigger') }}</th><th>{{ __('Due') }}</th><th>{{ __('Invoiced') }}</th></tr></thead>
                <tbody>
                    @forelse ($milestones as $m)
                        <tr>
                            <td>{{ $m->name }}</td>
                            <td class="text-right">{{ rtrim(rtrim(number_format((float) $m->percent, 2), '0'), '.') }}%</td>
                            <td class="text-right text-nowrap">{{ $money($m->amount) }}</td>
                            <td>{{ $m->trigger ? Options::show('milestone_trigger', $m->trigger) : '--' }}</td>
                            <td class="text-nowrap">{{ $d($m->due_date) ?: '--' }}</td>
                            <td class="text-nowrap"><span class="op-stage" style="--c: {{ ['open' => '#667085', 'part' => '#b54708', 'invoiced' => '#027a48'][$m->state] }}">{{ __t(['open' => 'Not yet', 'part' => 'Part', 'invoiced' => 'Invoiced'][$m->state]) }}</span>
                                @if ($m->state === 'part')<div class="crm-muted">{{ $money($m->invoiced) }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="crm-muted">{{ __('No milestones.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="crm-muted mt-2">{{ __('Invoiced comes from the invoices issued against the PO or on its projects (Finance → Invoices), filling the milestones in order.') }}</p>
    @endif

    @if ($tab === 'projects')
        @foreach ($projects as $pr)
            <div class="crm-card p-3 mb-2 d-flex flex-wrap align-items-center" style="gap: 10px">
                <div class="flex-grow-1">
                    <a href="{{ route('projects.show', $pr->id) }}" class="f-w-500 text-dark">{{ $pr->project_short_code ?: '#' . $pr->id }} · {{ $pr->project_name }}</a>
                    <div class="crm-muted">{{ ucfirst($pr->status) }} · PE {{ $pr->pe_name ?: '--' }}{{ (int) $pr->made_from === (int) $p->id ? ' · ' . __('made from this PO') : '' }}</div>
                </div>
                @if ($pr->handoff_status)<span class="op-stage" style="--c: {{ Handoff::STATUSES[$pr->handoff_status][1] }}">{{ __t(Handoff::STATUSES[$pr->handoff_status][0]) }}</span>@endif
                @if (Route::has('crm.delivery.show'))<a href="{{ route('crm.delivery.show', $pr->id) }}" class="btn btn-outline-primary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Delivery') }}</a>@endif
                <a href="{{ route('crm.pos.handoff', $pr->id) }}" class="btn btn-outline-primary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Handoff') }}</a>
                @if ($canEdit && (int) $pr->made_from !== (int) $p->id)
                    <button type="button" class="btn btn-link btn-sm text-danger" onclick="opPost('{{ route('crm.pos.link', $p->id) }}', { project: {{ $pr->id }}, remove: 1 })">{{ __('Take off') }}</button>
                @endif
            </div>
        @endforeach
        @if ($canEdit && $linkable->count())
            <div class="d-flex flex-wrap mt-2" style="gap: 8px">
                <select id="po-link" class="form-control" style="max-width: 420px"><option value="">{{ __('Also funds another project of the account…') }}</option>
                    @foreach ($linkable as $x)<option value="{{ $x->id }}">{{ $x->project_short_code ? $x->project_short_code . ' · ' : '' }}{{ $x->project_name }}</option>@endforeach</select>
                <button type="button" class="btn btn-outline-secondary" onclick="if ($('#po-link').val()) { opPost('{{ route('crm.pos.link', $p->id) }}', { project: $('#po-link').val() }); }">{{ __('Link') }}</button>
            </div>
        @endif
        <p class="crm-muted mt-2">{{ __('One PO may fund several projects, and a project may have several POs; each shows the other.') }}</p>
    @endif

    @if ($tab === 'documents')
        <p class="crm-muted">{{ __('The PO / award document, and any amendments.') }}</p>
        @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit || $canVerify, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('documents')])
    @endif
    @if ($tab === 'activities')
        @include('crm::partials.activities', ['activities' => $activities, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('activities')])
    @endif
    @if ($tab === 'history')
        @include('crm::partials.history', ['history' => $history, 'labels' => ['lines' => 'PO lines', 'client_po_number' => 'Client PO number', 'po_date' => 'PO date', 'received_date' => 'Received',
            'expiry_date' => 'Valid until', 'value' => 'Value', 'currency' => 'Currency', 'exchange_rate' => 'Rate to INR', 'payment_terms' => 'Payment terms',
            'bd_member_id' => 'BD member', 'verification' => 'Verification', 'status' => 'Status', 'contact_id' => 'PO contact', 'billing_address' => 'Billing address']])
    @endif
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json($p->number . ' · ' . ($p->client_name ?: $p->opp_name))); @endif
        $('#po-cancel').on('click', function () {
            Swal.fire({ title: {!! json_encode(__('Cancel :v1?', ['v1' => $p->number])) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Why (needed)')) !!}, showCancelButton: true, confirmButtonText: {!! json_encode(__('Cancel the PO')) !!}, cancelButtonText: {!! json_encode(__('Keep it')) !!},
                customClass: { confirmButton: 'btn btn-danger mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (r) { if (r.isConfirmed) { opPost('{{ route('crm.pos.cancel', $p->id) }}', { reason: r.value }); } });
        });
    });
</script>
