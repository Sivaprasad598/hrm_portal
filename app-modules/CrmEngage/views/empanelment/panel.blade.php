@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    use AppModules\CrmEngage\Services\Empanelments as E;
    $r = $row;
    $fmt = company()->date_format;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : null;
    $self = route('crm.empanelment.show', $r->id);
    $tabUrl = fn ($t) => $self . '?tab=' . $t;
    $kv = function (array $pairs) { $out = '<dl class="ld-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . e($v) . '</dd>'; } } return $out . '</dl>'; };
@endphp
<div class="crm-panel">
    <div class="crm-panel-head">
        <h4>{{ $r->company_name }}</h4>
        <span class="ld-status" style="--c: {{ E::STATUSES[$r->status][1] }}">{{ __t(E::STATUSES[$r->status][0]) }}</span>
        @if ($r->vendor_code)<span class="crm-code">{{ $r->vendor_code }}</span>@endif
        @if ($canEdit)
            <span class="ml-auto d-inline-flex" style="gap: 8px">
                <a href="{{ route('crm.empanelment.status.form', $r->id) }}" class="btn btn-primary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Update status') }}</a>
                <a href="{{ route('crm.empanelment.edit', $r->id) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>
            </span>
        @endif
    </div>
    <div class="crm-muted mb-3">{{ __(':v1 · BD owner :v2 ·', ['v1' => E::TYPES[$r->registration_type] ?? '', 'v2' => $r->owner_name ?: '--']) }} <a href="{{ route('crm.accounts.360', $r->client_id) }}">{{ __('Company 360') }}</a></div>

    @if ($r->next_action && in_array($r->status, E::OPEN, true))
        @php $late = $r->next_action_date && $r->next_action_date < now()->toDateString(); @endphp
        <div class="ld-banner {{ $late ? 'is-late' : 'is-next' }}"><i class="fa fa-flag"></i><span><b>{{ __('Next:') }}</b> {{ $r->next_action }} · {{ $d($r->next_action_date) }}{{ $late ? ' (' . __('overdue') . ')' : '' }}</span></div>
    @endif

    <div class="crm-tabs">
        @foreach (['details' => 'Details', 'progress' => 'Progress', 'files' => 'Documents'] as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">{{ __t($label) }}
                @if ($key === 'progress')<span class="crm-count">{{ $progress->count() }}</span>@endif
                @if ($key === 'files')<span class="crm-count">{{ $files->count() }}</span>@endif</a>
        @endforeach
    </div>

    @if ($tab === 'details')
        {!! $kv(['Vendor categories' => str_replace(',', ', ', (string) $r->vendor_categories), 'Portal' => $r->portal_url, 'Reference no.' => $r->reference_no,
            'Target date' => $d($r->target_date), 'Approved on' => $d($r->approved_on), 'Rejection reason' => $r->status === 'rejected' ? $r->rejection_reason : null,
            'Client contact' => trim(($contact->contact_name ?? '') . ' ' . ($r->contact_email ?: '') . ' ' . ($r->contact_phone ?: '')),
            'Compliance' => E::COMPLIANCE[$r->compliance_status] ?? $r->compliance_status, 'Certificate expiry' => $d($r->certificate_expiry),
            'Renewal due' => $d($r->renewal_due), 'Renewal reminder' => $d($r->renewal_reminder), 'Renewal status' => E::RENEWAL[$r->renewal_status] ?? $r->renewal_status,
            'Remarks' => $r->remarks]) !!}
        @if ($r->portal_url)<a href="{{ $r->portal_url }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm mt-2"><i class="fa fa-external-link-alt mr-1"></i>{{ __('Open the portal') }}</a>@endif
        @if ($canEdit)
            <button type="button" class="btn btn-outline-danger btn-sm mt-2" onclick="crmDelete('{{ route('crm.empanelment.destroy', $r->id) }}', '{{ __('The registration is removed from the register.') }}')">{{ __('Remove') }}</button>
        @endif
    @endif

    @if ($tab === 'progress')
        <ul class="crm-timeline">
            @forelse ($progress as $p)
                <li><span class="crm-dot"></span>
                    <div class="crm-when">{{ \Carbon\Carbon::parse($p->created_at)->timezone(company()->timezone)->translatedFormat('d M Y, H:i') }} · {{ $p->by_name ?: __('System') }}
                        · <b>{{ __t(E::STATUSES[$p->status][0] ?? $p->status) }}</b>{{ $p->pending_with ? ' · ' . __('pending with') . ' ' . $p->pending_with : '' }}</div>
                    @if ($p->action_taken)<div class="crm-what">{{ $p->action_taken }}</div>@endif
                    @if ($p->remarks)<div class="crm-muted">{{ $p->remarks }}</div>@endif
                    @if ($p->next_action)<span class="crm-next"><i class="fa fa-flag mr-1"></i>{{ $p->next_action }}{{ $p->next_action_date ? ' · ' . $d($p->next_action_date) : '' }}</span>@endif
                </li>
            @empty
                <li class="crm-muted">{{ __('No progress recorded yet.') }}</li>
            @endforelse
        </ul>
    @endif

    @if ($tab === 'files')
        <p class="crm-muted">{{ __('Certificates, forms and acknowledgements for this registration.') }}</p>
        @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('files')])
    @endif
</div>
<script>$(function () { @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json('Vendor registration · ' . $r->company_name)); @endif });</script>
