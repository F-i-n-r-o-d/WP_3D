import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import { opponentPosition, startPlayer, startPosition, stepPlayer } from '../../public/js/race-physics.js';

const physics = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(require "config/neuro.php");']));

test('keyboard physics matches PHP on asphalt, bridge, mud, and ice', () => {
    const cases = ['#', 'b', 'm', 'i'].map((surface) => ({
        width: 40, height: 40, cells: surface.repeat(1600), start_x: 20, start_y: 20, start_angle: 0.1,
    }));
    const turns = [[0, 1], [1, 1], [1, 1], [-1, 1], [0, -1], [0, 0]];
    const input = JSON.stringify({ cases, turns });
    const output = execFileSync('php', ['-r', String.raw`
        require 'vendor/autoload.php';
        $config = require 'config/neuro.php';
        $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $expected = [];
        foreach ($input['cases'] as $track) {
            $grid = new App\Neuro\TrackGrid($track['width'], $track['height'], $track['cells']);
            $car = new App\Neuro\Car($track['start_x'] + 0.5, $track['start_y'] + 0.5, $track['start_angle'], $config);
            $car->speed = 0.75;
            $steps = [];
            foreach ($input['turns'] as [$steer, $throttle]) {
                $car->step($steer, $throttle, $grid);
                $steps[] = [$car->x, $car->y, $car->angle, $car->speed, $car->steps];
            }
            $expected[] = $steps;
        }
        echo json_encode($expected, JSON_THROW_ON_ERROR);
    `], { input });
    const expected = JSON.parse(output);

    cases.forEach((track, surfaceIndex) => {
        const car = startPlayer(track);
        car.speed = 0.75;
        turns.forEach(([steer, throttle], stepIndex) => {
            stepPlayer(car, track, physics, steer, throttle);
            const actual = [car.x, car.y, car.angle, car.speed, car.steps];
            actual.forEach((value, field) => assert.ok(
                Math.abs(value - expected[surfaceIndex][stepIndex][field]) < 1e-10,
                `surface ${track.cells[0]}, step ${stepIndex + 1}, field ${field}`,
            ));
        });
    });
});

test('finish and out-of-bounds stop the keyboard car', () => {
    const straight = { width: 2, height: 1, cells: '#F', start_x: 0, start_y: 0, start_angle: 0 };
    const car = startPlayer(straight);
    car.speed = 1;
    stepPlayer(car, straight, physics, 0, 1);
    assert.equal(car.status, 'finished');
    stepPlayer(car, straight, physics, 0, 1);
    assert.equal(car.steps, 1);
    const edge = startPlayer({ ...straight, start_angle: Math.PI });
    edge.speed = 1;
    stepPlayer(edge, straight, physics, 0, 1);
    assert.equal(edge.status, 'crashed');
});

test('opponent interpolates from the start to a final odd-numbered step', () => {
    const start = startPosition({ start_x: 0, start_y: 0, start_angle: 0 });
    const opponent = { path: [[2.5, 0.5, 0.4], [3.5, 0.5, 0.6]], steps: 3 };
    assert.deepEqual(opponentPosition(opponent, start, 0, 2), start);
    assert.deepEqual(opponentPosition(opponent, start, 1, 2), { x: 1.5, y: 0.5, angle: 0.2 });
    assert.deepEqual(opponentPosition(opponent, start, 2, 2), { x: 2.5, y: 0.5, angle: 0.4 });
    assert.deepEqual(opponentPosition(opponent, start, 3, 2), { x: 3.5, y: 0.5, angle: 0.6 });
    assert.deepEqual(opponentPosition(opponent, start, 9, 2), { x: 3.5, y: 0.5, angle: 0.6 });
});
