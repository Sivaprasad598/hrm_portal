{{-- On a position's page: its public link, one for each place it is posted, so the candidate's source is known --}}
@php
    $careersOn = \App\Models\RecruitSetting::forCompany(company()->id)->careers_enabled;
    $closed = $position->status !== 'open' || ($position->closing_date && $position->closing_date->toDateString() < now(company()->timezone)->toDateString());
    $link = route('careers.show', $position->code);
@endphp
@if ($careersOn && !$closed)
    <div class="mt-3 pt-3 border-top">
        <h6 class="f-13 font-weight-600 text-dark-grey mb-2"><i class="fa fa-share-alt mr-1"></i>{{ __('Share this position') }}</h6>
        <div class="d-flex flex-wrap align-items-center" style="gap: 8px">
            <a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="fa fa-external-link-alt mr-1"></i>{{ __('Open the page') }}</a>
            @foreach (['' => __('Copy link'), 'linkedin' => __('Copy for LinkedIn'), 'naukri' => __('Copy for Naukri'), 'indeed' => __('Copy for Indeed')] as $src => $label)
                <button type="button" class="btn btn-sm btn-outline-secondary rp-copy" data-link="{{ $link . ($src ? '?src=' . $src : '') }}"><i class="fa fa-copy mr-1"></i>{{ $label }}</button>
            @endforeach
        </div>
        <p class="f-12 text-dark-grey mt-2 mb-0">{{ __('Anyone with the link can see this position and apply. The link for each place records where the candidate came from.') }}</p>
    </div>
    <script>
        document.querySelectorAll('.rp-copy').forEach(function (b) {
            b.addEventListener('click', function () {
                // a plain http address has no clipboard: the old way
                var box = document.createElement('textarea');
                box.value = b.dataset.link;
                box.style.position = 'fixed';
                box.style.opacity = '0';
                document.body.appendChild(box);
                box.select();
                document.execCommand('copy');
                box.remove();
                var old = b.innerHTML;
                b.textContent = @js(__('Copied'));
                setTimeout(function () { b.innerHTML = old; }, 1500);
            });
        });
    </script>
@elseif ($canSettings && !$careersOn)
    <p class="f-12 text-dark-grey mt-3 mb-0"><i class="fa fa-share-alt mr-1"></i>{{ __('To share this position as a web page, switch the careers page on in') }}
        <a href="{{ route('recruitment-settings.index') }}#careers-page">{{ __('Recruitment Settings') }}</a>.</p>
@endif
