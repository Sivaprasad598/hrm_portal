{{-- The link, ready to copy; below it whether to email it. An email only goes when that is pressed. --}}
<div class="crm-note mb-3"><i class="fa fa-check-circle text-success mr-1"></i>{{ $form->sent_at ? __('The email was sent to :email.', ['email' => $form->email]) : __('The link is ready. Nothing has been emailed yet.') }}</div>
<label class="f-13 text-dark-grey mb-1">{{ __('Link for :v1', ['v1' => $form->name]) }}</label>
<div class="d-flex" style="gap: 8px">
    <input type="text" class="form-control f-13" readonly value="{{ $url }}" onclick="this.select()" aria-label="{{ __('Link for :v1', ['v1' => $form->name]) }}">
    <button type="button" class="btn btn-secondary text-nowrap" data-copy-link="{{ $url }}"><i class="fa fa-copy mr-1"></i>{{ __('Copy link') }}</button>
</div>
<p class="f-12 text-dark-grey mt-2 mb-0">{{ __('Works until :v1. The link opens their form, so give it only to them.', ['v1' => $form->expires_at->tz(company()->timezone)->format(company()->date_format)]) }}</p>
@if ($form->send_error)
    <div class="crm-warn mt-3"><b>{{ __('Not emailed') }}:</b> {{ __m($form->send_error) }} {{ __('You can still copy the link and share it yourself.') }}</div>
@endif
@unless ($form->sent_at)
    <div class="mt-3 pt-3 border-top-grey">
        <p class="f-14 mb-2">{{ __('Email this link to :email?', ['email' => $form->email]) }}</p>
        <button type="button" class="btn btn-primary" data-jf-email="{{ route('joining-forms.email', $form->id) }}"><i class="fa fa-paper-plane mr-1"></i>{{ __('Yes, send the email') }}</button>
        <span class="crm-muted ml-2">{{ __('Or close this and share the link yourself.') }}</span>
    </div>
@endunless
