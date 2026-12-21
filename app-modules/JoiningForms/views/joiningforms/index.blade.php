@extends('layouts.app')

{{-- Employees -> Joining Forms: links sent to new employees and what came back (JoiningFormController) --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\JoiningForms\Models\JoiningForm;
    $fmt = company()->date_format; $tz = company()->timezone;
    $to_ = fn ($key) => route('joining-forms.index', array_filter(['show' => $key === 'all' ? null : $key, 'search' => request('search')]));
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('joining-forms.index') }}" id="joining-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if ($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif
        <div class="row align-items-end">
            <div class="col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Name or email') }}"></div>
        </div>
    </form>

    <a href="{{ route('joining-forms.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send Joining Form') }}</a>

    <div class="crm-chips">
        <a href="{{ $to_('all') }}" class="crm-chip {{ $show === 'all' ? 'is-active' : '' }}">{{ __('All') }} <b>{{ $total }}</b></a>
        @foreach (JoiningForm::STATUSES as $key => [$label])
            @if ($key === 'submitted' || $key === $show || !empty($counts[$key]))
                <a href="{{ $to_($key) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}">{{ __t($label) }} <b>{{ $counts[$key] ?? 0 }}</b></a>
            @endif
        @endforeach
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Status') }}</th><th>{{ __('Link created') }}</th><th>{{ __('Filled in') }}</th><th>{{ __('Documents') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php $state = $r->status(); [$label, $colour] = JoiningForm::STATUSES[$state]; $link = route('joining-forms.show', $r->id); @endphp
                    <tr>
                        <td><a href="{{ $link }}" class="openRightModal text-dark f-w-500">{{ $r->name }}</a><div class="crm-muted">{{ $r->email }}</div></td>
                        <td><span class="badge badge-{{ $colour }}">{{ __t($label) }}</span>
                            @if ($r->isLive())<div class="crm-muted">{{ __('Works until :v1', ['v1' => $r->expires_at->tz($tz)->format($fmt)]) }}</div>
                            @elseif (in_array($state, ['approved', 'rejected'], true) && $r->decider)<div class="crm-muted">{{ $r->decider->name }}</div>@endif</td>
                        <td class="text-nowrap">{{ $r->created_at->tz($tz)->format($fmt) }}<div class="crm-muted">{{ $r->sender?->name }}</div>@if ($r->sent_at)<div class="crm-muted">{{ __('Emailed on :v1', ['v1' => $r->sent_at->tz($tz)->format($fmt)]) }}</div>@endif</td>
                        <td class="text-nowrap">{{ $r->submitted_at ? $r->submitted_at->tz($tz)->format($fmt . ' h:i A') : '--' }}</td>
                        <td>{{ $r->files_count ?: '--' }}</td>
                        <td class="text-right text-nowrap">
                            @if ($r->isLive())<button type="button" class="btn btn-secondary btn-sm" data-copy-link="{{ $forms->url($r) }}" title="{{ __('Copy link') }}" aria-label="{{ __('Copy link') }}"><i class="fa fa-copy"></i></button>@endif
                            <a href="{{ $link }}" class="btn {{ $state === 'submitted' ? 'btn-primary' : 'btn-secondary' }} btn-sm openRightModal" data-no-bar>{{ $state === 'submitted' ? __('Check') : __('View') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-cards.no-record icon="user-plus" message="{{ $total || request('search') ? __('Nothing matches these filters.') : __('No joining forms yet. Create a link for a new employee.') }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
    @if ($open)<a href="{{ route('joining-forms.show', $open) }}" class="openRightModal d-none" id="jf-open" data-no-bar></a>@endif
</div>
@include('recruitment.partials.standard-bar', ['form' => '#joining-filter', 'active' => request()->filled('search')])
@include('recruitplus::form-links.copy-js')
<script>
    $(function () {
        $('.rc-list-card').on('click', '[data-copy-link]', function () { recruitCopyLink(this); });
        @if ($open)
        // from the bell: open the form, once
        setTimeout(function () { $('#jf-open').trigger('click'); }, 300);
        history.replaceState(history.state, '', @js(route('joining-forms.index')));
        @endif
    });
</script>
@endsection
