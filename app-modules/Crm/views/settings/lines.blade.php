{{-- Service lines: the questionnaire a lead gets, the Divisions (project types) a won PO becomes, the project-number prefix. --}}
<p class="crm-muted mb-3">{{ __('Each service line has its own lead questionnaire and project number series (ARO-') }}<b>TK</b>{{ __('26-487). A won purchase order creates a Work project of the line\'s Division; with more than one Division, the PO form asks which.') }}</p>
<form id="crm-lines-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.lines') }}')">
    @csrf
    @foreach ($lines as $line)
        @php $m = $line->meta; @endphp
        <div class="crm-card p-3 mb-3 {{ $line->is_active ? '' : 'bg-light' }}">
            <div class="row">
                <div class="col-md-3 col-8 form-group">
                    <label>{{ __('Name') }} <sup>*</sup></label>
                    <input type="text" name="lines[{{ $line->id }}][label]" value="{{ $line->label }}" class="form-control" maxlength="60">
                    <span class="crm-help">{{ __('Key: :v1', ['v1' => $line->value]) }}</span>
                </div>
                <div class="col-md-2 col-4 form-group">
                    <label>{{ __('Prefix') }} <sup>*</sup></label>
                    <input type="text" name="lines[{{ $line->id }}][prefix]" value="{{ $m['prefix'] ?? '' }}" class="form-control text-uppercase" maxlength="3">
                </div>
                <div class="col-md-2 form-group">
                    <label>{{ __('SAC code') }}</label>
                    <input type="text" name="lines[{{ $line->id }}][sac]" value="{{ $m['sac'] ?? '' }}" class="form-control" maxlength="8" inputmode="numeric" placeholder="{{ \AppModules\Crm\Support\TaxCodes::sac() }}">
                    <span class="crm-help">{{ __('On its quotes and invoices') }}</span>
                </div>
                <div class="col-md-5 form-group">
                    <label>{{ __('Divisions (project types)') }}</label>
                    <select name="lines[{{ $line->id }}][project_types][]" class="form-control select-picker" multiple data-actions-box="false" title="--" data-dropup-auto="false">
                        @foreach ($projectTypes as $id => $name)<option value="{{ $id }}" @selected(in_array((int) $id, $m['project_types'] ?? [], true))>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 form-group">
                    <label>{{ __('Default owner of new leads') }}</label>
                    <select name="lines[{{ $line->id }}][owner_id]" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                        <option value="">-- {{ __('Sales Manager queue') }}</option>
                        @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected((int) ($m['owner_id'] ?? 0) === (int) $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 form-group">
                    <label>{{ __('Technical reviewer') }}</label>
                    <select name="lines[{{ $line->id }}][reviewer_id]" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                        <option value="">--</option>
                        @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected((int) ($m['reviewer_id'] ?? 0) === (int) $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-6 form-group">
                    <label>{{ __('Managers of this line') }}</label>
                    <select name="lines[{{ $line->id }}][managers][]" class="form-control select-picker" multiple data-live-search="true" data-size="8" title="--" data-dropup-auto="false">
                        @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected(in_array((int) $s->id, array_map('intval', $m['managers'] ?? []), true))>{{ $s->name }}</option>@endforeach
                    </select>
                    <span class="crm-help">{{ __('They see every lead, deal, tender, PO and project of this line, and outside it only their own team\'s. Empty: managers see everything.') }}</span>
                </div>
                <div class="col-md-6 form-group">
                    <label>{{ __('New leads in turn to') }}</label>
                    <select name="lines[{{ $line->id }}][round_robin][]" class="form-control select-picker" multiple data-live-search="true" data-size="8" title="--" data-dropup-auto="false">
                        @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected(in_array((int) $s->id, array_map('intval', $m['round_robin'] ?? []), true))>{{ $s->name }}</option>@endforeach
                    </select>
                    <span class="crm-help">{{ __('A lead with no account owner goes to the next of these people in turn. Empty: the default owner, else the Sales Manager queue.') }}</span>
                </div>
                <div class="col-md-6 form-group">
                    <label>{{ __('Leads from abroad in turn to') }}</label>
                    <select name="lines[{{ $line->id }}][round_robin_abroad][]" class="form-control select-picker" multiple data-live-search="true" data-size="8" title="--" data-dropup-auto="false">
                        @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected(in_array((int) $s->id, array_map('intval', $m['round_robin_abroad'] ?? []), true))>{{ $s->name }}</option>@endforeach
                    </select>
                    <span class="crm-help">{{ __('For leads outside India. Empty: the list above.') }}</span>
                </div>
                <div class="col-md-2 col-6 form-group">
                    <label>{{ __('Order') }}</label>
                    <input type="number" name="lines[{{ $line->id }}][sort]" value="{{ $line->sort_order }}" class="form-control">
                </div>
                <div class="col-md-2 col-6 form-group">
                    <label>{{ __('On') }}</label>
                    <div><input type="checkbox" name="lines[{{ $line->id }}][active]" value="1" @checked($line->is_active) style="width: 18px; height: 18px; margin-top: 10px"></div>
                </div>
            </div>
        </div>
    @endforeach

    <div class="crm-section">{{ __('Add a service line') }}</div>
    <div class="row">
        <div class="col-md-3 col-8 form-group"><label>{{ __('Name') }}</label><input type="text" name="new[label]" class="form-control" maxlength="60" placeholder="{{ __('e.g. Scan to BIM') }}"></div>
        <div class="col-md-2 col-4 form-group"><label>{{ __('Prefix') }}</label><input type="text" name="new[prefix]" class="form-control text-uppercase" maxlength="3" placeholder="SB"></div>
        <div class="col-md-2 form-group"><label>{{ __('SAC code') }}</label><input type="text" name="new[sac]" class="form-control" maxlength="8" inputmode="numeric" placeholder="{{ \AppModules\Crm\Support\TaxCodes::sac() }}"></div>
        <div class="col-md-5 form-group">
            <label>{{ __('Divisions (project types)') }}</label>
            <select name="new[project_types][]" class="form-control select-picker" multiple title="--" data-dropup-auto="false">
                @foreach ($projectTypes as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
</form>
<script>$(function () { $('#crm-lines-form .select-picker').selectpicker(); });</script>
