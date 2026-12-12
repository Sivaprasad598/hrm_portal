{{-- The HR master sheet, read and not yet saved: what would be created, every
     employee row with what was cleaned or could not be used, and the device
     links suggested by name. --}}
@php
    $m = $preview['master'];
    $s = $preview['summary'];
    $records = $preview['records'];
    $newDepartments = count(array_filter($m['departments'], fn ($d) => !$d['id'])) + count(array_filter($m['divisions'], fn ($d) => !$d['id']));
    $newDesignations = count(array_filter($m['designations'], fn ($d) => !$d['id']));
    $newBranches = array_filter($m['branches'], fn ($b) => !$b['id']);
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v);
    $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d-m-Y') : '—';
@endphp

<style>
    .imp-tile { border: 1px solid #e8eef3; border-radius: 6px; padding: 10px 14px; }
    .imp-tile .n { font-size: 20px; font-weight: 600; }
    .imp-tree li { list-style: none; }
    .imp-table td, .imp-table th { font-size: 12px; vertical-align: top; padding: 6px 8px; }
    .imp-st { display: inline-block; margin-left: 6px; padding: 0 7px; border-radius: 999px; font-size: 10.5px; line-height: 17px; background: #f2f4f7; color: #475467; }
    .imp-st--new { background: #eff8ff; color: #175cd3; }
    .imp-st--skip { background: #fef3f2; color: #b42318; }
    .imp-st--info { background: #f4f3ff; color: #5925dc; }
    .imp-chg { min-width: 220px; max-width: 320px; }
    .imp-c { line-height: 1.45; margin-bottom: 3px; overflow-wrap: anywhere; }
    .imp-c .l { color: #667085; }
    .imp-c s { color: #b42318; text-decoration-color: rgba(180, 35, 24, .45); }
    .imp-c b { color: #067647; font-weight: 600; }
    .imp-idc { margin-top: 3px; font-size: 11.5px; color: #93370d; background: #fffaeb; border: 1px solid #fedf89; border-radius: 6px; padding: 2px 8px; display: inline-block; cursor: help; }
    .imp-issue { color: #d92d20; }
    .imp-note { color: #667085; }
    .imp-scroll { max-height: 520px; overflow: auto; }
    .imp-scroll thead th { position: sticky; top: 0; background: #f9fafb; z-index: 1; }
</style>

<div class="row w-100 mx-0" id="import-review">
    <div class="col-sm-12">
        <div class="add-client bg-white rounded">
            <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">
                Review import — {{ $preview['file'] }} <span class="f-13 text-lightest">({{ __('sheet "') }}{{ $preview['sheet'] }}")</span>
            </h4>

            <div class="p-20">
                <div class="row">
                    @foreach ([
                        ['Rows read', $s['rows'], ''],
                        ['New employees', $s['new'], 'text-primary'],
                        ['Existing, will change', $s['update'], 'text-dark-grey'],
                        ['Existing, no change', $s['unchanged'] ?? 0, 'text-lightest'],
                        ['Clean rows', $s['clean'], 'text-success'],
                        ['Rows with something to fix', $s['with_issues'], 'text-warning'],
                        ['No email (cannot sign in yet)', $s['no_email'], 'text-red'],
                    ] as [$label, $value, $class])
                        <div class="col-lg-2 col-md-4 col-6 mb-2">
                            <div class="imp-tile"><div class="f-12 text-lightest">{{ $label }}</div><div class="n {{ $class }}">{{ $value }}</div></div>
                        </div>
                    @endforeach
                </div>

                <p class="f-13 text-dark-grey mt-2 mb-3">
                    Will create <strong>{{ $newDepartments }}</strong> {{ __('division(s)') }}, <strong>{{ $newDesignations }}</strong> designation(s)
                    and up to <strong>{{ count($newBranches) }}</strong> branch(es). Nothing has been saved yet.
                    A value that could not be used is left empty and listed under that employee; the rest of the row is imported.
                    <a href="{{ route('employees.import.report') }}" class="ml-1"><i class="fa fa-download"></i> {{ __('Download the list of problems (Excel)') }}</a>
                </p>

                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item"><a class="nav-link active f-14" data-toggle="tab" href="#imp-employees">{{ __('Employees (:v1)', ['v1' => count($records)]) }}</a></li>
                    <li class="nav-item"><a class="nav-link f-14" data-toggle="tab" href="#imp-departments">{{ __('Divisions (:v1)', ['v1' => count($m['departments']) + count($m['divisions'])]) }}</a></li>
                    <li class="nav-item"><a class="nav-link f-14" data-toggle="tab" href="#imp-designations">{{ __('Designations (:v1)', ['v1' => count($m['designations'])]) }}</a></li>
                    <li class="nav-item"><a class="nav-link f-14" data-toggle="tab" href="#imp-branches">{{ __('Branches (:v1)', ['v1' => count($m['branches'])]) }}</a></li>
                </ul>

                <form id="import-apply-form">
                    @csrf
                    <div class="tab-content">

                        {{-- Employees --}}
                        <div class="tab-pane fade show active" id="imp-employees">
                            <div class="d-flex flex-wrap align-items-center mb-2">
                                @foreach (['all' => 'All', 'new' => 'New', 'update' => 'Will change', 'unchanged' => 'No change', 'issues' => 'Something to fix', 'clean' => 'Clean'] as $key => $label)
                                    <button type="button" class="btn btn-sm {{ $key === 'all' ? 'btn-primary' : 'btn-outline-secondary' }} mr-2 mb-1 imp-filter" data-filter="{{ $key }}">{{ $label }}</button>
                                @endforeach
                                <input type="text" class="form-control form-control-sm ml-auto mb-1" id="imp-search" placeholder="{{ __('Search name or EMP ID…') }}" style="max-width:240px">
                                {{-- the rows of the filter chosen, from the uploaded file in its own layout: fix them and upload again --}}
                                <a href="{{ route('employees.import.rows', ['filter' => 'all']) }}" id="imp-rows-dl" class="btn btn-sm btn-outline-secondary ml-2 mb-1 no-swap" download
                                   title="{{ __('These rows from your file, in the same layout, with a Problems column - fix them and upload the file again') }}">
                                    <i class="fa fa-file-excel mr-1"></i>{{ __('Download') }} <span id="imp-rows-label">{{ __('all rows') }}</span>
                                </a>
                            </div>
                            <div class="imp-scroll border rounded">
                                <table class="table table-hover imp-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Line') }}</th><th>{{ __('EMP ID') }}</th><th>{{ __('Employee') }}</th><th>{{ __('Changes (now → sheet)') }}</th><th>{{ __('Division') }}</th><th>{{ __('Designation') }}</th><th>{{ __('Branch') }}</th>
                                            <th>DOJ</th><th class="text-right">{{ __('CTC / year') }}</th><th>{{ __('Email (sign-in)') }}</th><th>{{ __('Checks') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($records as $r)
                                            @php
                                                $changes = $r['changes'] ?? [];
                                                $state = $r['skip'] ? 'skip' : ($r['match'] ? ($changes ? 'update' : 'unchanged') : 'new');
                                                $branchName = isset($r['branch_key']) ? ($m['branches'][$r['branch_key']]['name'] ?? $r['branch']) : $r['branch'];
                                            @endphp
                                            <tr class="imp-row" data-state="{{ $state }}" data-issues="{{ $r['issues'] ? 1 : 0 }}"
                                                data-search="{{ strtolower($r['code'] . ' ' . $r['name']) }}">
                                                <td>{{ $r['line'] }}</td>
                                                <td class="text-nowrap">{{ $r['code'] }}</td>
                                                <td>
                                                    <span class="f-w-500">{{ $r['name'] }}</span>
                                                    @if ($r['skip'])
                                                        <span class="imp-st imp-st--skip">{{ __('not imported') }}</span>
                                                    @elseif ($r['match'])
                                                        <span class="imp-st" title="Already in the system: {{ $r['match']['name'] }} (matched by {{ $r['match']['by'] }})">{{ __('existing') }}</span>
                                                    @else
                                                        <span class="imp-st imp-st--new">{{ __('new') }}</span>
                                                    @endif
                                                    @if ($r['rejoined'])
                                                        <span class="imp-st imp-st--info" title="{{ $r['previous_joining_date'] ? 'First joined ' . $date($r['previous_joining_date']) : '' }}">{{ __('rejoined') }}</span>
                                                    @endif
                                                </td>
                                                {{-- what this sheet changes for an existing employee: now -> from the sheet --}}
                                                <td class="imp-chg">
                                                    @if ($r['skip'])
                                                        <span class="text-lightest">—</span>
                                                    @elseif (!$r['match'])
                                                        <span class="text-lightest">{{ __('added') }}</span>
                                                    @elseif (!$changes)
                                                        <span class="text-lightest">{{ __('no change') }}</span>
                                                    @else
                                                        @foreach ($changes as [$label, $from, $to])
                                                            <div class="imp-c"><span class="l">{{ $label }}</span> <s>{{ $from !== '' ? $from : 'empty' }}</s> → <b>{{ $to }}</b></div>
                                                        @endforeach
                                                        @if ($ic = $r['id_change'] ?? null)
                                                            @php
                                                                $why = 'Updated to ' . $ic['to'] . ': employee record'
                                                                    . ($ic['periods'] ? ', employment history (' . $ic['periods'] . ')' : '')
                                                                    . ($ic['payslips'] ? ', payslips (' . $ic['payslips'] . ')' : '') . '. '
                                                                    . ($ic['device_code']
                                                                        ? 'Biometric stays linked to device code ' . $ic['device_code'] . ' (the device sends it with every punch); re-enrol them as ' . $ic['to'] . ' when convenient.'
                                                                        : 'Not linked to a device code yet.')
                                                                    . ($ic['new_id_is_device_of'] ? ' ' . $ic['to'] . ' is the device code of ' . $ic['new_id_is_device_of'] . '.' : '');
                                                            @endphp
                                                            <div class="imp-idc" title="{{ $why }}"><i class="fa fa-id-badge mr-1"></i>
                                                                ID change also updates history{{ $ic['payslips'] ? ' & payslips' : '' }}@if ($ic['device_code']) · biometric stays on <b>{{ $ic['device_code'] }}</b>@endif
                                                                @if ($ic['new_id_is_device_of']) · <b>{{ $ic['to'] }}</b> is {{ $ic['new_id_is_device_of'] }}'s device code @endif
                                                            </div>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td>{{ $r['division'] ?: '—' }}<div class="text-lightest">{{ $r['department'] }}</div></td>
                                                <td>{{ isset($r['designation_key']) ? $m['designations'][$r['designation_key']]['name'] : '—' }}</td>
                                                <td>{{ $branchName ?: '—' }}</td>
                                                <td class="text-nowrap">{{ $date($r['joining_date']) }}</td>
                                                <td class="text-right">{{ $money($r['ctc']) }}</td>
                                                <td>{!! $r['email'] ? e($r['email']) : '<span class="text-red">none</span>' !!}</td>
                                                <td style="min-width:200px">
                                                    @foreach ($r['issues'] as $i)
                                                        <div class="imp-issue"><i class="fa fa-exclamation-circle"></i> <strong>{{ $i['field'] }}</strong>: {{ $i['message'] }}</div>
                                                    @endforeach
                                                    @foreach ($r['notes'] as $n)
                                                        <div class="imp-note"><i class="fa fa-check"></i> <strong>{{ $n['field'] }}</strong>: {{ $n['message'] }}</div>
                                                    @endforeach
                                                    @if (!$r['issues'] && !$r['notes'])
                                                        <span class="text-success"><i class="fa fa-check-circle"></i> OK</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Departments: parent department, and the departments under it --}}
                        <div class="tab-pane fade" id="imp-departments">
                            <p class="f-12 text-lightest">In the sheet the second Department column is the parent division; the first is the employee's division under it. Spellings that differ only in case are one division.</p>
                            <ul class="imp-tree pl-0 f-13">
                                @foreach ($m['departments'] as $key => $d)
                                    <li class="mb-2">
                                        <span class="badge {{ $d['id'] ? 'badge-light border' : 'badge-primary' }} f-10 mr-1">{{ $d['id'] ? 'exists' : 'new' }}</span>
                                        <strong>{{ $d['name'] }}</strong> <span class="text-lightest">({{ $d['count'] }})</span>
                                        <ul class="pl-4 mt-1">
                                            @foreach ($m['divisions'] as $v)
                                                @if ($v['department'] === $key)
                                                    <li>
                                                        └ <span class="badge {{ $v['id'] ? 'badge-light border' : 'badge-primary' }} f-10 mr-1">{{ $v['id'] ? 'exists' : 'new' }}</span>
                                                        {{ $v['name'] }} <span class="text-lightest">({{ $v['count'] }}){{ count($v['variants']) > 1 ? ' — from ' . implode(' / ', array_keys($v['variants'])) : '' }}</span>
                                                    </li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        {{-- Designations --}}
                        <div class="tab-pane fade" id="imp-designations">
                            <p class="f-12 text-lightest">{{ __('Spellings that differ only in case, dots, spaces or Jr/Junior, Sr/Senior, Modeller/Modeler are one designation. Rename any of them afterwards on HR → Designation.') }}</p>
                            <div class="imp-scroll border rounded">
                                <table class="table imp-table mb-0">
                                    <thead><tr><th></th><th>{{ __('Designation') }}</th><th class="text-right">{{ __('Employees') }}</th><th>{{ __('Spellings in the sheet') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($m['designations'] as $d)
                                            <tr>
                                                <td><span class="badge {{ $d['id'] ? 'badge-light border' : 'badge-primary' }} f-10">{{ $d['id'] ? 'exists' : 'new' }}</span></td>
                                                <td class="f-w-500">{{ $d['name'] }}</td>
                                                <td class="text-right">{{ $d['count'] }}</td>
                                                <td class="text-lightest">{{ count($d['variants']) > 1 ? implode(' / ', array_keys($d['variants'])) : '' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Branches --}}
                        <div class="tab-pane fade" id="imp-branches">
                            <p class="f-12 text-lightest">{{ __('"Murali Nagar" is the Visakhapatnam branch. Untick a new branch to leave it for later: its employees are imported without a branch.') }}</p>
                            <table class="table imp-table">
                                <thead><tr><th>{{ __('Create') }}</th><th>{{ __('Branch') }}</th><th class="text-right">{{ __('Employees') }}</th><th>{{ __('Written in the sheet as') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($m['branches'] as $key => $b)
                                        <tr>
                                            <td>
                                                @if ($b['id'])
                                                    <span class="badge badge-light border f-10">{{ __('exists') }}</span>
                                                @else
                                                    <input type="checkbox" name="branches[]" value="{{ $key }}" checked> <span class="badge badge-primary f-10">{{ __('new') }}</span>
                                                @endif
                                            </td>
                                            <td class="f-w-500">{{ $b['name'] }}</td>
                                            <td class="text-right">{{ $b['count'] }}</td>
                                            <td class="text-lightest">{{ implode(', ', array_keys($b['sheet_names'])) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                    </div>

                    <div class="row mt-4">
                        <div class="col-md-4">
                            <label class="f-14 text-dark-grey mb-1" for="import-password">{{ __('Password for new accounts') }}</label>
                            <input type="text" class="form-control height-35 f-14" id="import-password" name="password" value="{{ $defaultPassword }}" autocomplete="off">
                            <p class="f-11 text-lightest mt-1">{{ __('Every new employee with an email signs in with this. No welcome email is sent. Existing employees keep their password.') }}</p>
                        </div>
                    </div>
                </form>
            </div>

            <x-form-actions>
                <x-forms.button-primary id="import-apply" class="mr-3" icon="check">
                    {{ __('Import') }} {{ $s['new'] + $s['update'] }} {{ __('employee(s)') }}
                </x-forms.button-primary>
                <x-forms.button-cancel :link="route('employees.import')" class="border-0 openRightModal">{{ __('Upload a different file') }}</x-forms.button-cancel>
            </x-form-actions>
        </div>
    </div>
</div>

<script>
    $(function () {
        var filter = 'all';

        function apply() {
            var term = ($('#imp-search').val() || '').toLowerCase().trim();

            $('.imp-row').each(function () {
                var row = $(this), state = row.data('state'), issues = row.data('issues') == 1;
                var show = filter === 'all'
                    || (filter === 'new' && state === 'new')
                    || (filter === 'update' && state === 'update')
                    || (filter === 'unchanged' && state === 'unchanged')
                    || (filter === 'issues' && issues)
                    || (filter === 'clean' && !issues && state !== 'skip');

                var visible = show && (!term || String(row.data('search')).indexOf(term) !== -1);
                row.toggle(visible);
            });
        }

        $('.imp-filter').on('click', function () {
            filter = $(this).data('filter');
            $('.imp-filter').removeClass('btn-primary').addClass('btn-outline-secondary');
            $(this).removeClass('btn-outline-secondary').addClass('btn-primary');
            // the download follows the filter: these rows from the file, to fix and upload again
            $('#imp-rows-dl').attr('href', "{{ route('employees.import.rows') }}?filter=" + encodeURIComponent(filter));
            $('#imp-rows-label').text(filter === 'all' ? 'all rows' : '"' + $.trim($(this).text()) + '" rows');
            apply();
        });
        $('#imp-search').on('input', apply);

        $('#import-apply').on('click', function () {
            var button = $(this);

            Swal.fire({
                title: 'Import {{ $s['new'] }} new and update {{ $s['update'] }} existing employee(s)?',
                text: 'Divisions, designations and the ticked branches are created. It takes a minute or two.',
                showCancelButton: true,
                confirmButtonText: 'Import',
                customClass: { confirmButton: 'btn btn-primary mr-2', cancelButton: 'btn btn-secondary' },
                buttonsStyling: false
            }).then(function (r) {
                if (!r.isConfirmed) { return; }

                $.easyAjax({
                    url: "{{ route('employees.import.apply') }}",
                    container: '#import-apply-form',
                    type: 'POST',
                    disableButton: true,
                    blockUI: true,
                    buttonSelector: '#import-apply',
                    data: $('#import-apply-form').serialize(),
                    success: function (response) {
                        if (response.status === 'success') {
                            $('#import-review').replaceWith(response.view);
                        }
                    }
                });
            });
        });
    });
</script>
