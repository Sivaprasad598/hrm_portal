{{-- The audit trail of a CRM record. Needs $history and $labels (field => words). --}}
@php
    $fmt = company()->date_format . ' H:i';
    $events = ['file_added' => 'File added', 'file_removed' => 'File removed', 'approval_requested' => 'Approval asked', 'approval_given' => 'Approved',
        'approval_rejected' => 'Rejected', 'created' => 'Created'];
    $users = \Illuminate\Support\Facades\DB::table('users')->whereIn('id', $history->whereIn('field', ['account_owner_id', 'owner_id', 'relationship_owner_id'])->flatMap(fn ($h) => [$h->old_value, $h->new_value])->filter()->unique())->pluck('name', 'id');
    $show = function ($h, $value) use ($users) {
        if ($value === null || $value === '') { return '--'; }
        return in_array($h->field, ['account_owner_id', 'owner_id', 'relationship_owner_id'], true) ? ($users[$value] ?? '#' . $value) : $value;
    };
@endphp
@if ($history->isEmpty())
    <x-cards.no-record icon="history" message="{{ __('No changes recorded yet.') }}" />
@else
    <div class="crm-card table-responsive">
        <table class="crm-table">
            <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('What') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th></tr></thead>
            <tbody>
                @foreach ($history as $h)
                    <tr>
                        <td class="crm-muted text-nowrap">{{ \Carbon\Carbon::parse($h->created_at)->timezone(company()->timezone)->translatedFormat($fmt) }}</td>
                        <td>{{ $h->user_name ?: '--' }}</td>
                        @if (isset($events[$h->field]))
                            <td colspan="3">{{ $events[$h->field] }}{{ $h->note ? ': ' . $h->note : '' }}</td>
                        @else
                            <td>{{ __t($labels[$h->field] ?? $h->field) }}</td>
                            <td class="crm-muted">{{ $show($h, $h->old_value) }}</td>
                            <td>{{ $show($h, $h->new_value) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
