@include('crm::partials.styles')
<div class="crm-panel" id="tn-import">
    <div class="crm-panel-head"><h4>{{ __('Import tenders') }}</h4></div>
    <ol class="f-13 pl-3">
        <li>{{ __('Download the') }} <a href="{{ route('crm.tenders.import.template') }}" class="no-swap" download>{{ __('template') }}</a> {{ __('and fill one row per tender ("How to fill" tab).') }}</li>
        <li>{{ __('Upload it: every row is checked like the tender form; duplicates (same reference number, or same title and authority) are shown before anything is saved.') }}</li>
        <li>{{ __('Import the rows that passed.') }}</li>
    </ol>
    <form id="tn-import-form" class="crm-form" enctype="multipart/form-data" onsubmit="event.preventDefault(); tnPreview()">
        @csrf
        <div class="form-group"><label for="ti-sheet">{{ __('Filled template') }} <sup>*</sup></label>
            <input type="file" name="sheet" id="ti-sheet" class="form-control" accept=".xlsx,.xls,.csv" style="padding-top: 7px"></div>
        <div class="crm-actions"><button type="submit" class="btn btn-secondary rounded f-14" id="tn-preview-go"><i class="fa fa-search mr-1"></i>{{ __('Check the sheet') }}</button></div>
    </form>
    <div id="tn-preview" class="mt-4"></div>
</div>
<script>
    $(function () {
        var token = null;
        window.tnPreview = function () {
            $.easyAjax({ url: '{{ route('crm.tenders.import.preview') }}', container: '#tn-import-form', type: 'POST', file: true, blockUI: true,
                disableButton: true, buttonSelector: '#tn-preview-go',
                success: function (r) {
                    if (r.status !== 'success') { return; }
                    token = r.token;
                    $('#tn-preview').html(r.html + (r.good ? '<div class="crm-actions mt-3"><button type="button" class="btn btn-primary rounded f-14" id="tn-import-go"><i class="fa fa-check mr-1"></i>Import ' + r.good + ' tender(s)</button></div>' : ''));
                } });
        };
        $('#tn-import').on('click', '#tn-import-go', function () {
            $.easyAjax({ url: '{{ route('crm.tenders.import.run') }}', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#tn-import-go',
                data: { _token: '{{ csrf_token() }}', token: token },
                success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        });
    });
</script>
