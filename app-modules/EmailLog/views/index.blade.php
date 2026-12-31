@extends('layouts.app')

{{-- Admin -> Email Log: every email the portal sent, newest first; a line opens the email in a side panel. --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\EmailLog\Http\Controllers\EmailLogController as EL;
    use Carbon\Carbon;
    $tz = company()->timezone ?: 'Asia/Kolkata';
    $fmt = company()->date_format;
    $keep = array_filter(request()->only(['from', 'to', 'status', 'kind', 'channel', 'type', 'search']));
@endphp
<style>
    .el-tag { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: var(--c); white-space: nowrap; }
    .el-tag::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
    .el-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin: 14px 0; }
    .el-metric { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 12px 16px; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .el-metric span { font-size: 12.5px; color: #667085; font-weight: 500; }
    .el-metric b { font-size: 22px; font-weight: 700; color: #101828; line-height: 1.3; font-variant-numeric: tabular-nums; }
    .el-metric small { font-size: 12px; color: #667085; }
    .el-to { min-width: 190px; max-width: 260px; overflow-wrap: anywhere; }
    .el-subject { min-width: 180px; max-width: 360px; }
    .el-row { cursor: pointer; }
    .el-row:hover td { background: #f9fafb; }
</style>
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('email-log.index') }}" id="email-log-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2 rc-col-wide"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ $from }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-2 col-6 mb-2 rc-col-wide"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ $to }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Status') }}</label>
                <select name="status" class="form-control select-picker" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All') }}</option>
                    @foreach (EL::STATUSES as $key => [$label])<option value="{{ $key }}" @selected($status === $key)>{{ __($label) }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Sent how') }}</label>
                <select name="kind" class="form-control select-picker" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All') }}</option>
                    <option value="auto" @selected($kind === 'auto')>{{ __('By the portal') }}</option>
                    <option value="manual" @selected($kind === 'manual')>{{ __('Written here') }}</option></select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Email or alert') }}</label>
                <select name="channel" class="form-control select-picker" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All') }}</option>
                    <option value="email" @selected($channel === 'email')>{{ __('Emails') }}</option>
                    <option value="alert" @selected($channel === 'alert')>{{ __('Alerts') }}</option></select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Type') }}</label>
                <select name="type" class="form-control select-picker" data-live-search="true" data-size="10" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All') }}</option>
                    @foreach ($types as $t)<option value="{{ $t }}" @selected($type === $t)>{{ EL::typeLabel($t, false) }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Address, subject, person') }}"></div>
        </div>
    </form>

    <a href="{{ route('email-log.compose') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send email / alert') }}</a>
    <a href="{{ route('email-log.settings') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-cog mr-1"></i>{{ __('Settings') }}</a>

    @if (!config('mail.sending_enabled'))
        <div class="alert alert-warning f-13 mt-3 mb-0">{{ __('Email sending is switched off on this server (MAIL_SENDING_ENABLED). Emails are written here as Blocked and nothing goes out.') }}</div>
    @endif

    <div class="el-metrics">
        <div class="el-metric"><span>{{ __('Sent today') }}</span><b>{{ number_format($metrics['today']) }}</b><small>{{ __('Taken by the mail server') }}</small></div>
        <div class="el-metric"><span>{{ __('Sent this month') }}</span><b>{{ number_format($metrics['sent']) }}</b><small>{{ $metrics['month_label'] }} · {{ __(':v1 written here', ['v1' => number_format($metrics['manual'])]) }} · {{ __(':v1 alerts', ['v1' => number_format($metrics['alerts'])]) }}</small></div>
        <div class="el-metric"><span>{{ __('Failed this month') }}</span><b class="{{ $metrics['failed'] ? 'text-danger' : '' }}">{{ number_format($metrics['failed']) }}</b><small>{{ __('Refused or not answered') }}</small></div>
        <div class="el-metric"><span>{{ __('Blocked this month') }}</span><b>{{ number_format($metrics['blocked']) }}</b><small>{{ __('Sending switched off') }}</small></div>
    </div>

    <div class="crm-chips">
        <a href="{{ route('email-log.index', $keep + ['format' => 'xlsx', 'export' => 1]) }}" class="crm-chip no-swap ml-auto" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ route('email-log.index', $keep + ['format' => 'csv', 'export' => 1]) }}" class="crm-chip no-swap" download>CSV</a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('To') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Type') }}</th><th>{{ __('Sent by') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php $at = Carbon::parse($r->created_at, 'UTC')->timezone($tz); [$label, $colour] = EL::STATUSES[$r->status] ?? [$r->status, '#667085']; @endphp
                    <tr class="el-row" data-url="{{ route('email-log.show', $r->id) }}">
                        <td class="text-nowrap">{{ $at->translatedFormat($fmt) }}<div class="crm-muted f-12">{{ $at->format('h:i A') }}</div></td>
                        <td class="f-13 el-to">{{ Str::limit($r->to_emails, 120) }}@if ($r->cc_emails)<div class="crm-muted f-12">{{ __('Cc') }}: {{ Str::limit($r->cc_emails, 60) }}</div>@endif</td>
                        <td class="f-13 el-subject"><a href="{{ route('email-log.show', $r->id) }}" class="openRightModal text-dark f-w-500">{{ $r->subject ?: __('(no subject)') }}</a>
                            @php $files = json_decode((string) $r->attachments, true) ?: []; @endphp
                            @if ($files)<div class="crm-muted f-12"><i class="fa fa-paperclip"></i> {{ Str::limit($files[0]['name'] ?? '', 40) }}{{ count($files) > 1 ? ' +' . (count($files) - 1) : '' }}</div>@endif</td>
                        <td class="f-13">@if ($r->channel === 'alert')<i class="fa fa-bell text-warning mr-1"></i>@endif{{ __t(EL::typeLabel($r->type, (bool) $r->manual, $r->channel)) }}</td>
                        <td class="f-13">{{ $r->by_name ?: __('System') }}</td>
                        <td><span class="el-tag" style="--c: {{ $colour }}">{{ __($label) }}</span>
                            @if ($r->status !== 'sent' && $r->error)<div class="text-danger f-12" style="max-width: 240px">{{ Str::limit(__($r->error), 90) }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-cards.no-record icon="envelope" message="{{ $filtering ? __('Nothing matches these filters.') : __('No emails yet. Every email the portal sends shows here.') }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
    <div class="crm-muted f-12 mt-2">{{ __('Kept for :v1 days. Emails holding a password, a code or a private link show only who they went to and the subject.', ['v1' => $settings->keep_days]) }}</div>
</div>
<script>
    $(function () {
        // a click anywhere on a line opens that email (the subject link does it on its own)
        $('#fullscreen .el-row').on('click', function (e) {
            if ($(e.target).closest('a').length) { return; }
            e.preventDefault();
            $('<a class="openRightModal d-none"></a>').attr('href', $(this).data('url')).appendTo(this).trigger('click').remove();
        });
    });
</script>
@include('recruitment.partials.standard-bar', ['form' => '#email-log-filter', 'active' => $filtering, 'searchLabel' => __('Search emails')])
@endsection
