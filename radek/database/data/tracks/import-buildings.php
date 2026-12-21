<?php

/*
 * Downloads the real OpenStreetMap building footprints around each circuit and writes
 * them in grid-cell coordinates as static JSON: public/data/buildings/<key>.json.
 *
 * The grid maths is copied from import-circuits.php (project(), METERS_PER_CELL, MARGIN,
 * CIRCUITS); that script is not required because it runs the import on include.
 *
 * Usage: php database/data/tracks/import-buildings.php [key ...]
 * With no keys, every key of CIRCUITS is imported.
 */

// The Nordschleife grid's distance map alone outgrows PHP's default 128 MB.
ini_set('memory_limit', '1G');

const METERS_PER_CELL = 5.0;
const MARGIN = 8;

/** [key => [geojson file, Czech name]]. */
const CIRCUITS = [
    'monaco' => ['mc-1929.geojson', 'Monako', 'hard', 'pretrained-hard.json'],
    'silverstone' => ['gb-1948.geojson', 'Silverstone'],
    'spa' => ['be-1925.geojson', 'Spa-Francorchamps'],
    'monza-gp' => ['it-1922.geojson', 'Monza GP', 'medium', 'pretrained-monza.json'],
    'suzuka' => ['jp-1962.geojson', 'Suzuka'],
    'nordschleife' => ['de-nordschleife.geojson', 'Nordschleife'],
    'baku' => ['az-2016.geojson', 'Baku'],
    'red-bull-ring' => ['at-1969.geojson', 'Red Bull Ring', 'easy', 'pretrained.json'],
    'zandvoort' => ['nl-1948.geojson', 'Zandvoort', 'medium', 'pretrained-medium.json'],
    'imola' => ['it-1953.geojson', 'Imola'],
    'bahrain' => ['bh-2002.geojson', 'Bahrajn'],
];

/** Longitude/latitude to metres, x east and y south, so y grows downwards like the grid. */
function project(array $coordinates, ?float $lat0 = null): array
{
    // Buildings must use the circuit's lat0, or each footprint drifts by its own cos(lat).
    $lat0 ??= deg2rad(array_sum(array_column($coordinates, 1)) / count($coordinates));

    return array_map(fn ($c) => [$c[0] * 111320 * cos($lat0), -$c[1] * 110540], $coordinates);
}

/** The grid cells are drivable when they are neither grass ('.') nor a wall ('w'). */
function isDrivable(string $cell): bool
{
    return $cell !== '.' && $cell !== 'w';
}

/** Read database/data/tracks/<key>.txt: one row per line, one cell per character. */
function loadGrid(string $key, string $tracksDir): array
{
    $text = file_get_contents($tracksDir.'/'.$key.'.txt');
    $lines = [];
    foreach (explode("\n", $text) as $line) {
        $line = rtrim($line, "\r");
        if ($line !== '') {
            $lines[] = $line;
        }
    }
    $width = 0;
    foreach ($lines as $line) {
        $width = max($width, strlen($line));
    }
    $grid = [];
    foreach ($lines as $line) {
        $row = str_split($line);
        while (count($row) < $width) {
            $row[] = '.';
        }
        $grid[] = $row;
    }

    return ['width' => $width, 'height' => count($grid), 'grid' => $grid];
}

/** Copy of the import() grid setup: lat0, minX, minY, width and height for one circuit. */
function loadCircuit(string $key, string $circuitsDir): array
{
    $file = CIRCUITS[$key][0];
    $geojson = json_decode(file_get_contents($circuitsDir.'/'.$file), true, flags: JSON_THROW_ON_ERROR);
    $coordinates = $geojson['features'][0]['geometry']['coordinates'];
    if ($coordinates[0] === end($coordinates)) {
        array_pop($coordinates); // the curve closes itself
    }

    $metres = project($coordinates);
    $minX = min(array_column($metres, 0));
    $minY = min(array_column($metres, 1));
    $lat0 = deg2rad(array_sum(array_column($coordinates, 1)) / count($coordinates));

    $points = array_map(fn ($p) => [($p[0] - $minX) / METERS_PER_CELL + MARGIN, ($p[1] - $minY) / METERS_PER_CELL + MARGIN], $metres);
    $width = (int) ceil(max(array_column($points, 0))) + MARGIN;
    $height = (int) ceil(max(array_column($points, 1))) + MARGIN;

    return ['lat0' => $lat0, 'minX' => $minX, 'minY' => $minY, 'width' => $width, 'height' => $height];
}

