{{-- Schedule -> Map: the project's layers (GeoJSON / KML / Shapefile) drawn in the colour of the work each feature is linked
     to - its step, green when done, grey when not linked. Drawn here as SVG: no background map, nothing fetched from outside.
     Drag to move, wheel / + - to zoom, click a feature to open its work. --}}
@php
    $linkedLayers = collect($map['layers'])->filter(fn ($l) => $l['linkField']);
@endphp
@if (!$layers->count())
    <div class="pd-card"><div class="ws-empty"><div><i class="fa fa-map-marked-alt"></i></div>
        <p class="mb-2">No map yet. Add the project's GeoJSON, KML / KMZ or Shapefile (e.g. masts, alignment, areas), then link its features to the work items:
            the map then shows what is done on the ground.</p>
        @if ($canManage)<a href="{{ route('work-schedule.layers.create', $project->id) }}" class="btn btn-primary openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add map layer') }}</a>@endif
    </div></div>
@else
    <div class="ws-map">
        <div class="ws-mapbox" id="ws-mapbox">
            <svg id="ws-svg" xmlns="http://www.w3.org/2000/svg"><g id="ws-world"></g></svg>
            <div class="ws-north">N<br>↑</div>
            <div class="ws-mapctl">
                <button type="button" data-z="in" title="{{ __('Zoom in') }}"><i class="fa fa-plus"></i></button>
                <button type="button" data-z="out" title="{{ __('Zoom out') }}"><i class="fa fa-minus"></i></button>
                <button type="button" data-z="fit" title="{{ __('Show all') }}"><i class="fa fa-expand"></i></button>
            </div>
            <div class="ws-scale" id="ws-scale"></div>
        </div>
        <div class="ws-side">
            <div class="pd-card">
                <div class="pd-head mb-2"><h5><i class="fa fa-check-circle mr-1"></i>{{ __('On the ground') }}</h5><span class="pd-count">{{ $mapProgress['pct'] }}%</span></div>
                <div class="pd-bar" style="height: 10px"><i style="display: block; height: 100%; width: {{ $mapProgress['pct'] }}%; background: #12b76a; border-radius: 999px"></i></div>
                <div class="f-13 text-dark-grey mt-2">{{ number_format($mapProgress['done']) }} of {{ number_format($mapProgress['linked']) }} linked features done
                    @if ($mapProgress['all'] > $mapProgress['linked'])<br><span class="text-warning">{{ __(':v1 not linked to work', ['v1' => number_format($mapProgress['all'] - $mapProgress['linked'])]) }}</span>@endif</div>
                <input type="search" class="form-control form-control-sm mt-2" id="ws-find" placeholder="{{ __('Find a feature (e.g. M-NW-02)') }}">
            </div>
            <div class="pd-card ws-legend" id="ws-legend"></div>
            <div class="pd-card">
                <div class="pd-head mb-1"><h5><i class="fa fa-layer-group mr-1"></i>{{ __('Layers') }}</h5>
                    @if ($canManage)<a href="{{ route('work-schedule.layers.create', $project->id) }}" class="openRightModal f-13"><i class="fa fa-plus mr-1"></i>{{ __('Add') }}</a>@endif</div>
                @foreach ($layers as $i => $layer)
                    @php $ml = collect($map['layers'])->firstWhere('id', $layer->id); $linked = collect($ml['features'])->whereNotNull('t')->count(); @endphp
                    <div class="ws-layer">
                        <label><input type="checkbox" checked data-layer="{{ $layer->id }}"><i class="pd-dot m-0" style="background: {{ $ml['color'] }}"></i><span title="{{ $layer->name }}">{{ $layer->name }}</span></label>
                        <small title="{{ $layer->crs }}">{{ number_format($linked) }}/{{ number_format($layer->feature_count) }}</small>
                        @if ($canManage)
                            <a href="{{ route('work-schedule.layers.edit', [$project->id, $layer->id]) }}" class="openRightModal text-dark-grey" title="{{ __('Link to work, rename') }}"><i class="fa fa-link"></i></a>
                            <a href="javascript:;" class="text-dark-grey" data-ws-del="{{ route('work-schedule.layers.destroy', [$project->id, $layer->id]) }}" title="{{ __('Delete') }}"><i class="fa fa-trash"></i></a>
                        @endif
                    </div>
                @endforeach
                <div class="f-12 text-dark-grey mt-2" id="ws-crs-note" style="display: none"></div>
            </div>
        </div>
    </div>
    <div class="ws-tip" id="ws-tip"></div>
    <a href="#" class="openRightModal d-none" id="ws-open-task"></a>

    <script>
        $(function () {
            var data = @json($map), taskUrl = @json(route('tasks.show', ':id'));
            var svg = document.getElementById('ws-svg'), world = document.getElementById('ws-world'), box = document.getElementById('ws-mapbox'), tip = document.getElementById('ws-tip');
            var NS = 'http://www.w3.org/2000/svg';
            var esc = function (s) { return $('<div>').text(s == null ? '' : s).html(); };

            // one coordinate system on screen: the layers in the most common kind (lon / lat or metres)
            // (the kind with the most features linked to work wins; then the one with the most features)
            var weigh = function (g) { var linked = 0, n = 0; data.layers.forEach(function (l) { if (l.geographic === g) { l.features.forEach(function (f) { n++; if (f.t) { linked++; } }); } }); return linked * 1e7 + n; };
            var geo = weigh(true) >= weigh(false);
            var drawn = data.layers.filter(function (l) { return l.geographic === geo; });
            var left = data.layers.filter(function (l) { return l.geographic !== geo; });
            if (left.length) {
                $('#ws-crs-note').show().text(left.map(function (l) { return l.name; }).join(', ') + ' cannot be shown with the others: '
                    + (geo ? 'in projected metres, not longitude / latitude' : 'in longitude / latitude, the others in metres') + '. Send it in the same coordinate system.');
            }

            // project: lon / lat with the latitude's scale (so distances look right), metres as they are; y up
            var all = [];
            drawn.forEach(function (l) { l.features.forEach(function (f) { (f.g === 'P' ? [f.c] : [].concat.apply([], f.c)).forEach(function (p) { all.push(p); }); }); });
            if (!all.length) { return; }
            var minX = Math.min.apply(null, all.map(function (p) { return p[0]; })), maxX = Math.max.apply(null, all.map(function (p) { return p[0]; }));
            var minY = Math.min.apply(null, all.map(function (p) { return p[1]; })), maxY = Math.max.apply(null, all.map(function (p) { return p[1]; }));
            var kx = geo ? Math.cos((minY + maxY) / 2 * Math.PI / 180) : 1;
            var metres = geo ? 111320 : 1;                    // ground metres in one unit
            var P = function (p) { return [(p[0] - minX) * kx, (maxY - p[1])]; };
            var W = Math.max((maxX - minX) * kx, 1e-9), H = Math.max(maxY - minY, 1e-9);

            var colourOf = function (f, layer) {
                if (!f.t) { return '#98a2b3'; }
                var w = data.work[f.t]; return w.done ? '#12b76a' : w.color;
            };
            // finished work counts under the type's last step (e.g. Delivered), green
            var doneName = (data.legend.filter(function (s) { return s.done; })[0] || {}).name || 'Done';
            var stateOf = function (f) {
                if (!f.t) { return 'Not linked to work'; }
                var w = data.work[f.t]; return w.done ? doneName : w.step;
            };

            // draw: areas, then lines, then points; within each, features not linked to work underneath the linked ones
            var nodes = [];
            ['A', 'L', 'P'].forEach(function (g) {
              [false, true].forEach(function (linkedPass) {
                drawn.forEach(function (layer) {
                    layer.features.forEach(function (f, i) {
                        if (f.g !== g || !!f.t !== linkedPass) { return; }
                        var c = colourOf(f, layer), el;
                        if (g === 'P') {
                            var q = P(f.c);
                            el = document.createElementNS(NS, 'circle');
                            el.setAttribute('cx', q[0]); el.setAttribute('cy', q[1]);
                            el.setAttribute('fill', c); el.setAttribute('stroke', '#fff');
                        } else {
                            el = document.createElementNS(NS, 'path');
                            el.setAttribute('d', f.c.map(function (part) {
                                return part.map(function (p, j) { var q = P(p); return (j ? 'L' : 'M') + q[0] + ' ' + q[1]; }).join('') + (g === 'A' ? 'Z' : '');
                            }).join(''));
                            el.setAttribute('stroke', c);
                            el.setAttribute('fill', g === 'A' ? c : 'none');
                            if (g === 'A') { el.setAttribute('fill-opacity', '.3'); el.setAttribute('fill-rule', 'evenodd'); }
                            el.setAttribute('stroke-width', g === 'A' ? 1.5 : 3.5);
                            el.setAttribute('stroke-linecap', 'round');
                            if (!f.t) { el.setAttribute('stroke-dasharray', '6 4'); }
                        }
                        el.setAttribute('vector-effect', 'non-scaling-stroke');
                        el.setAttribute('class', 'ws-feat');
                        el.dataset.layer = layer.id;
                        el._f = f; el._layer = layer;
                        world.appendChild(el);
                        nodes.push(el);
                    });
                });
              });
            });

            // legend: features by state, of the layers shown
            function legend() {
                var counts = {}, on = {};
                $('[data-layer]').each(function () { on[this.dataset.layer] = this.checked; });
                nodes.forEach(function (n) { if (on[n.dataset.layer] !== false) { var s = stateOf(n._f); counts[s] = (counts[s] || 0) + 1; } });
                var html = '<div class="pd-head mb-1"><h5><i class="fa fa-palette mr-1"></i>Steps</h5></div>';
                data.legend.forEach(function (s) { html += '<div><i style="background:' + s.color + '"></i>' + esc(s.name) + '<b>' + (counts[s.name] || 0) + '</b></div>'; });
                if (counts['No step yet']) { html += '<div><i style="background:#98a2b3"></i>No step yet<b>' + counts['No step yet'] + '</b></div>'; }
                if (counts[doneName] && !data.legend.some(function (s) { return s.name === doneName; })) { html += '<div><i style="background:#12b76a"></i>' + esc(doneName) + '<b>' + counts[doneName] + '</b></div>'; }
                html += '<div><i style="background:#fff;border:2px dashed #98a2b3"></i>Not linked<b>' + (counts['Not linked to work'] || 0) + '</b></div>';
                $('#ws-legend').html(html);
            }

            // view: scale k (screen px per map unit), offset tx / ty
            var k = 1, tx = 0, ty = 0;
            function apply() {
                world.setAttribute('transform', 'translate(' + tx + ' ' + ty + ') scale(' + k + ')');
                var r = 5.5 / k, sw = 1.5 / k;
                nodes.forEach(function (n) { if (n.tagName === 'circle') { n.setAttribute('r', r); n.setAttribute('stroke-width', sw); } });
                // scale bar: a round length near 110 px
                var perPx = metres / k, want = perPx * 110, pow = Math.pow(10, Math.floor(Math.log10(want))), nice = [1, 2, 5, 10].map(function (m) { return m * pow; }).filter(function (v) { return v <= want; }).pop() || pow;
                $('#ws-scale').html((nice >= 1000 ? (nice / 1000) + ' km' : nice + ' m') + '<i style="width:' + Math.round(nice / perPx) + 'px"></i>');
            }
            function fit(bx) {
                var w = svg.clientWidth, h = svg.clientHeight, b = bx || [0, 0, W, H];
                var bw = Math.max(b[2] - b[0], 1e-9), bh = Math.max(b[3] - b[1], 1e-9);
                k = Math.min((w - 60) / bw, (h - 60) / bh);
                if (bx && bw < 1e-6) { k = Math.min((w - 60) / (W || 1), (h - 60) / (H || 1)) * 8; }
                tx = w / 2 - (b[0] + bw / 2) * k; ty = h / 2 - (b[1] + bh / 2) * k;
                apply();
            }
            function zoomAt(f, cx, cy) {
                var nk = Math.max(1e-3, Math.min(k * f, 1e12));
                tx = cx - (cx - tx) * nk / k; ty = cy - (cy - ty) * nk / k; k = nk; apply();
            }

            $('.ws-mapctl').on('click', 'button', function () {
                var z = this.dataset.z;
                if (z === 'fit') { fit(); } else { zoomAt(z === 'in' ? 1.6 : 1 / 1.6, svg.clientWidth / 2, svg.clientHeight / 2); }
            });
            svg.addEventListener('wheel', function (e) {
                e.preventDefault();
                var r = svg.getBoundingClientRect();
                zoomAt(e.deltaY < 0 ? 1.25 : 0.8, e.clientX - r.left, e.clientY - r.top);
            }, { passive: false });

            // drag to move; two fingers to zoom
            var pts = {}, last = null, pinch = null, moved = false;
            // (the pointer is captured only once it moves, so a plain click still reaches the feature)
            svg.addEventListener('pointerdown', function (e) { pts[e.pointerId] = [e.clientX, e.clientY]; moved = false; });
            svg.addEventListener('pointermove', function (e) {
                if (!pts[e.pointerId]) { return; }
                if (!svg.hasPointerCapture(e.pointerId)) { svg.setPointerCapture(e.pointerId); svg.classList.add('is-drag'); }
                var prev = pts[e.pointerId]; pts[e.pointerId] = [e.clientX, e.clientY];
                var ids = Object.keys(pts);
                if (ids.length === 2) {
                    var a = pts[ids[0]], b = pts[ids[1]], d = Math.hypot(a[0] - b[0], a[1] - b[1]), r = svg.getBoundingClientRect();
                    if (pinch) { zoomAt(d / pinch, (a[0] + b[0]) / 2 - r.left, (a[1] + b[1]) / 2 - r.top); }
                    pinch = d; moved = true; return;
                }
                var dx = e.clientX - prev[0], dy = e.clientY - prev[1];
                if (Math.abs(dx) + Math.abs(dy) > 1) { moved = true; }
                tx += dx; ty += dy; apply();
            });
            var up = function (e) { delete pts[e.pointerId]; pinch = null; if (!Object.keys(pts).length) { svg.classList.remove('is-drag'); } };
            svg.addEventListener('pointerup', up); svg.addEventListener('pointercancel', up);

            // hover: what it is and its work; click: open the work
            $(svg).on('mousemove', '.ws-feat', function (e) {
                if (Object.keys(pts).length) { return; }
                var f = this._f, w = f.t ? data.work[f.t] : null, props = '';
                $.each(f.p || {}, function (key, v) { if (v !== null && v !== '' && props.split('<br>').length < 6) { props += '<br><span>' + esc(key) + ': ' + esc(v) + '</span>'; } });
                tip.innerHTML = '<b>' + esc(f.l || this._layer.name) + '</b><span>' + esc(this._layer.name) + '</span>'
                    + (w ? '<br>' + esc(w.name) + '<br><span>' + esc(w.done ? doneName : w.step) + ' · ' + w.pct + '%' + (w.due ? ' · due ' + w.due : '') + (w.late ? ' · late' : '') + '</span>'
                        + (w.people ? '<br><span>' + esc(w.people) + '</span>' : '') : '<br><span>Not linked to work</span>') + props;
                tip.style.display = 'block';
                tip.style.left = Math.min(e.clientX + 14, window.innerWidth - 300) + 'px';
                tip.style.top = Math.min(e.clientY + 14, window.innerHeight - 160) + 'px';
            }).on('mouseleave', '.ws-feat', function () { tip.style.display = 'none'; })
              .on('click', '.ws-feat', function () {
                if (moved || !this._f.t) { return; }
                tip.style.display = 'none';
                $('#ws-open-task').attr('href', taskUrl.replace(':id', this._f.t)).trigger('click');
            });

            // layers on / off
            $('[data-layer]').on('change', function () {
                var id = this.dataset.layer, on = this.checked;
                nodes.forEach(function (n) { if (n.dataset.layer === id) { n.style.display = on ? '' : 'none'; } });
                legend();
            });
            $('[data-ws-del]').on('click', function () { wsDelete($(this).data('ws-del'), {!! json_encode(__('Delete this layer and its links? The work is not touched.')) !!}); });

            // find a feature by its label or link value
            $('#ws-find').on('keydown', function (e) {
                if (e.key !== 'Enter') { return; }
                e.preventDefault();
                var q = $.trim(this.value).toLowerCase();
                $(nodes).removeClass('is-hl');
                if (!q) { return; }
                var hit = nodes.filter(function (n) { return n.style.display !== 'none' && ((n._f.l || '') + ' ' + (n._f.v || '')).toLowerCase().indexOf(q) !== -1; });
                if (!hit.length) { Swal.fire({ text: {!! json_encode(__('No feature matches ":v1".')) !!}.replace(':v1', this.value), icon: 'info', customClass: { confirmButton: 'btn btn-primary' }, buttonsStyling: false }); return; }
                var b = [Infinity, Infinity, -Infinity, -Infinity];
                hit.forEach(function (n) {
                    n.classList.add('is-hl'); n.setAttribute('stroke-width', 3 / k);
                    var f = n._f; (f.g === 'P' ? [f.c] : [].concat.apply([], f.c)).forEach(function (p) { var q2 = P(p); b[0] = Math.min(b[0], q2[0]); b[1] = Math.min(b[1], q2[1]); b[2] = Math.max(b[2], q2[0]); b[3] = Math.max(b[3], q2[1]); });
                });
                fit(b);
                hit.forEach(function (n) { if (n.tagName === 'circle') { n.setAttribute('r', 9 / k); } });
            });

            legend();
            fit();
            if (window.ResizeObserver) { var t0; new ResizeObserver(function () { clearTimeout(t0); t0 = setTimeout(fit, 80); }).observe(box); }
        });
    </script>
@endif
