{{-- Board Dashboard charts: Apache ECharts (public/vendor/echarts, loaded once a visit) draws every spec in $charts.
     Kinds: combo (bars / lines / areas on one axis), hbar, spark, waterfall, treemap, funnel, gauge.
     Each chart: tooltip, legend toggle (2+ series), table view and save as image; month charts share the hover.
     Charts of a tab are drawn when the tab is opened. The header wave is three.js (public/vendor/three). --}}
@php $biText = ['table' => __t('Show as table'), 'image' => __t('Save as image'), 'close' => __t('Close'), 'share' => __t('share of the first stage')]; @endphp
<script>
    $(function () {
        var specs = @json($charts);
        var i18n = @json($biText);
        var root = document.querySelector('.bd-board');
        if (!root) { return; }
        var ECHARTS = @json(asset('vendor/echarts/echarts.min.js'));
        var THREE_URL = @json(asset('vendor/three/three.module.min.js'));
        // the reference palette, in its validated order; status colours stay for status
        var PAL = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
        var INK = '#101828', INK2 = '#475467', INK3 = '#98a2b3', GRID = '#f0f2f5';
        var font = getComputedStyle(root).fontFamily;

        // ---------- numbers
        function n2(x) { return String(parseFloat(x.toFixed(2))); }
        function money(v) {
            var a = Math.abs(v), s = v < 0 ? '-' : '';
            if (a >= 1e7) { return s + '₹' + n2(a / 1e7) + ' Cr'; }
            if (a >= 1e5) { return s + '₹' + n2(a / 1e5) + ' L'; }
            if (a >= 1e3) { return s + '₹' + n2(a / 1e3) + ' K'; }
            return s + '₹' + Math.round(a);
        }
        function fmt(v, unit, abs) {
            if (v === null || v === undefined || v === '-' || isNaN(v)) { return '—'; }
            v = Number(v);
            if (abs) { v = Math.abs(v); }
            if (unit === 'money') { return money(v); }
            if (unit === 'pct') { return n2(v) + '%'; }
            return Math.round(v).toLocaleString('en-IN');
        }
        function alpha(hex, a) {
            var h = hex.replace('#', ''), r = parseInt(h.substr(0, 2), 16), g = parseInt(h.substr(2, 2), 16), b = parseInt(h.substr(4, 2), 16);
            return 'rgba(' + r + ',' + g + ',' + b + ',' + a + ')';
        }
        function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

        // ---------- shared parts
        function tooltip(s, trigger) {
            return {
                trigger: trigger || 'axis', confine: true, backgroundColor: '#fff', borderColor: '#eaecf0', borderWidth: 1, padding: [10, 12],
                textStyle: { color: INK, fontSize: 12, fontFamily: font },
                extraCssText: 'box-shadow: 0 10px 28px rgba(16,24,40,.14); border-radius: 10px;',
                axisPointer: { type: s.kind === 'hbar' || (s.series || []).every(function (x) { return x.type === 'bar'; }) ? 'shadow' : 'line',
                    lineStyle: { color: '#d0d5dd' }, shadowStyle: { color: 'rgba(16,24,40,.04)' } }
            };
        }
        // the table view: the chart's numbers, formatted
        function tableView(s) {
            return function () {
                var html = '<div class="bdx-dv"><table><thead><tr><th></th>';
                if (s.kind === 'treemap' || s.kind === 'funnel') {
                    html += '<th>' + esc(s.title || '') + '</th></tr></thead><tbody>';
                    s.items.forEach(function (it) { html += '<tr><td>' + esc(it.name) + '</td><td>' + fmt(it.value, s.unit) + '</td></tr>'; });
                } else if (s.kind === 'waterfall') {
                    html += '<th></th></tr></thead><tbody>';
                    s.labels.forEach(function (l, i) { html += '<tr><td>' + esc(l) + '</td><td>' + fmt(s.values[i], s.unit) + '</td></tr>'; });
                } else {
                    s.series.forEach(function (x) { html += '<th>' + esc(x.name) + '</th>'; });
                    html += '</tr></thead><tbody>';
                    s.labels.forEach(function (l, i) {
                        html += '<tr><td>' + esc(l) + '</td>';
                        s.series.forEach(function (x) { html += '<td>' + fmt(x.data[i], s.unit, s.abs) + '</td>'; });
                        html += '</tr>';
                    });
                }
                return html + '</tbody></table></div>';
            };
        }
        function toolbox(s) {
            return { show: !s.narrow, right: 0, top: 0, itemSize: 13, itemGap: 10, iconStyle: { borderColor: INK3 }, emphasis: { iconStyle: { borderColor: '#cb6b4f', textFill: INK2 } },
                feature: {
                    dataView: { readOnly: true, title: i18n.table, lang: [s.title || '', i18n.close, ''], optionToContent: tableView(s), buttonColor: '#cb6b4f', textareaBorderColor: '#eaecf0' },
                    saveAsImage: { title: i18n.image, pixelRatio: 2, backgroundColor: '#fff' }
                } };
        }

        // ---------- kinds
        function combo(s) {
            var horiz = s.kind === 'hbar', many = s.series.length > 1;
            var cat = { type: 'category', data: s.labels, axisTick: { show: false }, axisLine: { lineStyle: { color: '#d0d5dd' } },
                axisLabel: { color: INK3, fontSize: 11, hideOverlap: true } };
            // a few named categories: show every name, wrapped
            if (s.labels.length <= 6) { cat.axisLabel = { color: INK2, fontSize: 11, interval: 0, width: 72, overflow: 'break', lineHeight: 14 }; }
            var val = { type: 'value', scale: !!s.scale, splitLine: { lineStyle: { color: GRID } }, axisLabel: { color: INK3, fontSize: 11, formatter: function (v) { return fmt(v, s.unit, s.abs); } } };
            if (horiz) {
                cat.inverse = true; cat.axisLine = { show: false };
                cat.axisLabel = { color: INK2, fontSize: 12, width: 120, overflow: 'truncate' };
                val.axisLabel.show = !s.labelsOn; val.splitLine.show = !s.labelsOn;
            }
            var tip = tooltip(s);
            tip.formatter = function (ps) {
                var out = '<div style="font-weight:600;margin-bottom:6px">' + esc(ps[0].axisValueLabel) + '</div>';
                ps.forEach(function (p) {
                    out += '<div style="display:flex;align-items:center;gap:8px;line-height:1.7">' + p.marker + '<span style="color:' + INK2 + '">' + esc(p.seriesName) +
                        '</span><b style="margin-left:auto;padding-left:16px">' + fmt(p.value, s.unit, s.abs) + '</b></div>';
                });
                if (s.extra && s.extra[ps[0].dataIndex]) { out += '<div style="margin-top:6px;color:' + INK3 + '">' + esc(s.extra[ps[0].dataIndex]) + '</div>'; }
                return out;
            };
            return {
                tooltip: tip, toolbox: toolbox(s),
                legend: many ? { top: 0, left: 0, icon: 'roundRect', itemWidth: 10, itemHeight: 10, itemGap: 14, textStyle: { color: INK2, fontSize: 12 } } : undefined,
                grid: { left: 4, right: horiz && s.labelsOn ? 56 : 12, top: many ? 40 : 30, bottom: !horiz && s.labels.length <= 6 ? 16 : 4, containLabel: true },
                xAxis: horiz ? val : cat, yAxis: horiz ? cat : val,
                series: s.series.map(function (x, i) {
                    var color = x.color || PAL[i % PAL.length];
                    var o = { name: x.name, data: x.data, emphasis: { focus: 'series' }, itemStyle: { color: color } };
                    if (x.type === 'bar') {
                        o.type = 'bar'; o.barMaxWidth = horiz ? 16 : 22; o.barGap = '18%';
                        var neg = x.data.some(function (v) { return v < 0; });
                        o.itemStyle.borderRadius = horiz ? [0, 4, 4, 0] : (neg ? [0, 0, 4, 4] : [4, 4, 0, 0]);
                        if (x.stack) { o.stack = x.stack; }
                        if (x.colors) { o.itemStyle.color = function (p) { return x.colors[p.dataIndex % x.colors.length]; }; }
                        if (s.labelsOn) { o.label = { show: true, position: horiz ? 'right' : 'top', color: INK2, fontSize: 11, formatter: function (p) { return fmt(p.value, s.unit, s.abs); } }; }
                    } else {
                        o.type = 'line'; o.smooth = 0.3; o.symbol = 'circle'; o.symbolSize = 7; o.showSymbol = false; o.connectNulls = false;
                        o.lineStyle = { width: 2.25, color: color, type: x.dashed ? 'dashed' : 'solid' };
                        if (x.type === 'area') {
                            o.areaStyle = { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: alpha(color, .28) }, { offset: 1, color: alpha(color, 0) }]) };
                        }
                    }
                    return o;
                })
            };
        }

        function spark(s) {
            var x = s.series[0], color = x.color || '#257de0';
            return {
                grid: { left: 0, right: 0, top: 4, bottom: 0 },
                xAxis: { type: 'category', data: s.labels, show: false, boundaryGap: false },
                yAxis: { type: 'value', show: false, scale: true },
                tooltip: { trigger: 'axis', confine: true, backgroundColor: '#fff', borderColor: '#eaecf0', textStyle: { color: INK, fontSize: 12 }, padding: [6, 10],
                    axisPointer: { type: 'line', lineStyle: { color: '#d0d5dd' } },
                    formatter: function (ps) { return esc(ps[0].axisValueLabel) + ' · <b>' + fmt(ps[0].value, s.unit) + '</b>'; } },
                series: [{ type: 'line', data: x.data, smooth: 0.35, symbol: 'circle', symbolSize: 5, showSymbol: false, lineStyle: { width: 2, color: color }, itemStyle: { color: color },
                    areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: alpha(color, .25) }, { offset: 1, color: alpha(color, 0) }]) } }]
            };
        }

        // revenue, then each cost stepping down, then the profit
        function waterfall(s) {
            var v = s.values, rev = v[0], left = rev, base = [0], show = [rev], colors = ['#257de0'];
            for (var i = 1; i < v.length - 1; i++) { left -= v[i]; base.push(Math.max(0, left)); show.push(Math.max(0, v[i] - Math.max(0, -left))); colors.push('#f47230'); }
            var profit = v[v.length - 1];
            base.push(0); show.push(profit); colors.push(profit < 0 ? '#dc3c3d' : '#0aac23');
            var tip = tooltip(s);
            tip.axisPointer = { type: 'shadow', shadowStyle: { color: 'rgba(16,24,40,.04)' } };
            tip.formatter = function (ps) { var i = ps[0].dataIndex; return esc(s.labels[i]) + '<br><b>' + (i > 0 && i < v.length - 1 ? '−' : '') + fmt(v[i], s.unit) + '</b>'; };
            return {
                tooltip: tip, toolbox: toolbox(s),
                grid: { left: 4, right: 12, top: 30, bottom: 18, containLabel: true },
                xAxis: { type: 'category', data: s.labels, axisTick: { show: false }, axisLine: { lineStyle: { color: '#d0d5dd' } }, axisLabel: { color: INK2, fontSize: 11, interval: 0, width: 72, overflow: 'break', lineHeight: 14 } },
                yAxis: { type: 'value', splitLine: { lineStyle: { color: GRID } }, axisLabel: { color: INK3, fontSize: 11, formatter: function (x) { return fmt(x, s.unit); } } },
                series: [
                    { type: 'bar', stack: 'w', data: base, itemStyle: { color: 'transparent' }, emphasis: { disabled: true }, tooltip: { show: false }, silent: true },
                    { type: 'bar', stack: 'w', data: show, barMaxWidth: 46, itemStyle: { color: function (p) { return colors[p.dataIndex]; }, borderRadius: 4 },
                        label: { show: true, position: 'top', color: INK2, fontSize: 11, formatter: function (p) { var i = p.dataIndex; return (i > 0 && i < v.length - 1 ? '−' : '') + fmt(v[i], s.unit); } } }
                ]
            };
        }

        function treemap(s) {
            return {
                toolbox: toolbox(s),
                tooltip: { confine: true, backgroundColor: '#fff', borderColor: '#eaecf0', textStyle: { color: INK, fontSize: 12 },
                    formatter: function (p) { var total = s.items.reduce(function (a, b) { return a + b.value; }, 0); return esc(p.name) + '<br><b>' + fmt(p.value, s.unit) + '</b> · ' + Math.round(p.value / total * 100) + '%'; } },
                series: [{ type: 'treemap', roam: false, nodeClick: false, breadcrumb: { show: false }, top: 30, left: 0, right: 0, bottom: 0,
                    itemStyle: { borderColor: '#fff', borderWidth: 2, gapWidth: 2, borderRadius: 6 },
                    label: { show: true, color: '#fff', fontSize: 12, fontWeight: 600, overflow: 'truncate', formatter: function (p) { return p.name + '\n' + fmt(p.value, s.unit); } },
                    data: s.items.map(function (it, i) { return { name: it.name, value: it.value, itemStyle: { color: ['#257de0', '#1b64be', '#2370cd', '#338ced', '#1757ac', '#519ced', '#0f4a96', '#6aabf1'][i % 8] } }; }) }]
            };
        }

        function funnel(s) {
            var first = s.items.length ? s.items[0].value : 0;
            var ramp = ['#0e3d7e', '#0f4a96', '#1757ac', '#1b64be', '#2370cd', '#338ced'];
            return {
                toolbox: toolbox(s),
                tooltip: { confine: true, backgroundColor: '#fff', borderColor: '#eaecf0', textStyle: { color: INK, fontSize: 12 },
                    formatter: function (p) { return esc(p.name) + '<br><b>' + fmt(p.value, s.unit) + '</b>' + (first ? ' · ' + Math.round(p.value / first * 100) + '% ' + esc(i18n.share) : ''); } },
                series: [{ type: 'funnel', sort: 'none', top: 30, bottom: 6, left: '4%', width: '92%', minSize: '18%', gap: 3,
                    label: { show: true, position: 'inside', color: '#fff', fontSize: 12, formatter: function (p) { return p.name + '  ' + fmt(p.value, s.unit); } },
                    itemStyle: { borderColor: '#fff', borderWidth: 0 },
                    emphasis: { label: { fontWeight: 700 } },
                    data: s.items.map(function (it, i) { return { name: it.name, value: it.value, itemStyle: { color: ramp[Math.min(i, ramp.length - 1)] } }; }) }]
            };
        }

        function gauge(s) {
            var val = Number(s.value) || 0, max = Math.max(100, Math.ceil(val / 10) * 10);
            var color = val >= 100 ? '#0aac23' : (val >= 60 ? '#257de0' : '#dc3c3d');
            return {
                series: [{ type: 'gauge', startAngle: 210, endAngle: -30, min: 0, max: max, radius: '96%', center: ['50%', '58%'],
                    progress: { show: true, width: 14, roundCap: true, itemStyle: { color: color } },
                    axisLine: { lineStyle: { width: 14, color: [[1, '#f2f4f7']] }, roundCap: true },
                    pointer: { show: false }, axisTick: { show: false }, splitLine: { show: false }, axisLabel: { show: false },
                    title: { show: true, offsetCenter: [0, '38%'], color: INK3, fontSize: 12 },
                    detail: { valueAnimation: true, offsetCenter: [0, '0%'], fontSize: 28, fontWeight: 700, color: INK, formatter: '{value}%' },
                    data: [{ value: val, name: s.caption || '' }] }]
            };
        }

        var KINDS = { combo: combo, hbar: combo, spark: spark, waterfall: waterfall, treemap: treemap, funnel: funnel, gauge: gauge };

        // ---------- drawing
        function draw(el) {
            var id = el.getAttribute('data-bi'), s = specs[id];
            if (!s || !window.echarts) { return; }
            if (el._bi && !el._bi.isDisposed()) { el._bi.resize(); return; }
            var card = el.closest('.bdx-card');
            s.title = s.title || (card && card.querySelector('h5') ? card.querySelector('h5').textContent.trim() : '');
            s.narrow = el.clientWidth < 420;   // phones: no toolbox over the legend
            var chart = echarts.init(el, null, { renderer: 'canvas' });
            var opt = KINDS[s.kind](s);
            opt.textStyle = { fontFamily: font };
            opt.animationDuration = 700;
            opt.animationEasing = 'cubicOut';
            chart.setOption(opt);
            if (s.group) { chart.group = 'bd-' + s.group; }
            el._bi = chart;
            if (window.ResizeObserver) { new ResizeObserver(function () { if (!chart.isDisposed()) { chart.resize(); } }).observe(el); }
        }
        function drawIn(scope) {
            scope.querySelectorAll('[data-bi]').forEach(draw);
            echarts.connect('bd-months');
        }
        function ready(cb) {
            if (window.echarts) { return cb(); }
            var s = document.querySelector('script[data-echarts]');
            if (!s) {
                s = document.createElement('script');
                s.src = ECHARTS;
                s.setAttribute('data-echarts', '1');
                document.head.appendChild(s);
            }
            s.addEventListener('load', cb);
        }

        // ---------- tabs (the last one opened is kept for the visit)
        function openTab(key) {
            var pane = root.querySelector('[data-bi-pane="' + key + '"]');
            if (!pane) { return; }
            root.querySelectorAll('[data-bi-tab]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-bi-tab') === key); });
            root.querySelectorAll('[data-bi-pane]').forEach(function (p) { p.classList.toggle('is-on', p === pane); });
            try { sessionStorage.setItem('bd-tab', key); } catch (e) {}
            ready(function () { drawIn(pane); });
        }
        $(root).on('click', '[data-bi-tab]', function () { openTab(this.getAttribute('data-bi-tab')); });
        $(root).on('click keydown', '[data-bi-go]', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') { return; }
            e.preventDefault();
            openTab(this.getAttribute('data-bi-go'));
            root.querySelector('.bdx-tabs').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        var start = 'overview';
        try { start = sessionStorage.getItem('bd-tab') || 'overview'; } catch (e) {}
        openTab(start);

        // ---------- focus: one card fills the screen
        function unfocus() {
            var c = root.querySelector('.bdx-card.is-focus');
            if (!c) { return; }
            c.classList.remove('is-focus');
            $(c).find('[data-bi-focus] i').attr('class', 'bi bi-arrows-angle-expand');
            $('.bdx-shade').remove();
            c.querySelectorAll('[data-bi]').forEach(function (el) { if (el._bi) { setTimeout(function () { el._bi.resize(); }, 30); } });
        }
        $(root).on('click', '[data-bi-focus]', function () {
            var c = this.closest('.bdx-card');
            if (c.classList.contains('is-focus')) { return unfocus(); }
            c.classList.add('is-focus');
            $(this).find('i').attr('class', 'bi bi-arrows-angle-contract');
            $('<div class="bdx-shade"></div>').insertBefore(c).on('click', unfocus);
            c.querySelectorAll('[data-bi]').forEach(function (el) { if (el._bi) { setTimeout(function () { el._bi.resize(); }, 30); } });
        });
        $(document).on('keydown.bd', function (e) { if (e.key === 'Escape') { unfocus(); } });

        // ---------- print: every tab drawn, then the browser's dialog (Save as PDF there)
        $('[data-bd-print]').on('click', function () {
            ready(function () {
                root.classList.add('bdx-printing');
                root.querySelectorAll('[data-bi-pane]').forEach(function (p) { p.style.display = 'block'; drawIn(p); });
                setTimeout(function () {
                    window.print();
                    root.querySelectorAll('[data-bi-pane]').forEach(function (p) { p.style.display = ''; });
                    root.classList.remove('bdx-printing');
                }, 900);
            });
        });

        // a custom range applies as soon as both dates are in
        $('[data-bd-custom] input[type=date]').on('change', function () {
            var form = this.form;
            if (form.from.value && form.to.value && form.to.value >= form.from.value) { PageSwap.submit(form); }
        });

        // ---------- the header wave (three.js): a field of points rolling slowly; still when motion is turned off
        (function () {
            var host = document.getElementById('bdx-hero-3d');
            if (!host || !window.WebGLRenderingContext) { return; }
            var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
            import(THREE_URL).then(function (THREE) {
                if (!document.body.contains(host)) { return; }
                var w = host.clientWidth || 800, h = host.clientHeight || 160;
                var renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
                renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
                renderer.setSize(w, h);
                host.appendChild(renderer.domElement);
                var scene = new THREE.Scene();
                var camera = new THREE.PerspectiveCamera(50, w / h, 1, 3000);
                camera.position.set(0, 150, 520);
                camera.lookAt(0, 0, -40);
                var cols = 150, rows = 34, gap = 10, count = cols * rows;
                var pos = new Float32Array(count * 3), col = new Float32Array(count * 3);
                var a = new THREE.Color('#cb6b4f'), b = new THREE.Color('#4f8ff0'), c = new THREE.Color();
                for (var r = 0, k = 0; r < rows; r++) {
                    for (var q = 0; q < cols; q++, k++) {
                        pos[k * 3] = (q - cols / 2) * gap; pos[k * 3 + 1] = 0; pos[k * 3 + 2] = (r - rows / 2) * gap * 1.6;
                        c.copy(a).lerp(b, q / cols);
                        col[k * 3] = c.r; col[k * 3 + 1] = c.g; col[k * 3 + 2] = c.b;
                    }
                }
                var geo = new THREE.BufferGeometry();
                geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
                geo.setAttribute('color', new THREE.BufferAttribute(col, 3));
                var mat = new THREE.PointsMaterial({ size: 2.4, vertexColors: true, transparent: true, opacity: .9, sizeAttenuation: true, depthWrite: false });
                scene.add(new THREE.Points(geo, mat));
                var t = 0;
                function step() {
                    for (var k = 0; k < count; k++) {
                        var x = pos[k * 3], z = pos[k * 3 + 2];
                        pos[k * 3 + 1] = Math.sin(x * 0.012 + t) * 18 + Math.cos(z * 0.03 + t * 1.2) * 10 + Math.sin((x + z) * 0.006 + t * 0.6) * 8;
                    }
                    geo.attributes.position.needsUpdate = true;
                    renderer.render(scene, camera);
                }
                function loop() {
                    if (!document.body.contains(host)) { renderer.dispose(); geo.dispose(); mat.dispose(); return; }   // page left
                    if (!document.hidden) { t += 0.012; step(); }
                    requestAnimationFrame(loop);
                }
                if (window.ResizeObserver) {
                    new ResizeObserver(function () {
                        var w2 = host.clientWidth, h2 = host.clientHeight;
                        if (!w2 || !h2) { return; }
                        renderer.setSize(w2, h2); camera.aspect = w2 / h2; camera.updateProjectionMatrix();
                        if (still) { step(); }
                    }).observe(host);
                }
                still ? step() : loop();
            }).catch(function () { /* no WebGL: the header keeps its plain background */ });
        })();
    });
</script>
