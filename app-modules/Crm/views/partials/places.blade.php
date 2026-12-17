{{-- Google address search on a street field (2026-12-17): picking a place fills street, city, state, postcode, country and
     latitude / longitude. Needs the Google Maps key of Settings -> App settings -> Map (Places API on). Pass $places = field ids:
     street, city, state, postcode, country (a select whose options carry data-iso), lat, lng. --}}
@php $mapKey = global_setting()->google_map_key ?? null; @endphp
@if ($mapKey)
    <script>
        (function () {
            var f = @json($places);
            function init() {
                var input = document.getElementById(f.street);
                if (!input || input.dataset.places || !window.google || !google.maps || !google.maps.places) { return; }
                input.dataset.places = '1';
                input.setAttribute('placeholder', @json(__('Start typing: Google finds the address')));
                var ac = new google.maps.places.Autocomplete(input, { fields: ['address_components', 'geometry', 'name'] });
                ac.addListener('place_changed', function () {
                    var p = ac.getPlace();
                    if (!p || !p.address_components) { return; }
                    var part = function (type, short) { var c = p.address_components.find(function (x) { return x.types.indexOf(type) !== -1; }); return c ? (short ? c.short_name : c.long_name) : ''; };
                    var street = [part('premise'), part('street_number'), part('route'), part('sublocality_level_2'), part('sublocality_level_1') || part('sublocality')].filter(Boolean).join(', ');
                    input.value = street || p.name || input.value;
                    var put = function (id, v) { if (id && v && document.getElementById(id)) { $('#' + id).val(v).trigger('input'); } };
                    put(f.city, part('locality') || part('administrative_area_level_3') || part('administrative_area_level_2'));
                    put(f.state, part('administrative_area_level_1'));
                    put(f.postcode, part('postal_code'));
                    if (p.geometry && p.geometry.location) { put(f.lat, p.geometry.location.lat().toFixed(7)); put(f.lng, p.geometry.location.lng().toFixed(7)); }
                    var iso = part('country', true), $c = $('#' + f.country);
                    var opt = $c.find('option').filter(function () { return String($(this).data('iso')).toUpperCase() === iso; }).first();
                    if (opt.length) { $c.val(opt.val()); if ($c.data('selectpicker')) { $c.selectpicker('refresh'); } $c.trigger('change'); }
                });
            }
            if (window.google && google.maps && google.maps.places) { init(); }
            else {
                (window.__crmPlaces = window.__crmPlaces || []).push(init);
                window.__crmPlacesReady = function () { (window.__crmPlaces || []).forEach(function (fn) { fn(); }); };
                if (!document.getElementById('gmaps-places')) {
                    var s = document.createElement('script'); s.id = 'gmaps-places'; s.async = true;
                    s.src = 'https://maps.googleapis.com/maps/api/js?key={{ urlencode($mapKey) }}&libraries=places&callback=__crmPlacesReady';
                    document.head.appendChild(s);
                } else if (window.__clientPlacesInit === undefined) { window.__clientPlacesInit = window.__crmPlacesReady; }
            }
        })();
    </script>
@elseif (\AppModules\Crm\Services\CrmAccess::canManageSettings())
    <div class="col-12"><span class="crm-help d-block mb-2">{{ __('To find addresses with Google and fill latitude / longitude, save a Google Maps key (Places API) in Settings → App settings → Map.') }}</span></div>
@endif
