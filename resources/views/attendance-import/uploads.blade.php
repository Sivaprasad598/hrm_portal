{{-- HR -> Attendance Import -> Upload history (AttendanceUploadHistoryController): every attendance sheet
     saved, who saved it and what it wrote; a row opens the upload in the side panel. --}}
@extends('layouts.app')

@section('content')
@include('recruitment.partials.styles')
@php $tz = company()->timezone ?? 'Asia/Kolkata'; @endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('attendance-import.uploads') }}" id="au-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-lg-3 col-md-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('File name') }}">
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Pay period') }}</label>
                <select name="period" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($periodOptions as $p)
                        <option value="{{ $p->period }}" @selected(request('period') === $p->period)>{{ $p->period_label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Uploaded by') }}</label>
                <select name="by" class="form-control select-picker" data-live-search="true">
                    <option value="">{{ __('Anyone') }}</option>
                    @foreach ($uploaders as $u)
                        <option value="{{ $u->id }}" @selected((string) request('by') === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Uploaded from') }}</label>
                <input type="date" name="from" value="{{ request('from') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)">
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Uploaded to') }}</label>
                <input type="date" name="to" value="{{ request('to') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)">
            </div>
        </div>
    </form>

    <a href="{{ route('attendance-import.index') }}" class="btn btn-secondary rounded f-14" data-rc-bar><i class="fa fa-arrow-left mr-1"></i>{{ __('Attendance Import') }}</a>

    <p class="f-13 text-lightest mb-2">
        {{ $totals->uploads }} {{ __('upload') }}{{ $totals->uploads == 1 ? '' : 's' }} {{ __('in all') }}: {{ number_format($totals->added) }} {{ __('days added') }}, {{ number_format($totals->corrected) }} {{ __('corrected or marked absent.') }}
        {{ __('Click an upload to see what it saved.') }}
    </p>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 f-14 rc-list">
                <thead>
                    <tr>
                        <th>{{ __('When') }}</th>
                        <th>{{ __('Pay period') }}</th>
                        <th>{{ __('File') }}</th>
                        <th>{{ __('Uploaded by') }}</th>
                        <th class="text-right">{{ __('Added') }}</th>
                        <th class="text-right">{{ __('Corrected / absent') }}</th>
                        <th class="text-right">{{ __('Left out') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($uploads as $h)
                        <tr class="au-row" data-open="{{ route('attendance-import.show', $h->id) }}" style="cursor: pointer" title="{{ __('See what this upload saved') }}">
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($h->created_at)->timezone($tz)->format('d M Y h:i A') }}</td>
                            <td class="text-nowrap">{{ $h->period_label }}</td>
                            <td><a href="{{ route('attendance-import.show', $h->id) }}" class="openRightModal"><i class="fa fa-file-excel text-success mr-1"></i>{{ $h->file_name ?: 'upload' }}</a></td>
                            <td>{{ $h->by_name ?: '—' }}</td>
                            <td class="text-right">{{ $h->days_created }}</td>
                            <td class="text-right">{{ $h->days_replaced }}</td>
                            <td class="text-right {{ $h->days_skipped ? 'text-red' : 'text-lightest' }}">{{ $h->days_skipped }}</td>
                            <td class="text-right"><a href="{{ route('attendance-import.uploads.download', $h->id) }}" class="btn btn-sm btn-outline-secondary" download title="{{ __('Download the sheet') }}"><i class="fa fa-download"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-lightest py-4">
                            {{ request()->anyFilled(['search', 'period', 'by', 'from', 'to']) ? 'No uploads match these filters.' : 'No attendance has been uploaded yet.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $uploads])
    </div>
</div>

<script>
    $(function () {
        // a row opens the upload in the side panel, as its file link does
        $('.au-row').on('click', function (e) {
            if ($(e.target).closest('a').length) { return; }
            e.preventDefault();
            $(this).find('a.openRightModal').trigger('click');
        });
    });
</script>
@include('recruitment.partials.standard-bar', ['form' => '#au-filter-form', 'searchLabel' => 'Search file names', 'active' => request()->anyFilled(['search', 'period', 'by', 'from', 'to'])])
@endsection
