<?php

declare(strict_types=1);

/**
 * Shared controller for the reference driver.
 *
 * Plan:
 *   1. clearance map (steps from each cell to grass) -> widest-shortest path
 *      start -> finish (band 3, falling back to 2, then 1),
 *   2. string-pull smoothing: keep a vertex only when the straight line to the
 *      next one stays in cells with clearance >= LINE_CLEARANCE,
 *   3. pure pursuit steering to a point LA cells ahead on that path,
 *   4. speed plan: local path radius (v <= R * max_turn), a rotation budget
 *      (aligning a heading error takes steps, and steps cost distance) and a
 *      backward braking pass (v^2 shrinks by 0.1 per cell at full brake).
 *
 * Tunables come from the environment so a sweep does not need edits.
 */

use App\Neuro\Car;
use App\Neuro\TrackGrid;

function cfg_num(string $name, float $default): float
{
    $raw = getenv($name);

    return $raw === false || $raw === '' ? $default : (float) $raw;
}

define('LA_BASE', cfg_num('LA_BASE', 3.0));          // lookahead = LA_BASE + LA_PER_SPEED * speed
define('LA_PER_SPEED', cfg_num('LA_PER_SPEED', 3.0));
define('STEER_T', cfg_num('STEER_T', 4.0));          // heading error killed in this many steps
define('SPEED_GAIN', cfg_num('SPEED_GAIN', 6.0));    // throttle = (v_target - speed) * SPEED_GAIN
define('TURN_MARGIN', cfg_num('TURN_MARGIN', 0.75)); // share of max_turn used when planning speed
define('ROT_MARGIN', cfg_num('ROT_MARGIN', 1.0));    // divisor on the rotation budget
define('CURV_WINDOW', cfg_num('CURV_WINDOW', 4.0)); // cells each side used to measure radius
define('SPEED_LOOKAHEAD', (int) cfg_num('SPEED_LOOKAHEAD', 40.0));
define('MIN_SPEED', cfg_num('MIN_SPEED', 0.10));
define('LINE_CLEARANCE', (int) cfg_num('LINE_CLEARANCE', 3.0));
define('MAX_LOOK', (int) cfg_num('MAX_LOOK', 40.0)); // string-pull line-of-sight range

// ---- helpers ---------------------------------------------------------------

function clampf(float $v, float $lo, float $hi): float
{
    return $v < $lo ? $lo : ($v > $hi ? $hi : $v);
}

function normalizeAngle(float $a): float
{
    while ($a > M_PI) {
        $a -= 2 * M_PI;
    }
    while ($a < -M_PI) {
        $a += 2 * M_PI;
    }

    return $a;
}

/** Steps from every drivable cell to the nearest non-drivable cell (grass = 0). */
function clearanceMap(TrackGrid $grid): array
{
    $w = $grid->width();
    $h = $grid->height();
    $cells = $grid->cells();
    $n = $w * $h;
    $cl = array_fill(0, $n, 0);
    $queue = [];

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $i = $y * $w + $x;

            if (! str_contains(TrackGrid::DRIVABLE, $cells[$i])) {
                continue;
            }

            $edge = $x === 0 || $y === 0 || $x === $w - 1 || $y === $h - 1;

            if (! $edge) {
                foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) {
                    if (! str_contains(TrackGrid::DRIVABLE, $cells[($y + $dy) * $w + ($x + $dx)])) {
                        $edge = true;
                        break;
                    }
                }
            }

            if ($edge) {
                $cl[$i] = 1;
                $queue[] = $i;
            }
        }
    }

    for ($head = 0; $head < count($queue); $head++) {
        $i = $queue[$head];
        $x = $i % $w;
        $y = intdiv($i, $w);

        foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) {
            $nx = $x + $dx;
            $ny = $y + $dy;

            if ($nx < 0 || $ny < 0 || $nx >= $w || $ny >= $h) {
                continue;
            }

            $next = $ny * $w + $nx;

            if ($cl[$next] === 0 && str_contains(TrackGrid::DRIVABLE, $cells[$next])) {
                $cl[$next] = $cl[$i] + 1;
                $queue[] = $next;
            }
        }
    }

    return $cl;
}

