{{-- The permissions of one day, in the attendance details ($userId, $date as Y-m-d). Nothing when there are none. --}}
@php
    use AppModules\TimePermissions\Services\TimePermissions;
    $dayPermissions = rescue(fn () => TimePermissions::between([(int) $userId], $date, $date)[(int) $userId][$date] ?? [], []);
@endphp
@if ($dayPermissions)
    <div class="border rounded p-3 mb-3 f-13" style="background: #f0fdfa; border-color: #99f6e4 !important">
        @foreach ($dayPermissions as $dp)
            <div><i class="fa fa-user-clock mr-1" style="color: #0f766e"></i><b>{{ __('Permission') }}</b>: {{ TimePermissions::hours($dp) }} · {{ __t(TimePermissions::STATUSES[$dp->status][0]) }}@if ($dp->reason) · <span class="text-dark-grey">{{ $dp->reason }}</span>@endif</div>
        @endforeach
    </div>
@endif