/** Lon/lat bbox of the whole grid (cell coords 0..width, 0..height), by inverting the projection. */
function gridLonLatBounds(array $circuit, int $width, int $height): array
{
    $lonAt = function (float $cx) use ($circuit): float {
        $mx = $circuit['minX'] + ($cx - MARGIN) * METERS_PER_CELL;

        return $mx / (111320 * cos($circuit['lat0']));
    };
    $latAt = function (float $cy) use ($circuit): float {
        $my = $circuit['minY'] + ($cy - MARGIN) * METERS_PER_CELL;

        return -$my / 110540;
    };
    // bbox clause order: (s, w, n, e) = (min lat, min lon, max lat, max lon)
    $s = min($latAt(0), $latAt($height));
    $w = min($lonAt(0), $lonAt($width));
    $n = max($latAt(0), $latAt($height));
    $e = max($lonAt(0), $lonAt($width));

    return ['s' => $s, 'w' => $w, 'n' => $n, 'e' => $e];
}

/** `[out:json][timeout:120];(way["building"] (s,w,n,e););out geom;` */
function overpassQuery(array $bounds): string
{
    return '[out:json][timeout:120];(way["building"] ('.
        sprintf('%.6f', $bounds['s']).','.sprintf('%.6f', $bounds['w']).','.
        sprintf('%.6f', $bounds['n']).','.sprintf('%.6f', $bounds['e']).'););out geom;';
}

const OVERPASS_ENDPOINTS = [
    'https://overpass-api.de/api/interpreter',
    'https://overpass.private.coffee/api/interpreter',
    'https://maps.mail.ru/osm/tools/overpass/api/interpreter',
];

function overpassPost(string $data, string $endpoint): ?array
{
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => 'data='.rawurlencode($data),
        CURLOPT_HTTPHEADER => ['User-Agent: neuroauta-importer', 'Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT => 130,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code !== 200) {
        fwrite(STDERR, "Overpass HTTP $code: ".substr(strip_tags((string) $resp), 0, 300)."\n");

        return null;
    }
    $decoded = json_decode($resp, true);

    return is_array($decoded) ? $decoded : null;
}

/**
 * Each public endpoint in turn, three rounds with a growing pause; null when none answers.
 * Answers are cached in the system temp dir, so tuning the filters does not refetch.
 */
function fetchOverpass(string $query): ?array
{
    $cache = sys_get_temp_dir().'/neuroauta-overpass-'.md5($query).'.json';
    if (is_file($cache)) {
        return json_decode(file_get_contents($cache), true);
    }
    for ($round = 0; $round < 3; $round++) {
        if ($round > 0) {
            sleep(30 * $round);
        }
        foreach (OVERPASS_ENDPOINTS as $endpoint) {
            $data = overpassPost($query, $endpoint);
            if ($data !== null) {
                file_put_contents($cache, json_encode($data));

                return $data;
            }
        }
    }

    return null;
}

/** Way geometry: inlined "geometry" points, or resolved through the node map. */
function wayCoordinates(array $way, array $nodes): ?array
{
    if (isset($way['geometry']) && is_array($way['geometry'])) {
        $coords = [];
        foreach ($way['geometry'] as $point) {
            if (!isset($point['lon'], $point['lat'])) {
                continue;
            }
            $coords[] = [$point['lon'], $point['lat']];
        }

        return $coords;
    }
    $coords = [];
    foreach ($way['nodes'] ?? [] as $id) {
        if (isset($nodes[$id])) {
            $coords[] = [$nodes[$id]['lon'], $nodes[$id]['lat']];
        }
    }

    return $coords;
}

/** Shoelace area, in square metres, of a polygon given in metres. */
function polygonArea(array $points): float
{
    $n = count($points);
    if ($n < 3) {
        return 0.0;
    }
    $sum = 0.0;
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        $sum += $points[$i][0] * $points[$j][1] - $points[$j][0] * $points[$i][1];
    }

    return abs($sum) / 2.0;
}

