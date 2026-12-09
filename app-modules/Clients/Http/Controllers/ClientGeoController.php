<?php

namespace AppModules\Clients\Http\Controllers;

use App\Http\Controllers\AccountBaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Add / Edit Client: State follows Country, City follows State, Postal code suggestions follow State + City
 * (geo_* tables, database/data/geo). Read-only JSON for the form.
 */
class ClientGeoController extends AccountBaseController
{

    /** States of a country (countries.id, as the form's Country select sends it). */
    public function states(int $country)
    {
        $iso = DB::table('countries')->where('id', $country)->value('iso');

        return response()->json(!$iso || !Schema::hasTable('geo_states') ? [] :
            DB::table('geo_states')->where('country_code', $iso)->orderBy('name')->get(['id', 'name']));
    }

    /** Cities of a state. */
    public function cities(int $state)
    {
        return response()->json(!Schema::hasTable('geo_cities') ? [] :
            DB::table('geo_cities')->where('state_id', $state)->orderBy('name')->get(['id', 'name']));
    }

    /** Postal codes in a state, nearest the city first; ?q= narrows by code or locality. At most 300. */
    public function postcodes(Request $request, int $state)
    {
        if (!Schema::hasTable('geo_postcodes')) {
            return response()->json([]);
        }

        $city = trim((string) $request->city);
        $q = trim((string) $request->q);

        $base = fn () => DB::table('geo_postcodes')->where('state_id', $state);

        if ($q !== '') {
            return response()->json($base()->where(fn ($x) => $x->where('code', 'like', $q . '%')->orWhere('locality', 'like', '%' . $q . '%'))
                ->orderBy('code')->limit(300)->get(['code', 'locality']));
        }

        if ($city !== '') {
            $hits = $base()->where(fn ($x) => $x->where('locality', 'like', $city . '%')->orWhere('city_id', (int) $request->city_id))->pluck('code');

            if ($hits->isNotEmpty()) {
                // the city's own codes name only some of its areas: the state's codes in the same postal district
                // (first 3 characters - e.g. 530xxx for Visakhapatnam) are offered with them
                $prefixes = $hits->filter(fn ($c) => strlen($c) >= 5)->map(fn ($c) => substr($c, 0, 3))->unique()->values();
                $rows = $prefixes->isNotEmpty()
                    ? $base()->where(fn ($x) => $prefixes->each(fn ($p) => $x->orWhere('code', 'like', $p . '%')))->orderBy('code')->limit(300)->get(['code', 'locality'])
                    : $base()->whereIn('code', $hits)->orderBy('code')->get(['code', 'locality']);

                return response()->json($rows);
            }
        }

        return response()->json($base()->orderBy('code')->limit(300)->get(['code', 'locality']));
    }

}
