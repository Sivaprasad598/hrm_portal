{{-- Company documents from the library, attached to this bid (attaching ticks the checklist item). --}}
@php use AppModules\CrmTenders\Services\Library; @endphp
<div class="crm-section mt-3">{{ __('From the document library (:v1)', ['v1' => $libraryDocs->count()]) }}</div>
@foreach ($libraryDocs as $doc)
    @php $state = Library::state($doc); @endphp
    <div class="d-flex flex-wrap align-items-center mb-1 f-13" style="gap: 8px">
        <a href="{{ route('crm.tenders.library.download', $doc->id) }}" download><i class="fa fa-file mr-1"></i>{{ $doc->name }}</a>
        <span class="tn-band" style="--c: {{ Library::STATES[$state][1] }}">{{ $doc->expires_on ? __('valid to') . ' ' . \Carbon\Carbon::parse($doc->expires_on)->translatedFormat('d M Y') : __('no expiry') }}</span>
        @if ($canEdit)<a href="#" class="crm-muted ml-auto" onclick="event.preventDefault(); crmDelete('{{ route('crm.tenders.documents.detach', [$t->id, $doc->link_id]) }}', '{{ __('Detach it from this tender (it stays in the library).') }}', '{{ $tabUrl('documents') }}')"><i class="fa fa-times"></i></a>@endif
    </div>
@endforeach
@if ($canEdit)
    <form id="tn-attach" class="d-flex mt-2" style="gap: 8px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.documents.attach', $t->id) }}', {panel: '{{ $tabUrl('documents') }}'})">
        @csrf
        <select name="document_id" class="form-control" style="max-width: 420px">
            <option value="">{{ __('Attach from the library…') }}</option>
            @foreach ($library->whereNotIn('id', $libraryDocs->pluck('id')) as $doc)
                @php $state = Library::state($doc); @endphp
                <option value="{{ $doc->id }}" @disabled($state === 'expired')>{{ $doc->name }}{{ $state === 'expired' ? ' (' . __('expired') . ')' : ($state === 'expiring' ? ' (' . __('expiring soon') . ')' : '') }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary">{{ __('Attach') }}</button>
        <a href="{{ route('crm.tenders.library') }}" class="btn btn-link no-swap f-13" target="_blank">{{ __('Library') }}</a>
    </form>
@endif
