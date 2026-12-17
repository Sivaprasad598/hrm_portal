@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@php
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $u = fn (array $q) => route('crm.meetings.index', array_merge(request()->only(['scope', 'when']), $q));
@endphp
<div class="content-wrapper" data-swap-links>
    <div class="crm-chips">
        @foreach (['upcoming' => 'Upcoming', 'past' => 'Done', 'cancelled' => 'Cancelled'] as $k => $label)
            <a href="{{ $u(['when' => $k]) }}" class="crm-chip {{ $when === $k ? 'is-active' : '' }}">{{ __t($label) }}</a>
        @endforeach
        @if ($canSeeAll)
            <span class="mx-2"></span>
            <a href="{{ $u(['scope' => 'mine']) }}" class="crm-chip {{ $scope === 'mine' ? 'is-active' : '' }}">{{ __('Mine') }}</a>
            <a href="{{ $u(['scope' => 'all']) }}" class="crm-chip {{ $scope === 'all' ? 'is-active' : '' }}">{{ __('Everyone\'s') }}</a>
        @endif
        <span class="ml-auto"></span>
        @include('crm::partials.export-links', ['class' => 'crm-chip'])
    </div>
    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('When') }}</th><th>{{ __('Meeting') }}</th><th>{{ __('For') }}</th><th>{{ __('Where') }}</th><th>{{ __('Organiser') }}</th>@if ($when !== 'upcoming')<th>{{ __('Result') }}</th>@endif</tr></thead>
                <tbody>
                    @forelse ($meetings as $m)
                        @php $s = \Carbon\Carbon::parse($m->starts_at)->timezone($tz); @endphp
                        <tr>
                            <td class="text-nowrap">{{ $s->translatedFormat($fmt) }}<div class="crm-muted">{{ $s->format('H:i') }}–{{ \Carbon\Carbon::parse($m->ends_at)->timezone($tz)->format('H:i') }}{{ $when === 'upcoming' && $s->isPast() ? ' · ' . __('result due') : '' }}</div></td>
                            <td class="f-w-500">{{ $m->title }}<div class="crm-muted">{{ \AppModules\Crm\Support\Options::show('meeting_purpose', $m->purpose) }}</div>@if ($m->status === 'planned' && isset(\AppModules\Crm\Services\Meetings::CLIENT_REPLIES[$m->client_reply]))<span class="crm-badge" data-v="{{ \AppModules\Crm\Services\Meetings::CLIENT_REPLIES[$m->client_reply][1] }}"><i class="fab fa-whatsapp mr-1"></i>{{ __t(\AppModules\Crm\Services\Meetings::CLIENT_REPLIES[$m->client_reply][0]) }}</span>@endif</td>
                            <td>@if ($m->record_url)<a href="{{ $m->record_url }}" class="openRightModal">{{ $m->record_label }}</a>@else{{ $m->record_label }}@endif</td>
                            <td>@if ($m->mode === 'online'){!! $m->meeting_link ? '<a href="' . e($m->meeting_link) . '" target="_blank" rel="noopener">Join</a>' : 'Online' !!}@else{{ $m->location }}@endif</td>
                            <td>{{ $m->organiser_name }}</td>
                            @if ($when !== 'upcoming')<td class="crm-muted">{{ $m->status === 'cancelled' ? $m->cancel_reason : $m->result_notes }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-cards.no-record icon="calendar" message="{{ __('No meetings here. Schedule one from a lead or an account (Meetings tab).') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $meetings])
    </div>
</div>
@endsection
