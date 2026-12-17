@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    $l = $lead;
    $back = route('crm.leads.show', $l->id);
    $mode = $l->client_id ? 'existing' : 'new';
@endphp
<div class="crm-panel" id="ld-convert">
    <div class="crm-panel-head">
        <h4>{{ __('Convert :v1 · :v2', ['v1' => $l->number, 'v2' => $l->company_name]) }}</h4>
        <a href="{{ $back }}" class="ml-auto f-13" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back to the lead') }}</a>
    </div>

    @if ($problems)
        <div class="crm-warn mb-3">{{ implode(' ', $problems) }}</div>
    @else
        <p class="crm-muted">{{ __('Converting makes (or links) the account, adds :v1 as its contact and starts the opportunity at Discover with the requirement answers, files and planned meetings. The lead then closes and stays read-only.', ['v1' => \AppModules\CrmLeads\Services\Leads::name($l)]) }}</p>

        <form id="ld-convert-form" class="crm-form" onsubmit="event.preventDefault(); ldConvert()">
            @csrf
            <div class="form-group">
                <label class="d-flex align-items-center" style="gap: 8px"><input type="radio" name="account_mode" value="existing" @checked($mode === 'existing')> {{ __('Link an existing account') }}</label>
                <label class="d-flex align-items-center" style="gap: 8px"><input type="radio" name="account_mode" value="new" @checked($mode === 'new')> {{ __('Create a new account') }}</label>
            </div>

            <div class="ld-mode" data-mode="existing">
                <div class="form-group">
                    <label for="c-client">{{ __('Account') }} <sup>*</sup></label>
                    <select name="client_id" id="c-client" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                        <option value="">--</option>
                        @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((int) $l->client_id === (int) $a->user_id)>{{ $a->company_name }}{{ $a->client_code ? ' (' . $a->client_code . ')' : '' }}</option>@endforeach
                    </select>
                </div>
            </div>

            <div class="ld-mode" data-mode="new">
                <div class="row">
                    <div class="col-md-8 form-group">
                        <label for="c-name">{{ __('Account name (legal name)') }} <sup>*</sup></label>
                        <input type="text" name="company_name" id="c-name" class="form-control" value="{{ $l->company_name }}" maxlength="191">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="c-code">{{ __('Client Code') }} <sup>*</sup></label>
                        <input type="text" name="client_code" id="c-code" class="form-control text-uppercase" value="{{ $suggestedCode }}" maxlength="12">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="c-group">{{ __('Parent group') }}</label>
                        <select name="group_id" id="c-group" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                            <option value="">--</option>
                            @foreach ($groups as $gid => $g)<option value="{{ $gid }}">{{ $g }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="c-newgroup">{{ __('or a new group') }}</label>
                        <input type="text" name="new_group" id="c-newgroup" class="form-control" maxlength="150">
                    </div>
                </div>
                <p class="crm-muted">{{ __('The account gets the lead\'s address, website and currency, and :v1 as its owner. No login or email is sent to the client.', ['v1' => $l->owner_name ?: 'the lead owner']) }}</p>
            </div>

            @if ($l->decision_maker_name && mb_strtolower(trim($l->decision_maker_name)) !== mb_strtolower(\AppModules\CrmLeads\Services\Leads::name($l)))
                <label class="d-flex align-items-center mb-3" style="gap: 8px"><input type="checkbox" name="add_decision_maker" value="1" checked>
                    {{ __('Also add the decision maker, :v1, as a contact', ['v1' => $l->decision_maker_name]) }}</label>
            @endif

            <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14" id="ld-convert-go"><i class="fa fa-exchange-alt mr-1"></i>{{ __('Convert') }}</button></div>
        </form>
    @endif
</div>
<script>
    $(function () {
        var wrap = $('#ld-convert');
        wrap.find('.select-picker').selectpicker();
        function mode() { var m = wrap.find('[name=account_mode]:checked').val(); wrap.find('.ld-mode').each(function () { $(this).toggle($(this).data('mode') === m); }); }
        wrap.on('change', '[name=account_mode]', mode);
        mode();
        window.ldConvert = function () {
            $.easyAjax({ url: '{{ route('crm.leads.convert', $l->id) }}', container: '#ld-convert-form', type: 'POST', blockUI: true, disableButton: true,
                buttonSelector: '#ld-convert-go', data: $('#ld-convert-form').serialize(),
                success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ $back }}'); } } });
        };
    });
</script>
