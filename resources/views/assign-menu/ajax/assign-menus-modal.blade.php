<div id="assignMenusForm" class="d-flex flex-column">
    @csrf
    <input type="hidden" name="role_id" value="{{ $role->id }}">

    {{-- ==================== ADMIN NOTICE ==================== --}}
    @if ($role->id == 1)
        <div class="alert alert-info d-flex align-items-center mb-3 flex-shrink-0">
            <i class="fa fa-info-circle fa-lg mr-2"></i>
            <div>
                <strong>{{ __('Admin Role') }}</strong> — This role automatically has access to every menu.
            </div>
        </div>
    @endif

    @php
        // The permission a linked entry needs, as a badge: grey when the role holds it,
        // red when it does not (saving with the entry ticked grants it).
        $needBadge = function ($id) use ($menuStatus) {
            $s = $menuStatus[$id] ?? null;

            return $s ? '<span class="badge ' . ($s['holds'] ? 'badge-light border text-dark-grey' : 'badge-danger') . ' ml-2 f-10 font-weight-normal" title="'
                . e($s['holds'] ? 'The role holds this permission.' : 'The role does not hold this permission: the menu stays hidden. Save with it ticked to grant it.') . '">'
                . ($s['holds'] ? '' : 'needs ') . e($s['label']) . '</span>' : '';
        };
    @endphp

    @if ($role->id != 1)
        <div class="alert alert-light border f-12 mb-3 flex-shrink-0">
            @if ($comingSoonReady)
                <div class="mb-1"><i class="fa fa-rocket mr-1 text-primary"></i>{{ __('Tick Coming soon after a menu and this role sees it with a Soon tag, and a Coming soon page when they open it. Untick it to open the menu. Press Save Access to apply.') }}</div>
            @endif
            Each menu shows the permission it needs. <span class="badge badge-danger f-10">{{ __('needs …') }}</span> means this role cannot open it yet;
            save with it ticked and the permission is given. Changing a permission in Roles &amp; Permissions updates these menus too.
        </div>
    @endif

    {{-- ==================== QUICK ACTIONS ==================== --}}
    @if ($role->id != 1)
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap flex-shrink-0">
            <small class="text-muted">
                <i class="fa fa-info-circle"></i>
                {{ __('Check a main menu to auto-select its submenus and children.') }}
            </small>
            <div>
                <button type="button" class="btn btn-outline-success btn-sm" id="selectAllBtn">
                    <i class="fa fa-check-square"></i> Select All
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm" id="deselectAllBtn">
                    <i class="fa fa-square"></i> Deselect All
                </button>
            </div>
        </div>
    @endif

    {{-- ==================== MENU TREE (fills remaining space) ==================== --}}
    <div class="menu-access-tree flex-grow-1"
         style="overflow-y: auto; border: 1px solid #e9ecef; padding: 20px; border-radius: 6px; background: #fafafa;">

        @forelse ($menus as $mainMenu)
            <div class="main-menu-item mb-3 p-3 rounded" style="background: #fff; border: 1px solid #eee;">

                {{-- MAIN MENU (Level 0) --}}
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input main-checkbox"
                           id="menu_{{ $mainMenu->id }}" name="menu_ids[]" value="{{ $mainMenu->id }}"
                           {{ $role->id == 1 || in_array($mainMenu->id, $assignedMenus) ? 'checked' : '' }}
                           {{ $role->id == 1 || in_array($mainMenu->id, $lockedMenus ?? []) ? 'disabled' : '' }}>
                    <label class="custom-control-label font-weight-bold text-dark"
                           for="menu_{{ $mainMenu->id }}" style="cursor: pointer; font-size: 15px;">
                        <i class="fa fa-folder{{ $mainMenu->children->count() > 0 ? '-open' : '' }} text-warning mr-1"></i>
                        {{ $mainMenu->name }}{!! $needBadge($mainMenu->id) !!}@if (in_array($mainMenu->id, $lockedMenus ?? []))<span class="badge badge-light border ml-2 f-10 font-weight-normal" title="{{ __('Your role does not have this menu: only the Super Admin can give it') }}"><i class="fa fa-lock mr-1"></i>{{ __('Super Admin') }}</span>@endif
                    </label>
                    @include('assign-menu.ajax.soon-box', ['menu' => $mainMenu])
                </div>

                {{-- SUBMENUS (Level 1) --}}
                @if ($mainMenu->children->count() > 0)
                    <div class="submenu-container ml-4 mt-2">
                        @foreach ($mainMenu->children as $subMenu)
                            <div class="sub-menu-item mb-2">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input sub-checkbox"
                                           id="menu_{{ $subMenu->id }}" name="menu_ids[]" value="{{ $subMenu->id }}"
                                           {{ $role->id == 1 || in_array($subMenu->id, $assignedMenus) ? 'checked' : '' }}
                                           {{ $role->id == 1 || in_array($subMenu->id, $lockedMenus ?? []) ? 'disabled' : '' }}>
                                    <label class="custom-control-label text-secondary"
                                           for="menu_{{ $subMenu->id }}" style="cursor: pointer;">
                                        <i class="fa fa-level-up-alt fa-rotate-90 text-info mr-1"></i>
                                        {{ $subMenu->name }}{!! $needBadge($subMenu->id) !!}@if (in_array($subMenu->id, $lockedMenus ?? []))<span class="badge badge-light border ml-2 f-10 font-weight-normal" title="{{ __('Your role does not have this menu: only the Super Admin can give it') }}"><i class="fa fa-lock mr-1"></i>{{ __('Super Admin') }}</span>@endif
                                    </label>
                                    @include('assign-menu.ajax.soon-box', ['menu' => $subMenu])
                                </div>

                                {{-- CHILD MENUS (Level 2) --}}
                                @if ($subMenu->children->count() > 0)
                                    <div class="childmenu-container ml-4 mt-1">
                                        @foreach ($subMenu->children as $childMenu)
                                            <div class="child-menu-item mb-1">
                                                <div class="custom-control custom-checkbox">
                                                    <input type="checkbox" class="custom-control-input child-checkbox"
                                                           id="menu_{{ $childMenu->id }}" name="menu_ids[]" value="{{ $childMenu->id }}"
                                                           {{ $role->id == 1 || in_array($childMenu->id, $assignedMenus) ? 'checked' : '' }}
                                                           {{ $role->id == 1 || in_array($childMenu->id, $lockedMenus ?? []) ? 'disabled' : '' }}>
                                                    <label class="custom-control-label text-muted"
                                                           for="menu_{{ $childMenu->id }}" style="cursor: pointer;">
                                                        <i class="fa fa-circle-notch text-muted mr-1" style="font-size: 10px;"></i>
                                                        {{ $childMenu->name }}{!! $needBadge($childMenu->id) !!}@if (in_array($childMenu->id, $lockedMenus ?? []))<span class="badge badge-light border ml-2 f-10 font-weight-normal" title="{{ __('Your role does not have this menu: only the Super Admin can give it') }}"><i class="fa fa-lock mr-1"></i>{{ __('Super Admin') }}</span>@endif
                                                    </label>
                                                    @include('assign-menu.ajax.soon-box', ['menu' => $childMenu])
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

            </div>
        @empty
            <div class="text-center text-muted py-4">
                <i class="fa fa-inbox fa-2x mb-2"></i>
                <p>{{ __('No menus found in the database.') }}</p>
            </div>
        @endforelse

    </div>

    {{-- ==================== SELECTED COUNT ==================== --}}
    <div class="mt-2 text-right flex-shrink-0">
        <small class="text-muted">
            Selected: <span id="selectedCountBadge" class="badge badge-primary">0</span> menu(s)
        </small>
    </div>

    {{-- ==================== FOOTER ==================== --}}
    <div class="d-flex justify-content-end border-top pt-3 mt-3">
        <button type="button" class="btn btn-secondary mr-2" id="cancelAssignMenus">
            <i class="fa fa-times"></i> Cancel
        </button>
        @if ($role->id != 1)
            <button type="button" class="btn btn-primary" id="saveAssignMenusBtn">
                <i class="fa fa-save"></i> Save Access
            </button>
        @endif
    </div>
