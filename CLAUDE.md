# HRM Portal

Laravel (Worksuite-based) HR portal.

## Pages and UI

Every new or changed page follows [docs/PAGE_RULES.md](docs/PAGE_RULES.md): the AJAX page
flow (content swap, `data-swap-links`, `PageSwap.open / reload / submit`, side panels,
JSON saves) and the standard page UI (top-right buttons + Filters, auto-applying filters,
side panels for add/edit, phone width). The Recruitment module is the reference.

## Languages (English / Telugu / Hindi)

Every new or changed text on a page (labels, buttons, messages, menus, tabs) is wrapped in
`__('English')` and gets its Telugu and Hindi in the same change, in `resources/lang/te.json`
and `resources/lang/hi.json` (or the group files). Tools are in `testing/i18n-check/`:
`merge_extra.php` adds new translations, and `check_missing.php` must report 0 missing for both
before the work counts as done. PDFs, emails and public pages stay English.
