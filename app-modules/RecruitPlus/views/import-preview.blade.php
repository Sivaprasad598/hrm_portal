@php
    $bad = count(array_filter($rows, fn ($r) => $r['error']));
    $known = count(array_filter($rows, fn ($r) => $r['existing']));
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
<p class="f-14 mb-2">{{ __(':v1 candidate(s) read · :v2 already in the talent pool · :v3 cannot be imported', ['v1' => count($rows), 'v2' => $known, 'v3' => $bad]) }}</p>
<p class="f-13 text-dark-grey">{{ __('For someone already in the talent pool, the resume is added and only the empty details are filled.') }}</p>
<div class="table-responsive border rounded" style="max-height: 55vh; overflow: auto">
    <table class="table table-sm f-13 mb-0">
        <thead>
            <tr>
                <th><input type="checkbox" id="rp-all" checked aria-label="{{ __('All') }}"></th>
                <th>{{ __('Candidate') }}</th>
                <th>{{ __('Position') }}</th>
                <th>{{ __('Resume') }}</th>
                <th>{{ __('Result') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr>
                    <td><input type="checkbox" class="rp-tick" value="{{ $i }}" @checked($row['ticked']) @disabled($row['error']) aria-label="{{ $row['name'] ?: $i + 1 }}"></td>
                    <td>
                        <div class="font-weight-600">{{ $i + 1 }}. {{ $row['name'] ?: __('Unknown candidate') }}</div>
                        <div class="f-12 text-dark-grey">{{ implode(' · ', array_filter([$row['email'] ?? $row['bad_email'] ?? null, $row['mobile'] ?? null,
                            isset($row['total_experience']) ? $num($row['total_experience']) . ' ' . __('yrs') : null, $row['current_location'] ?? null])) }}</div>
                    </td>
                    <td>
                        @if ($row['position_found'])
                            {{ $row['position_found']->title }}
                        @else
                            <span class="text-warning">{{ __('Unassigned') }}</span>
                            @if (!empty($row['position']))<div class="f-12 text-dark-grey">{{ __('Not an open position: :v1', ['v1' => $row['position']]) }}</div>@endif
                        @endif
                    </td>
                    <td class="text-break">{{ $row['resume']['name'] ?? '--' }}
                        @if ($row['only_resume'] && !$row['ticked'] && !$row['error'])<div class="f-12 text-warning">{{ __('Fits no row of the sheet') }}</div>@endif</td>
                    <td>
                        @if ($row['error'])
                            <span class="text-danger"><i class="fa fa-times-circle mr-1"></i>{{ __m($row['error']) }}</span>
                        @elseif ($row['existing'])
                            <i class="fa fa-user-check mr-1"></i>{{ __('Added to :v1', ['v1' => $row['existing']]) }}
                        @else
                            <i class="fa fa-user-plus mr-1"></i>{{ __('New candidate') }}
                            @if ($row['warning'])<div class="f-12 text-warning">{{ __m($row['warning']) }}</div>@endif
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
