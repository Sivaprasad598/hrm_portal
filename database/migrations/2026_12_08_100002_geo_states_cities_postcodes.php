<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * States, cities and postcodes for the Add / Edit Client form (State -> City -> Postal code follow the Country).
 * Data: database/data/geo (dr5hn countries-states-cities-database v6.4.0, ODbL - see the README there).
 * Idempotent: tables made if missing; each loaded while empty, and loaded again if an earlier run stopped part way.
 * Memory stays flat (no query log / query events while loading), so it also completes inside a web request.
 */
return new class extends Migration {

    private const DIR = __DIR__ . '/../data/geo/';

    public function up(): void
    {
        if (!Schema::hasTable('geo_states')) {
            Schema::create('geo_states', function (Blueprint $t) {
                $t->unsignedInteger('id')->primary();
                $t->char('country_code', 2)->index();
                $t->string('code', 10)->nullable();
                $t->string('name', 120);
            });
        }
        if (!Schema::hasTable('geo_cities')) {
            Schema::create('geo_cities', function (Blueprint $t) {
                $t->unsignedInteger('id')->primary();
                $t->unsignedInteger('state_id')->index();
                $t->char('country_code', 2);
                $t->string('name', 150);
            });
        }
        if (!Schema::hasTable('geo_postcodes')) {
            Schema::create('geo_postcodes', function (Blueprint $t) {
                $t->id();
                $t->char('country_code', 2);
                $t->unsignedInteger('state_id');
                $t->unsignedInteger('city_id')->nullable();
                $t->string('locality', 150)->nullable();
                $t->string('code', 20);
                $t->index(['state_id', 'code'], 'geo_postcodes_state_code');
                $t->index('city_id', 'geo_postcodes_city');
            });
        }

        $this->load('geo_states', 'states', fn ($r) => ['id' => (int) $r[0], 'country_code' => $r[1], 'code' => $r[2] !== '' ? $r[2] : null, 'name' => $r[3]]);
        $this->load('geo_cities', 'cities', fn ($r) => ['id' => (int) $r[0], 'state_id' => (int) $r[1], 'country_code' => $r[2], 'name' => $r[3]]);
        $this->load('geo_postcodes', 'postcodes', fn ($r) => ['country_code' => $r[0], 'state_id' => (int) $r[1],
            'city_id' => $r[2] !== '' ? (int) $r[2] : null, 'locality' => $r[3] !== '' ? mb_substr($r[3], 0, 150) : null, 'code' => mb_substr($r[4], 0, 20)]);
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_postcodes');
        Schema::dropIfExists('geo_cities');
        Schema::dropIfExists('geo_states');
    }

    private function load(string $table, string $file, callable $map): void
    {
        $path = self::DIR . $file . '.csv.gz';

        if (!is_file($path)) {
            return;
        }

        // Complete already: nothing to do. Half loaded (an earlier run stopped part way): empty it and load again.
        $have = DB::table($table)->count();

        if ($have > 0) {
            if ($have >= $this->rows($path)) {
                return;
            }
            DB::table($table)->truncate();
        }

        // This can run inside a web request (the app runs pending migrations on the first page load):
        // keep memory flat - no query log, no query events (the debug bar keeps every query otherwise).
        $connection = DB::connection();
        $events = $connection->getEventDispatcher();
        $connection->disableQueryLog();
        $connection->unsetEventDispatcher();
        @set_time_limit(600);

        try {
            $in = gzopen($path, 'r');
            fgetcsv($in);   // header
            $batch = [];

            while (($r = fgetcsv($in)) !== false) {
                $batch[] = $map($r);

                if (count($batch) === 2000) {
                    DB::table($table)->insert($batch);
                    $batch = [];
                }
            }

            if ($batch) {
                DB::table($table)->insert($batch);
            }

            gzclose($in);
        } finally {
            if ($events) {
                $connection->setEventDispatcher($events);
            }
        }
    }

    /** Data rows in the file (header not counted). */
    private function rows(string $path): int
    {
        $in = gzopen($path, 'r');
        $n = -1;

        while (gzgets($in, 65536) !== false) {
            $n++;
        }

        gzclose($in);

        return max(0, $n);
    }

};
