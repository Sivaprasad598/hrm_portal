{{-- Schedule -> Gantt: Epics, Work items (and Tasks) on a timeline, coloured by their step, filled by progress, the baseline
     as a thin grey bar under each, with today, the deadline, the last grace day and the forecast finish. Read only:
     dates are changed on the work itself (click a name). --}}
@php
    $undated = collect($gantt)->filter(fn ($r) => !$r['start']);
    $lines = array_values(array_filter([
        ['date' => now()->toDateString(), 'label' => 'Today', 'color' => '#cb6b4f', 'dash' => false],
        $f['deadline'] ? ['date' => $f['deadline']->toDateString(), 'label' => 'Deadline', 'color' => '#344054', 'dash' => false] : null,
        $f['grace'] && $f['final'] ? ['date' => $f['final']->toDateString(), 'label' => 'Last grace day', 'color' => '#f79009', 'dash' => true] : null,
        $f['finish'] ? ['date' => $f['finish']->toDateString(), 'label' => 'Forecast', 'color' => '#7a5af8', 'dash' => true] : null,
    ]));
@endphp
@if (collect($gantt)->whereNotNull('start')->isEmpty())
    <div class="pd-card"><div class="ws-empty"><div><i class="fa fa-bars"></i></div>
        {{ $t['tasks']->isEmpty() ? __('No work yet. Add Epics and Work items on the Tracker tab.') : __('No work has dates yet. Give the Work items a start and due date on the Tracker tab and they appear here.') }}</div></div>
