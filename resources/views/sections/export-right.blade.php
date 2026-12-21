{{-- Export on the right, on every list page. The tables put their Export button into
     #table-actions (the left group) once they have loaded; it moves to the right end of
     that row, just before "Filters" when the row has one. The hand-made Export buttons in
     #table-actions move too. Pages that already show it at the top right (the tab row, the
     HR button row, Clients, Divisions) are left as they are. --}}
<style>
    .export-right { flex: none; margin: 0 0 0 auto !important; }
    .export-right.export-right--next { margin-left: 12px !important; }
    body.epic .export-right.dt-buttons > .btn, body.epic button.export-right { height: 38px; display: inline-flex; align-items: center; margin: 0; }
    body.epic button.export-right { margin-left: auto !important; }
    body.epic button.export-right.export-right--next { margin-left: 12px !important; }
    @media (max-width: 767.98px) {
        .d-grid > .export-right, .d-grid > .export-right.export-right--next { margin: 8px 0 0 auto !important; justify-self: end; }
    }
</style>
<script>
    (function () {
        var WHAT = '.dt-buttons, #export-all, #export-bymember, .export-excel';
        var DONE = '.export-right, .page-tabs__actions, .hr-top-filter-slot, [data-rc-bar], .dv-tab-actions';

        function place() {
            // the HR pages with a tab row lift the button there themselves
            if (document.querySelector('.page-tabs__actions .hr-top-filter')) { return; }

            document.querySelectorAll('#table-actions').forEach(function (group) {
                group.querySelectorAll(WHAT).forEach(function (el) {
                    if (el.closest(DONE) || !el.children.length) { return; }

                    var slot = group.parentNode.querySelector(':scope > .hr-top-filter-slot');
                    if (slot) { el.classList.remove('mr-3', 'mb-2', 'mb-lg-0', 'float-left'); slot.insertBefore(el, slot.querySelector('.hr-top-filter')); return; }

                    var css = getComputedStyle(group.parentNode);
                    var isRow = css.display === 'grid' || (css.display === 'flex' && css.flexDirection === 'row');
                    var row = isRow ? group.parentNode : group;
                    var filters = row.querySelector(':scope > #tk-filter-btn');

                    el.classList.remove('mr-3', 'mr-2', 'mb-2', 'mb-lg-0', 'float-left');
                    el.classList.add('export-right');
                    row.insertBefore(el, filters);
                    // after the page's tabs: beside them, not away from them
                    if (isRow && row.querySelector(':scope > .btn-group:not(.dt-buttons)')) { el.classList.add('export-right--next'); }
                    if (!isRow && getComputedStyle(group).display !== 'flex') { el.style.cssText += ';float: right'; }
                });
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            place();
            if (!window.exportRightBound && window.jQuery) {
                window.exportRightBound = true;
                // also for tables opened later, in a tab of the page
                jQuery(document).on('init.dt', function () { window.placeExportRight(); });
            }
        });
        window.placeExportRight = place;
    })();
</script>
