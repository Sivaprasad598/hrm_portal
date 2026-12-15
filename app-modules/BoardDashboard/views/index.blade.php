@extends('layouts.app')

{{-- Dashboard -> Board Dashboard (BoardDashboardController; figures from BoardFigures / BoardSample, trends from BoardTrends).
     A report in four tabs, like a BI report: Overview, Money, Sales, Delivery & people. Charts are Apache ECharts
     (public/vendor/echarts): tooltips, legend toggles, a table view, save as image and focus mode on each; month charts
     share the hover. The header's moving wave is three.js (public/vendor/three), decoration only.
     Investor view = names hidden. Print = every tab, one after another. --}}
@section('content')
@php
    $t = fn ($s) => function_exists('__t') ? __t($s) : $s;
    $inr = fn ($v) => ((float) $v < 0 ? '-' : '') . '₹' . \App\Services\Payroll\SalaryRevisionLetter::inr(abs(round((float) $v)));
    // ₹ in lakh / crore for the big numbers
    $short = function ($v) use ($inr) {
        if ($v === null) { return '—'; }
        $v = (float) $v;
        $sign = $v < 0 ? '-' : '';
        if (abs($v) >= 10000000) { return $sign . '₹' . rtrim(rtrim(number_format(abs($v) / 10000000, 2), '0'), '.') . ' Cr'; }
        if (abs($v) >= 100000) { return $sign . '₹' . rtrim(rtrim(number_format(abs($v) / 100000, 2), '0'), '.') . ' L'; }
        return $inr($v);
    };
    $pct = fn ($now, $before) => \AppModules\BoardDashboard\Services\BoardFigures::change($now === null ? null : (float) $now, $before === null ? null : (float) $before);
    // a change chip: ▲ 12.5% vs last month (green up, red down; $goodWhenUp false for costs)
    $chip = function ($change, string $vs, bool $goodWhenUp = true) use ($t) {
        if ($change === null) { return '<span class="bd-chg is-flat">— ' . e($t($vs)) . '</span>'; }
        $up = $change >= 0;
        $tone = $change == 0 ? 'is-flat' : (($up === $goodWhenUp) ? 'is-good' : 'is-bad');
        return '<span class="bd-chg ' . $tone . '">' . ($up ? '▲' : '▼') . ' ' . abs($change) . '% ' . e($t($vs)) . '</span>';
    };
    $link = fn (array $change) => route('board-dashboard.index', array_filter(array_merge($params, $change), fn ($v) => $v !== null && $v !== ''));

    // every chart on the page: its spec goes to the script at the end, its box is printed where it stands
    $charts = [];
    $chart = function (string $id, array $spec) use (&$charts) {
        $charts[$id] = $spec;
        return '<div class="bdx-chart" data-bi="' . e($id) . '" style="height: ' . (int) ($spec['height'] ?? 280) . 'px"></div>';
    };
    $empty = fn ($text) => '<div class="bdx-empty"><i class="bi bi-bar-chart"></i><span>' . e($t($text)) . '</span></div>';
    $num = fn (array $v) => array_map(fn ($x) => $x === null ? null : round((float) $x, 2), array_values($v));
    $any = fn (array $v) => count(array_filter($v, fn ($x) => $x !== null && (float) $x != 0)) > 0;
    // month rows after this month (a period that runs on past today) are left off the charts
    $upToNow = function (array $rows) {
        $now = now()->startOfMonth();
        return array_values(array_filter($rows, function ($r) use ($now) {
            try { return \Carbon\Carbon::createFromFormat('!M y', $r['label'])->lte($now); } catch (\Throwable $e) { return true; }
        }));
    };
    // a card: title, a line under it, the body; "focus" makes it fill the screen
    $card = fn (string $title, string $icon, string $sub, string $body, bool $focus = true) =>
        '<div class="bdx-card"><div class="bdx-card-head"><div><h5><i class="bi ' . $icon . '"></i>' . e($title) . '</h5>' . ($sub !== '' ? '<span>' . e($sub) . '</span>' : '') . '</div>'
        . ($focus ? '<button type="button" class="bdx-focus" data-bi-focus title="' . e($t('Focus')) . '"><i class="bi bi-arrows-angle-expand"></i></button>' : '') . '</div>' . $body . '</div>';
    $tile = fn (string $label, string $value, string $sub = '', string $tone = '') =>
        '<div class="bdx-tile ' . $tone . '"><span>' . e($label) . '</span><b>' . e($value) . '</b>' . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</div>';

    $rev = $f['revenue'];
    $sales = $f['sales'];
    $proj = $f['projects'];
    $ppl = $f['people'];
    $pay = $f['payroll'];
    $ratio = $f['ratios'];
    $pipe = $sales['pipeline'] ?? null;
    $orders = $sales['orders'] ?? null;
    $money = $f['money'] ?? null;
    $pl = $money['pl'] ?? null;
    $tr = $trends;
    $vsPrev = 'vs ' . $prevLabel;
    $tabs = ['overview' => ['Overview', 'bi-grid-1x2'], 'money' => ['Money', 'bi-cash-stack'], 'sales' => ['Sales', 'bi-graph-up-arrow'], 'people' => ['Delivery & people', 'bi-people']];
@endphp