</div>

<script>
    $(document).ready(function () {

        // --------------------------------------------------
        // Coming soon: a marked menu marks the ticked ones under it; a menu the role does not have has no mark
        // --------------------------------------------------
        function accessBox(soon) { return $(document.getElementById('menu_' + soon.value)); }
        function groupOf(box) { return $(box).closest('.child-menu-item, .sub-menu-item, .main-menu-item'); }
        function soonBoxOf(item) { return item.find('.soon-check').first(); }
        function aboveOf(item) { return item.parent().closest('.sub-menu-item, .main-menu-item'); }

        function syncSoon() {
            // in page order, so a group is settled before what is under it
            $('#assignMenusForm .soon-check:not(:disabled)').each(function () {
                var has = accessBox(this).prop('checked'), above = aboveOf(groupOf(this));
                if (!has) { this.checked = false; }
                else if (above.length && soonBoxOf(above).prop('checked')) { this.checked = true; }
            });
        }

        $(document).off('change', '.soon-check').on('change', '.soon-check', function () {
            var item = groupOf(this), on = this.checked;
            if (on && !accessBox(this).prop('checked')) {
                accessBox(this).prop('checked', true);      // a tag needs the menu to be there (only this one, not those under it)
                for (var up = aboveOf(item); up.length; up = aboveOf(up)) { up.find('.main-checkbox, .sub-checkbox').first().prop('checked', true); }
            }
            item.find('.soon-check:not(:disabled)').prop('checked', on);
            if (!on) {
                for (var p = aboveOf(item); p.length; p = aboveOf(p)) { soonBoxOf(p).not(':disabled').prop('checked', false); }
            }
            updateSelectedCountBadge();
        });

        // --------------------------------------------------
        // 1) Parent → children cascade
        // --------------------------------------------------
        $(document).off('change', '.main-checkbox').on('change', '.main-checkbox', function () {
            var isChecked = $(this).prop('checked');
            $(this).closest('.main-menu-item').find('.sub-checkbox, .child-checkbox').not(':disabled').prop('checked', isChecked);
            updateSelectedCountBadge();
        });

        $(document).off('change', '.sub-checkbox').on('change', '.sub-checkbox', function () {
            var isChecked = $(this).prop('checked');
            $(this).closest('.sub-menu-item').find('.child-checkbox').not(':disabled').prop('checked', isChecked);
            if (isChecked) {
                $(this).closest('.main-menu-item').find('.main-checkbox').prop('checked', true);
            }
            updateSelectedCountBadge();
        });

        $(document).off('change', '.child-checkbox').on('change', '.child-checkbox', function () {
            if ($(this).prop('checked')) {
                $(this).closest('.sub-menu-item').find('.sub-checkbox').prop('checked', true);
                $(this).closest('.main-menu-item').find('.main-checkbox').prop('checked', true);
            }
            updateSelectedCountBadge();
        });

        // --------------------------------------------------
        // 2) Select All / Deselect All
        // --------------------------------------------------
        $(document).off('click', '#selectAllBtn').on('click', '#selectAllBtn', function () {
            $('#assignMenusForm input[name="menu_ids[]"]:not(:disabled)').prop('checked', true);
            updateSelectedCountBadge();
        });

        $(document).off('click', '#deselectAllBtn').on('click', '#deselectAllBtn', function () {
            $('#assignMenusForm input[name="menu_ids[]"]:not(:disabled)').prop('checked', false);
            updateSelectedCountBadge();
        });

        $(document).off('click', '#cancelAssignMenus').on('click', '#cancelAssignMenus', function () {
            $('#assignMenusPanel').addClass('d-none');
            $('#assignMenusPanelBody').empty();
        });

        // --------------------------------------------------
        // 3) Live count
        // --------------------------------------------------
        function updateSelectedCountBadge() {
            syncSoon();
            var count = $('#assignMenusForm input[name="menu_ids[]"]:checked').length;
            $('#selectedCountBadge').text(count);
        }
        updateSelectedCountBadge();

        // --------------------------------------------------
        // 4) AJAX submit
        // --------------------------------------------------
        $(document).off('click', '#saveAssignMenusBtn').on('click', '#saveAssignMenusBtn', function () {
            var formData = $('#assignMenusForm').find(':input').serialize();
            var roleId   = $('input[name="role_id"]').val();
            var btn      = $('#saveAssignMenusBtn');
            var original = btn.html();

            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');

            var url = "{{ route('assign-menus.update-access', ':roleId') }}".replace(':roleId', roleId);

            $.ajax({
                url: url,
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function (response) {
                    $('#assignMenusPanel').addClass('d-none');
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'success',
                            title: {!! json_encode(__('Success')) !!},
                            text: response.message || 'Menu access updated.',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(function () { location.reload(); });
                    } else {
                        alert('Menu access updated.');
                        location.reload();
                    }
                },
                error: function (xhr) {
                    btn.prop('disabled', false).html(original);
                    var msg = 'Something went wrong. Please try again.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    }
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: {!! json_encode(__('Error')) !!}, text: msg });
                    } else {
                        alert(msg);
                    }
                }
            });
        });
    });
</script>
