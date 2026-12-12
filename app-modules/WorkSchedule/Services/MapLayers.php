<?php

namespace AppModules\WorkSchedule\Services;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Project tracker phase 4: a project's map. Layers read from GeoJSON, KML / KMZ or a Shapefile (zipped, or the .shp + .dbf
 * files), kept as plain features; each feature is linked to a work item by one of its attributes (e.g. mast_id, line_name),
 * so the map shows every mast / line / area in the colour of its work's step. Only to picture the progress: no GIS editing.
 *
 * A feature as kept: ['g' => 'P' | 'L' | 'A', 'c' => coordinates, 'p' => attributes]
 *   P (point)  c = [x, y]
 *   L (line)   c = [[[x, y], ...], ...]   one or more parts
 *   A (area)   c = [[[x, y], ...], ...]   rings (outer and holes), drawn even-odd
 * No reprojection: lon / lat is drawn with the latitude's scale, projected metres as they are; no background map is fetched.
 */
class MapLayers
{
    public const MAX_FEATURES = 20000;
    public const MAX_POINTS = 400000;
    public const MAX_BYTES = 30 * 1024 * 1024;
    public const MAX_VALUES = 400;   // distinct link values listed for linking (two inputs each; PHP takes 1000)

    public const PALETTE = ['#cb6b4f', '#3d78e3', '#7a5af8', '#0ba5ec', '#f79009', '#12b76a'];

    private int $points = 0;

    // ------------------------------------------------------------------ reading files

    /**
     * Read uploaded files into layers. A .zip / .kmz may hold several layers (each .shp, or the .kml / .geojson in it).
     * @param  array<int, array{path: string, name: string}> $files
     * @return array<int, array{name: string, format: string, features: array, crs: ?string, geographic: ?bool}>
     * @throws \RuntimeException with a message for the user
     */
    public function read(array $files): array
    {
        $byExt = [];
        $layers = [];
        $tmp = [];

        try {
            foreach ($files as $f) {
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['zip', 'kmz'], true)) {
                    [$dir, $inner] = $this->unzip($f['path']);
                    $tmp[] = $dir;
                    foreach ($inner as $i) {
                        $byExt[] = $i;
                    }
                } else {
                    $byExt[] = ['path' => $f['path'], 'name' => $f['name']];
                }
            }