@else
    <div class="ws-gbar">
        <div class="d-flex flex-wrap align-items-center" style="gap: 10px">
            <div class="ws-seg" id="ws-zoom">
                <button type="button" data-z="day">{{ __('Days') }}</button><button type="button" data-z="week" class="active">{{ __('Weeks') }}</button><button type="button" data-z="month">{{ __('Months') }}</button>
            </div>
            <label class="mb-0 f-13 d-flex align-items-center" style="gap: 6px"><input type="checkbox" id="ws-show-tasks"> {{ __('Show tasks') }}</label>
        </div>
        @if ($baselines->isNotEmpty())
            <div class="d-flex align-items-center f-13" style="gap: 8px">
                <span class="text-dark-grey">{{ __('Baseline') }}</span>
                <select class="form-control form-control-sm" id="ws-baseline" style="width: auto; min-width: 200px">
                    @foreach ($baselines as $b)
                        <option value="{{ $tabUrl('gantt', ['baseline' => $b->id]) }}" @selected($baseline && $baseline->id === $b->id)>{{ $b->name }} · {{ \Carbon\Carbon::parse($b->created_at)->format($fmt) }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>

    <div class="ws-gantt" id="ws-gantt">
        <div class="ws-gnames"><div class="ws-ghead">{{ __('Work') }}</div><div id="ws-gnames"></div></div>
        <div class="ws-gtime" id="ws-gtime"><div class="ws-ghead" id="ws-ghead"></div><div class="ws-gbody" id="ws-gbody"></div></div>
    </div>
    <div class="ws-gkey">
        <span><i style="background: #3d78e3; opacity: .3"></i>{{ __('planned, filled as done (colour = step)') }}</span>
        @if ($baseline)<span><i style="background: #98a2b3; height: 4px"></i>{{ __('baseline "') }}{{ \Illuminate\Support\Str::limit($baseline->name, 30) }}"</span>@endif
        @foreach ($lines as $l)<span><i style="background: {{ $l['color'] }}; width: 3px; height: 12px"></i>{{ $l['label'] }}</span>@endforeach
        <span><i style="background: #fff; box-shadow: inset 0 0 0 2px #f04438"></i>{{ __('overdue') }}</span>
    </div>
    @if ($undated->isNotEmpty())
        <div class="f-12 text-dark-grey mt-2"><i class="fa fa-info-circle mr-1"></i>{{ $undated->count() }} without dates (not drawn):
            {{ $undated->take(8)->pluck('name')->map(fn ($n) => \Illuminate\Support\Str::limit($n, 30))->implode(', ') }}{{ $undated->count() > 8 ? ' …' : '' }}</div>
    @endif
    <div class="ws-tip" id="ws-tip"></div>

    <script>
        $(function () {
            var rows = @json(collect($gantt)->values()), lines = @json($lines), projectStart = @json($project->start_date?->toDateString());
            var taskUrl = @json(route('tasks.show', ':id'));
            var icons = { epic: 'fa-layer-group', item: 'fa-clipboard-list', task: 'fa-check-square' };
            var PX = { day: 30, week: 14, month: 4 };
            var zoom = 'week', showTasks = false;
            try { zoom = localStorage.getItem('ws-gantt-zoom') || 'week'; showTasks = localStorage.getItem('ws-gantt-tasks') === '1'; } catch (e) {}
            var DAY = 86400000;
            var toD = function (s) { var p = s.split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); };
            var fmt = function (ms, o) { return new Date(ms).toLocaleDateString('en-GB', $.extend({ timeZone: 'UTC' }, o)); };
            var esc = function (s) { return $('<div>').text(s == null ? '' : s).html(); };
            var tip = document.getElementById('ws-tip');

            function draw() {
                var shown = rows.filter(function (r) { return showTasks || r.level !== 'task'; });
                var dated = shown.filter(function (r) { return r.start; });
                var all = [];
                dated.forEach(function (r) { all.push(r.start, r.end); if (r.bstart) { all.push(r.bstart, r.bend || r.bstart); } });
                lines.forEach(function (l) { all.push(l.date); });
                if (projectStart) { all.push(projectStart); }
                var min = Math.min.apply(null, all.map(toD)), max = Math.max.apply(null, all.map(toD));
                var start = new Date(min - 3 * DAY), end = new Date(max + 10 * DAY);
                if (zoom === 'week') { start = new Date(start.getTime() - ((start.getUTCDay() + 6) % 7) * DAY); }
                if (zoom === 'month') { start = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth(), 1)); end = new Date(Date.UTC(end.getUTCFullYear(), end.getUTCMonth() + 1, 1)); }
                var s0 = start.getTime(), days = Math.round((end.getTime() - s0) / DAY), px = PX[zoom], width = days * px;
                var x = function (d) { return Math.round((toD(d) - s0) / DAY * px); };

                // the scale: months on top; days, weeks or months below
                var head = '', cells = '';
                for (var i = 0; i < days; i++) {
                    var t = s0 + i * DAY, dt = new Date(t), dom = dt.getUTCDate(), dow = dt.getUTCDay();
                    if (dom === 1 || (i === 0 && (32 - dom) * px > 130)) {   // the first month only when there is room before the next
                        head += '<span class="ws-gscale top" style="left:' + (i * px + 4) + 'px">' + fmt(t, zoom === 'month' ? { month: 'short', year: 'numeric' } : { month: 'long', year: 'numeric' }) + '</span>';
                    }
                    if (zoom === 'day') {
                        head += '<span class="ws-gscale bot" style="left:' + (i * px + 9) + 'px">' + dom + '</span>';
                        cells += '<span class="ws-gcell' + (dow === 0 || dow === 6 ? ' is-off' : '') + '" style="left:' + (i * px) + 'px;width:' + px + 'px"></span>';
                    } else if (zoom === 'week' && dow === 1) {
                        head += '<span class="ws-gscale bot" style="left:' + (i * px + 3) + 'px">' + dom + '</span>';
                        cells += '<span class="ws-gcell" style="left:' + (i * px) + 'px"></span>';
                    } else if (zoom === 'month' && dom === 1) {
                        cells += '<span class="ws-gcell" style="left:' + (i * px) + 'px"></span>';
                    }
                }

                var names = '', lanes = '';
                shown.forEach(function (r, k) {
                    names += '<div class="ws-gname ' + (r.level === 'epic' ? 'is-epic' : '') + '" style="padding-left:' + (12 + r.depth * 16) + 'px">'
                        + '<i class="fa ' + (icons[r.level] || icons.task) + '" style="color:' + (r.level === 'epic' ? '#7a5af8' : r.level === 'item' ? '#0ba5ec' : '#667085') + '"></i>'
                        + '<a href="' + taskUrl.replace(':id', r.id) + '" class="openRightModal" title="' + esc(r.name) + '">' + esc(r.name) + '</a>'
                        + (r.late ? '<em>late</em>' : (r['new'] ? '<em style="color:#7a5af8">new</em>' : '')) + '</div>';
                    var lane = '<div class="ws-glane">';
                    if (r.bstart) {
                        var bs = x(r.bstart), be = x(r.bend || r.bstart) + px;
                        lane += '<span class="ws-gbase" style="left:' + bs + 'px;width:' + Math.max(3, be - bs) + 'px"></span>';
                    }
                    if (r.start) {
                        var a = x(r.start), b = x(r.end) + px, w = Math.max(px, b - a), epic = r.level === 'epic' ? ' is-epic' : '';
                        lane += '<span class="ws-gb' + epic + (r.late ? ' is-late' : '') + '" style="--bc:' + r.color + ';left:' + a + 'px;width:' + w + 'px"></span>'
                            + (r.pct > 0 ? '<span class="ws-gb-fill' + epic + '" style="--bc:' + r.color + ';left:' + a + 'px;width:' + Math.round(w * r.pct / 100) + 'px;' + (r.pct >= 100 ? 'border-radius:5px' : '') + '"></span>' : '')
                            + '<span class="ws-gb-hit" data-k="' + k + '" style="left:' + a + 'px;width:' + w + 'px"></span>';
                    }
                    lanes += lane + '</div>';
                });
                // labels of lines close together stack downwards instead of running into each other
                var placed = [];
                var marks = lines.slice().sort(function (a, b) { return toD(a.date) - toD(b.date); }).map(function (l) {
                    var lx = x(l.date), level = 0;
                    while (placed.some(function (p) { return p.level === level && lx - p.x < 100; })) { level++; }
                    placed.push({ x: lx, level: level });
                    return '<span class="ws-gline' + (l.dash ? ' is-dash' : '') + '" style="--lc:' + l.color + ';left:' + lx + 'px"><span style="top:' + (2 + level * 16) + 'px">' + esc(l.label) + '</span></span>';
                }).join('');

                $('#ws-gnames').html(names);
                $('#ws-ghead').css('width', width).html(head);
                $('#ws-gbody').css('width', width).html('<div style="position:absolute;inset:0">' + cells + '</div>' + lanes + marks);
                $('#ws-zoom button').removeClass('active').filter('[data-z="' + zoom + '"]').addClass('active');
                $('#ws-show-tasks').prop('checked', showTasks);

                // start with today in view
                var box = document.getElementById('ws-gtime');
                box.scrollLeft = Math.max(0, x(lines[0].date) - box.clientWidth / 3);

                $('#ws-gbody').off('.ws').on('mousemove.ws', '.ws-gb-hit', function (e) {
                    var r = shown[+this.dataset.k];
                    tip.innerHTML = '<b>' + esc(r.name) + '</b>' + (r.step ? '<span>' + esc(r.step) + ' · </span>' : '') + r.pct + '% done'
                        + '<br><span>' + fmt(toD(r.start), { day: 'numeric', month: 'short' }) + ' – ' + fmt(toD(r.end), { day: 'numeric', month: 'short', year: 'numeric' }) + (r.derived ? ' (from its work)' : '') + '</span>'
                        + (r.bstart ? '<br><span>baseline ' + fmt(toD(r.bstart), { day: 'numeric', month: 'short' }) + ' – ' + fmt(toD(r.bend || r.bstart), { day: 'numeric', month: 'short' }) + '</span>' : '')
                        + (r.people ? '<br><span>' + esc(r.people) + '</span>' : '');
                    tip.style.display = 'block';
                    tip.style.left = Math.min(e.clientX + 14, window.innerWidth - 300) + 'px';
                    tip.style.top = (e.clientY + 14) + 'px';
                }).on('mouseleave.ws', '.ws-gb-hit', function () { tip.style.display = 'none'; })
                  .on('click.ws', '.ws-gb-hit', function () { tip.style.display = 'none'; $('#ws-gnames .ws-gname').eq(+this.dataset.k).find('a').trigger('click'); });
            }

            $('#ws-zoom').on('click', 'button', function () { zoom = this.dataset.z; try { localStorage.setItem('ws-gantt-zoom', zoom); } catch (e) {} draw(); });
            $('#ws-show-tasks').on('change', function () { showTasks = this.checked; try { localStorage.setItem('ws-gantt-tasks', showTasks ? '1' : '0'); } catch (e) {} draw(); });
            $('#ws-baseline').on('change', function () { PageSwap.open(this.value); });
            draw();
        });
    </script>
@endif
