{{-- The headline of a baseline comparison (Schedule::compare): deadline, last due date, scope, work, done. --}}
@php
    $dd = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '—';
    $shift = function ($days) {
        if ($days === null || $days === 0) { return '<span class="text-dark-grey">same</span>'; }
        return $days > 0 ? '<span class="ws-later">+' . $days . ' ' . ($days === 1 ? 'day' : 'days') . '</span>' : '<span class="ws-earlier">' . $days . ' ' . ($days === -1 ? 'day' : 'days') . '</span>';
    };
    $chg = function ($was, $now, $suffix = '') use ($num) {
        $diff = round($now - $was, 2);
        if (abs($diff) < 0.0001) { return '<span class="text-dark-grey">same</span>'; }
        return '<span class="' . ($diff > 0 ? 'ws-later' : 'ws-earlier') . '">' . ($diff > 0 ? '+' : '−') . $num(abs($diff)) . $suffix . '</span>';
    };
@endphp
<div class="f-12 text-dark-grey mb-2">"{{ $baseline->name }}{{ __('" · saved') }} {{ \Carbon\Carbon::parse($baseline->created_at)->translatedFormat($fmt) }}{{ $baseline->by_name ? ' by ' . $baseline->by_name : '' }}</div>
<div class="table-responsive">
    <table class="ws-diff">
        <thead><tr><th></th><th>{{ __('Baseline') }}</th><th>{{ __('Now') }}</th><th class="num">{{ __('Change') }}</th></tr></thead>
        <tbody>
            <tr><td>{{ __('Deadline') }}</td><td>{{ $dd($compare['deadline']['was']) }}</td><td>{{ $dd($compare['deadline']['now']) }}</td><td class="num">{!! $shift($compare['deadline']['days']) !!}</td></tr>
            <tr><td>{{ __('Last work due') }}</td><td>{{ $dd($compare['end']['was']) }}</td><td>{{ $dd($compare['end']['now']) }}</td><td class="num">{!! $shift($compare['end']['days']) !!}</td></tr>
            @if ($compare['units']['was'] > 0 || $compare['units']['now'] > 0)
                <tr><td>{{ __('Quantity (:v1)', ['v1' => $t['unit']]) }}</td><td>{{ $num($compare['units']['was']) }}</td><td>{{ $num($compare['units']['now']) }}</td><td class="num">{!! $chg($compare['units']['was'], $compare['units']['now']) !!}</td></tr>
            @endif
            <tr><td>{{ __('Estimated hours') }}</td><td>{{ $num($compare['hours']['was']) }}</td><td>{{ $num($compare['hours']['now']) }}</td><td class="num">{!! $chg($compare['hours']['was'], $compare['hours']['now'], ' h') !!}</td></tr>
            <tr><td>{{ __('Work items and tasks') }}</td><td>{{ $compare['items']['was'] }}</td><td>{{ $compare['items']['now'] }}</td><td class="num">{!! $chg($compare['items']['was'], $compare['items']['now']) !!}</td></tr>
            <tr><td>{{ __('Done') }}</td><td>{{ $compare['pct']['was'] }}%</td><td>{{ $compare['pct']['now'] }}%</td><td class="num">{{ $compare['pct']['now'] - $compare['pct']['was'] >= 0 ? '+' : '' }}{{ $compare['pct']['now'] - $compare['pct']['was'] }} {{ __('pts') }}</td></tr>
        </tbody>
    </table>
</div>
<div class="ws-icons mt-2">
    <span class="{{ $compare['later'] ? 'is-bad' : '' }}"><i class="fa fa-arrow-right mr-1"></i>{{ __(':v1 due later', ['v1' => $compare['later']]) }}</span>
    <span><i class="fa fa-arrow-left mr-1"></i>{{ __(':v1 due earlier', ['v1' => $compare['earlier']]) }}</span>
    <span><i class="fa fa-plus mr-1"></i>{{ count($compare['added']) }} {{ __('added') }}</span>
    <span><i class="fa fa-minus mr-1"></i>{{ count($compare['removed']) }} {{ __('removed') }}</span>
</div>