/** Area centroid of a polygon given in cell coordinates. */
function polygonCentroid(array $points): array
{
    $n = count($points);
    if ($n < 3) {
        return [0.0, 0.0];
    }
    $sum = 0.0;
    $cx = 0.0;
    $cy = 0.0;
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        $cross = $points[$i][0] * $points[$j][1] - $points[$j][0] * $points[$i][1];
        $sum += $cross;
        $cx += ($points[$i][0] + $points[$j][0]) * $cross;
        $cy += ($points[$i][1] + $points[$j][1]) * $cross;
    }
    $sum /= 2.0;
    if (abs($sum) < 1e-12) {
        return [0.0, 0.0];
    }

    return [$cx / (6.0 * $sum), $cy / (6.0 * $sum)];
}

/** True when the point lies on a drivable cell or within $clearance cells of one. */
function pointNearRoad(array $p, array $grid, float $clearance = 1.5): bool
{
    $px = $p[0];
    $py = $p[1];
    $width = $grid['width'];
    $height = $grid['height'];
    $iMin = max(0, (int) floor($px) - 2);
    $iMax = min($width - 1, (int) ceil($px) + 2);
    $jMin = max(0, (int) floor($py) - 2);
    $jMax = min($height - 1, (int) ceil($py) + 2);
    for ($i = $iMin; $i <= $iMax; $i++) {
        for ($j = $jMin; $j <= $jMax; $j++) {
            if (!isDrivable($grid['grid'][$j][$i])) {
                continue;
            }
            // Distance from the point to the cell square [i,i+1] x [j,j+1].
            $dx = max(0.0, $i - $px, $px - ($i + 1));
            $dy = max(0.0, $j - $py, $py - ($j + 1));
            if (hypot($dx, $dy) <= $clearance) {
                return true;
            }
        }
    }

    return false;
}

/** Distance from the point to the line through a and c; collinear within $tol cells. */
function collinearWithin(array $a, array $b, array $c, float $tol): bool
{
    $acx = $c[0] - $a[0];
    $acy = $c[1] - $a[1];
    $len = hypot($acx, $acy);
    if ($len < 1e-9) {
        return true;
    }
    $cross = abs(($b[0] - $a[0]) * $acy - ($b[1] - $a[1]) * $acx);

    return ($cross / $len) <= $tol;
}

/** Remove vertices whose neighbours are collinear within 0.05 cells. */
function simplifyCollinear(array $pts): array
{
    if (count($pts) <= 3) {
        return $pts;
    }
    $changed = true;
    while ($changed && count($pts) > 3) {
        $changed = false;
        $n = count($pts);
        for ($i = 0; $i < $n; $i++) {
            $a = $pts[($i - 1 + $n) % $n];
            $b = $pts[$i];
            $c = $pts[($i + 1) % $n];
            if (collinearWithin($a, $b, $c, 0.05)) {
                array_splice($pts, $i, 1);
                $changed = true;
                break;
            }
        }
    }

    return $pts;
}

/** Real metres from the tags: height, else building:levels*3.2+1, else the building kind. */
function buildingHeight(array $tags): int
{
    $h = null;
    if (isset($tags['height'])) {
        $v = (string) $tags['height'];
        if (preg_match('/^\s*-?\d+(\.\d+)?/', $v, $m)) {
            $h = (float) $m[0];
        }
    }
    if ($h === null && isset($tags['building:levels'])) {
        $h = ((float) $tags['building:levels']) * 3.2 + 1;
    }
    if ($h === null) {
        $b = (string) ($tags['building'] ?? '');
        $h = match (true) {
            in_array($b, ['house', 'detached', 'semidetached_house', 'bungalow'], true) => 7,
            in_array($b, ['garage', 'garages', 'shed', 'hut', 'carport'], true) => 3,
            $b === 'apartments' => 16,
            in_array($b, ['industrial', 'warehouse'], true) => 9,
            in_array($b, ['commercial', 'retail', 'office'], true) => 12,
            $b === 'church' => 18,
            default => 9,
        };
    }
    if ($h < 2) {
        $h = 2;
    }
    if ($h > 200) {
        $h = 200;
    }

    return (int) round($h);
}

