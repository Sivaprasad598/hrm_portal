{{-- Ask for another shift (side panel, MyShiftsController::create). One calendar for all three kinds: picked days, first and last day, or the first day of a permanent change. --}}
@php
    use App\Services\Attendance\ShiftView;
    $other = $shifts->firstWhere('id', '!=', $usualId);
    $kinds = ['days' => ['bi bi-calendar2-check', 'Selected days', 'One or more single days'], 'period' => ['bi bi-calendar2-range', 'A period', 'From one day to another'],
        'permanent' => ['bi bi-arrow-repeat', 'Permanent, from a date', 'Until it is changed again']];
@endphp
<style>
    .sr-cards { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
    .sr-cards label { margin: 0; cursor: pointer; position: relative; } .sr-cards input { position: absolute; opacity: 0; }
    .sr-cards .sr-card { display: flex; align-items: center; gap: 12px; height: 100%; padding: 12px 14px; border: 1px solid #d0d5dd; border-radius: 10px; background: #fff; transition: border-color .15s, background .15s; }
    .sr-cards label:hover .sr-card { border-color: #98a2b3; }
    .sr-cards .sr-card > i { width: 36px; height: 36px; flex: none; display: flex; align-items: center; justify-content: center; border-radius: 9px; background: #f2f4f7; color: #475467; font-size: 17px; }
    .sr-cards .sr-card b { display: block; font-size: 14px; font-weight: 600; color: #1d2939; } .sr-cards .sr-card small { font-size: 12.5px; color: #667085; }
    .sr-cards input:checked + .sr-card { border-color: var(--epic-blue, #cb6b4f); background: #fff7f4; box-shadow: inset 0 0 0 1px var(--epic-blue, #cb6b4f); }
    .sr-cards input:checked + .sr-card > i { background: var(--epic-blue, #cb6b4f); color: #fff; }
    .sr-cards input:focus-visible + .sr-card { outline: 2px solid #1d82f5; outline-offset: 2px; }
    .sr-cards .sr-bar { width: 6px; align-self: stretch; border-radius: 4px; background: var(--c); flex: none; }
    .sr-cal { position: relative; display: grid; grid-template-columns: 1fr 1fr; gap: 28px; border: 1px solid #e4e7ec; border-radius: 12px; padding: 14px 18px 16px; }
    .sr-cal h6 { margin: 0 0 10px; height: 34px; line-height: 34px; text-align: center; font-size: 15px; font-weight: 600; color: #1d2939; }
    .sr-cal .sr-go { position: absolute; top: 14px; width: 34px; height: 34px; border: 1px solid #e4e7ec; border-radius: 8px; background: #fff; color: #475467; }
    .sr-go:hover:not(:disabled) { background: #f2f4f7; } .sr-go:disabled { opacity: .35; } .sr-go[data-go="-1"] { left: 18px; } .sr-go[data-go="1"] { right: 18px; }
    .sr-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; text-align: center; }
    .sr-grid div { font-size: 12px; font-weight: 600; color: #98a2b3; padding-bottom: 4px; }
    .sr-grid button { border: 0; border-radius: 8px; background: #f9fafb; height: 40px; padding: 0; font-size: 14px; color: #344054; }
    .sr-grid button:hover:not(:disabled) { background: #ffe9e1; } .sr-grid button:disabled { background: none; color: #d0d5dd; }
    .sr-grid button.off { background: none; color: #98a2b3; } .sr-grid button.today { box-shadow: inset 0 0 0 1.5px #1d82f5; }
    .sr-grid button.mid { background: #fde5dc; color: #93370d; } .sr-grid button.on { background: var(--epic-blue, #cb6b4f) !important; color: #fff; font-weight: 600; }
    .sr-sum { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; min-height: 30px; margin-top: 10px; font-size: 13.5px; color: #475467; }
    .sr-sum button { border: 0; border-radius: 14px; padding: 4px 10px; background: #fff1ec; color: #93370d; font-size: 12.5px; } .sr-sum button.sr-clear { background: none; text-decoration: underline; color: #667085; }
    @media (max-width: 767.98px) { .sr-cal { grid-template-columns: 1fr; padding: 12px; } .sr-month + .sr-month { display: none; } .sr-go[data-go="-1"] { left: 12px; } .sr-go[data-go="1"] { right: 12px; } .sr-cards { gap: 8px; } }
</style>
<div class="row">
    <div class="col-sm-12">
        <x-form id="shift-request-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Request shift change') }}</h4>
                <div class="p-20">
                    <div class="sr-cards form-group" role="radiogroup">
                        @foreach ($kinds as $key => [$icon, $label, $help])
                            <label><input type="radio" name="kind" value="{{ $key }}" @checked($loop->first)><span class="sr-card"><i class="{{ $icon }}"></i><span><b>{{ __t($label) }}</b><small>{{ __t($help) }}</small></span></span></label>
                        @endforeach
                    </div>

                    <div class="form-group">
                        <label data-label><span data-for="days">{{ __('Pick the days') }}</span><span data-for="period">{{ __('Pick the first and the last day') }}</span><span data-for="permanent">{{ __('Pick the day it starts') }}</span><sup>*</sup></label>
                        <div class="sr-cal">
                            <button type="button" class="sr-go" data-go="-1" aria-label="{{ __('Previous month') }}"><i class="fa fa-chevron-left"></i></button>
                            <button type="button" class="sr-go" data-go="1" aria-label="{{ __('Next month') }}"><i class="fa fa-chevron-right"></i></button>
                            <div class="sr-month"><h6></h6><div class="sr-grid"></div></div>
                            <div class="sr-month"><h6></h6><div class="sr-grid"></div></div>
                        </div>
                        <div class="sr-sum" aria-live="polite"></div>
                        <input type="hidden" name="dates"><input type="hidden" name="date_from"><input type="hidden" name="date_to">
                    </div>

                    <div class="form-group"><label data-label>{{ __('Shift asked for') }}<sup>*</sup></label>
                        <div class="sr-cards" role="radiogroup">
                            @foreach ($shifts as $s)
                                <label><input type="radio" name="employee_shift_id" value="{{ $s->id }}" @checked($other && $s->id === $other->id)><span class="sr-card"><span class="sr-bar" style="--c: {{ $s->color ?: '#98a2b3' }}"></span>
                                    <span><b>{{ $s->shift_name }}</b><small>{{ ShiftView::hours($s) }}{{ (int) $s->id === $usualId ? ' · ' . __('your usual shift') : '' }}</small></span></span></label>
                            @endforeach
                        </div></div>

                    <div class="form-group"><label data-label for="sr-reason">{{ __('Reason') }}</label>
                        <textarea class="form-control f-14" id="sr-reason" name="reason" rows="3" maxlength="500"></textarea></div>

                    <div class="rc-form-intro mb-0">
                        <span data-for="days period">{{ __('Only these days change. After them your usual shift goes on.') }}</span>
                        <span data-for="permanent">{{ __('The new shift goes on from that date until it is changed again.') }}</span>
                        {{ __('Nothing changes before it is approved.') }}
                    </div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="shift-request-save" class="mr-3" icon="check">{{ __('Send request') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="shift-request-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var form = $('#shift-request-form'), today = @json($today), off = @json($offWeekdays), lang = @json(app()->getLocale() . '-IN');
        var start = @json($date), days = start ? [start] : [], from = start || '', to = '';   // a day tapped on My Shifts comes picked
        var at = new Date((start || today).slice(0, 7) + '-01T00:00:00');
        var text = { days: @json(__('Days picked')), none: @json(__('Nothing picked yet.')), clear: @json(__('Clear')), last: @json(__('Now pick the last day.')), on: @json(__('from then on')) };
        var key = function (d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); };
        var date = function (k) { return new Date(k + 'T00:00:00'); };
        var say = function (k) { return date(k).toLocaleDateString(lang, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }); };
        var kind = function () { return form.find('[name=kind]:checked').val(); };

        function look(k) {
            if (kind() === 'days') { return days.indexOf(k) !== -1 ? 'on' : ''; }
            if (k === from || (kind() === 'period' && k === to)) { return 'on'; }
            return from && k > from && (kind() === 'permanent' || (to && k < to)) ? 'mid' : '';
        }

        function draw() {
            var k = kind();
            form.find('.sr-month').each(function (i) {
                var m = new Date(at.getFullYear(), at.getMonth() + i, 1), html = '', d, w;
                $(this).find('h6').text(m.toLocaleDateString(lang, { month: 'long', year: 'numeric' }));
                for (w = 0; w < 7; w++) { html += '<div>' + new Date(2026, 0, 5 + w).toLocaleDateString(lang, { weekday: 'short' }) + '</div>'; }
                for (w = (m.getDay() + 6) % 7; w > 0; w--) { html += '<span></span>'; }
                for (d = new Date(m); d.getMonth() === m.getMonth(); d.setDate(d.getDate() + 1)) {
                    var day = key(d), mark = look(day);
                    html += '<button type="button" data-day="' + day + '" aria-label="' + say(day) + '" aria-pressed="' + (mark === 'on') + '" class="' + mark + (off.indexOf(d.getDay()) !== -1 ? ' off' : '') + (day === today ? ' today' : '') + '"'
                        + (day < today ? ' disabled' : '') + '>' + d.getDate() + '</button>';
                }
                $(this).find('.sr-grid').html(html);
            });
            form.find('[data-go="-1"]').prop('disabled', key(at).slice(0, 7) <= today.slice(0, 7));

            var sum = '';
            if (k === 'days' && days.length) {
                sum = '<b>' + text.days + ': ' + days.length + '</b>' + days.slice().sort().map(function (x) { return '<button type="button" data-day="' + x + '">' + say(x) + ' &times;</button>'; }).join('');
            } else if (k !== 'days' && from) {
                sum = '<b>' + say(from) + (k === 'permanent' ? ' → ' + text.on : (to ? ' – ' + say(to) : '')) + '</b>' + (k === 'period' && !to ? '<span>' + text.last + '</span>' : '');
                if (k === 'period' && to) { sum += '<span>(' + (Math.round((date(to) - date(from)) / 864e5) + 1) + ' ' + @json(__('days')) + ')</span>'; }
            }
            form.find('.sr-sum').html(sum ? sum + '<button type="button" class="sr-clear">' + text.clear + '</button>' : text.none);
            form.find('[name=dates]').val(days.join(','));
            form.find('[name=date_from]').val(from);
            form.find('[name=date_to]').val(to);
            form.find('[data-for]').each(function () { $(this).toggle($(this).data('for').split(' ').indexOf(k) !== -1); });
        }

        form.on('click', '[data-go]', function () { at.setMonth(at.getMonth() + Number($(this).data('go'))); draw(); });
        form.on('click', '[data-day]', function () {
            var d = $(this).data('day'), i = days.indexOf(d);
            if (kind() === 'days') { i === -1 ? days.push(d) : days.splice(i, 1); }
            else if (kind() === 'permanent') { from = d; to = ''; }
            else if (!from || to || d < from) { from = d; to = ''; }
            else { to = d; }
            draw();
        });
        form.on('click', '.sr-clear', function () { if (kind() === 'days') { days = []; } else { from = to = ''; } draw(); });
        form.on('change', '[name=kind]', draw);
        $('#shift-request-save').on('click', function () { recruitSubmit('shift-request-form', @json(route('my-shifts.store')), 'shift-request-save'); });
        $('#shift-request-cancel').on('click', function () { recruitClose(@json(route('attendances.by_member', ['user_id' => user()->id]))); });
        draw();
    });
</script>
