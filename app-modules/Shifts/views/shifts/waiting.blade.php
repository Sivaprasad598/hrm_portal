{{-- Dashboard: shift change requests waiting for this person (nothing when there are none). --}}
@php $shiftWaiting = rescue(fn () => \AppModules\Shifts\Services\ShiftRequests::waitingFor(), collect()); @endphp
@if ($shiftWaiting->isNotEmpty())
    <div class="pd-card mb-3" style="height: auto">
        <div class="pd-head">{{ __('Shift change requests') }} <span class="pd-pill pending">{{ __(':v1 to decide', ['v1' => $shiftWaiting->count()]) }}</span></div>
        <ul class="pd-list">
            @foreach ($shiftWaiting->take(4) as $sw)
                <li><span><strong>{{ $sw->name }}</strong> · {{ $sw->shift_name }} · {{ \AppModules\Shifts\Services\ShiftRequests::when($sw) }}</span>
                    <a href="{{ route('shift-requests.index', ['open' => $sw->id]) }}" class="pd-act">{{ __('Review') }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
@include('timepermissions::waiting')
