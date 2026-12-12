@extends('layouts.app')

@push('styles')
    <style>
        /* The pay table is wide and long: the headings stay at the top, S.No and the
           name stay at the left, the totals at the bottom, while the figures scroll.
           (The theme clips tables - overflow: hidden - which would stop all of that.) */
        .payroll-table { overflow: visible !important; border-collapse: separate; border-spacing: 0; }
        .payroll-table th, .payroll-table td { white-space: nowrap; }
        .payroll-table thead th { position: sticky; top: 0; z-index: 3; background: #f8f9fa !important; box-shadow: inset 0 -1px 0 #dee2e6; }
        .payroll-table .col-sno { position: sticky; left: 0; z-index: 2; width: 56px; min-width: 56px; max-width: 56px; background: #fff; }
        .payroll-table .col-name { position: sticky; left: 56px; z-index: 2; background: #fff; box-shadow: inset -1px 0 0 #dee2e6; }
        .payroll-table thead .col-sno, .payroll-table thead .col-name { z-index: 4; }
        .payroll-table tbody tr:hover > .col-sno, .payroll-table tbody tr:hover > .col-name { background: #f2f4f7; }
        .payroll-table tfoot td { position: sticky; bottom: 0; z-index: 3; font-weight: 600; background: #f8f9fa; box-shadow: inset 0 1px 0 #dee2e6; }
        .payroll-table tfoot .col-sno, .payroll-table tfoot .col-name { z-index: 4; background: #f8f9fa; }
        .bootstrap-select .dropdown-menu { z-index: 1060; }
        /* Each row's own switches: late deduction, PF / ESI for the days paid */
        .pr-row-switches { display: flex; flex-wrap: wrap; gap: 4px 12px; margin-top: 4px; }
        .pr-row-switch { display: inline-flex !important; align-items: center; gap: 5px; font-size: 11px !important; line-height: 1.3; color: #667085; margin: 0 !important; cursor: pointer; white-space: nowrap; font-weight: 400; }
        .pr-row-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
        .pr-row-knob { position: relative; width: 24px; height: 14px; border-radius: 7px; background: #d0d5dd; transition: background .15s; flex: none; }
        .pr-row-knob::after { content: ''; position: absolute; top: 2px; left: 2px; width: 10px; height: 10px; border-radius: 50%; background: #fff; transition: left .15s; }
        .pr-row-switch input:checked + .pr-row-knob { background: #12b76a; }
        .pr-row-switch input:checked + .pr-row-knob::after { left: 12px; }
        .pr-row-switch.is-own { color: #b54708; font-weight: 600; }
        .pr-row-switch.is-own .pr-row-knob { box-shadow: 0 0 0 2px #fdb022; }
        .pr-row-switch.is-locked { cursor: not-allowed; opacity: .6; }
        .pr-row-switch input:focus-visible + .pr-row-knob { outline: 2px solid #1d82f5; outline-offset: 1px; }
    </style>
@endpush

@section('content')
    @php
        $money = fn ($v) => '₹' . number_format((float) $v, 2);
        $short = function ($v) {
            $v = (float) $v;
            return $v >= 100000 ? '₹' . number_format($v / 100000, 2) . 'L' : '₹' . number_format($v);
        };
        $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    @endphp

    <div class="content-wrapper arw-dash">

        {{-- What is being costed (hidden until "Filters" at the top right) --}}
        @include('sections.card-filter-toggle', ['card' => '#pr-filter-card', 'active' => !empty($selectedEmployees) || !empty($departmentId) || !empty($branchId) || $includeUnpaid])
        <div class="card bg-white border-0 b-shadow-4 mb-3" id="pr-filter-card">
            <div class="card-body p-3">
                <form method="GET" action="{{ route('payroll-run.index') }}" id="payroll-filters">
                    <div class="row align-items-end">
                        <div class="col-md-2 mb-2">
                            <label class="f-12 text-dark-grey">@lang('app.month')</label>
                            <select name="month" class="form-control f-14">
                                @foreach (range(1, 12) as $m)
                                    <option value="{{ $m }}" @selected($m === $month)>
                                        {{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-1 mb-2">
                            <label class="f-12 text-dark-grey">@lang('app.year')</label>
                            <select name="year" class="form-control f-14">
                                @foreach (range(now()->year - 3, now()->year) as $y)
                                    <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="f-12 text-dark-grey">{{ __('Branch') }}</label>
                            <select name="branch" id="branch-filter" class="form-control f-14">
                                <option value="">{{ __('All') }}</option>
                                @foreach ($branches as $id => $name)
                                    <option value="{{ $id }}" @selected((string) $id === (string) $branchId)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Division first: picking one narrows the Employee list to that division. --}}
                        <div class="col-md-2 mb-2">
                            <label class="f-12 text-dark-grey">{{ __('Division') }}</label>
                            <select name="department" id="division-filter" class="form-control f-14" data-live-search="true">
                                <option value="">{{ __('All') }}</option>
                                @foreach ($departments as $id => $name)
                                    <option value="{{ $id }}" @selected((string) $id === (string) $departmentId)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="f-12 text-dark-grey">@lang('app.employee')</label>
                            <select name="employees[]" id="employee-filter" class="form-control f-14" multiple
                                    data-live-search="true" title="{{ __('Everyone') }}">
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}" data-division="{{ $employee->department_id }}"
                                            data-subtext="{{ $employee->employee_id }}"
                                            @selected(in_array((string) $employee->id, $selectedEmployees))>
                                        {{ $employee->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <button type="submit" class="btn btn-primary f-14 w-100">@lang('app.apply')</button>
                        </div>
                        <div class="col-12">
                            {{-- People taken from the biometric devices have no salary
                                 on record yet, so they are out of the way by default. --}}
                            <label class="f-12 text-lightest mb-0">
                                <input type="checkbox" name="include_unpaid" value="1" @checked($includeUnpaid)
                                       onchange="this.form.submit()">
                                {{ __('Include employees with no salary on record') }}
                            </label>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- Who payroll cannot value, said up front. Without this they are
             simply absent, and only a failed run would reveal why. --}}
        @if ($leftOut['total'] > 0)
            <div class="alert alert-info f-13 d-flex align-items-start pr-alert" data-pr-alert="unpaid">
                <i class="fa fa-info-circle mr-2 mt-1"></i>
                <div class="mr-auto">
                    <strong>{{ __(':v1 of :v2 employees cannot be paid yet.', ['v1' => $leftOut['total'], 'v2' => $leftOut['active']]) }}</strong>
                    @if ($leftOut['no_ctc'] > 0)
                        {{ $leftOut['no_ctc'] }} {{ __('have no salary on record') }}{{ $leftOut['no_code'] > 0 ? ',' : '.' }}
                    @endif
                    @if ($leftOut['no_code'] > 0)
                        {{ $leftOut['no_code'] }} {{ __('have a salary but no employee code.') }}
                    @endif
                    {{ __('Fill them in for everybody at once with the') }}
                    <a href="{{ route('employee-import.index') }}"><strong>{{ __('spreadsheet import') }}</strong></a>,
                    or one at a time under <a href="{{ route('employees.index') }}">{{ __('Employees') }}</a>.
                    @unless ($includeUnpaid)
                        <span class="text-lightest">{{ __('They are left off the table below until then.') }}</span>
                    @endunless
                </div>
                @unless ($includeUnpaid)
                    <a class="btn btn-sm btn-outline-secondary ml-2 flex-shrink-0"
                       href="{{ route('payroll-run.index', array_merge(request()->query(), ['include_unpaid' => 1])) }}">
                        {{ __('Show them') }}
                    </a>
                @endunless
                <button type="button" class="close pr-alert-close" data-dismiss="alert" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
        @endif

        {{-- The figure payroll deducts is written on to the employee; the Income
             Tax screen recomputes it. Nothing else would say they disagree. --}}
        @if (($taxDrift['drifted'] ?? 0) > 0)
            <div class="alert alert-warning f-13 d-flex align-items-start pr-alert" data-pr-alert="tax">
                <i class="fa fa-exclamation-triangle mr-2 mt-1"></i>
                <div class="mr-auto">
                    <strong>{{ __(':v1 employee(s) are having the wrong income tax deducted.', ['v1' => $taxDrift['drifted']]) }}</strong>
                    {{ __('What payroll takes off no longer matches what the calculation says — usually because a salary,') }}
                    {{ __('a declaration or the rates have changed since it was last set.') }}
                </div>
                <a class="btn btn-sm btn-outline-secondary ml-2 flex-shrink-0" href="{{ route('income-tax.index') }}">
                    {{ __('Put it right') }}
                </a>
                <button type="button" class="close pr-alert-close" data-dismiss="alert" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
        @endif

        @if ($isCurrentMonth)
            <div class="alert alert-warning f-13 pr-alert" data-pr-alert="running">
                <strong>{{ __(':v1 is still running', ['v1' => $monthName]) }}</strong> (until {{ $cycle->end->format('d M') }}).
                {{ __('The figures below are an estimate from the days so far. Payslips can be issued from') }}
                {{ $cycle->end->copy()->addDay()->format('d M') }}{{ $autoPayslips ? ', when drafts are also made automatically' : '' }} —
                a payslip issued now would leave the rest of the cycle unpaid once it is locked.
                <button type="button" class="close pr-alert-close" data-dismiss="alert" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
        @elseif ($deviceBehind)
            <div class="alert alert-warning f-13 pr-alert" data-pr-alert="device">
                <strong>{{ __('Device attendance only reaches :v1.', ['v1' => $deviceThrough ? $deviceThrough->format('d M') : 'no date']) }}</strong>
                {{ __('Employees on the biometric device cannot be paid for') }} {{ $monthName }} {{ __('until it reaches') }}
                {{ $cycle->end->format('d M') }}. <a href="{{ route('biometric.overview') }}">{{ __('Pull now on Biometric → Overview') }}</a>.
                <button type="button" class="close pr-alert-close" data-dismiss="alert" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
        @endif

        {{-- How this run is worked out (the company's Payroll Settings switches; an employee can have their
             own on their row) and who has what this period: each count opens the list of employees. --}}
        <div class="card bg-white border-0 b-shadow-4 mb-3">
            <div class="card-body p-3 d-flex flex-wrap align-items-center">
                @foreach (\App\Http\Controllers\PayrollRunController::SWITCH_LABELS as $key => $label)
                    <div class="custom-control custom-switch mr-4 mb-1" title="{{ $canSwitch ? 'For everyone, this and every month; employees with their own setting keep it' : 'Only those who can change Payroll Settings' }}">
                        <input type="checkbox" class="custom-control-input pr-switch" id="pr-switch-{{ $key }}" data-switch="{{ $key }}"
                               @checked($switches[$key]) @disabled(!$canSwitch)>
                        <label class="custom-control-label f-13 text-dark-grey" for="pr-switch-{{ $key }}">{{ $label }}</label>
                    </div>
                @endforeach
                <div class="ml-md-auto d-flex flex-wrap">
                    @foreach ($counts as $key => $c)
                        <a href="#" class="pr-count btn btn-sm btn-outline-secondary f-12 mr-2 mb-1 py-1 {{ $c['people'] === [] ? 'disabled' : '' }}"
                           data-count="{{ $key }}" title="{{ $c['hint'] }}">
                            {{ $c['label'] }} <span class="badge badge-{{ $c['people'] === [] ? 'light' : 'primary' }} ml-1">{{ count($c['people']) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- What the month costs --}}
        <div class="row mb-3">
            @php
                $tiles = [
                    ['Employees', number_format($totals['employees']), 'text-dark-grey',
                        $totals['generated'] . ' already paid · ' . $totals['blocked'] . ' cannot be paid'],
                    ['Gross', $short($totals['gross']), 'text-dark-grey', 'CTC ÷ 12, before deductions'],
                    ['Deductions', $short($totals['deductions']), 'text-yellow',
                        'PF ' . $short($totals['pf']) . ' · ESI ' . $short($totals['esi']) . ' · PT ' . $short($totals['pt'])],
                    ['Total payable', $short($totals['final_net']), 'text-primary',
                        $totals['after_lop'] > 0 ? 'after ' . $short($totals['after_lop']) . ' LOP' : 'no LOP this month'],
                ];
            @endphp
            @foreach ($tiles as [$label, $value, $colour, $sub])
                <div class="col-md-3 col-6 mb-2">
                    <div class="card bg-white border-0 b-shadow-4 h-100">
                        <div class="card-body p-3">
                            <p class="mb-1 f-12 text-lightest text-uppercase">{{ $label }}</p>
                            <h4 class="mb-0 f-21 {{ $colour }}" data-tile="{{ $label }}">{{ $value }}</h4>
                            <p class="mb-0 f-11 text-lightest">{{ $sub }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- The pay table --}}
        <div class="card bg-white border-0 b-shadow-4 mb-3">
            <div class="card-header bg-white border-bottom d-flex align-items-center flex-wrap p-3">
                <div class="mr-auto">
                    <h6 class="mb-0 f-14">{{ $monthName }} {{ __('payroll') }}</h6>
                    <p class="mb-0 f-12 text-lightest">
                        {{ $cycle->start->format('d M Y') }} to {{ $cycle->end->format('d M Y') }}
                        ({{ $cycle->days() }} {{ __('days') }}){{ $cycle->start->day === 1 ? '' : ' · pay cycle set to start on the ' . $cycle->start->day . 'th' }}
                        &middot; every figure here is what the payslip will say.
                    </p>
                </div>

                {{-- Dashboard, Pay Elements and Export: at the top right, on the tab row
                     (Salary Statement is a tab of its own) --}}
                @push('page-tab-actions')
                    <a class="btn-secondary rounded f-14" href="{{ route('payroll-dashboard.index') }}"><i class="fa fa-chart-pie mr-1"></i> {{ __('Dashboard') }}</a>
                    <a class="btn-secondary rounded f-14" href="{{ route('pay-elements.index', ['month' => $month, 'year' => $year]) }}"><i class="fa fa-sliders-h mr-1"></i> {{ __('Pay Elements') }}</a>
                    <a class="btn-secondary rounded f-14" href="{{ route('payroll-run.export', request()->query()) }}"><i class="fa fa-file-excel mr-1"></i> {{ __('Export to Excel') }}</a>
                @endpush

                {{-- Which design these payslips will be issued in. Said here
                     because this is where they are issued, and because it is
                     fixed on each slip at that moment: changing it afterwards
                     does not restyle anything already generated. --}}
                <span class="f-12 text-lightest mr-3">
                    {{ __('Payslip design:') }}
                    <strong class="text-dark-grey">{{ $payslipTemplateName }}</strong>
                    <a href="{{ route('payslip-template.preview', $payslipTemplate) }}" target="_blank"
                       class="ml-1" title="{{ __('Preview this design') }}">{{ __('preview') }}</a>
                    @if (user()->permission('manage_company_setting') == 'all')
                        <a href="{{ route('payslip-settings.index') }}#payslipTemplateTabPane" class="ml-1">{{ __('change') }}</a>
                    @endif
                </span>

                @php $otRules = \App\Services\Attendance\WorkRules::forCompany(company()->id); @endphp
                @if ($otRules && $otRules->s->ot_enabled && ($otRules->s->ot_mode ?? 'bank') === 'pay')
                    <button type="button" class="btn btn-sm btn-outline-primary mr-2" id="calculate-ot"
                            title="Put each employee's overtime for this period on the run as an editable line">
                        <i class="fa fa-clock mr-1"></i> Calculate overtime
                    </button>
                @endif


                {{-- LOP days HR decides (the calculation sheet's LOP): download the sheet, fill LOP Days, upload --}}
                <a href="{{ route('payroll-run.lop-sheet', ['month' => $month, 'year' => $year]) }}" class="btn btn-sm btn-outline-secondary mr-2 no-swap" download
                   title="{{ __('Every employee for this period, with the LOP days already set') }}">
                    <i class="fa fa-file-excel mr-1"></i> LOP sheet
                </a>
                <button type="button" class="btn btn-sm btn-outline-primary mr-2" id="upload-lop"
                        title="{{ __('Upload the filled LOP sheet: the period is paid as its days less these LOP days') }}">
                    <i class="fa fa-upload mr-1"></i> Upload LOP days
                </button>
                <input type="file" id="lop-file" accept=".xlsx,.xls,.csv" class="d-none">

                <button type="button" class="btn btn-sm btn-primary" id="generate-all"
                        @if ($isCurrentMonth) title="Available from {{ $cycle->end->copy()->addDay()->format('d M') }}" @endif
                        @disabled($isCurrentMonth || $totals['payable'] - $totals['generated'] < 1)>
                    <i class="fa fa-bolt mr-1"></i>
                    {{ __('Generate') }} {{ max(0, $totals['payable'] - $totals['generated']) }} {{ __('payslip(s)') }}
                </button>
            </div>

            <div class="table-responsive" style="max-height: 70vh">
                <table class="table table-hover mb-0 f-13 payroll-table" style="overflow: visible !important">
                    <thead>
                        <tr>
                            <th class="col-sno">{{ __('S.No') }}</th>
                            <th class="col-name">{{ __('Employee Name') }}</th>
                            <th class="text-right">{{ __('Gross') }}</th>
                            <th class="text-right">{{ __('Basic') }}</th>
                            <th class="text-right">HRA</th>
                            <th class="text-right">CA</th>
                            <th class="text-right">LTA</th>
                            <th class="text-right">CEA</th>
                            <th class="text-right">{{ __('Special Allowance') }}</th>
                            <th class="text-right">PF</th>
                            <th class="text-right">{{ __('PF After LOP') }}</th>
                            <th class="text-right">{{ __('ESI After LOP') }}</th>
                            <th class="text-right">ESI</th>
                            <th class="text-right">PT</th>
                            <th class="text-right">TDS</th>
                            <th class="text-right">{{ __('Net Salary') }}</th>
                            <th class="text-center">LOP</th>
                            <th class="text-center">{{ __('No.of. Days') }}</th>
                            <th class="text-center">{{ __('Present Days') }}</th>
                            <th class="text-right">{{ __('Per day') }}</th>
                            <th class="text-right">{{ __('After LOP') }}</th>
                            <th class="text-right">{{ __('Extras') }}</th>
                            <th class="text-right">{{ __('Net Salary') }}</th>
                            <th>{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    {{-- The rows load in slices after the page (payroll-run.rows): the whole table in one answer was
                         1.5 MB for 357 people and the hosting refused it with a bare 500. --}}
                    <tbody id="pr-rows" data-url="{{ route('payroll-run.rows', request()->except(['offset', '_token'])) }}">
                        @if ($rows === [])
                            <tr>
                                <td colspan="24" class="text-center text-lightest p-4">
                                    {{ __('No employees match these filters.') }}
                                </td>
                            </tr>
                        @else
                            <tr class="pr-rows-loading">
                                <td colspan="24" class="text-center text-lightest p-4">
                                    <i class="fa fa-circle-notch fa-spin mr-1"></i> {{ __('Loading') }} <span class="pr-rows-progress">{{ count($rows) }}</span> employees…
                                </td>
                            </tr>
                        @endif
                    </tbody>
                    @if ($rows !== [])
                        <tfoot>
                            <tr>
                                <td class="col-sno"></td>
                                <td class="col-name">{{ __('Total — :v1', ['v1' => $monthName]) }}</td>
                                <td class="text-right" data-total="gross">{{ number_format($totals['gross'], 2) }}</td>
                                <td colspan="6"></td>
                                <td class="text-right" data-total="pf_full">{{ number_format($totals['pf_full'], 2) }}</td>
                                <td class="text-right" data-total="pf">{{ number_format($totals['pf'], 2) }}</td>
                                <td class="text-right" data-total="esi">{{ number_format($totals['esi'], 2) }}</td>
                                <td class="text-right" data-total="esi_full">{{ number_format($totals['esi_full'], 2) }}</td>
                                <td class="text-right" data-total="pt">{{ number_format($totals['pt'], 2) }}</td>
                                <td class="text-right" data-total="tds">{{ number_format($totals['tds'], 2) }}</td>
                                <td class="text-right" data-total="net">{{ number_format($totals['net'], 2) }}</td>
                                <td class="text-center" data-total="lop_days">{{ $num($totals['lop_days']) }}</td>
                                <td colspan="3"></td>
                                <td class="text-right" data-total="after_lop">{{ number_format($totals['after_lop'], 2) }}</td>
                                <td class="text-right f-11">
                                    @if ($totals['extra_earnings'] > 0)<span class="text-success">+{{ number_format($totals['extra_earnings'], 2) }}</span>@endif
                                    @if ($totals['extra_deductions'] > 0)<span class="text-red d-block">−{{ number_format($totals['extra_deductions'], 2) }}</span>@endif
                                    @if ($totals['extra_earnings'] <= 0 && $totals['extra_deductions'] <= 0)—@endif
                                </td>
                                <td class="text-right" data-total="final_net">{{ number_format($totals['final_net'], 2) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        <p class="f-11 text-lightest">
            PF is both sides together, capped at the wage ceiling; ESI likewise, where the salary is within
            the limit; Net Salary is gross less PF, ESI and PT; After LOP is the unpaid days at the per-day rate.
            {{ __('The rates are on the payroll settings screen.') }}
        </p>
    </div>

{{-- Close buttons on the notices above: a closed one stays closed for this
     browser session (per month), so it does not return on every Apply. --}}
<style>
    .pr-alert { position: relative; padding-right: 44px !important; }
    .pr-alert-close { position: absolute; top: 8px; right: 12px; float: none; font-size: 20px; line-height: 1; opacity: .55; padding: 2px 6px; }
    .pr-alert-close:hover { opacity: .9; }
</style>
<script>
    (function () {
        var period = @json(($monthName ?? '') . '');
        document.querySelectorAll('.pr-alert').forEach(function (box) {
            var key = 'pr-alert:' + box.dataset.prAlert + ':' + period;
            try { if (sessionStorage.getItem(key)) { box.remove(); return; } } catch (e) {}
            box.querySelector('.pr-alert-close').addEventListener('click', function () {
                try { sessionStorage.setItem(key, '1'); } catch (e) {}
                box.remove();
            });
        });
    })();
</script>

{{-- OT bank for one employee and this period (inside the content section: outside it, it was printed above <!doctype>) --}}
<div class="modal fade" id="pr-count-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title f-16"><span id="pr-count-title"></span> <span class="badge badge-primary ml-1" id="pr-count-n"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body f-13 p-0">
                <p class="f-12 text-lightest px-3 pt-3 mb-2" id="pr-count-hint"></p>
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th class="pl-3">#</th><th>{{ __('Employee') }}</th><th>{{ __('Code') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Detail') }}</th></tr></thead>
                    <tbody id="pr-count-list"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="ot-bank-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title f-16">{{ __('Overtime balance:') }} <span id="ot-name"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body f-13">
                <table class="table table-sm mb-3">
                    <tr><td class="text-dark-grey">{{ __('Brought forward') }}</td><td class="text-right" id="ot-bf"></td></tr>
                    <tr><td class="text-dark-grey">{{ __('Overtime this period') }}</td><td class="text-right" id="ot-earned"></td></tr>
                    <tr class="font-weight-600"><td>{{ __('Available') }}</td><td class="text-right" id="ot-available"></td></tr>
                    <tr><td class="text-dark-grey">{{ __('LOP days this period') }}</td><td class="text-right" id="ot-lop"></td></tr>
                </table>

                <div class="form-group">
                    <label class="f-13 mb-1">{{ __('Cover LOP days') }} <span class="text-lightest">{{ __('(up to') }} <span id="ot-cover-max"></span>; a day = <span id="ot-dayh"></span>)</span></label>
                    <div class="d-flex align-items-center">
                        <input type="number" step="0.5" min="0" id="ot-cover" class="form-control form-control-sm mr-2" style="max-width:120px">
                        <span class="text-dark-grey mr-auto">{{ __('uses') }} <b id="ot-cover-hours">0h</b></span>
                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="ot-cover-all">{{ __('Cover max') }}</button>
                    </div>
                </div>
                <div class="form-group">
                    <label class="f-13 mb-1">{{ __('Encash hours') }} <span class="text-lightest">{{ __('(at') }} <span id="ot-hourly"></span> {{ __('an hour)') }}</span></label>
                    <div class="d-flex align-items-center">
                        <input type="number" step="0.01" min="0" id="ot-encash" class="form-control form-control-sm mr-2" style="max-width:120px">
                        <span class="text-dark-grey mr-auto">{{ __('pays') }} <b id="ot-encash-amount">₹0.00</b></span>
                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="ot-encash-rest" title="{{ __('Encash every hour the LOP cover does not use') }}">{{ __('Encash the rest') }}</button>
                    </div>
                    <small class="text-lightest d-none" id="ot-encash-rest-note">Encashing what is left after the cover; changing the days updates it.</small>
                </div>
                <p class="mb-0">{{ __('Carried forward:') }} <b id="ot-left"></b></p>

                <details class="mt-3">
                    <summary class="text-dark-grey">{{ __('Correct the balance (HR / Admin)') }}</summary>
                    <div class="d-flex mt-2">
                        <input type="number" step="0.5" id="ot-adjust-hours" class="form-control form-control-sm mr-2" style="max-width:120px" placeholder="{{ __('+/- hours') }}">
                        <input type="text" id="ot-adjust-reason" class="form-control form-control-sm mr-2" placeholder="{{ __('Reason') }}" maxlength="400">
                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="ot-adjust">{{ __('Correct') }}</button>
                    </div>
                </details>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary btn-sm" id="ot-save">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
    <script>
        $(function () {
            $('#employee-filter').selectpicker({
                liveSearch: true,
                actionsBox: true,
                hideDisabled: true,
                selectedTextFormat: 'count > 2',
                countSelectedText: '{0} employees',
                noneSelectedText: 'Everyone',
                container: 'body',
                width: '100%'
            });

            $('#division-filter').selectpicker({
                liveSearch: true,
                container: 'body',
                width: '100%'
            });

            // Employee list follows the Division: only that division's people
            // can be picked, and picks from another division are dropped.
            function filterEmployeesByDivision() {
                var division = String($('#division-filter').val() || '');
                $('#employee-filter option').each(function () {
                    var match = division === '' || String($(this).data('division')) === division;
                    $(this).prop('hidden', !match).prop('disabled', !match);
                    if (!match) {
                        $(this).prop('selected', false);
                    }
                });
                $('#employee-filter').selectpicker('refresh');
            }
            $('#division-filter').on('changed.bs.select change', filterEmployeesByDivision);
            filterEmployeesByDivision();

            // ---- the table's rows, a slice at a time (each answer stays small) ----
            (function loadRows() {
                var body = $('#pr-rows'), url = body.data('url');
                if (!body.find('.pr-rows-loading').length) { return; }
                var sep = url.indexOf('?') === -1 ? '?' : '&';
                function slice(offset) {
                    $.ajax({ url: url + sep + 'offset=' + offset, type: 'GET', headers: { 'Accept': 'application/json' } })
                        .done(function (r) {
                            if (!r || r.status !== 'success') { return failed(offset); }
                            body.find('.pr-rows-loading').before(r.html);
                            body.find('.pr-rows-progress').text(r.loaded + ' of ' + r.total);
                            if (r.next !== null && r.next !== undefined) { slice(r.next); } else { body.find('.pr-rows-loading').remove(); }
                        })
                        .fail(function () { failed(offset); });
                }
                function failed(offset) {
                    body.find('.pr-rows-loading td').html('Some employees could not be loaded. <a href="#" class="pr-rows-retry">Try again</a>');
                    body.find('.pr-rows-retry').one('click', function (e) {
                        e.preventDefault();
                        body.find('.pr-rows-loading td').html('<i class="fa fa-circle-notch fa-spin mr-1"></i> Loading <span class="pr-rows-progress"></span> employees…');
                        slice(offset);
                    });
                }
                slice(0);
            })();

            var csrf = '{{ csrf_token() }}';
            var generateRoute = "{{ route('payroll-run.generate') }}";
            var month = {{ $month }}, year = {{ $year }};

            // ---- calculation switches: the company's (top) and an employee's own (row) ----
            $('.pr-switch').on('change', function () {
                var box = $(this), on = box.is(':checked');
                $.post("{{ route('payroll-run.switch') }}", { _token: csrf, 'switch': box.data('switch'), on: on ? 1 : 0 })
                    .done(function (r) {
                        Swal.fire({ icon: 'success', text: r.message, timer: 1800, showConfirmButton: false });
                        PageSwap.reload();
                    })
                    .fail(function (x) {
                        box.prop('checked', !on);
                        Swal.fire({ icon: 'error', text: (x.responseJSON && x.responseJSON.message) || 'Could not save the setting.' });
                    });
            });

            var totals = {!! json_encode(collect($totals)->only(['gross', 'pf_full', 'pf', 'esi', 'esi_full', 'pt', 'tds', 'net', 'lop_days', 'after_lop', 'extra_earnings', 'extra_deductions', 'final_net'])) !!};
            var fmt = function (v) { return Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
            var shortFmt = function (v) { return v >= 100000 ? '₹' + (v / 100000).toFixed(2) + 'L' : '₹' + Math.round(v).toLocaleString('en-IN'); };

            // A row's switch: the employee's own setting for this period (back to "as the company" when it matches
            // the company's); the row comes back worked out again.
            $(document).on('change', '.pr-row-toggle', function () {
                var box = $(this), on = box.is(':checked'), userId = box.data('user');
                var value = (on ? 1 : 0) === Number(box.data('company')) ? 'company' : (on ? 'on' : 'off');
                box.prop('disabled', true);
                $.post("{{ route('payroll-run.row-switch') }}", { _token: csrf, user_id: userId, 'switch': box.data('switch'), value: value,
                    month: month, year: year, serial: box.closest('tr').data('serial') })
                    .done(function (r) {
                        if (r.status === 'success') { swapRow(userId, r); return; }
                        box.prop('checked', !on).prop('disabled', false);
                        Swal.fire({ icon: 'error', text: r.message });
                    })
                    .fail(function (x) {
                        box.prop('checked', !on).prop('disabled', false);
                        Swal.fire({ icon: 'error', text: (x.responseJSON && x.responseJSON.message) || 'Could not apply the setting.' });
                    });
            });

            // The row worked out again replaces the old one; the totals and tiles move by the difference.
            function swapRow(userId, r) {
                if (r.status !== 'success') { Swal.fire({ icon: 'error', text: r.message }); return; }
                var old = $('tr[data-row="' + userId + '"]'), before = old.data('fig') || {};
                var fresh = $(r.html);
                old.replaceWith(fresh);
                Object.keys(totals).forEach(function (k) {
                    totals[k] = (totals[k] || 0) + ((r.figures[k] || 0) - (before[k] || 0));
                    var cell = $('[data-total="' + k + '"]');
                    cell.text(k === 'lop_days' ? (Math.round(totals[k] * 100) / 100).toString() : fmt(totals[k]));
                });
                $('[data-tile="Gross"]').text(shortFmt(totals.gross));
                $('[data-tile="Deductions"]').text(shortFmt(totals.pf + totals.esi + totals.pt + totals.tds));
                $('[data-tile="Total payable"]').text(shortFmt(totals.final_net));
                fresh.addClass('table-warning');
                setTimeout(function () { fresh.removeClass('table-warning'); }, 1500);
            }

            // ---- counts: the employees behind each ----
            var counts = @json($counts);
            $('.pr-count').on('click', function (event) {
                event.preventDefault();
                var c = counts[$(this).data('count')];
                if (!c || !c.people.length) { return; }
                $('#pr-count-title').text(c.label);
                $('#pr-count-n').text(c.people.length);
                $('#pr-count-hint').text(c.hint);
                $('#pr-count-list').html(c.people.map(function (p, i) {
                    var esc = function (t) { return $('<div>').text(t == null ? '' : t).html(); };
                    return '<tr><td class="pl-3">' + (i + 1) + '</td><td><a href="#" class="pr-count-go" data-user="' + p.user_id + '">' + esc(p.name) + '</a></td>' +
                        '<td>' + esc(p.code) + '</td><td>' + esc(p.branch || '—') + '</td><td>' + esc(p.value) + '</td></tr>';
                }).join(''));
                $('#pr-count-modal').modal('show');
            });
            // A name in the list: to that employee's row
            $(document).on('click', '.pr-count-go', function (event) {
                event.preventDefault();
                var row = $('tr[data-row="' + $(this).data('user') + '"]');
                $('#pr-count-modal').modal('hide');
                if (row.length) {
                    row[0].scrollIntoView({ block: 'center' });
                    row.addClass('table-warning');
                    setTimeout(function () { row.removeClass('table-warning'); }, 2000);
                }
            });

            // Upload LOP days: the filled LOP sheet for this period
            $('#upload-lop').on('click', function () { $('#lop-file').val('').trigger('click'); });
            $('#lop-file').on('change', function () {
                if (!this.files || !this.files.length) { return; }
                var data = new FormData();
                data.append('file', this.files[0]);
                data.append('_token', csrf);
                data.append('month', month);
                data.append('year', year);
                $.ajax({ url: "{{ route('payroll-run.lop-upload') }}", type: 'POST', data: data, processData: false, contentType: false,
                    headers: { 'Accept': 'application/json' } })
                    .done(function (r) {
                        Swal.fire({ icon: r.status === 'success' ? 'success' : 'error', text: r.message })
                            .then(function () { if (r.status === 'success') { PageSwap.reload(); } });
                    })
                    .fail(function (x) { Swal.fire({ icon: 'error', text: (x.responseJSON && x.responseJSON.message) || 'Could not read the file.' }); });
            });

            // Only those who can actually be paid and are not paid already.
            var pending = @json(collect($rows)->where('status', 'pending')->pluck('user_id')->values());
            var BATCH_SIZE = 5;

            // ---- extras: overtime, bonus, arrears, recoveries ---------------
            $(document).on('click', '.add-extra', function (event) {
                event.preventDefault();
                var row = $(this);

                Swal.fire({
                    title: 'Add to ' + row.data('name') + '’s pay',
                    html:
                        '<p class="mb-2" style="font-size:12px;color:#888">For {{ $monthName }}. ' +
                        'It appears on the payslip as its own line.</p>' +
                        (row.data('issued')
                            ? '<p class="mb-2" style="font-size:12px;color:#d0342c">This month’s payslip has ' +
                              'already been issued, so it cannot take another line. Revoke and reissue it, or ' +
                              'add the amount to next month instead.</p>'
                            : '') +
                        '<select id="extra-kind" class="swal2-select" style="width:100%">' +
                        '  <option value="earning">Pay extra (overtime, bonus, arrears)</option>' +
                        '  <option value="deduction">Deduct (advance, loan, recovery)</option>' +
                        '</select>' +
                        '<input id="extra-label" class="swal2-input" placeholder="What is it? e.g. Overtime">' +
                        '<input id="extra-amount" class="swal2-input" type="number" step="0.01" min="0.01" placeholder="Amount">' +
                        '<input id="extra-note" class="swal2-input" placeholder="Note (optional)">',
                    showCancelButton: true,
                    confirmButtonText: 'Add',
                    cancelButtonText: '@lang('app.cancel')',
                    preConfirm: function () {
                        var label = $('#extra-label').val(), amount = parseFloat($('#extra-amount').val());

                        if (!label || !label.trim()) { Swal.showValidationMessage('Give it a name'); return false; }
                        if (!amount || amount <= 0) { Swal.showValidationMessage('Enter an amount'); return false; }

                        return { kind: $('#extra-kind').val(), label: label.trim(), amount: amount, note: $('#extra-note').val() };
                    }
                }).then(function (result) {
                    if (!result.isConfirmed) { return; }

                    $.post('{{ route('payroll-run.component.add') }}', {
                        user_id: row.data('user'), month: month, year: year,
                        kind: result.value.kind, label: result.value.label,
                        amount: result.value.amount, note: result.value.note, _token: csrf
                    }).done(function (response) {
                        Swal.fire({ icon: response.status === 'success' ? 'success' : 'error', title: response.message })
                            .then(function () { window.location.reload(); });
                    }).fail(function (xhr) {
                        Swal.fire({ icon: 'error', title: (xhr.responseJSON && xhr.responseJSON.message) || 'Could not add it' });
                    });
                });
            });

            // ---- income tax: a monthly figure per employee ------------------
            $(document).on('click', '.set-tds', function (event) {
                event.preventDefault();
                var cell = $(this);

                Swal.fire({
                    title: 'Income tax for ' + cell.data('name'),
                    html:
                        '<p class="mb-2" style="font-size:12px;color:#888">The monthly TDS figure. It is ' +
                        'deducted on every payslip issued from now on, until it is changed.</p>' +
                        '<input id="tds-amount" class="swal2-input" type="number" step="0.01" min="0" ' +
                        'placeholder="0.00" value="' + (parseFloat(cell.data('amount')) || '') + '">',
                    showCancelButton: true,
                    confirmButtonText: 'Save',
                    cancelButtonText: '@lang('app.cancel')',
                    preConfirm: function () {
                        var amount = parseFloat($('#tds-amount').val());

                        if (isNaN(amount) || amount < 0) {
                            Swal.showValidationMessage('Enter an amount, or 0 for none');

                            return false;
                        }

                        return amount;
                    }
                }).then(function (result) {
                    if (!result.isConfirmed) { return; }

                    $.post('{{ route('payroll-run.tds') }}', { user_id: cell.data('user'), amount: result.value, _token: csrf })
                        .done(function () { window.location.reload(); })
                        .fail(function (xhr) {
                            Swal.fire({ icon: 'error', title: (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save it' });
                        });
                });
            });
            $(document).on('click', '.remove-extra', function (event) {
                event.preventDefault();
                var id = $(this).data('id');

                Swal.fire({
                    title: 'Remove this line?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Remove',
                    cancelButtonText: '@lang('app.cancel')'
                }).then(function (result) {
                    if (!result.isConfirmed) { return; }

                    $.post('{{ route('payroll-run.component.remove') }}', { id: id, _token: csrf })
                        .done(function () { window.location.reload(); })
                        .fail(function (xhr) {
                            Swal.fire({ icon: 'error', title: (xhr.responseJSON && xhr.responseJSON.message) || 'Could not remove it' });
                        });
                });
            });

            // ---- OT bank: cover LOP, encash, correct ------------------------
            var otAllowCover = {{ ($otRules->s->ot_compensate ?? 1) ? 'true' : 'false' }};
            var otAllowEncash = {{ ($otRules->s->ot_encash ?? 1) ? 'true' : 'false' }};
            var otUser = null, otBank = null, otEncashRest = false;
            var hrs = function (v) { return (Math.round(v * 100) / 100) + 'h'; };

            // Hours the cover leaves in the bank (rounded down, so it never asks for more than there is).
            function otRest() {
                var days = parseFloat($('#ot-cover').val()) || 0;
                return Math.max(0, Math.floor((otBank.available - days * otBank.day_hours) * 100) / 100);
            }

            function otRefresh() {
                var days = parseFloat($('#ot-cover').val()) || 0;
                if (otEncashRest) { $('#ot-encash').val(otRest()); }
                var enc = parseFloat($('#ot-encash').val()) || 0;
                var left = otBank.available - days * otBank.day_hours - enc;
                $('#ot-cover-hours').text(hrs(days * otBank.day_hours));
                $('#ot-encash-amount').text('₹' + (enc * otBank.hourly).toFixed(2));
                $('#ot-left').text(hrs(left)).toggleClass('text-red', left < 0);
            }

            $('body').on('click', '.ot-bank', function (e) {
                e.preventDefault();
                otUser = $(this).data('user');
                otBank = $(this).data('bank');
                $('#ot-name').text($(this).data('name'));
                $('#ot-bf').text(hrs(otBank.bf));
                $('#ot-earned').text(hrs(otBank.earned));
                $('#ot-available').text(hrs(otBank.available));
                $('#ot-lop').text(otBank.lop_days);
                $('#ot-dayh').text(hrs(otBank.day_hours));
                $('#ot-hourly').text('₹' + Number(otBank.hourly).toFixed(2));
                $('#ot-cover-max').text(otBank.max_comp_days);
                $('#ot-cover').attr('max', otBank.max_comp_days).val(otBank.comp_days || 0).prop('disabled', !otAllowCover);
                $('#ot-encash').val(otBank.enc_hours || 0).prop('disabled', !otAllowEncash);
                $('#ot-cover-all').prop('disabled', !otAllowCover || !(otBank.max_comp_days > 0));
                $('#ot-encash-rest').prop('disabled', !otAllowEncash || !(otBank.available > 0));
                otEncashRest = false;
                $('#ot-encash-rest-note').addClass('d-none');
                $('#ot-adjust-hours, #ot-adjust-reason').val('');
                otRefresh();
                $('#ot-bank-modal').modal('show');
            });

            $('#ot-cover').on('input change', otRefresh);
            $('#ot-encash').on('input', function () {
                otEncashRest = false;   // typed by hand: no longer follows the cover
                $('#ot-encash-rest-note').addClass('d-none');
                otRefresh();
            });

            $('#ot-cover-all').on('click', function () {
                $('#ot-cover').val(otBank.max_comp_days);
                otRefresh();
            });

            $('#ot-encash-rest').on('click', function () {
                otEncashRest = true;
                $('#ot-encash-rest-note').removeClass('d-none');
                otRefresh();
            });

            $('#ot-save').on('click', function () {
                $.easyAjax({
                    url: "{{ route('payroll-run.ot-bank') }}", type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#ot-save',
                    data: { _token: '{{ csrf_token() }}', user_id: otUser, month: {{ $month }}, year: {{ $year }},
                        compensate_days: $('#ot-cover').val(), encash_hours: $('#ot-encash').val() },
                    success: function (r) { if (r.status === 'success') { window.location.reload(); } }
                });
            });

            $('#ot-adjust').on('click', function () {
                $.easyAjax({
                    url: "{{ route('payroll-run.ot-bank.adjust') }}", type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#ot-adjust',
                    data: { _token: '{{ csrf_token() }}', user_id: otUser, hours: $('#ot-adjust-hours').val(), reason: $('#ot-adjust-reason').val() },
                    success: function (r) { if (r.status === 'success') { window.location.reload(); } }
                });
            });

            $('#calculate-ot').on('click', function () {
                $.easyAjax({
                    url: "{{ route('payroll-run.overtime') }}",
                    type: 'POST',
                    blockUI: true,
                    disableButton: true,
                    buttonSelector: '#calculate-ot',
                    data: {
                        _token: '{{ csrf_token() }}', month: {{ $month }}, year: {{ $year }},
                        department: @json($departmentId), branch: @json($branchId), employees: @json(array_values($selectedEmployees))
                    },
                    success: function (response) {
                        if (response.status === 'success') { window.location.reload(); }
                    }
                });
            });

            $('#generate-all').on('click', function () {
                if (!pending.length) { return; }

                Swal.fire({
                    title: 'Issue ' + pending.length + ' payslip(s)?',
                    html: '<p class="mb-2" style="font-size:13px">For <strong>{{ $monthName }}</strong>, ' +
                          'using the figures shown. Anyone already holding a payslip for this month is left alone.</p>' +
                          @json($isCurrentMonth
                              ? '<p class="mb-0" style="font-size:12px;color:#b45309">This month has not ended, so only the days so far are counted.</p>'
                              : ''),
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Issue payslips',
                    cancelButtonText: '@lang('app.cancel')'
                }).then(function (result) {
                    if (result.isConfirmed) { run(pending.slice()); }
                });
            });

            // One employee's payslip, from their row.
            $('body').on('click', '.generate-one', function () {
                var id = $(this).data('user'), name = $(this).data('name');

                Swal.fire({
                    title: 'Issue ' + $('<div>').text(name).html() + '’s payslip?',
                    html: '<p class="mb-0" style="font-size:13px">For <strong>{{ $monthName }}</strong>, using the figures in their row ' +
                          '(overtime cover and encashment included). Nobody else is touched.</p>',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Issue payslip',
                    cancelButtonText: '@lang('app.cancel')'
                }).then(function (result) {
                    if (result.isConfirmed) { run([id]); }
                });
            });

            // Issued a few at a time, so the screen can report as it goes and a
            // long run cannot outlast the server's time limit.
            function run(ids, anyway) {
                var total = ids.length, done = 0, created = 0, skipped = 0, reasons = [], stopped = null, overridable = [];

                Swal.fire({
                    title: 'Issuing ' + total + ' payslip(s)',
                    html:
                        '<div class="progress mb-2" style="height:18px">' +
                        '  <div id="pay-bar" class="progress-bar progress-bar-striped progress-bar-animated"' +
                        '       role="progressbar" style="width:0%">0%</div>' +
                        '</div>' +
                        '<p id="pay-count" class="mb-0" style="font-size:13px">Starting…</p>',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: next
                });

                function paint() {
                    var pct = total ? Math.round((done / total) * 100) : 100;
                    $('#pay-bar').css('width', pct + '%').text(pct + '%');
                    $('#pay-count').html('<strong>' + created + '</strong> issued' +
                        (skipped ? ' · <strong>' + skipped + '</strong> skipped' : '') +
                        ' · ' + done + ' of ' + total + ' processed');
                }

                function finish() {
                    var detail = reasons.slice(0, 5).map(function (r) {
                        return '<div class="text-left" style="font-size:12px">' + $('<div>').text(r).html() + '</div>';
                    }).join('');

                    if (reasons.length > 5) {
                        detail += '<div class="text-left" style="font-size:12px">and ' + (reasons.length - 5) + ' more</div>';
                    }

                    // People held only because the device feed is behind: payroll is
                    // never stuck on it - HR can issue them from the attendance in.
                    var canForce = !stopped && overridable.length > 0;

                    Swal.fire({
                        icon: stopped ? 'error' : (created ? 'success' : 'warning'),
                        title: stopped ? 'Stopped' : (created ? 'Payslips issued' : 'Nothing issued'),
                        html: '<p class="mb-2" style="font-size:13px">' +
                              (stopped ? $('<div>').text(stopped).html() + '<br>' : '') +
                              '<strong>' + created + '</strong> issued' +
                              (skipped ? ', <strong>' + skipped + '</strong> skipped' : '') +
                              ' out of ' + total + '.</p>' +
                              (detail ? '<p class="mb-1" style="font-size:12px"><strong>Skipped:</strong></p>' + detail : '') +
                              (canForce ? '<p class="mt-2 mb-0" style="font-size:12px;color:#b45309">' + overridable.length +
                                  ' of them only wait for the device data to be pulled. Issue anyway uses the attendance already in;' +
                                  ' days not pulled yet count as absent unless entered.</p>' : ''),
                        showDenyButton: canForce,
                        denyButtonText: 'Issue those ' + overridable.length + ' anyway',
                        confirmButtonText: 'OK'
                    }).then(function (result) {
                        if (result.isDenied) { run(overridable.slice(), true); return; }
                        window.location.reload();
                    });
                }

                function next() {
                    if (done >= total) { return finish(); }

                    var batch = ids.slice(done, done + BATCH_SIZE);

                    $.post(generateRoute, { user_ids: batch, month: month, year: year, anyway: anyway ? 1 : 0, _token: csrf })
                        .done(function (response) {
                            created += response.created || 0;
                            skipped += response.skipped || 0;
                            reasons = reasons.concat(response.reasons || []);
                            overridable = overridable.concat(response.overridable || []);
                            done += batch.length;
                            paint();
                            next();
                        })
                        .fail(function (xhr) {
                            stopped = xhr.status === 403
                                ? 'You do not have permission to issue payslips.'
                                : ((xhr.responseJSON && xhr.responseJSON.message) || 'The server did not answer.');
                            finish();
                        });
                }
            }
        });
    </script>
@endpush
