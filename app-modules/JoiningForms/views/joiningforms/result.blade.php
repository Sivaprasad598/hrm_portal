{{-- After sending: whether the email went, and the link --}}
<div class="{{ $form->send_error ? 'crm-warn' : 'crm-note' }} mb-3">
    @if ($form->send_error)
        <b>{{ __('Not emailed') }}:</b> {{ __m($form->send_error) }}
    @else
        <i class="fa fa-check-circle text-success mr-1"></i>{{ __('The email was sent to :email.', ['email' => $form->email]) }}
    @endif
</div>
<label class="f-13 text-dark-grey mb-1">{{ __('Link for :v1', ['v1' => $form->name]) }}</label>
<div class="d-flex" style="gap: 8px">
    <input type="text" class="form-control f-13" readonly value="{{ $url }}" onclick="this.select()">
    <button type="button" class="btn btn-secondary text-nowrap" data-copy-link="{{ $url }}"><i class="fa fa-copy mr-1"></i>{{ __('Copy link') }}</button>
</div>
<p class="f-12 text-dark-grey mt-2 mb-0">{{ __('Works until :v1. The link opens their form, so give it only to them.', ['v1' => $form->expires_at->tz(company()->timezone)->format(company()->date_format)]) }}</p>
