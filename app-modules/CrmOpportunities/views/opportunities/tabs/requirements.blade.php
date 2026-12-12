@php use AppModules\CrmOpportunities\Services\Opportunities; use AppModules\CrmLeads\Services\Questionnaire; use AppModules\Crm\Support\Options; $missing = Opportunities::missingGateAnswers($o); @endphp
{{-- The requirement answers: copied from the lead, editable here. "needed" questions must be answered before Solve. --}}
@if ($missing && $o->stage === 'discover')<div class="op-banner is-warn"><i class="fa fa-list-alt"></i><span>{{ __('Needed before Solve: :v1.', ['v1' => implode(', ', $missing)]) }}</span></div>@endif
@php $all = Questionnaire::all(); $show = $o->service_line === 'multiple' ? ($lines ?: []) : $lines; @endphp
@if (!$show && $o->service_line !== 'multiple')
    <p class="crm-muted">{{ __('No questionnaire for this service line.') }}</p>
@else
    <form id="op-answers" class="crm-form" onsubmit="event.preventDefault(); opSubmit(this, '{{ route('crm.opportunities.answers', $o->id) }}')">
        @csrf
        @if ($o->service_line === 'multiple')
            <div class="form-group"><label>{{ __('Service lines asked about') }}</label><div class="d-flex flex-wrap" style="gap: 14px">
                @foreach ($all as $line => $qs)<label class="d-flex align-items-center f-13" style="gap: 6px"><input type="checkbox" name="lines[]" value="{{ $line }}" class="op-line-pick" @checked(in_array($line, $show, true)) @disabled(!$canEdit)> {{ Options::label('service_line', $line) }}</label>@endforeach
            </div></div>
        @endif
        @foreach ($o->service_line === 'multiple' ? array_keys($all) : $show as $line)
            <div class="op-q-line" data-line="{{ $line }}" @if (!in_array($line, $show, true)) style="display: none" @endif>
                <div class="crm-section">{{ Options::label('service_line', $line) }} {{ __('requirements') }}</div>
                <div class="row">
                    @foreach (Questionnaire::for($line) as $key => [$label, $type, $options, $gate])
                        @php $name = "answers[$line][$key]"; $a = $answers[$line][$key] ?? null; @endphp
                        <div class="{{ in_array($type, ['long', 'multi'], true) ? 'col-12' : 'col-md-6' }} form-group">
                            <label>{{ __t($label) }}@if ($gate) <sup title="{{ __('Needed before Solve') }}">*</sup>@endif</label>
                            @switch($type)
                                @case('long')<textarea name="{{ $name }}" class="form-control" rows="2" @disabled(!$canEdit)>{{ $a }}</textarea>@break
                                @case('number')<input type="number" step="any" name="{{ $name }}" class="form-control" value="{{ $a }}" @disabled(!$canEdit)>@break
                                @case('date')<input type="date" name="{{ $name }}" class="form-control" value="{{ $a }}" @disabled(!$canEdit)>@break
                                @case('bool')<select name="{{ $name }}" class="form-control" @disabled(!$canEdit)><option value="">--</option><option value="1" @selected($a === '1')>{{ __('Yes') }}</option><option value="0" @selected($a === '0')>{{ __('No') }}</option></select>@break
                                @case('select')<select name="{{ $name }}" class="form-control" @disabled(!$canEdit)><option value="">--</option>@foreach ($options as $opt)<option @selected($a === $opt)>{{ $opt }}</option>@endforeach</select>@break
                                @case('multi')
                                    <div class="d-flex flex-wrap" style="gap: 4px 14px">@foreach ($options as $opt)<label class="d-flex align-items-center f-13 mb-0" style="gap: 5px"><input type="checkbox" name="{{ $name }}[]" value="{{ $opt }}" @checked(in_array($opt, (array) $a, true)) @disabled(!$canEdit)> {{ $opt }}</label>@endforeach</div>
                                    @break
                                @default<input type="text" name="{{ $name }}" class="form-control" value="{{ $a }}" maxlength="500" @disabled(!$canEdit)>
                            @endswitch
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
        @if ($canEdit)<div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save requirements') }}</button></div>@endif
    </form>
    <script>$(function () { $('.op-line-pick').on('change', function () { $('.op-q-line[data-line="' + this.value + '"]').toggle(this.checked); }); });</script>
@endif
