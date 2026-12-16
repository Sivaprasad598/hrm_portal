{{-- "Coming soon" after a menu: this role sees the menu with the Soon tag and a Coming soon page. $menu --}}
@if ($comingSoonReady && !in_array($menu->id, $noSoon))
    @php $forAll = in_array($menu->id, $soonForAll); @endphp
    <label class="soon-box {{ $forAll ? 'is-fixed' : '' }}"
           title="{{ $forAll ? __('Coming soon for everyone: set in the Modules tab') : __('This role sees the menu with a Soon tag, and a Coming soon page instead of the real one') }}">
        <input type="checkbox" class="soon-check" name="soon_ids[]" value="{{ $menu->id }}"
               @checked($forAll || in_array($menu->id, $soonMenus)) @disabled($forAll || $role->name === 'admin' || in_array($menu->id, $lockedMenus ?? []))>
        <span><i class="fa fa-rocket mr-1"></i>{{ __('Coming soon') }}</span>
    </label>
@endif
