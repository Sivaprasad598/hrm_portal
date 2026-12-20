{{-- Shift Requests: requests and the log. One employee's month is Attendance by Member. --}}
<div class="crm-tabs">
    @foreach (['shift-requests.index' => __('Requests'), 'shift-requests.changes' => __('Change history')] as $tabRoute => $tabLabel)
        <a href="{{ route($tabRoute, \App\Services\Access\HrTeam::carry()) }}" class="{{ request()->routeIs($tabRoute) ? 'is-active' : '' }}">{{ $tabLabel }}</a>
    @endforeach
</div>
