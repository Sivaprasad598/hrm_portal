{{-- Dashboard: permission requests waiting for HR (nothing when there are none). --}}
@php $permissionsWaiting = rescue(fn () => \AppModules\TimePermissions\Services\TimePermissions::waiting(), collect()); @endphp
@if ($permissionsWaiting->isNotEmpty())
    <div class="pd-card mb-3" style="height: auto">
        <div class="pd-head">{{ __('Permission Requests') }} <span class="pd-pill pending">{{ __(':v1 to decide', ['v1' => $permissionsWaiting->count()]) }}</span></div>
        <ul class="pd-list">
            @foreach ($permissionsWaiting->take(4) as $pw)
                <li><span><strong>{{ $pw->name }}</strong> · {{ \Carbon\Carbon::parse($pw->date)->translatedFormat('d M') }} · {{ \AppModules\TimePermissions\Services\TimePermissions::hours($pw) }}</span>
                    <a href="{{ route('time-permissions.index', ['open' => $pw->id]) }}" class="pd-act">{{ __('Review') }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
