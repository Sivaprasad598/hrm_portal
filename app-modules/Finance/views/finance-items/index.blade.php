{{-- Finance -> Invoices -> Items (side panel, ItemController::index): the items / services invoice and PO lines are picked
     from. Add or edit at the top, the list below. A used item is hidden, not deleted. --}}
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php use AppModules\Finance\Services\GstInvoice; @endphp
<div class="add-client bg-white rounded rc-form">
    <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Items and services') }}</h4>
    <div class="p-20">
        <div class="fx-box mt-0 mb-3">
            <h6 id="it-title">{{ __('Add an item') }}</h6>
            <form id="it-form" onsubmit="return false;">
                @csrf
                <input type="hidden" name="id" id="it-id" value="">
                <div class="row">
                    <div class="col-md-8"><div class="form-group"><label data-label for="it-name">{{ __('Item / service') }}<sup>*</sup></label>
                        <input type="text" name="name" id="it-name" class="form-control f-14" maxlength="190" placeholder="{{ __('e.g. GIS digitisation') }}"></div></div>
                    <div class="col-md-4 col-6"><div class="form-group"><label data-label for="it-hsn">{{ __('HSN/SAC') }}</label>
                        <input type="text" name="hsn" id="it-hsn" class="form-control f-14" maxlength="8" inputmode="numeric" placeholder="998313"></div></div>
                    <div class="col-md-4 col-6"><div class="form-group"><label data-label for="it-unit">{{ __('Unit') }}</label>
                        <input type="text" name="unit" id="it-unit" class="form-control f-14" maxlength="20" placeholder="{{ __('Nos / Hrs') }}"></div></div>
                    <div class="col-md-4 col-6"><div class="form-group"><label data-label for="it-rate">{{ __('Rate (₹)') }}</label>
                        <input type="number" step="0.01" min="0" name="rate" id="it-rate" class="form-control f-14" placeholder="0.00"></div></div>
                    <div class="col-md-4 col-6"><div class="form-group"><label data-label for="it-gst">GST</label>
                        <select name="gst" id="it-gst" class="form-control f-14">@foreach (\AppModules\Finance\Services\GstRates::all(...$items->pluck('gst')->all()) as $r)<option value="{{ $r }}" @selected((float) $r === 18.0)>{{ $r }}%</option>@endforeach</select></div></div>
                    <div class="col-12"><div class="form-group"><label data-label for="it-desc">{{ __('Details (optional)') }}</label>
                        <textarea name="description" id="it-desc" class="form-control f-14" rows="2" maxlength="1000"></textarea></div></div>
                </div>
            </form>
            <div class="fx-actions">
                <button type="button" class="btn btn-primary" id="it-save"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
                <button type="button" class="btn btn-secondary d-none" id="it-new">{{ __('New instead') }}</button>
            </div>
        </div>

        @if ($items->count() > 8)
            <input type="text" id="it-find" class="form-control f-14 mb-2" placeholder="{{ __('Search the items') }}">
        @endif
        <div class="table-responsive">
            <table class="table iv-table mb-0" id="it-list">
                <thead><tr><th>{{ __('Item / service') }}</th><th class="text-right">{{ __('Rate') }}</th><th>GST</th><th class="text-right">{{ __('Used') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($items as $i)
                        <tr class="{{ $i->is_active ? '' : 'is-off' }}">
                            <td><b>{{ $i->name }}</b>@unless ($i->is_active) <span class="iv-pill iv-pill--grey">{{ __('Hidden') }}</span>@endunless
                                @if ($i->hsn || $i->description)<small>{{ implode(' · ', array_filter([$i->hsn ? __('HSN/SAC') . ' ' . $i->hsn : '', \Illuminate\Support\Str::limit((string) $i->description, 90)])) }}</small>@endif</td>
                            <td class="text-right text-nowrap">₹{{ GstInvoice::money($i->rate) }}@if ($i->unit)<small>/ {{ $i->unit }}</small>@endif</td>
                            <td>{{ (float) $i->gst }}%</td>
                            <td class="text-right">{{ $i->used }}</td>
                            <td class="text-right text-nowrap">
                                <a href="javascript:;" class="iv-icon" title="{{ __('Edit') }}" data-it-edit="{{ json_encode(\AppModules\Finance\Services\Items::shape($i)) }}"><i class="fa fa-pen"></i></a>
                                <a href="javascript:;" class="iv-icon" title="{{ $i->is_active ? __('Hide from the list') : __('Show on the list again') }}" data-it-toggle="{{ route('finance.items.toggle', $i->id) }}"><i class="fa {{ $i->is_active ? 'fa-eye-slash' : 'fa-eye' }}"></i></a>
                                @unless ($i->used)<a href="javascript:;" class="iv-icon" title="{{ __('Delete') }}" data-it-del="{{ route('finance.items.destroy', $i->id) }}"><i class="fa fa-trash"></i></a>@endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-4"><x-cards.no-record icon="list" message="{{ __('No items yet. Add what you bill often, then pick it on invoices and POs.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="fx-muted mt-3 mb-0">{{ __('Changing an item does not change invoices already made.') }}</p>
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        function fresh() { $('#it-form')[0].reset(); $('#it-id').val(''); $('#it-title').text({!! json_encode(__('Add an item')) !!}); $('#it-new').addClass('d-none'); }
        $('[data-it-edit]').on('click', function () {
            var i = $(this).data('it-edit');
            $('#it-id').val(i.id); $('#it-name').val(i.name).trigger('focus'); $('#it-hsn').val(i.hsn); $('#it-unit').val(i.unit); $('#it-rate').val(i.rate); $('#it-gst').val(String(i.gst)); $('#it-desc').val(i.description);
            $('#it-title').text({!! json_encode(__('Edit the item')) !!}); $('#it-new').removeClass('d-none');
        });
        $('#it-new').on('click', fresh);
        $('#it-save').on('click', function () { send(@json(route('finance.items.save')), $('#it-form').serialize()); });
        $('[data-it-toggle]').on('click', function () { send($(this).data('it-toggle'), { _token: '{{ csrf_token() }}' }); });
        $('[data-it-del]').on('click', function () {
            var url = $(this).data('it-del');
            Swal.fire({ title: {!! json_encode(__('Delete this item?')) !!}, icon: 'warning', showCancelButton: true, confirmButtonText: {!! json_encode(__('Delete')) !!}, cancelButtonText: {!! json_encode(__('Cancel')) !!},
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) { if (res.isConfirmed) { send(url, { _token: '{{ csrf_token() }}', _method: 'DELETE' }); } });
        });
        $('#it-find').on('input', function () { var q = this.value.toLowerCase(); $('#it-list tbody tr').each(function () { $(this).toggle($(this).text().toLowerCase().indexOf(q) !== -1); }); });
        function send(url, data) {
            $.easyAjax({ url: url, type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#it-save', data: data, success: function (r) { if (r.status === 'success') { reopen(); } } });
        }
        // the list is in this panel: shown again in place (the invoice being written under it is left alone)
        function reopen() {
            if ($(RIGHT_MODAL).hasClass('in')) {
                $.easyAjax({ url: @json(route('finance.items.index')), type: 'GET', blockUI: true, success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
            } else { PageSwap.reload(); }
        }
    });
</script>
