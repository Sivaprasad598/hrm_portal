@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmleads::leads.styles')
@include('crmengage::styles')
@php
    use AppModules\CrmEngage\Services\Engage;
    use AppModules\CrmLeads\Services\Leads;
    $d = $day;
    $fmt = company()->date_format;
    $tz = company()->timezone;
    $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '';
    $leadItem = function ($l, $kind) use ($d, $fmt, $tomorrow, $canLeads) {
        return view('crmengage::partials.day-lead', ['l' => $l, 'kind' => $kind, 'touch' => $d['touch'][$l->id] ?? null, 'tomorrow' => $tomorrow])->render();
    };
@endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <div class="mr-auto">
            <h4 class="mb-0 f-18">{{ __(now($tz)->hour < 12 ? 'Good morning, :v2' : (now($tz)->hour < 17 ? 'Good afternoon, :v2' : 'Good evening, :v2'), ['v2' => explode(' ', user()->name)[0]]) }}</h4>
            <div class="crm-muted">{{ __(':v1 · everything to act on today, in one place', ['v1' => now($tz)->translatedFormat('l, d M Y')]) }}</div>
        </div>
        @if ($canLeads && \AppModules\CrmLeads\Services\LeadAccess::canAdd())
            <a href="{{ route('crm.leads.create') }}" class="btn btn-primary rounded f-14 openRightModal" data-no-bar><i class="fa fa-plus mr-1"></i>{{ __('Add Lead') }}</a>
        @endif
        @if ($canLeads)<a href="{{ route('crm.leads.index') }}" class="btn btn-secondary rounded f-14">{{ __('All leads') }}</a>@endif
    </div>

    @if (Route::has('crm-ai.desk'))@include('crmai::myday')@endif
    <div class="eg-day">
        <div class="eg-stat {{ $d['overdue']->count() ? 'is-red' : '' }}"><b>{{ $d['overdue']->count() }}</b><span>{{ __('Follow-ups overdue') }}</span></div>
        <div class="eg-stat is-amber"><b>{{ $d['dueToday']->count() }}</b><span>{{ __('Due today') }}</span></div>
        <div class="eg-stat"><b>{{ $d['meetingsToday']->count() }}</b><span>{{ __('Meetings today') }}</span></div>
        <div class="eg-stat {{ $d['waiting']->count() + $d['queue']->count() ? 'is-amber' : '' }}"><b>{{ $d['waiting']->count() + $d['queue']->count() }}</b><span>{{ __('Hand-offs waiting') }}</span></div>
        <div class="eg-stat"><b>{{ $d['upcoming']->count() }}</b><span>{{ __('Next 7 days') }}</span></div>
    </div>

    @if ($d['approvals']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-gavel text-warning"></i>{{ __('Approvals waiting for you') }} <span class="crm-count">{{ $d['approvals']->count() }}</span></h6>
            @foreach ($d['approvals'] as $a)
                <div class="eg-item is-wait">
                    <div class="eg-main"><a href="{{ $a->url }}" class="eg-title openRightModal">{{ $a->label }}</a>
                        <div class="crm-muted">{{ $a->kind === 'tender_go' ? 'Go/No-Go' : ucfirst(str_replace('_', ' ', $a->kind)) }}{{ $a->reason ? ' · ' . $a->reason : '' }}
                            · asked {{ \Carbon\Carbon::parse($a->requested_at)->timezone($tz)->diffForHumans() }}</div></div>
                    <div class="eg-acts"><a href="{{ $a->url }}" class="btn btn-primary btn-sm openRightModal">{{ __('Decide') }}</a></div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($d['tenders']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-file-contract text-danger"></i>{{ __('Tender deadlines') }} <span class="crm-count">{{ $d['tenders']->count() }}</span></h6>
            @foreach ($d['tenders'] as $t)
                @php $dl = \Carbon\Carbon::parse($t->deadline_at)->timezone($tz); @endphp
                <div class="eg-item {{ $dl->isPast() || $dl->diffInDays(now($tz)) <= 3 ? 'is-late' : 'is-wait' }}">
                    <div class="eg-main"><a href="{{ route('crm.tenders.show', $t->id) }}" class="eg-title openRightModal">{{ $t->title }}</a>
                        <div class="crm-muted">{{ $t->number }} · {{ __t(\AppModules\CrmTenders\Services\Tenders::STATUSES[$t->status][0] ?? $t->status) }} ·
                            <b class="{{ $dl->isPast() ? 'text-danger' : '' }}">{{ $dl->isPast() ? __('deadline passed') . ' ' : __('due') . ' ' }}{{ $dl->translatedFormat('d M, H:i') }}</b>{{ $t->next_action ? ' · ' . $t->next_action : '' }}</div></div>
                    <div class="eg-acts"><a href="{{ route('crm.tenders.show', $t->id) }}" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Open') }}</a></div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($d['tenderTasks']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-tasks"></i>{{ __('Bid tasks for you') }} <span class="crm-count">{{ $d['tenderTasks']->count() }}</span></h6>
            @foreach ($d['tenderTasks'] as $k)
                <div class="eg-item {{ $k->due_date && $k->due_date < $d['today'] ? 'is-late' : '' }}">
                    <div class="eg-main"><a href="{{ route('crm.tenders.show', $k->tender_id) }}?tab=team" class="eg-title openRightModal">{{ $k->title }}</a>
                        <div class="crm-muted">{{ $k->number }} · {{ $k->tender_title }}{{ $k->due_date ? ' · by ' . \Carbon\Carbon::parse($k->due_date)->translatedFormat('d M') : '' }}</div></div>
                    <div class="eg-acts"><a href="{{ route('crm.tenders.show', $k->tender_id) }}?tab=team" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Open') }}</a></div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($d['waiting']->isNotEmpty() || $d['queue']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-inbox text-warning"></i>{{ __('Waiting for you to accept') }} <span class="crm-count">{{ $d['waiting']->count() + $d['queue']->count() }}</span></h6>
            @foreach ($d['waiting'] as $l){!! $leadItem($l, 'wait') !!}@endforeach
            @foreach ($d['queue'] as $l){!! $leadItem($l, 'queue') !!}@endforeach
        </div>
    @endif

    <div class="eg-sec">
        <h6><i class="fa fa-exclamation-triangle text-danger"></i>{{ __('Overdue') }} <span class="crm-count">{{ $d['overdue']->count() }}</span></h6>
        @forelse ($d['overdue'] as $l){!! $leadItem($l, 'late') !!}@empty<div class="eg-empty">{{ __('Nothing overdue. Well done.') }}</div>@endforelse
    </div>

    <div class="eg-sec">
        <h6><i class="fa fa-flag text-primary"></i>{{ __('Today') }} <span class="crm-count">{{ $d['dueToday']->count() }}</span></h6>
        @forelse ($d['dueToday'] as $l){!! $leadItem($l, 'today') !!}@empty<div class="eg-empty">{{ __('No lead follow-ups due today.') }}</div>@endforelse
    </div>

    <div class="eg-sec">
        <h6><i class="fa fa-calendar-alt"></i>{{ __('Meetings') }} <span class="crm-count">{{ $d['meetingsToday']->count() }}</span></h6>
        @forelse ($d['meetingsToday'] as $m)
            @php $start = \Carbon\Carbon::parse($m->starts_at)->timezone($tz); $subjectUrl = $m->subject_type === 'lead' ? route('crm.leads.show', $m->subject_id) : route('crm.accounts.show', $m->subject_id); @endphp
            <div class="eg-item">
                <div class="eg-main">
                    <a href="{{ $subjectUrl }}?tab=meetings" class="eg-title openRightModal">{{ $m->title }}</a>
                    <div class="crm-muted">{{ $start->format('H:i') }}-{{ \Carbon\Carbon::parse($m->ends_at)->timezone($tz)->format('H:i') }} · {{ $m->mode === 'online' ? __('Online') : ($m->location ?: __('In person')) }}</div>
                </div>
                <div class="eg-acts">
                    @if ($m->meeting_link)<a href="{{ $m->meeting_link }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm"><i class="fa fa-video mr-1"></i>{{ __('Join') }}</a>@endif
                    <a href="{{ $subjectUrl }}?tab=meetings" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Open') }}</a>
                </div>
            </div>
        @empty
            <div class="eg-empty">{{ __('No meetings today.') }}</div>
        @endforelse
        @foreach ($d['resultsDue'] as $m)
            @php $subjectUrl = $m->subject_type === 'lead' ? route('crm.leads.show', $m->subject_id) : route('crm.accounts.show', $m->subject_id); @endphp
            <div class="eg-item is-wait">
                <div class="eg-main"><a href="{{ $subjectUrl }}?tab=meetings" class="eg-title openRightModal">{{ $m->title }}</a>
                    <div class="crm-muted text-warning">{{ __('Held :v1 - record what came of it', ['v1' => \Carbon\Carbon::parse($m->starts_at)->timezone($tz)->translatedFormat('d M, H:i')]) }}</div></div>
                <div class="eg-acts"><a href="{{ $subjectUrl }}?tab=meetings" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Record result') }}</a></div>
            </div>
        @endforeach
    </div>

    @if ($d['accountFollowUps']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-building"></i>{{ __('Account follow-ups') }} <span class="crm-count">{{ $d['accountFollowUps']->count() }}</span></h6>
            @foreach ($d['accountFollowUps'] as $a)
                <div class="eg-item {{ $a->next_action_date < $d['today'] ? 'is-late' : '' }}">
                    <div class="eg-main"><a href="{{ route('crm.accounts.show', $a->client_id) }}?tab=activities" class="eg-title openRightModal">{{ $a->company_name }}</a>
                        @if ($a->client_code)<span class="crm-code ml-1">{{ $a->client_code }}</span>@endif
                        <div class="crm-muted">{{ $a->next_action }} · {{ $date($a->next_action_date) }}</div></div>
                    <div class="eg-acts">
                        <a href="{{ route('crm.contact', ['account', $a->client_id]) }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-phone-alt mr-1"></i>{{ __('Contact') }}</a>
                        <a href="{{ route('crm.quick-log', ['account', $a->client_id]) }}?back={{ urlencode(route('crm.my-day')) }}" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Log') }}</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($d['vendor']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-id-card"></i>{{ __('Vendor registrations') }} <span class="crm-count">{{ $d['vendor']->count() }}</span></h6>
            @foreach ($d['vendor'] as $e)
                <div class="eg-item {{ $e->next_action_date && $e->next_action_date < $d['today'] ? 'is-late' : '' }}">
                    <div class="eg-main"><a href="{{ route('crm.empanelment.show', $e->id) }}" class="eg-title openRightModal">{{ $e->company_name }}</a>
                        <div class="crm-muted">{{ __t(\AppModules\CrmEngage\Services\Empanelments::STATUSES[$e->status][0] ?? $e->status) }}
                            @if ($e->next_action) · {{ $e->next_action }} {{ $date($e->next_action_date) }}@endif
                            @if ($e->renewal_reminder && $e->renewal_reminder <= $d['today'] && in_array($e->renewal_status, ['not_due', 'due'], true)) · <span class="text-warning">{{ __('renewal due :v1', ['v1' => $date($e->renewal_due)]) }}</span>@endif</div></div>
                    <div class="eg-acts"><a href="{{ route('crm.empanelment.status.form', $e->id) }}" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Update') }}</a></div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($d['upcoming']->isNotEmpty())
        <div class="eg-sec">
            <h6><i class="fa fa-calendar-week"></i>{{ __('Coming up (7 days)') }} <span class="crm-count">{{ $d['upcoming']->count() }}</span></h6>
            <div class="crm-card"><table class="crm-table">
                @foreach ($d['upcoming']->take(15) as $l)
                    <tr><td><a href="{{ route('crm.leads.show', $l->id) }}" class="openRightModal text-dark f-w-500">{{ $l->company_name }}</a> <span class="crm-muted">{{ $l->number }}</span></td>
                        <td>{{ $l->next_action }}</td><td class="text-nowrap">{{ $date($l->next_action_date) }}</td></tr>
                @endforeach
            </table></div>
        </div>
    @endif
</div>
<script>
    $(function () {
        // Snooze to the next working day, or pick a date
        $('.eg-snooze').on('click', function () {
            var id = $(this).data('id'), pick = $(this).data('pick');
            var send = function (date) {
                $.easyAjax({ url: '{{ route('crm.my-day.snooze') }}', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', lead_id: id, date: date || '' },
                    success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
            };
            if (!pick) { send(''); return; }
            Swal.fire({ title: {!! json_encode(__('Move the follow-up to')) !!}, input: 'date', inputValue: '{{ $tomorrow }}', inputAttributes: { min: '{{ now($tz)->toDateString() }}' },
                showCancelButton: true, confirmButtonText: {!! json_encode(__('Move')) !!}, customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) { if (res.isConfirmed && res.value) { send(res.value); } });
        });
    });
</script>
@endsection
