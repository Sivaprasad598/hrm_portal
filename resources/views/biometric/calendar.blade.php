@extends('layouts.app')

@php
    use App\Models\IappDaySync;
@endphp

@push('styles')
    <style>
        /* Fetch attendance: dates, devices and the button on one line */
        .fa-fetch .bootstrap-select > .dropdown-toggle { height: 38px; }
        .fa-fetch input[type=date] { height: 38px; }
        .fa-fetch .fa-go { height: 38px; }
        /* Month navigator: arrows hugging the month */
        .fa-month { display: inline-flex; align-items: center; gap: 6px; }
        .fa-month select { width: 180px !important; height: 38px; }
        .fa-month .fa-arrow { width: 38px; height: 38px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px !important; }
        .fa-month .fa-arrow.disabled { opacity: .45; pointer-events: none; }
        .fa-actions { gap: 8px; }
        body.epic .fa-actions > .btn-primary, body.epic .fa-actions > .btn-secondary { height: 38px; display: inline-flex; align-items: center; padding: 0 14px !important; border-radius: 8px !important; }
    </style>
@endpush

@section('content')
    {{-- Standard page gutter, matching the rest of the app --}}
    <div class="content-wrapper arw-dash">

        @include('biometric.nav', ['active' => $activeTab])

        {{-- Fetch attendance for a date range: the main job of this page, at the top.
             Pulls the punches from the ticked devices, builds each day and writes it
             into attendance (BackfillRunner). --}}
        <div class="card bg-white border-0 b-shadow-4 mb-3 fa-fetch">
            <div class="card-header bg-white border-bottom p-3">
                <h6 class="mb-0 f-15">{{ __('Fetch attendance for a date range') }}</h6>
                <p class="mb-0 f-12 text-lightest">
                    {{ __('Pulls the punches, builds each day and writes it into attendance (Attendance Register and payroll).') }}
                    Only days with nothing recorded are filled; a day already on a payslip is never changed.
                </p>
            </div>
            <div class="card-body p-3">
                <div class="row align-items-end">
                    <div class="col-lg-3 col-md-3 col-6 mb-2">
                        <label class="f-12 text-dark-grey mb-1">{{ __('From') }}</label>
                        <input type="date" class="form-control f-14" id="range-from"
                               min="{{ $earliest->toDateString() }}" max="{{ now()->toDateString() }}"
                               value="{{ $month->copy()->startOfMonth()->toDateString() }}">
                    </div>
                    <div class="col-lg-3 col-md-3 col-6 mb-2">
                        <label class="f-12 text-dark-grey mb-1">{{ __('To') }}</label>
                        <input type="date" class="form-control f-14" id="range-to"
                               min="{{ $earliest->toDateString() }}" max="{{ now()->toDateString() }}"
                               value="{{ $month->copy()->endOfMonth()->min(now())->toDateString() }}">
                    </div>
                    <div class="col-lg-4 col-md-6 col-12 mb-2">
                        <label class="f-12 text-dark-grey mb-1">{{ __('Devices') }}</label>
                        {{-- Searchable multi-select; ticked as on Biometric Settings --}}
                        <select id="fetch-devices" class="form-control select-picker" multiple data-live-search="true"
                                data-actions-box="true" data-selected-text-format="count > 2" data-count-selected-text="{0} devices"
                                title="{{ __('Choose devices') }}">
                            @foreach ($deviceOptions as $code => $label)
                                <option value="{{ $code }}" data-subtext="{{ $code }}" @selected(in_array((string) $code, $selectedDevices, true))>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6 col-12 mb-2">
                        <button type="button" class="btn btn-primary f-14 w-100 fa-go" id="sync-range">
                            <i class="fa fa-download mr-1"></i> Fetch
                        </button>
                    </div>
                </div>
                <p class="f-11 text-lightest mb-0">
                    {{ __('Device history starts') }} {{ $earliest->format('d M Y') }}{{ __('. Roughly two minutes per day.') }}
                    Devices start as chosen on <a href="{{ route('biometric-settings.index') }}">{{ __('Biometric Settings') }}</a>;
                    add another to pull its history too (the regular pulls keep following Settings).
                </p>
            </div>
        </div>

        {{-- Progress panel. Hidden until a run exists, then driven by polling. --}}
        <div class="card bg-white border-0 b-shadow-4 mb-3" id="run-panel" @if (!$activeRun) style="display:none" @endif>
            <div class="card-body p-3">
                <div class="d-flex align-items-center flex-wrap mb-2">
                    <span class="badge badge-info mr-2" id="run-status">{{ __('Running') }}</span>
                    <span class="f-13 text-dark-grey mr-auto" id="run-message"></span>

                    <button type="button" class="btn btn-sm btn-outline-secondary ml-2" id="run-pause">
                        <i class="fa fa-pause mr-1"></i> Pause
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary ml-2" id="run-resume" style="display:none">
                        <i class="fa fa-play mr-1"></i> Resume
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger ml-2" id="run-cancel">
                        <i class="fa fa-times mr-1"></i> Cancel
                    </button>
                </div>

                <div class="progress" style="height:8px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" id="run-bar"
                         role="progressbar" style="width:0%"></div>
                </div>

                <p class="mb-0 mt-2 f-11 text-lightest" id="run-detail"></p>
            </div>
        </div>

        {{-- Month summary --}}
        <div class="row mb-3">
            @php
                $tiles = [
                    ['Days in Month', $summary['days'], 'text-dark-grey', 'up to today'],
                    ['Synced', $summary['synced'], 'text-primary', number_format($summary['punches']) . ' punches'],
                    ['Not Synced', $summary['never'], $summary['never'] > 0 ? 'text-red' : 'text-dark-grey', 'never pulled'],
                    // Working days pulled with far fewer punches than usual, or none (QA TC-0079)
                    ['Look Incomplete', $summary['low'], $summary['low'] > 0 ? 'text-red' : 'text-dark-grey', 'working days with few or no punches - re-sync them'],
                ];
            @endphp

            @foreach ($tiles as [$label, $value, $colour, $sub])
                <div class="col-md-3 col-6 mb-2">
                    <div class="card bg-white border-0 b-shadow-4 h-100">
                        <div class="card-body p-3">
                            <p class="mb-1 f-12 text-lightest text-uppercase">{{ $label }}</p>
                            <h4 class="mb-0 f-21 {{ $colour }}">{{ $value }}</h4>
                            <p class="mb-0 f-11 text-lightest">{{ $sub }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Calendar: the month day by day; pick days to (re-)fetch just those --}}
        <div class="card bg-white border-0 b-shadow-4 mb-3">
            <div class="card-header bg-white border-bottom d-flex align-items-center flex-wrap p-3">
                <div class="fa-month mr-3">
                    <a href="{{ route('biometric.calendar', ['month' => $prevMonth]) }}" class="btn-secondary rounded fa-arrow" title="{{ __('Previous month') }}">
                        <i class="fa fa-chevron-left"></i>
                    </a>
                    <select class="form-control f-14" id="month-picker">
                        @foreach ($monthOptions as $option)
                            <option value="{{ $option['value'] }}" @selected($option['value'] === $month->format('Y-m'))>{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                    @if ($canGoForward)
                        <a href="{{ route('biometric.calendar', ['month' => $nextMonth]) }}" class="btn-secondary rounded fa-arrow" title="{{ __('Next month') }}">
                            <i class="fa fa-chevron-right"></i>
                        </a>
                    @else
                        <span class="btn-secondary rounded fa-arrow disabled" title="{{ __('Nothing to pull past today') }}"><i class="fa fa-chevron-right"></i></span>
                    @endif
                </div>

                <div class="ml-auto d-flex align-items-center flex-wrap fa-actions">
                    <span class="f-12 text-dark-grey" id="selection-count"></span>
                    <button type="button" class="btn-primary rounded f-14" id="sync-selected" style="display:none">
                        <i class="fa fa-download mr-1"></i> Fetch selected days
                    </button>
                    <button type="button" class="btn-secondary rounded f-14" id="clear-selection" style="display:none">{{ __('Clear') }}</button>
                    <button type="button" class="btn-secondary rounded f-14" id="sync-month">
                        <i class="fa fa-calendar mr-1"></i> Fetch whole month
                    </button>
                </div>
            </div>

            <div class="card-body p-3">
                <p class="f-11 text-lightest mb-2">
                    {{ __('Click a day to select it. Drag across days, or shift-click, to select a span.') }}
                    {{ __('Double-click syncs a single day straight away.') }}
                </p>

                <div class="table-responsive">
                    <table class="table table-bordered mb-0 calendar-grid">
                        <thead>
                            <tr>
                                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dayName)
                                    <th class="text-center f-12 text-lightest bg-light">{{ $dayName }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($weeks as $week)
                                <tr>
                                    @foreach ($week as $cell)
                                        @php
                                            $selectable = $cell['in_month'] && !$cell['is_future'];
                                        @endphp
                                        <td class="day-cell p-0 align-top
                                                   {{ $cell['in_month'] ? '' : 'outside-month' }}
                                                   {{ $cell['is_future'] ? 'future-day' : '' }}
                                                   {{ $cell['is_today'] ? 'today' : '' }}"
                                            data-date="{{ $cell['date'] }}"
                                            @if ($selectable) data-selectable="1" @endif>

                                            <div class="p-2 h-100 cell-inner" data-status="{{ $cell['status'] }}">
                                                <div class="d-flex align-items-start">
                                                    <span class="f-14 font-weight-bold
                                                                 {{ $cell['in_month'] ? 'text-dark-grey' : 'text-lightest' }}">
                                                        {{ $cell['day'] }}
                                                    </span>

                                                    @if ($selectable)
                                                        <span class="ml-auto status-dot bg-{{ $cell['status_color'] }}"
                                                              title="{{ $cell['status_label'] }}{{ $cell['synced_at'] ? ' — last pulled ' . $cell['synced_at'] : '' }}"></span>
                                                    @endif
                                                </div>

                                                @if ($selectable)
                                                    <div class="cell-body mt-1">
                                                        @if (!empty($cell['low']))
                                                            <p class="mb-0 f-11 text-red font-weight-bold" title="{{ $cell['status_label'] }}">{{ __('Looks incomplete') }}</p>
                                                            <p class="mb-0 f-11 text-lightest">{{ number_format($cell['punches']) }} {{ __('punches') }}</p>
                                                        @elseif ($cell['status'] === IappDaySync::STATUS_NEVER)
                                                            <p class="mb-0 f-11 text-lightest">{{ __('Not synced') }}</p>
                                                        @elseif ($cell['status'] === IappDaySync::STATUS_EMPTY)
                                                            <p class="mb-0 f-11 text-yellow">{{ __('No punches') }}</p>
                                                        @elseif ($cell['status'] === IappDaySync::STATUS_FAILED)
                                                            <p class="mb-0 f-11 text-red" title="{{ $cell['error'] }}">{{ __('Failed') }}</p>
                                                        @else
                                                            <p class="mb-0 f-11 text-dark-grey">
                                                                {{ number_format($cell['punches']) }} {{ __('punches') }}
                                                            </p>
                                                            <p class="mb-0 f-11 text-lightest">
                                                                {{ $cell['employees'] }} {{ __('staff') }}
                                                            </p>
                                                        @endif
                                                    </div>

                                                    <button type="button"
                                                            class="btn btn-xs btn-link p-0 mt-1 f-11 sync-day"
                                                            data-date="{{ $cell['date'] }}">
                                                        <i class="fa fa-refresh mr-1"></i>{{ $cell['status'] === IappDaySync::STATUS_NEVER ? 'Sync' : 'Re-sync' }}
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap mt-3 f-11 text-lightest">
                    <span class="mr-3"><span class="status-dot bg-success mr-1"></span> {{ __('Synced, has punches') }}</span>
                    <span class="mr-3"><span class="status-dot bg-warning mr-1"></span> {{ __('Pulled, day was empty') }}</span>
                    <span class="mr-3"><span class="status-dot bg-secondary mr-1"></span> {{ __('Never synced') }}</span>
                    <span class="mr-3"><span class="status-dot bg-danger mr-1"></span> {{ __('Failed, or looks incomplete (few or no punches on a working day)') }}</span>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .calendar-grid { table-layout: fixed; }
        .calendar-grid td.day-cell { height: 104px; cursor: default; transition: background-color .12s; }
        .calendar-grid td.day-cell[data-selectable] { cursor: pointer; }
        .calendar-grid td.day-cell[data-selectable]:hover { background-color: #f4f6f9; }
        .calendar-grid td.outside-month,
        .calendar-grid td.future-day { background-color: #fafbfc; }
        .calendar-grid td.today { box-shadow: inset 0 0 0 2px #1d82f5; }
        .calendar-grid td.selected { background-color: #e3f0ff !important; box-shadow: inset 0 0 0 1px #1d82f5; }
        .calendar-grid td.syncing { background-color: #fff8e1 !important; }
        .cell-inner { display: flex; flex-direction: column; }
        .cell-body { flex: 1 1 auto; }
        .status-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; }
        /* Dragging across cells selects them; suppress the browser's own text drag. */
        .calendar-grid.dragging { user-select: none; }
        .btn-xs { padding: 0 !important; line-height: 1.2; }
    </style>
@endpush

@push('scripts')
    <script>
        // The device picker (searchable, several at once)
        $(function () { $('#fetch-devices').selectpicker({ liveSearch: true, actionsBox: true, width: '100%', container: 'body' }); });

        $(function () {
            var token = '{{ csrf_token() }}';
            var routes = {
                start: "{{ route('biometric.backfill.start') }}",
                step: "{{ route('biometric.backfill.step') }}",
                status: "{{ route('biometric.backfill.status') }}",
                control: "{{ route('biometric.backfill.control') }}"
            };

            var month = '{{ $month->format('Y-m') }}';
            var selected = [];
            var lastClicked = null;
            var currentRun = null;
            var stepping = false;

            // ---- selection -------------------------------------------------

            function cells() {
                return $('.day-cell[data-selectable]');
            }

            function paintSelection() {
                cells().each(function () {
                    $(this).toggleClass('selected', selected.indexOf($(this).data('date')) !== -1);
                });

                var n = selected.length;
                $('#selection-count').text(n ? n + (n === 1 ? ' day selected' : ' days selected') : '');
                $('#sync-selected, #clear-selection').toggle(n > 0);
            }

            function setSelection(dates) {
                selected = dates;
                paintSelection();
            }

            function toggle(date) {
                var i = selected.indexOf(date);
                if (i === -1) { selected.push(date); } else { selected.splice(i, 1); }
                paintSelection();
            }

            // Every selectable date between two cells, so shift-click and drag
            // both fill in the span rather than only the endpoints.
            function spanBetween(a, b) {
                var all = cells().map(function () { return $(this).data('date'); }).get();
                var i = all.indexOf(a), j = all.indexOf(b);
                if (i === -1 || j === -1) { return []; }
                return all.slice(Math.min(i, j), Math.max(i, j) + 1);
            }

            var dragging = false;
            var dragStart = null;
            var dragMoved = false;
            var dragShift = false;

            cells().on('mousedown', function (e) {
                // Leave the per-day button to its own handler.
                if ($(e.target).closest('.sync-day').length) { return; }

                e.preventDefault();
                dragging = true;
                dragMoved = false;
                dragShift = e.shiftKey;
                dragStart = $(this).data('date');
                $('.calendar-grid').addClass('dragging');

                if (e.shiftKey && lastClicked) {
                    setSelection(spanBetween(lastClicked, dragStart));
                }
            });

            cells().on('mouseenter', function () {
                if (!dragging) { return; }
                dragMoved = true;
                setSelection(spanBetween(dragStart, $(this).data('date')));
            });

            $(document).on('mouseup', function () {
                if (!dragging) { return; }
                dragging = false;
                $('.calendar-grid').removeClass('dragging');

                // A press that never moved is an ordinary click: toggle it.
                // A shift-click already painted its span on mousedown.
                if (!dragMoved && !dragShift) {
                    toggle(dragStart);
                }

                lastClicked = dragStart;
            });

            cells().on('dblclick', function () {
                startRun({ scope: 'days', dates: [$(this).data('date')] });
            });

            $('#clear-selection').on('click', function () { setSelection([]); });

            $('#month-picker').on('change', function () {
                window.location = "{{ route('biometric.calendar') }}?month=" + $(this).val();
            });

            // ---- starting a run --------------------------------------------

            $(document).on('click', '.sync-day', function (e) {
                e.stopPropagation();
                startRun({ scope: 'days', dates: [$(this).data('date')] });
            });

            $('#sync-selected').on('click', function () {
                if (!selected.length) { return; }
                startRun({ scope: 'days', dates: selected });
            });

            $('#sync-month').on('click', function () {
                confirmLong('Sync the whole of {{ $month->format('F Y') }}?',
                    'Roughly two minutes per day. Keep this tab open — it pauses if you close it, and resumes where it stopped.',
                    function () { startRun({ scope: 'month', month: month }); });
            });

            $('#sync-range').on('click', function () {
                var from = $('#range-from').val(), to = $('#range-to').val();
                if (!from || !to) { return; }

                confirmLong('Sync ' + from + ' to ' + to + '?',
                    'Roughly two minutes per day pulled. Keep this tab open — it pauses if you close it, and resumes where it stopped.',
                    function () { startRun({ scope: 'range', start_date: from, end_date: to }); });
            });

            function confirmLong(title, text, onConfirm) {
                Swal.fire({
                    title: title, text: text, icon: 'question',
                    showCancelButton: true, confirmButtonText: 'Start sync',
                    cancelButtonText: '@lang('app.cancel')'
                }).then(function (r) { if (r.isConfirmed) { onConfirm(); } });
            }

            function startRun(payload) {
                payload._token = token;
                payload.devices = $('#fetch-devices').val() || [];

                if (!payload.devices.length) {
                    Swal.fire({ icon: 'warning', title: 'Tick at least one device to pull from.' });
                    return;
                }

                $.post(routes.start, payload, function (response) {
                    if (response.status !== 'success') {
                        Swal.fire({ icon: 'error', title: response.message || 'Could not start the sync.' });
                        return;
                    }

                    setSelection([]);
                    adopt(response.run);
                    pump();
                }).fail(function () {
                    Swal.fire({ icon: 'error', title: 'Could not start the sync.' });
                });
            }

            // ---- driving a run ---------------------------------------------

            // The pull happens a step at a time: each request does about twenty
            // seconds of work and returns, so nothing hits a request timeout and
            // progress stays visible.
            function pump() {
                if (!currentRun || !currentRun.running || stepping) { return; }

                stepping = true;

                $.post(routes.step, { run_id: currentRun.id, _token: token }, function (response) {
                    stepping = false;

                    if (response.status !== 'success') { return; }

                    adopt(response.run);
                    repaint(response.days);

                    if (currentRun.running) {
                        // Back off after a failed chunk rather than hammering a
                        // server that has just refused us.
                        setTimeout(pump, currentRun.error_count > 0 ? 3000 : 0);
                    } else if (currentRun.status === 'done') {
                        Swal.fire({ icon: 'success', title: 'Sync complete', text: currentRun.message, timer: 2600 });
                    }
                }).fail(function () {
                    stepping = false;
                    // A dropped step is not fatal: the cursor is committed, so
                    // retry shortly rather than abandoning the run.
                    setTimeout(pump, 4000);
                });
            }

            function adopt(run) {
                currentRun = run;

                if (!run) { $('#run-panel').hide(); return; }

                $('#run-panel').show();
                $('#run-status').attr('class', 'badge badge-' + run.status_color + ' mr-2').text(run.status_label);
                $('#run-message').text(run.message || '');
                $('#run-bar').css('width', run.progress + '%')
                    .toggleClass('progress-bar-animated', !!run.running);

                $('#run-detail').text(
                    run.days_done + ' of ' + run.day_count + ' days · ' +
                    run.punches_created.toLocaleString() + ' punches stored · ' +
                    run.days_built + ' attendance days built' +
                    (run.error ? ' · ' + run.error : '')
                );

                $('#run-pause').toggle(run.status === 'running');
                $('#run-resume').toggle(run.status === 'paused');
                $('#run-cancel').toggle(!!run.active);

                cells().removeClass('syncing');
                if (run.current_date) {
                    $('.day-cell[data-date="' + run.current_date + '"]').addClass('syncing');
                }
            }

            // Repaint finished cells in place, so the grid keeps up without a
            // page reload.
            function repaint(days) {
                $.each(days || {}, function (date, state) {
                    var cell = $('.day-cell[data-date="' + date + '"]');
                    if (!cell.length || !cell.data('selectable')) { return; }

                    cell.find('.status-dot')
                        .attr('class', 'ml-auto status-dot bg-' + state.status_color)
                        .attr('title', state.status_label + (state.synced_at ? ' — last pulled ' + state.synced_at : ''));

                    var body = cell.find('.cell-body');

                    if (state.low) {
                        body.html('<p class="mb-0 f-11 text-red font-weight-bold">Looks incomplete</p><p class="mb-0 f-11 text-lightest">' +
                            state.punches.toLocaleString() + ' punches</p>');
                    } else if (state.status === 'ok') {
                        body.html('<p class="mb-0 f-11 text-dark-grey">' + state.punches.toLocaleString() +
                            ' punches</p><p class="mb-0 f-11 text-lightest">' + state.employees + ' staff</p>');
                    } else if (state.status === 'empty') {
                        body.html('<p class="mb-0 f-11 text-yellow">No punches</p>');
                    } else if (state.status === 'failed') {
                        body.html('<p class="mb-0 f-11 text-red">Failed</p>');
                    } else {
                        body.html('<p class="mb-0 f-11 text-lightest">Not synced</p>');
                    }

                    cell.find('.sync-day').html('<i class="fa fa-refresh mr-1"></i>Re-sync');
                });
            }

            // ---- controls ---------------------------------------------------

            function control(action) {
                $.post(routes.control, { run_id: currentRun ? currentRun.id : null, action: action, _token: token },
                    function (response) {
                        if (response.status !== 'success') { return; }
                        adopt(response.run);
                        if (action === 'resume') { pump(); }
                    });
            }

            $('#run-pause').on('click', function () { control('pause'); });
            $('#run-resume').on('click', function () { control('resume'); });
            $('#run-cancel').on('click', function () {
                Swal.fire({
                    title: 'Cancel this sync?',
                    text: 'Days already pulled are kept. You can start again later from where it stopped.',
                    icon: 'warning', showCancelButton: true, confirmButtonText: 'Cancel sync',
                    cancelButtonText: 'Keep going'
                }).then(function (r) { if (r.isConfirmed) { control('cancel'); } });
            });

            // A run may already be going when this page opens — from another
            // tab, or from before a reload. Pick it up and carry on.
            $.get(routes.status, function (response) {
                if (response.status !== 'success' || !response.run) { return; }
                adopt(response.run);
                repaint(response.days);
                pump();
            });

            paintSelection();
        });
    </script>
@endpush
