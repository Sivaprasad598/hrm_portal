{{-- Rows of the shift change log ($rows; $who: also whose shift it is). --}}
@php
    $fmt = company()->date_format;
    $tz = company()->timezone;
    $on = fn ($d) => \Carbon\Carbon::parse($d)->translatedFormat($fmt);
@endphp
<div class="table-responsive"><table class="crm-table">
    <thead><tr>@if ($who)<th>{{ __('Employee') }}</th>@endif<th>{{ __('Days') }}</th><th>{{ __('Change') }}</th><th>{{ __('How') }}</th><th>{{ __('Changed by') }}</th><th>{{ __('When') }}</th></tr></thead>
    <tbody>
        @forelse ($rows as $c)
            <tr>
                @if ($who)<td><a href="{{ route('attendances.by_member', ['user_id' => $c->user_id, 'month' => substr($c->date_from, 0, 7)]) }}" class="text-dark f-w-500">{{ $c->name }}</a><div class="crm-muted">{{ $c->code }}</div></td>@endif
                <td class="text-nowrap">{{ $on($c->date_from) }}@if (!$c->date_to) <div class="crm-muted">{{ __('from then on') }}</div>@elseif ($c->date_to !== $c->date_from) – {{ $on($c->date_to) }}@endif</td>
                <td>{{ $c->old_shift ?: '--' }} → <b>{{ $c->new_shift ?: '--' }}</b>@if ($c->note)<div class="crm-muted">{{ $c->note }}</div>@endif</td>
                <td>{{ __t(\AppModules\Shifts\Services\ShiftMonth::KINDS[$c->kind] ?? $c->kind) }}</td>
                <td>{{ $c->by_name ?: __('System') }}</td>
                <td class="text-nowrap">{{ \Carbon\Carbon::parse($c->created_at)->timezone($tz)->translatedFormat($fmt . ' ' . company()->time_format) }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $who ? 6 : 5 }}" class="crm-muted text-center">{{ __('No shift changes logged yet. Every change from now on shows here.') }}</td></tr>
        @endforelse
    </tbody>
</table></div>
