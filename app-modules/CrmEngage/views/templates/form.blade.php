@include('crm::partials.styles')
@php $t = $template; $url = $t->id ? route('crm.templates.update', $t->id) : route('crm.templates.store'); @endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $t->id ? __('Edit template') : __('Add template') }}</h4></div>
    <form id="eg-template-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ $url }}')">
        @csrf
        @if ($t->id)<input type="hidden" name="_method" value="PUT">@endif
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="tp-channel">{{ __('Channel') }} <sup>*</sup></label>
                <select name="channel" id="tp-channel" class="form-control">
                    <option value="whatsapp" @selected($t->channel === 'whatsapp')>{{ __('WhatsApp') }}</option>
                    <option value="email" @selected($t->channel === 'email')>{{ __('app.email') }}</option>
                </select>
            </div>
            <div class="col-md-5 form-group">
                <label for="tp-name">{{ __('Name') }} <sup>*</sup></label>
                <input type="text" name="name" id="tp-name" class="form-control" maxlength="100" value="{{ $t->name }}" placeholder="{{ __('e.g. Introduction') }}">
            </div>
            <div class="col-md-3 form-group">
                <label for="tp-line">{{ __('Service line') }}</label>
                <select name="service_line" id="tp-line" class="form-control">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($lines as $k => $v)<option value="{{ $k }}" @selected($t->service_line === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 form-group" id="tp-subject-row" @if ($t->channel !== 'email') style="display: none" @endif>
                <label for="tp-subject">{{ __('Subject') }} <sup>*</sup></label>
                <input type="text" name="subject" id="tp-subject" class="form-control" maxlength="191" value="{{ $t->subject }}">
            </div>
            <div class="col-12 form-group">
                <label for="tp-body">{{ __('Message') }} <sup>*</sup></label>
                <textarea name="body" id="tp-body" class="form-control" rows="8">{{ $t->body }}</textarea>
                <span class="crm-help">{{ __('Fields (click to add):') }}
                    @foreach ($fields as $k => $label)<a href="#" class="tp-field mr-2" data-f="{{ $k }}" title="{{ __t($label) }}">{{ '{' . $k . '}' }}</a>@endforeach
                </span>
            </div>
            <div class="col-12 form-group">
                <label class="d-flex align-items-center" style="gap: 8px"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> {{ __('In use') }}</label>
            </div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
    </form>
</div>
<script>
    $(function () {
        $('#tp-channel').on('change', function () { $('#tp-subject-row').toggle(this.value === 'email'); });
        $('.tp-field').on('click', function (e) {
            e.preventDefault();
            var box = document.getElementById('tp-body'), add = '{' + $(this).data('f') + '}', at = box.selectionStart || box.value.length;
            box.value = box.value.slice(0, at) + add + box.value.slice(at);
            box.focus(); box.selectionStart = box.selectionEnd = at + add.length;
        });
    });
</script>