/** house types, shed types, industrial types, else residential below 200 m², else block. */
function buildingKind(array $tags, float $area): string
{
    $b = (string) ($tags['building'] ?? '');
    if (in_array($b, ['house', 'detached', 'semidetached_house', 'bungalow', 'farm'], true)) {
        return 'house';
    }
    if (in_array($b, ['garage', 'garages', 'shed', 'hut', 'carport', 'roof'], true)) {
        return 'shed';
    }
    if (in_array($b, ['industrial', 'warehouse', 'hangar'], true)) {
        return 'industrial';
    }
    if ($area < 200.0) {
        return 'residential';
    }

    return 'block';
}

/** BFS distance map over the grid: steps to the nearest drivable cell, -1 when unreachable. */
function bfsDistanceMap(array $grid): array
{
    $width = $grid['width'];
    $height = $grid['height'];
    $dist = [];
    $queue = [];
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            if (isDrivable($grid['grid'][$y][$x])) {
                $dist[$y][$x] = 0;
                $queue[] = [$x, $y];
            } else {
                $dist[$y][$x] = -1;
            }
        }
    }
    $head = 0;
    while ($head < count($queue)) {
        [$x, $y] = $queue[$head++];
        $d = $dist[$y][$x];
        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
            $nx = $x + $dx;
            $ny = $y + $dy;
            if ($nx < 0 || $nx >= $width || $ny < 0 || $ny >= $height) {
                continue;
            }
            if ($dist[$ny][$nx] === -1) {
                $dist[$ny][$nx] = $d + 1;
                $queue[] = [$nx, $ny];
            }
        }
    }

    return $dist;
}

/** BFS distance of a centroid to the nearest drivable cell (value of the containing cell). */
function buildingDistance(array $cent, array $dist, int $width, int $height): int
{
    $ix = (int) floor($cent[0]);
    $iy = (int) floor($cent[1]);
    if ($ix < 0) {
        $ix = 0;
    }
    if ($ix >= $width) {
        $ix = $width - 1;
    }
    if ($iy < 0) {
        $iy = 0;
    }
    if ($iy >= $height) {
        $iy = $height - 1;
    }

    return $dist[$iy][$ix];
}

