<?php

/*
 * Draws the Kaňon (medium), Průsmyk (hard) and Monza presets into their text files.
 * Run once with `php database/data/tracks/draw-presets.php`; the seeder reads the .txt files.
 *
 * A track is drawn like with the editor's brush: a round brush of radius R is pressed
 * along a smooth curve through a few points. The curve is a Catmull-Rom spline, which
 * passes through every point. The last few cells of the road become the finish.
 */

const WIDTH = 160;
const HEIGHT = 100;

/** Point on the Catmull-Rom curve between $p1 and $p2, t from 0 to 1. */
function spline(array $p0, array $p1, array $p2, array $p3, float $t): array
{
    $point = [];
    foreach ([0, 1] as $axis) {
        $point[$axis] = 0.5 * (2 * $p1[$axis]
            + (-$p0[$axis] + $p2[$axis]) * $t
            + (2 * $p0[$axis] - 5 * $p1[$axis] + 4 * $p2[$axis] - $p3[$axis]) * $t ** 2
            + (-$p0[$axis] + 3 * $p1[$axis] - 3 * $p2[$axis] + $p3[$axis]) * $t ** 3);
    }

    return $point;
}

/** All points of the curve, about every 0.25 cells. */
function curve(array $points): array
{
    $result = [];
    $last = count($points) - 1;
    for ($i = 0; $i < $last; $i++) {
        $p0 = $points[max(0, $i - 1)];
        $p3 = $points[min($last, $i + 2)];
        $steps = (int) ceil(hypot($points[$i + 1][0] - $points[$i][0], $points[$i + 1][1] - $points[$i][1]) * 4);
        for ($s = 0; $s < $steps; $s++) {
            $result[] = spline($p0, $points[$i], $points[$i + 1], $p3, $s / $steps);
        }
    }
    $result[] = $points[$last];

    return $result;
}

function stamp(array &$grid, float $cx, float $cy, float $radius, string $cell, ?string $only = null): void
{
    for ($y = (int) floor($cy - $radius); $y <= ceil($cy + $radius); $y++) {
        for ($x = (int) floor($cx - $radius); $x <= ceil($cx + $radius); $x++) {
            $inside = $x >= 0 && $y >= 0 && $x < WIDTH && $y < HEIGHT;
            if ($inside && hypot($x + 0.5 - $cx, $y + 0.5 - $cy) <= $radius && ($only === null || $grid[$y][$x] === $only)) {
                $grid[$y][$x] = $cell;
            }
        }
    }
}

/**
 * Water drawn before the road. A river is the brush following a curve; it swells and narrows
 * on the way, so its banks are never parallel. A loose end ($taper: 'start', 'end' or 'both')
 * thins out to nothing like a spring, so no river stops with a round tip. A lake is a few
 * overlapping blobs.
 *
 * @param  array{rivers?: list<array{list<array{float, float}>, float, string}>, blobs?: list<array{float, float, float}>}  $water
 */
function drawWater(array &$grid, array $water): void
{
    foreach ($water['rivers'] ?? [] as [$points, $radius, $taper]) {
        $line = curve($points);
        $last = count($line) - 1;
        foreach ($line as $k => [$x, $y]) {
            // Two slow waves of different length (about 36 and 14 cells), so the width never repeats.
            $swell = 1 + 0.22 * sin($k / 23) + 0.14 * sin($k / 9 + 1.7);
            // Over the last 14 cells (56 points) of a loose end the river thins to a trickle.
            $fromEnd = min($taper === 'end' ? $last : $k, $taper === 'start' ? $last : $last - $k);
            $thin = min(1, 0.12 + $fromEnd / 56);
            stamp($grid, $x, $y, $radius * $swell * $thin, 'w');
        }
    }
    foreach ($water['blobs'] ?? [] as [$x, $y, $radius]) {
        stamp($grid, $x, $y, $radius, 'w');
    }
}

