{{-- On a candidate who accepted the offer: send the joining form, filled with what recruitment has --}}
@if (!$candidate->user_id && \AppModules\JoiningForms\Services\JoiningForms::can() && $candidate->applications()->where('stage', 'offer_accepted')->exists())
    @php $jfSent = \AppModules\JoiningForms\Models\JoiningForm::where('candidate_id', $candidate->id)->whereNull('cancelled_at')->latest('id')->first(); @endphp
    @if ($jfSent && in_array($jfSent->status(), ['submitted', 'sent', 'opened', 'returned', 'not_sent'], true))
        <a href="{{ route('joining-forms.show', $jfSent->id) }}" class="btn btn-secondary rounded f-14 openRightModal ml-1"><i class="fa fa-id-badge mr-1"></i>{{ __('Joining form') }}: {{ __t(\AppModules\JoiningForms\Models\JoiningForm::STATUSES[$jfSent->status()][0]) }}</a>
    @else
        <a href="{{ route('joining-forms.create', ['candidate' => $candidate->id]) }}" class="btn btn-secondary rounded f-14 openRightModal ml-1"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send Joining Form') }}</a>
    @endif
@endif
