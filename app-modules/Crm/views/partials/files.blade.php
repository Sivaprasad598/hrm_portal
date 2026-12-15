{{-- Documents of a CRM record. Needs $files, $canEdit, $subjectType, $subjectId, $panelUrl. --}}
@php
    $fmt = company()->date_format;
    $formId = 'crm-file-form-' . $subjectType;
@endphp
@if ($canEdit)
    <form id="{{ $formId }}" class="crm-form crm-card p-3 mb-4" enctype="multipart/form-data"
          onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.files.store') }}', {panel: '{{ $panelUrl }}', file: true})">
        @csrf
        <input type="hidden" name="subject_type" value="{{ $subjectType }}">
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">
        <div class="row align-items-end">
            <div class="col-md-4 col-12 form-group">
                <label>{{ __('Category') }} <sup>*</sup></label>
                <select name="category" class="form-control select-picker" data-dropup-auto="false">
                    @foreach (\AppModules\Crm\Support\Options::choices('file_category') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-8 col-12 form-group">
                <label>{{ __('File') }} <sup>*</sup></label>
                <input type="file" name="file" class="form-control" style="padding-top: 7px"
                       accept="{{ collect(\AppModules\Crm\Services\Files::EXTENSIONS)->map(fn ($e) => '.' . $e)->implode(',') }}">
                <span class="crm-help">{{ __('Up to :v1 MB: PDF, Word, Excel, images, DWG / DXF / IFC, ZIP, KML.', ['v1' => \AppModules\Crm\Services\Files::maxMb()]) }}</span>
            </div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-upload mr-1"></i>{{ __('Upload') }}</button></div>
    </form>
@endif

@if ($files->isEmpty())
    <x-cards.no-record icon="file" message="{{ __('No files yet.') }}" />
@else
    <div class="crm-card table-responsive">
        <table class="crm-table">
            <thead><tr><th>{{ __('File') }}</th><th>{{ __('Category') }}</th><th>{{ __('Added') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($files as $f)
                    <tr>
                        <td><a href="{{ route('crm.files.download', $f->id) }}" class="no-swap" download><i class="fa fa-file-alt mr-1"></i>{{ $f->name }}</a>
                            <div class="crm-muted">{{ \AppModules\Crm\Services\Files::size((int) $f->size) }}</div></td>
                        <td>{{ \AppModules\Crm\Support\Options::show('file_category', $f->category) }}</td>
                        <td class="crm-muted">{{ \Carbon\Carbon::parse($f->created_at)->timezone(company()->timezone)->translatedFormat($fmt) }} · {{ $f->by_name ?: '--' }}</td>
                        <td class="text-right">
                            @if ($canEdit)
                                <a href="#" class="text-danger" title="{{ __('Remove') }}" onclick="event.preventDefault(); crmDelete('{{ route('crm.files.destroy', $f->id) }}', 'Remove {{ addslashes($f->name) }}?', '{{ $panelUrl }}')"><i class="fa fa-trash-alt"></i></a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
<script>$(function () { $('#{{ $formId }} .select-picker').selectpicker(); });</script>
