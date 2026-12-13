@include('crm::partials.styles')
@include('crmai::styles')
{{-- One enquiry e-mail from the sales mailbox, with what was found in it. $r = crm_ai_inbox row, $fields. --}}
<div class="crm-panel">
    <div class="crm-panel-head">
        <h4>{{ $r->subject ?: __('(no subject)') }}</h4>
        @if (in_array($r->status, ['new', 'duplicate'], true))
            <button type="button" class="btn btn-primary btn-sm ml-auto" id="cai-mail-lead"><i class="fa fa-plus mr-1"></i>{{ __('Make lead') }}</button>
        @endif
    </div>
    <div class="crm-muted mb-2">{{ trim(($r->from_name ?? '') . ' <' . $r->from_email . '>') }} · {{ $r->received_at ? \Carbon\Carbon::parse($r->received_at)->timezone(company()->timezone)->format(company()->date_format . ' H:i') : '' }}</div>
    @if ($r->status === 'duplicate' && $r->lead_id)
        <div class="crm-note mb-3"><i class="fa fa-info-circle mr-1"></i>{{ __('This sender is already a lead.') }} <a href="{{ route('crm.leads.show', $r->lead_id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Open the lead') }}</a></div>
    @endif
    @if ($fields)
        <div class="cai-box">
            <div class="cai-head"><i class="fa fa-magic cai-spark"></i><b>{{ __('Found in the e-mail') }}</b><span class="cai-mode {{ $r->mode === 'ai' ? '' : 'is-plain' }}">{{ $r->mode === 'ai' ? __('AI') : __('Without AI') }}</span></div>
            <dl class="cai-facts mt-2 mb-0">
                @foreach ($fields as $k => $v)
                    @continue(is_array($v) || $k === 'description' || $v === null || $v === '')
                    <dt>{{ str_replace('_', ' ', ucfirst(preg_replace('/_id$/', '', $k))) }}</dt><dd>{{ $v }}</dd>
                @endforeach
            </dl>
        </div>
    @endif
    <div style="white-space: pre-wrap; font-size: 13.5px; line-height: 1.55; background: #f9fafb; border-radius: 8px; padding: 12px">{{ $r->body }}</div>
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json(__('Enquiry'))); @endif
        $('#cai-mail-lead').on('click', function () {
            caiPost(@json(route('crm-ai.inbox.lead', $r->id)), {}, function (r) { crmReloadPanel(r.url); }, $(this));
        });
    });
</script>