/** True when any vertex, or any point every half cell along an edge, is near a drivable cell. */
function outlineNearRoad(array $pts, array $grid, float $clearance): bool
{
    $n = count($pts);
    for ($i = 0; $i < $n; $i++) {
        $a = $pts[$i];
        $b = $pts[($i + 1) % $n];
        $steps = max(1, (int) ceil(hypot($b[0] - $a[0], $b[1] - $a[1]) * 2));
        for ($k = 0; $k < $steps; $k++) {
            $t = $k / $steps;
            if (pointNearRoad([$a[0] + ($b[0] - $a[0]) * $t, $a[1] + ($b[1] - $a[1]) * $t], $grid, $clearance)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The game's road is wider than a real street (Monaco's are ~10 m, the grid road ~20 m), so a
 * building that fronts the circuit overlaps it. Such a building shrinks towards its centroid,
 * down to half its size, until it clears the road; null when even that is not enough.
 */
function clearOfRoad(array $cells, array $grid): ?array
{
    $centroid = polygonCentroid($cells);
    if (pointNearRoad($centroid, $grid, 1.0)) {
        return null;
    }
    for ($scale = 1.0; $scale >= 0.5 - 1e-9; $scale -= 0.05) {
        $scaled = array_map(fn ($c) => [
            round($centroid[0] + ($c[0] - $centroid[0]) * $scale, 1),
            round($centroid[1] + ($c[1] - $centroid[1]) * $scale, 1),
        ], $cells);
        if (! outlineNearRoad($scaled, $grid, 0.5)) {
            return $scaled;
        }
    }

    return null;
}

/** Turn one Overpass way into a building record, or null when it is dropped. */
function importBuilding(array $way, array $circuit, array $grid, array $nodes): ?array
{
    $tags = $way['tags'] ?? [];
    if (($tags['building'] ?? '') === 'no') {
        return null; // mapped as explicitly not a building
    }
    $coords = wayCoordinates($way, $nodes);
    if ($coords === null || count($coords) < 2) {
        return null;
    }
    if ($coords[0] === $coords[count($coords) - 1]) {
        array_pop($coords); // the outline closes itself
    }
    if (count($coords) < 3) {
        return null; // fewer than 3 vertices
    }
    $metres = project($coords, $circuit['lat0']);
    $area = polygonArea($metres);
    if ($area < 30.0) {
        return null; // real area below 30 m² (1 cell = 25 m²)
    }

    $cells = [];
    foreach ($metres as $m) {
        $cx = ($m[0] - $circuit['minX']) / METERS_PER_CELL + MARGIN;
        $cy = ($m[1] - $circuit['minY']) / METERS_PER_CELL + MARGIN;
        $cells[] = [$cx, $cy];
    }
    foreach ($cells as &$c) {
        $c[0] = round($c[0], 1);
        $c[1] = round($c[1], 1);
    }
    unset($c);

    foreach ($cells as $c) {
        if ($c[0] < 0 || $c[0] > $grid['width'] || $c[1] < 0 || $c[1] > $grid['height']) {
            return null; // vertex outside the grid
        }
    }

    $cells = clearOfRoad($cells, $grid);
    if ($cells === null) {
        return null;
    }

    $pts = simplifyCollinear($cells);
    if (count($pts) < 3) {
        return null;
    }

    $p = [];
    foreach ($pts as $pt) {
        $p[] = $pt[0];
        $p[] = $pt[1];
    }
    $cent = polygonCentroid($pts);

    return [
        'p' => $p,
        'h' => buildingHeight($tags),
        'k' => buildingKind($tags, $area),
        'cx' => $cent[0],
        'cy' => $cent[1],
    ];
}

$tracksDir = __DIR__;
$circuitsDir = __DIR__.'/../circuits/';
$repoRoot = dirname(__DIR__, 3);
$buildingsDir = $repoRoot.'/public/data/buildings/';

$keys = array_slice($argv, 1);
if ($keys === []) {
    $keys = array_keys(CIRCUITS);
}

foreach ($keys as $i => $key) {
    if (!isset(CIRCUITS[$key])) {
        echo "$key: unknown circuit\n";
        continue;
    }
    if ($i > 0) {
        sleep(5); // 5 s between circuits
    }
    $circuit = loadCircuit($key, $circuitsDir);
    $grid = loadGrid($key, $tracksDir);

    $bounds = gridLonLatBounds($circuit, $grid['width'], $grid['height']);
    $data = fetchOverpass(overpassQuery($bounds));
    if ($data === null) {
        echo "$key: Overpass unreachable, skipped\n";
        continue;
    }

    $nodes = [];
    $ways = [];
    foreach ($data['elements'] ?? [] as $element) {
        if (($element['type'] ?? '') === 'node') {
            if (isset($element['lat'], $element['lon'])) {
                $nodes[$element['id']] = $element;
            }
        } elseif (($element['type'] ?? '') === 'way') {
            $ways[$element['id']] = $element;
        }
    }
    ksort($ways);
    $fetched = count($ways);

    $dist = bfsDistanceMap($grid);
    $buildings = [];
    foreach ($ways as $id => $way) {
        $b = importBuilding($way, $circuit, $grid, $nodes);
        if ($b === null) {
            continue;
        }
        $b['index'] = count($buildings);
        $b['dist'] = buildingDistance([$b['cx'], $b['cy']], $dist, $grid['width'], $grid['height']);
        $buildings[] = $b;
    }

    // Keep at most 5000 buildings per circuit: nearest to the nearest drivable cell first.
    usort($buildings, fn ($a, $b) => $a['dist'] <=> $b['dist'] ?: $a['index'] <=> $b['index']);
    $buildings = array_slice($buildings, 0, 5000);

    $out = [
        'source' => '© OpenStreetMap contributors, ODbL',
        'width' => $grid['width'],
        'height' => $grid['height'],
        'buildings' => [],
    ];
    foreach ($buildings as $b) {
        $out['buildings'][] = ['p' => $b['p'], 'h' => $b['h'], 'k' => $b['k']];
    }

    if (!is_dir($buildingsDir)) {
        mkdir($buildingsDir, 0777, true);
    }
    $file = $buildingsDir.'/'.$key.'.json';
    file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

    printf("%s: fetched %d, kept %d, %s\n", $key, $fetched, count($out['buildings']), number_format(filesize($file) / 1024, 1)." KB");
}
