import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    CELEBRATION_SECONDS,
    GRID_SECONDS,
    celebrationFrames,
    podium,
    poseAt,
} from '../../public/js/campaign-playback.js';
import { carAt } from '../../public/js/replay.js';

const EVERY = 1;
const SPS = 30;
const eastPath = (n) => Array.from({ length: n }, (_, i) => [i, 0, 0]);
const near = (a, b, eps = 1e-9) => assert.ok(Math.abs(a - b) < eps, `${a} != ${b}`);

test('the start grid is two wide and fades into the real positions', () => {
    const path = eastPath(101);
    const car = { outcome: 'stalled', steps: 0, progress: 0, path };
    const poses = [0, 1, 2].map((i) => poseAt(car, 0, i, EVERY, SPS));

    assert.deepEqual(poses.map((pose) => pose[3]), ['race', 'race', 'race']);
    // Indexes 0 and 2 share the left column; index 1 is 1.1 cells behind and on the other side.
    near(poses[0][0], 0);
    near(poses[0][1], 0.6);
    near(poses[1][0], -1.1);
    near(poses[1][1], -0.6);
    near(poses[2][0], -2.2);
    near(poses[2][1], 0.6);

    // By GRID_SECONDS every car sits exactly where carAt says.
    const frame = GRID_SECONDS * SPS / EVERY;
    for (const i of [0, 1, 2]) {
        assert.deepEqual(poseAt(car, frame, i, EVERY, SPS), [...carAt(path, frame), 'race']);
    }
});

test('a car that did not finish holds its last point', () => {
    const car = { outcome: 'crashed', steps: 60, progress: 0.3, path: [[0, 0, 0], [1, 1, 0.5], [2, 1, 0.5]] };
    assert.deepEqual(poseAt(car, 50, 1, 4, SPS), [2, 1, 0.5, 'stopped']);
});

test('a finished car rolls out, donuts and then holds still', () => {
    const car = { outcome: 'finished', finished: true, steps: 300, progress: 1, path: eastPath(11) };
    const last = car.path.length - 1;
    const at = (s) => poseAt(car, last + s * SPS / EVERY, 0, EVERY, SPS);

    // v0 = 30 cells/s, so the roll creeps forward and its distance stops growing at ROLL = 1.6 s.
    assert.ok(at(0.8)[0] > at(0.4)[0]);
    near(at(1.6)[0], 10 + 30 * 1.6 / 2);
    assert.ok(at(1.7)[0] < at(1.6)[0]);

    // The donut starts exactly where the roll ended.
    const rollEnd = at(1.6);
    const donutStart = at(1.6 + 1e-12);
    assert.equal(donutStart[3], 'donut');
    near(donutStart[0], rollEnd[0]);
    near(donutStart[1], rollEnd[1]);

    // It keeps turning, then freezes after the celebration.
    assert.notEqual(at(2)[2], at(2.5)[2]);
    assert.equal(at(CELEBRATION_SECONDS)[3], 'donut');
    assert.equal(at(CELEBRATION_SECONDS + 0.5)[3], 'stopped');
    assert.deepEqual(at(CELEBRATION_SECONDS + 1), at(CELEBRATION_SECONDS + 4));
});

test('the celebration lasts CELEBRATION_SECONDS of path frames', () => {
    assert.equal(celebrationFrames(4, 30), 33.75);
});

test('podium ranks finishers by time, then the rest by progress', () => {
    const cars = [
        { outcome: 'crashed', steps: 120, progress: 0.64 },
        { outcome: 'finished', steps: 2086, progress: 1 },
        { finished: true, steps: 2049, progress: 1 },
    ];
    const board = podium(cars, SPS);

    assert.deepEqual(board.map((entry) => entry.index), [2, 1, 0]);
    assert.deepEqual(board.map((entry) => entry.place), [1, 2, 3]);
    assert.deepEqual(board.map((entry) => entry.finished), [true, true, false]);
    assert.equal(board[0].time, '1:08,30');
    assert.equal(board[1].time, '1:09,53');
    assert.equal(board[0].gap, null);
    assert.equal(board[1].gap, '+1,23 s');
    assert.equal(board[0].progress, 1);
    assert.equal(board[2].outcome, 'crashed');
    assert.equal(board[2].time, null);
    assert.equal(board[2].gap, null);
    assert.equal(board[2].progress, 0.64);
});

test('podium puts a stalled car above a slower crashed one and breaks ties by index', () => {
    const board = podium([
        { outcome: 'crashed', progress: 0.64 },
        { outcome: 'stalled', progress: 0.7 },
        { outcome: 'crashed', progress: 0.64 },
    ], SPS);
    assert.deepEqual(board.map((entry) => entry.index), [1, 0, 2]);
});
