import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import { sensorRays } from '../../public/js/sensors.js';

// A paintable grid: fill with road, then stamp grass, water, mud, bridge, ice or finish cells.
function makeTrack(width, height) {
    const cells = Array.from({ length: width * height }, () => '#');

    return {
        width,
        height,
        set(x, y, cell) {
            cells[y * width + x] = cell;
            return this;
        },
        rect(x0, y0, x1, y1, cell) {
            for (let y = y0; y <= y1; y++) for (let x = x0; x <= x1; x++) cells[y * width + x] = cell;
            return this;
        },
        build(poses) {
            return { width, height, cells: cells.join(''), poses };
        },
    };
}

// A 30x20 road with a grass wall at column 22 and every drivable surface in front of the first car.
const walled = makeTrack(30, 20)
    .set(8, 10, 'm').set(10, 10, 'b').set(12, 10, 'F').set(14, 10, 'i')
    .rect(22, 0, 22, 19, '.')
    .build([
        [5.5, 10.5, 0],
        [18.5, 10.5, 0],
        [5.5, 10.5, Math.PI],
        [10.5, 2.5, 2.2],
        [21.5, 18.5, -0.4],
    ]);

// A 24x16 road with a water patch, which is blocked like grass.
const watered = makeTrack(24, 16)
    .rect(6, 5, 11, 9, 'w')
    .build([
        [3.5, 8.5, 0],
        [3.5, 8.5, 0.6],
        [14.5, 12.5, Math.PI],
        [20.5, 3.5, 3],
    ]);

// A 10x8 box of road, small enough that most rays leave the grid before reaching the sensor range.
const edge = makeTrack(10, 8).build([
    [0.5, 0.5, 0],
    [9.5, 3.5, 0],
    [5.5, 4.5, Math.PI / 2],
    [2.5, 6.5, 0.3],
    [9.5, 7.5, -2.5],
]);

const tracks = [walled, watered, edge];
const input = JSON.stringify({ tracks });

const output = execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    $config = require 'config/neuro.php';
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $expected = [];
    foreach ($input['tracks'] as $track) {
        $grid = new App\Neuro\TrackGrid($track['width'], $track['height'], $track['cells']);
        $rows = [];
        foreach ($track['poses'] as [$x, $y, $angle]) {
            $readings = (new App\Neuro\Car($x, $y, $angle, $config))->sensors($grid);
            $rows[] = array_slice($readings, 0, count($config['sensor_angles_deg']));
        }
        $expected[] = $rows;
    }
    echo json_encode([
        'expected' => $expected,
        'sensors' => [
            'angles' => $config['sensor_angles_deg'],
            'range' => (int) $config['sensor_range'],
            'drivable' => App\Neuro\TrackGrid::DRIVABLE,
        ],
    ], JSON_THROW_ON_ERROR);
`], { input });
const { expected, sensors } = JSON.parse(output);

test('sensor rays match PHP on road, grass, water, and beyond the grid', () => {
    assert.equal(sensors.angles.length, 5);
    assert.equal(sensors.drivable, '#smibF');

    tracks.forEach((track, trackIndex) => {
        track.poses.forEach(([x, y, angle], poseIndex) => {
            const rays = sensorRays(track, sensors, x, y, angle);
            assert.equal(rays.length, sensors.angles.length);

            rays.forEach((ray, rayIndex) => {
                const label = `track ${trackIndex}, pose ${poseIndex}, ray ${rayIndex}`;
                const distance = expected[trackIndex][poseIndex][rayIndex] * sensors.range;

                assert.equal(ray.distance, distance, label);
                assert.ok(ray.distance >= 1 && ray.distance <= sensors.range, label);
            });
        });
    });
});

test('every ray points along its absolute angle', () => {
    const [x, y, angle] = watered.poses[0];

    sensorRays(watered, sensors, x, y, angle).forEach((ray, index) => {
        const direction = angle + sensors.angles[index] * Math.PI / 180;
        assert.ok(Math.abs(ray.angle - direction) < 1e-12, `ray ${index}`);
    });
});
