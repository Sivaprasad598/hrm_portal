{{-- New / edit recurring invoice (side panel, RecurringInvoiceController::create / edit). New: from an invoice (its lines and
     wording are the template). Edit: timing, end, draft or issue; and the invoices it made. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\RecurringInvoices;
    $money = fn ($v) => \AppModules\Finance\Services\Receivables::money($v);
    $r = $schedule;
    $v = fn ($k, $d = null) => $r->$k ?? ($defaults[$k] ?? $d);
    $url = $r ? route('finance.recurring.update', $r->id) : route('finance.recurring.store');
    $form = $r ? (json_decode((string) $r->template, true) ?: []) : ($invoice ? \AppModules\Finance\Services\GstInvoice::toForm($invoice) : []);
    $endType = $r->end_type ?? 'never';
    $finished = $r && $r->status === 'finished';
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fm-rec-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $r ? $r->name : __('Recurring invoice') }}</h4>
                <div class="p-20">
                    @if (!$r && !$invoice)
                        @if ($picks->count())
                            <div class="rc-form-intro">{{ __('Choose the invoice to repeat: its client, lines, HSN / SAC, GST and wording are copied into each new invoice.') }}</div>
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Invoice') }}<sup>*</sup></label>
                                <select id="fm-rec-pick" class="form-control select-picker" data-live-search="true" data-size="10">
                                    <option value="">{{ __('Choose the invoice') }}</option>
                                    @foreach ($picks as $p)<option value="{{ $p->id }}">{{ $p->label }}</option>@endforeach
                                </select></div>
                        @else
                            <div class="rc-form-intro mb-0">{{ __('Make an invoice first (Finance → Invoices); a schedule repeats it.') }}</div>
                        @endif
                    @else
                        @if ($invoice)<input type="hidden" name="invoice_id" value="{{ $invoice->id }}">@endif
                        <div class="fx-box mt-0 mb-3">
                            <div class="d-flex justify-content-between flex-wrap" style="gap:8px">
                                <div><b>{{ $form['client_name'] ?? '—' }}</b>
                                    <div class="fx-muted">{{ __t($form['title'] ?? 'Tax Invoice') }} · {{ count($form['lines'] ?? []) }} {{ __t(\Illuminate\Support\Str::plural('line', count($form['lines'] ?? []))) }}
                                        @if ($invoice) · from {{ $invoice->status === 'draft' ? __('a draft') : $invoice->invoice_number }}@endif</div></div>
                                <div class="text-right"><span class="fx-muted">{{ __('Each invoice') }}</span>
                                    <div style="font-size:20px;font-weight:600">{{ $money(\AppModules\Finance\Services\GstInvoice::compute($form)['total']) }}</div></div>
                            </div>
                            <ul class="mb-0 mt-2 pl-3 f-13">@foreach (array_slice($form['lines'] ?? [], 0, 4) as $l)<li>{{ $l['name'] }}</li>@endforeach</ul>
                        </div>

                        @if ($finished)
                            <div class="rc-form-intro">{{ __('This schedule has finished (:v1 made). Make a new one from its last invoice to carry on.', ['v1' => $r->made_count]) }}</div>
                        @else
                            <div class="row">
                                <div class="col-md-12"><x-forms.text fieldId="fm_rec_name" :fieldLabel="__('Name')" fieldName="name" :fieldValue="$v('name')" :fieldRequired="true" :fieldPlaceholder="__('e.g. Acme · monthly GIS support')" /></div>
                                <div class="col-md-6">
                                    <x-forms.select fieldId="fm_rec_freq" :fieldLabel="__('How often')" fieldName="frequency" :fieldRequired="true">
                                        @foreach (RecurringInvoices::FREQUENCIES as $k => $l)<option value="{{ $k }}" @selected($v('frequency', 'monthly') === $k)>{{ __t($l) }}</option>@endforeach
                                    </x-forms.select>
                                </div>
                                <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Next invoice dated') }}<sup>*</sup></label>
                                    <input type="date" name="next_date" class="form-control" value="{{ $v('next_date') }}" min="{{ now()->toDateString() }}"></div></div>
                                <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Due after (days)') }}</label>
                                    <input type="number" min="0" max="365" name="due_after" class="form-control" value="{{ $v('due_after', 15) }}"></div></div>
                                <div class="col-md-6">
                                    <x-forms.select fieldId="fm_rec_end" :fieldLabel="__('Stops')" fieldName="end_type">
                                        <option value="never" @selected($endType === 'never')>{{ __('When paused or deleted') }}</option>
                                        <option value="count" @selected($endType === 'count')>{{ __('After a number of invoices') }}</option>
                                        <option value="date" @selected($endType === 'date')>{{ __('On a date') }}</option>
                                    </x-forms.select>
                                </div>
                                <div class="col-md-6 fm-rec-end" data-end="count"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Invoices in all') }}</label>
                                    <input type="number" min="1" max="600" name="end_count" class="form-control" value="{{ $r->end_count ?? 12 }}"></div></div>
                                <div class="col-md-6 fm-rec-end" data-end="date"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Last invoice on or before') }}</label>
                                    <input type="date" name="end_date" class="form-control" value="{{ $r->end_date ?? '' }}"></div></div>
                                <div class="col-md-12">
                                    <label data-label class="f-14 text-dark-grey">{{ __('Each new invoice') }}</label>
                                    @foreach (RecurringInvoices::MODES as $k => $l)
                                        <div class="custom-control custom-radio mb-1">
                                            <input type="radio" id="fm_rec_mode_{{ $k }}" name="mode" value="{{ $k }}" class="custom-control-input" @checked($v('mode', 'draft') === $k)>
                                            <label class="custom-control-label f-14" for="fm_rec_mode_{{ $k }}">{{ __t($l) }}</label>
                                        </div>
                                    @endforeach
                                    <div class="fx-muted f-12 mt-1 mb-3">{{ __('Issued gets the next GST number on its date. If something stops it (a missing HSN, a project whose PO is not verified) it is kept as a draft and the reason shown here.') }}</div>
                                </div>
                            </div>
                            <div class="rc-form-intro mb-0">{{ __('In line names, descriptions, the intro and notes,') }} <code>{month}</code> {{ __('becomes e.g. "December 2026",') }} <code>{period}</code> {{ __('"Oct 2026 – Dec 2026" for a quarter,') }} <code>{year}</code> {{ __('and') }} <code>{fy}</code> {{ __('the year and financial year.') }}</div>
                        @endif

                        @if ($r)
                            @if ($r->last_note)<div class="alert alert-warning mt-3 mb-0 f-13">{{ $r->last_note }}</div>@endif
                            @if (($made ?? collect())->count())
                                <h6 class="mt-4 mb-2 f-14">{{ __('Invoices made (:v1)', ['v1' => $r->made_count]) }}</h6>
                                <table class="table iv-table mb-0"><tbody>
                                    @foreach ($made as $m)
                                        <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($m->issue_date)->translatedFormat('d M Y') }}</td>
                                            <td><a href="{{ route('invoices.show', $m->id) }}">{{ $m->status === 'draft' ? __('Draft') : $m->invoice_number }}</a>
                                                @if ($m->status === 'draft')<span class="iv-pill iv-pill--grey ml-1">{{ __('to check') }}</span>@elseif ($m->status === 'canceled')<span class="iv-pill iv-pill--red ml-1">{{ __('cancelled') }}</span>@endif</td>
                                            <td class="text-right"><b>{{ $money($m->total) }}</b></td></tr>
                                    @endforeach
                                </tbody></table>
                            @endif
                        @endif
                    @endif
                </div>
                <x-form-actions>
                    @if (($r || $invoice) && !$finished)<x-forms.button-primary id="fm-rec-save" class="mr-3" icon="check">{{ $r ? __('Save') : __('Start repeating') }}</x-forms.button-primary>@endif
                    <x-forms.button-cancel id="fm-rec-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var showEnd = function () { var t = $('#fm_rec_end').val(); $('.fm-rec-end').each(function () { $(this).toggle($(this).data('end') === t); }); };
        $('#fm_rec_end').on('change', showEnd); showEnd();
        $('#fm-rec-pick').on('change', function () {
            if (!this.value) { return; }
            $.easyAjax({ url: @json(route('finance.recurring.create')) + '?invoice=' + this.value, type: 'GET', blockUI: true,
                success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
        });
        $('#fm-rec-save').on('click', function () { recruitSubmit('fm-rec-form', @json($url), 'fm-rec-save'); });
        $('#fm-rec-cancel').on('click', function () { recruitClose(@json(route('finance.recurring.index'))); });
        init(RIGHT_MODAL);
    });
</script>
