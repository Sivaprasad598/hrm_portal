{{-- A map layer (side panel, MapController::edit): name and colour, the attribute that names the work, and for each of its
     values the work item it belongs to. "Match by name" fills the ones whose work item carries the same name. --}}
@php
    $total = array_sum($values);
    $linkedNow = collect($links)->keys()->sum(fn ($v) => $values[$v] ?? 0);
    $palette = \AppModules\WorkSchedule\Services\MapLayers::PALETTE;
@endphp
<style>
    .ws-links { max-height: 52vh; overflow-y: auto; border: 1px solid #eaecf0; border-radius: 8px; }
    .ws-links table { width: 100%; font-size: 13px; }
    .ws-links th { position: sticky; top: 0; background: #f9fafb; font-size: 11.5px; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; padding: 7px 10px; z-index: 1; }
    .ws-links td { padding: 5px 10px; border-top: 1px solid #f2f4f7; vertical-align: middle; }
    .ws-links td:first-child { font-family: monospace; font-size: 12.5px; word-break: break-all; }
    .ws-links td small { color: #98a2b3; }
    .ws-links select { height: 32px !important; min-height: 32px; font-size: 13px; padding: 2px 8px; }
    .ws-links tr.is-sugg select { border-color: #7a5af8; }
    .ws-swatch { display: inline-flex; gap: 6px; flex-wrap: wrap; }
    .ws-swatch label { margin: 0; cursor: pointer; }
    .ws-swatch input { display: none; }
    .ws-swatch span { display: inline-block; width: 26px; height: 26px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 1px #d0d5dd; }
    .ws-swatch input:checked + span { box-shadow: 0 0 0 2px #101828; }
</style>
<div class="row">
    <div class="col-sm-12">
        <x-form id="ws-link-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Map layer') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ number_format($layer->feature_count) }} {{ $layer->geometry === 'point' ? 'points' : ($layer->geometry === 'line' ? 'lines' : ($layer->geometry === 'polygon' ? 'areas' : 'features')) }}
                        {{ __('from a') }} {{ strtoupper($layer->format) }}{{ $layer->crs ? ' · ' . $layer->crs : '' }}{{ __('. Choose the attribute that says which work a feature belongs to, then') }}
                        the work item for each value: the feature takes that work's step colour on the map, green when it is done.</div>
                    <div class="row">
                        <div class="col-md-7"><x-forms.text fieldId="ws_link_name" :fieldLabel="__('Name')" fieldName="name" :fieldValue="$layer->name" :fieldRequired="true" /></div>
                        <div class="col-md-5"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Colour of the layer') }}</label>
                            <div class="ws-swatch">
                                @foreach ($palette as $c)
                                    <label><input type="radio" name="color" value="{{ $c }}" @checked(($layer->color ?: '') === $c)><span style="background: {{ $c }}"></span></label>
                                @endforeach
                            </div></div></div>
                        <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Linked to work by') }}</label>
                            <select name="link_field" id="ws-link-field" class="form-control">
                                @foreach ($fields as $fl)<option value="{{ $fl }}" @selected($field === $fl)>{{ $fl }}</option>@endforeach
                            </select></div></div>
                        <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Shown as') }}</label>
                            <select name="label_field" class="form-control">
                                @foreach ($fields as $fl)<option value="{{ $fl }}" @selected(($layer->label_field ?: $field) === $fl)>{{ $fl }}</option>@endforeach
                            </select></div></div>
                    </div>

                    @if (!$work)
                        <div class="alert alert-warning f-13 mb-0">{{ __('The project has no work items yet. Add them on the Tracker tab, then link the map here.') }}</div>
                    @elseif ($tooMany)
                        <div class="alert alert-warning f-13 mb-0">"{{ $field }}" has {{ number_format(count($values)) }} different values — too many to link one by one.
                            Choose an attribute that groups the features (a line, zone, sheet or section), or give the work items the same names as the features.</div>
                    @elseif (!$values)
                        <div class="alert alert-warning f-13 mb-0">{{ __('No feature has a value in ":v1". Choose another attribute.', ['v1' => $field]) }}</div>
                    @else
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap: 8px">
                            <span class="f-13 text-dark-grey" id="ws-link-count"></span>
                            <span class="d-flex" style="gap: 8px">
                                <button type="button" class="btn btn-secondary btn-sm" id="ws-link-match" @disabled(!$suggest)><i class="fa fa-magic mr-1"></i>{{ __('Match by name:v1', ['v1' => $suggest ? ' (' . count($suggest) . ')' : '']) }}</button>
                                <button type="button" class="btn btn-secondary btn-sm" id="ws-link-clear"><i class="fa fa-times mr-1"></i>{{ __('Clear') }}</button>
                            </span>
                        </div>
                        <div class="ws-links">
                            <table>
                                <thead><tr><th>{{ $field }}</th><th style="width: 58%">{{ __('Work') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($values as $v => $n)
                                        <tr data-value="{{ $v }}">
                                            <td>{{ $v }} @if ($n > 1)<small>× {{ $n }}</small>@endif
                                                <input type="hidden" name="values[{{ $loop->index }}]" value="{{ $v }}"></td>
                                            <td><select name="links[{{ $loop->index }}]" class="form-control ws-link-sel" data-n="{{ $n }}" data-current="{{ $links[$v] ?? '' }}"></select></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="ws-link-save" class="mr-3" icon="check">{{ __('Save') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="ws-link-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var work = @json($work), suggest = @json((object) $suggest), total = {{ (int) $total }};
        var marks = { epic: '▸ ', item: '', task: '· ' };
        var options = '<option value="">— not linked —</option>' + work.map(function (w) {
            return '<option value="' + w.id + '">' + '  '.repeat(w.depth) + (marks[w.level] || '') + $('<div>').text(w.name).html() + '</option>';
        }).join('');
        var sels = $('.ws-link-sel');
        sels.each(function () { $(this).html(options).val(String(this.dataset.current || '')); });

        function count() {
            var n = 0; sels.each(function () { if (this.value) { n += +this.dataset.n; } });
            $('#ws-link-count').text(n + ' of ' + total + ' features linked');
        }
        sels.on('change', function () { $(this).closest('tr').removeClass('is-sugg'); count(); });
        $('#ws-link-match').on('click', function () {
            var filled = 0;
            sels.each(function () {
                var v = $(this).closest('tr').data('value') + '';
                if (!this.value && suggest[v]) { this.value = String(suggest[v]); $(this).closest('tr').addClass('is-sugg'); filled++; }
            });
            count();
            Swal.fire({ text: filled ? filled + ' filled from the work items\' names (outlined). Check them, then Save.' : 'Nothing more to fill: the matches are linked already.',
                icon: 'info', customClass: { confirmButton: 'btn btn-primary' }, buttonsStyling: false });
        });
        $('#ws-link-clear').on('click', function () { sels.val('').closest('tr').removeClass('is-sugg'); count(); });
        $('#ws-link-field').on('change', function () {
            $.easyAjax({ url: @json(route('work-schedule.layers.edit', [$project->id, $layer->id])) + '?field=' + encodeURIComponent(this.value), type: 'GET', blockUI: true,
                success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
        });
        $('#ws-link-save').on('click', function () { recruitSubmit('ws-link-form', @json(route('work-schedule.layers.update', [$project->id, $layer->id])), 'ws-link-save'); });
        $('#ws-link-cancel').on('click', function () { recruitClose(@json(route('work-schedule.show', [$project->id, 'tab' => 'map']))); });
        count();
    });
</script>
