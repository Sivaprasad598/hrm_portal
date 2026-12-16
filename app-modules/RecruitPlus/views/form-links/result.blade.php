{{-- After sending: each email, whether it went, and its link --}}
@foreach ($made as $link)
    <div class="d-flex justify-content-between align-items-center border-bottom py-2 f-14">
        <div class="mr-3" style="min-width: 0; overflow-wrap: anywhere">
            {{ $link->email }}
            @if ($link->send_error)
                <div class="f-12 text-danger">{{ __('Not emailed') }}: {{ __m($link->send_error) }}</div>
            @else
                <div class="f-12 text-success">{{ __('Sent') }}</div>
            @endif
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" data-copy-link="{{ $formLinks->url($link) }}"><i class="fa fa-copy mr-1"></i>{{ __('Copy link') }}</button>
    </div>
@endforeach