/**
 * @param  list<array{float, float}>  $points  the road goes through these, first = start
 * @param  list<array{string, float, float, float}>  $patches  [cell, x, y, radius] painted on the road
 * @param  array  $water  rivers and lakes, see drawWater(); the road crosses them on a bridge
 */
function drawTrack(string $file, array $points, float $radius, array $patches = [], array $water = []): void
{
    $grid = array_fill(0, HEIGHT, array_fill(0, WIDTH, '.'));

    drawWater($grid, $water);

    $road = curve($points);
    foreach ($road as [$x, $y]) {
        // Over water the road is a bridge.
        stamp($grid, $x, $y, $radius, 'b', 'w');
        stamp($grid, $x, $y, $radius, '#', '.');
    }

    foreach ($patches as [$cell, $x, $y, $r]) {
        stamp($grid, $x, $y, $r, $cell, '#');
    }

    // Finish: the road around the last point.
    [$fx, $fy] = end($road);
    stamp($grid, $fx, $fy, $radius + 1, 'F', '#');

    file_put_contents(__DIR__.'/'.$file, implode("\n", array_map('implode', $grid))."\n");
    [$sx, $sy] = $road[0];
    [$nx, $ny] = $road[8];
    printf("%s: start (%d, %d), angle %.3f\n", $file, (int) $sx, (int) $sy, atan2($ny - $sy, $nx - $sx));
}

// Kaňon (medium): a desert canyon. A switchback up the left side, an S over a river on a
// bridge, a tight hairpin at the top and sand traps (mud) at two corner exits. The river
// rises near the top of the map, dries up near the bottom and meets the road only at the bridge.
drawTrack('medium.txt', [
    [12, 88], [50, 88], [64, 78], [52, 66], [26, 64], [16, 52], [30, 40], [58, 42],
    [72, 56], [92, 60], [106, 48], [98, 32], [78, 26], [70, 14], [96, 8], [128, 12],
    [142, 28], [126, 42], [128, 60], [148, 70], [150, 90],
], 4.2, [['m', 28, 41, 5], ['m', 132, 11, 5]], ['rivers' => [[
    [[46, 3], [51, 10], [58, 20], [68, 34], [80, 44], [85, 54], [85, 63], [88, 74], [93, 86], [90, 97]], 3.0, 'both',
]]]);

// Průsmyk (hard): a snowy mountain pass on a narrow road. Four switchbacks, ice on the
// fast top section and a bridge over a mountain lake before the last climb. A creek leaves
// the lake to the right and thins out before the edge of the map.
drawTrack('hard.txt', [
    [10, 90], [42, 92], [62, 84], [44, 74], [16, 72], [12, 58], [28, 50], [62, 54],
    [80, 44], [68, 30], [40, 30], [28, 18], [48, 8], [86, 8], [102, 22], [100, 40],
    [118, 54], [146, 58], [152, 76], [132, 90], [110, 86],
], 3.2, [['i', 66, 8, 6], ['i', 150, 66, 5]], [
    'blobs' => [[101, 31, 6.5], [93, 29, 5.5], [110, 33, 6], [117, 30, 4.5]],
    'rivers' => [[[[117, 30], [130, 27], [144, 31], [157, 27]], 2.1, 'end']],
]);

// Monza, rotated and simplified from the bundled centerline. The gap on the main
// straight keeps this a start-to-finish stage. Tight chicanes are enlarged for the grid.
drawTrack('monza.txt', [
    [72, 13], [94, 15], [100, 19], [108, 16], [122, 18],
    [133, 25], [139, 40], [140, 57], [145, 62], [143, 69],
    [149, 83], [145, 89], [130, 90], [124, 81], [116, 68],
    [96, 46], [88, 39], [80, 39], [73, 32], [62, 30],
    [17, 26], [11, 21], [15, 15], [25, 11], [39, 10], [54, 11],
], 4.0);