            // shapefiles: group the parts by their base name
            $shp = [];
            foreach ($byExt as $f) {
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                $base = strtolower(pathinfo($f['name'], PATHINFO_FILENAME));
                if (in_array($ext, ['shp', 'dbf', 'prj', 'cpg', 'shx'], true)) {
                    $shp[$base][$ext] = $f;
                } elseif (in_array($ext, ['geojson', 'json'], true)) {
                    $layers[] = $this->geojson((string) file_get_contents($f['path']), pathinfo($f['name'], PATHINFO_FILENAME));
                } elseif ($ext === 'kml') {
                    $layers[] = $this->kml((string) file_get_contents($f['path']), pathinfo($f['name'], PATHINFO_FILENAME));
                }
            }
            foreach ($shp as $base => $parts) {
                if (!isset($parts['shp'])) {
                    throw new \RuntimeException('The .shp file of "' . $base . '" is missing: send the .shp with its .dbf (or all of them in one .zip).');
                }
                $layers[] = $this->shapefile($parts, pathinfo($parts['shp']['name'], PATHINFO_FILENAME));
            }
        } finally {
            foreach ($tmp as $dir) {
                \Illuminate\Support\Facades\File::deleteDirectory($dir);
            }
        }

        if (!$layers) {
            throw new \RuntimeException('No map layer found. Send a GeoJSON, a KML / KMZ, or a Shapefile (.shp with its .dbf, or a .zip of them).');
        }
        foreach ($layers as $l) {
            if (!$l['features']) {
                throw new \RuntimeException('"' . $l['name'] . '" has no points, lines or areas in it.');
            }
        }

        return $layers;
    }

    /** @return array{0: string, 1: array} the folder and the files in it (no folders, no paths outside it) */
    private function unzip(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('The .zip could not be opened.');
        }
        $dir = storage_path('app/tmp-map-' . \Illuminate\Support\Str::random(12));
        @mkdir($dir, 0775, true);
        $out = [];
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = basename(str_replace('\\', '/', (string) $stat['name']));
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name === '' || str_starts_with($name, '.') || str_contains((string) $stat['name'], '__MACOSX')
                || !in_array($ext, ['shp', 'dbf', 'prj', 'cpg', 'shx', 'geojson', 'json', 'kml'], true)) {
                continue;
            }
            $size += (int) $stat['size'];
            if ($size > self::MAX_BYTES * 2) {
                $zip->close();
                throw new \RuntimeException('The files in the .zip are too large (more than ' . (self::MAX_BYTES * 2 / 1048576) . ' MB).');
            }
            $target = $dir . DIRECTORY_SEPARATOR . $i . '-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            file_put_contents($target, $zip->getFromIndex($i));
            $out[] = ['path' => $target, 'name' => $name];
        }
        $zip->close();

        return [$dir, $out];
    }

    // ------------------------------------------------------------------ GeoJSON

    public function geojson(string $text, string $name): array
    {
        $d = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $text), true);
        if (!is_array($d)) {
            throw new \RuntimeException('"' . $name . '" is not valid GeoJSON.');
        }
        $features = [];
        $list = match ($d['type'] ?? '') {
            'FeatureCollection' => $d['features'] ?? [],
            'Feature' => [$d],
            default => isset($d['coordinates']) || isset($d['geometries']) ? [['type' => 'Feature', 'geometry' => $d, 'properties' => []]] : [],
        };
        foreach ($list as $f) {
            $this->addGeometry($features, $f['geometry'] ?? null, $this->props($f['properties'] ?? []));
        }
        $crs = $d['crs']['properties']['name'] ?? null;

        return ['name' => (string) ($d['name'] ?? $name) ?: $name, 'format' => 'geojson', 'features' => $features, 'crs' => $crs ? (string) $crs : null, 'geographic' => null];
    }

    private function addGeometry(array &$out, ?array $g, array $props): void
    {
        if (!$g || !isset($g['type'])) {
            return;
        }
        $c = $g['coordinates'] ?? null;
        switch ($g['type']) {
            case 'Point':
                $this->push($out, 'P', $this->pt($c), $props);
                break;
            case 'MultiPoint':
                foreach ((array) $c as $p) {
                    $this->push($out, 'P', $this->pt($p), $props);
                }
                break;
            case 'LineString':
                $this->push($out, 'L', [$this->line($c)], $props);
                break;
            case 'MultiLineString':
                $this->push($out, 'L', array_map(fn ($l) => $this->line($l), (array) $c), $props);
                break;
            case 'Polygon':
                $this->push($out, 'A', array_map(fn ($l) => $this->line($l), (array) $c), $props);
                break;
            case 'MultiPolygon':
                $rings = [];
                foreach ((array) $c as $poly) {
                    foreach ((array) $poly as $ring) {
                        $rings[] = $this->line($ring);
                    }
                }
                $this->push($out, 'A', $rings, $props);
                break;
            case 'GeometryCollection':
                foreach ($g['geometries'] ?? [] as $sub) {
                    $this->addGeometry($out, $sub, $props);
                }
                break;
        }
    }

    // ------------------------------------------------------------------ KML

    public function kml(string $text, string $name): array
    {
        $doc = new \DOMDocument();
        $old = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($text, LIBXML_NONET | LIBXML_COMPACT);   // no network, no external entities
        libxml_use_internal_errors($old);
        if (!$ok) {
            throw new \RuntimeException('"' . $name . '" is not valid KML.');
        }
        $features = [];
        $layerName = null;
        foreach ($doc->getElementsByTagName('Document') as $d) {
            foreach ($d->childNodes as $n) {
                if ($n->localName === 'name') {
                    $layerName = trim($n->textContent);
                    break 2;
                }
            }
        }
        foreach ($doc->getElementsByTagName('Placemark') as $pm) {
            $props = [];
            foreach ($pm->childNodes as $n) {
                if (in_array($n->localName, ['name', 'description'], true) && trim($n->textContent) !== '') {
                    $props[$n->localName] = mb_substr(trim(strip_tags($n->textContent)), 0, 200);
                }
            }
            foreach ($pm->getElementsByTagName('Data') as $data) {
                $v = $data->getElementsByTagName('value')->item(0);
                $props[(string) $data->getAttribute('name')] = $v ? trim($v->textContent) : '';
            }
            foreach ($pm->getElementsByTagName('SimpleData') as $sd) {
                $props[(string) $sd->getAttribute('name')] = trim($sd->textContent);
            }
            $props = $this->props($props);
            foreach ($pm->getElementsByTagName('Point') as $p) {
                $cs = $this->kmlCoords($p);
                if ($cs) {
                    $this->push($features, 'P', $cs[0], $props);
                }
            }
            foreach ($pm->getElementsByTagName('LineString') as $l) {
                $this->push($features, 'L', [$this->kmlCoords($l)], $props);
            }
            foreach ($pm->getElementsByTagName('Polygon') as $poly) {
                $rings = [];
                foreach ($poly->getElementsByTagName('LinearRing') as $ring) {
                    $rings[] = $this->kmlCoords($ring);
                }
                $this->push($features, 'A', $rings, $props);
            }
        }

        return ['name' => $layerName ?: $name, 'format' => 'kml', 'features' => $features, 'crs' => 'WGS 84', 'geographic' => true];
    }

    private function kmlCoords(\DOMElement $el): array
    {
        $node = $el->getElementsByTagName('coordinates')->item(0);
        if (!$node) {
            return [];
        }
        $out = [];
        foreach (preg_split('/\s+/', trim($node->textContent)) as $tuple) {
            $xy = explode(',', $tuple);
            if (count($xy) >= 2 && is_numeric($xy[0]) && is_numeric($xy[1])) {
                $out[] = [(float) $xy[0], (float) $xy[1]];
            }
        }

        return $this->line($out);
    }

    // ------------------------------------------------------------------ Shapefile

    /** @param array<string, array{path: string, name: string}> $parts by extension: shp, dbf, prj, cpg */
    public function shapefile(array $parts, string $name): array
    {
        $shp = (string) file_get_contents($parts['shp']['path']);
        if (strlen($shp) < 100 || unpack('N', substr($shp, 0, 4))[1] !== 9994) {
            throw new \RuntimeException('"' . $name . '.shp" is not a shapefile.');
        }
        $encoding = isset($parts['cpg']) ? strtoupper(trim((string) file_get_contents($parts['cpg']['path']))) : 'UTF-8';
        $rows = isset($parts['dbf']) ? $this->dbf((string) file_get_contents($parts['dbf']['path']), $encoding) : [];
        $prj = isset($parts['prj']) ? trim((string) file_get_contents($parts['prj']['path'])) : '';
        $geographic = $prj === '' ? null : str_starts_with(strtoupper($prj), 'GEOGCS');
        $crs = $prj !== '' && preg_match('/^(?:PROJCS|GEOGCS)\["([^"]+)"/i', $prj, $m) ? $m[1] : null;

        $features = [];
        $len = strlen($shp);
        $pos = 100;
        $index = 0;
        while ($pos + 8 <= $len) {
            $contentLength = unpack('N', substr($shp, $pos + 4, 4))[1] * 2;
            $rec = substr($shp, $pos + 8, $contentLength);
            $pos += 8 + $contentLength;
            $props = $this->props($rows[$index] ?? []);
            $index++;
            if (strlen($rec) < 4) {
                continue;
            }
            $type = unpack('V', substr($rec, 0, 4))[1];
            switch ($type) {
                case 1: case 11: case 21:   // point (Z / M: x, y first)
                    $xy = unpack('e2', substr($rec, 4, 16));
                    $this->push($features, 'P', [$xy[1], $xy[2]], $props);
                    break;
                case 8: case 18: case 28:   // multipoint
                    $n = unpack('V', substr($rec, 36, 4))[1];
                    for ($i = 0; $i < $n; $i++) {
                        $xy = unpack('e2', substr($rec, 40 + $i * 16, 16));
                        $this->push($features, 'P', [$xy[1], $xy[2]], $props);
                    }
                    break;
                case 3: case 13: case 23:   // polyline
                case 5: case 15: case 25:   // polygon
                    $numParts = unpack('V', substr($rec, 36, 4))[1];
                    $numPoints = unpack('V', substr($rec, 40, 4))[1];
                    if ($numParts < 1 || $numPoints < 1 || 44 + $numParts * 4 + $numPoints * 16 > strlen($rec)) {
                        break;
                    }
                    $starts = array_values(unpack('V' . $numParts, substr($rec, 44, $numParts * 4)));
                    $pts = array_values(unpack('e' . ($numPoints * 2), substr($rec, 44 + $numParts * 4, $numPoints * 16)));
                    $lines = [];
                    foreach ($starts as $k => $start) {
                        $end = $starts[$k + 1] ?? $numPoints;
                        $line = [];
                        for ($i = $start; $i < $end; $i++) {
                            $line[] = [$pts[$i * 2], $pts[$i * 2 + 1]];
                        }
                        $lines[] = $this->line($line);
                    }
                    $this->push($features, in_array($type, [5, 15, 25], true) ? 'A' : 'L', $lines, $props);
                    break;
            }
        }

        return ['name' => $name, 'format' => 'shapefile', 'features' => $features, 'crs' => $crs, 'geographic' => $geographic];
    }

    /** dBase table: one array of attributes a record (deleted records kept as empty, so the rows stay in step with the shapes). */
    private function dbf(string $bin, string $encoding): array
    {
        if (strlen($bin) < 32) {
            return [];
        }
        $count = unpack('V', substr($bin, 4, 4))[1];
        $headerLength = unpack('v', substr($bin, 8, 2))[1];
        $recordLength = unpack('v', substr($bin, 10, 2))[1];
        $fields = [];
        for ($p = 32; $p + 32 <= $headerLength && ord($bin[$p]) !== 0x0D; $p += 32) {
            $fields[] = ['name' => rtrim(substr($bin, $p, 11), "\0 "), 'type' => $bin[$p + 11], 'len' => ord($bin[$p + 16]), 'dec' => ord($bin[$p + 17])];
        }
        $from = in_array($encoding, ['UTF-8', 'UTF8', ''], true) ? null : (in_array($encoding, ['1252', 'ANSI 1252', 'CP1252', 'WINDOWS-1252'], true) ? 'Windows-1252' : 'ISO-8859-1');
        $rows = [];
        for ($r = 0; $r < $count; $r++) {
            $at = $headerLength + $r * $recordLength;
            if ($at + $recordLength > strlen($bin)) {
                break;
            }
            $row = [];
            $off = $at + 1;
            foreach ($fields as $f) {
                $raw = trim(substr($bin, $off, $f['len']));
                $off += $f['len'];
                if ($from && $raw !== '') {
                    $raw = mb_convert_encoding($raw, 'UTF-8', $from);
                }
                $row[$f['name']] = match ($f['type']) {
                    'N', 'F' => $raw === '' || !is_numeric($raw) ? null : ($f['dec'] ? (float) $raw : (int) $raw),
                    'L' => in_array(strtoupper($raw), ['Y', 'T'], true) ? true : (in_array(strtoupper($raw), ['N', 'F'], true) ? false : null),
                    'D' => preg_match('/^\d{8}$/', $raw) ? substr($raw, 0, 4) . '-' . substr($raw, 4, 2) . '-' . substr($raw, 6, 2) : ($raw ?: null),
                    default => $raw,
                };
            }
            $rows[] = $bin[$at] === '*' ? [] : $row;
        }

        return $rows;
    }

    // ------------------------------------------------------------------ shared

    private function pt($c): ?array
    {
        return is_array($c) && isset($c[0], $c[1]) && is_numeric($c[0]) && is_numeric($c[1]) ? [(float) $c[0], (float) $c[1]] : null;
    }

    private function line($c): array
    {
        $out = [];
        foreach ((array) $c as $p) {
            if ($p = $this->pt($p)) {
                $out[] = $p;
            }
        }

        return $out;
    }

    private function push(array &$out, string $g, $c, array $props): void
    {
        if ($g === 'P') {
            if (!$c) {
                return;
            }
            $n = 1;
        } else {
            $c = array_values(array_filter($c, fn ($l) => count($l) >= ($g === 'A' ? 3 : 2)));
            if (!$c) {
                return;
            }
            $n = array_sum(array_map('count', $c));
        }
        $this->points += $n;
        if (count($out) >= self::MAX_FEATURES || $this->points > self::MAX_POINTS) {
            throw new \RuntimeException('The layer is too large to show (more than ' . number_format(self::MAX_FEATURES) . ' features or '
                . number_format(self::MAX_POINTS) . ' points). Send a smaller area, or simplify the lines first.');
        }
        $out[] = ['g' => $g, 'c' => $c, 'p' => $props];
    }

    /** Attributes as short text / numbers; lists joined. At most 40 attributes. */
    private function props($p): array
    {
        $out = [];
        foreach (array_slice((array) $p, 0, 40, true) as $k => $v) {
            $k = mb_substr(trim((string) $k), 0, 60);
            if ($k === '') {
                continue;
            }
            if (is_array($v)) {
                $v = implode(', ', array_map(fn ($x) => is_scalar($x) ? (string) $x : json_encode($x), $v));
            }
            $out[$k] = is_string($v) ? mb_substr($v, 0, 300) : $v;
        }

        return $out;
    }

    /**
     * Ready to keep: rounded coordinates, the kind of geometry, the box, the attribute names, a link field to start with.
     */
    public static function prepare(array $layer): array
    {
        // UTM on WGS 84 (e.g. "WGS_1984_UTM_Zone_44N"): turned into longitude / latitude, so it lies over the other layers
        if ($layer['geographic'] === false && preg_match('/WGS.?(?:19)?84.*UTM.?zone.?(\d{1,2})\s*([NS])?/i', (string) $layer['crs'], $m)) {
            $zone = (int) $m[1];
            $south = strtoupper($m[2] ?? 'N') === 'S';
            $to = fn ($p) => self::utmToLonLat($p[0], $p[1], $zone, $south);
            foreach ($layer['features'] as &$f) {
                $f['c'] = $f['g'] === 'P' ? $to($f['c']) : array_map(fn ($l) => array_map($to, $l), $f['c']);
            }
            unset($f);
            $layer['geographic'] = true;
            $layer['crs'] = 'WGS 84 (from UTM zone ' . $zone . ($south ? 'S' : 'N') . ')';
        }

        $xs = $ys = [];
        foreach ($layer['features'] as $f) {
            foreach ($f['g'] === 'P' ? [$f['c']] : array_merge(...$f['c']) as $p) {
                $xs[] = $p[0];
                $ys[] = $p[1];
            }
        }
        $box = [min($xs), min($ys), max($xs), max($ys)];
        $geographic = $layer['geographic'] ?? ($box[0] >= -180 && $box[2] <= 180 && $box[1] >= -90 && $box[3] <= 90);
        $dp = $geographic ? 7 : 3;
        $round = fn ($p) => [round($p[0], $dp), round($p[1], $dp)];
        $features = array_map(function ($f) use ($round) {
            $f['c'] = $f['g'] === 'P' ? $round($f['c']) : array_map(fn ($l) => array_map($round, $l), $f['c']);

            return $f;
        }, $layer['features']);

        $kinds = array_unique(array_column($features, 'g'));
        $fields = [];
        foreach ($features as $f) {
            foreach (array_keys($f['p']) as $k) {
                $fields[$k] = true;
            }
        }
        $fields = array_keys($fields);

        return [
            'features' => $features, 'bbox' => $box, 'geographic' => $geographic, 'crs' => $layer['crs'] ?? null,
            'geometry' => count($kinds) > 1 ? 'mixed' : ['P' => 'point', 'L' => 'line', 'A' => 'polygon'][$kinds[0]],
            'fields' => $fields, 'link_field' => $link = self::guessField($features, $fields, ['id', 'name', 'code', 'no', 'number']),
            'label_field' => $link,
        ];
    }

    /** UTM (WGS 84) easting / northing to [longitude, latitude] - the usual series (Snyder), well under a metre. */
    public static function utmToLonLat(float $e, float $n, int $zone, bool $south = false): array
    {
        $a = 6378137.0;
        $e2 = 0.00669438;
        $ep2 = $e2 / (1 - $e2);
        $k0 = 0.9996;
        $x = $e - 500000.0;
        $y = $south ? $n - 10000000.0 : $n;
        $mu = $y / $k0 / ($a * (1 - $e2 / 4 - 3 * $e2 ** 2 / 64 - 5 * $e2 ** 3 / 256));
        $e1 = (1 - sqrt(1 - $e2)) / (1 + sqrt(1 - $e2));
        $phi = $mu + (3 * $e1 / 2 - 27 * $e1 ** 3 / 32) * sin(2 * $mu) + (21 * $e1 ** 2 / 16 - 55 * $e1 ** 4 / 32) * sin(4 * $mu)
            + (151 * $e1 ** 3 / 96) * sin(6 * $mu) + (1097 * $e1 ** 4 / 512) * sin(8 * $mu);
        $sin = sin($phi);
        $cos = cos($phi);
        $tan = tan($phi);
        $n1 = $a / sqrt(1 - $e2 * $sin ** 2);
        $t1 = $tan ** 2;
        $c1 = $ep2 * $cos ** 2;
        $r1 = $a * (1 - $e2) / (1 - $e2 * $sin ** 2) ** 1.5;
        $d = $x / ($n1 * $k0);
        $lat = $phi - ($n1 * $tan / $r1) * ($d ** 2 / 2 - (5 + 3 * $t1 + 10 * $c1 - 4 * $c1 ** 2 - 9 * $ep2) * $d ** 4 / 24
            + (61 + 90 * $t1 + 298 * $c1 + 45 * $t1 ** 2 - 252 * $ep2 - 3 * $c1 ** 2) * $d ** 6 / 720);
        $lon = ($d - (1 + 2 * $t1 + $c1) * $d ** 3 / 6 + (5 - 2 * $c1 + 28 * $t1 - 3 * $c1 ** 2 + 8 * $ep2 + 24 * $t1 ** 2) * $d ** 5 / 120) / $cos;

        return [rad2deg($lon) + ($zone - 1) * 6 - 180 + 3, rad2deg($lat)];
    }

    /** The first attribute whose name says id / name / code and has values. */
    private static function guessField(array $features, array $fields, array $words): ?string
    {
        foreach ($words as $w) {
            foreach ($fields as $f) {
                if (preg_match('/(^|_)' . $w . '($|_)/i', $f) && self::values($features, $f)) {
                    return $f;
                }
            }
        }

        return $fields[0] ?? null;
    }

    /** The distinct values of an attribute, in the order first seen, with how many features have each. */
    public static function values(array $features, ?string $field): array
    {
        if (!$field) {
            return [];
        }
        $out = [];
        foreach ($features as $f) {
            $v = self::text($f['p'][$field] ?? null);
            if ($v !== '') {
                $out[$v] = ($out[$v] ?? 0) + 1;
            }
        }

        return $out;
    }

    public static function text($v): string
    {
        return $v === null || is_bool($v) ? '' : mb_substr(trim((string) $v), 0, 191);
    }

    // ------------------------------------------------------------------ linking and the map

    public static function layers(Project $project): Collection
    {
        return DB::table('tracker_map_layers')->where('project_id', $project->id)->orderBy('sort')->orderBy('id')->get();
    }

    /** The work a feature can be linked to: Epics and Work items (and Tasks), in tree order. */
    public static function workOptions(array $t): array
    {
        $out = [];
        $walk = function ($task, $depth) use (&$walk, &$out, $t) {
            $out[] = ['id' => $task->id, 'name' => $task->heading, 'level' => $task->work_type ?: 'task', 'depth' => $depth];
            foreach ($t['children']->get($task->id, collect()) as $kid) {
                $walk($kid, $depth + 1);
            }
        };
        foreach ($t['epics'] as $e) {
            $walk($e, 0);
        }
        foreach ($t['loose'] as $l) {
            $walk($l, 0);
        }

        return $out;
    }

    /**
     * Match values to work by name: the same name first, then a work name that has the value as a whole word
     * ("Masts A1-A20" does not match "A2"; "Survey M-NW-02" matches "M-NW-02"). Work items before Epics and Tasks.
     * @return array<string, int> value => task id
     */
    public static function autoMatch(array $values, array $work): array
    {
        $rank = ['item' => 0, 'epic' => 1, 'task' => 2];
        usort($work, fn ($a, $b) => [$rank[$a['level']] ?? 3, mb_strlen($a['name'])] <=> [$rank[$b['level']] ?? 3, mb_strlen($b['name'])]);
        $out = [];
        foreach ($values as $v) {
            $v = (string) $v;
            $lv = mb_strtolower($v);
            $hit = null;
            foreach ($work as $w) {
                if (mb_strtolower(trim($w['name'])) === $lv) {
                    $hit = $w['id'];
                    break;
                }
            }
            if (!$hit && mb_strlen($v) >= 2) {
                $re = '/(?<![\p{L}\p{N}_-])' . preg_quote($v, '/') . '(?![\p{L}\p{N}_-])/iu';
                foreach ($work as $w) {
                    if (preg_match($re, $w['name'])) {
                        $hit = $w['id'];
                        break;
                    }
                }
            }
            if ($hit) {
                $out[$v] = $hit;
            }
        }

        return $out;
    }

    /**
     * Everything the map draws: the layers (features with their link value and label) and the work they point at, with
     * its step, colour and progress.
     */
    public static function mapData(Project $project, array $t, array $gantt): array
    {
        $rows = collect($gantt)->keyBy('id');
        $layers = [];
        $usedTasks = [];
        foreach (self::layers($project) as $i => $layer) {
            $links = DB::table('tracker_map_links')->where('layer_id', $layer->id)->pluck('task_id', 'value')->all();
            $features = json_decode((string) $layer->features, true) ?: [];
            $out = [];
            foreach ($features as $f) {
                $v = self::text($layer->link_field ? ($f['p'][$layer->link_field] ?? null) : null);
                $task = $v !== '' && isset($links[$v]) && $rows->has($links[$v]) ? (int) $links[$v] : null;
                if ($task) {
                    $usedTasks[$task] = true;
                }
                $out[] = ['g' => $f['g'], 'c' => $f['c'], 'v' => $v, 'l' => self::text($layer->label_field ? ($f['p'][$layer->label_field] ?? null) : null) ?: $v, 't' => $task,
                    'p' => array_slice($f['p'], 0, 12, true)];
            }
            $layers[] = ['id' => $layer->id, 'name' => $layer->name, 'geographic' => (bool) $layer->geographic, 'color' => $layer->color ?: self::PALETTE[$i % count(self::PALETTE)],
                'geometry' => $layer->geometry, 'linkField' => $layer->link_field, 'features' => $out];
        }

        $work = [];
        foreach (array_keys($usedTasks) as $id) {
            $r = $rows[$id];
            $work[$id] = ['name' => $r['name'], 'level' => $r['level'], 'step' => $r['step'] ?: 'No step yet', 'color' => $r['color'], 'done' => $r['done'],
                'pct' => $r['pct'], 'late' => $r['late'], 'people' => $r['people'], 'due' => $r['end']];
        }

        $legend = [];
        foreach ($t['stages'] as $i => $s) {
            $legend[] = ['name' => $s->name, 'color' => $s->is_done ? '#12b76a' : $s->colour($i), 'done' => (bool) $s->is_done];
        }

        return ['layers' => $layers, 'work' => $work, 'legend' => $legend];
    }

    /** How much of the map is done: features linked, and features whose work is finished. */
    public static function progress(array $map): array
    {
        $all = $linked = $done = 0;
        $bySteps = [];
        foreach ($map['layers'] as $l) {
            foreach ($l['features'] as $f) {
                $all++;
                if ($f['t']) {
                    $linked++;
                    $w = $map['work'][$f['t']];
                    $done += $w['done'] ? 1 : 0;
                    $bySteps[$w['done'] ? 'Done' : $w['step']] = ($bySteps[$w['done'] ? 'Done' : $w['step']] ?? 0) + 1;
                }
            }
        }

        return ['all' => $all, 'linked' => $linked, 'done' => $done, 'pct' => $linked ? (int) round($done / $linked * 100) : 0, 'bySteps' => $bySteps];
    }
}
