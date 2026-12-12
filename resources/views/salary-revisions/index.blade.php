@extends('layouts.app')

@php
    $inr = fn ($v) => '₹' . \App\Services\Payroll\SalaryRevisionLetter::inr($v);
    $statuses = \App\Services\Payroll\SalaryRevisions::STATUSES;
    $fyIncrease = (float) ($fy->new_total ?? 0) - (float) ($fy->old_total ?? 0);
@endphp

@section('content')
<div class="content-wrapper">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h4 class="f-18 mb-0">{{ __('Salary Revisions') }}</h4>
            <p class="f-13 text-dark-grey mb-0">{{ __('Hikes, promotions and appraisal cycles. HR prepares, the') }} <strong>CFO</strong> and then the
                <strong>CEO</strong> approve; payroll pays the new salary from the effective month and the letters are issued.</p>
        </div>
        <div class="mt-2 mt-md-0">
            @if ($canPrepare)
                <a href="javascript:;" class="btn btn-outline-secondary rounded f-14 mr-1" id="sr-settings-open"><i class="fa fa-cog mr-1"></i>{{ __('Letter settings') }}</a>
                <a href="{{ route('salary-revisions.create') }}" class="btn btn-primary rounded f-14"><i class="fa fa-plus mr-1"></i>{{ __('New appraisal cycle') }}</a>
            @endif
        </div>
    </div>

    <div class="row mb-3">
        @foreach ([
            ['Awaiting your approval', $awaitingCount, $levels ? 'as ' . strtoupper(implode(' / ', $levels)) : 'you do not approve', $awaitingCount ? 'text-warning' : 'text-dark'],
            ['Revised in ' . $fyLabel, (int) ($fy->people ?? 0), (int) ($fy->promoted ?? 0) . ' promoted', 'text-primary'],
            ['Average increase', ($fy->old_total ?? 0) > 0 ? number_format($fyIncrease / $fy->old_total * 100, 2) . '%' : '–', 'approved this year', 'text-success'],
            ['Annual cost added', $inr($fyIncrease), $inr($fyIncrease / 12) . ' a month', 'text-dark'],
        ] as [$label, $value, $sub, $class])
            <div class="col-lg-3 col-md-6 mb-2">
                <div class="bg-white rounded b-shadow-4 p-3 h-100">
                    <p class="f-12 text-dark-grey text-uppercase mb-1">{{ $label }}</p>
                    <h3 class="mb-0 font-weight-bold {{ $class }}">{{ $value }}</h3>
                    <p class="f-12 text-lightest mb-0">{{ $sub }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded b-shadow-4">
        <div class="p-3 border-bottom-grey d-flex flex-wrap align-items-center">
            @foreach (['' => 'All', 'mine' => 'Awaiting my approval', 'draft' => 'Drafts', 'pending_cfo' => 'Awaiting CFO', 'pending_ceo' => 'Awaiting CEO', 'rejected' => 'Sent back', 'approved' => 'Approved'] as $key => $label)
                <a href="{{ route('salary-revisions.index', $key ? ['status' => $key] : []) }}"
                   class="btn btn-sm mr-2 mb-1 {{ (string) $status === (string) $key ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 f-13">
                <thead class="bg-light">
                    <tr><th>{{ __('Revision') }}</th><th>{{ __('Effective') }}</th><th>{{ __('Paid from') }}</th><th>{{ __('Employees') }}</th><th class="text-right">{{ __('CTC before') }}</th>
                        <th class="text-right">{{ __('CTC after') }}</th><th class="text-right">{{ __('Increase') }}</th><th>{{ __('Status') }}</th><th>{{ __('Prepared by') }}</th></tr>
                </thead>
                <tbody>
                @forelse ($batches as $b)
                    @php
                        $s = $sums[$b->id] ?? null;
                        $inc = $s ? $s->new_total - $s->old_total : 0;
                        [$label, $colour] = $statuses[$b->status] ?? [$b->status, 'light'];
                    @endphp
                    <tr>
                        <td><a href="{{ route('salary-revisions.show', $b->id) }}" class="font-weight-500 text-darkest-grey">{{ $b->name }}</a>
                            <br><span class="f-11 text-lightest">{{ $b->kind === 'single' ? 'Single employee' : 'Appraisal cycle' }}</span></td>
                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($b->effective_date)->format(company()->date_format) }}</td>
                        <td class="text-nowrap">{{ \App\Services\Payroll\SalaryRevisions::monthLabel(\Carbon\Carbon::parse($b->applies_from)) }}</td>
                        @php
                            $who = $people[$b->id] ?? collect();
                            $whoList = $who->map(fn ($p) => [$p->name, $p->code, $inr($p->old_ctc), $inr($p->new_ctc),
                                $p->old_ctc > 0 ? number_format(($p->new_ctc - $p->old_ctc) / $p->old_ctc * 100, 2) . '%' : '–'])->values();
                        @endphp
                        <td>
                            @if ($who->count() === 1)
                                {{ $who[0]->name }}@if ($who[0]->code)<br><span class="f-11 text-lightest">{{ $who[0]->code }}</span>@endif
                            @elseif ($who->count() > 1)
                                <a href="javascript:;" class="sr-people text-nowrap" data-title="{{ $b->name }}"
                                   data-people="{{ json_encode($whoList) }}">
                                    {{ $who[0]->name }} <span class="badge badge-light">+{{ $who->count() - 1 }}</span>
                                </a><br><span class="f-11 text-lightest">{{ __(':v1 employees · view all', ['v1' => $who->count()]) }}</span>
                            @else
                                <span class="text-lightest">–</span>
                            @endif
                        </td>
                        <td class="text-right">{{ $s ? $inr($s->old_total) : '–' }}</td>
                        <td class="text-right">{{ $s ? $inr($s->new_total) : '–' }}</td>
                        <td class="text-right {{ $inc >= 0 ? 'text-success' : 'text-red' }}">{{ $s && $s->old_total > 0 ? number_format($inc / $s->old_total * 100, 2) . '%' : '–' }}
                            @if ($s)<br><span class="f-11 text-lightest">{{ __(':v1 a year', ['v1' => $inr($inc)]) }}</span>@endif</td>
                        <td><span class="badge badge-{{ $colour }}">{{ $label }}</span>
                            @if ($b->status === 'approved' && $b->released_at)<br><span class="f-11 text-success">{{ __('letters released') }}</span>@endif</td>
                        <td class="f-12">{{ $b->created_name }}<br><span class="text-lightest">{{ \Carbon\Carbon::parse($b->created_at)->format(company()->date_format) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-cards.no-record icon="chart-line" message="{{ __('No salary revisions here yet.') }}" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="f-12 text-lightest mt-2">To revise one employee, open their profile → Increment &amp; Promotions → Salary revision.</p>
</div>

@if ($canPrepare)
    <div class="modal fade" id="sr-settings" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title f-16">{{ __('Letter settings') }}</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
                <div class="modal-body">
                    <form id="sr-settings-form">
                        @csrf
                        <div class="form-group"><label class="f-14 text-dark-grey">{{ __('Reference prefix') }}</label>
                            <input type="text" name="letter_prefix" class="form-control" maxlength="40">
                            <small class="text-lightest">{{ __('Letters are numbered PREFIX/2026-27/0001.') }}</small></div>
                        <div class="form-group"><label class="f-14 text-dark-grey">{{ __('Signatory name') }}</label>
                            <input type="text" name="signatory_name" class="form-control" maxlength="120" placeholder="{{ __('Authorised Signatory') }}"></div>
                        <div class="form-group"><label class="f-14 text-dark-grey">{{ __('Signatory designation') }}</label>
                            <input type="text" name="signatory_designation" class="form-control" maxlength="120"></div>
                        <div class="form-group mb-0"><label class="f-14 text-dark-grey">{{ __('HR contact (optional)') }}</label>
                            <input type="text" name="hr_contact" class="form-control" maxlength="191"></div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary rounded f-14" data-dismiss="modal">@lang('app.cancel')</button>
                    <button type="button" class="btn btn-primary rounded f-14" id="sr-settings-save">@lang('app.save')</button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
    $('#sr-settings-open').on('click', function () {
        $.easyAjax({ url: "{{ route('salary-revisions.settings') }}", type: 'GET', blockUI: true, success: function (r) {
            var f = $('#sr-settings-form');
            $.each(r.settings, function (k, v) { f.find('[name=' + k + ']').val(v); });
            $('#sr-settings').modal('show');
        }});
    });
    $('#sr-settings-save').on('click', function () {
        $.easyAjax({ url: "{{ route('salary-revisions.settings') }}", type: 'POST', container: '#sr-settings-form', blockUI: true,
            data: $('#sr-settings-form').serialize(), success: function (r) { if (r.status === 'success') { $('#sr-settings').modal('hide'); } } });
    });

    // Everybody in a cycle: name, ID, CTC before / after and the increase.
    $(document).on('click', '.sr-people', function () {
        var esc = function (v) { return $('<div>').text(v == null ? '' : v).html(); };
        var rows = $(this).data('people').map(function (p) {
            return '<tr><td>' + esc(p[0]) + (p[1] ? '<br><span class="f-11 text-lightest">' + esc(p[1]) + '</span>' : '') + '</td>'
                + '<td class="text-right">₹' + esc(p[2]) + '</td><td class="text-right">₹' + esc(p[3]) + '</td>'
                + '<td class="text-right">' + esc(p[4]) + '</td></tr>';
        }).join('');
        Swal.fire({
            title: esc($(this).data('title')),
            width: 720,
            html: '<div class="text-left f-13" style="max-height:60vh;overflow:auto">'
                + '<table class="table table-sm mb-0"><thead class="bg-light"><tr><th>Employee</th><th class="text-right">CTC before</th>'
                + '<th class="text-right">CTC after</th><th class="text-right">Increase</th></tr></thead><tbody>' + rows + '</tbody></table></div>',
            confirmButtonText: 'Close',
            customClass: {confirmButton: 'btn btn-primary'},
            buttonsStyling: false
        });
    });
</script>
@endpush
