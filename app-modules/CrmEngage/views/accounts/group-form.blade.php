@include('crm::partials.styles')
@php $url = $group->id ? route('crm.groups.update', $group->id) : route('crm.groups.store'); @endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $group->id ? __('Edit group') : __('Add group') }}</h4></div>
    <form id="eg-group-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ $url }}')">
        @csrf
        @if ($group->id)<input type="hidden" name="_method" value="PUT">@endif
        <div class="form-group">
            <label for="gr-name">{{ __('Group name') }} <sup>*</sup></label>
            <input type="text" name="name" id="gr-name" class="form-control" maxlength="150" value="{{ $group->name }}" placeholder="{{ __('e.g. Tata Projects group') }}">
        </div>
        <div class="form-group">
            <label for="gr-notes">{{ __('Notes') }}</label>
            <input type="text" name="notes" id="gr-notes" class="form-control" maxlength="500" value="{{ $group->notes }}">
        </div>
        <div class="form-group">
            <label for="gr-members">{{ __('Accounts in the group') }}</label>
            <select name="members[]" id="gr-members" class="form-control select-picker" multiple data-live-search="true" data-size="10" data-actions-box="false" title="{{ __('Choose accounts') }}">
                @foreach ($accounts as $a)
                    <option value="{{ $a->user_id }}" @selected(in_array($a->user_id, $members)) @if ($a->crm_group_id && $a->crm_group_id != $group->id) data-subtext="in another group" @endif>
                        {{ $a->company_name }}{{ $a->client_code ? ' (' . $a->client_code . ')' : '' }}</option>
                @endforeach
            </select>
            <span class="crm-help">{{ __('An account belongs to one group; choosing it here moves it from its other group.') }}</span>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
    </form>
</div>
<script>$(function () { $('#gr-members').selectpicker(); });</script>
