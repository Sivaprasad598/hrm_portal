{{-- The PO's lines on the PO form (pos/form.blade.php): what is ordered, quantity and rate. Invoices bill these lines, so a
     line already billed cannot be taken off. Needs $poItems and $p (the PO). --}}
@php
    use AppModules\CrmPurchaseOrders\Services\PoItems;
    $savedItems = class_exists(\AppModules\Finance\Services\Items::class) ? \AppModules\Finance\Services\Items::choices() : [];
    $blankItem = (object) ['id' => null, 'item_id' => null, 'name' => '', 'description' => '', 'sac' => '', 'unit' => '', 'qty' => 1, 'rate' => null, 'gst' => 18, 'billed' => 0];
@endphp
@includeIf('finance-items.picker')
<div class="crm-section">{{ __('PO lines') }} <span class="crm-muted f-12 ml-1" id="po-it-sum"></span>
    <a href="javascript:;" class="f-12 ml-2" id="po-it-use" style="display: none">{{ __('Use as the PO value') }}</a></div>
<p class="crm-muted f-12 mb-2">{{ __('What the PO orders. Invoices are then billed against these lines, so ordered, billed and left can be followed. Leave empty if the PO has none.') }}</p>
<input type="hidden" name="items_sent" value="1">
<div id="po-items">
    @foreach ($poItems->concat([$blankItem]) as $i => $l)
        @php $isBlank = $l === $blankItem; @endphp
        <div class="po-it {{ $isBlank ? 'd-none' : '' }}" @if ($isBlank) id="po-it-blank" @endif>
            <input type="hidden" data-f="id" value="{{ $l->id }}"><input type="hidden" data-f="item_id" value="{{ $l->item_id }}">
            <div class="po-it-top">
                <input type="text" class="form-control form-control-sm" data-f="name" maxlength="190" value="{{ $l->name }}" placeholder="{{ __('Item / service') }}">
                @if ($savedItems)<button type="button" class="it-pick" title="{{ __('Pick from the list') }}"><i class="fa fa-chevron-down"></i></button>@endif
                @if ($l->billed > 0)<span class="po-it-billed" title="{{ __('Billed lines stay on the PO') }}">{{ __(':v1 billed', ['v1' => PoItems::qty($l->billed)]) }}</span>
                @else<button type="button" class="btn btn-link btn-sm text-danger p-0 po-it-del" title="{{ __('Remove') }}"><i class="fa fa-times"></i></button>@endif
            </div>
            <div class="po-it-grid">
                <label class="is-wide"><span>{{ __('Details (optional)') }}</span><input type="text" class="form-control form-control-sm" data-f="description" maxlength="2000" value="{{ $l->description }}"></label>
                <label><span>{{ __('HSN/SAC') }}</span><input type="text" class="form-control form-control-sm" data-f="sac" maxlength="8" value="{{ $l->sac }}"></label>
                <label><span>{{ __('Qty') }}</span><input type="number" step="0.001" min="0" class="form-control form-control-sm" data-f="qty" value="{{ PoItems::qty($l->qty) }}"></label>
                <label><span>{{ __('Unit') }}</span><input type="text" class="form-control form-control-sm" data-f="unit" maxlength="20" value="{{ $l->unit }}"></label>
                <label><span>{{ __('Rate') }}</span><input type="number" step="0.01" min="0" class="form-control form-control-sm" data-f="rate" value="{{ $l->rate === null ? '' : PoItems::qty($l->rate) }}"></label>
                <label><span>GST</span><select class="form-control form-control-sm" data-f="gst">@foreach (\AppModules\Crm\Support\TaxCodes::rates($l->gst) as $r)<option value="{{ $r }}" @selected((float) $l->gst === (float) $r)>{{ $r }}%</option>@endforeach</select></label>
                <label class="po-it-amt"><span>{{ __('Amount') }}</span><b></b></label>
            </div>
        </div>
    @endforeach
</div>
<button type="button" class="btn btn-outline-secondary btn-sm mb-3" id="po-it-add"><i class="fa fa-plus mr-1"></i>{{ __('PO line') }}</button>
<style>
    .po-it { border: 1px solid #eaecf0; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; background: #fcfcfd; }
    .po-it-top { display: flex; gap: 6px; align-items: center; margin-bottom: 6px; } .po-it-top .form-control { font-weight: 600; } .po-it-top .it-pick { align-self: stretch; }
    .po-it-billed { font-size: 12px; color: #067647; white-space: nowrap; }
    .po-it-grid { display: grid; grid-template-columns: 2.2fr 1fr .8fr .8fr 1.1fr .8fr 1.2fr; gap: 6px; }
    .po-it-grid label { margin: 0; min-width: 0; } .po-it-grid span { display: block; font-size: 11px; color: #667085; }
    .po-it-amt b { display: block; font-size: 13px; padding-top: 5px; color: #101828; white-space: nowrap; }
    @media (max-width: 767.98px) { .po-it-grid { grid-template-columns: 1fr 1fr 1fr; } .po-it-grid .is-wide { grid-column: 1 / -1; } }
</style>
<script>
    $(function () {
        var $box = $('#po-items'), saved = @json($savedItems), $blank = $('#po-it-blank').detach().removeAttr('id').removeClass('d-none');
        var num = function (v) { v = parseFloat(String(v || '').replace(/,/g, '')); return isNaN(v) ? 0 : v; };
        var money = function (v) { return v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var words = {!! json_encode(['total' => __('total :v1'), 'differs' => __('total :v1 - the PO value is :v2')]) !!};
        var total = 0;
        function sums() {
            total = 0;
            $box.find('.po-it').each(function (n) {
                $(this).find('[data-f]').each(function () { this.name = 'items[' + n + '][' + $(this).data('f') + ']'; });
                var a = Math.round(num($(this).find('[data-f=qty]').val()) * num($(this).find('[data-f=rate]').val()) * 100) / 100;
                total += a;
                $(this).find('.po-it-amt b').text(money(a));
            });
            var value = num($('#po-value').val()), off = total > 0 && Math.abs(total - value) > 0.5;
            $('#po-it-sum').text(total > 0 ? (off ? words.differs : words.total).replace(':v1', money(total)).replace(':v2', money(value)) : '').toggleClass('text-danger', off);
            $('#po-it-use').toggle(off);
        }
        $('#po-it-add').on('click', function () { var $r = $blank.clone().appendTo($box); sums(); $r.find('[data-f=name]').trigger('focus'); });
        $box.on('click', '.po-it-del', function () { $(this).closest('.po-it').remove(); sums(); }).on('input change', 'input, select', sums)
            .on('input', '[data-f=name]', function () { $(this).closest('.po-it').find('[data-f=item_id]').val(''); });
        $('#po-value').on('input', sums);
        $('#po-it-use').on('click', function () { $('#po-value').val(total.toFixed(2)).trigger('input'); });
        if (window.ItemPicker && saved.length) {
            ItemPicker.attach({ root: '#po-items', row: '.po-it', name: '[data-f=name]', button: '.it-pick', groups: function () { return [{ title: {!! json_encode(__('Saved items')) !!}, items: saved }]; },
                pick: function ($r, i) {
                    $.each({ item_id: i.id, name: i.name, description: i.description, sac: i.hsn, unit: i.unit, rate: i.rate || '', gst: String(i.gst) }, function (f, v) { $r.find('[data-f=' + f + ']').val(v); });
                    sums();
                } });
        }
        sums();
    });
</script>
