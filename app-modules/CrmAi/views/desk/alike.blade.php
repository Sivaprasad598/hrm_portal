{{-- Look-alikes (phase 5): records that seem to be the same company or person. Needs $alike. Opening and merging is by hand. --}}
@php
    $open = fn ($x) => $x['type'] === 'lead' ? route('crm.leads.show', $x['id']) : route('crm.accounts.show', $x['id']);
@endphp
<p class="crm-muted f-13">{{ __('Accounts, leads and contacts that look like the same company or person. Open both, and keep one: move the work and switch the other off.') }}</p>
<div class="table-responsive">
    <table class="crm-table">
        <thead><tr><th>{{ __('Kind') }}</th><th>{{ __('Why') }}</th><th>{{ __('This') }}</th><th>{{ __('Looks like') }}</th></tr></thead>
        <tbody>
            @forelse ($alike as $p)
                <tr>
                    <td class="text-nowrap">{{ __($p['kind']) }}</td>
                    <td class="text-nowrap">{{ __($p['why']) }}</td>
                    @foreach (['a', 'b'] as $s)
                        <td><a href="{{ $open($p[$s]) }}" class="openRightModal f-w-500">{{ $p[$s]['title'] ?: '--' }}</a>@if ($p[$s]['sub'])<div class="crm-muted f-12">{{ $p[$s]['sub'] }}</div>@endif</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="4" class="crm-muted">{{ __('Nothing looks doubled.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
