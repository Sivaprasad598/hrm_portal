@php
    $labels = [
        'sent' => 'Sent to the candidate',
        'accepted' => 'Accepted by the candidate',
        'declined' => 'Declined by the candidate',
        'withdrawn' => 'Withdrawn by us',
    ];
    $fmt = company()->date_format;
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="respond-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Offer :v1', ['v1' => $offer->reference_no]) }}</h4>
                <div class="p-20">
                    <p class="f-14">{{ $offer->application->candidate->name }} · {{ $offer->designation?->name }} · CTC {{ number_format($offer->annual_ctc) }} / {{ __('year') }}
                        · {{ __('joining') }} {{ $offer->joining_date->format($fmt) }} {!! $offer->statusBadge() !!}
                        @if ($ref = $offer->application->candidate->referrerLabel())<br><span class="f-13 text-dark-grey"><i class="fa fa-user-friends mr-1"></i>{{ __('Referred by :v1', ['v1' => $ref]) }}</span>@endif</p>

                    <x-forms.select fieldId="status" :fieldLabel="__('The offer is now')" fieldName="status" :fieldRequired="true">
                        @foreach ($choices as $choice)
                            <option value="{{ $choice }}" @selected($preset === $choice)>{{ $labels[$choice] }}</option>
                        @endforeach
                    </x-forms.select>

                    <div id="proof-box" class="d-none">
                        <div class="form-group my-3">
                            <label class="f-14 text-dark-grey" for="signed_file">{{ __('Signed offer (PDF or photo)') }}</label>
                            <input type="file" name="signed_file" id="signed_file" class="form-control-file f-14" accept=".pdf,.jpg,.jpeg,.png">
                            <small class="text-muted">{{ __('Kept as the proof of acceptance and copied into the employee\'s documents when they join.') }}
                                {{ __('Without it, note below how the candidate accepted.') }}</small>
                        </div>
                    </div>

                    {{-- Sent: the candidate can be emailed the offer with a link to accept or decline it online --}}
                    <div id="email-box" class="d-none">
                        @if ($offer->application->candidate->email)
                            <div class="rc-form-intro mt-3 mb-0">
                                <x-forms.checkbox fieldId="email_offer" fieldName="email_offer" fieldValue="1" :checked="true"
                                    :fieldLabel="__('Email the offer to :v1 with a link to accept or decline it online', ['v1' => $offer->application->candidate->email])" />
                                <small class="rc-help">{{ __('Their answer is recorded on its own (with the time and their typed name as proof), the card moves, and you are notified.') }}</small>
                            </div>
                        @else
                            <small class="text-warning d-block mt-3">{{ __('No email on file: the candidate cannot answer online. Record their answer here when it comes.') }}</small>
                        @endif
                    </div>

                    <x-forms.textarea fieldId="response_note" :fieldLabel="__('Note')" fieldName="response_note"
                        :fieldPlaceholder="__('e.g. Sent by email on 3 Nov · Accepted by reply email · Declined: took another offer')" />
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="save-respond" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-secondary id="cancel-respond">@lang('app.cancel')</x-forms.button-secondary>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>

@include('recruitment.partials.submit-js')

<script>
    $(function () {
        function sync() {
            $('#proof-box').toggleClass('d-none', $('#status').val() !== 'accepted');
            $('#email-box').toggleClass('d-none', $('#status').val() !== 'sent');
        }
        $('#status').on('change', sync);
        sync();

        $('#save-respond').on('click', function () { recruitSubmit('respond-form', '{{ route('job-offers.respond', $offer->id) }}', 'save-respond'); });
        $('#cancel-respond').on('click', function () { recruitClose('{{ route('candidates.show', $offer->application->candidate_id) }}'); });
        init(RIGHT_MODAL);
    });
</script>
