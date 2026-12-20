{{-- The L days of an Arowana sheet (SettlesLeaveDays): each with the employee's OT and leave balance, one tick a day.
     Nothing ticked = LOP. window.aiSettle() gives the choices to "Confirm and save". --}}
@php
    $hrs = fn ($v) => \App\Services\Payroll\OtBank::fmt((float) $v);
    $people = $preview['settle']['people'];
@endphp
<style>
    .st-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .st-choice { display: inline-flex; align-items: center; gap: 7px; margin: 0; font-size: 13px; white-space: nowrap; cursor: pointer; }
    .st-choice input { width: 16px; height: 16px; margin: 0; accent-color: var(--epic-blue, #cb6b4f); }
    .st-choice.off { color: #98a2b3; cursor: not-allowed; }
    html body .st-type { width: auto; min-width: 92px; height: 32px; padding: 2px 8px; font-size: 13px; display: inline-block; }
    .st-result { display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .st-result.ot, .st-result.leave { background: #ecfdf3; color: #067647; } .st-result.lop { background: #fef3f2; color: #b42318; }
    .st-why { font-size: 11px; color: #98a2b3; max-width: 190px; white-space: normal; }
    html body .st-table td { vertical-align: middle; }
    @media (max-width: 767.98px) {
        .st-table thead { display: none; }
        .st-table tr { display: block; padding: 10px 14px; border-bottom: 1px solid #eaecf0; }
        html body .st-table td { display: flex; justify-content: space-between; gap: 12px; border: 0; padding: 4px 0 !important; text-align: right; }
        .st-table td::before { content: attr(data-label); color: #667085; font-size: 12px; text-align: left; }
        html body .st-type.invisible { display: none; }
        .st-table td:first-child { text-align: left; } .st-table td:first-child::before { display: none; }
    }
</style>
<div class="card bg-white border-0 b-shadow-4 mb-3" id="st-card">
    <div class="card-header bg-white border-bottom p-3 st-tools">
        <div class="mr-auto">
            <h6 class="mb-1 f-14">{{ __('L days to settle: :v1', ['v1' => count($preview['settle']['days'])]) }}</h6>
            <p class="f-12 text-lightest mb-0">{{ __('Tick OT or leave for each day. A day with no tick is saved as LOP (loss of pay).') }}</p>
        </div>
        <button type="button" class="btn btn-secondary rounded f-13" data-st-all="ot">{{ __('Use OT where enough') }}</button>
        <button type="button" class="btn btn-secondary rounded f-13" data-st-all="leave">{{ __('Use leave where enough') }}</button>
        <button type="button" class="btn btn-secondary rounded f-13" data-st-all="">{{ __('Clear') }}</button>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 f-13 st-table">
            <thead><tr><th>@lang('app.employee')</th><th>{{ __('Date') }}</th><th>{{ __('OT balance') }}</th><th>{{ __('Leave balance') }}</th><th>{{ __('Cover with OT') }}</th><th>{{ __('Cover with leave') }}</th><th>{{ __('Saved as') }}</th></tr></thead>
            <tbody>
                @foreach ($preview['settle']['days'] as $key => $d)
                    @php $p = $people[$d['user_id']]; @endphp
                    <tr data-st="{{ $key }}" data-user="{{ $d['user_id'] }}">
                        <td data-label="">{{ $d['name'] }}<span class="f-11 text-lightest d-block">{{ $d['code'] }} · {{ __('Line') }} {{ $d['line'] }}</span></td>
                        <td data-label="{{ __('Date') }}" class="text-nowrap">{{ \Carbon\Carbon::parse($d['date'])->translatedFormat('D d M') }}@if ($d['from'])<span class="f-11 text-red d-block">{{ $d['from'] }} · {{ __('attendance taken off') }}</span>@endif</td>
                        <td data-label="{{ __('OT balance') }}"><span><b class="st-ot-left">{{ $hrs($p['ot']) }}</b> h</span></td>
                        <td data-label="{{ __('Leave balance') }}" class="st-types-left">
                            @foreach ($p['types'] as $id => $t)<span class="text-nowrap mr-2 {{ $t['why'] ? 'text-lightest' : '' }}" @if ($t['why']) title="{{ $t['why'] }}" @endif>{{ $t['code'] }} <b data-left="{{ $id }}">{{ $t['left'] === null ? '∞' : $hrs($t['left']) }}</b></span>@endforeach
                        </td>
                        <td data-label="{{ __('Cover with OT') }}">
                            <div><label class="st-choice"><input type="checkbox" class="st-ot">{{ __('OT (:v1 h)', ['v1' => $hrs($p['hours'])]) }}</label>
                                <div class="st-why st-ot-why"></div></div>
                        </td>
                        <td data-label="{{ __('Cover with leave') }}">
                            <div><label class="st-choice"><input type="checkbox" class="st-leave">{{ __('Leave') }}</label>
                                <select class="form-control st-type ml-2" aria-label="{{ __('Leave type') }}">
                                    @foreach ($p['types'] as $id => $t)<option value="{{ $id }}">{{ $t['code'] }}</option>@endforeach
                                </select>
                                <div class="st-why st-leave-why"></div></div>
                        </td>
                        <td data-label="{{ __('Saved as') }}"><span class="st-result lop">LOP</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
<script>
    $(function () {
        var people = @js($people), t = { ot: @js(__('Not enough OT')), leave: @js(__('No leave left')) };
        var rows = $('#st-card tr[data-st]');
        var num = function (n) { return String(Math.round(n * 100) / 100); };

        // what each day takes: 'ot', a leave type's id or '' (LOP)
        function choice(row) {
            return row.find('.st-ot').prop('checked') ? 'ot' : (row.find('.st-leave').prop('checked') ? String(row.find('.st-type').val()) : '');
        }

        // what the person has left for this day, after their other days
        function left(row, what) {
            var p = people[row.data('user')], total = what === 'ot' ? p.ot : p.types[what].left;
            if (total === null) { return Infinity; }
            rows.each(function () {
                var other = $(this);
                if (other.is(row) || other.data('user') !== row.data('user')) { return; }
                if (choice(other) === String(what)) { total -= what === 'ot' ? p.hours : 1; }
            });
            return total;
        }

        function can(row, what) {
            var p = people[row.data('user')];
            return what === 'ot' ? !p.ot_why && left(row, 'ot') >= p.hours : !p.types[what].why && left(row, what) >= 1;
        }

        function paint() {
            rows.each(function () {
                var row = $(this), p = people[row.data('user')], now = choice(row), ot = can(row, 'ot'), ids = Object.keys(p.types);
                var usable = ids.filter(function (id) { return can(row, id); });

                row.find('.st-ot').prop('disabled', !ot && now !== 'ot').closest('label').toggleClass('off', !ot);
                row.find('.st-ot-why').text(ot ? '' : (p.ot_why || t.ot));
                row.find('.st-leave').prop('disabled', !usable.length).closest('label').toggleClass('off', !usable.length);
                row.find('.st-leave-why').text(usable.length ? '' : t.leave);
                row.find('.st-type').toggleClass('invisible', !row.find('.st-leave').prop('checked')).find('option').each(function () {
                    this.disabled = usable.indexOf(this.value) < 0;
                });
                row.find('.st-ot-left').text(num(Math.max(0, left(row, 'ot'))));
                ids.forEach(function (id) { var n = left(row, id); row.find('[data-left="' + id + '"]').text(n === Infinity ? '∞' : num(Math.max(0, n))); });
                row.find('.st-result').attr('class', 'st-result ' + (now === '' ? 'lop' : (now === 'ot' ? 'ot' : 'leave')))
                    .text(now === '' ? 'LOP' : (now === 'ot' ? 'OT' : p.types[now].code));
            });
        }

        function set(row, what) {
            row.find('.st-ot, .st-leave').prop('checked', false);
            if (what === 'ot' && can(row, 'ot')) { row.find('.st-ot').prop('checked', true); }
            if (what === 'leave') {
                var free = Object.keys(people[row.data('user')].types).filter(function (id) { return can(row, id); });
                if (free.length) { row.find('.st-type').val(free[0]); row.find('.st-leave').prop('checked', true); }
            }
        }

        rows.on('change', '.st-ot', function () { set($(this).closest('tr'), this.checked ? 'ot' : ''); paint(); });
        rows.on('change', '.st-leave', function () { set($(this).closest('tr'), this.checked ? 'leave' : ''); paint(); });
        rows.on('change', '.st-type', paint);
        $('[data-st-all]').on('click', function () {
            var what = $(this).data('st-all');
            // "where enough" leaves the days that are ticked already as they are
            rows.each(function () { if (what === '' || choice($(this)) === '') { set($(this), what); } });
            paint();
        });

        window.aiSettle = function () {
            var out = {};
            $('#st-card tr[data-st]').each(function () { out[$(this).data('st')] = choice($(this)) || 'lop'; });
            return out;
        };
        paint();
    });
</script>
