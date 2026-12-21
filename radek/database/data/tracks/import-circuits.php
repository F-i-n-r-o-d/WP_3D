<?php

/*
 * Draws the real circuits of the season (Monaco, Silverstone, Spa, Monza, Suzuka and the
 * Nordschleife) from their centrelines in database/data/circuits/*.geojson.
 * Run once with `php database/data/tracks/import-circuits.php`; it writes one .txt per
 * circuit and circuits.json, which the seeder reads.
 *
 * Unlike draw-presets.php, the geometry is not drawn by hand: every circuit keeps its real
 * shape at one common scale (METERS_PER_CELL), so a car meets the same road width and the
 * same corner radii it would meet on any other circuit of the season.
 *
 * A circuit is a closed lap. A short wall cuts the road just behind the start line and the
 * finish lies just in front of the wall, so the only way from the start to the finish is
 * the whole lap forwards: a car that reverses hits the wall.
 */

use App\Neuro\TrackGrid;

require __DIR__.'/../../../vendor/autoload.php';

const METERS_PER_CELL = 5.0;
// Road half-width in cells: about 20 m of road. The closest two separate parts of any
// circuit come is 28 m (Monaco's harbour, the Nordschleife near the Karussell), so a wider
// road would merge them into a shortcut.
const ROAD_RADIUS = 2.0;
const MARGIN = 8;
// Time limit: this many steps per cell of centreline. A car at full speed moves one cell a
// step, so 2.5 leaves room for braking into slow corners.
const STEPS_PER_CELL = 2.5;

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
function project(array $coordinates): array
{
    $lat0 = deg2rad(array_sum(array_column($coordinates, 1)) / count($coordinates));

    return array_map(fn ($c) => [$c[0] * 111320 * cos($lat0), -$c[1] * 110540], $coordinates);
}

/** Closed Catmull-Rom curve through the points, about every 0.25 cells. */
function closedCurve(array $points, bool $limitTangents = false): array
{
    $n = count($points);
    $result = [];
    for ($i = 0; $i < $n; $i++) {
        [$p0, $p1, $p2, $p3] = [$points[($i - 1 + $n) % $n], $points[$i], $points[($i + 1) % $n], $points[($i + 2) % $n]];
        if ($limitTangents) {
            // Short turns next to long straights can otherwise curl back on themselves.
            $length = hypot($p2[0] - $p1[0], $p2[1] - $p1[1]);
            $p0 = limitChord($p1, $p0, $length);
            $p3 = limitChord($p2, $p3, $length);
        }
        $steps = max(1, (int) ceil(hypot($p2[0] - $p1[0], $p2[1] - $p1[1]) * 4));
        for ($s = 0; $s < $steps; $s++) {
            $t = $s / $steps;
            $point = [];
            foreach ([0, 1] as $a) {
                $point[$a] = 0.5 * (2 * $p1[$a] + (-$p0[$a] + $p2[$a]) * $t
                    + (2 * $p0[$a] - 5 * $p1[$a] + 4 * $p2[$a] - $p3[$a]) * $t ** 2
                    + (-$p0[$a] + 3 * $p1[$a] - 3 * $p2[$a] + $p3[$a]) * $t ** 3);
            }
            $result[] = $point;
        }
    }

    return $result;
}

function limitChord(array $from, array $to, float $length): array
{
    $dx = $to[0] - $from[0];
    $dy = $to[1] - $from[1];
    $scale = min(1, $length / max(0.0001, hypot($dx, $dy)));

    return [$from[0] + $dx * $scale, $from[1] + $dy * $scale];
}

