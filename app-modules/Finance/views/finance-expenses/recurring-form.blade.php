{{-- Add / edit a recurring expense (side panel, ExpenseController::createRecurring / editRecurring). --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Expenses;
    $r = $row;
    $url = $r->id ? route('finance.expenses.recurring.update', $r->id) : route('finance.expenses.recurring.store');
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fx-rec-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $r->id ? __('Edit recurring expense') : __('Add recurring expense') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ __('Entered by itself as an approved company expense on each date. Dates already passed are entered when you save.') }}</div>
                    <div class="row">
                        <div class="col-md-8">
                            <x-forms.text fieldId="fx_r_item" :fieldLabel="__('What it is')" fieldName="item_name" :fieldValue="$r->item_name" :fieldRequired="true" :fieldPlaceholder="__('e.g. Office rent')" />
                        </div>
                        <div class="col-md-4">
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('First date') }}<sup>*</sup></label>
                                <input type="date" name="issue_date" class="form-control" value="{{ $r->issue_date ? \Carbon\Carbon::parse($r->issue_date)->toDateString() : '' }}"></div>
                        </div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="fx_r_rot" :fieldLabel="__('Repeats')" fieldName="rotation" :fieldRequired="true">
                                @foreach (Expenses::ROTATIONS as $k => $l)<option value="{{ $k }}" @selected($r->rotation === $k)>{{ __t($l) }}</option>@endforeach
                            </x-forms.select>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('How many times') }}</label>
                                <input type="number" min="1" step="1" name="billing_cycle" class="form-control" value="{{ $r->unlimited_recurring ? '' : $r->billing_cycle }}" placeholder="{{ __('Empty = until stopped') }}"></div>
                        </div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="fx_r_cat" :fieldLabel="__('Category')" fieldName="category_id" :fieldRequired="true">
                                <option value="">{{ __('Choose') }}</option>
                                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $r->category_id === (string) $c->id)>{{ __t($c->category_name) }}{{ $c->cost_type === 'shared' ? ' (' . __('overhead') . ')' : '' }}</option>@endforeach
                            </x-forms.select>
                        </div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="fx_r_project" :fieldLabel="__('Project (if for one)')" fieldName="project_id" search="true">
                                <option value="">{{ __('None') }}</option>
                                @foreach ($projects as $p)<option value="{{ $p->id }}" @selected((string) $r->project_id === (string) $p->id)>{{ $p->project_name }}</option>@endforeach
                            </x-forms.select>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Amount, GST included (₹)') }}<sup>*</sup></label>
                                <input type="number" step="0.01" min="0" name="price" id="fx_r_price" class="form-control" value="{{ $r->price }}" placeholder="0.00"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-1"><label data-label class="f-14 text-dark-grey">{{ __('GST in it (₹)') }}</label>
                                <input type="number" step="0.01" min="0" name="gst_amount" id="fx_r_gst" class="form-control" value="{{ (float) $r->gst_amount ?: '' }}" placeholder="{{ __('0 if none') }}"></div>
                            <div class="fx-rates mb-3"><span class="fx-muted mr-1">{{ __('Work out at') }}</span>
                                @foreach ([5, 12, 18, 28] as $rate)<button type="button" data-fx-rate="{{ $rate }}">{{ $rate }}%</button>@endforeach</div>
                        </div>
                        <div class="col-md-6">
                            <x-forms.text fieldId="fx_r_from" :fieldLabel="__('Vendor / paid to')" fieldName="purchase_from" :fieldValue="$r->purchase_from" :fieldPlaceholder="__('Name')" />
                        </div>
                        <div class="col-md-6">
                            <x-forms.text fieldId="fx_r_gstin" :fieldLabel="__('Vendor GSTIN')" fieldName="vendor_gstin" :fieldValue="$r->vendor_gstin" :fieldPlaceholder="__('For GST input credit')" />
                        </div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="fx_r_mode" :fieldLabel="__('Paid by')" fieldName="payment_method">
                                @foreach (Expenses::MODES as $k => $l)<option value="{{ $k }}" @selected($r->payment_method === $k)>{{ __t($l) }} ({{ __('auto-debit') }})</option>@endforeach
                                <option value="" @selected(!isset(Expenses::MODES[$r->payment_method ?? '']))>{{ __('Not paid yet - pay each one by hand') }}</option>
                            </x-forms.select>
                        </div>
                        <div class="col-md-12">
                            <x-forms.textarea fieldId="fx_r_desc" :fieldLabel="__('Notes')" fieldName="description" :fieldValue="$r->description" :fieldPlaceholder="__('Contract, account no. ...')" />
                        </div>
                    </div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="fx-rec-save" class="mr-3" icon="check">{{ __('Save') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="fx-rec-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('[data-fx-rate]').on('click', function () {
            var total = parseFloat($('#fx_r_price').val()) || 0, rate = parseFloat($(this).data('fx-rate'));
            if (total > 0) { $('#fx_r_gst').val((total * rate / (100 + rate)).toFixed(2)); }
        });
        $('#fx_r_gstin').on('input', function () { this.value = this.value.toUpperCase().trim(); });
        $('#fx-rec-save').on('click', function () { recruitSubmit('fx-rec-form', @json($url), 'fx-rec-save'); });
        $('#fx-rec-cancel').on('click', function () { recruitClose(@json(route('finance.expenses.recurring'))); });
        init(RIGHT_MODAL);
    });
</script>
