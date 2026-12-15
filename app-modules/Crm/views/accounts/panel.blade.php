@include('crm::partials.styles')
@php
    use AppModules\Crm\Support\Options;
    $self = route('crm.accounts.show', $account->user_id);
    $tabUrl = fn ($t) => $self . '?tab=' . $t;
@endphp
<div class="crm-panel" id="crm-account-panel">
    <div class="crm-panel-head">
        <h4>{{ $account->company_name ?: $account->name }}</h4>
        @if ($account->client_code)<span class="crm-code">{{ $account->client_code }}</span>@else<span class="crm-code is-missing">{{ __('No Client Code') }}</span>@endif
        <span class="crm-badge" data-v="{{ $account->lifecycle_status }}">{{ Options::show('lifecycle', $account->lifecycle_status) }}</span>
        <span class="ml-auto d-inline-flex flex-wrap align-items-center" style="gap: 8px">
            @if (Route::has('crm.accounts.360'))
                <a href="{{ route('crm.contact', ['account', $account->user_id]) }}" class="btn btn-primary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-phone-alt mr-1"></i>{{ __('Contact') }}</a>
                <a href="{{ route('crm.accounts.360', $account->user_id) }}" class="btn btn-outline-secondary btn-sm no-swap" title="{{ __('Everything about this account on one page') }}">{{ __('Company 360') }}</a>
            @endif
            @if (Route::has('clients.show'))
                <a href="{{ route('clients.show', $account->user_id) }}" class="f-13 no-swap" target="_blank">{{ __('Open in Clients') }} <i class="fa fa-external-link-alt"></i></a>
            @endif
        </span>
    </div>
    <div class="crm-muted mb-3">{{ \AppModules\Crm\Services\Accounts::number($account) }} · {{ $account->name }}{{ $account->email ? ' · ' . $account->email : '' }}{{ $account->owner_name ? ' · ' . __('Owner') . ' ' . $account->owner_name : '' }}</div>

    <div class="crm-tabs">
        @foreach (['details' => 'Details', 'activities' => 'Activities', 'meetings' => 'Meetings', 'files' => 'Files', 'history' => 'History'] as $key => $label)
            <a href="#" class="{{ $tab === $key ? 'is-active' : '' }}" onclick="event.preventDefault(); crmReloadPanel('{{ $tabUrl($key) }}')">
                {{ __t($label) }}
                @if ($key === 'activities')<span class="crm-count">{{ $activities->count() }}</span>@endif
                @if ($key === 'meetings')<span class="crm-count">{{ $meetings->where('status', 'planned')->count() }}</span>@endif
                @if ($key === 'files')<span class="crm-count">{{ $files->count() }}</span>@endif
            </a>
        @endforeach
    </div>

    @if ($tab === 'details')
        @if ($lookalikes->isNotEmpty())
            <div class="crm-warn mb-3"><i class="fa fa-clone mr-1"></i>Possible duplicate:
                {{ $lookalikes->map(fn ($l) => ($l->company_name ?: $l->name) . ($l->client_code ? ' (' . $l->client_code . ')' : ''))->implode(', ') }}
                - same company name or website.</div>
        @endif

        <form id="crm-account-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.accounts.update', $account->user_id) }}', {panel: '{{ $tabUrl('details') }}'})">
            @csrf
            <input type="hidden" name="_method" value="PUT">
            <fieldset @disabled(!$canEdit)>
                <div class="crm-section">{{ __('Identity') }}</div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="client_code">{{ __('Client Code') }} <sup>*</sup></label>
                        <input type="text" name="client_code" id="client_code" class="form-control text-uppercase" maxlength="12" value="{{ $account->client_code }}" placeholder="{{ __('IRONLINE') }}">
                        <span class="crm-help">{{ __('Used on project numbers, quotes and invoices. Unique.') }}</span>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="organisation_type">{{ __('Organisation type') }}</label>
                        <select name="organisation_type" id="organisation_type" class="form-control select-picker" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach (Options::choices('organisation_type') as $k => $v)<option value="{{ $k }}" @selected($account->organisation_type === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="industry">{{ __('Industry / sector') }}</label>
                        <select name="industry" id="industry" class="form-control select-picker" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach (Options::choices('industry') as $k => $v)<option value="{{ $k }}" @selected($account->industry === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>

                <div class="crm-section">{{ __('Ownership and lifecycle') }}</div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="account_owner_id">{{ __('Account owner') }} <sup>*</sup></label>
                        <select name="account_owner_id" id="account_owner_id" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $account->account_owner_id === (int) $o->id)>{{ $o->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="lifecycle_status">{{ __('Lifecycle') }}</label>
                        <select name="lifecycle_status" id="lifecycle_status" class="form-control select-picker" data-dropup-auto="false">
                            @foreach (Options::choices('lifecycle') as $k => $v)<option value="{{ $k }}" @selected($account->lifecycle_status === $k)>{{ $v }}</option>@endforeach
                        </select>
                        <span class="crm-help">{{ __('Set by the system from won deals later; change by hand for At risk.') }}</span>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="account_tier">{{ __('Account tier') }}</label>
                        <select name="account_tier" id="account_tier" class="form-control select-picker" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach (Options::choices('account_tier') as $k => $v)<option value="{{ $k }}" @selected($account->account_tier === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>

                <div class="crm-section">{{ __('Commercial') }}</div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="default_currency">{{ __('Default currency') }}</label>
                        <select name="default_currency" id="default_currency" class="form-control select-picker" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach (Options::choices('currency') as $k => $v)<option value="{{ $k }}" @selected($account->default_currency === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="default_payment_terms">{{ __('Default payment terms') }}</label>
                        <select name="default_payment_terms" id="default_payment_terms" class="form-control select-picker" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach (Options::choices('payment_terms') as $k => $v)<option value="{{ $k }}" @selected($account->default_payment_terms === $k)>{{ $v }}</option>@endforeach
                        </select>
                        <span class="crm-help">{{ __('Copied to quotes, POs and invoices.') }}</span>
                    </div>
                </div>

                <div class="crm-section">GST</div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="gst_registration_type">{{ __('Registration type') }}</label>
                        <select name="gst_registration_type" id="gst_registration_type" class="form-control select-picker" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach (Options::choices('gst_registration') as $k => $v)<option value="{{ $k }}" @selected($account->gst_registration_type === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="gst_number">{{ __('GSTIN') }}</label>
                        <input type="text" name="gst_number" id="gst_number" class="form-control text-uppercase" maxlength="15" value="{{ $account->gst_number }}" placeholder="{{ __('37AABCV1234F1Z5') }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="state_code">{{ __('Billing state (place of supply)') }}</label>
                        <select name="state_code" id="state_code" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach ($states as $code => $name)<option value="{{ $code }}" @selected($stateCode === (string) $code)>{{ $code }} - {{ __t($name) }}</option>@endforeach
                        </select>
                        <span class="crm-help">{{ __('The GSTIN must start with this code.') }}</span>
                    </div>
                </div>
            </fieldset>

            @if ($canEdit)
                <div class="crm-actions">
                    <button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
                </div>
            @else
                <div class="crm-note">{{ __('You can see this account; changing it needs the account to be yours or the Edit CRM Accounts permission.') }}</div>
            @endif
        </form>

        @if ($contacts->isNotEmpty())
            <div class="crm-section mt-4">{{ __('Contacts') }}</div>
            <table class="crm-table crm-card">
                @foreach ($contacts as $c)
                    <tr><td class="f-w-500">{{ $c->contact_name }}</td><td class="crm-muted">{{ $c->title }}</td><td class="crm-muted">{{ $c->email }}</td><td class="crm-muted">{{ $c->phone }}</td></tr>
                @endforeach
            </table>
        @endif
    @endif

    @if ($tab === 'activities')
        @include('crm::partials.activities', ['activities' => $activities, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('activities')])
    @endif

    @if ($tab === 'meetings')
        @include('crm::partials.meetings', ['meetings' => $meetings, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('meetings'), 'staffList' => $staffList])
    @endif

    @if ($tab === 'files')
        @include('crm::partials.files', ['files' => $files, 'canEdit' => $canEdit, 'subjectType' => $subjectType, 'subjectId' => $subjectId, 'panelUrl' => $tabUrl('files')])
    @endif

    @if ($tab === 'history')
        @include('crm::partials.history', ['history' => $history, 'labels' => [
            'client_code' => 'Client Code', 'account_owner_id' => 'Owner', 'default_currency' => 'Currency', 'default_payment_terms' => 'Payment terms',
            'gst_registration_type' => 'GST registration', 'gst_number' => 'GSTIN', 'state_code' => 'Billing state', 'lifecycle_status' => 'Lifecycle',
            'account_tier' => 'Tier', 'organisation_type' => 'Organisation type']])
    @endif
</div>
<script>
    $(function () {
        $('#crm-account-panel .select-picker').selectpicker();
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json(\AppModules\Crm\Services\Accounts::number($account) . ' · ' . ($account->company_name ?: $account->name))); @endif
    });
</script>
