@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
<style>
    .tn-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .tn-cal .h { font-size: 12px; font-weight: 600; color: #667085; text-align: center; padding: 4px 0; }
    .tn-cal .d { min-height: 104px; background: #fff; border: 1px solid var(--epic-line, #eaecf0); border-radius: 8px; padding: 6px; font-size: 12px; }
    .tn-cal .d.out { background: #f9fafb; color: #98a2b3; } .tn-cal .d.today { border-color: var(--epic-blue, #cb6b4f); box-shadow: inset 0 0 0 1px var(--epic-blue, #cb6b4f); }
    .tn-cal .ev { display: block; margin-top: 4px; padding: 2px 6px; border-radius: 5px; color: #fff; background: var(--c); font-size: 11.5px; line-height: 1.35; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    @media (max-width: 767.98px) { .tn-cal { grid-template-columns: minmax(0, 1fr); } .tn-cal .h { display: none; } .tn-cal .d.out { display: none; } .tn-cal .d { min-height: 0; } }
</style>
@php $tz = company()->timezone; $today = now($tz)->toDateString(); @endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <a href="{{ route('crm.tenders.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-list mr-1"></i>{{ __('Register') }}</a>
        <a href="{{ route('crm.tenders.calendar', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-outline-secondary btn-sm"><i class="fa fa-chevron-left"></i></a>
        <h5 class="mb-0">{{ $month->translatedFormat('F Y') }}</h5>
        <a href="{{ route('crm.tenders.calendar', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-outline-secondary btn-sm"><i class="fa fa-chevron-right"></i></a>
        <span class="ml-auto d-flex flex-wrap" style="gap: 12px">
            @foreach (['Deadline' => '#d92d20', 'Pre-bid' => '#7a5af8', 'Technical opening' => '#0ba5ec', 'Financial opening' => '#12b76a'] as $l => $c)
                <span class="tn-band" style="--c: {{ $c }}">{{ __t($l) }}</span>
            @endforeach
        </span>
    </div>
    <div class="tn-cal">
        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $h)<div class="h">{{ __t($h) }}</div>@endforeach
        @for ($d = $from->copy(); $d->lte($to); $d->addDay())
            @php $key = $d->toDateString(); @endphp
            <div class="d {{ $d->month !== $month->month ? 'out' : '' }} {{ $key === $today ? 'today' : '' }}">
                <b>{{ $d->format('j') }}</b> <span class="d-md-none crm-muted">{{ $d->translatedFormat('D, d M') }}</span>
                @foreach ($events[$key] ?? [] as $ev)
                    <a href="{{ route('crm.tenders.show', $ev['t']->id) }}" class="ev openRightModal" style="--c: {{ $ev['colour'] }}" title="{{ __t($ev['label']) }} {{ $ev['time'] }} · {{ $ev['t']->number }} {{ $ev['t']->title }}">
                        {{ $ev['time'] }} {{ __t($ev['label']) }}: {{ $ev['t']->title }}</a>
                @endforeach
            </div>
        @endfor
    </div>
</div>
@endsection
