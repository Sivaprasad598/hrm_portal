{{-- CRM Settings -> Connections (2026-12-17): import from Zoho CRM, and the link to the ERP. --}}
@php
    use AppModules\Crm\Support\CrmSettings;
    $zc = json_decode((string) CrmSettings::get('zoho.last_counts', ''), true) ?: [];
    $log = \Illuminate\Support\Facades\DB::table('crm_erp_log')->where('company_id', company()->id)->orderByDesc('id')->limit(8)->get();
@endphp
<div class="crm-section">{{ __('Import from Zoho CRM') }}</div>
<p class="crm-muted f-13">{{ __('Brings accounts, contacts, leads and deals over once; run it again to pick up what was added since. Nothing is changed in Zoho. Make a "Self Client" in the Zoho API console with the scope ZohoCRM.modules.READ and paste its client ID, secret and refresh token.') }}</p>
<form id="crm-zoho-form" class="crm-form" style="max-width: 860px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.zoho') }}')">
    @csrf
    <div class="row">
        <div class="col-md-4 form-group"><label for="zoho_dc">{{ __('Zoho data centre') }}</label>
            <select name="zoho_dc" id="zoho_dc" class="form-control">@foreach (\AppModules\Crm\Services\ZohoImport::DCS as $k => $v)<option value="{{ $k }}" @selected(CrmSettings::get('zoho.dc', 'in') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-md-8 form-group"><label for="zoho_client">{{ __('Client ID') }}</label><input type="text" name="zoho_client" id="zoho_client" class="form-control" value="{{ CrmSettings::get('zoho.client', '') }}"></div>
        <div class="col-md-6 form-group"><label for="zoho_secret">{{ __('Client secret') }}</label><input type="password" name="zoho_secret" id="zoho_secret" class="form-control" autocomplete="new-password" placeholder="{{ CrmSettings::get('zoho.secret', '') !== '' ? __('Saved — type to replace') : '' }}"></div>
        <div class="col-md-6 form-group"><label for="zoho_refresh">{{ __('Refresh token (CRM)') }}</label><input type="password" name="zoho_refresh" id="zoho_refresh" class="form-control" autocomplete="new-password" placeholder="{{ CrmSettings::get('zoho.refresh', '') !== '' ? __('Saved — type to replace') : '' }}"></div>
        <div class="col-md-6 form-group"><label for="zoho_projects_refresh">{{ __('Refresh token (Projects, if separate)') }}</label><input type="password" name="zoho_projects_refresh" id="zoho_projects_refresh" class="form-control" autocomplete="new-password" placeholder="{{ CrmSettings::get('zoho.projects_refresh', '') !== '' ? __('Saved — type to replace') : __('Empty: the CRM one') }}"></div>
        <div class="col-md-6 form-group"><label for="zoho_portal">{{ __('Zoho Projects portal ID (optional)') }}</label><input type="text" name="zoho_portal" id="zoho_portal" class="form-control" inputmode="numeric" value="{{ CrmSettings::get('zoho.portal', '') }}" placeholder="{{ __('Empty: the first portal') }}"></div>
    </div>
    <div class="crm-actions"><button type="submit" class="btn btn-secondary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
        @if (\AppModules\Crm\Services\ZohoProjects::ready((int) company()->id))<button type="button" class="btn btn-primary rounded f-14 ml-2" id="crm-zprojects-run"><i class="fa fa-download mr-1"></i>{{ __('Import Zoho Projects') }}</button>@endif
        @if (\AppModules\Crm\Services\ZohoImport::ready((int) company()->id))<button type="button" class="btn btn-secondary rounded f-14 ml-2 crm-check" data-what="zoho"><i class="fa fa-plug mr-1"></i>{{ __('Check CRM') }}</button>
            <button type="button" class="btn btn-secondary rounded f-14 ml-2 crm-check" data-what="projects"><i class="fa fa-plug mr-1"></i>{{ __('Check Projects') }}</button>
            <button type="button" class="btn btn-primary rounded f-14 ml-2" id="crm-zoho-run"><i class="fa fa-download mr-1"></i>{{ __('Import now') }}</button>@endif</div>
    @if (CrmSettings::get('zoho.last_run'))
        <p class="crm-muted f-12 mt-2">{{ __('Last import :v1', ['v1' => \Carbon\Carbon::parse(CrmSettings::get('zoho.last_run'))->timezone(company()->timezone)->translatedFormat('d M Y H:i')]) }}:
            @foreach ($zc as $m => $x){{ __($m) }} {{ __(':v1 new', ['v1' => $x['new'] ?? 0]) }}{{ !$loop->last ? ' · ' : '' }}@endforeach</p>
    @endif
</form>

<div class="crm-section mt-4">{{ __('Zoho Books (accounts)') }}</div>
<p class="crm-muted f-13">{{ __('Every 5 minutes: clients, projects and issued invoices go to Zoho Books (same invoice numbers; a cancelled invoice is voided there), and the payments and project expenses recorded in Books come back here. Uses the Zoho client above with its own refresh token for the scope ZohoBooks.fullaccess.all.') }}</p>
<form id="crm-books-form" class="crm-form" style="max-width: 860px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.books') }}')">
    @csrf
    <div class="row">
        <div class="col-md-4 form-group"><label for="books_org">{{ __('Organisation ID') }}</label><input type="text" name="books_org" id="books_org" class="form-control" inputmode="numeric" value="{{ CrmSettings::get('books.org', '') }}"></div>
        <div class="col-md-8 form-group"><label for="books_refresh">{{ __('Refresh token (Books)') }}</label><input type="password" name="books_refresh" id="books_refresh" class="form-control" autocomplete="new-password" placeholder="{{ CrmSettings::get('books.refresh', '') !== '' ? __('Saved — type to replace') : '' }}"></div>
        <div class="col-md-12 form-group"><label class="d-flex align-items-center" style="gap: 8px"><input type="checkbox" name="books_on" value="1" style="width: 18px; height: 18px" @checked(CrmSettings::get('books.on', '0') === '1')> {{ __('Keep Zoho Books in step') }}</label></div>
    </div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
        @if (\AppModules\Crm\Support\CrmSettings::get('books.org', '') !== '' && \AppModules\Crm\Support\CrmSettings::get('books.refresh', '') !== '')<button type="button" class="btn btn-secondary rounded f-14 ml-2 crm-check" data-what="books"><i class="fa fa-plug mr-1"></i>{{ __('Check Books') }}</button>@endif
        @if (\AppModules\Crm\Services\ZohoBooks::on((int) company()->id))<button type="button" class="btn btn-secondary rounded f-14 ml-2" id="crm-books-sync"><i class="fa fa-sync-alt mr-1"></i>{{ __('Sync now') }}</button>@endif</div>
</form>

<div class="crm-section mt-4">{{ __('Other ERP (general link)') }}</div>
<p class="crm-muted f-13">{{ __('Out: accounts, purchase orders, projects and issued invoices that change are sent to the ERP\'s address every 5 minutes, signed with the shared secret (header X-Signature). In: the ERP sends payments received and project costs with its token.') }}</p>
@if (session('erp_token'))
    <div class="alert alert-warning f-13"><b>{{ __('The ERP\'s token (shown only now):') }}</b> <code class="user-select-all">{{ session('erp_token') }}</code></div>
@endif
<form id="crm-erp-form" class="crm-form" style="max-width: 860px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.erp') }}')">
    @csrf
    <div class="row">
        <div class="col-md-8 form-group"><label for="erp_url">{{ __('ERP address for changes') }}</label><input type="text" name="erp_url" id="erp_url" class="form-control" value="{{ CrmSettings::get('erp.url', '') }}" placeholder="https://erp.example.com/hooks/crm"></div>
        <div class="col-md-4 form-group d-flex align-items-end"><label class="d-flex align-items-center mb-2" style="gap: 8px"><input type="checkbox" name="erp_out" value="1" style="width: 18px; height: 18px" @checked(CrmSettings::get('erp.out', '0') === '1')> {{ __('Send changes') }}</label></div>
        <div class="col-md-12 form-group"><label>{{ __('Shared secret (to check the signature)') }}</label>
            <input type="text" class="form-control f-12" readonly value="{{ CrmSettings::get('erp.secret', '') !== '' ? \Illuminate\Support\Facades\Crypt::decryptString(CrmSettings::get('erp.secret')) : __('Made when you save') }}" style="font-family: monospace"></div>
        <div class="col-md-12 crm-muted f-13 mb-3">{{ __('The ERP posts to') }} <code>{{ url('api/erp/v1/payments') }}</code> {{ __('(invoice_number, amount, paid_on, reference, mode, inr_received for foreign currency) and') }} <code>{{ url('api/erp/v1/costs') }}</code> {{ __('(project_number, amount, date, reference, description), with "Authorization: Bearer" and its token.') }}
            {{ CrmSettings::get('erp.token', '') !== '' ? __('A token is set.') : __('No token yet.') }}</div>
    </div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
        <button type="button" class="btn btn-secondary rounded f-14 ml-2" id="crm-erp-keys"><i class="fa fa-key mr-1"></i>{{ __('Make new keys') }}</button></div>
</form>
@if ($log->count())
    <div class="crm-section mt-4">{{ __('Last ERP messages') }}</div>
    <div class="table-responsive"><table class="crm-table"><tbody>
        @foreach ($log as $l)<tr><td class="text-nowrap crm-muted">{{ \Carbon\Carbon::parse($l->created_at)->timezone(company()->timezone)->translatedFormat('d M H:i') }}</td><td>{{ $l->direction === 'out' ? __('Sent') : __('Received') }}</td><td>{{ $l->event }}</td><td>{{ $l->ref }}</td>
            <td class="{{ $l->ok ? 'text-success' : 'text-danger' }}">{{ $l->ok ? __('OK') : $l->note }}</td></tr>@endforeach
    </tbody></table></div>
@endif
<script>
    $(function () {
        $('#crm-zoho-run').on('click', function () { $.easyAjax({ url: @json(route('crm.settings.zoho.run')), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } }); });
        $('.crm-check').on('click', function () { $.easyAjax({ url: @json(url('account/crm/settings/check')) + '/' + $(this).data('what'), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' },
            success: function (r) { if (r.status === 'success') { Swal.fire({ icon: 'success', text: r.message }); } } }); });
        $('#crm-zprojects-run').on('click', function () { $.easyAjax({ url: @json(route('crm.settings.zoho.projects')), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } }); });
        $('#crm-books-sync').on('click', function () { $.easyAjax({ url: @json(route('crm.settings.books.sync')), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } }); });
        $('#crm-erp-keys').on('click', function () {
            Swal.fire({ icon: 'warning', text: @json(__('New keys stop the old token and secret working until the ERP is given the new ones. Go on?')), showCancelButton: true, confirmButtonText: @json(__('Make new keys')), cancelButtonText: @json(__('Cancel')) })
                .then(function (x) { if (x.isConfirmed) { $.easyAjax({ url: @json(route('crm.settings.erp.keys')), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } }); } });
        });
    });
</script>