/** Generate height grid per docs/physics-v2.md spec. */
function generateHeights(string $key, string $file, int $width, int $height, array $road, int $nRoad, array $curveIndex): string
{
    $geojsonBase = pathinfo($file, PATHINFO_FILENAME); // e.g. az-2016
    $elevFile = __DIR__.'/../circuits/elevation/'.$geojsonBase.'.json';
    $heightsFilename = $key.'.heights.json';

    if (!file_exists($elevFile)) {
        // No elevation data; produce empty heights
        $every = 4;
        $w = (int) floor(($width - 1) / $every) + 2;
        $h = (int) floor(($height - 1) / $every) + 2;
        $dm = array_fill(0, $w * $h, 0);
        file_put_contents(__DIR__.'/'.$heightsFilename, json_encode(['every'=>4,'w'=>$w,'h'=>$h,'dm'=>$dm], JSON_NUMERIC_CHECK));
        return $heightsFilename;
    }

    $elev = json_decode(file_get_contents($elevFile), true, flags: JSON_THROW_ON_ERROR);
    $heights = $elev['heights']; // one per coordinate, before importer pops duplicate closing point
    $numHeights = count($heights);

    // Read the full geojson to determine effective point count (after popping duplicate)
    $fullGeojson = __DIR__.'/../circuits/'.$file;
    $geojson = json_decode(file_get_contents($fullGeojson), true, flags: JSON_THROW_ON_ERROR);
    $origCoordinates = $geojson['features'][0]['geometry']['coordinates'];
    $firstLastSame = $origCoordinates[0][0] == $origCoordinates[count($origCoordinates)-1][0]
        && $origCoordinates[0][1] == $origCoordinates[count($origCoordinates)-1][1];
    $effPointCount = $firstLastSame ? count($origCoordinates) - 1 : count($origCoordinates);
    // $numHeights in the elevation file equals count($origCoordinates) (before pop).
    // After pop, valid indices are 0 .. $effPointCount-1.

    // Point i sits at curve sample $curveIndex[i]; the samples between two points get heights
    // interpolated linearly along the curve, wrapping from the last point back to the first.
    if ($numHeights < $effPointCount) {
        throw new RuntimeException("$key: $numHeights heights for $effPointCount points.");
    }
    $sampleHeights = array_fill(0, $nRoad, 0.0);
    for ($i = 0; $i < $effPointCount; $i++) {
        $next = ($i + 1) % $effPointCount;
        $from = $curveIndex[$i];
        $span = ($curveIndex[$next] - $from + $nRoad) % $nRoad;
        if ($span === 0) {
            continue; // the outline repeats a point
        }
        for ($k = 0; $k < $span; $k++) {
            $sampleHeights[($from + $k) % $nRoad] = $heights[$i] + ($heights[$next] - $heights[$i]) * $k / $span;
        }
    }

    // Smooth along the lap with a circular moving average over 96 samples (4 per cell, so 120 m)
    // to remove satellite noise.
    $smoothSize = 96;
    $smoothed = array_fill(0, $nRoad, 0.0);
    $half = floor($smoothSize / 2);
    for ($i = 0; $i < $nRoad; $i++) {
        $sum = 0.0;
        $count = 0;
        for ($k = 0; $k < $smoothSize; $k++) {
            $idx = ($i - $half + $k) % $nRoad;
            if ($idx < 0) $idx += $nRoad;
            $sum += $sampleHeights[$idx];
            $count++;
        }
        $smoothed[$i] = $count > 0 ? $sum / $count : 0.0;
    }

    // Build the height grid per docs/physics-v2.md:
    // every = 4, w = floor((width-1)/4)+2, h = floor((height-1)/4)+2
    // Sample (i,j) at cell corner (4i, 4j) gets the smoothed height of the nearest curve sample (any distance),
    // in decimetres, rounded int. Store dm[j*w+i].
    $every = 4;
    $w = (int) floor(($width - 1) / $every) + 2;
    $h = (int) floor(($height - 1) / $every) + 2;
    $dm = array_fill(0, $w * $h, 0);

    // For each grid cell corner (i,j) at position (4i, 4j), find the nearest curve sample and get its smoothed height.
    for ($j = 0; $j < $h; $j++) {
        for ($i = 0; $i < $w; $i++) {
            // Cell corner at (4i, 4j) in grid coordinates.
            // Find nearest road sample.
            $bestS = 0;
            $bestDist = PHP_INT_MAX;
            for ($s = 0; $s < $nRoad; $s++) {
                $rx = $road[$s][0];
                $ry = $road[$s][1];
                $dx = $rx - 4 * $i;
                $dy = $ry - 4 * $j;
                $d = hypot($dx, $dy);
                if ($d < $bestDist) {
                    $bestDist = $d;
                    $bestS = $s;
                }
            }
            // Height in decimetres, rounded int.
            $dm[$j * $w + $i] = (int) round($smoothed[$bestS] * 10);
        }
    }

    // Write database/data/tracks/<key>.heights.json as {"every":4,"w":..,"h":..,"dm":[...]}
    file_put_contents(__DIR__.'/'.$heightsFilename, json_encode(['every'=>4,'w'=>$w,'h'=>$h,'dm'=>$dm], JSON_NUMERIC_CHECK));

    return $heightsFilename;
}

