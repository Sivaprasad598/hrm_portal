{{-- The list as it is filtered now, as Excel or CSV (SRS 6.7). The page's own index answers ?format=xlsx|csv. Pass class for another look. --}}
@php
    $file = fn ($format) => url()->current() . '?' . http_build_query(array_filter(request()->except(['page', 'per_page', 'format'])) + ['format' => $format]);
    $class ??= 'btn btn-secondary rounded f-14';
@endphp
<a href="{{ $file('xlsx') }}" class="{{ $class }} no-swap" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
<a href="{{ $file('csv') }}" class="{{ $class }} no-swap" download>CSV</a>
