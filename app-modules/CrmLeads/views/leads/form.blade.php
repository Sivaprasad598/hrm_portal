@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    use AppModules\Crm\Support\Options;
    use AppModules\CrmLeads\Services\Leads;
    $l = $lead;
    $editing = (bool) $l->id;
    $val = fn ($k) => old($k, $l->{$k} ?? null);
    $sel = function ($name, $list, $label, $required = false, $extra = '') use ($val) {
        $out = '<label for="f-' . $name . '">' . e(__t($label)) . ($required ? ' <sup>*</sup>' : '') . '</label><select name="' . $name . '" id="f-' . $name . '" class="form-control select-picker" data-dropup-auto="false" data-size="8" ' . $extra . '><option value="">--</option>';
        foreach (Options::choices($list) as $k => $v) { $out .= '<option value="' . e($k) . '"' . ((string) $val($name) === (string) $k ? ' selected' : '') . '>' . e($v) . '</option>'; }
        return $out . '</select>';
    };
    $chosenLines = array_filter(explode(',', (string) ($l->service_lines ?? '')));
    $tz = company()->timezone;
@endphp
<div class="crm-panel" id="ld-form-wrap">
    @if (Route::has('crm-ai.fill'))@include('crmai::fill', ['kind' => 'lead', 'form' => '#ld-form'])@endif
    <form id="ld-form" class="crm-form pt-3" onsubmit="event.preventDefault(); ldSubmit()">
        @csrf
        @if ($editing)<input type="hidden" name="_method" value="PUT">@endif
        <input type="hidden" name="client_id" id="f-client_id" value="{{ $l->client_id ?? '' }}">

        <div class="crm-section">{{ __('Company') }}</div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="f-company_name">{{ __('Company name') }} <sup>*</sup></label>
                <input type="text" name="company_name" id="f-company_name" class="form-control ld-dup" maxlength="191" value="{{ $val('company_name') }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="f-website">{{ __('Website / domain') }}</label>
                <input type="text" name="website" id="f-website" class="form-control ld-dup" maxlength="191" value="{{ $val('website') }}" placeholder="ironline.co.nz">
            </div>
            <div class="col-12"><div id="ld-dup-box" class="crm-warn mb-3 d-none"></div></div>
            <div class="col-md-4 form-group">{!! $sel('industry', 'industry', 'Industry / sector') !!}</div>
            <div class="col-md-4 form-group">{!! $sel('client_type', 'client_type', 'Client type') !!}</div>
            <div class="col-md-2 col-6 form-group">
                <label for="f-employees_count">{{ __('Employees') }}</label>
                <input type="number" min="0" name="employees_count" id="f-employees_count" class="form-control" value="{{ $val('employees_count') }}">
            </div>
            <div class="col-md-2 col-6 form-group">
                <label for="f-annual_revenue">{{ __('Annual revenue') }}</label>
                <input type="number" min="0" step="1" name="annual_revenue" id="f-annual_revenue" class="form-control" value="{{ $val('annual_revenue') }}">
            </div>
        </div>

        <div class="crm-section">{{ __('Contact person') }}</div>
        <div class="row">
            <div class="col-md-2 col-4 form-group">{!! $sel('salutation', 'salutation', 'Title') !!}</div>
            <div class="col-md-4 col-8 form-group">
                <label for="f-first_name">{{ __('First name') }}</label>
                <input type="text" name="first_name" id="f-first_name" class="form-control" maxlength="100" value="{{ $val('first_name') }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="f-last_name">{{ __('Last name') }} <sup>*</sup></label>
                <input type="text" name="last_name" id="f-last_name" class="form-control" maxlength="100" value="{{ $val('last_name') }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="f-title">{{ __('Designation') }}</label>
                <input type="text" name="title" id="f-title" class="form-control" maxlength="120" value="{{ $val('title') }}">
            </div>
            <div class="col-md-6 form-group">{!! $sel('contact_role', 'contact_role', 'Contact role') !!}</div>
            <div class="col-md-6 form-group">
                <label for="f-email">{{ __('app.email') }}</label>
                <input type="email" name="email" id="f-email" class="form-control ld-dup" maxlength="191" value="{{ $val('email') }}">
                <span class="crm-help">{{ __('Email or phone is required.') }}</span>
            </div>
            <div class="col-md-6 form-group">
                <label for="f-email2">{{ __('Secondary email') }}</label>
                <input type="email" name="email2" id="f-email2" class="form-control" maxlength="191" value="{{ $val('email2') }}">
            </div>
            <div class="col-md-4 form-group">
                <label for="f-mobile">{{ __('Mobile') }}</label>
                <input type="text" name="mobile" id="f-mobile" class="form-control ld-dup" maxlength="30" value="{{ $val('mobile') }}" placeholder="+91 98480 00000">
            </div>
            <div class="col-md-4 form-group">
                <label for="f-phone">{{ __('Phone') }}</label>
                <input type="text" name="phone" id="f-phone" class="form-control ld-dup" maxlength="30" value="{{ $val('phone') }}">
            </div>
            <div class="col-md-4 form-group">{!! $sel('preferred_contact', 'preferred_contact', 'Preferred contact') !!}</div>
        </div>

        <div class="crm-section">{{ __('Address') }}</div>
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="f-country_id">{{ __('Country') }} <sup>*</sup></label>
                <select name="country_id" id="f-country_id" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                    <option value="">--</option>
                    @foreach ($countries as $c)<option value="{{ $c->id }}" data-iso="{{ $c->iso ?? '' }}" @selected((int) $val('country_id') === (int) $c->id)>{{ ucwords(strtolower($c->name)) }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4 form-group"><label for="f-state">{{ __('State') }}</label><input type="text" name="state" id="f-state" class="form-control" maxlength="120" value="{{ $val('state') }}"></div>
            <div class="col-md-4 form-group"><label for="f-city">{{ __('City') }}</label><input type="text" name="city" id="f-city" class="form-control" maxlength="120" value="{{ $val('city') }}"></div>
            <div class="col-md-8 form-group"><label for="f-street">{{ __('Street') }}</label><input type="text" name="street" id="f-street" class="form-control" maxlength="255" value="{{ $val('street') }}"></div>
            <div class="col-md-4 form-group"><label for="f-postcode">{{ __('Postcode') }}</label><input type="text" name="postcode" id="f-postcode" class="form-control" maxlength="20" value="{{ $val('postcode') }}"></div>
            <div class="col-md-4 col-6 form-group"><label for="f-latitude">{{ __('Latitude') }}</label><input type="number" step="0.0000001" name="latitude" id="f-latitude" class="form-control" value="{{ $val('latitude') }}"></div>
            <div class="col-md-4 col-6 form-group"><label for="f-longitude">{{ __('Longitude') }}</label><input type="number" step="0.0000001" name="longitude" id="f-longitude" class="form-control" value="{{ $val('longitude') }}"></div>
            @include('crm::partials.places', ['places' => ['street' => 'f-street', 'city' => 'f-city', 'state' => 'f-state', 'postcode' => 'f-postcode', 'country' => 'f-country_id', 'lat' => 'f-latitude', 'lng' => 'f-longitude']])
        </div>

        <div class="crm-section">{{ __('Interest') }}</div>
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="f-service_line">{{ __('Service line') }} <sup>*</sup></label>
                <select name="service_line" id="f-service_line" class="form-control select-picker" data-dropup-auto="false">
                    <option value="">--</option>
                    @foreach (Leads::lines() as $k => $v)<option value="{{ $k }}" @selected($val('service_line') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-8 form-group" id="ld-lines-wrap" style="{{ $val('service_line') === 'multiple' ? '' : 'display:none' }}">
                <label for="f-service_lines">{{ __('Which lines') }} <sup>*</sup></label>
                <select name="service_lines[]" id="f-service_lines" class="form-control select-picker" multiple title="--" data-dropup-auto="false">
                    @foreach (Options::choices('service_line') as $k => $v)<option value="{{ $k }}" @selected(in_array($k, $chosenLines, true))>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4 form-group">{!! $sel('source', 'lead_source', 'Lead source', true) !!}</div>
            <div class="col-md-4 form-group">
                <label for="f-campaign">{{ __('Campaign') }}</label>
                <input type="text" name="campaign" id="f-campaign" class="form-control" maxlength="191" value="{{ $val('campaign') }}">
            </div>
            <div class="col-12 form-group">
                <label for="f-trigger">{{ __('Trigger / buying signal') }}</label>
                <textarea name="trigger" id="f-trigger" class="form-control" rows="2" placeholder="{{ __('What makes them buy now? Needed to qualify.') }}">{{ $val('trigger') }}</textarea>
            </div>
        </div>

        <div class="crm-section">{{ __('Decision') }}</div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="f-decision_maker_name">{{ __('Decision maker') }}</label>
                <input type="text" name="decision_maker_name" id="f-decision_maker_name" class="form-control" maxlength="150" value="{{ $val('decision_maker_name') }}" placeholder="{{ __('e.g. Project Director') }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="f-decision_maker_title">{{ __('Decision maker designation') }}</label>
                <input type="text" name="decision_maker_title" id="f-decision_maker_title" class="form-control" maxlength="150" value="{{ $val('decision_maker_title') }}">
            </div>
            <div class="col-md-4 form-group">{!! $sel('budget_status', 'budget_status', 'Budget status') !!}</div>
            <div class="col-md-4 form-group">{!! $sel('procurement_type', 'procurement_type', 'Procurement type') !!}</div>
            <div class="col-md-4 form-group">
                <label for="f-expected_decision_date">{{ __('Expected decision date') }}</label>
                <input type="date" name="expected_decision_date" id="f-expected_decision_date" class="form-control" value="{{ $val('expected_decision_date') }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="f-competitor">{{ __('Competitor / incumbent') }}</label>
                <input type="text" name="competitor" id="f-competitor" class="form-control" maxlength="191" value="{{ $val('competitor') }}">
            </div>
        </div>

        <div class="crm-section">{{ __('Qualification') }}</div>
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="f-estimated_value">{{ __('Estimated value') }}</label>
                <input type="number" min="0" step="0.01" name="estimated_value" id="f-estimated_value" class="form-control" value="{{ $val('estimated_value') }}">
            </div>
            <div class="col-md-2 col-6 form-group">{!! $sel('currency', 'currency', 'Currency') !!}</div>
            <div class="col-md-3 col-6 form-group">{!! $sel('expected_timeline', 'expected_timeline', 'Expected timeline') !!}</div>
            <div class="col-md-3 form-group">{!! $sel('rating', 'lead_rating', 'Rating') !!}</div>
        </div>

        <div class="crm-section">{{ __('Ownership and follow-up') }}</div>
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="f-owner_id">{{ __('Lead owner') }} <sup>*</sup></label>
                <select name="owner_id" id="f-owner_id" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false" @disabled(!$isManager && $editing && (int) $l->owner_id !== (int) user()->id)>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $val('owner_id') === (int) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
                @if (!$isManager && $editing && (int) $l->owner_id !== (int) user()->id)
                    <input type="hidden" name="owner_id" value="{{ $l->owner_id }}">
                    <span class="crm-help">{{ __('Only a Sales Manager changes the owner.') }}</span>
                @endif
            </div>
            <div class="col-md-5 form-group">
                <label for="f-next_action">{{ __('Next action') }} <sup>*</sup></label>
                <input type="text" name="next_action" id="f-next_action" class="form-control" maxlength="191" value="{{ $val('next_action') }}" placeholder="{{ __('e.g. Intro call') }}">
            </div>
            <div class="col-md-3 form-group">
                <label for="f-next_action_date">{{ __('Next follow-up') }} <sup>*</sup></label>
                <input type="date" name="next_action_date" id="f-next_action_date" class="form-control" value="{{ $val('next_action_date') ?: now($tz)->addDay()->toDateString() }}">
            </div>
            <div class="col-md-4 form-group">
                <label for="f-preferred_meeting_date">{{ __('Preferred meeting date') }}</label>
                <input type="date" name="preferred_meeting_date" id="f-preferred_meeting_date" class="form-control" value="{{ $val('preferred_meeting_date') }}">
            </div>
            <div class="col-md-8 form-group">
                <label class="d-flex align-items-center mt-4" style="gap: 8px"><input type="checkbox" name="email_opt_out" value="1" @checked($val('email_opt_out'))> {{ __('Email opt-out (no bulk email)') }}</label>
            </div>
            <div class="col-12 form-group">
                <label for="f-description">{{ __('Description') }}</label>
                <textarea name="description" id="f-description" class="form-control" rows="3">{{ $val('description') }}</textarea>
            </div>
        </div>

        <div class="crm-section">{{ __('Requirements') }}</div>
        <p class="crm-muted" id="ld-q-none">{{ __('Choose the service line to see its questions.') }}</p>
        @foreach ($questions as $line => $qs)
            <div class="ld-q-line" data-line="{{ $line }}" style="display: none">
                <h6>{{ Options::show('service_line', $line) }} {{ __('requirements') }}</h6>
                <div class="row">
                    @foreach ($qs as $key => [$label, $type, $options, $gate])
                        @php $name = "answers[$line][$key]"; $a = $answers[$line][$key] ?? null; @endphp
                        <div class="{{ in_array($type, ['long', 'multi'], true) ? 'col-12' : 'col-md-6' }} form-group">
                            <label>{{ __t($label) }}@if ($gate)<span class="ld-gate" title="{{ __('Needed before the opportunity moves past Discover') }}">{{ __('needed later') }}</span>@endif</label>
                            @switch($type)
                                @case('long')<textarea name="{{ $name }}" class="form-control" rows="2">{{ $a }}</textarea>@break
                                @case('number')<input type="number" step="any" name="{{ $name }}" class="form-control" value="{{ $a }}">@break
                                @case('date')<input type="date" name="{{ $name }}" class="form-control" value="{{ $a }}">@break
                                @case('bool')
                                    <select name="{{ $name }}" class="form-control"><option value="">--</option><option value="1" @selected($a === '1')>{{ __('Yes') }}</option><option value="0" @selected($a === '0')>{{ __('No') }}</option></select>
                                    @break
                                @case('select')
                                    <select name="{{ $name }}" class="form-control select-picker" data-dropup-auto="false" data-size="8"><option value="">--</option>
                                        @foreach ($options as $o)<option value="{{ $o }}" @selected($a === $o)>{{ __t($o) }}</option>@endforeach</select>
                                    @break
                                @case('multi')
                                    <select name="{{ $name }}[]" class="form-control select-picker" multiple title="--" data-dropup-auto="false" data-size="8" data-selected-text-format="count > 4">
                                        @foreach ($options as $o)<option value="{{ $o }}" @selected(in_array($o, (array) $a, true))>{{ __t($o) }}</option>@endforeach</select>
                                    @break
                                @default<input type="text" name="{{ $name }}" class="form-control" maxlength="255" value="{{ $a }}">
                            @endswitch
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="form-group d-none" id="ld-dup-reason-wrap">
            <label for="f-duplicate_reason">{{ __('Possible duplicate: why save it anyway?') }} <sup>*</sup></label>
            <input type="text" name="duplicate_reason" id="f-duplicate_reason" class="form-control" maxlength="200" placeholder="{{ __('e.g. Different division of the same group') }}">
        </div>

        <div class="crm-actions">
            <button type="submit" class="btn btn-primary rounded f-14" id="ld-save"><i class="fa fa-check mr-1"></i>{{ $editing ? __('Save') : __('Add lead') }}</button>
        </div>
    </form>
</div>
<script>
    $(function () {
        var wrap = $('#ld-form-wrap');
        wrap.find('.select-picker').selectpicker();

        function lines() {
            var v = $('#f-service_line').val();
            return v === 'multiple' ? ($('#f-service_lines').val() || []) : (v ? [v] : []);
        }
        function showLines() {
            var chosen = lines();
            $('#ld-lines-wrap').toggle($('#f-service_line').val() === 'multiple');
            wrap.find('.ld-q-line').each(function () { $(this).toggle(chosen.indexOf($(this).data('line')) !== -1); });
            $('#ld-q-none').toggle(chosen.length === 0);
        }
        $('#f-service_line, #f-service_lines').on('change', showLines);
        showLines();

        // duplicates, as you type (leaving a field)
        wrap.on('change', '.ld-dup', function () {
            $.post('{{ route('crm.leads.check') }}', { _token: '{{ csrf_token() }}', lead_id: @json($l->id),
                email: $('#f-email').val(), email2: $('#f-email2').val(), phone: $('#f-phone').val(), mobile: $('#f-mobile').val(),
                company_name: $('#f-company_name').val(), website: $('#f-website').val() })
                .done(function (r) {
                    var box = $('#ld-dup-box'), html = [];
                    if (r.block) { html.push('<b>Cannot save:</b> ' + $('<div>').text(r.block).html()); }
                    (r.warnings || []).forEach(function (w) { html.push('<i class="fa fa-clone mr-1"></i>' + $('<div>').text(w).html()); });
                    if (r.account) {
                        html.push('<i class="fa fa-building mr-1"></i>Existing account: <b>' + $('<div>').text(r.account.name).html() + '</b>'
                            + (r.account.code ? ' (' + $('<div>').text(r.account.code).html() + ')' : '') + ' - the lead will be linked to it.');
                        $('#f-client_id').val(r.account.id);
                    }
                    box.html(html.join('<br>')).toggleClass('d-none', html.length === 0);
                });
        });

        window.ldSubmit = function () {
            $.easyAjax({
                url: @json($editing ? route('crm.leads.update', $l->id) : route('crm.leads.store')),
                container: '#ld-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#ld-save',
                data: $('#ld-form').serialize(),
                success: function (r) {
                    if (r.status !== 'success') { return; }
                    @if ($editing) crmReloadPanel(@json(route('crm.leads.show', $l->id))); @else PageSwap.reload(); @endif
                },
                error: function (x) {
                    if (x.responseJSON && x.responseJSON.duplicates) {
                        $('#ld-dup-reason-wrap').removeClass('d-none');
                        $('#ld-dup-box').html(x.responseJSON.duplicates.map(function (w) { return '<i class="fa fa-clone mr-1"></i>' + $('<div>').text(w).html(); }).join('<br>')).removeClass('d-none');
                        $('#f-duplicate_reason').focus();
                    }
                }
            });
        };
    });
</script>
