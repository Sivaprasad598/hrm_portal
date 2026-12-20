@extends('layouts.app')

@push('styles')
    <style>
        .attendance-total {
            width: 10%;
        }

    </style>
@endpush

@section('filter-section')
    @php
        // Their own attendance only: no one else to pick, nothing to export or switch to.
        $ownOnly = user()->permission('view_attendance') === 'owned' && $employees->count() <= 1;
        // My Space > My Attendance (their own page): just the calendar, no picking someone else
        $myAttendance = (int) request('user_id') === (int) user()->id;
        $ownOnly = $ownOnly || $myAttendance;
    @endphp

    <x-filters.filter-box class="filters-one-row">
        {{-- (d-none in place of d-flex, not beside it: Bootstrap's d-flex wins over d-none) --}}
        <div class="select-box {{ $ownOnly ? 'd-none' : 'd-flex' }} py-2 px-lg-2 px-md-2 px-0 border-right-grey border-right-grey-sm-0">
            <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('app.employee')</p>
            <div class="select-status">
                <select class="form-control select-picker" name="user_id" id="user_id" data-live-search="true" data-size="8">
                    @foreach ($employees as $item)
                        <x-user-option :user="$item" :selected="(int) request('user_id') === (int) $item->id" />
                    @endforeach
                </select>
            </div>
        </div>

        <div class="select-box d-flex py-2 px-lg-3 px-md-3 px-0 border-right-grey border-right-grey-sm-0">
            <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('app.month')</p>
            <div class="select-status">
                <select class="form-control select-picker" name="month" id="month" data-live-search="true" data-size="8">
                    <x-forms.months :selectedMonth="$month" fieldRequired="true"/>
                    <option value="all">{{ __('Whole year') }}</option>
                </select>
            </div>
        </div>

        <div class="select-box d-flex py-2 px-lg-3 px-md-3 px-0 border-right-grey border-right-grey-sm-0">
            <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('app.year')</p>
            <div class="select-status">
                <select class="form-control select-picker" name="year" id="year" data-live-search="true" data-size="8">
                    @for ($i = $year; $i >= $year - 4; $i--)
                        <option @if ($i == $year) selected @endif value="{{ $i }}">{{ $i }}</option>
                    @endfor
                </select>
            </div>
        </div>


        <!-- RESET START -->
        <div class="select-box d-flex py-1 px-lg-2 px-md-2 px-0">
            <x-forms.button-secondary class="btn-xs d-none" id="reset-filters" icon="times-circle">
                @lang('app.clearFilters')
            </x-forms.button-secondary>
        </div>
        <!-- RESET END -->

    </x-filters.filter-box>

@endsection

@php
$addAttendancePermission = user()->permission('add_attendance');
@endphp

@section('content')
    <!-- CONTENT WRAPPER START -->
    <div class="content-wrapper px-4">

        @unless ((int) request('user_id') === (int) user()->id)
        <div class="d-grid d-lg-flex d-md-flex action-bar">

            <div id="table-actions" class="flex-grow-1 align-items-center">
                @if ($addAttendancePermission == 'all' || $addAttendancePermission == 'added')
                    <x-forms.link-primary :link="route('attendances.create')"
                        data-redirect-url="{{ route('attendances.by_member') }}" class="mr-3 openRightModal float-left"
                        icon="plus">
                        @lang('modules.attendance.markAttendance')
                    </x-forms.link-primary>

                @endif
                @if (canDataTableExport() && user()->permission('view_attendance') !== 'owned')
                    <x-forms.button-secondary id="export-bymember" class="mr-3 mb-2 mb-lg-0" icon="file-export">
                        @lang('app.exportExcel')
                    </x-forms.button-secondary>
                @endif

                @if ($addAttendancePermission == 'all' || $addAttendancePermission == 'added')
                    <x-forms.link-secondary :link="route('attendances.import')" class="mr-3 openRightModal float-left d-none d-lg-block"
                        icon="file-upload">
                        @lang('app.importExcel')
                    </x-forms.link-secondary>
                @endif
            </div>

            <div class="btn-group mt-2 mt-lg-0 mt-md-0 ml-0 ml-lg-3 ml-md-3 {{ user()->permission('view_attendance') === 'owned' ? 'd-none' : '' }}" role="group">
                <a href="{{ route('attendances.index') }}" class="btn btn-secondary f-14" data-toggle="tooltip"
                    data-original-title="@lang('app.summary')"><i class="side-icon bi bi-list-ul"></i></a>

                <a href="{{ route('attendances.by_member') }}" class="btn btn-secondary f-14 btn-active"
                    data-toggle="tooltip" data-original-title="@lang('modules.attendance.attendanceByMember')"><i
                        class="side-icon bi bi-person"></i></a>

                <a href="{{ route('attendances.by_hour') }}" class="btn btn-secondary f-14" data-toggle="tooltip"
                    data-original-title="@lang('modules.attendance.attendanceByHour')"><i class="fa fa-clock"></i></a>

                @if (isset($attendanceRegularisation) && $attendanceRegularisation->adjust_attendance_logs != 'not_allowed')
                    <a href="{{ route('attendances.by_request') }}" class="btn btn-secondary f-14" data-toggle="tooltip"
                    data-original-title="@lang('clan.attendance.attendanceRegularisation') ({{$pendingRequestRegularisation ?? 0}})"><i
                            class="side-icon bi bi-arrow-counterclockwise"></i></a>
                @endif

                @if (attendance_setting()->save_current_location)
                    <a href="{{ route('attendances.by_map_location') }}" class="btn btn-secondary f-14"
                        data-toggle="tooltip" data-original-title="@lang('modules.attendance.attendanceByLocation')"><i
                            class="fa fa-map-marked-alt"></i></a>
                @endif

            </div>
        </div>
        @endunless


        <div class="row my-3">

            <div class="col-lg-4 col-xl-2 col-md-6 col-sm-12 mb-4 mb-lg-0 mb-md-0">
                <x-cards.widget :title="__('modules.attendance.totalWorkingDays')" value="0" icon="calendar"
                    widgetId="totalWorkingDays" />
            </div>

            <div class="col-lg-4 col-xl-2 col-md-6 col-sm-12">
                <x-cards.widget :title="__('modules.attendance.daysPresent')" value="0" icon="calendar"
                    widgetId="daysPresent" />
            </div>

            <div class="col-lg-4 col-xl-2 col-md-6 col-sm-12">
                <x-cards.widget :title="__('modules.attendance.late')" value="0" icon="calendar" widgetId="daysLate" />
            </div>

            <div class="col-lg-4 col-xl-2 col-md-6 col-sm-12">
                <x-cards.widget :title="__('modules.attendance.halfDay')" value="0" icon="calendar" widgetId="halfDays" />
            </div>

            <div class="col-lg-4 col-xl-2 col-md-6 col-sm-12">
                <x-cards.widget :title="__('modules.attendance.absent')" value="0" icon="calendar" widgetId="absentDays" />
            </div>

            <div class="col-lg-4 col-xl-2 col-md-6 col-sm-12">
                <x-cards.widget :title="__('modules.attendance.holidays')" value="0" icon="calendar"
                    widgetId="holidayDays" />
            </div>
        </div>

        <!-- Task Box Start -->
        <x-cards.data class="mt-2">
            <div class="row">
                <div class="col-md-12">
                    {{-- Back and forward a month (a year in the whole-year view) --}}
                    <div class="mc-nav">
                        <button type="button" class="mc-nav-btn" id="mc-prev" title="{{ __('Previous') }}"><i class="bi bi-chevron-left"></i></button>
                        <span id="mc-title"></span>
                        <button type="button" class="mc-nav-btn" id="mc-next" title="{{ __('Next') }}"><i class="bi bi-chevron-right"></i></button>
                        <a href="javascript:;" class="mc-nav-link" id="mc-switch"></a>
                    </div>

                    {{-- The month as a calendar (attendances.ajax.member_calendar), or the year (member_year) --}}
                    <div id="attendance-data"></div>
                </div>
            </div>
        </x-cards.data>
        <!-- Task Box End -->
    </div>
    <!-- CONTENT WRAPPER END -->

@endsection

@push('scripts')

    <script>
        $('#user_id, #department, #month, #year, #late')
            .on('change',
                function() {
                    if ($('#user_id').val() != "all") {
                        $('#reset-filters').removeClass('d-none');
                        showTable();
                    } else if ($('#department').val() != "all") {
                        $('#reset-filters').removeClass('d-none');
                        showTable();
                    } else if ($('#month').val() != "all") {
                        $('#reset-filters').removeClass('d-none');
                        showTable();
                    } else if ($('#year').val() != "all") {
                        $('#reset-filters').removeClass('d-none');
                        showTable();
                    } else if ($('#late').val() != "all") {
                        $('#reset-filters').removeClass('d-none');
                        showTable();
                    } else {
                        $('#reset-filters').addClass('d-none');
                        showTable();
                    }
                });

        $('#reset-filters').click(function() {
            $('#filter-form')[0].reset();
            $('.filter-box .select-picker').selectpicker("refresh");
            $('#reset-filters').addClass('d-none');
            showTable();
        });

        function showTable() {
            var year = $('#year').val();
            var month = $('#month').val();
            var userId = $('#user_id').val();
            var department = $('#department').val();
            var late = $('#late').val();

            // Refresh counts
            var url = "{{ route('attendances.employee_data') }}";
            var token = "{{ csrf_token() }}";

            $.easyAjax({
                type: 'POST',
                data: {
                    '_token': token,
                    year: year,
                    month: month,
                    department: department,
                    late: late,
                    userId: userId
                },
                url: url,
                blockUI: true,
                container: '.content-wrapper',
                success: function(response) {
                    $('#attendance-data').html(response.data);
                    navTitle();
                    $('#daysPresent').html(response.daysPresent);
                    $('#daysLate').html(response.daysLate);
                    $('#halfDays').html(response.halfDays);
                    $('#totalWorkingDays').html(response.totalWorkingDays);
                    $('#absentDays').html(response.absentDays);
                    $('#holidayDays').html(response.holidays);
                }
            });
        }
        // ---- Month carousel: back / forward a month (a year in the whole-year view)
        var MONTHS = {!! json_encode(array_map(fn ($m) => \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F'), range(1, 12)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
        var NOW = { m: {{ (int) now(company()->timezone)->month }}, y: {{ (int) now(company()->timezone)->year }} };

        function navTitle() {
            var m = $('#month').val(), y = parseInt($('#year').val(), 10);
            var whole = m === 'all';
            $('#mc-title').text(whole ? @json(__('Year')) + ' ' + y : MONTHS[parseInt(m, 10) - 1] + ' ' + y);
            $('#mc-switch').text(whole ? @json(__('Show this month')) : @json(__('Show the whole year')));
            $('#mc-next').prop('disabled', whole ? y >= NOW.y : (y - NOW.y) * 12 + parseInt(m, 10) - NOW.m >= 12);   // a year ahead: the shifts to come
        }

        function setPeriod(m, y) {
            if (!$('#year option[value="' + y + '"]').length) {
                $('#year').append('<option value="' + y + '">' + y + '</option>');
            }
            $('#month').val(String(m));
            $('#year').val(String(y));
            $('#month, #year').selectpicker('refresh');
            showTable();
        }

        $('#mc-prev, #mc-next').click(function () {
            var step = this.id === 'mc-next' ? 1 : -1;
            var m = $('#month').val(), y = parseInt($('#year').val(), 10);

            if (m === 'all') {
                return setPeriod('all', y + step);
            }

            m = parseInt(m, 10) + step;
            if (m < 1) { m = 12; y--; }
            if (m > 12) { m = 1; y++; }
            setPeriod(m, y);
        });

        $('#mc-switch').click(function () {
            var y = parseInt($('#year').val(), 10);
            $('#month').val() === 'all' ? setPeriod(y === NOW.y ? NOW.m : 12, y) : setPeriod('all', y);
        });

        // In the whole-year view a month opens in full
        $('#attendance-data').on('click', '.my-month', function () {
            setPeriod($(this).data('month'), $('#year').val());
        });

        @if (canDataTableExport())
            $('#export-bymember').click(function() {
                var year = $('#year').val();
                var month = $('#month').val();

                var userId = $('#user_id').val();

                var url = "{{ route('attendances.export_attendance', [':year', ':month', ':userId']) }}";
                url = url.replace(':year', year).replace(':month', month).replace(':userId', userId);
                window.location.href=url;
            });
        @endif
        $('#attendance-data').on('click', '.view-attendance', function() {
            var attendanceID = $(this).data('attendance-id');
            var url = "{{ route('attendances.show', ':attendanceID') }}";
            url = url.replace(':attendanceID', attendanceID);

            $(MODAL_XL + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_XL, url);
        });

        // A past day without punches: how payroll counted it, with "Mark attendance".
        $('#attendance-data').on('click', '.cycle-day', function () {
            var url = "{{ route('attendances.cycle-day', [':userid', ':date']) }}";
            url = url.replace(':userid', $(this).data('user-id')).replace(':date', $(this).data('date'));

            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        });

        // ...and from there "Mark attendance" opens the add / edit form for that day.
        $('body').on('click', '.cycle-mark', function () {
            var d = String($(this).data('date')).split('-');
            var url = "{{ route('attendances.mark', [':userid', ':day', ':month', ':year']) }}";
            url = url.replace(':userid', $(this).data('user-id')).replace(':day', d[2]).replace(':month', d[1]).replace(':year', d[0]);

            $(MODAL_LG).modal('hide');
            $(MODAL_XL + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_XL, url);
        });

        $('#attendance-data').on('click', '.edit-attendance', function(event) {
            var attendanceDate = $(this).data('attendance-date');
            var userData = $(this).closest('tr').children('td:first');
            var userID = $(this).data('user-id');
            var year = $('#year').val();
            var month = $('#month').val();

            var url = "{{ route('attendances.mark', [':userid', ':day', ':month', ':year']) }}";
            url = url.replace(':userid', userID);
            url = url.replace(':day', attendanceDate);
            url = url.replace(':month', month);
            url = url.replace(':year', year);

            $(MODAL_XL + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_XL, url);
        });

        function editAttendance(id) {
            var url = "{{ route('attendances.edit', [':id']) }}";
            url = url.replace(':id', id);

            $(MODAL_XL + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_XL, url);
        }

        $('#attendance-data').on('click', '.request-regularise', function() {
            var date =  $(this).data('date');
            var userId = $('#userId').val();

            regulariseRequest(userId, date);
        });

        function regulariseRequest(userID, date) {
            const attendanceDate = date.split("-");
            let dayTime = attendanceDate[2];
            dayTime = dayTime.split(' ');
            let day = dayTime[0];
            let month = attendanceDate[1];
            let year = attendanceDate[0];

            var url = "{{ route('attendances.request-regulisation', [':userid', ':day', ':month', ':year']) }}";
            url = url.replace(':userid', userID);
            url = url.replace(':day', day);
            url = url.replace(':month', month);
            url = url.replace(':year', year);

            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        }

        $('#attendance-data').on('click', '.request-pending', function() {
            var date =  $(this).data('date');
            var userId = $('#userId').val();

            pendingRequest(userId, date);

        });

        function pendingRequest(userID, date) {
            const attendanceDate = date.split("-");
            let dayTime = attendanceDate[2];
            dayTime = dayTime.split(' ');
            let day = dayTime[0];
            let month = attendanceDate[1];
            let year = attendanceDate[0];

            var url = "{{ route('attendances.request-pending', [':userid', ':day', ':month', ':year']) }}";
            url = url.replace(':userid', userID);
            url = url.replace(':day', day);
            url = url.replace(':month', month);
            url = url.replace(':year', year);

            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        }

        @if ($startAt)
            setPeriod({{ (int) $startAt->month }}, {{ (int) $startAt->year }});
        @else
            showTable();
        @endif
    </script>

@endpush
