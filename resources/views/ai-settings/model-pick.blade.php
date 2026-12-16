{{-- One model choice: the list with prices, or "Other" to type any model name. The text box holds what is saved. --}}
@php $known = !$options ? false : isset($options[$current]); @endphp
<div class="col-lg-6 col-md-12 mb-3">
    <label class="f-14 text-dark-grey mb-1" for="{{ $options ? $name . '_list' : $name }}">{{ $title }}</label>
    @if ($options)
        <select class="form-control height-35 f-14 ai-model-list" id="{{ $name }}_list" data-for="{{ $name }}">
            @foreach ($options as $id => $text)
                <option value="{{ $id }}" @selected($id === $current)>{{ $text }}</option>
            @endforeach
            <option value="other" @selected(!$known)>{{ __('Other model (type its name)') }}</option>
        </select>
    @endif
    <input type="text" maxlength="100" class="form-control height-35 f-14 {{ $options ? 'mt-2' : '' }} {{ $known ? 'd-none' : '' }}"
           id="{{ $name }}" name="{{ $name }}" value="{{ $current }}" placeholder="{{ __('Model name') }}" aria-label="{{ $title }}">
    <small class="text-lightest">{{ $hint }}</small>
</div>
