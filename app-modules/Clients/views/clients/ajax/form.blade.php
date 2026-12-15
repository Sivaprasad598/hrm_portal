{{-- Add / Edit Client (one form for both, 2026-12-08): Contact, Company, Address, Portal access.
     Country -> State -> City -> Postal code from geo_* (ClientGeoController); addresses with Google Places
     autocomplete (Settings -> Map key). Field names are those ClientController@store / @update read.
     $mode: 'create' | 'edit'; $client (edit), $lead (create from a lead). --}}
@php
    $editing = ($mode ?? 'create') === 'edit';
    $d = $editing ? $client->clientDetails : null;
    $addPermission = user()->permission('add_clients');
    // Categories: anyone who can add clients may add and manage them (2026-12-08)
    $canManageCategories = user()->permission('manage_client_category') == 'all' || in_array($addPermission, ['all', 'added', 'owned', 'both']);
    $addClientNotePermission = user()->permission('add_client_note');
    $canNote = !$editing && in_array($addClientNotePermission, ['all', 'added', 'both']);
    $val = fn ($field, $leadField = null) => $editing ? ($d->{$field} ?? '') : ($lead->{$leadField ?? $field} ?? '');
    $countryId = $editing ? $client->country_id : (isset($lead) ? optional($countries->firstWhere('nicename', $lead->country))->id : optional($countries->firstWhere('iso', 'IN'))->id);
    $phoneCode = $editing ? $client->country_phonecode : optional($countries->firstWhere('id', $countryId))->phonecode;
    $mapKey = global_setting()->google_map_key ?? null;
@endphp

