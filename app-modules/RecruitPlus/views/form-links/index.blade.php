@extends('layouts.app')

@section('content')
@include('recruitment.partials.styles')
@php $fmt = company()->date_format; $tz = company()->timezone; @endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('recruitment.form-links') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-4 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Name or email') }}">
            </div>
            <div class="col-md-4 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Status') }}</label>
                <select name="status" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\AppModules\RecruitPlus\Models\FormLink::STATUSES as $key => [$label])
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ __t($label) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Position') }}</label>
                <select name="position_id" class="form-control select-picker" data-live-search="true">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected(request('position_id') == $position->id)>{{ $position->title }} ({{ $position->code }})</option>
                    @endforeach
                </select>
            </div>
        </div>
    </form>

    @if ($canManage)
        <a href="{{ route('recruitment.form-links.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send Form Link') }}</a>
    @endif

    <div class="rc-list-card">
        <div class="table-responsive">
        <table class="table mb-0 f-14 rc-list">
            <thead>
                <tr>
                    <th>{{ __('Candidate') }}</th>
                    <th>{{ __('Position') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Sent') }}</th>
                    <th>{{ __('Works until') }}</th>
                    @if ($canManage)<th class="text-right pr-4">{{ __('Action') }}</th>@endif
                </tr>
            </thead>
            <tbody>
            @forelse ($links as $link)
                @php [$label, $colour] = \AppModules\RecruitPlus\Models\FormLink::STATUSES[$link->status()]; @endphp
                <tr>
                    <td>
                        @if ($link->candidate)
                            <a href="{{ route('candidates.show', $link->candidate_id) }}" class="text-darkest-grey font-weight-600">{{ $link->candidate->name }}</a>
                        @elseif ($link->name)
                            <span class="font-weight-600">{{ $link->name }}</span>
                        @endif
                        <div class="{{ $link->candidate || $link->name ? 'f-12 text-dark-grey' : '' }}">{{ $link->email }}</div>
                    </td>
                    <td class="f-13">{{ $link->position?->title ?? '--' }}</td>
                    <td>
                        <span class="badge badge-{{ $colour }}">{{ __t($label) }}</span>
                        @if ($link->submitted_at)
                            <div class="f-12 text-dark-grey">{{ $link->submitted_at->tz($tz)->format($fmt . ' h:i A') }}</div>
                            @if ($link->differences)<div class="f-12 text-warning">{{ __('Some answers differ from the profile: see its notes.') }}</div>@endif
                        @elseif ($link->send_error && $link->isLive())
                            <div class="f-12 text-danger" style="max-width: 280px">{{ __m($link->send_error) }}</div>
                        @endif
                    </td>
                    <td class="f-13">{{ ($link->sent_at ?? $link->created_at)->tz($tz)->format($fmt . ' h:i A') }}<div class="f-12 text-dark-grey">{{ $link->sender?->name }}</div></td>
                    <td class="f-13">{{ $link->submitted_at || $link->cancelled_at ? '--' : $link->expires_at?->tz($tz)->format($fmt) }}</td>
                    @if ($canManage)
                        <td class="text-right pr-4 text-nowrap">
                            @if (!$link->submitted_at)
                                @if ($link->isLive())
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-copy-link="{{ $formLinks->url($link) }}" title="{{ __('Copy link') }}" aria-label="{{ __('Copy link') }}"><i class="fa fa-copy"></i></button>
                                @endif
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-link-act="{{ route('recruitment.form-links.resend', $link->id) }}" data-ask="{{ __('Send this again with a new link? The old link stops working.') }}" title="{{ __('Send again') }}" aria-label="{{ __('Send again') }}"><i class="fa fa-redo"></i></button>
                                @if ($link->isLive())
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-link-act="{{ route('recruitment.form-links.cancel', $link->id) }}" data-ask="{{ __('Cancel this link? The candidate can no longer use it.') }}" title="{{ __('Cancel link') }}" aria-label="{{ __('Cancel link') }}"><i class="fa fa-ban"></i></button>
                                @endif
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="6"><x-cards.no-record icon="link" message="{{ __('No form links yet.') }}" /></td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $links])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'active' => request()->anyFilled(['search', 'status', 'position_id'])])
@include('recruitplus::form-links.copy-js')
@endsection

@push('scripts')
<script>
    $(function () {
        $('.rc-list-card').on('click', '[data-copy-link]', function () { recruitCopyLink(this); });
        $('.rc-list-card').on('click', '[data-link-act]', function () {
            var url = $(this).data('link-act');
            Swal.fire({ text: $(this).data('ask'), icon: 'question', showCancelButton: true, confirmButtonText: @js(__('Yes')), cancelButtonText: @js(__('No')) }).then(function (answer) {
                if (!answer.isConfirmed) { return; }
                $.easyAjax({ url: url, container: '.rc-list-card', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' },
                    success: function () { PageSwap.reload(); } });
            });
        });
    });
</script>
@endpush
