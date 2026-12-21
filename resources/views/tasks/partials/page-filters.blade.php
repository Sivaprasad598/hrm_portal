{{-- The task pages (Tasks / Task Board / Calendar / Waiting Approval / Roadblocks):
     "Filters" after the tabs. The page's filter card stays closed until it is clicked and
     opens under the button row. A dot shows while a filter is in use (the card's own
     "Clear Filters" button is visible). Include it inside the page's .action-bar, last. --}}
<button type="button" class="btn btn-secondary rounded f-14 tk-filter-btn mt-2 mt-lg-0 mt-md-0 ml-0 ml-lg-3 ml-md-3" id="tk-filter-btn" aria-expanded="false">
    <i class="fa fa-filter mr-1"></i>{{ __('Filters') }}<span class="tk-filter-dot"></span>
</button>

<style>
    #fullscreen > .filter-box, .tk-filter-card:not(.is-open) { display: none !important; }
    body.epic .tk-filter-card { margin: 16px 0 0 !important; }
    body.epic .action-bar .btn-group > .btn, body.epic .tk-filter-btn { height: 38px; display: inline-flex; align-items: center; justify-content: center; }
    body.epic .tk-filter-btn { position: relative; padding: 0 14px !important; border-radius: 8px !important; white-space: nowrap; }
    html body.epic .tk-filter-btn[aria-expanded="true"] { background: color-mix(in srgb, var(--epic-blue, #cb6b4f) 10%, #fff) !important;
        border-color: var(--epic-blue, #cb6b4f) !important; color: var(--epic-blue, #cb6b4f) !important; }
    html body.epic .tk-filter-btn[aria-expanded="true"] i { color: var(--epic-blue, #cb6b4f) !important; }
    .tk-filter-dot { display: none; position: absolute; top: 6px; right: 6px; width: 8px; height: 8px; border-radius: 50%;
        background: var(--epic-blue, #cb6b4f); border: 2px solid #fff; box-sizing: content-box; }
    .tk-filter-btn.has-filter .tk-filter-dot { display: block; }
    /* the Clear Filters slot takes no room while its button is hidden */
    .tk-filter-card .select-box:has(> #reset-filters.d-none) { display: none !important; }
    /* From - To: two fields with air around the "To" */
    .tk-filter-card .input-daterange { flex-wrap: nowrap; align-items: center; gap: 10px; }
    .tk-filter-card .input-daterange .datePickerInput { padding: 0 !important; }
    .tk-filter-card .input-daterange input.form-control { min-width: 120px; }
    /* the page's buttons stay on one line; when they and the tabs do not fit together,
       the tabs move to a line of their own */
    @media (min-width: 768px) {
        .action-bar:has(> .tk-filter-btn) { flex-wrap: wrap; row-gap: 12px; align-items: center; }
        .action-bar:has(> .tk-filter-btn) > #table-actions { display: flex; flex-wrap: wrap; row-gap: 10px; flex: 1 0 auto; max-width: 100%; margin-bottom: 0 !important; }
        .action-bar:has(> .tk-filter-btn) > #table-actions > * { margin-bottom: 0 !important; }
        .action-bar:has(> .tk-filter-btn) > .btn-group:not(.dt-buttons) { margin-left: auto !important; }
    }
    @media (max-width: 767.98px) {
        .action-bar .btn-group { max-width: 100%; overflow-x: auto; scrollbar-width: none; }
        .action-bar .btn-group::-webkit-scrollbar { display: none; }
        .tk-filter-card .task-search, .tk-filter-card .ml-auto:has(> .more-filters) { margin-top: 12px; }
        .action-bar .btn-group > .btn { flex: none; white-space: nowrap; }
    }
</style>

<script>
    (function () {
        var btn = document.getElementById('tk-filter-btn');
        var bar = btn.closest('.action-bar');
        var card = document.querySelector('#fullscreen > .filter-box');
        if (!card || !bar) { btn.remove(); return; }

        card.classList.add('tk-filter-card');
        bar.parentNode.insertBefore(card, bar.nextSibling);

        // the side panel inside the card, so there are not two buttons called "Filters"
        card.querySelectorAll('.more-filters > a').forEach(function (a) {
            var icon = a.querySelector('i');
            a.textContent = @js(__('More filters'));
            if (icon) { a.insertBefore(icon, a.firstChild); }
        });

        var sized = false;
        function show(open) {
            card.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open && !sized && window.jQuery && jQuery.fn.selectpicker) {
                sized = true;   // drawn while hidden: size the drop-downs once
                jQuery(card).find('.select-picker').selectpicker('refresh');
            }
            if (window.fitTaskBoard) { window.fitTaskBoard(); }
        }
        btn.addEventListener('click', function () { show(!card.classList.contains('is-open')); });

        // Enter in the search box: the list is already filtered while typing, no page reload
        card.addEventListener('submit', function (e) { e.preventDefault(); });

        var clear = card.querySelector('#reset-filters');
        if (clear) {
            var dot = function () { btn.classList.toggle('has-filter', !clear.classList.contains('d-none')); };
            new MutationObserver(dot).observe(clear, { attributes: true, attributeFilter: ['class'] });
            dot();
        }

        // a filter that answers with a new page (Roadblocks): the card stays open after the change
        if (window.tkFiltersKeepOpen) { window.tkFiltersKeepOpen = false; document.addEventListener('DOMContentLoaded', function () { show(true); }); show(true); }
    })();
</script>