/**
 * Hidden slippery patches: a few ~50 m stretches of '#' turn into 's' (grip 0.5, drawn like asphalt).
 * Seeded by the circuit key, so a re-import gives the same patches. Braking zones (the road turns
 * by more than 35 degrees within the next 60 samples) come first; every patch keeps 200 samples
 * (250 m) from the start line and from the other patches.
 */
function addSlickZones(string $key, array &$grid, int $width, int $height, array $road, int $nRoad): void
{
    $zones = $key === 'nordschleife' ? 6 : 3;
    $length = 40;
    $gap = 200;
    $radius = 2.5;
    mt_srand(crc32($key));

    $heading = [];
    for ($i = 0; $i < $nRoad; $i++) {
        $next = $road[($i + 1) % $nRoad];
        $heading[$i] = atan2($next[1] - $road[$i][1], $next[0] - $road[$i][0]);
    }
    $turn = static function (float $a, float $b): float {
        $d = abs($a - $b);

        return $d > M_PI ? 2 * M_PI - $d : $d;
    };
    $braking = [];
    for ($i = 0; $i < $nRoad; $i++) {
        for ($k = 1; $k < 60; $k++) {
            if ($turn($heading[($i + $k) % $nRoad], $heading[$i]) > deg2rad(35)) {
                $braking[] = $i;
                break;
            }
        }
    }

    // Distance around the lap; a patch covers [i, i + length), so its end must also clear the start.
    $around = static fn (int $a, int $b): int => min(abs($a - $b), $nRoad - abs($a - $b));
    $chosen = [];
    $fits = static function (int $i) use (&$chosen, $around, $gap, $length, $nRoad): bool {
        if ($around($i, 0) < $gap || $around(($i + $length) % $nRoad, 0) < $gap) {
            return false;
        }
        foreach ($chosen as $c) {
            if ($around($i, $c) < $gap) {
                return false;
            }
        }

        return true;
    };
    for ($z = 0; $z < $zones; $z++) {
        $pool = array_values(array_filter($braking, $fits));
        if ($pool === []) {
            $pool = array_values(array_filter(range(0, $nRoad - 1), $fits));
        }
        if ($pool === []) {
            break;
        }
        $chosen[] = $pool[mt_rand(0, count($pool) - 1)];
    }

    $r = (int) ceil($radius);
    foreach ($chosen as $start) {
        for ($k = 0; $k < $length; $k++) {
            [$cx, $cy] = $road[($start + $k) % $nRoad];
            for ($y = max(0, (int) floor($cy) - $r); $y <= min($height - 1, (int) ceil($cy) + $r); $y++) {
                for ($x = max(0, (int) floor($cx) - $r); $x <= min($width - 1, (int) ceil($cx) + $r); $x++) {
                    if ($grid[$y][$x] === '#' && hypot($x - $cx, $y - $cy) <= $radius) {
                        $grid[$y][$x] = 's';
                    }
                }
            }
        }
    }
}

