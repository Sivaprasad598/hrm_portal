@extends('layouts.app')

{{-- Sales -> WhatsApp Leads (WhatsappController@index): business cards received on the company's WhatsApp number
     and what became of each; the connection and "Try a sample" open in side panels. --}}
@section('content')
@include('crm::partials.styles')
@php
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $chip = fn ($s) => route('whatsapp-leads.index', array_filter(array_merge(request()->except(['status', 'page']), ['status' => $s])));
    $ready = $wa->ready();
    $aiOn = $ai->exists && $ai->enabled && $ai->keyFor($ai->provider);
@endphp
<div class="content-wrapper" data-swap-links>

    <a href="{{ route('whatsapp-leads.sample') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-flask mr-1"></i>{{ __t('Try a sample') }}</a>
    <a href="{{ route('whatsapp-leads.settings') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-cog mr-1"></i>{{ __t('WhatsApp connection') }}</a>
    <a href="{{ route('whatsapp-chat.settings') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-comments mr-1"></i>{{ __('Client messages') }}</a>
    @if (\AppModules\WhatsappLeads\Http\Controllers\PortalController::allowed())<a href="{{ route('whatsapp-chat.portal') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-bullhorn mr-1"></i>{{ __('Portal messages') }}</a>@endif

    <form method="GET" action="{{ route('whatsapp-leads.index') }}" id="wa-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <div class="row align-items-end">
            <div class="col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __t('Number, employee, lead number or company') }}">
            </div>
        </div>
    </form>

    {{-- How it works, and whether it is ready --}}
    <div class="wa-how">
        <div class="wa-steps">
            <div><span>1</span><b>{{ __t('Employee sends a card') }}</b><small>{{ __t('A photo or PDF of a business card, or a shared contact, to the company WhatsApp number') }}</small></div>
            <div><span>2</span><b>{{ __t('Number is checked') }}</b><small>{{ __t('The sender must be an active employee: their mobile number in the profile') }}</small></div>
            <div><span>3</span><b>{{ __t('Card is read') }}</b><small>{{ __t('By the AI in Settings → AI Settings (a shared contact needs no AI)') }}</small></div>
            <div><span>4</span><b>{{ __t('Lead is added') }}</b><small>{{ __t('Owner = the employee, source WhatsApp business card, follow-up next working day') }}</small></div>
        </div>
        <div class="wa-state">
            <span class="wa-pill {{ $ready ? 'is-on' : 'is-off' }}"><i class="fa {{ $ready ? 'fa-check-circle' : 'fa-pause-circle' }}"></i>{{ $ready ? __t('Connected') : __t('Not connected yet') }}</span>
            <span class="wa-pill {{ $aiOn ? 'is-on' : 'is-warn' }}"><i class="fa {{ $aiOn ? 'fa-check-circle' : 'fa-exclamation-circle' }}"></i>{{ $aiOn ? __t('Card reading on') : __t('Card reading needs AI Settings') }}</span>
            @if ($wa->canSend())<span class="crm-muted">{{ $wa->isTwilio() ? __t('Through Twilio') : __t('Through Meta') }}</span>@endif
            @if ($wa->number())<span class="crm-muted"><i class="fab fa-whatsapp mr-1"></i>{{ $wa->number() }}</span>@endif
            @if ($wa->row->last_webhook_at)<span class="crm-muted">{{ __t('Last message') }}: {{ \Carbon\Carbon::parse($wa->row->last_webhook_at)->timezone($tz)->format($fmt . ' H:i') }}</span>@endif
        </div>
    </div>

    <div class="crm-chips">
        <a href="{{ $chip(null) }}" class="crm-chip {{ !$status ? 'is-active' : '' }}">{{ __('All') }} <b>{{ $total }}</b></a>
        @foreach (\AppModules\WhatsappLeads\Services\CardLeads::STATUSES as $k => [$label, $colour])
            @continue(empty($counts[$k]) && $status !== $k)
            <a href="{{ $chip($k) }}" class="crm-chip {{ $status === $k ? 'is-active' : '' }}"><i class="fa fa-circle" style="color: {{ $colour }}; font-size: 9px"></i>{{ __t($label) }} <b>{{ $counts[$k] ?? 0 }}</b></a>
        @endforeach
        @if ($samples)
            <a href="javascript:;" class="crm-chip ml-auto" data-wa-remove-samples><i class="fa fa-trash"></i>{{ __t('Remove samples') }} <b>{{ $samples }}</b></a>
        @endif
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __t('Received') }}</th><th>{{ __t('From') }}</th><th>{{ __t('Message') }}</th><th>{{ __t('Result') }}</th><th>{{ __t('Lead') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($messages as $m)
                        @php [$label, $colour] = \AppModules\WhatsappLeads\Services\CardLeads::STATUSES[$m->status] ?? [$m->status, '#98a2b3']; @endphp
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($m->received_at ?? $m->created_at)->timezone($tz)->translatedFormat($fmt) }}<div class="crm-muted">{{ \Carbon\Carbon::parse($m->received_at ?? $m->created_at)->timezone($tz)->format('H:i') }}</div></td>
                            <td>{{ $m->employee ?? ($m->sender_name ?: __t('Unknown')) }}<div class="crm-muted">+{{ ltrim($m->from_number, '+') }}</div></td>
                            <td>{{ ['image' => __t('Card photo'), 'document' => __t('Card file'), 'contacts' => __t('Shared contact'), 'text' => __t('Text')][$m->type] ?? $m->type }}
                                @if ($m->is_sample)<span class="crm-badge ml-1">{{ __t('Sample') }}</span>@endif
                                @if ($m->body)<div class="crm-muted wa-clip">{{ $m->body }}</div>@endif</td>
                            <td><span class="wa-status" style="--c: {{ $colour }}">{{ __t($label) }}</span>@if ($m->note && $m->status !== 'lead_created')<div class="crm-muted wa-clip" title="{{ $m->note }}">{{ $m->note }}</div>@endif</td>
                            <td>@if ($m->lead_id && $m->lead_number)<a href="{{ route('crm.leads.show', $m->lead_id) }}" class="openRightModal">{{ $m->lead_number }}</a><div class="crm-muted wa-clip">{{ trim($m->lead_first . ' ' . $m->lead_last) }} · {{ $m->lead_company }}</div>@else<span class="crm-muted">—</span>@endif</td>
                            <td class="text-right"><a href="{{ route('whatsapp-leads.show', $m->id) }}" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-cards.no-record icon="comment" message="{{ $status || $filtering ? __t('No message matches these filters.') : __t('No cards received yet. Use Try a sample to see how a card becomes a lead.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $messages])
    </div>
