<?php

/*
 * Draws the medium, hard and Monza presets into their text files.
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
 * @param  list<array{float, float}>  $points  the road goes through these, first = start
 * @param  list<array{string, float, float, float}>  $patches  [cell, x, y, radius] painted on the road
 */
function drawTrack(string $file, array $points, float $radius, array $patches = [], ?array $lake = null): void
{
    $grid = array_fill(0, HEIGHT, array_fill(0, WIDTH, '.'));

    if ($lake !== null) {
        stamp($grid, $lake[0], $lake[1], $lake[2], 'w');
    }

    $road = curve($points);
    foreach ($road as [$x, $y]) {
        // Over the lake the road is a bridge.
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

// Medium: a hairpin, an S-bend and a mud patch on the top straight.
drawTrack('medium.txt', [
    [12, 82], [42, 82], [62, 64], [46, 42], [58, 18], [92, 14], [112, 32],
    [94, 52], [112, 72], [148, 66],
], 4.5, [['m', 80, 15, 6]]);

// Hard: a narrower road, two hairpins, ice on a fast section and a bridge over a lake.
drawTrack('hard.txt', [
    [10, 14], [58, 12], [70, 28], [52, 38], [20, 40], [14, 62], [44, 86],
    [76, 76], [84, 50], [118, 44], [142, 20], [152, 48], [130, 84], [152, 90],
], 3.2, [['i', 126, 36, 7], ['i', 148, 30, 5]], [100, 50, 11]);

// Monza, rotated and simplified from the bundled centerline. The gap on the main
// straight keeps this a start-to-finish stage. Tight chicanes are enlarged for the grid.
drawTrack('monza.txt', [
    [72, 13], [94, 15], [100, 19], [108, 16], [122, 18],
    [133, 25], [139, 40], [140, 57], [145, 62], [143, 69],
    [149, 83], [145, 89], [130, 90], [124, 81], [116, 68],
    [96, 46], [88, 39], [80, 39], [73, 32], [62, 30],
    [17, 26], [11, 21], [15, 15], [25, 11], [39, 10], [54, 11],
], 4.0);
