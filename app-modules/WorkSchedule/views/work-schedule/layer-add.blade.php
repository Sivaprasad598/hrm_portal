{{-- Add a map layer (side panel, MapController::create): GeoJSON, KML / KMZ or a Shapefile. --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="ws-layer-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Add a map layer') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">The project's features — masts, poles, alignments, survey areas, sheets — to show how far the work has got on the ground.
                        <ul class="mb-0 mt-2 pl-3">
                            <li><b>{{ __('GeoJSON') }}</b> {{ __('(.geojson / .json),') }} <b>KML</b> or <b>KMZ</b></li>
                            <li><b>{{ __('Shapefile') }}</b>{{ __(': the .shp with its .dbf (and .prj), or all of them in one') }} <b>.zip</b>{{ __('. A .zip with several shapefiles adds a layer for each.') }}</li>
                        </ul>
                        Up to {{ \AppModules\WorkSchedule\Services\MapLayers::MAX_BYTES / 1048576 }} {{ __('MB a file and') }} {{ number_format(\AppModules\WorkSchedule\Services\MapLayers::MAX_FEATURES) }} {{ __('features a layer.') }}
                        It is only drawn here (no editing), and nothing is sent outside.</div>
                    <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Files') }}<sup>*</sup></label>
                        <input type="file" name="files[]" id="ws-layer-files" class="form-control" multiple accept=".geojson,.json,.kml,.kmz,.zip,.shp,.dbf,.prj,.cpg,.shx"></div>
                    <x-forms.text fieldId="ws_layer_name" :fieldLabel="__('Name')" fieldName="name" :fieldPlaceholder="__('Taken from the file when left empty')" />
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="ws-layer-save" class="mr-3" icon="check">{{ __('Add') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="ws-layer-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#ws-layer-save').on('click', function () { recruitSubmit('ws-layer-form', @json(route('work-schedule.layers.store', $project->id)), 'ws-layer-save'); });
        $('#ws-layer-cancel').on('click', function () { recruitClose(@json(route('work-schedule.show', [$project->id, 'tab' => 'map']))); });
    });
</script>