<div class="content-wrapper bd bd-board {{ $investor ? 'bd-investor' : '' }}" data-swap-links>

    {{-- Header: title, period, buttons; the wave behind it is three.js --}}
    <div class="bdx-hero">
        <div class="bdx-hero-3d" id="bdx-hero-3d" aria-hidden="true"></div>
        <div class="bdx-hero-in">
            <div class="bdx-hero-top">
                <div class="bdx-title">
                    <h2>{{ $t('Board Dashboard') }}
                        @if ($investor)<span class="bdx-badge"><i class="bi bi-eye-slash"></i>{{ $t('Investor view') }}</span>@endif
                        @if (!empty($sample))<span class="bdx-badge is-sample"><i class="bi bi-magic"></i>{{ $t('Sample data') }}</span>@endif
                    </h2>
                    <p>{{ company()->company_name }} · <b>{{ $periodLabel }}</b> · {{ $range[0]->translatedFormat('d M Y') }} – {{ $range[1]->translatedFormat('d M Y') }}</p>
                </div>
                <div class="bdx-actions">
                    <a href="{{ $link(['sample' => !empty($sample) ? null : 1]) }}" class="bdx-btn" title="{{ !empty($sample) ? $t('Show real figures') : $t('See the board with sample data') }}"><i class="bi {{ !empty($sample) ? 'bi-bar-chart-line' : 'bi-magic' }}"></i><span>{{ !empty($sample) ? $t('Real figures') : $t('Sample data') }}</span></a>
                    <a href="{{ $link(['view' => $investor ? null : 'investor']) }}" class="bdx-btn"><i class="bi {{ $investor ? 'bi-eye' : 'bi-eye-slash' }}"></i><span>{{ $investor ? $t('Full view') : $t('Investor view') }}</span></a>
                    <a href="{{ $link(['refresh' => 1]) }}" class="bdx-btn is-icon" title="{{ $t('Refresh') }} · {{ $t('Figures as of') }} {{ $asOf->translatedFormat('d M Y, h:i a') }}"><i class="bi bi-arrow-clockwise"></i></a>
                    <button type="button" class="bdx-btn is-icon" data-bd-print title="{{ $t('Print / PDF') }}"><i class="bi bi-printer"></i></button>
                    @includeIf('arowanaassist::launcher')
                </div>
            </div>
            <div class="bdx-slicers">
                <div class="bdx-seg" role="tablist">
                    @foreach (\AppModules\BoardDashboard\Services\BoardFigures::PERIODS as $key => $name)
                        @continue($key === 'custom')
                        <a href="{{ $link(['period' => $key, 'from' => null, 'to' => null]) }}" class="{{ $periodKey === $key ? 'is-on' : '' }}">{{ $t($name) }}</a>
                    @endforeach
                </div>
                <form method="GET" action="{{ route('board-dashboard.index') }}" class="bdx-range {{ $periodKey === 'custom' ? 'is-on' : '' }}" data-bd-custom>
                    <input type="hidden" name="period" value="custom">
                    @if ($investor)<input type="hidden" name="view" value="investor">@endif
                    @if (!empty($sample))<input type="hidden" name="sample" value="1">@endif
                    <i class="bi bi-calendar3"></i>
                    <input type="date" name="from" aria-label="{{ $t('From') }}" value="{{ $periodKey === 'custom' ? $range[0]->toDateString() : '' }}" required>
                    <span>–</span>
                    <input type="date" name="to" aria-label="{{ $t('To') }}" value="{{ $periodKey === 'custom' ? $range[1]->toDateString() : '' }}" required>
                </form>
            </div>
        </div>
    </div>

    @if (!empty($sample))
        <div class="bdx-note-bar"><i class="bi bi-exclamation-diamond"></i><span>{{ $t('These figures are made up to show how the board looks. Nothing is saved.') }}</span><a href="{{ $link(['sample' => null]) }}">{{ $t('Show real figures') }}</a></div>
    @elseif (empty($trends['hasData']))
        <div class="bdx-note-bar"><i class="bi bi-info-circle"></i><span>{{ $t('No invoices or deals yet, so most charts are empty.') }}</span><a href="{{ $link(['sample' => 1]) }}">{{ $t('See the board with sample data') }}</a></div>
    @endif

    {{-- Report pages --}}
    <div class="bdx-tabs" role="tablist">
        @foreach ($tabs as $key => [$name, $icon])
            <button type="button" role="tab" data-bi-tab="{{ $key }}" class="{{ $loop->first ? 'is-on' : '' }}"><i class="bi {{ $icon }}"></i>{{ $t($name) }}</button>
        @endforeach
    </div>

    <section class="bdx-pane is-on" data-bi-pane="overview" data-title="{{ $t('Overview') }}">@include('boarddashboard::partials.overview')</section>
    <section class="bdx-pane" data-bi-pane="money" data-title="{{ $t('Money') }}">@include('boarddashboard::partials.money')</section>
    <section class="bdx-pane" data-bi-pane="sales" data-title="{{ $t('Sales') }}">@include('boarddashboard::partials.sales')</section>
    <section class="bdx-pane" data-bi-pane="people" data-title="{{ $t('Delivery & people') }}">@include('boarddashboard::partials.people')</section>
</div>

@include('boarddashboard::partials.styles')
@include('boarddashboard::partials.engine')
@endsection
