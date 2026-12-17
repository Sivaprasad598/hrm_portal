{{-- Add / edit an expense (side panel, ExpenseController::create / edit). A company expense (Finance) or an employee's
     claim. The amount includes GST; the GST part can be worked out from a rate. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Expenses;
    $e = $expense;
    $claim = $e->kind === 'claim';
    $url = $e->id ? route('finance.expenses.update', $e->id) : route('finance.expenses.store');
    $paidMode = $e->id ? ($e->paid_at ? $e->paid_mode : 'unpaid') : 'bank';
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fx-exp-form" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="kind" value="{{ $e->kind }}">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $e->id ? __('Edit') : ($claim ? __('New expense claim') : __('Add expense')) }}</h4>
                <div class="p-20">
                    @if ($claim)
                        <div class="rc-form-intro">{{ __('Something you paid for yourself for work. It goes to your reporting manager to approve, then Finance pays it back. Attach the bill (needed above ₹500).') }}</div>
                    @endif
                    @include('finance-items.read-bill')
                    <div class="row">
                        <div class="col-md-8">
                            <x-forms.text fieldId="fx_item" :fieldLabel="__('What it was for')" fieldName="item_name" :fieldValue="$e->item_name" :fieldRequired="true"
                                fieldPlaceholder="{{ $claim ? __('e.g. Bus fare to site, Vijayawada') : __('e.g. Office rent, December') }}" />
                        </div>
                        <div class="col-md-4">
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Date') }}<sup>*</sup></label>
                                <input type="date" name="purchase_date" class="form-control" value="{{ $e->purchase_date }}" max="{{ now()->toDateString() }}"></div>
                        </div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="fx_cat" :fieldLabel="__('Category')" fieldName="category_id" :fieldRequired="true">
                                <option value="">{{ __('Choose') }}</option>
                                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $e->category_id === (string) $c->id)>{{ __t($c->category_name) }}{{ $c->cost_type === 'shared' ? ' (' . __('overhead') . ')' : '' }}</option>@endforeach
                            </x-forms.select>
                            @if (\AppModules\Finance\Services\Expenses::canPay())
                                <a href="javascript:;" class="f-13" id="fx-cat-new-open" style="margin-top: -8px; display: inline-block"><i class="fa fa-plus mr-1"></i>{{ __('New category') }}</a>
                                <div id="fx-cat-new" class="d-flex flex-wrap align-items-center mt-2 mb-3" style="gap: 8px; display: none !important">
                                    <input type="text" id="fx-cat-name" class="form-control form-control-sm" style="max-width: 220px" maxlength="191" placeholder="{{ __('Category name') }}">
                                    <select id="fx-cat-type" class="form-control form-control-sm" style="max-width: 260px">@foreach (\AppModules\Finance\Services\Expenses::COST_TYPES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select>
                                    <button type="button" class="btn btn-primary btn-sm" id="fx-cat-add">{{ __('Add') }}</button>
                                </div>
                                <script>
                                    $(function () {
                                        $('#fx-cat-new-open').on('click', function () { $('#fx-cat-new').attr('style', 'gap: 8px'); $('#fx-cat-name').trigger('focus'); $(this).hide(); });
                                        $('#fx-cat-add').on('click', function () {
                                            $.easyAjax({ url: @json(route('finance.expenses.categories.save')), type: 'POST', blockUI: true,
                                                data: { _token: '{{ csrf_token() }}', name: $('#fx-cat-name').val(), cost_type: $('#fx-cat-type').val(), inline: 1 },
                                                success: function (r) {
                                                    if (r.status !== 'success' || !r.id) { return; }
                                                    var label = r.name + (r.shared ? ' (' + @json(__('overhead')) + ')' : '');
                                                    $('#fx_cat').append($('<option>').val(r.id).text(label)).val(String(r.id));
                                                    if ($('#fx_cat').data('selectpicker')) { $('#fx_cat').selectpicker('refresh'); }
                                                    $('#fx-cat-new').attr('style', 'gap: 8px; display: none !important'); $('#fx-cat-name').val(''); $('#fx-cat-new-open').show();
                                                } });
                                        });
                                    });
                                </script>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="fx_project" :fieldLabel="__('Project (if for one)')" fieldName="project_id" search="true">
                                <option value="">{{ __('None') }}</option>
                                @foreach ($projects as $p)<option value="{{ $p->id }}" @selected((string) $e->project_id === (string) $p->id)>{{ $p->project_name }}</option>@endforeach
                            </x-forms.select>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Amount, GST included (₹)') }}<sup>*</sup></label>
                                <input type="number" step="0.01" min="0" name="price" id="fx_price" class="form-control" value="{{ $e->price }}" placeholder="0.00"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-1"><label data-label class="f-14 text-dark-grey">{{ __('GST in it (₹)') }}</label>
                                <input type="number" step="0.01" min="0" name="gst_amount" id="fx_gst" class="form-control" value="{{ (float) $e->gst_amount ?: '' }}" placeholder="{{ __('0 if none') }}"></div>
                            <div class="fx-rates mb-3"><span class="fx-muted mr-1">{{ __('Work out at') }}</span>
                                @foreach ([5, 12, 18, 28] as $r)<button type="button" data-fx-rate="{{ $r }}">{{ $r }}%</button>@endforeach</div>
                        </div>
                        <div class="col-md-6">
                            <x-forms.text fieldId="fx_from" fieldLabel="{{ $claim ? __('Paid to (shop, vendor)') : __('Vendor / paid to') }}" fieldName="purchase_from" :fieldValue="$e->purchase_from" :fieldPlaceholder="__('Name')" />
                        </div>
                        <div class="col-md-6">
                            <x-forms.text fieldId="fx_billno" :fieldLabel="__('Bill / invoice no.')" fieldName="bill_no" :fieldValue="$e->bill_no" :fieldPlaceholder="__('As on the bill')" />
                        </div>
                        @unless ($claim)
                            <div class="col-md-6">
                                <x-forms.text fieldId="fx_gstin" :fieldLabel="__('Vendor GSTIN')" fieldName="vendor_gstin" :fieldValue="$e->vendor_gstin" :fieldPlaceholder="__('For GST input credit')" />
                            </div>
                            <div class="col-md-6">
                                <x-forms.select fieldId="fx_paid" :fieldLabel="__('Paid by')" fieldName="paid_mode">
                                    @foreach (Expenses::MODES as $k => $l)<option value="{{ $k }}" @selected($paidMode === $k)>{{ __t($l) }}</option>@endforeach
                                    <option value="unpaid" @selected($paidMode === 'unpaid')>{{ __('Not paid yet (to pay later)') }}</option>
                                </x-forms.select>
                            </div>
                        @endunless
                        <div class="col-md-12">
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Bill (photo or PDF)') }}</label>
                                <input type="file" name="bill" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx">
                                @if ($e->bill)<span class="rc-help">{{ __('Attached:') }} <a href="{{ route('finance.expenses.bill', $e->id) }}" target="_blank">{{ $e->bill_name ?: __('the bill') }}</a> {{ __('— choose a file to replace it.') }}</span>@else<span class="rc-help">{{ __('Up to :v1 MB. Kept privately; only Finance and the approver see it.', ['v1' => Expenses::MAX_MB]) }}</span>@endif
                            </div>
                        </div>
                        <div class="col-md-12">
                            <x-forms.textarea fieldId="fx_desc" :fieldLabel="__('Notes')" fieldName="description" :fieldValue="$e->description" :fieldPlaceholder="__('Anything Finance should know')" />
                        </div>
                    </div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="fx-exp-save" class="mr-3" icon="check">{{ $e->id ? __('Save') : ($claim ? __('Send for approval') : __('Add expense')) }}</x-forms.button-primary>
                    <x-forms.button-cancel id="fx-exp-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('[data-fx-rate]').on('click', function () {
            var total = parseFloat($('#fx_price').val()) || 0, rate = parseFloat($(this).data('fx-rate'));
            if (total > 0) { $('#fx_gst').val((total * rate / (100 + rate)).toFixed(2)); }
        });
        $('#fx_gstin').on('input', function () { this.value = this.value.toUpperCase().trim(); });
        $('#fx-exp-save').on('click', function () { recruitSubmit('fx-exp-form', @json($url), 'fx-exp-save'); });
        $('#fx-exp-cancel').on('click', function () { recruitClose(@json($isFinance ? route('finance.expenses.index') : route('finance.claims.mine'))); });
        init(RIGHT_MODAL);
    });
</script>
