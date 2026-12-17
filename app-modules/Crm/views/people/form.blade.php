@include('crm::partials.styles')
@php
    use AppModules\Crm\Services\Contacts;
    use AppModules\Crm\Support\Options;
    $c = $contact;
    $val = fn ($k) => $c->$k ?? '';
    $roles = array_filter(explode(',', (string) ($c->contact_roles ?? '')));
    $url = $c->id ? route('crm.people.update', $c->id) : route('crm.people.store');
    $input = fn ($name, $label, $col = 4, $type = 'text', $extra = '') => new \Illuminate\Support\HtmlString('<div class="col-md-' . $col . ' form-group"><label>' . e($label) . '</label><input type="' . $type . '" name="' . $name . '" class="form-control" value="'
        . e($c->$name ?? '') . '" ' . $extra . '></div>');
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $c->id ? $c->contact_name : __('Add contact') }}</h4>@if ($c->id)<span class="crm-code">{{ Contacts::number((int) $c->id) }}</span>@endif</div>
    @if ($work && ($c->contact_status ?? '') === 'left' && $canEdit)
        <div class="crm-warn mb-3">{{ __('This person left but is still named on :v1 open item(s).', ['v1' => count($work)]) }} <a href="{{ route('crm.people.replace', $c->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Choose who takes over') }}</a></div>
    @endif
    <form id="crm-person-form" class="crm-form" onsubmit="event.preventDefault(); crmPersonSave(this, event)">
        @csrf
        <fieldset @disabled(!$canEdit)>
            <div class="crm-section">{{ __('Person') }}</div>
            <div class="row">
                <div class="col-md-2 form-group"><label>{{ __('Salutation') }}</label><select name="salutation" class="form-control select-picker"><option value="">--</option>
                    @foreach (Options::choices('salutation') as $k => $v)<option value="{{ $k }}" @selected($val('salutation') === $k)>{{ $v }}</option>@endforeach</select></div>
                {{ $input('first_name', __('First name'), 5, 'text', 'maxlength="100"') }}
                <div class="col-md-5 form-group"><label>{{ __('Last name') }} <sup>*</sup></label><input type="text" name="last_name" class="form-control" maxlength="100" value="{{ $val('last_name') }}"></div>
                <div class="col-md-6 form-group"><label>{{ __('Account') }} <sup>*</sup></label><select name="user_id" id="cp-account" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('Choose') }}</option>
                    @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((int) $val('user_id') === (int) $a->user_id)>{{ $a->company_name ?: $a->name }}{{ $a->client_code ? ' (' . $a->client_code . ')' : '' }}</option>@endforeach</select></div>
                <div class="col-md-6 form-group"><label>{{ __('Consultant firm') }}</label><select name="vendor_firm_id" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">--</option>
                    @foreach ($firms as $f)<option value="{{ $f->user_id }}" @selected((int) $val('vendor_firm_id') === (int) $f->user_id)>{{ $f->company_name }}</option>@endforeach</select>
                    <span class="crm-help">{{ __('When the person works for a consultant of the account.') }}</span></div>
                {{ $input('title', __('Title'), 6, 'text', 'maxlength="191"') }}
                {{ $input('department', __('Division / section'), 6, 'text', 'maxlength="120"') }}
                <div class="col-md-6 form-group"><label>{{ __('Role') }}</label><select name="contact_roles[]" class="form-control select-picker" multiple title="{{ __('Choose') }}">
                    @foreach (Options::choices('contact_role') as $k => $v)<option value="{{ $k }}" @selected(in_array($k, $roles, true))>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-6 form-group"><label>{{ __('Reports to') }}</label><select name="reports_to_id" id="cp-boss" class="form-control" data-now="{{ (int) $val('reports_to_id') }}"><option value="">--</option></select></div>
            </div>
            <div class="crm-section">{{ __('How to reach them') }}</div>
            <div class="row">
                {{ $input('email', __('E-mail'), 6, 'email') }}
                {{ $input('email2', __('Second e-mail'), 6, 'email') }}
                {{ $input('phone', __('Phone')) }}
                {{ $input('mobile', __('Mobile')) }}
                {{ $input('other_phone', __('Other phone')) }}
                {{ $input('assistant_name', __('Assistant')) }}
                {{ $input('assistant_phone', __('Assistant\'s phone')) }}
                <div class="col-md-4 form-group"><label>{{ __('Prefers') }}</label><select name="preferred_contact" class="form-control select-picker"><option value="">--</option>
                    @foreach (Options::choices('preferred_contact') as $k => $v)<option value="{{ $k }}" @selected($val('preferred_contact') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-6 form-group"><label>{{ __('Mailing address') }}</label><textarea name="address" class="form-control" rows="2">{{ $val('address') }}</textarea></div>
                <div class="col-md-6 form-group"><label>{{ __('Other address') }} <a href="#" class="f-12" onclick="event.preventDefault(); var f = $(this).closest('form'); f.find('[name=other_address]').val(f.find('[name=address]').val())">{{ __('Copy the mailing address') }}</a></label><textarea name="other_address" class="form-control" rows="2">{{ $val('other_address') }}</textarea></div>
                <div class="col-12 form-group"><div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="cp-opt" name="email_opt_out" value="1" @checked($val('email_opt_out'))><label class="custom-control-label" for="cp-opt">{{ __('No e-mails to this person (opted out)') }}</label></div></div>
            </div>
            <div class="crm-section">{{ __('Ownership') }}</div>
            <div class="row">
                <div class="col-md-4 form-group"><label>{{ __('Contact owner') }} <sup>*</sup></label><select name="owner_id" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('Choose') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $val('owner_id') === (int) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>{{ __('Lead source') }}</label><select name="lead_source" class="form-control select-picker"><option value="">--</option>
                    @foreach (Options::choices('lead_source') as $k => $v)<option value="{{ $k }}" @selected($val('lead_source') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>{{ __('Status') }}</label><select name="contact_status" class="form-control select-picker">
                    @foreach (Contacts::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($val('contact_status') ?: 'active') === $k)>{{ __t($v) }}</option>@endforeach</select></div>
                <div class="col-12 form-group"><label>{{ __('Description') }}</label><textarea name="description" class="form-control" rows="2">{{ $val('description') }}</textarea></div>
            </div>
        </fieldset>
        @if ($canEdit)<div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
            @if (!$c->id)<button type="submit" class="btn btn-secondary rounded f-14 ml-2" data-again="1">{{ __('Save and new') }}</button>@endif</div>@endif
    </form>
</div>
<script>
    $(function () {
        $('#crm-person-form .select-picker').selectpicker();
        var people = {!! json_encode($people->map(fn ($p) => [(int) $p->id, (int) $p->user_id, $p->contact_name . ($p->title ? ' · ' . $p->title : '')])->values(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) !!};
        var fill = function () {
            var account = +$('#cp-account').val(), $s = $('#cp-boss'), now = +$s.data('now');
            $s.find('option:gt(0)').remove();
            people.filter(function (p) { return p[1] === account; }).forEach(function (p) { $s.append($('<option>').val(p[0]).text(p[2]).prop('selected', p[0] === now)); });
        };
        $('#cp-account').on('change', fill); fill();
    });
    window.crmPersonSave = function (form, event) {
        var again = event && event.submitter && $(event.submitter).data('again');
        $.easyAjax({ url: '{{ $url }}', container: '#crm-person-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#crm-person-form [type="submit"]',
            data: $(form).serialize() + (again ? '&again=1' : ''), success: function (r) { if (r.status === 'success') { r.panel ? crmReloadPanel(r.panel) : PageSwap.reload(); } } });
    };
</script>
