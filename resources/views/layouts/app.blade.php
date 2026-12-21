{{-- A content swap (sections/page-swap: only the page's content changes, the sidebar
     and top bar stay) is answered with layouts.swap; everything else with the
     full page below. --}}
@if (request()->header('X-Page-Swap') === '1')
@include('layouts.swap')
@else
<!doctype html>
{{-- the portal has its own English / Telugu / Hindi: the browser must not translate it on top (it turned names and English pages into Telugu) --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" translate="no" class="notranslate">

<head>
    <meta name="google" content="notranslate">
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

    <link rel="icon" type="image/png" sizes="16x16" href="{{ companyOrGlobalSetting()->favicon_url }}">

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="{{ asset('vendor/css/all.min.css') }}" defer="defer">

    <!-- Simple Line Icons -->
    <link rel="stylesheet" href="{{ asset('vendor/css/simple-line-icons.css') }}" defer="defer">

    <!-- Datepicker -->
    <link rel="stylesheet" href="{{ asset('vendor/css/datepicker.min.css') }}" defer="defer">

    <!-- TimePicker -->
    <link rel="stylesheet" href="{{ asset('vendor/css/bootstrap-timepicker.min.css') }}" defer="defer">

    <!-- Select Plugin -->
    <link rel="stylesheet" href="{{ asset('vendor/css/select2.min.css') }}" defer="defer">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="{{ asset('vendor/css/bootstrap-icons.css') }}" defer="defer">

    <meta name="page-styles-early">
    @stack('datatable-styles')
    <meta name="page-styles-early-end">

    <!-- Template CSS -->
    <link type="text/css" rel="stylesheet" media="all" href="{{ asset('css/main.css') }}?v={{ filemtime(public_path('css/main.css')) }}">

    <title>{{ is_array(__($pageTitle)) ? $pageTitle : __($pageTitle) }}</title>
    <meta name="msapplication-TileColor" content="#ffffff">
    <meta name="msapplication-TileImage" content="{{ companyOrGlobalSetting()->favicon_url }}">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}"/>
    <meta name="page-styles">
    @isset($activeSettingMenu)
        <style>
            .preloader-container {
                margin-left: 510px;
                width: calc(100% - 510px)
            }

            .blur-code {
                filter: blur(3px);

            }

            .purchase-code {
                transition: filter .2s ease-out;
                margin-right: 4px;
            }
            .ql-editor {
                text-align: left;
                white-space: unset;
            }
        </style>
    @endisset

    @stack('styles')
    <meta name="page-styles-end">

    @includeIf('aitools::includes.quill-rephrase-styles')

    <style>
        :root {
            --fc-border-color: #E8EEF3;
            --fc-button-text-color: #99A5B5;
            --fc-button-border-color: #99A5B5;
            --fc-button-bg-color: #ffffff;
            --fc-button-active-bg-color: #171f29;
            --fc-today-bg-color: #f2f4f7;
        }

        .fc a[data-navlink] {
            color: #99a5b5;
        }

        .ql-editor p {
            line-height: 1.42;
            margin: revert;
        }

        .ql-container .ql-tooltip {
            left: 8.5px !important;
            top: -17px !important;
        }

        .table [contenteditable="true"] {
            height: 55px;
        }

        .table [contenteditable="true"]:hover::after {
            content: "{{ __('app.clickEdit') }}" !important;
        }

        .table [contenteditable="true"]:focus::after {
            content: "{{ __('app.anywhereSave') }}" !important;
        }

        .table-bordered .displayName {
            padding: 17px;
        }

        p {
            word-break: break-word;
        }
        .inactive{
            opacity: 0.7;
        }
    </style>

    {{-- Custom theme styles --}}
    @if (!user()->dark_theme)
        @include('sections.theme_css')
    @endif

    @if (file_exists(public_path() . '/css/app-custom.css'))
        {{-- Stamped with the file's own modification time. Without it the
             browser keeps the copy it already has, and an edit to this
             stylesheet shows up for nobody who has loaded the page before. --}}
        <link href="{{ asset('css/app-custom.css') }}?v={{ filemtime(public_path('css/app-custom.css')) }}" rel="stylesheet">
    @endif

    @if (file_exists(public_path() . '/css/theme-custom.css'))
        <link href="{{ asset('css/theme-custom.css') }}?v={{ filemtime(public_path('css/theme-custom.css')) }}" rel="stylesheet">
    @endif

    {{-- Open Sans everywhere (public/css/open-sans.css) --}}
    <link href="{{ asset('css/open-sans.css') }}?v={{ filemtime(public_path('css/open-sans.css')) }}" rel="stylesheet">

    {{-- Epic HR look (public/css/epic): its font and theme, loaded last --}}
    <link href="{{ asset('css/epic/fonts.css') }}?v={{ filemtime(public_path('css/epic/fonts.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/epic/theme.css') }}?v={{ filemtime(public_path('css/epic/theme.css')) }}" rel="stylesheet">
    @include('sections.epic-colors')
    @include('sections.brand-loader')
    {{-- instant, smooth moves between pages (prerender on hover, view transitions, top bar) --}}
    @include('sections.fast-nav')

    <script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
    {{-- notes what each page's scripts attach outside its content, to take it off again on a content swap --}}
    @include('sections.page-swap-track')
    <script src="{{ asset('vendor/jquery/modernizr.min.js') }}"></script>
    <script src="{{ asset('vendor/jquery/bootstrap-colorpicker.js') }}"></script>

    {{-- Timepicker --}}
    <script src="{{ asset('vendor/jquery/bootstrap-timepicker.min.js') }}" defer="defer"></script>

    @includeif('sections.push-setting-include')

    {{-- Include file for widgets if exist --}}
    @includeif('sections.custom_script')

    <script>
        const checkMiniSidebar = localStorage.getItem("mini-sidebar");
    </script>

</head>


<body id="body" class="{{ user()->dark_theme ? 'dark-theme' : 'epic' }} {{ \App\Services\Access\AssignedModules::plainEmployee() ? 'epic-solo' : '' }} {{ isRtl('rtl') }}">
<div class="nav-progress" aria-hidden="true"></div>
<script>
    PageSwap.bodyClass = document.body.className;   // before any page adds its own
    if (checkMiniSidebar == "yes" || checkMiniSidebar == "") {
        $('body').addClass('sidebar-toggled');
    }
</script>
{{-- include topbar --}}
@include('sections.topbar')

{{-- Epic HR icon strip, left of the menu (light theme) --}}
@unless (user()->dark_theme)
    @include('sections.epic-strip')
@endunless

{{-- include sidebar menu --}}
@include('sections.sidebar')

<!-- BODY WRAPPER START -->
<div class="clearfix body-wrapper">


    <!-- MAIN CONTAINER START -->
    <section class="mb-5 main-container bg-additional-grey mb-sm-0" id="fullscreen">

        <div class="preloader-container d-flex justify-content-center align-items-center">
            <div class="spinner-border" role="status" aria-hidden="true"></div>
        </div>


        {{-- the tab row, the page's filters and its content (also what a content swap replaces) --}}
        <script>PageSwap.scope(true);</script>
        @include('layouts.page-body')
        <script>PageSwap.scope(false);</script>

    </section>
    <!-- MAIN CONTAINER END -->
</div>
<!-- BODY WRAPPER END -->
@include('sections.modals')

{{-- Birthday / anniversary greeting, once on the day --}}
@include('sections.celebration')

{{-- Images and PDFs open in a preview popup --}}
@include('sections.doc-preview')

{{-- Legacy pages in a frame grow to their content, so the page scrolls as one --}}
@include('sections.legacy-frame')

{{-- A table row's actions as buttons on the row, not in a "⋮" menu --}}
@include('sections.row-actions')

{{-- Epic HR look: strip menu button, plain count cards --}}
@include('sections.epic-ui')

@includeIf('aitools::floating-chat-widget')

<!-- Global Required Javascript -->
<script src="{{ asset('js/main.js') }}?v={{ filemtime(public_path('js/main.js')) }}"></script>
{{-- pop-ups and the side panel come in complete, with one loader meanwhile --}}
@include('sections.modal-loading')
{{-- sidebar / tab links change only the page content (the rest of the page stays) --}}
@include('sections.page-swap')
<script>
    // Row action menus near the bottom of a list opened downwards and were cut
    // off by the table's scroll box (QA TC-0043/0044): while a menu is open the
    // table stops being a scroll box, so the menu measures its room against the
    // page (opening upwards when needed) and spills out instead of being clipped.
    // Not a global boundary: Bootstrap then makes every parent static, which
    // stretched select menus to the card's full width.
    $(document)
        .on('show.bs.dropdown', '.table-responsive', function () { $(this).css('overflow', 'visible'); })
        .on('hidden.bs.dropdown', '.table-responsive', function () { $(this).css('overflow', ''); });

    // Translation of default values for the select picker box.
    $.fn.selectpicker.Constructor.DEFAULTS.noneSelectedText = "@lang('placeholders.noneSelectedText')";
    $.fn.selectpicker.Constructor.DEFAULTS.noneResultsText = "@lang('placeholders.noneResultsText')";
    $.fn.selectpicker.Constructor.DEFAULTS.selectAllText = "@lang('placeholders.selectAllText')";
    $.fn.selectpicker.Constructor.DEFAULTS.deselectAllText = "@lang('placeholders.deselectAllText')";

    const MODAL_DEFAULT = '#myModalDefault';
    const MODAL_LG = '#myModal';
    const MODAL_XL = '#myModalXl';
    const MODAL_HEADING = '#modelHeading';
    const RIGHT_MODAL = '#task-detail-1';
    const RIGHT_MODAL_CONTENT = '#right-modal-content';
    const RIGHT_MODAL_TITLE = '#right-modal-title';

    // A handful of views call toastr.success/error/etc directly, but the toastr
    // library itself is never actually loaded anywhere in this app (only
    // referenced) — every such call throws "toastr is not defined". Shim it as
    // a thin wrapper over SweetAlert2, using the exact toast style this app's
    // own $.easyAjax helper already falls back to internally.
    if (typeof window.toastr === 'undefined') {
        const toastrToast = function (icon, message) {
            Swal.fire({
                icon: icon,
                text: message,
                toast: true,
                position: 'top-end',
                timer: 3000,
                timerProgressBar: true,
                showConfirmButton: false,
                customClass: {confirmButton: 'btn btn-primary'},
                showClass: {popup: 'swal2-noanimation', backdrop: 'swal2-noanimation'}
            });
        };
        window.toastr = {
            success: (message) => toastrToast('success', message),
            error: (message) => toastrToast('error', message),
            warning: (message) => toastrToast('warning', message),
            info: (message) => toastrToast('info', message)
        };
    }

    // A form that saves and then goes to another page lost its "saved" message
    // with the page (QA TC-0039/0040/0071). goWithMessage() keeps it for the
    // next page, which shows it on load.
    window.goWithMessage = function (url, message) {
        try {
            if (message) { sessionStorage.setItem('arw-flash', message); }
        } catch (e) {}
        window.location.href = url;
    };
    document.addEventListener('DOMContentLoaded', function () {
        let flash = null;
        try {
            flash = sessionStorage.getItem('arw-flash');
            sessionStorage.removeItem('arw-flash');
        } catch (e) {}
        if (flash && window.toastr) { window.toastr.success(flash); }
    });
    const company = @json(companyOrGlobalSetting());
    const pusher_setting = @json(pusher_settings());
    const message_setting = @json(message_setting());
    const SEARCH_KEYWORD = "{{ request('search_keyword') }}";
    const MOMENTJS_TIME_FORMAT = "{{ (companyOrGlobalSetting()->time_format == 'h:i A') ? 'hh:mm A' : ( (companyOrGlobalSetting()->time_format == 'h:i a') ? 'hh:mm a' : 'H:mm') }}";

    const datepickerConfig = {
        formatter: (input, date, instance) => {
            input.value = moment(date).format('{{ companyOrGlobalSetting()->moment_date_format }}')
        },
        showAllDates: true,
        customDays: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!},
        customMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear())!!},
        customOverlayMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear())!!},
        overlayButton: "@lang('app.submit')",
        overlayPlaceholder: "@lang('app.enterYear')",
        startDay: parseInt("{{ attendance_setting()?->week_start_from }}")
    };

    const daterangeConfig = {
        "@lang('app.today')": [moment(), moment()],
        "@lang('app.last30Days')": [moment().subtract(29, 'days'), moment()],
        "@lang('app.thisMonth')": [moment().startOf('month'), moment().endOf('month')],
        "@lang('app.lastMonth')": [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')],
        "@lang('app.last90Days')": [moment().subtract(89, 'days'), moment()],
        "@lang('app.last6Months')": [moment().subtract(6, 'months'), moment()],
        "@lang('app.last1Year')": [moment().subtract(1, 'years'), moment()]
    };

    const daterangeLocale = {
        "format": "{{ companyOrGlobalSetting()->moment_date_format }}",
        "customRangeLabel": "@lang('app.customRange')",
        "separator": " @lang('app.to') ",
        "applyLabel": "@lang('app.apply')",
        "cancelLabel": "@lang('app.cancel')",
        "monthNames": {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear())!!},
        "daysOfWeek": {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!},
        "firstDay": parseInt("{{ attendance_setting()?->week_start_from }}")
    };

    const dropifyMessages = {
        default: "@lang('app.dragDrop')",
        replace: "@lang('app.dragDropReplace')",
        remove: "@lang('app.remove')",
        error: "@lang('messages.errorOccured')",
    };

    const DROPZONE_FILE_ALLOW = "{{ global_setting()->allowed_file_types }}";
    const DROPZONE_MAX_FILESIZE = "{{ global_setting()->allowed_file_size }}";
    const DROPZONE_MAX_FILES = "{{ global_setting()->allow_max_no_of_files }}";

    Dropzone.prototype.defaultOptions.dictFallbackMessage = "{{ __('modules.projectTemplate.dropFallbackMessage') }}";
    Dropzone.prototype.defaultOptions.dictFallbackText = "{{ __('modules.projectTemplate.dropFallbackText') }}";
    Dropzone.prototype.defaultOptions.dictFileTooBig = "{{ __('modules.projectTemplate.dropFileTooBig') }}";
    Dropzone.prototype.defaultOptions.dictInvalidFileType = "{{ __('modules.projectTemplate.dropInvalidFileType') }}";
    Dropzone.prototype.defaultOptions.dictResponseError = "{{ __('modules.projectTemplate.dropResponseError') }}";
    Dropzone.prototype.defaultOptions.dictCancelUpload = "{{ __('modules.projectTemplate.dropCancelUpload') }}";
    Dropzone.prototype.defaultOptions.dictCancelUploadConfirmation = "{{ __('modules.projectTemplate.dropCancelUploadConfirmation') }}";
    Dropzone.prototype.defaultOptions.dictRemoveFile = "{{ __('modules.projectTemplate.dropRemoveFile') }}";
    Dropzone.prototype.defaultOptions.dictMaxFilesExceeded = "{{ __('modules.projectTemplate.dropMaxFilesExceeded') }}";
    Dropzone.prototype.defaultOptions.dictDefaultMessage = "{{ __('modules.projectTemplate.dropFile') }}";
    Dropzone.prototype.defaultOptions.timeout = 0;

    $('#datatableRange').on('apply.daterangepicker', (event, picker) => {
        cb(picker.startDate, picker.endDate);
        const startDate = picker.startDate.format('{{ companyOrGlobalSetting()->moment_date_format }}');
        const endDate = picker.endDate.format('{{ companyOrGlobalSetting()->moment_date_format }}');
        $('#datatableRange').val(`${startDate} @lang("app.to") ${endDate}`);
    });

    $('#datatableRange2').on('apply.daterangepicker', (event, picker) => {
        cb(picker.startDate, picker.endDate);
        $('#datatableRange2').val(picker.startDate.format('{{ companyOrGlobalSetting()->moment_date_format }}') +
            ' @lang("app.to") ' + picker.endDate.format(
                '{{ companyOrGlobalSetting()->moment_date_format }}'));
    });

    function cb(start, end) {
        $('#datatableRange, #datatableRange2').val(start.format('{{ companyOrGlobalSetting()->moment_date_format }}') +
            ' @lang("app.to") ' + end.format(
                '{{ companyOrGlobalSetting()->moment_date_format }}'));
        $('#reset-filters, #reset-filters-2').removeClass('d-none');

    }

</script>

<!-- Scripts -->
<script>
    window.Laravel = {!! json_encode([
    'csrfToken' => csrf_token(),
    'user' => user(),
]) !!};
</script>

<script>PageSwap.scope(true);</script>
{!! \App\Support\PageScripts::globalize($__env->yieldPushContent('scripts')) !!}
<script>PageSwap.scope(false);</script>

@if (user() && in_array('tasks', user_modules()))
    @include('task-blockers.scripts')
@endif

<script>
    // The page is usable once its HTML is in: the pickers are set up and the
    // loader goes then, rather than after every image and frame has loaded (the
    // window "load" event) and a slow fade - which kept each page covered longer.
    // Registered after the pages' own ready handlers (their scripts stack above), as before.
    $(function () {
        try { init(); } catch (e) { window.__initError = String(e && e.stack || e); }
        $(".preloader-container").fadeOut(120, function () {
            $(this).removeClass("d-flex");
        });
    });

    $('body').on('click', '.view-notification', function (event) {
        event.preventDefault();
        const id = $(this).data('notification-id');
        const href = $(this).attr('href');

        $.easyAjax({
            url: "{{ route('mark_single_notification_read') }}",
            type: "POST",
            data: {
                '_token': "{{ csrf_token() }}",
                'id': id
            },
            success: function () {
                if (typeof href !== 'undefined') {
                    window.location = href;
                }
            }
        });
    });

    $('body').on('click', '.img-lightbox', function () {
        const imageUrl = $(this).data('image-url');
        const url = "{{ route('front.public.show_image').'?image_url=' }}" + encodeURIComponent(imageUrl);
        $(MODAL_XL + ' ' + MODAL_HEADING).html('...');
        $.ajaxModal(MODAL_XL, url);
    });

    $('body').on('click', '.piechart-full-screen', function () {
        const chartData = JSON.stringify($(this).data('chart-data'));
        const chartId = $(this).data('chart-id');
        const url = "{{ route('front.public.show_piechart').'?chart_data=' }}" + encodeURIComponent(chartData) + "&chart_id=" + chartId;
        $(MODAL_XL + ' ' + MODAL_HEADING).html('...');
        $.ajaxModal(MODAL_XL, url);
    });

    function updateOnesignalPlayerId(userId) {
        $.easyAjax({
            url: '{{ route('profile.update_onesignal_id') }}',
            type: 'POST',
            data: {
                'userId': userId,
                '_token': '{{ csrf_token() }}'
            }
        })
    }

    if (SEARCH_KEYWORD !== '' && $('#search-text-field').length > 0) {
        $('#search-text-field').val(SEARCH_KEYWORD);
        $('#reset-filters').removeClass('d-none');
    }

    $('body').on('click', '.show-hide-purchase-code', function () {
        $('> .icon', this).toggleClass('fa-eye-slash fa-eye');
        $(this).siblings('span').toggleClass('blur-code ');
    });

</script>

@include('layouts.quill-script-include')

<script>
    $('body').on('click', '#pause-timer-btn, .pause-active-timer', function () {
        const id = $(this).data('time-id');
        let url = "{{ route('timelogs.pause_timer', ':id') }}";
        url = url.replace(':id', id);
        const token = '{{ csrf_token() }}';

        let currentUrl = $(this).data('url');

        $.easyAjax({
            url: url,
            blockUI: true,
            type: "POST",
            disableButton: true,
            buttonSelector: "#pause-timer-btn",
            data: {
                timeId: id,
                currentUrl: currentUrl,
                _token: token
            },
            success: function (response) {
                if (response.status === 'success') {
                    // Always refresh the page when timer is paused
                    window.location.reload();
                    // if ($('#myActiveTimer').length > 0) {
                    //     $(MODAL_XL + ' .modal-content').html(response.html);

                    //     if ($('#allTasks-table').length) {
                    //         window.LaravelDataTables["allTasks-table"].draw(true);
                    //     }
                    // }

                    // if ($('#allTasks-table').length) {
                    //     window.LaravelDataTables["allTasks-table"].draw(true);
                    // }

                    // if (response.reload === 'yes') {
                    //     window.location.reload();
                    // } else {
                    //     $('#timer-clock').html(response.clockHtml);
                    // }
                }
            }
        })
    });

    $('body').on('click', '#resume-timer-btn, .resume-active-timer', function () {
        const id = $(this).data('time-id');
        let url = "{{ route('timelogs.resume_timer', ':id') }}";
        url = url.replace(':id', id);
        const token = '{{ csrf_token() }}';

        let currentUrl = $(this).data('url');

        $.easyAjax({
            url: url,
            blockUI: true,
            type: "POST",
            disableButton: true,
            buttonSelector: "#resume-timer-btn",
            data: {
                timeId: id,
                currentUrl: currentUrl,
                _token: token
            },
            success: function (response) {

                if (response.status === 'success') {
                    if ($('#myActiveTimer').length > 0) {
                        $(MODAL_XL + ' .modal-content').html(response.html);
                    }

                    $('#timer-clock').html(response.clockHtml);
                    if ($('#allTasks-table').length) {
                        window.LaravelDataTables["allTasks-table"].draw(true);
                    }

                    if (response.reload === 'yes') {
                        window.location.reload();
                    }
                }
            }
        })
    });

    $('body').on('click', '.stop-active-timer', function() {
            var url = "{{ route('timelogs.stopper_alert', ':id') }}?via=timelog";
            var id = $(this).data('time-id');
            url = url.replace(':id', id);
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
    });
</script>

@if (Route::has('messages.check_new_message') && in_array('messages', user_modules()))
    <script>
        function newMessageNotificationPlay() {
            var audio = new Audio("{{ asset('message-notification.mp3') }}");
            audio.play();
        }

        function checkNewMessage() {
            var url = "{{ route('messages.check_new_message') }}";
            var token = "{{ csrf_token() }}";

            $.easyAjax({
                url: url,
                type: "POST",
                data: {
                    '_token': token,
                },
                success: function (response) {
                    if (response.new_message_count > 0) {
                        newMessageNotificationPlay();
                        Swal.fire({
                            icon: 'info',
                            text: 'New message received.',

                            toast: true,
                            position: "top-end",
                            timer: 3000,
                            timerProgressBar: true,
                            showConfirmButton: false,

                            customClass: {
                                confirmButton: "btn btn-primary",
                            },
                            showClass: {
                                popup: "swal2-noanimation",
                                backdrop: "swal2-noanimation",
                            },
                        });
                    }
                }
            });
        }

        // Reduce server load
        // if (message_setting.send_sound_notification == 1 && !(pusher_setting.status === 1 && pusher_setting.messages === 1)) {
        //     window.setInterval(function () {
        //         checkNewMessage()
        //     }, 10000); // Check messages every 10 seconds
        // }

    </script>
@endif


<script>
    // Approving a leave needs no reason: a confirmation, then it is approved.
    // (Rejecting still asks why - leaves/reject.) Used by the leave list, the
    // leave page and the multi-day leave view.
    window.approveLeaveNow = function (el) {
        var $el = $(el);
        var type = $el.data('type') || 'single';
        Swal.fire({
            title: 'Approve this leave?', icon: 'question', showCancelButton: true,
            confirmButtonText: 'Approve', cancelButtonText: "@lang('app.cancel')",
            customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            $.easyAjax({
                url: "{{ route('leaves.leave_action') }}", type: 'POST', blockUI: true,
                data: { action: 'approved', leaveId: $el.data('leave-id'), userId: $el.data('user-id'), type: type,
                        approveReason: '', override: 0, _token: '{{ csrf_token() }}' },
                success: function (response) { if (response.status == 'success') { window.location.reload(); } }
            });
        });
    };
</script>
</body>

</html>
@endif
