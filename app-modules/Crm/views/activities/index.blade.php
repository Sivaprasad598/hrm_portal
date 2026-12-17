@extends('layouts.app')

{{-- Sales -> Activities: everything logged on the CRM records, as a list or a month. --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\Crm\Http\Controllers\ActivityLogController as Log;
    use AppModules\Crm\Support\Options;
    use Carbon\Carbon;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $filtering = request()->anyFilled(['person', 'account', 'type', 'from', 'to', 'search']);
    $keep = request()->only(['person', 'account', 'type', 'search']);
    $to_ = fn (array $q) => route('crm.activities.index', array_filter($q + $keep));
    $file = fn ($f) => route('crm.activities.index', array_filter(request()->except(['page', 'per_page', 'view', 'month'])) + ['format' => $f]
        + ($calendar ? ['from' => $month->toDateString(), 'to' => $month->copy()->endOfMonth()->toDateString()] : []));
    $types = Options::pairs('activity_type');
@endphp
<style>
    .ac-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .ac-cal .h { font-size: 12px; font-weight: 600; color: #667085; text-align: center; padding: 4px 0; }
    .ac-cal .d { min-height: 104px; background: #fff; border: 1px solid var(--epic-line, #eaecf0); border-radius: 8px; padding: 6px; font-size: 12px; }
    .ac-cal .d.out { background: #f9fafb; color: #98a2b3; } .ac-cal .d.today { border-color: var(--epic-blue, #cb6b4f); box-shadow: inset 0 0 0 1px var(--epic-blue, #cb6b4f); }
    .ac-cal .ev { display: block; margin-top: 4px; padding: 2px 6px; border-left: 3px solid var(--c); border-radius: 4px; background: #f9fafb; color: #344054; font-size: 11.5px; line-height: 1.4; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ac-cal details summary { margin-top: 4px; cursor: pointer; color: #667085; }
    @media (max-width: 767.98px) { .ac-cal { grid-template-columns: minmax(0, 1fr); } .ac-cal .h, .ac-cal .d.out, .ac-cal .d.none { display: none; } .ac-cal .d { min-height: 0; } }
</style>
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.activities.index') }}" id="crm-act-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if ($calendar)<input type="hidden" name="view" value="calendar"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Person') }}</label>
                <select name="person" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) request('person') === (string) $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Account') }}</label>
                <select name="account" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((string) request('account') === (string) $a->user_id)>{{ $a->company_name ?: $a->name }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Type') }}</label>
                <select name="type" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach ($types as $k => $v)<option value="{{ $k }}" @selected(request('type') === (string) $k)>{{ __t($v) }}</option>@endforeach</select></div>
            @unless ($calendar)
                <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-control f-14"></div>
                <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-control f-14"></div>
            @endunless
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Notes, next action, account') }}"></div>
        </div>
    </form>

    <div class="crm-chips">
        <a href="{{ $to_([]) }}" class="crm-chip {{ $calendar ? '' : 'is-active' }}"><i class="fa fa-list"></i>{{ __('List') }}</a>
        <a href="{{ $to_(['view' => 'calendar']) }}" class="crm-chip {{ $calendar ? 'is-active' : '' }}"><i class="fa fa-calendar-alt"></i>{{ __('Calendar') }}</a>
        @if ($calendar)
            <span class="d-inline-flex align-items-center text-nowrap" style="gap: 6px">
            <a href="{{ $to_(['view' => 'calendar', 'month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="crm-chip" aria-label="{{ __('Previous month') }}"><i class="fa fa-chevron-left"></i></a>
            <b>{{ $month->translatedFormat('F Y') }}</b>
            <a href="{{ $to_(['view' => 'calendar', 'month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="crm-chip" aria-label="{{ __('Next month') }}"><i class="fa fa-chevron-right"></i></a></span>
        @endif
        <a href="{{ $file('xlsx') }}" class="crm-chip no-swap ml-auto" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ $file('csv') }}" class="crm-chip no-swap" download>CSV</a>
    </div>

    @if ($calendar)
        @php $today = now($tz)->toDateString(); @endphp
        @if ($days->isEmpty())<p class="crm-muted">{{ __('Nothing logged in this month.') }}</p>@endif
        <div class="ac-cal">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $h)<div class="h">{{ __t($h) }}</div>@endforeach
            @for ($d = $from->copy(); $d->lte($to); $d->addDay())
                @php $key = $d->toDateString(); $list = $days[$key] ?? collect(); @endphp
                <div class="d {{ $d->month !== $month->month ? 'out' : '' }} {{ $key === $today ? 'today' : '' }} {{ $list->isEmpty() ? 'none' : '' }}">
                    <b>{{ $d->format('j') }}</b> <span class="d-md-none crm-muted">{{ $d->translatedFormat('D, d M') }}</span>
                    @foreach ($list->take(4) as $a)@include('crm::activities.event')@endforeach
                    @if ($list->count() > 4)
                        <details><summary>{{ __(':v1 more', ['v1' => $list->count() - 4]) }}</summary>
                            @foreach ($list->slice(4) as $a)@include('crm::activities.event')@endforeach</details>
                    @endif
                </div>
            @endfor
        </div>
    @else
        <div class="crm-card rc-list-card">
            <div class="table-responsive"><table class="crm-table">
                <thead><tr><th>{{ __('When') }}</th><th>{{ __('Type') }}</th><th>{{ __('Account') }}</th><th>{{ __('What was discussed') }}</th><th>{{ __('Next action') }}</th><th>{{ __('Logged by') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $a)
                        @php $at = Carbon::parse($a->happened_at)->timezone($tz); @endphp
                        <tr>
                            <td class="text-nowrap">{{ $at->translatedFormat($fmt) }}<div class="crm-muted">{{ $at->format('H:i') }}</div></td>
                            <td class="text-nowrap">{{ Options::show('activity_type', $a->type) ?: $a->type }}@if ($a->outcome)<div class="crm-muted">{{ Options::show('activity_outcome', $a->outcome) }}</div>@endif</td>
                            <td>{{ $a->company_name }}<div class="f-12">@if ($a->record_url)<a href="{{ $a->record_url }}" class="openRightModal">{{ $a->record_label }}</a>@else<span class="crm-muted">{{ $a->record_label }}</span>@endif</div></td>
                            <td class="f-13" style="min-width: 240px">{{ \Illuminate\Support\Str::limit($a->summary, 220) }}</td>
                            <td class="f-13">{{ $a->next_action ?: '--' }}@if ($a->next_action_date)<div class="crm-muted">{{ Carbon::parse($a->next_action_date)->translatedFormat($fmt) }}</div>@endif</td>
                            <td>{{ $a->by_name ?: '--' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-cards.no-record icon="comments" message="{{ $filtering ? __('No activity matches these filters.') : __('Nothing logged yet. Calls, meetings and e-mails logged on a lead or an account show here.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @include('recruitment.partials.list-footer', ['paginator' => $rows])
        </div>
    @endif
</div>
@include('recruitment.partials.standard-bar', ['form' => '#crm-act-filter', 'active' => $filtering, 'searchLabel' => 'Search activities'])
@endsection