/**
 * Shortest path from start to a finish cell staying inside cells with clearance >= $band.
 * Finish cells are always allowed as the goal. Returns linear indices or null.
 */
function bandPath(TrackGrid $grid, array $cl, int $startIdx, int $band): ?array
{
    $w = $grid->width();
    $h = $grid->height();
    $cells = $grid->cells();
    $n = $w * $h;

    if ($cl[$startIdx] < $band) {
        return null;
    }

    $pred = array_fill(0, $n, -2);
    $pred[$startIdx] = -1;
    $queue = [$startIdx];
    $goal = null;

    for ($head = 0; $head < count($queue) && $goal === null; $head++) {
        $i = $queue[$head];
        $x = $i % $w;
        $y = intdiv($i, $w);

        foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) {
            $nx = $x + $dx;
            $ny = $y + $dy;

            if ($nx < 0 || $ny < 0 || $nx >= $w || $ny >= $h) {
                continue;
            }

            $next = $ny * $w + $nx;

            if ($pred[$next] !== -2) {
                continue;
            }

            $isFinish = $cells[$next] === 'F';

            if (! $isFinish && $cl[$next] < $band) {
                continue;
            }

            $pred[$next] = $i;
            $queue[] = $next;

            if ($isFinish) {
                $goal = $next;
                break;
            }
        }
    }

    if ($goal === null) {
        return null;
    }

    $path = [];

    for ($i = $goal; $i !== -1; $i = $pred[$i]) {
        $path[] = $i;
    }

    return array_reverse($path);
}

function buildPath(TrackGrid $grid, array $cl, int $sx, int $sy): array
{
    $startIdx = $sy * $grid->width() + $sx;

    for ($band = min($cl[$startIdx], 3); $band >= 1; $band--) {
        $path = bandPath($grid, $cl, $startIdx, $band);

        if ($path !== null) {
            return ['cells' => $path, 'band' => $band];
        }
    }

    throw new RuntimeException('No path from start to finish.');
}

/** Straight line between two cell coordinates stays in cells with clearance >= $minCl. */
function lineClear(float $x1, float $y1, float $x2, float $y2, array $cl, int $w, int $h, int $minCl): bool
{
    $dx = $x2 - $x1;
    $dy = $y2 - $y1;
    $len = hypot($dx, $dy);

    if ($len < 1e-9) {
        return true;
    }

    $steps = (int) ceil($len * 4);

    for ($i = 0; $i <= $steps; $i++) {
        $t = $i / $steps;
        $px = (int) floor($x1 + $dx * $t);
        $py = (int) floor($y1 + $dy * $t);

        if ($px < 0 || $py < 0 || $px >= $w || $py >= $h || $cl[$py * $w + $px] < $minCl) {
            return false;
        }
    }

    return true;
}

/** String pulling: keep only the vertices of the path that can see each other. */
function stringPull(array $pathCells, array $cl, int $w, int $minCl): array
{
    $h = intdiv(count($cl), $w);
    $pts = [];

    foreach ($pathCells as $i) {
        $pts[] = [(float) ($i % $w), (float) intdiv($i, $w)];
    }

    $n = count($pts);
    $out = [$pts[0]];
    $i = 0;

    while ($i < $n - 1) {
        $best = $i + 1;

        for ($j = min($i + MAX_LOOK, $n - 1); $j > $i + 1; $j--) {
            if (lineClear($pts[$i][0], $pts[$i][1], $pts[$j][0], $pts[$j][1], $cl, $w, $h, $minCl)) {
                $best = $j;
                break;
            }
        }

        $out[] = $pts[$best];
        $i = $best;
    }

    return $out;
}

/** Polyline in cell centers, one point per cell of arc length. */
function densify(array $poly, float $step = 1.0): array
{
    $q = [[$poly[0][0] + 0.5, $poly[0][1] + 0.5]];
    $s = [0.0];
    $total = 0.0;
    $next = $step;

    for ($i = 1; $i < count($poly); $i++) {
        $a = $poly[$i - 1];
        $b = $poly[$i];
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $len = hypot($dx, $dy);

        if ($len < 1e-9) {
            continue;
        }

        $segStart = $total;
        $total += $len;

        while ($next <= $total + 1e-9) {
            $t = ($next - $segStart) / $len;
            $q[] = [$a[0] + 0.5 + $dx * $t, $a[1] + 0.5 + $dy * $t];
            $s[] = $next;
            $next += $step;
        }
    }

    if (end($s) < $total - 1e-6) {
        $last = $poly[count($poly) - 1];
        $q[] = [$last[0] + 0.5, $last[1] + 0.5];
        $s[] = $total;
    }

    return ['q' => $q, 's' => $s];
}

