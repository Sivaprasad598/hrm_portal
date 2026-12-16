@include('crm::partials.styles')
{{-- One approved WhatsApp template (ChatController@template). --}}
@php
    $back = route('whatsapp-chat.settings');
    $how = __('Copy the approved text exactly. Where it has {{1}}, {{2}} ..., put a field, in the same order. Click to add:');
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $t->id ? __('Edit template') : __('Add template') }}</h4>
        <a href="{{ $back }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back') }}</a></div>
    <form id="wa-template-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, @js($t->id ? route('whatsapp-chat.template.save', $t->id) : route('whatsapp-chat.template.save')), {panel: @js($back)})">
        @csrf
        <div class="form-group">
            <label for="wt-name">{{ __('Name') }} <sup>*</sup></label>
            <input type="text" name="name" id="wt-name" class="form-control" maxlength="100" value="{{ $t->name }}">
        </div>
        <div class="form-group">
            <label for="wt-body">{{ __('Message') }} <sup>*</sup></label>
            <textarea name="body" id="wt-body" class="form-control" rows="7" maxlength="1024">{{ $t->body }}</textarea>
            <span class="crm-help">{{ $how }}
                @foreach ($fields as $k => $label)<a href="#" class="wt-field mr-2" data-f="{{ $k }}" title="{{ __t($label) }}">{{ '{' . $k . '}' }}</a>@endforeach</span>
            <span class="crm-help">{{ __('The meeting fields work only in the meeting reminder, and the quote number only in the quote follow-up.') }}</span>
        </div>
        <div class="row">
            <div class="col-md-8 form-group"><label for="wt-meta">{{ __('Meta template name') }}</label><input type="text" name="meta_name" id="wt-meta" class="form-control" maxlength="191" value="{{ $t->meta_name }}" placeholder="quote_follow_up" autocomplete="off"></div>
            <div class="col-md-4 form-group"><label for="wt-lang">{{ __('Meta language code') }}</label><input type="text" name="meta_language" id="wt-lang" class="form-control" maxlength="15" value="{{ $t->meta_language }}" autocomplete="off"></div>
            <div class="col-12 form-group"><label for="wt-sid">{{ __('Twilio Content SID') }}</label><input type="text" name="twilio_sid" id="wt-sid" class="form-control" maxlength="34" value="{{ $t->twilio_sid }}" placeholder="HX…" autocomplete="off">
                <span class="crm-help">{{ __('Fill the one for the connection you use, or both.') }}</span></div>
        </div>
        <label class="d-flex align-items-center mb-3" style="gap: 8px"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> {{ __('In use') }}</label>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
    </form>
</div>
<script>
    $(function () {
        $('.wt-field').on('click', function (e) {
            e.preventDefault();
            var box = document.getElementById('wt-body'), add = '{' + $(this).data('f') + '}', at = box.selectionStart;
            box.value = box.value.slice(0, at) + add + box.value.slice(at);
            box.focus(); box.selectionStart = box.selectionEnd = at + add.length;
        });
    });
</script>
