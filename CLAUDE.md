# HRM Portal

Laravel (Worksuite-based) HR portal.

## Pages and UI

Every new or changed page follows [docs/PAGE_RULES.md](docs/PAGE_RULES.md): the AJAX page
flow (content swap, `data-swap-links`, `PageSwap.open / reload / submit`, side panels,
JSON saves) and the standard page UI (top-right buttons + Filters, auto-applying filters,
side panels for add/edit, phone width). The Recruitment module is the reference.

## User activity (every page, action and filter)

Every new page, action, filter and module is recorded in HR -> User Activity, following
[docs/PAGE_RULES.md](docs/PAGE_RULES.md) section 6: named routes in the `web` / mobile `api` group,
a `sidebar_menus` entry (a new app-module also in `UserActivityController::MODULES`), saves as
POST/PUT/PATCH and deletes as DELETE (never GET), downloads as files, filters as GET parameters,
buttons and links with text or a `title`. Before the work counts as done, check User Activity
shows it under the right module.

## Languages (English / Telugu / Hindi)

Every new or changed text on a page (labels, buttons, messages, menus, tabs) is wrapped in
`__('English')` and gets its Telugu and Hindi in the same change, in `resources/lang/te.json`
and `resources/lang/hi.json` (or the group files). Tools are in `testing/i18n-check/`:
`merge_extra.php` adds new translations, and `check_missing.php` must report 0 missing for both
before the work counts as done. PDFs, emails and public pages stay English.