/** Index of the point whose arc length is closest to $target (clamped). */
function indexAtArc(array $s, float $target): int
{
    $lo = 0;
    $hi = count($s) - 1;

    if ($target <= $s[0]) {
        return 0;
    }
    if ($target >= $s[$hi]) {
        return $hi;
    }

    while ($hi - $lo > 1) {
        $mid = intdiv($lo + $hi, 2);

        if ($s[$mid] <= $target) {
            $lo = $mid;
        } else {
            $hi = $mid;
        }
    }

    return ($target - $s[$lo] <= $s[$hi] - $target) ? $lo : $hi;
}

// ---- the drive -------------------------------------------------------------

/**
 * Radius of curvature of the densified path at point $k over ±CURV_WINDOW cells.
 * INF where the window is truncated (start/end of the path).
 */
function pathRadius(array $q, array $s, int $k): float
{
    $ka = indexAtArc($s, $s[$k] - CURV_WINDOW);
    $kb = indexAtArc($s, $s[$k] + CURV_WINDOW);

    if ($ka >= $k || $kb <= $k) {
        return INF;
    }

    $arc = $s[$kb] - $s[$ka];
    $dtheta = abs(normalizeAngle(
        atan2($q[$kb][1] - $q[$k][1], $q[$kb][0] - $q[$k][0])
        - atan2($q[$k][1] - $q[$ka][1], $q[$k][0] - $q[$ka][0])
    ));

    return $dtheta > 1e-4 ? $arc / $dtheta : INF;
}

/** Direction of the path at point $k (radians), over ±CURV_WINDOW cells. */
function pathHeading(array $q, array $s, int $k): float
{
    $ka = indexAtArc($s, $s[$k] - CURV_WINDOW);
    $kb = indexAtArc($s, $s[$k] + CURV_WINDOW);

    if ($ka >= $k) {
        return atan2($q[$k][1] - $q[$kb][1], $q[$k][0] - $q[$kb][0]);
    }
    if ($kb <= $k) {
        return atan2($q[$kb][1] - $q[$k][1], $q[$kb][0] - $q[$k][0]);
    }

    return atan2($q[$kb][1] - $q[$ka][1], $q[$kb][0] - $q[$ka][0]);
}

/**
 * One control step: nearest path index, then steering and throttle.
 *
 * @return array{0: int, 1: float, 2: float, 3: float} [index, steer, throttle, vTarget]
 */
