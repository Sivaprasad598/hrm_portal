<!-- SETTINGS SIDEBAR START -->
<div class="mobile-close-overlay w-100 h-100" id="close-settings-overlay"></div>
<div class="settings-sidebar bg-white py-3" id="mob-settings-sidebar">
    <a class="d-block d-lg-none close-it" id="close-settings"><i class="fa fa-times"></i></a>

    <!-- SETTINGS SEARCH START -->
    <form class="border-bottom-grey px-4 pb-3 d-flex">
        <div class="input-group rounded py-1 border-grey">
            <div class="input-group-prepend">
                <span class="input-group-text border-0 bg-white">
                    <i class="fa fa-search f-12 text-lightest"></i>
                </span>
            </div>
            <input type="text" id="search-setting-menu" class="form-control border-0 f-14 pl-0"
                   placeholder="@lang('app.search')">
        </div>
    </form>
    <!-- SETTINGS SEARCH END -->

    <!-- SETTINGS MENU START -->
    <ul class="settings-menu" id="settingsMenu">

        @if (user()->permission('manage_app_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="app_settings" :href="\App\Support\ModulePresence::href('app-settings.index')"
                                 :text="__('app.menu.appSettings')"/>
        @endif

        @if (user()->permission('manage_app_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="app_launcher_settings"
                                 :href="\App\Support\ModulePresence::href('app-launcher-settings.index')"
                                 :text="__('App Launcher Settings')"/>
        @endif

        @if (user()->permission('manage_attendance_setting') == 'all' && in_array('attendance', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="attendance_settings"
                                 :href="\App\Support\ModulePresence::href('attendance-settings.index')" :text="__('app.menu.attendanceSettings')"/>

            {{-- The shifts decide what counts as a full day, a half day and a
                 late mark, so they belong beside the attendance settings they
                 are read with. The page existed but had no way in other than a
                 tab. --}}
            {{-- Shifts are a tab of Attendance Settings: no separate "Shift Settings" entry. --}}

            {{-- Each branch's default shift and week offs (app-modules/BranchAttendance). --}}
            @if (\Illuminate\Support\Facades\Route::has('branch-attendance.index'))
                <x-setting-menu-item :active="$activeMenu" menu="branch_attendance"
                                     :href="route('branch-attendance.index')" :text="__('Branch Attendance')"/>
            @endif

        @endif

        {{-- The device connection and the nightly run: technical (Roles & Permissions -> Attendance -> Biometric: Technical). --}}
        {{-- Same check as the page itself (BiometricSettingController::ROLES): Super Admin, Admin and HR --}}
        @if (user()->permission('manage_attendance_setting') == 'all' && array_intersect(\App\Http\Controllers\BiometricSettingController::ROLES, user_roles())
            && in_array('attendance', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="biometric_settings"
                                 :href="\App\Support\ModulePresence::href('biometric-settings.index')" :text="__('app.menu.biometricSettings')"/>
        @endif

        @if (array_intersect(['admin', 'manager_admin'], user_roles()))
            <x-setting-menu-item :active="$activeMenu" menu="data_clean"
                                 :href="\App\Support\ModulePresence::href('data-clean.index')" :text="__('Data Clean')"/>
        @endif

        @if (user()->permission('manage_company_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="business_address" :href="\App\Support\ModulePresence::href('business-address.index')"
                                 :text="__('app.menu.businessAddresses')"/>
        @endif

        @if (user()->permission('manage_company_setting') == 'all' || user()->permission('edit_employees') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="ai_settings" :href="\App\Support\ModulePresence::href('ai-settings.index')"
                                 :text="__('AI Settings')"/>
        @endif

        @if (\App\Services\Recruit\RecruitAccess::can('settings'))
            <x-setting-menu-item :active="$activeMenu" menu="recruitment_settings" :href="\App\Support\ModulePresence::href('recruitment-settings.index')"
                                 :text="__('Recruitment Settings')"/>
        @endif

        @if (user()->permission('manage_company_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="company_settings" :href="\App\Support\ModulePresence::href('company-settings.index')"
                                 :text="__('app.menu.accountSettings')"/>
        @endif

        @if (user()->permission('manage_contract_setting') == 'all' && in_array('contracts', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="contract_settings" :href="\App\Support\ModulePresence::href('contract-settings.index')"
                                 :text="__('app.menu.contractSettings')"/>
        @endif

        @if (user()->permission('manage_currency_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="currency_settings" :href="\App\Support\ModulePresence::href('currency-settings.index')"
                                 :text="__('app.menu.currencySettings')"/>
        @endif

        @if (user()->permission('manage_custom_field_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="custom_fields" :href="\App\Support\ModulePresence::href('custom-fields.index')"
                                 :text="__('app.menu.customFields')"/>
        @endif

        @if (isArowana() && user()->permission('manage_custom_link_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="custom_link_settings"
                                :href="\App\Support\ModulePresence::href('custom-link-settings.index')"
                                :text="__('app.menu.customLinkSetting')"/>
        @endif

        @if (isArowana() && in_array('admin', user_roles()))
            <x-setting-menu-item :active="$activeMenu" menu="database_backup_settings"
                                 :href="\App\Support\ModulePresence::href('database-backup-settings.index')"
                                 :text="__('app.menu.databaseBackupSetting')"/>
        @endif

        @if (user()->permission('manage_company_setting') == 'all' || user()->permission('manage_app_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="app_downloads" :href="\App\Support\ModulePresence::href('downloads.index')"
                                 :text="__('app.menu.downloads')"/>
        @endif

        @if (user()->permission('manage_finance_setting') == 'all' && (in_array('invoices', user_modules()) ||
        in_array('estimates', user_modules()) || in_array('orders', user_modules()) || in_array('leads', user_modules()) || in_array('payments', user_modules())))
            <x-setting-menu-item :active="$activeMenu" menu="invoice_settings" :href="\App\Support\ModulePresence::href('invoice-settings.index')"
                                 :text="__('app.menu.financeSettings')"/>
        @endif

        @if (isArowana() && (user()->permission('manage_gdpr_setting') == 'all' || in_array('client', user_modules())))
            <x-setting-menu-item :active="$activeMenu" menu="gdpr_settings" :href="\App\Support\ModulePresence::href('gdpr-settings.index')"
                                 :text="__('app.menu.gdprSettings')"/>
        @endif

        @if (isArowana() && user()->permission('manage_google_calendar_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="google_calendar_settings"
                                 :href="\App\Support\ModulePresence::href('google-calendar-settings.index')"
                                 :text="__('app.menu.googleCalendarSetting')"/>
        @endif

        @if (isArowana() && user()->permission('manage_language_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="language_settings"
                                 :href="\App\Support\ModulePresence::href('language-settings.index')"
                                 :text="__('app.menu.languageSettings')"/>
        @endif

        @if (user()->permission('manage_lead_setting') == 'all' && in_array('leads', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="lead_settings" :href="\App\Support\ModulePresence::href('lead-settings.index')"
                                 :text="__('app.menu.leadSettings')"/>
        @endif

        @if (user()->permission('manage_leave_setting') == 'all' && in_array('leaves', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="leave_settings" :href="\App\Support\ModulePresence::href('leaves-settings.index')"
                                 :text="__('app.menu.leaveSettings')"/>
        @endif

        @if (user()->permission('manage_message_setting') == 'all' && in_array('messages', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="message_settings" :href="\App\Support\ModulePresence::href('message-settings.index')"
                                 :text="__('app.menu.messageSettings')"/>
        @endif

        @if (user()->permission('manage_module_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="module_settings" :href="\App\Support\ModulePresence::href('module-settings.index')"
                                 :text="__('app.menu.moduleSettings')"/>
        @endif

        @if (user()->permission('manage_company_setting') == 'all' || user()->permission('edit_employees') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="notice_period_settings"
                                 :href="\App\Support\ModulePresence::href('notice-period-settings.index')"
                                 :text="__('app.menu.noticePeriodSettings')"/>
        @endif

        {{-- Offer letters: wording, footer, numbering (OfferLetterSettingController::canEdit) --}}
        @if (\App\Http\Controllers\OfferLetterSettingController::canEdit())
            <x-setting-menu-item :active="$activeMenu" menu="offer_letter_settings"
                                 :href="\App\Support\ModulePresence::href('offer-letter-settings.index')"
                                 :text="__('Letter Settings')"/>
        @endif

        @if (user()->permission('manage_notification_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="notification_settings" :href="\App\Support\ModulePresence::href('notifications.index')"
                                 :text="__('app.menu.notificationSettings')"/>
        @endif

        @if (user()->permission('manage_payment_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="payment_gateway_settings"
                                 :href="\App\Support\ModulePresence::href('payment-gateway-settings.index')"
                                 :text="__('app.menu.paymentGatewayCredential')"/>
        @endif

        @if (user()->permission('manage_company_setting') == 'all' || \App\Services\Access\PayrollAccess::can('settings'))
            <x-setting-menu-item :active="$activeMenu" menu="payslip_settings" :href="\App\Support\ModulePresence::href('payslip-settings.index')"
                                 :text="__('app.menu.payslipSettings')"/>
        @endif

        {{-- Profile Settings: not on the Settings menu any more (each person's details are
             on their own employee record); the menu row is switched off by migration
             2026_11_13_100002_hide_profile_settings_menu --}}

        @if (user()->permission('manage_project_setting') == 'all' && in_array('projects', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="project_settings" :href="\App\Support\ModulePresence::href('project-settings.index')"
                                 :text="__('app.menu.projectSettings')"/>
        @endif

        @if (\App\Services\Tracker\TrackerAccess::settings() && in_array('projects', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="project_tracker_settings" :href="route('project-tracker-settings.index')"
                                 :text="__('Project Tracker')"/>
        @endif

        @if (user()->permission('manage_role_permission_setting') == 'all')
            {{-- Access: pages and actions per role. Roles & Permissions and
                 Assign Menus are linked from it under "Advanced". --}}
            <x-setting-menu-item :active="in_array($activeMenu, ['role_permissions', 'role_management']) ? 'access_settings' : $activeMenu"
                                 menu="access_settings" :href="\App\Support\ModulePresence::href('access-settings.index')" :text="__('Access')"/>

            <x-setting-menu-item :active="$activeMenu" menu="menu_management"
                                 :href="\App\Support\ModulePresence::href('menu-management.index')"
                                 :text="__('Add Menu')"/>
        @elseif (\App\Http\Controllers\AssignMenuController::canManage())
            {{-- the Admin: gives other roles the menus their own role has (2026-11-23) --}}
            <x-setting-menu-item :active="$activeMenu" menu="role_management" :href="route('assign-menus.index')" :text="__('Menu Access')"/>
        @endif

        <x-setting-menu-item :active="$activeMenu" menu="security_settings" :href="\App\Support\ModulePresence::href('security-settings.index')"
                             :text="__('app.menu.securitySettings')"/>

        @if (isArowana() && user()->permission('manage_company_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="sign_up_setting" :href="\App\Support\ModulePresence::href('sign-up-settings.index')"
                                :text="__('app.menu.signUpSetting')"/>
        @endif

        @if (isArowana() && user()->permission('manage_social_login_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="social_auth_settings"
                                 :href="\App\Support\ModulePresence::href('social-auth-settings.index')" :text="__('app.menu.socialLogin')"/>
        @endif

        @if (isArowana() && user()->permission('manage_storage_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="storage_settings"
                                 :href="\App\Support\ModulePresence::href('storage-settings.index')"
                                 :text="__('app.menu.storageSettings')"/>
        @endif

        @if (user()->permission('manage_task_setting') == 'all' && in_array('tasks', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="task_settings" :href="\App\Support\ModulePresence::href('task-settings.index')"
                                 :text="__('app.menu.taskSettings')"/>
        @endif

        @if (user()->permission('manage_tax') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="tax_settings" :href="\App\Support\ModulePresence::href('taxes.index')"
                                 :text="__('app.menu.taxSettings')"/>
        @endif

        @if (user()->permission('manage_theme_setting') == 'all')
            <x-setting-menu-item :active="$activeMenu" menu="theme_settings" :href="\App\Support\ModulePresence::href('theme-settings.index')"
                                 :text="__('app.menu.themeSettings')"/>
        @endif

        @if (user()->permission('manage_ticket_setting') == 'all' && in_array('tickets', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="ticket_settings" :href="\App\Support\ModulePresence::href('ticket-settings.index')"
                                 :text="__('app.menu.ticketSettings')"/>
        @endif

        @if (user()->permission('manage_time_log_setting') == 'all' && in_array('timelogs', user_modules()))
            <x-setting-menu-item :active="$activeMenu" menu="timelog_settings" :href="\App\Support\ModulePresence::href('timelog-settings.index')"
                                 :text="__('app.menu.timeLogSettings')"/>
        @endif

        {{--
        @if (isArowana() && in_array('admin', user_roles()) && global_setting()->system_update)
            <x-setting-menu-item :active="$activeMenu" menu="update_settings" :href="\App\Support\ModulePresence::href('update-settings.index')"
                                 :text="__('app.menu.updates')"/>
        @endif
        --}}

        {{-- Settings sub menus added in Menu Management that are not hard-coded above --}}
        @if (in_array('admin', user_roles()))
            @foreach (\App\View\Components\SettingMenuItem::extraSettingsMenus() as $extraMenu)
                @php $extraUrl = \App\View\Components\SettingMenuItem::menuUrl($extraMenu); @endphp
                <x-setting-menu-item :active="$activeMenu" :menu="'db_menu_' . $extraMenu->id"
                                     :href="$extraUrl ?: 'javascript:;'"
                                     :text="$extraMenu->menu_name ?? $extraMenu->name"/>
            @endforeach
        @endif

        @foreach (arowana_plugins() as $item)
            @includeIf(strtolower($item).'::sections.setting-sidebar')
        @endforeach

    </ul>
    <!-- SETTINGS MENU END -->

</div>
<!-- SETTINGS SIDEBAR END -->

<script>
    $("body").on("click", ".ajax-tab", function (event) {
        event.preventDefault();

        $('.project-menu .p-sub-menu').removeClass('active');
        $(this).addClass('active');

        const requestUrl = this.href;

        $.easyAjax({
            url: requestUrl,
            blockUI: true,
            container: ".content-wrapper",
            historyPush: true,
            success: function (response) {
                if (response.status === "success") {
                    $('.content-wrapper').html(response.html);
                    init('.content-wrapper');
                }
            }
        });
    });

    $("#search-setting-menu").on("keyup", function () {
        var value = this.value.toLowerCase().trim();
        $("#settingsMenu li").show().filter(function () {
            return $(this).text().toLowerCase().trim().indexOf(value) == -1;
        }).hide();
    });

    // the open page's entry in view (none is lit on a page that is not in this menu)
    var settingsActive = document.querySelector('#settingsMenu .active');
    if (settingsActive) { settingsActive.scrollIntoView({ block: 'nearest' }); }

</script>
