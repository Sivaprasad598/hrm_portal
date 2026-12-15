{{-- One list at a time: rename, reorder, switch on / off; add a new option. Options are never deleted. --}}
<div class="row">
    <div class="col-lg-3 mb-3">
        <div class="list-group">
            @foreach ($lists as $key => [$title, $about])
                <a href="{{ route('crm.settings.index', ['tab' => 'lists', 'list' => $key]) }}"
                   class="list-group-item list-group-item-action f-14 {{ $list === $key ? 'active' : '' }}">{{ __t($title) }}</a>
            @endforeach
        </div>
    </div>
    <div class="col-lg-9">
        <h6 class="f-16 font-weight-600 mb-1">{{ __t($lists[$list][0]) }}</h6>
        <p class="crm-muted mb-3">{{ __(':v1 Switch an option off to stop offering it; records that use it keep it.', ['v1' => __t($lists[$list][1])]) }}</p>

        <form id="crm-list-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.list', $list) }}')">
            @csrf
            <div class="crm-card table-responsive mb-3">
                <table class="crm-table">
                    <thead><tr><th style="width: 70px">{{ __('Order') }}</th><th>{{ __('Name') }}</th><th>{{ $coded ? __('Code') : __('Key') }}</th>@if ($used)<th>{{ __('Accounts') }}</th>@endif<th style="width: 70px">{{ __('On') }}</th></tr></thead>
                    <tbody>
                        @foreach ($options as $o)
                            <tr class="{{ $o->is_active ? '' : 'text-muted' }}">
                                <td><input type="number" name="options[{{ $o->id }}][sort]" value="{{ $o->sort_order }}" class="form-control form-control-sm" style="height: 34px !important; width: 64px"></td>
                                <td><input type="text" name="options[{{ $o->id }}][label]" value="{{ $o->label }}" maxlength="191" class="form-control form-control-sm" style="height: 34px !important"></td>
                                <td><span class="crm-code">{{ $o->value }}</span>@if ($o->is_system)<span class="crm-muted ml-1" title="{{ __('The system relies on this option') }}">{{ __('· system') }}</span>@endif</td>
                                @if ($used)<td class="crm-muted">{{ $used[$o->value] ?? 0 }}</td>@endif
                                <td><input type="checkbox" name="options[{{ $o->id }}][active]" value="1" @checked($o->is_active) style="width: 18px; height: 18px"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="crm-section">{{ __('Add an option') }}</div>
            <div class="row">
                <div class="col-md-{{ $coded ? 6 : 8 }} form-group">
                    <label for="new_label">{{ __('Name') }}</label>
                    <input type="text" name="new_label" id="new_label" class="form-control" maxlength="191" placeholder="{{ __('Leave empty to only save the changes above') }}">
                </div>
                @if ($coded)
                    <div class="col-md-6 form-group">
                        <label for="new_value">{{ __t(explode(':', $coded[1])[0]) }}</label>
                        <input type="text" name="new_value" id="new_value" class="form-control" maxlength="5">
                        <span class="crm-help">{{ __t($coded[1]) }}</span>
                    </div>
                @endif
            </div>
            <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
        </form>
    </div>
</div>