<link rel="stylesheet" href="{{ asset('vendor/css/dropzone.min.css') }}">
<style>
    .cf-wrap { background: #f6f7f9; }
    .cf-head { display: flex; align-items: center; justify-content: space-between; padding: 18px 24px; background: #fff; border-bottom: 1px solid #eaecf0; }
    .cf-head h4 { margin: 0; font-size: 18px; font-weight: 600; color: #101828; }
    .cf-head p { margin: 2px 0 0; font-size: 12.5px; color: #667085; }
    .cf-body { padding: 20px 24px 8px; }
    .cf-card { background: #fff; border: 1px solid #eaecf0; border-radius: 12px; margin-bottom: 16px; }
    .cf-card > .cf-title { display: flex; align-items: center; gap: 10px; padding: 14px 20px; border-bottom: 1px solid #f2f4f7; }
    .cf-ico { width: 32px; height: 32px; flex: none; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;
        background: #fdf1ec; color: var(--epic-blue, #cb6b4f); font-size: 14px; }
    .cf-card > .cf-title b { font-size: 14.5px; color: #101828; font-weight: 600; }
    .cf-card > .cf-title small { display: block; font-size: 12px; color: #98a2b3; font-weight: 400; }
    .cf-card > .cf-in { padding: 4px 20px 14px; }
    .cf-card .form-group { margin-bottom: 12px !important; }
    .cf-card label { font-size: 13px !important; color: #344054 !important; font-weight: 500; }
    .cf-card .form-control, .cf-card .bootstrap-select > .btn { min-height: 38px; border-radius: 8px !important; }
    .cf-hint { font-size: 11.5px; color: #98a2b3; margin-top: 4px; }
    .cf-addr-search { position: relative; }
    .cf-addr-search > .cf-search-ico { position: absolute !important; left: 12px; top: 50%; transform: translateY(-50%); color: #98a2b3; font-size: 13px; pointer-events: none; z-index: 2; }
    .cf-addr-search > input { padding-left: 34px !important; }
    .cf-link { font-size: 12px; color: var(--epic-blue, #cb6b4f); cursor: pointer; }
    .cf-cat-btns .btn { height: 38px; padding: 0 10px; font-size: 12.5px; }
    .cf-foot { position: sticky; bottom: 0; z-index: 5; background: #fff; border-top: 1px solid #eaecf0; padding: 14px 24px; display: flex; gap: 10px; align-items: center; }
    .pac-container { z-index: 20000 !important; }   /* Google suggestions over the side panel */
</style>

<div class="row">
    <div class="col-sm-12">
        <x-form id="{{ $editing ? 'save-data-form' : 'save-client-data-form' }}" :method="$editing ? 'PUT' : 'POST'">
            <div class="cf-wrap add-client">
                <div class="cf-head">
                    <div>
                        <h4>{{ $editing ? __('Edit client') : __('Add client') }}</h4>
                        <p>{{ $editing ? $client->name . ($d?->company_name ? ' · ' . $d->company_name : '') : __('Contact person, company, address and portal access') }}</p>
                    </div>
                </div>

                @if (!$editing && isset($lead->id)) <input type="hidden" name="lead" value="{{ $lead->id }}"> @endif
                {{-- The language is not asked any more: the client's own, else the company's --}}
                <input type="hidden" name="locale" value="{{ $editing ? ($client->locale ?: (company()->locale ?? 'en')) : (company()->locale ?? 'en') }}">

                <div class="cf-body">
                    {{-- 1. Contact person --}}
                    <div class="cf-card">
                        <div class="cf-title"><span class="cf-ico"><i class="fa fa-user"></i></span><div><b>{{ __('Contact person') }}</b><small>{{ __('Who you deal with at the client') }}</small></div></div>
                        <div class="cf-in row">
                            <div class="col-lg-9">
                                <div class="row">
                                    <div class="col-md-3">
                                        <x-forms.select fieldId="salutation" fieldName="salutation" :fieldLabel="__('modules.client.salutation')">
                                            <option value="">--</option>
                                            @foreach ($salutations as $salutation)
                                                <option value="{{ $salutation->value }}" @selected($editing ? $client->salutation == $salutation : (isset($lead) && $salutation == $lead->salutation))>{{ $salutation->label() }}</option>
                                            @endforeach
                                        </x-forms.select>
                                    </div>
                                    <div class="col-md-5">
                                        <x-forms.text fieldId="name" :fieldLabel="__('modules.client.clientName')" fieldName="name" fieldRequired="true"
                                            :fieldPlaceholder="__('placeholders.name')" :fieldValue="$editing ? $client->name : ($lead->client_name ?? '')"></x-forms.text>
                                    </div>
                                    <div class="col-md-4">
                                        <x-forms.select fieldId="gender" :fieldLabel="__('modules.employees.gender')" fieldName="gender">
                                            @foreach (['male' => __('app.male'), 'female' => __('app.female'), 'others' => __('app.others')] as $g => $gl)
                                                <option value="{{ $g }}" @selected($editing && $client->gender == $g)>{{ $gl }}</option>
                                            @endforeach
                                        </x-forms.select>
                                    </div>
                                    <div class="col-md-6">
                                        <x-forms.email fieldId="email" :fieldLabel="__('app.email')" fieldName="email" :popover="__('modules.client.emailNote')"
                                            :fieldPlaceholder="__('placeholders.email')" :fieldValue="$editing ? $client->email : ($lead->client_email ?? '')"></x-forms.email>
                                    </div>
                                    <div class="col-md-6">
                                        <x-forms.label class="my-3" fieldId="mobile" :fieldLabel="__('app.mobile')"></x-forms.label>
                                        <x-forms.input-group style="margin-top:-4px">
                                            <x-forms.select fieldId="country_phonecode" fieldName="country_phonecode" search="true">
                                                @foreach ($countries as $item)
                                                    <option data-tokens="{{ $item->name }}" data-country-iso="{{ $item->iso }}" data-content="{{ $item->flagSpanCountryCode() }}"
                                                        @selected($phoneCode == $item->phonecode && $item->id == $countryId) value="{{ $item->phonecode }}">{{ $item->phonecode }}</option>
                                                @endforeach
                                            </x-forms.select>
                                            <input type="tel" class="form-control height-35 f-14" placeholder="@lang('placeholders.mobile')" name="mobile" id="mobile"
                                                value="{{ $editing ? $client->mobile : ($lead->mobile ?? '') }}">
                                        </x-forms.input-group>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-3">
                                <x-forms.file allowedFileExtensions="png jpg jpeg svg bmp" class="mr-0 cropper" :fieldLabel="__('modules.profile.profilePicture')"
                                    fieldName="image" fieldId="image" fieldHeight="119" :fieldValue="$editing ? $client->image_url : null"
                                    :popover="__('messages.fileFormat.ImageFile')" />
                            </div>
                        </div>
                    </div>

                    {{-- 2. Company --}}
                    <div class="cf-card">
                        <div class="cf-title"><span class="cf-ico"><i class="fa fa-building"></i></span><div><b>{{ __('Company') }}</b><small>{{ __('Billing name, tax details and category') }}</small></div></div>
                        <div class="cf-in row">
                            <div class="col-md-6">
                                <x-forms.text fieldId="company_name" :fieldLabel="__('modules.client.companyName')" fieldName="company_name"
                                    :fieldPlaceholder="__('placeholders.company')" :fieldValue="$val('company_name')"></x-forms.text>
                            </div>
                            <div class="col-md-6">
                                <x-forms.text fieldId="website" :fieldLabel="__('modules.client.website')" fieldName="website"
                                    :fieldPlaceholder="__('placeholders.website')" :fieldValue="$val('website')"></x-forms.text>
                            </div>
                            <div class="col-md-4">
                                <x-forms.text fieldId="tax_name" :fieldLabel="__('app.taxName')" fieldName="tax_name"
                                    :fieldPlaceholder="__('placeholders.gst/vat')" :fieldValue="$editing ? ($d->tax_name ?? '') : ''"></x-forms.text>
                            </div>
                            <div class="col-md-4">
                                <x-forms.text fieldId="gst_number" :fieldLabel="__('app.gstNumber')" fieldName="gst_number"
                                    :fieldPlaceholder="__('placeholders.gstNumber')" :fieldValue="$editing ? ($d->gst_number ?? '') : ''"></x-forms.text>
                            </div>
                            <div class="col-md-4">
                                <x-forms.text fieldId="office" :fieldLabel="__('modules.client.officePhoneNumber')" fieldName="office"
                                    :fieldPlaceholder="__('placeholders.mobileWithPlus')" :fieldValue="$val('office')"></x-forms.text>
                            </div>
                            <div class="col-md-6">
                                <x-forms.label class="mt-3" fieldId="category_id" :fieldLabel="__('modules.client.clientCategory')"></x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="category_id" id="category_id" data-live-search="true">
                                        <option value="">--</option>
                                        @foreach ($categories as $category)
                                            <option value="{{ $category->id }}" @selected($editing ? ($d->category_id ?? null) == $category->id : (isset($lead) && $lead->category_id == $category->id))>{{ $category->category_name }}</option>
                                        @endforeach
                                    </select>
                                    @if ($canManageCategories)
                                        <x-slot name="append">
                                            <button id="addClientCategory" type="button" class="btn btn-outline-secondary border-grey" data-toggle="tooltip"
                                                data-original-title="{{ __('Add, rename or delete client categories') }}"><i class="fa fa-plus mr-1"></i>{{ __('Add / view') }}</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>
                            <div class="col-md-6">
                                <x-forms.label class="mt-3" fieldId="sub_category_id" :fieldLabel="__('modules.client.clientSubCategory')"></x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="sub_category_id" id="sub_category_id" data-live-search="true">
                                        <option value="">--</option>
                                    </select>
                                    @if ($canManageCategories)
                                        <x-slot name="append">
                                            <button id="addClientSubCategory" type="button" class="btn btn-outline-secondary border-grey" data-toggle="tooltip"
                                                data-original-title="{{ __('Add, rename or delete client sub categories') }}"><i class="fa fa-plus mr-1"></i>{{ __('Add / view') }}</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>
                            <div class="col-12">
                                <x-forms.file allowedFileExtensions="png jpg jpeg svg bmp" class="mr-0" :fieldLabel="__('modules.contracts.companyLogo')"
                                    fieldName="company_logo" fieldId="company_logo" :fieldValue="$editing ? ($d->image_url ?? null) : company()->logo_url"
                                    :popover="__('messages.fileFormat.ImageFile')" fieldHeight="90" />
                            </div>
                        </div>
                    </div>

                    {{-- 3. Address --}}
                    <div class="cf-card">
                        <div class="cf-title"><span class="cf-ico"><i class="fa fa-map-marker-alt"></i></span><div><b>{{ __('Address') }}</b><small>{{ __('Search the address, or pick Country → State → City → Postal code') }}</small></div></div>
                        <div class="cf-in row">
                            <div class="col-md-6 col-lg-3">
                                <x-forms.select fieldId="country" :fieldLabel="__('app.country')" fieldName="country" search="true">
                                    <option value="">--</option>
                                    @foreach ($countries as $item)
                                        <option data-tokens="{{ $item->iso3 }}" data-phonecode="{{ $item->phonecode }}" data-iso="{{ $item->iso }}"
                                            data-content="<span class='flag-icon flag-icon-{{ strtolower($item->iso) }} flag-icon-squared'></span> {{ $item->nicename }}"
                                            @selected($item->id == $countryId) value="{{ $item->id }}">{{ $item->nicename }}</option>
                                    @endforeach
                                </x-forms.select>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <x-forms.label class="mt-3" fieldId="state_select" :fieldLabel="__('modules.stripeCustomerAddress.state')"></x-forms.label>
                                <div class="form-group mb-0">
                                    <select id="state_select" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false" title="--"></select>
                                </div>
                                <input type="hidden" name="state" id="state" value="{{ $val('state') }}">
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <x-forms.label class="mt-3" fieldId="city_select" :fieldLabel="__('modules.stripeCustomerAddress.city')"></x-forms.label>
                                <div class="form-group mb-0">
                                    <select id="city_select" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false" title="--"></select>
                                    <input type="text" id="city_text" class="form-control d-none" placeholder="{{ __('Type the city') }}">
                                </div>
                                <input type="hidden" name="city" id="city" value="{{ $val('city') }}">
                                <div class="cf-hint"><span class="cf-link" id="city_toggle">{{ __('Not in the list? Type it') }}</span></div>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <x-forms.label class="mt-3" fieldId="postal_select" :fieldLabel="__('modules.stripeCustomerAddress.postalCode')"></x-forms.label>
                                <div class="form-group mb-0">
                                    <select id="postal_select" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false"
                                        title="--" data-live-search-placeholder="{{ __('Search code or area') }}"></select>
                                    <input type="text" id="postal_text" class="form-control d-none" placeholder="@lang('placeholders.postalCode')">
                                </div>
                                <input type="hidden" name="postal_code" id="postalCode" value="{{ $val('postal_code') }}">
                                <div class="cf-hint"><span class="cf-link" id="postal_toggle">{{ __('Not in the list? Type it') }}</span></div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-group my-3">
                                    <label for="address" class="mb-12">@lang('modules.accountSettings.companyAddress')</label>
                                    @if ($mapKey)
                                        <div class="cf-addr-search mb-2"><span class="cf-search-ico"><i class="fa fa-search"></i></span>
                                            <input type="text" id="address_search" class="form-control" placeholder="{{ __('Search the address (Google)') }}" autocomplete="off"></div>
                                    @endif
                                    <textarea name="address" id="address" rows="3" class="form-control f-14" placeholder="@lang('placeholders.address')">{{ $val('address') }}</textarea>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group my-3">
                                    <label for="shipping_address" class="mb-12 d-flex justify-content-between w-100">@lang('app.shippingAddress')
                                        <span class="cf-link font-weight-normal" id="same_as_company">{{ __('Same as company address') }}</span></label>
                                    @if ($mapKey)
                                        <div class="cf-addr-search mb-2"><span class="cf-search-ico"><i class="fa fa-search"></i></span>
                                            <input type="text" id="shipping_search" class="form-control" placeholder="{{ __('Search the address (Google)') }}" autocomplete="off"></div>
                                    @endif
                                    <textarea name="shipping_address" id="shipping_address" rows="3" class="form-control f-14" placeholder="@lang('placeholders.address')">{{ $editing ? ($d->shipping_address ?? '') : ($lead->address ?? '') }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 4. Portal access --}}
                    <div class="cf-card">
                        <div class="cf-title"><span class="cf-ico"><i class="fa fa-key"></i></span><div><b>{{ __('Portal access') }}</b><small>{{ __('Whether the client can sign in, and their emails') }}</small></div></div>
                        <div class="cf-in row">
                            <div class="col-md-4">
                                <div class="form-group my-3">
                                    <label class="mb-12 w-100">@lang('modules.client.clientCanLogin')</label>
                                    <div class="d-flex">
                                        <x-forms.radio fieldId="login-yes" :fieldLabel="__('app.yes')" fieldName="login" fieldValue="enable" :checked="$editing && $client->login == 'enable'"></x-forms.radio>
                                        <x-forms.radio fieldId="login-no" :fieldLabel="__('app.no')" fieldValue="disable" fieldName="login" :checked="!$editing || $client->login != 'enable'"></x-forms.radio>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4" id="password_box">
                                <x-forms.label class="mt-3" fieldId="password" :fieldLabel="__('app.password')" :popover="__('messages.requiredForLogin')"></x-forms.label>
                                <x-forms.input-group>
                                    <input type="password" name="password" id="password" autocomplete="new-password" class="form-control height-35 f-14">
                                    <x-slot name="preappend">
                                        <button type="button" data-toggle="tooltip" data-original-title="@lang('app.viewPassword')"
                                            class="btn btn-outline-secondary border-grey height-35 toggle-password"><i class="fa fa-eye"></i></button>
                                    </x-slot>
                                    <x-slot name="append">
                                        <button id="random_password" type="button" data-toggle="tooltip" data-original-title="@lang('modules.client.generateRandomPassword')"
                                            class="btn btn-outline-secondary border-grey height-35"><i class="fa fa-random"></i></button>
                                    </x-slot>
                                </x-forms.input-group>
                                <small class="form-text text-muted">{{ $editing ? __('modules.client.passwordUpdateNote') : __('placeholders.password') }}</small>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group my-3">
                                    <label class="mb-12 w-100">@lang('modules.emailSettings.emailNotifications')</label>
                                    <div class="d-flex">
                                        <x-forms.radio fieldId="notification-yes" :fieldLabel="__('app.yes')" fieldValue="yes" fieldName="sendMail" :checked="!$editing || $client->email_notifications"></x-forms.radio>
                                        <x-forms.radio fieldId="notification-no" :fieldLabel="__('app.no')" fieldValue="no" fieldName="sendMail" :checked="$editing && !$client->email_notifications"></x-forms.radio>
                                    </div>
                                </div>
                            </div>
                            @if ($editing)
                                <div class="col-md-4">
                                    <div class="form-group my-3">
                                        <label class="mb-12 w-100">@lang('app.status')</label>
                                        <div class="d-flex">
                                            <x-forms.radio fieldId="status-active" :fieldLabel="__('app.active')" fieldValue="active" fieldName="status" :checked="$client->status == 'active'"></x-forms.radio>
                                            <x-forms.radio fieldId="status-inactive" :fieldLabel="__('app.inactive')" fieldValue="deactive" fieldName="status" :checked="$client->status == 'deactive'"></x-forms.radio>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- No "More" card (2026-12-08): Added By is whoever is signed in (kept as it is on edit); social links
                         keep their saved values (the update only takes the fields sent). --}}
                    @if ($canNote || (function_exists('sms_setting') && sms_setting()->telegram_status))
                        <div class="cf-card">
                            <div class="cf-in row pt-2">
                                @if (function_exists('sms_setting') && sms_setting()->telegram_status)
                                    <div class="col-md-6">
                                        <x-forms.number fieldName="telegram_user_id" fieldId="telegram_user_id" :fieldValue="$editing ? $client->telegram_user_id : null"
                                            fieldLabel="<i class='fab fa-telegram'></i> sms::modules.telegramUserId" :popover="__('sms::modules.userIdInfo')" />
                                    </div>
                                @endif
                                @if ($canNote)
                                    <div class="col-md-12">
                                        <div class="form-group my-3">
                                            <x-forms.label class="my-3" fieldId="note" :fieldLabel="__('app.note')"></x-forms.label>
                                            <div id="note"></div>
                                            <textarea name="note" id="note-text" class="d-none"></textarea>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                    @if ($editing)
                        @includeIf('einvoice::form.client-edit')
                    @else
                        @includeIf('einvoice::form.client-create')
                        <input type="hidden" name="add_more" value="false" id="add_more" />
                    @endif

                    @if ($editing)
                        <x-forms.custom-field :fields="$fields" :model="$clientDetail"></x-forms.custom-field>
                    @else
                        <x-forms.custom-field :fields="$fields"></x-forms.custom-field>
                    @endif
                </div>

                <div class="cf-foot">
                    @if ($editing)
                        <x-forms.button-primary id="save-form" icon="check">@lang('app.save')</x-forms.button-primary>
                    @else
                        <x-forms.button-primary id="save-client-form" icon="check">@lang('app.save')</x-forms.button-primary>
                        <x-forms.button-secondary id="save-more-client-form" icon="check-double">@lang('app.saveAddMore')</x-forms.button-secondary>
                    @endif
                    <x-forms.button-cancel :link="route('clients.index')" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </div>
            </div>
        </x-form>
    </div>
</div>

<script>
    $(function () {
        var geo = {
            states: "{{ route('clients.geo.states', ':id') }}",
            cities: "{{ route('clients.geo.cities', ':id') }}",
            postcodes: "{{ route('clients.geo.postcodes', ':id') }}"
        };
        var esc = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
        var stateId = null, cityId = null;
        $('#state_select, #city_select, #postal_select').selectpicker();   // pickers before they are filled (the arrow, the search)

        // ---- Country -> phone code
        function syncPhoneCode() {
            var iso = $('#country').find(':selected').data('iso');
            $('#country_phonecode option').each(function () { if ($(this).data('country-iso') === iso) { $(this).prop('selected', true); } });
            $('#country_phonecode').selectpicker('refresh');
        }

        // ---- Country -> State -> City -> Postal code (names are saved, as before)
        function loadStates(wanted) {
            var country = $('#country').val();
            $('#state_select').html('');
            stateId = null;
            if (!country) { $('#state_select').selectpicker('refresh'); return $.Deferred().resolve().promise(); }
            return $.getJSON(geo.states.replace(':id', country)).then(function (rows) {
                var html = rows.map(function (r) { return '<option value="' + esc(r.name) + '" data-id="' + r.id + '">' + esc(r.name) + '</option>'; }).join('');
                if (wanted && !rows.some(function (r) { return r.name.toLowerCase() === wanted.toLowerCase(); })) {
                    html = '<option value="' + esc(wanted) + '" data-id="">' + esc(wanted) + '</option>' + html;   // a name saved before stays
                }
                $('#state_select').html(html).selectpicker('refresh');
                if (wanted) { selectByName('#state_select', wanted); }
                $('#state').val($('#state_select').val() || '');
                stateId = $('#state_select').find(':selected').data('id') || null;
            });
        }
        function loadCities(wanted) {
            $('#city_select').html('');
            cityId = null;
            if (!stateId) { $('#city_select').selectpicker('refresh'); useCityText(!!wanted, wanted); return $.Deferred().resolve().promise(); }
            return $.getJSON(geo.cities.replace(':id', stateId)).then(function (rows) {
                var html = rows.map(function (r) { return '<option value="' + esc(r.name) + '" data-id="' + r.id + '">' + esc(r.name) + '</option>'; }).join('');
                $('#city_select').html(html).selectpicker('refresh');
                if (wanted && !rows.some(function (r) { return r.name.toLowerCase() === wanted.toLowerCase(); })) {
                    useCityText(true, wanted);   // not in the list: keep it typed
                } else {
                    useCityText(false);
                    if (wanted) { selectByName('#city_select', wanted); }
                    $('#city').val($('#city_select').val() || '');
                    cityId = $('#city_select').find(':selected').data('id') || null;
                }
            });
        }
        function selectByName(sel, name) {
            var hit = $(sel).find('option').filter(function () { return this.value.toLowerCase() === String(name).toLowerCase(); }).first();
            if (hit.length) { $(sel).val(hit.val()).selectpicker('refresh'); }
        }
        function useCityText(on, value) {
            $('#city_text').toggleClass('d-none', !on).val(on ? (value || $('#city').val()) : '');
            $('#city_select').closest('.bootstrap-select').toggleClass('d-none', on);
            $('#city_toggle').text(on ? 'Pick from the list' : 'Not in the list? Type it');
            if (on) { $('#city').val($('#city_text').val()); }
        }
        function loadPostcodes() {
            var wanted = $('#postalCode').val();
            $('#postal_select').html('');
            if (!stateId) { $('#postal_select').selectpicker('refresh'); usePostalText(!!wanted, wanted); return $.Deferred().resolve().promise(); }
            return $.getJSON(geo.postcodes.replace(':id', stateId), { city: $('#city').val(), city_id: cityId || '' }).then(function (rows) {
                var html = rows.map(function (r) {
                    return '<option value="' + esc(r.code) + '" data-subtext="' + esc(r.locality || '') + '" data-tokens="' + esc(r.code + ' ' + (r.locality || '')) + '">' + esc(r.code) + '</option>';
                }).join('');
                $('#postal_select').html(html).selectpicker('refresh');
                if (wanted && !rows.some(function (r) { return r.code === wanted; })) {
                    usePostalText(true, wanted);   // a code not in the list stays typed
                } else {
                    usePostalText(false);
                    if (wanted) { $('#postal_select').val(wanted).selectpicker('refresh'); }
                }
            });
        }
        function usePostalText(on, value) {
            $('#postal_text').toggleClass('d-none', !on).val(on ? (value || $('#postalCode').val()) : '');
            $('#postal_select').closest('.bootstrap-select').toggleClass('d-none', on);
            $('#postal_toggle').text(on ? 'Pick from the list' : 'Not in the list? Type it');
            if (on) { $('#postalCode').val($('#postal_text').val()); }
        }
        $('#postal_select').on('change', function () { $('#postalCode').val(this.value || ''); });
        $('#postal_text').on('input', function () { $('#postalCode').val(this.value); });
        $('#postal_toggle').on('click', function () {
            var toText = $('#postal_text').hasClass('d-none');
            usePostalText(toText);
            if (!toText) { $('#postalCode').val($('#postal_select').val() || ''); }
        });

        $('#country').on('change', function () { syncPhoneCode(); loadStates().then(function () { loadCities(); loadPostcodes(); }); });
        $('#state_select').on('change', function () {
            $('#state').val(this.value);
            stateId = $(this).find(':selected').data('id') || null;
            $('#city').val('');
            $('#postalCode').val('');
            loadCities().then(function () { loadPostcodes(); });
        });
        $('#city_select').on('change', function () {
            $('#city').val(this.value);
            cityId = $(this).find(':selected').data('id') || null;
            $('#postalCode').val('');
            loadPostcodes();
        });
        $('#city_text').on('input', function () { $('#city').val(this.value); });
        $('#city_toggle').on('click', function () { useCityText($('#city_text').hasClass('d-none')); if ($('#city_text').hasClass('d-none')) { $('#city').val($('#city_select').val() || ''); } });

        // the saved (or lead's) state and city, picked in their lists
        var savedState = $('#state').val(), savedCity = $('#city').val();
        loadStates(savedState).then(function () { return loadCities(savedCity); }).then(function () { loadPostcodes(); });

        // ---- Shipping = company address
        $('#same_as_company').on('click', function () { $('#shipping_address').val($('#address').val()); });

        // ---- Google Places: the address, and from it the country / state / city / postal code
        @if ($mapKey)
            function initPlaces() {
                if (!window.google || !google.maps || !google.maps.places) { return; }
                var opts = { fields: ['address_components', 'formatted_address'] };
                var company = new google.maps.places.Autocomplete(document.getElementById('address_search'), opts);
                company.addListener('place_changed', function () {
                    var p = company.getPlace();
                    if (!p || !p.address_components) { return; }
                    $('#address').val(p.formatted_address || '');
                    var part = function (type, short) { var c = p.address_components.find(function (x) { return x.types.indexOf(type) !== -1; }); return c ? (short ? c.short_name : c.long_name) : ''; };
                    var iso = part('country', true), state = part('administrative_area_level_1'),
                        city = part('locality') || part('administrative_area_level_3') || part('administrative_area_level_2'), pin = part('postal_code');
                    var opt = $('#country option').filter(function () { return $(this).data('iso') === iso; }).first();
                    if (opt.length) { $('#country').val(opt.val()).selectpicker('refresh'); syncPhoneCode(); }
                    if (pin) { $('#postalCode').val(pin); }
                    loadStates(state).then(function () { return loadCities(city); }).then(function () { loadPostcodes(); });
                    $('#address_search').val('');
                });
                var shipping = new google.maps.places.Autocomplete(document.getElementById('shipping_search'), opts);
                shipping.addListener('place_changed', function () {
                    var p = shipping.getPlace();
                    if (p && p.formatted_address) { $('#shipping_address').val(p.formatted_address); $('#shipping_search').val(''); }
                });
            }
            if (window.google && google.maps && google.maps.places) {
                initPlaces();
            } else if (!document.getElementById('gmaps-places')) {
                window.__clientPlacesInit = initPlaces;
                var s = document.createElement('script');
                s.id = 'gmaps-places';
                s.src = 'https://maps.googleapis.com/maps/api/js?key={{ urlencode($mapKey) }}&libraries=places&callback=__clientPlacesInit';
                s.async = true;
                document.head.appendChild(s);
            } else {
                window.__clientPlacesInit = initPlaces;
            }
        @endif
    });
</script>
