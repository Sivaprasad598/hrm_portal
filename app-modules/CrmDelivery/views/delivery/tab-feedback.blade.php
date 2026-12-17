{{-- The client's feedback: the link to send, or what they said on the phone. --}}
@if (!$feedbackRow)
    <x-cards.no-record icon="star" message="{{ __('Feedback is asked when the project is completed.') }}" />
@elseif ($feedbackRow->rating)
    <div class="crm-card p-3">
        <div class="dl-stars" aria-label="{{ $feedbackRow->rating }} / 5">@for ($i = 1; $i <= 5; $i++)<i class="fa fa-star {{ $i <= $feedbackRow->rating ? 'on' : '' }}"></i>@endfor</div>
        <div class="f-14 mt-2" style="white-space: pre-line">{{ $feedbackRow->comments ?: __('No comment.') }}</div>
        <div class="crm-muted mt-2">{{ $feedbackRow->given_by }} · {{ $d($feedbackRow->given_at) }} · {{ $feedbackRow->recorded_by ? __('recorded by us') : __('filled in by the client') }}</div>
    </div>
@else
    @php $link = route('project-feedback.show', $feedbackRow->token); @endphp
    <div class="crm-card p-3 mb-3">
        <div class="crm-section mt-0">{{ __('Ask the client') }}</div>
        <p class="crm-muted">{{ __('Send this link: the client gives 1 to 5 stars and a comment, without logging in.') }}</p>
        <div class="d-flex flex-wrap" style="gap: 8px"><input type="text" readonly class="form-control f-13" id="dl-link" style="flex: 1 1 260px; height: 38px" value="{{ $link }}">
            <button type="button" class="btn btn-primary btn-sm" onclick="navigator.clipboard ? navigator.clipboard.writeText($('#dl-link').val()) : ($('#dl-link')[0].select(), document.execCommand('copy')); $(this).text(@js(__('Copied')))">{{ __('Copy link') }}</button></div>
    </div>
    <form id="dl-feedback" class="crm-form crm-card p-3" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.feedback', $p->id) }}')">
        @csrf
        <div class="crm-section mt-0">{{ __('Or record it here') }}</div>
        <div class="form-group"><label>{{ __('Rating') }} <sup>*</sup></label><div class="dl-rate">@for ($i = 1; $i <= 5; $i++)<label><input type="radio" name="rating" value="{{ $i }}"><span>{{ $i }}</span></label>@endfor</div></div>
        <div class="form-group"><label>{{ __('Given by') }} <sup>*</sup></label><input type="text" name="given_by" class="form-control" maxlength="120" value="{{ $p->cpm_name }}"></div>
        <div class="form-group"><label>{{ __('Comments') }}</label><textarea name="comments" class="form-control" rows="3" maxlength="3000"></textarea></div>
        <button type="submit" class="btn btn-primary btn-sm">{{ __('Save feedback') }}</button>
    </form>
@endif
