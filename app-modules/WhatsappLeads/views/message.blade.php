@include('crm::partials.styles')
@php
    $tz = company()->timezone;
    $fmt = company()->date_format;
    [$label, $colour] = \AppModules\WhatsappLeads\Services\CardLeads::STATUSES[$m->status] ?? [$m->status, '#98a2b3'];
    $card = $m->type === 'contacts' && $m->status === 'received' ? null : json_decode((string) $m->details, true);
    $names = ['first_name' => 'First name', 'last_name' => 'Last name', 'title' => 'Job title', 'company_name' => 'Company', 'email' => 'Email', 'phone' => 'Phone',
        'mobile' => 'Mobile', 'website' => 'Website', 'street' => 'Street', 'city' => 'City', 'state' => 'State', 'postcode' => 'Postcode', 'country' => 'Country'];
@endphp
<div class="crm-panel" id="wa-message">
    <div class="crm-panel-head"><h4>{{ __t('WhatsApp message') }}</h4><span class="wa-status" style="--c: {{ $colour }}">{{ __t($label) }}</span></div>

    <table class="crm-table mb-3">
        <tr><td class="crm-muted">{{ __t('Received') }}</td><td>{{ \Carbon\Carbon::parse($m->received_at ?? $m->created_at)->timezone($tz)->format($fmt . ' H:i') }}@if ($m->is_sample) <span class="crm-badge ml-1">{{ __t('Sample') }}</span>@endif</td></tr>
        <tr><td class="crm-muted">{{ __t('From') }}</td><td>+{{ ltrim($m->from_number, '+') }}@if ($m->sender_name) · {{ $m->sender_name }}@endif</td></tr>
        <tr><td class="crm-muted">{{ __t('Employee') }}</td><td>{{ $m->employee ?? '—' }}</td></tr>
        @if ($m->body)<tr><td class="crm-muted">{{ __t('Caption / text') }}</td><td>{{ $m->body }}</td></tr>@endif
        @if ($m->lead_id)<tr><td class="crm-muted">{{ __t('Lead') }}</td><td><a href="{{ route('crm.leads.show', $m->lead_id) }}" class="openRightModal">{{ $m->lead_number }}</a> · {{ $m->lead_company }}</td></tr>@endif
        @if ($m->note)<tr><td class="crm-muted">{{ __t('Note') }}</td><td>{{ $m->note }}</td></tr>@endif
    </table>

    @if ($m->file_path)
        <div class="crm-section">{{ __t('The card') }}</div>
        @if (str_starts_with((string) $m->mime, 'image/'))
            <a href="{{ route('whatsapp-leads.file', $m->id) }}" target="_blank" class="no-swap"><img src="{{ route('whatsapp-leads.file', $m->id) }}" alt="" class="wa-card-img"></a>
        @else
            <a href="{{ route('whatsapp-leads.file', $m->id) }}" target="_blank" class="no-swap btn btn-outline-secondary btn-sm"><i class="fa {{ str_contains((string) $m->mime, 'vcard') ? 'fa-address-card' : 'fa-file-pdf' }} mr-1"></i>{{ __t('Open the card') }}</a>
        @endif
    @endif

    @if (is_array($card) && array_filter($card))
        <div class="crm-section mt-3">{{ __t('Read from the card') }}</div>
        <table class="crm-table">
            @foreach ($names as $k => $n)
                @continue(empty($card[$k]))
                <tr><td class="crm-muted">{{ __t($n) }}</td><td>{{ $card[$k] }}</td></tr>
            @endforeach
        </table>
    @endif

    @if (!in_array($m->status, ['lead_created', 'duplicate'], true))
        <div class="crm-actions mt-3">
            <button type="button" class="btn btn-primary rounded f-14" data-wa-retry><i class="fa fa-redo mr-1"></i>{{ __t('Read it again') }}</button>
            <span class="crm-help">{{ __t('After fixing the employee\'s mobile number or the AI Settings.') }}</span>
        </div>
    @endif
</div>
<style>
    .wa-card-img { max-width: 100%; max-height: 320px; border-radius: 10px; border: 1px solid #eaecf0; }
    #wa-message .wa-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #344054; }
    #wa-message .wa-status::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
</style>
<script>
    $(function () {
        $('#wa-message [data-wa-retry]').on('click', function () {
            $.easyAjax({ url: @json(route('whatsapp-leads.retry', $m->id)), type: 'POST', blockUI: true, data: { _token: @json(csrf_token()) },
                success: function (r) { if (r.status === 'success') { window.crmReloadPanel(@json(route('whatsapp-leads.show', $m->id))); } } });
        });
    });
</script>
