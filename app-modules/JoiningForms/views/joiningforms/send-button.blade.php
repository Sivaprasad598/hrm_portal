{{-- On Employees, next to Add Employee --}}
@if (\AppModules\JoiningForms\Services\JoiningForms::can())
    <x-forms.link-secondary :link="route('joining-forms.create')" class="mr-3 openRightModal mb-2 mb-lg-0" icon="paper-plane">{{ __('Send Joining Form') }}</x-forms.link-secondary>
    {{-- tabs and buttons do not fit on one line on a laptop: the buttons go to a line of their own --}}
    <style>@media (min-width: 992px) { html body.epic .page-tabs { flex-wrap: wrap; overflow: visible; row-gap: 4px !important; } }</style>
@endif
