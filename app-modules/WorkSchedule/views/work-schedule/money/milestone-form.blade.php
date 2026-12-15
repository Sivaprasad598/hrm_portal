{{-- Add / edit a billing milestone (side panel, MoneyController): name, amount before GST, Epic it follows, due date;
     on edit, link an invoice of the project by hand. --}}
@php
    $budget = (float) $project->project_budget;
    $left = $budget > 0 ? max(0, $budget - $planned) : null;
    $save = $m->id ? route('work-schedule.milestones.update', [$project->id, $m->id]) : route('work-schedule.milestones.store', $project->id);
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="wsm-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $m->id ? __('Edit billing milestone') : __('Add billing milestone') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">
                        {{ __('A part of the contract that the client is billed for. Tie it to an Epic and it becomes ready to bill when all the work under that Epic is done; without an Epic, mark it delivered yourself.') }}
                        @if ($budget > 0)
                            <br><b>{{ __('Budget :v1 · in other milestones :v2 · left :v3', ['v1' => '₹' . number_format($budget), 'v2' => '₹' . number_format($planned), 'v3' => '₹' . number_format($left)]) }}</b>
                        @endif
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <x-forms.text fieldId="wsm_name" :fieldLabel="__('Milestone')" fieldName="name" :fieldRequired="true" :fieldValue="$m->name" :fieldPlaceholder="__('e.g. Zone 1 delivered')" />
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label data-label="true" for="wsm_amount">{{ __('Amount before GST (₹)') }}<sup>*</sup></label>
                                <input type="number" step="0.01" min="0" class="form-control" id="wsm_amount" name="amount" value="{{ $m->amount !== null ? (float) $m->amount : '' }}">
                                @if ($budget > 0)
                                    <div class="fx-rates wsm-pcts">
                                        @foreach ([10, 20, 25, 30, 50] as $pct)
                                            <button type="button" data-amount="{{ round($budget * $pct / 100, 2) }}">{{ $pct }}%</button>
                                        @endforeach
                                        @if ($left > 0)<button type="button" data-amount="{{ round($left, 2) }}">{{ __('What is left') }}</button>@endif
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label data-label="true" for="wsm_due">{{ __('Expected on') }}</label>
                                <input type="date" class="form-control" id="wsm_due" name="due_on" value="{{ $m->due_on }}">
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="form-group">
                                <label data-label="true" for="wsm_epic">{{ __('Ready to bill when this Epic is delivered') }}</label>
                                <select class="form-control" id="wsm_epic" name="epic_id">
                                    <option value="">{{ __('No Epic: I mark it delivered myself') }}</option>
                                    @foreach ($epics as $e)
                                        <option value="{{ $e->id }}" @selected((int) $m->epic_id === (int) $e->id)>{{ $e->heading }}</option>
                                    @endforeach
                                </select>
                                @if ($epics->isEmpty())<span class="rc-help">{{ __('This project has no Epics without a milestone. Add Epics on its Tracker tab to bill per Epic.') }}</span>@endif
                            </div>
                        </div>
                    </div>

                    @if ($m->id)
                        <div class="fx-box wsm-link">
                            <h6>{{ __('Invoice') }}</h6>
                            @if ($m->invoice_id)
                                <p class="f-13 mb-2">{{ __('Linked to invoice :v1.', ['v1' => DB::table('invoices')->where('id', $m->invoice_id)->value('invoice_number') ?: __('Draft')]) }}</p>
                                <button type="button" class="btn btn-secondary btn-sm" id="wsm-unlink">{{ __('Unlink the invoice') }}</button>
                            @elseif ($linkable->isNotEmpty())
                                <p class="f-13 text-dark-grey mb-2">{{ __('An invoice raised from the milestone is linked by itself. To link one made another way, choose it:') }}</p>
                                <div class="d-flex flex-wrap" style="gap: 8px">
                                    <select class="form-control" id="wsm-invoice" style="max-width: 320px">
                                        @foreach ($linkable as $inv)
                                            <option value="{{ $inv->id }}">{{ ($inv->invoice_number ?: __('Draft')) . ' · ₹' . number_format((float) $inv->sub_total) . ' · ' . \Carbon\Carbon::parse($inv->issue_date)->format(company()->date_format) }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="btn btn-secondary btn-sm" id="wsm-link">{{ __('Link') }}</button>
                                </div>
                            @else
                                <p class="f-13 text-dark-grey mb-0">{{ __('No invoice yet. Use "Raise invoice" on the Profitability tab.') }}</p>
                            @endif
                        </div>
                    @endif
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="wsm-save" class="mr-3" icon="check">{{ __('Save') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="wsm-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<style>
    .wsm-pcts { display: inline-flex; gap: 4px; margin-top: 6px; flex-wrap: wrap; }
    .wsm-pcts button { border: 1px solid #d0d5dd; background: #fff; border-radius: 6px; font-size: 12px; padding: 2px 8px; color: #475467; }
    .wsm-pcts button:hover { border-color: var(--epic-blue, #cb6b4f); color: var(--epic-blue, #cb6b4f); }
    .wsm-link { border: 1px solid #eaecf0; border-radius: 10px; padding: 14px 16px; margin-top: 4px; }
    .wsm-link h6 { font-size: 13.5px; font-weight: 600; margin: 0 0 8px; }
</style>
<script>
    $(function () {
        var back = @json(route('projects.show', $project->id) . '?tab=profitability');
        $('.wsm-pcts').on('click', 'button', function () { $('#wsm_amount').val($(this).data('amount')); });
        $('#wsm-save').on('click', function () { recruitSubmit('wsm-form', @json($save), 'wsm-save'); });
        $('#wsm-cancel').on('click', function () { recruitClose(back); });
        @if ($m->id)
            var link = function (id, button) {
                $.easyAjax({ url: @json(route('work-schedule.milestones.link', [$project->id, $m->id])), type: 'POST', blockUI: true, disableButton: true, buttonSelector: button,
                    data: { _token: '{{ csrf_token() }}', invoice_id: id }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
            };
            $('#wsm-link').on('click', function () { link($('#wsm-invoice').val(), '#wsm-link'); });
            $('#wsm-unlink').on('click', function () { link(0, '#wsm-unlink'); });
        @endif
    });
</script>
