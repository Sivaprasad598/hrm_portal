@include('crm::partials.styles')
{{-- A contact left: who takes their place on the open opportunities and projects (SRS 4.9). --}}
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ __(':v1 left :v2', ['v1' => $contact->contact_name, 'v2' => $contact->company_name]) }}</h4></div>
    @if (!$work)
        <div class="crm-note">{{ __('Nothing open names this person.') }}</div>
    @elseif ($others->isEmpty())
        <div class="crm-warn mb-3">{{ __('The account has no other contact. Add one first.') }}</div>
        <a href="{{ route('crm.people.create', ['account' => $contact->user_id]) }}" class="btn btn-primary" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Add contact') }}</a>
    @else
        <p class="crm-muted">{{ __('Choose who takes over. What you leave empty stays as it is.') }}</p>
        <form id="crm-replace-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.people.replace.save', $contact->id) }}')">
            @csrf
            <fieldset @disabled(!$canEdit)>
                @foreach ($work as $w)
                    <div class="row align-items-center mb-2">
                        <div class="col-md-7"><span class="f-w-500">{{ $w['label'] }}</span><div class="crm-muted">{{ __t($w['role']) }}</div></div>
                        <div class="col-md-5"><select name="to[{{ $w['what'] }}-{{ $w['id'] }}-{{ $w['field'] }}]" class="form-control"><option value="">--</option>
                            @foreach ($others as $o)<option value="{{ $o->id }}" @selected($others->count() === 1)>{{ $o->contact_name }}{{ $o->title ? ' · ' . $o->title : '' }}</option>@endforeach</select></div>
                    </div>
                @endforeach
            </fieldset>
            @if ($canEdit)<div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>@endif
        </form>
    @endif
</div>