function planStep(TrackGrid $grid, array $cfg, array $q, array $s, int $idx, Car $car): array
{
    // Nearest path point, searched in a window around the last one.
    $from = max(0, $idx - 10);
    $to = min(count($q) - 1, $idx + 80);
    $bestD = INF;

    for ($k = $from; $k <= $to; $k++) {
        $d = ($q[$k][0] - $car->x) ** 2 + ($q[$k][1] - $car->y) ** 2;

        if ($d < $bestD) {
            $bestD = $d;
            $idx = $k;
        }
    }

    // --- steering: pure pursuit to a point LA cells ahead on the path ---
    $lookahead = LA_BASE + LA_PER_SPEED * $car->speed;
    $aimK = indexAtArc($s, $s[$idx] + $lookahead);
    $err = normalizeAngle(atan2($q[$aimK][1] - $car->y, $q[$aimK][0] - $car->x) - $car->angle);
    $steer = clampf($err / (STEER_T * $cfg['max_turn']), -1.0, 1.0);

    // --- speed: radius and rotation budget ahead, then a braking pass ---
    $s0 = $s[$idx];
    $vTarget = $cfg['max_speed'];

    for ($d = 0; $d <= SPEED_LOOKAHEAD; $d += 2) {
        $k = indexAtArc($s, $s0 + $d);

        if ($s[$k] >= $s[count($s) - 1] - 0.5) {
            break; // at the finish, no need to slow down
        }

        $radius = pathRadius($q, $s, $k);
        $cell = $grid->cellAt((int) floor($q[$k][0]), (int) floor($q[$k][1]));
        $cap = $cfg['surfaces'][$cell]['speed'] * $cfg['max_speed'];
        $vCurve = min($radius * $cfg['max_turn'] * TURN_MARGIN, $cap);
        $vTarget = min($vTarget, sqrt($vCurve * $vCurve + 0.1 * $d));

        // Rotation budget: aligning a heading error of $dpsi needs $dpsi/max_turn
        // steps, and the car covers $d cells in $d/v of them. Skipped up close:
        // the car may still be turning there, only alignment further out matters
        // (that is where the road runs out).
        $dpsi = abs(normalizeAngle(pathHeading($q, $s, $k) - $car->angle));

        if ($dpsi > 0.05 && $d >= 4) {
            $vTarget = min($vTarget, $d * $cfg['max_turn'] / ($dpsi * ROT_MARGIN));
        }
    }

    $vTarget = max($vTarget, MIN_SPEED);

    // vTarget already prices in full braking from here, so being over it means brake now.
    $throttle = $car->speed > $vTarget
        ? -1.0
        : clampf(($vTarget - $car->speed) * SPEED_GAIN, 0.0, 1.0);

    return [$idx, $steer, $throttle, $vTarget];
}

function driveCircuit(array $circuit, TrackGrid $grid, array $cfg): array
{
    $w = $grid->width();
    $sx = (int) $circuit['start_x'];
    $sy = (int) $circuit['start_y'];
    $maxSteps = (int) $circuit['max_steps'];

    $cl = clearanceMap($grid);
    $built = buildPath($grid, $cl, $sx, $sy);
    $lineCl = min(LINE_CLEARANCE, $built['band'] + 1);
    $poly = stringPull($built['cells'], $cl, $w, $lineCl);
    ['q' => $q, 's' => $s] = densify($poly);

    $car = new Car($sx + 0.5, $sy + 0.5, (float) $circuit['start_angle'], $cfg);
    $startDistance = $grid->distanceToFinish($sx, $sy) ?? 0;
    $best = $startDistance;
    $bestPos = [$car->x, $car->y];
    $idx = 0;

    while ($car->alive && ! $car->finished && $car->steps < $maxSteps) {
        [$idx, $steer, $throttle] = planStep($grid, $cfg, $q, $s, $idx, $car);
        $car->step($steer, $throttle, $grid);

        $distance = $grid->distanceToFinish((int) floor($car->x), (int) floor($car->y));

        if ($distance !== null && $distance < $best) {
            $best = $distance;
            $bestPos = [$car->x, $car->y];
        }
    }

    return [
        'finished' => $car->finished,
        'alive' => $car->alive,
        'steps' => $car->steps,
        'maxSteps' => $maxSteps,
        'x' => $car->x,
        'y' => $car->y,
        'speed' => $car->speed,
        'best' => $best,
        'startDistance' => $startDistance,
        'bestPos' => $bestPos,
        'pathCells' => count($built['cells']),
        'band' => $built['band'],
        'vertices' => count($poly),
        'q' => $q,
        's' => $s,
        'idx' => $idx,
    ];
}

/** Radius of the path at every densified point (used for the failure report). */
function radii(array $q, array $s, TrackGrid $grid, array $cfg): array
{
    $r = [];

    for ($k = 0; $k < count($q); $k++) {
        $r[$k] = pathRadius($q, $s, $k);
    }

    return $r;
}

/** Smallest path radius near the given path index, plus where it sits. */
function cornerNear(array $r, array $q, array $s, int $idx, int $span = 40): array
{
    $lo = max(0, $idx - $span);
    $hi = min(count($r) - 1, $idx + $span);
    $minR = INF;
    $at = $idx;

    for ($k = $lo; $k <= $hi; $k++) {
        if ($r[$k] < $minR) {
            $minR = $r[$k];
            $at = $k;
        }
    }

    return ['radius' => $minR, 'x' => (int) floor($q[$at][0]), 'y' => (int) floor($q[$at][1])];
}
