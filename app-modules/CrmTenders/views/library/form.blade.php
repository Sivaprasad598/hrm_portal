@include('crm::partials.styles')
@php use AppModules\Crm\Support\Options; $d = $doc; $url = $d->id ? route('crm.tenders.library.update', $d->id) : route('crm.tenders.library.store'); @endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $d->id ? __('Edit document') : __('Add document') }}</h4></div>
    <form id="tn-lib" class="crm-form" enctype="multipart/form-data" onsubmit="event.preventDefault(); crmSubmit(this, '{{ $url }}', {file: true})">
        @csrf
        <div class="row">
            <div class="col-md-7 form-group"><label for="lb-name">{{ __('Name') }} <sup>*</sup></label><input type="text" name="name" id="lb-name" class="form-control" maxlength="191" value="{{ $d->name }}" placeholder="{{ __('e.g. GST registration certificate') }}"></div>
            <div class="col-md-5 form-group"><label for="lb-cat">{{ __('Checklist item it satisfies') }}</label>
                <select name="category" id="lb-cat" class="form-control"><option value="">--</option>
                    @foreach (Options::choices('tender_document') as $k => $v)<option value="{{ $k }}" @selected($d->category === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="lb-no">{{ __('Number') }}</label><input type="text" name="doc_number" id="lb-no" class="form-control" maxlength="120" value="{{ $d->doc_number }}"></div>
            <div class="col-md-4 form-group"><label for="lb-iss">{{ __('Issued on') }}</label><input type="date" name="issued_on" id="lb-iss" class="form-control" value="{{ $d->issued_on }}"></div>
            <div class="col-md-4 form-group"><label for="lb-exp">{{ __('Expires on') }}</label><input type="date" name="expires_on" id="lb-exp" class="form-control" value="{{ $d->expires_on }}"></div>
            <div class="col-12 form-group"><label for="lb-file">{{ __('File') }} {!! $d->id ? '(choose only to replace ' . e($d->file_name) . ')' : '<sup>*</sup>' !!}</label>
                <input type="file" name="file" id="lb-file" class="form-control" style="padding-top: 7px"><span class="crm-help">{{ __('Kept private: only people with tender access can download it.') }}</span></div>
            <div class="col-12 form-group"><label for="lb-notes">{{ __('Notes') }}</label><input type="text" name="notes" id="lb-notes" class="form-control" maxlength="500" value="{{ $d->notes }}"></div>
            <input type="hidden" name="is_active" value="0">
            <div class="col-12 form-group"><label class="d-flex align-items-center" style="gap: 8px"><input type="checkbox" name="is_active" value="1" @checked($d->is_active)> {{ __('In use') }}</label></div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
    </form>
</div>
