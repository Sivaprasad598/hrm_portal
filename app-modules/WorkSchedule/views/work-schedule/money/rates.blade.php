{{-- Staff cost settings (side panel, MoneyController::rates): the margin alert, paid overtime in project cost, and
     contract hourly rates that replace the salary-based cost of a person (contractors, freelancers). --}}
@php $fmt = company()->date_format; @endphp
<div class="row">
    <div class="col-sm-12">
        <div class="add-client bg-white rounded rc-form">
            <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Staff cost settings') }}</h4>
            <div class="p-20">
                <x-form id="wsr-settings" method="POST">
                    <div class="wsr-box">
                        <h6>{{ __('Project money') }}</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label data-label="true" for="wsr_margin">{{ __('Alert when the margin at completion is below (%)') }}</label>
                                    <input type="number" step="0.5" class="form-control" id="wsr_margin" name="margin_alert" value="{{ $setting->margin_alert !== null ? (float) $setting->margin_alert : '' }}" placeholder="{{ __('Empty: no alert') }}">
                                    <span class="rc-help">{{ __('Goes to the Alerts page and the bell of the people who see project profit.') }}</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label data-label="true">{{ __('Overtime') }}</label>
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" id="wsr_ot" name="ot_cost" value="1" @checked($setting->ot_cost ?? true)>
                                        <label class="form-check-label f-13" for="wsr_ot">{{ __('Count paid overtime in project cost') }}</label>
                                    </div>
                                    <span class="rc-help">{{ __('Paid months: the OT on the payslip. Months not paid yet: the overtime banked that month, at the salary\'s hourly value.') }}</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="wsr-settings-save">{{ __('Save') }}</button>
                    </div>
                </x-form>

                <div class="wsr-box">
                    <h6>{{ __('Contract rates') }}</h6>
                    <p class="f-13 text-dark-grey">{{ __('For contractors and freelancers paid by the hour: while a rate applies, each hour they log on a project costs the rate, in place of their salary or payslip.') }}</p>
                    @if ($rates->isNotEmpty())
                        <div class="table-responsive mb-3">
                            <table class="table table-sm wsr-table">
                                <thead><tr><th>{{ __('Person') }}</th><th>{{ __('Rate per hour') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th></th></tr></thead>
                                <tbody>
                                    @foreach ($rates as $r)
                                        <tr>
                                            <td>{{ $r->name }}@if ($r->note)<small class="d-block text-dark-grey">{{ $r->note }}</small>@endif</td>
                                            <td>₹{{ number_format((float) $r->hourly_rate, 2) }}</td>
                                            <td>{{ \Carbon\Carbon::parse($r->from_date)->translatedFormat($fmt) }}</td>
                                            <td>{{ $r->to_date ? \Carbon\Carbon::parse($r->to_date)->translatedFormat($fmt) : __('open') }}</td>
                                            <td class="text-right"><a href="javascript:;" class="text-dark-grey" data-wsr-del="{{ route('work-schedule.money.rates.destroy', $r->id) }}" title="{{ __('Remove') }}"><i class="fa fa-trash"></i></a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    <x-form id="wsr-rate" method="POST">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label data-label="true" for="wsr_user">{{ __('Person') }}<sup>*</sup></label>
                                    <select class="form-control select-picker" id="wsr_user" name="user_id" data-live-search="true" data-size="8">
                                        <option value="">--</option>
                                        @foreach ($staff as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->designation ? ' · ' . $p->designation : '' }}</option>@endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label data-label="true" for="wsr_rate">{{ __('Rate per hour (₹)') }}<sup>*</sup></label>
                                    <input type="number" step="0.01" min="0" class="form-control" id="wsr_rate" name="hourly_rate">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label data-label="true" for="wsr_from">{{ __('From') }}<sup>*</sup></label>
                                    <input type="date" class="form-control" id="wsr_from" name="from_date" value="{{ now()->startOfMonth()->toDateString() }}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label data-label="true" for="wsr_to">{{ __('To (empty: no end)') }}</label>
                                    <input type="date" class="form-control" id="wsr_to" name="to_date">
                                </div>
                            </div>
                            <div class="col-md-12">
                                <x-forms.text fieldId="wsr_note" :fieldLabel="__('Note')" fieldName="note" :fieldPlaceholder="__('e.g. Contract till March')" />
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="wsr-rate-save"><i class="fa fa-plus mr-1"></i>{{ __('Add rate') }}</button>
                    </x-form>
                </div>
            </div>
        </div>
    </div>
</div>
@include('recruitment.partials.submit-js')
<style>
    .wsr-box { border: 1px solid #eaecf0; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; }
    .wsr-box h6 { font-size: 14px; font-weight: 600; margin: 0 0 10px; color: #101828; }
    .wsr-table td, .wsr-table th { font-size: 13px; vertical-align: middle; }
</style>
<script>
    $(function () {
        if ($.fn.selectpicker) { $('#wsr_user').selectpicker(); }
        var post = function (url, data, button) {
            $.easyAjax({ url: url, type: 'POST', blockUI: true, disableButton: !!button, buttonSelector: button || null, data: data,
                success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        };
        $('#wsr-settings-save').on('click', function () { post(@json(route('work-schedule.money.settings')), $('#wsr-settings').serialize(), '#wsr-settings-save'); });
        $('#wsr-rate-save').on('click', function () { post(@json(route('work-schedule.money.rates.store')), $('#wsr-rate').serialize(), '#wsr-rate-save'); });
        $('[data-wsr-del]').on('click', function () {
            post($(this).data('wsr-del'), { _token: '{{ csrf_token() }}', _method: 'DELETE' }, null);
        });
    });
</script>
