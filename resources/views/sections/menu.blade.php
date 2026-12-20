@php
    // The sidebar is data now: sidebar_menus for the entries, role_menus for
    // who may see them, and the user's own permissions on top of that.
    //
    // Until the tree is seeded, fall back to the hand-written sidebar that was
    // here before — kept verbatim as sections/menu-legacy. That way there is
    // never a moment where somebody is looking at an empty sidebar, and
    // emptying the table is a safe way back.
    $databaseMenus = \App\Models\SidebarMenu::forCompany(company()?->id)
        ->where('is_active', 1)
        ->exists()
            ? user()->visibleMenus()
            : null;
@endphp

{{-- Every role's sidebar is Settings > Assign Menus, with the person's permissions on top.
     (My Space and My Team are menu entries too; employees had a fixed list that ignored it.) --}}
{{-- the "Soon" tag on a module marked Coming soon (Settings -> Menu Access -> Modules) --}}
<style>
    .cs-soon { position: relative; overflow: hidden; display: inline-flex; align-items: center; gap: 4px; margin-left: 8px; vertical-align: middle;
        padding: 2px 8px 2px 6px; border-radius: 999px; font-size: 9.5px; font-weight: 700; letter-spacing: .06em; line-height: 1.5;
        text-transform: uppercase; color: #fff !important;
        background: linear-gradient(135deg, var(--epic-blue, #cb6b4f), color-mix(in srgb, var(--epic-blue, #cb6b4f) 55%, #f79009));
        box-shadow: 0 2px 6px color-mix(in srgb, var(--epic-blue, #cb6b4f) 35%, transparent); }
    .cs-soon i { font-size: 8.5px; color: #fff !important; transform: rotate(-12deg); }
    .cs-soon::after { content: ''; position: absolute; top: 0; left: -60%; width: 40%; height: 100%; transform: skewX(-20deg);
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .55), transparent); animation: cs-soon-shine 3.2s ease-in-out infinite; }
    @keyframes cs-soon-shine { 0%, 60% { left: -60%; } 100% { left: 130%; } }
    @media (prefers-reduced-motion: reduce) { .cs-soon::after { animation: none; display: none; } }
    /* under a menu: the rocket only (its tooltip says Coming soon), so it fits after a long name */
    .accordionItemContent .cs-soon { margin-left: 6px; padding: 0; width: 18px; height: 18px; border-radius: 50%; justify-content: center; gap: 0; font-size: 0; letter-spacing: 0; flex-shrink: 0; }
    .accordionItemContent .cs-soon i, .accordionItemContent .cs-soon svg { font-size: 9px; color: #fff; }
    .sidebar-mini .cs-soon, .sidebar-collapsed .cs-soon { display: none; }
    /* ---------- sidebar look: sections, rows, icon tiles, sub-links ----------
       Everything is scoped to #sideMenuScroll so it beats the theme's !important rules. */
    #sideMenuScroll { --sb: #667085; }
    #sideMenuScroll > ul { padding: 6px 0 14px !important; }
    #sideMenuScroll > ul > li { --sb: #667085; clear: both; }
    #sideMenuScroll > ul > li.sb-section-main, #sideMenuScroll > ul > .sb-section-main ~ li { --sb: #cb6b4f; }
    #sideMenuScroll > ul > li.sb-section-hrm, #sideMenuScroll > ul > .sb-section-hrm ~ li { --sb: #3d78e3; }
    #sideMenuScroll > ul > li.sb-section-crm, #sideMenuScroll > ul > .sb-section-crm ~ li { --sb: #12a26a; }
    #sideMenuScroll > ul > li.sb-section-projects, #sideMenuScroll > ul > .sb-section-projects ~ li { --sb: #e07b0a; }
    #sideMenuScroll > ul > li.sb-section-finance, #sideMenuScroll > ul > .sb-section-finance ~ li { --sb: #7a5af8; }
    #sideMenuScroll > ul > li.sb-section-workspace, #sideMenuScroll > ul > .sb-section-workspace ~ li { --sb: #0b8ec9; }
    #sideMenuScroll > ul > li.sb-section-admin, #sideMenuScroll > ul > .sb-section-admin ~ li { --sb: #475467; }

    /* section label: small caps text in the section colour, a hairline above it */
    #sideMenuScroll .sb-section { clear: both; width: 100%; list-style: none; pointer-events: none; display: block;
        margin: 10px 10px 2px; padding: 12px 8px 6px; border-top: 1px solid #eef0f3; }
    #sideMenuScroll .sb-section:first-child { margin-top: 0; padding-top: 6px; border-top: 0; }
    #sideMenuScroll .sb-section::before, #sideMenuScroll .sb-section::after { content: none !important; display: none !important; }
    #sideMenuScroll .sb-section span { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        font-size: 10.5px; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; line-height: 1.4;
        color: color-mix(in srgb, var(--sb) 80%, #101828); }
    #sideMenuScroll .sb-section span i { display: none; }

    /* top-level rows */
    #sideMenuScroll li.accordionItem { position: relative; }
    #sideMenuScroll li.accordionItem > a.nav-item { position: relative; display: flex !important; align-items: center; box-sizing: border-box;
        width: auto !important; min-height: 38px; margin: 1px 8px !important; padding: 4px 22px 4px 5px !important;
        border: 0 !important; border-radius: 9px !important; box-shadow: none !important; background: transparent !important;
        font-size: 14px !important; font-weight: 500 !important; letter-spacing: 0 !important; color: #344054 !important;
        transition: background .15s ease, color .15s ease !important; }
    #sideMenuScroll li.accordionItem > a.nav-item > span { padding-left: 9px !important; flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #sideMenuScroll li.accordionItem > a.nav-item > .side-icon { flex: 0 0 28px; width: 28px; height: 28px; display: inline-flex !important; align-items: center; justify-content: center;
        margin: 0 !important; border-radius: 8px; font-size: 14px !important; line-height: 1;
        color: var(--sb) !important; background: color-mix(in srgb, var(--sb) 10%, #fff) !important; transition: background .15s ease, color .15s ease; }
    #sideMenuScroll li.accordionItem > a.nav-item > .side-icon::before { color: inherit !important; }
    #sideMenuScroll li.accordionItem > a.nav-item > .side-icon svg { fill: currentColor !important; width: 14px; height: 14px; }
    #sideMenuScroll li.accordionItem > a.nav-item:hover,
    #sideMenuScroll li.accordionItem > a.nav-item:focus { background: #f4f5f7 !important; color: #101828 !important; }
    #sideMenuScroll li.accordionItem > a.nav-item:hover > .side-icon { background: color-mix(in srgb, var(--sb) 16%, #fff) !important; }

    /* chevron (theme ::after) - smaller and quieter */
    #sideMenuScroll li.accordionItem > a.accordionItemHeading::after { right: 8px !important; font-size: 9px !important; color: #98a2b3 !important;
        top: 50% !important; transform: translateY(-50%); transition: transform .2s ease; }
    #sideMenuScroll li.accordionItem.openIt > a.accordionItemHeading::after { color: var(--sb) !important; }

    /* the open group, and a top-level page that is the current one */
    #sideMenuScroll li.accordionItem.openIt > a.nav-item,
    #sideMenuScroll li.accordionItem > a.nav-item.active { color: #101828 !important; font-weight: 600 !important; }
    #sideMenuScroll li.accordionItem > a.nav-item.active:not(.accordionItemHeading) { background: color-mix(in srgb, var(--sb) 9%, #fff) !important; }
    #sideMenuScroll li.accordionItem.openIt > a.nav-item > .side-icon,
    #sideMenuScroll li.accordionItem > a.nav-item.active > .side-icon { background: var(--sb) !important; color: #fff !important;
        box-shadow: 0 2px 6px color-mix(in srgb, var(--sb) 35%, transparent); }

    /* sub-links: a hairline under the icon, rounded rows, no dash, no right bar */
    #sideMenuScroll li.accordionItem > .accordionItemContent { position: relative; margin: 2px 8px 6px 27px !important; padding: 0 0 0 10px !important; border-left: 1px solid #e4e7ec; }
    #sideMenuScroll .accordionItemContent a { position: relative; display: flex !important; align-items: center; box-sizing: border-box; width: auto !important;
        margin: 1px 0 !important; padding: 6px 10px !important; min-height: 32px;
        border: 0 !important; border-radius: 7px !important; box-shadow: none !important; background: transparent !important;
        font-size: 13.5px !important; font-weight: 500 !important; letter-spacing: 0 !important; color: #475467 !important; }
    #sideMenuScroll .accordionItemContent a::before { content: none !important; display: none !important; }
    #sideMenuScroll .accordionItemContent a:hover { background: #f4f5f7 !important; color: #101828 !important; }
    #sideMenuScroll .accordionItemContent a.active { background: color-mix(in srgb, var(--sb) 10%, #fff) !important;
        color: color-mix(in srgb, var(--sb) 85%, #101828) !important; font-weight: 600 !important; }
    #sideMenuScroll .accordionItemContent a.active::after { content: ""; position: absolute; left: -11px; top: 7px; bottom: 7px; width: 2px; border-radius: 2px; background: var(--sb); }

    /* collapsed sidebar: no labels, icons centred */
    .sidebar-mini #sideMenuScroll .sb-section, .sidebar-collapsed #sideMenuScroll .sb-section { margin: 6px 8px; padding: 0; height: 1px; background: #eef0f3; border: 0; }
    .sidebar-mini #sideMenuScroll .sb-section span, .sidebar-collapsed #sideMenuScroll .sb-section span { display: none; }
</style>

@if ($databaseMenus === null)
    @include('sections.menu-legacy')
@else
    <ul class="list-unstyled p-0 m-0">

        {{-- ==================== DATABASE MENUS ==================== --}}
        {{-- in sections under a heading (App\Services\Access\MenuSections); one section alone gets no heading --}}
        @php $menuSections = \App\Services\Access\MenuSections::group($databaseMenus); @endphp
        @forelse ($menuSections as $section)
            @if (count($menuSections) > 1)
                <li class="sb-section sb-section-{{ $section['key'] }}" aria-hidden="true"><span><i class="bi {{ \App\Services\Access\MenuSections::ICONS[$section['key']] ?? 'bi-dot' }}"></i>{{ function_exists('__t') ? __t($section['title']) : $section['title'] }}</span></li>
            @endif
            @foreach ($section['menus'] as $databaseMenu)
                @include('sections.database-menu-item', ['menu' => $databaseMenu, 'level' => 0])
            @endforeach

        @empty
            {{-- Granted nothing, or permitted nothing. Everyone can still reach
                 their own dashboard, so the sidebar is never truly empty. --}}
            <li class="accordionItem closeIt">
                <a class="nav-item text-lightest f-15 sidebar-text-color" href="{{ route('dashboard') }}" title="@lang('app.menu.dashboard')">
                    <i class="side-icon fa fa-home"></i>
                    <span class="pl-3">@lang('app.menu.dashboard')</span>
                </a>
            </li>
        @endforelse

        {{-- ==================== CUSTOM LINKS ==================== --}}
        @php $role = user()->role->last(); @endphp

        @foreach ($customLink as $item)
            @if ($role && (in_array($role->role_id, (array) json_decode($item->can_be_viewed_by)) || in_array('admin', user_roles())) && $item->status == 'active')
                <li class="accordionItem closeIt">
                    <a class="nav-item text-lightest f-15 sidebar-text-color" href="{{ $item->url }}" target="_blank" title="{{ $item->link_title }}">
                        <i class="side-icon fa fa-link"></i>
                        <span class="pl-3">{{ $item->link_title }}</span>
                    </a>
                </li>
            @endif
        @endforeach

        {{-- ==================== AROWANA PLUGINS ==================== --}}
        @foreach ($arowanaPlugins as $item)
            @includeIf(strtolower($item) . '::sections.sidebar')
        @endforeach
    </ul>
@endif
