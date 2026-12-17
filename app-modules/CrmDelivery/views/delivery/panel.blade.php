{{-- One project's delivery (side panel, or a page of its own). --}}
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@include('crmdelivery::delivery.styles')
@php
    use AppModules\CrmDelivery\Http\Controllers\DeliveryController;
    use AppModules\CrmDelivery\Services\Delivery;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $self = route('crm.delivery.show', $p->id);
    $tabUrl = fn ($x) => $self . '?tab=' . $x;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : null;
    $cur = Delivery::code($p);
    $money = fn ($v) => $v !== null ? $cur . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 2, $cur) : null;
    $kv = function (array $pairs) { $out = '<dl class="op-kv">'; foreach ($pairs as $k => $v) { if ($v !== null && $v !== '') { $out .= '<dt>' . e(__t($k)) . '</dt><dd>' . nl2br(e($v)) . '</dd>'; } } return $out . '</dl>'; };
    $counts = ['submissions' => $submissions->count(), 'changes' => $corList->count()];
@endphp
<div class="crm-panel" id="dl-panel">
    <div class="crm-panel-head">
        <h4>{{ $p->project_short_code ?: '#' . $p->id }}</h4>
        <span class="op-stage" style="--c: {{ Delivery::STATUSES[$status][1] }}">{{ __t(Delivery::STATUSES[$status][0]) }}</span>
        @if ($delayed)<span class="op-flag" data-f="overdue">{{ __('Delayed') }}</span>@endif
        @if ($canEdit)<a href="{{ route('crm.delivery.edit', $p->id) }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-edit mr-1"></i>{{ __('Edit') }}</a>@endif
    </div>
    <div class="f-15">{{ $p->project_name }}</div>
    <div class="crm-muted mb-3">{{ $p->client_name ?: '--' }}{{ $p->client_code ? ' (' . $p->client_code . ')' : '' }}
        @foreach ($pos as $x) · <a href="{{ route('crm.pos.show', $x->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $x->number }}</a>@endforeach
        · <a href="{{ route('crm.pos.handoff', $p->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Handoff') }}</a>
        · <a href="{{ route('projects.show', $p->id) }}">{{ __('Tasks and time in Work') }}</a></div>

    @if ($delayed)
        <div class="op-banner is-late"><i class="fa fa-clock"></i><span>{{ __('It was scheduled for :v1.', ['v1' => $d($p->deadline)]) }} {{ $p->delay_reason ? __('Reason: :v1', ['v1' => $p->delay_reason]) : __('Give the reason of the delay (Edit).') }}</span></div>
    @endif
    @if ($status === 'on_hold')
        <div class="op-banner is-warn"><i class="fa fa-pause-circle"></i><span>{{ __('On hold: :v1. Expected to resume on :v2.', ['v1' => $p->hold_reason ?: '--', 'v2' => $d($p->resume_date) ?: '--']) }}</span></div>
    @elseif ($status === 'cancelled')
        <div class="op-banner is-rejected"><i class="fa fa-ban"></i><span>{{ __('Cancelled: :v1. Billable work to date: :v2.', ['v1' => $p->cancel_reason ?: '--', 'v2' => $money($p->billable_to_date) ?: '--']) }}</span></div>
    @elseif ($status === 'handoff')
        <div class="op-banner is-info"><i class="fa fa-info-circle"></i><span>{{ $p->handoff_status === 'accepted' ? __('The handoff is accepted; the project can start.') : __('The delivery handoff is not accepted yet, so the project cannot start.') }}</span></div>
    @endif
    @if ($cycles !== null && $revisions > $cycles)
        <div class="op-banner is-warn"><i class="fa fa-redo"></i><span>{{ __(':v1 revisions, :v2 included in the price. Extra cycles go on a change order.', ['v1' => $revisions, 'v2' => $cycles]) }}</span>
            @if ($canEdit)<a href="{{ $tabUrl('changes') }}&new=1" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('New change order') }}</a>@endif</div>
    @endif
    @if ($p->to_complete)
        <div class="op-banner is-warn"><i class="fa fa-exclamation-triangle"></i><span>{{ __('From the old register, still to fill in: :v1', ['v1' => $p->to_complete]) }}</span></div>
    @endif

    <div class="op-kpis">
        <div class="op-kpi"><b>{{ (int) $p->completion_percent }}%</b><span>{{ __('Progress') }}{{ $p->sub_status && $status === 'in_progress' ? ' · ' . __t(Delivery::SUB[$p->sub_status] ?? $p->sub_status) : '' }}</span><div class="dl-bar mt-1"><span style="width: {{ (int) $p->completion_percent }}%"></span></div></div>
        <div class="op-kpi"><b>{{ $p->per_client ? __('Per client') : ($d($p->deadline) ?: '--') }}</b><span>{{ __('Scheduled date') }}</span></div>
        <div class="op-kpi"><b>{{ $p->awarded_amount !== null ? $money($contract) : '--' }}</b><span>{{ __('Total contract value') }}</span></div>
        <div class="op-kpi"><b>{{ $p->pe_name ?: '--' }}</b><span>{{ __('Project engineer') }}</span></div>
    </div>

    <div class="crm-tabs">
        @foreach (DeliveryController::TABS as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">{{ __t($label) }}@if (!empty($counts[$key]))<span class="crm-count">{{ $counts[$key] }}</span>@endif</a>
        @endforeach
    </div>

    @if ($tab === 'overview')
        @include('crmdelivery::delivery.tab-overview')
    @elseif ($tab === 'submissions')
        @include('crmdelivery::delivery.tab-submissions')
    @elseif ($tab === 'changes')
        @include('crmdelivery::delivery.tab-changes')
    @elseif ($tab === 'money')
        @include('crmdelivery::delivery.tab-money')
    @elseif ($tab === 'answers')
        @forelse ($answers as $line => $rows)
            <div class="crm-section">{{ Options::show('service_line', $line) }}</div>
            <dl class="op-kv mb-4">@foreach ($rows as [$question, $answer])<dt>{{ __t($question) }}</dt><dd>{{ $answer }}</dd>@endforeach</dl>
        @empty
            <x-cards.no-record icon="list-alt" message="{{ __('No requirement answers on the opportunity.') }}" />
        @endforelse
    @elseif ($tab === 'files')
        @if (!$canSeeFiles)
            <div class="op-banner is-warn"><i class="fa fa-lock"></i><span>{{ __('The files of this project are :v1: only its team can open them.', ['v1' => mb_strtolower(__t(Delivery::SECURITY[$p->security_level]))]) }}</span></div>
        @else
            @if (in_array($p->security_level, ['confidential', 'restricted'], true))<div class="crm-note mb-3"><i class="fa fa-lock mr-1"></i>{{ __('Data security level: :v1. Only the project team can open these files.', ['v1' => __t(Delivery::SECURITY[$p->security_level])]) }}</div>@endif
            @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit, 'subjectType' => 'project_file', 'subjectId' => $p->id, 'panelUrl' => $tabUrl('files')])
        @endif
    @elseif ($tab === 'activities')
        @include('crm::partials.activities', ['activities' => $activities, 'canEdit' => $status !== 'cancelled', 'subjectType' => 'project', 'subjectId' => $p->id, 'panelUrl' => $tabUrl('activities')])
    @elseif ($tab === 'feedback')
        @include('crmdelivery::delivery.tab-feedback')
    @else
        @if ($history->isEmpty())
            <x-cards.no-record icon="history" message="{{ __('No changes recorded yet.') }}" />
        @else
            <ul class="crm-timeline">
                @foreach ($history as $h)
                    <li><span class="crm-dot"></span><div class="crm-when">{{ \Carbon\Carbon::parse($h->created_at)->timezone(company()->timezone)->translatedFormat($fmt . ' H:i') }} · {{ $h->user_name ?: '--' }}</div>
                        <div class="crm-what"><b class="f-w-500">{{ __t(Delivery::LABELS[$h->field] ?? ucfirst(str_replace('_', ' ', $h->field))) }}</b>{{ $h->old_value !== null || $h->new_value !== null ? ': ' . ($h->old_value ?? '--') . ' → ' . ($h->new_value ?? '--') : '' }}{{ $h->note ? ' · ' . $h->note : '' }}</div></li>
                @endforeach
            </ul>
        @endif
    @endif
</div>
@php $panelTitle = ($p->project_short_code ?: '#' . $p->id) . ' · ' . $p->project_name; @endphp
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@js($panelTitle)); @endif
        $('#dl-panel .select-picker').selectpicker();
    });
</script>