</div>

<style>
    .wa-how { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); padding: 16px; margin-bottom: 14px; }
    .wa-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .wa-steps > div { display: flex; flex-direction: column; gap: 2px; padding: 10px 12px; border-radius: 10px; background: #f9fafb; position: relative; padding-left: 44px; }
    .wa-steps span { position: absolute; left: 12px; top: 11px; width: 22px; height: 22px; border-radius: 50%; background: #25d366; color: #fff; font-size: 12px; font-weight: 700;
        display: flex; align-items: center; justify-content: center; }
    .wa-steps b { font-size: 13px; color: #101828; }
    .wa-steps small { font-size: 12px; color: #667085; line-height: 1.4; }
    .wa-state { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 12px; font-size: 12.5px; }
    .wa-pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-weight: 600; font-size: 12px; }
    .wa-pill.is-on { background: #ecfdf3; color: #067647; } .wa-pill.is-off { background: #f2f4f7; color: #475467; } .wa-pill.is-warn { background: #fffaeb; color: #b54708; }
    .wa-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #344054; white-space: nowrap; }
    .wa-status::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
    .wa-clip { max-width: 260px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    @media (max-width: 991px) { .wa-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575px) { .wa-steps { grid-template-columns: 1fr; } }
</style>
<script>
    $(function () {
        $('[data-wa-remove-samples]').on('click', function () {
            Swal.fire({ title: @json(__t('Remove the samples?')), text: @json(__t('Sample messages and the sample leads they made are removed.')), icon: 'warning', showCancelButton: true,
                confirmButtonText: @json(__t('Yes, remove')), cancelButtonText: @json(__('Cancel')),
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (r) {
                    if (!r.isConfirmed) { return; }
                    $.easyAjax({ url: @json(route('whatsapp-leads.samples.remove')), type: 'POST', blockUI: true, data: { _token: @json(csrf_token()) },
                        success: function (res) { if (res.status === 'success') { PageSwap.reload(); } } });
                });
        });
    });
</script>
@include('recruitment.partials.standard-bar', ['form' => '#wa-filter', 'active' => $filtering, 'searchLabel' => 'Search messages'])
@endsection