function import(string $key, string $file, string $name, ?string $difficulty = null, ?string $starter = null): array
{
    $geojson = json_decode(file_get_contents(__DIR__.'/../circuits/'.$file), true, flags: JSON_THROW_ON_ERROR);
    $feature = $geojson['features'][0];
    $coordinates = $feature['geometry']['coordinates'];
    $landmarkIndex = array_column($feature['properties']['landmarks'] ?? [], 'index', 'name');
    if ($coordinates[0] === end($coordinates)) {
        array_pop($coordinates); // the curve closes itself
    }

    // Metres to cells, with the top-left corner of the road MARGIN cells from the edge.
    $metres = project($coordinates);
    $minX = min(array_column($metres, 0));
    $minY = min(array_column($metres, 1));
    $points = array_map(fn ($p) => [($p[0] - $minX) / METERS_PER_CELL + MARGIN, ($p[1] - $minY) / METERS_PER_CELL + MARGIN], $metres);
    $width = (int) ceil(max(array_column($points, 0))) + MARGIN;
    $height = (int) ceil(max(array_column($points, 1))) + MARGIN;

    $road = closedCurve($points, $key === 'suzuka');
    $nRoad = count($road);
    // Where each input point landed on the curve, for the landmarks.
    $curveIndex = [];
    $k = 0;
    foreach ($points as $i => $p) {
        while (hypot($road[$k][0] - $p[0], $road[$k][1] - $p[1]) > 0.01) {
            $k++;
        }
        $curveIndex[$i] = $k;
    }

    $grid = array_fill(0, $height, array_fill(0, $width, '.'));
    // Owner grid: for each cell, the index of the closest curve sample that stamped it.
    // Used for separation logic to prevent far-apart lap sections from touching.
    $owner = array_fill(0, $height, array_fill(0, $width, -1));
    // The pinned Suzuka line passes under the bridge after Degner (segment 68)
    // and over it on the back straight (137). Mark both approaches before rasterizing.
    $bridge = null;
    if ($key === 'suzuka') {
        if (! isset($points[138])) {
            throw new RuntimeException('Suzuka is missing its bridge segments.');
        }
        [$x0, $y0] = $points[137];
        [$x1, $y1] = $points[138];
        [$a, $b] = $points[68];
        [$c, $d] = $points[69];
        $angle = atan2($y1 - $y0, $x1 - $x0);
        $det = cos($angle) * ($d - $b) - sin($angle) * ($c - $a);
        if (abs($det) < 1e-8) {
            throw new RuntimeException('Suzuka bridge segments are parallel.');
        }
        $t = (($a - $x0) * ($d - $b) - ($b - $y0) * ($c - $a)) / $det;
        $u = (($a - $x0) * sin($angle) - ($b - $y0) * cos($angle)) / $det;
        if ($t < 0 || $t > hypot($x1 - $x0, $y1 - $y0) || $u < 0 || $u > 1) {
            throw new RuntimeException('Suzuka bridge segments no longer cross.');
        }
        $bridge = ['x' => $x0 + $t * cos($angle), 'y' => $y0 + $t * sin($angle), 'angle' => $angle];
    }
    foreach ($road as $i => [$cx, $cy]) {
        $surface = '#';
        if ($bridge && hypot($cx - $bridge['x'], $cy - $bridge['y']) < 22) {
            $surface = abs($i - $curveIndex[68]) < abs($i - $curveIndex[137]) ? 'D' : 'U';
        }
        for ($y = (int) floor($cy - ROAD_RADIUS); $y <= $cy + ROAD_RADIUS; $y++) {
            for ($x = (int) floor($cx - ROAD_RADIUS); $x <= $cx + ROAD_RADIUS; $x++) {
                if (hypot($x + 0.5 - $cx, $y + 0.5 - $cy) <= ROAD_RADIUS) {
                    $old = $grid[$y][$x];
                    // Track owner for separation logic (skip bridge cells U/D/X)
                    if ($old !== 'U' && $old !== 'D' && $old !== 'X') {
                        $owner[$y][$x] = $i;
                    }
                    $grid[$y][$x] = match (true) {
                        $old === 'X', $old === 'U' && $surface === 'D', $old === 'D' && $surface === 'U' => 'X',
                        $surface === '#' && $old !== '.' => $old,
                        default => $surface,
                    };
                }
            }
        }
    }

    // Separation: resolve conflicting cells where two far-apart parts of the lap touch.
    // If any 8-neighbor '#' has owner index differing by >80 in circular lap distance,
    // turn off the cell with higher owner index. Skip U/D/X cells.
    $dirs = [[-1,-1],[-1,0],[-1,1],[0,-1],[0,1],[1,-1],[1,0],[1,1]];
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            if ($grid[$y][$x] !== '#') continue;
            // Skip bridge cells
            if ($grid[$y][$x] === 'U' || $grid[$y][$x] === 'D' || $grid[$y][$x] === 'X') continue;
            $ownerA = $owner[$y][$x];
            if ($ownerA < 0) continue;
            foreach ($dirs as list($dx, $dy)) {
                $nx = $x + $dx;
                $ny = $y + $dy;
                if ($nx < 0 || $nx >= $width || $ny < 0 || $ny >= $height) continue;
                if ($grid[$ny][$nx] !== '#') continue;
                $ownerB = $owner[$ny][$nx];
                if ($ownerB < 0) continue;
                $dist = min(abs($ownerA - $ownerB), $nRoad - abs($ownerA - $ownerB));
                if ($dist > 80) {
                    // Turn off the cell with the higher owner index
                    if ($ownerA >= $ownerB) {
                        $grid[$y][$x] = '.';
                    } else {
                        $grid[$ny][$nx] = '.';
                    }
                }
            }
        }
    }

    addSlickZones($key, $grid, $width, $height, $road, $nRoad);

    // The start line, its direction t and the normal n.
    [$sx, $sy] = $road[0];
    [$ax, $ay] = $road[8];
    $angle = atan2($ay - $sy, $ax - $sx);
    [$tx, $ty] = [cos($angle), sin($angle)];
    [$nx, $ny] = [-$ty, $tx];

    // Behind the line a wall two cells thick (so no diagonal gap lets the search or a car
    // through), and in front of the wall three cells of finish.
    for ($y = (int) floor($sy - 8); $y <= $sy + 8; $y++) {
        for ($x = (int) floor($sx - 8); $x <= $sx + 8; $x++) {
            $along = ($x + 0.5 - $sx) * $tx + ($y + 0.5 - $sy) * $ty;
            $across = abs(($x + 0.5 - $sx) * $nx + ($y + 0.5 - $sy) * $ny);
            if ($across > ROAD_RADIUS + 2 || $grid[$y][$x] === '.') {
                continue;
            }
            if ($along >= -2.5 && $along < -0.5) {
                $grid[$y][$x] = '.';
            } elseif ($along >= -5.5 && $along < -2.5) {
                $grid[$y][$x] = 'F';
            }
        }
    }

    $text = implode("\n", array_map('implode', $grid))."\n";
    file_put_contents(__DIR__.'/'.$key.'.txt', $text);

    // The car starts two cells past the line.
    $startX = (int) floor($sx + 2 * $tx);
    $startY = (int) floor($sy + 2 * $ty);
    $lengthCells = 0.0;
    for ($i = 1; $i < count($road); $i++) {
        $lengthCells += hypot($road[$i][0] - $road[$i - 1][0], $road[$i][1] - $road[$i - 1][1]);
    }

    // No shortcut: the shortest way to the finish along the road must be nearly the whole
    // lap. A merge of two parts of the circuit would make it much shorter.
    $trackGrid = TrackGrid::fromText($text);
    $errors = $trackGrid->validate($startX, $startY);
    $distance = $trackGrid->distanceToFinish($startX, $startY);
    if ($errors !== [] || $distance < 0.9 * ($lengthCells - 8)) {
        throw new RuntimeException("$key: invalid ($distance cells to finish, lap ".round($lengthCells).' cells) '.implode(' ', $errors));
    }

    $landmarks = [];
    foreach ($landmarkIndex as $landmark => $index) {
        [$lx, $ly] = $road[$curveIndex[$index]];
        $landmarks[] = ['name' => $landmark, 'x' => (int) floor($lx), 'y' => (int) floor($ly)];
    }

    // Generate height grid for this circuit
    $heightsFilename = generateHeights($key, $file, $width, $height, $road, $nRoad, $curveIndex);

    printf("%s: %d x %d, lap %.0f m, %d cells to finish, start (%d, %d) %.3f\n",
        $key, $width, $height, $lengthCells * METERS_PER_CELL, $distance, $startX, $startY, $angle);

    return [
        'name' => $name,
        'file' => $key.'.txt',
        'start_x' => $startX,
        'start_y' => $startY,
        'start_angle' => round($angle, 3),
        'length_m' => (int) round($lengthCells * METERS_PER_CELL),
        'max_steps' => (int) ceil($lengthCells * STEPS_PER_CELL),
        'source' => $feature['properties']['source'] ?? 'bacinger/f1-circuits (MIT)',
        'landmarks' => $landmarks,
        ...($bridge ? ['bridge' => $bridge] : []),
        'heights' => $heightsFilename,
        ...($difficulty !== null ? ['difficulty' => $difficulty] : []),
        ...($starter !== null ? ['starter' => $starter] : []),
    ];
}

$circuits = [];
foreach (CIRCUITS as $key => $circuit) {
    [$file, $name] = $circuit;
    $circuits[$key] = import($key, $file, $name, $circuit[2] ?? null, $circuit[3] ?? null);
}
file_put_contents(__DIR__.'/circuits.json', json_encode($circuits, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
