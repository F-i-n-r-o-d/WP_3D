<?php

declare(strict_types=1);

/**
 * Reference driver: a hand-written controller on the real Car physics.
 * It proves every season circuit can be finished within its max_steps.
 * No network is trained on these drives; it is geometry QA only.
 *
 * Usage: php -d memory_limit=1G database/data/tracks/reference-drive/drive.php
 */

use App\Neuro\TrackGrid;
use Illuminate\Contracts\Console\Kernel;

$repo = dirname(__DIR__, 4);
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

require __DIR__.'/drive_lib.php';

// ---- run every circuit -----------------------------------------------------

$circuits = json_decode(file_get_contents($repo.'/database/data/tracks/circuits.json'), true);
$baseCfg = config('neuro');
$results = [];

foreach ($circuits as $key => $circuit) {
    $cfg = $baseCfg;
    $cfg['max_steps'] = (int) $circuit['max_steps'];

    $cells = TrackGrid::fromText(file_get_contents($repo.'/database/data/tracks/'.$circuit['file']));
    $heights = json_decode(file_get_contents($repo.'/database/data/tracks/'.$circuit['heights']), true, flags: JSON_THROW_ON_ERROR);
    $grid = new TrackGrid($cells->width(), $cells->height(), $cells->cells(), $heights);
    $t0 = microtime(true);
    $r = driveCircuit($circuit, $grid, $cfg);
    $elapsed = microtime(true) - $t0;

    $r['key'] = $key;
    $r['name'] = $circuit['name'];
    $r['landmarks'] = $circuit['landmarks'] ?? [];
    $r['radii'] = radii($r['q'], $r['s'], $grid, $cfg);
    $r['elapsed'] = $elapsed;
    $results[$key] = $r;

    printf(
        "%-14s %-6s steps=%-6d/%-6d ratio=%.2f band=%d pathCells=%d verts=%d %.1fs\n",
        $key,
        $r['finished'] ? 'OK' : ($r['alive'] ? 'STEPS' : 'CRASH'),
        $r['steps'],
        $r['maxSteps'],
        $r['steps'] / $r['maxSteps'],
        $r['band'],
        $r['pathCells'],
        $r['vertices'],
        $elapsed,
    );
}

// ---- report ----------------------------------------------------------------

echo "\n=== summary ===\n";
printf("%-18s %-7s %8s %8s %7s  %s\n", 'circuit', 'result', 'steps', 'max', 'ratio', 'note');

foreach ($results as $r) {
    $note = 'finished';

    if (! $r['finished']) {
        if ($r['alive']) {
            $note = sprintf('ran out of steps, progress %.0f%%', 100 * ($r['startDistance'] - $r['best']) / max(1, $r['startDistance']));
        } else {
            $cx = (int) floor($r['x']);
            $cy = (int) floor($r['y']);
            $nearest = null;
            $nearestD = INF;

            foreach ($r['landmarks'] as $lm) {
                $d = hypot($lm['x'] - $cx, $lm['y'] - $cy);

                if ($d < $nearestD) {
                    $nearestD = $d;
                    $nearest = $lm['name'];
                }
            }

            $corner = cornerNear($r['radii'], $r['q'], $r['s'], $r['idx']);
            $note = sprintf(
                'crash at (%d,%d)%s speed=%.2f, corner R=%.1f at (%d,%d)',
                $cx,
                $cy,
                $nearest !== null ? " near {$nearest}" : '',
                $r['speed'],
                $corner['radius'],
                $corner['x'],
                $corner['y'],
            );
        }
    }

    printf(
        "%-18s %-7s %8d %8d %6.2f  %s\n",
        $r['name'],
        $r['finished'] ? 'yes' : 'no',
        $r['steps'],
        $r['maxSteps'],
        $r['steps'] / $r['maxSteps'],
        $note,
    );
}
