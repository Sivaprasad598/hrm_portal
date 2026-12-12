@include('crm::partials.styles')
<div class="crm-panel" id="ld-import">
    <div class="crm-panel-head"><h4>{{ __('Import leads') }}</h4></div>
    <ol class="f-13 pl-3">
        <li>{{ __('Download the') }} <a href="{{ route('crm.leads.import.template') }}" class="no-swap" download>{{ __('template') }}</a> {{ __('and fill one row per lead (the "How to fill" tab lists the allowed values).') }}</li>
        <li>{{ __('Upload it: every row is checked like the lead form; duplicates are shown before anything is saved.') }}</li>
        <li>{{ __('Import the rows that passed.') }}</li>
    </ol>
    <form id="ld-import-form" class="crm-form" enctype="multipart/form-data" onsubmit="event.preventDefault(); ldPreview()">
        @csrf
        <div class="form-group">
            <label for="i-sheet">{{ __('Filled template') }} <sup>*</sup></label>
            <input type="file" name="sheet" id="i-sheet" class="form-control" accept=".xlsx,.xls,.csv" style="padding-top: 7px">
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-secondary rounded f-14" id="ld-preview-go"><i class="fa fa-search mr-1"></i>{{ __('Check the sheet') }}</button></div>
    </form>
    <div id="ld-preview" class="mt-4"></div>
</div>
<script>
    $(function () {
        var token = null;
        window.ldPreview = function () {
            $.easyAjax({ url: '{{ route('crm.leads.import.preview') }}', container: '#ld-import-form', type: 'POST', file: true, blockUI: true,
                disableButton: true, buttonSelector: '#ld-preview-go',
                success: function (r) {
                    if (r.status !== 'success') { return; }
                    token = r.token;
                    $('#ld-preview').html(r.html + (r.good ? '<div class="crm-actions mt-3"><button type="button" class="btn btn-primary rounded f-14" id="ld-import-go"><i class="fa fa-check mr-1"></i>Import ' + r.good + ' lead(s)</button></div>' : ''));
                } });
        };
        $('#ld-import').on('click', '#ld-import-go', function () {
            $.easyAjax({ url: '{{ route('crm.leads.import.run') }}', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#ld-import-go',
                data: { _token: '{{ csrf_token() }}', token: token },
                success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        });
    });
</script>
