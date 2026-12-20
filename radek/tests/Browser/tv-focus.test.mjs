import { test } from 'node:test';
import assert from 'node:assert/strict';
import { pickFocus, MIN_HOLD } from '../../public/js/tv-director.js';

// A few plain cars on a grid: paths are point lists, progress is the car's share of its path.
const cars = [
    { path: Array.from({ length: 101 }, () => [0, 0, 0]), progress: 0.8, finished: false, outcome: null },
    { path: Array.from({ length: 201 }, () => [0, 0, 0]), progress: 0.6, finished: false, outcome: null },
    { path: Array.from({ length: 151 }, () => [0, 0, 0]), progress: 0.5, finished: false, outcome: null },
];

const call = (over) => pickFocus(Object.assign({
    cars, frame: 50, focus: 0, heldSeconds: 1, cut: false, stoppedSeconds: 0,
}, over));

test('holds focus without a cut', () => {
    assert.equal(call({}), 0);
    // Even a long-held shot stays put until the picture actually cuts.
    assert.equal(call({ heldSeconds: 10 }), 0);
});

test('switches to the next racing car on a cut after MIN_HOLD', () => {
    assert.equal(call({ cut: true, heldSeconds: MIN_HOLD }), 1);
    assert.equal(call({ cut: true, heldSeconds: MIN_HOLD + 1, focus: 2 }), 0); // wraps around
});

test('ignores a cut before MIN_HOLD', () => {
    assert.equal(call({ cut: true, heldSeconds: MIN_HOLD - 0.1 }), 0);
});

test('holds a crashed focus under 2.5 s, then jumps to the furthest racing car', () => {
    const crashed = [{ ...cars[0], outcome: 'crashed' }, cars[1], cars[2]];
    assert.equal(pickFocus({ cars: crashed, frame: 100, focus: 0, heldSeconds: 10, cut: true, stoppedSeconds: 2 }), 0);
    // Car 0 stopped at 100; at 100 of 200 points car 1 (0.6 x 0.5 = 0.3) and car 2 (0.5 x 2/3 = 0.33).
    assert.equal(pickFocus({ cars: crashed, frame: 100, focus: 0, heldSeconds: 10, cut: true, stoppedSeconds: 2.5 }), 2);
});

test('with all cars stopped follows the winner', () => {
    const allStopped = [
        { path: Array.from({ length: 101 }, () => [0, 0, 0]), progress: 1, finished: true, outcome: 'finished' },
        { path: Array.from({ length: 301 }, () => [0, 0, 0]), progress: 1, finished: true, outcome: 'finished' },
        { path: Array.from({ length: 151 }, () => [0, 0, 0]), progress: 0.5, finished: false, outcome: 'crashed' },
    ];
    // The winner is the finished car with the fewest path points: index 0.
    assert.equal(pickFocus({ cars: allStopped, frame: 400, focus: 2, heldSeconds: 10, cut: true, stoppedSeconds: 10 }), 0);
    // Nobody finished: the last focused car is kept.
    const allCrashed = allStopped.map((car) => ({ ...car, finished: false, outcome: 'crashed' }));
    assert.equal(pickFocus({ cars: allCrashed, frame: 400, focus: 2, heldSeconds: 10, cut: true, stoppedSeconds: 10 }), 2);
});

test('skips stopped cars when cycling', () => {
    // Car 1's path runs out before frame 50, so it is no longer racing.
    const oneOut = [
        cars[0],
        { ...cars[1], path: Array.from({ length: 30 }, () => [0, 0, 0]), outcome: 'crashed' },
        cars[2],
    ];
    assert.equal(pickFocus({ cars: oneOut, frame: 50, focus: 0, heldSeconds: MIN_HOLD, cut: true, stoppedSeconds: 0 }), 2);
    // Car 2 wraps to car 0, which still races, so the cycle comes back to it.
    assert.equal(pickFocus({ cars: oneOut, frame: 50, focus: 2, heldSeconds: MIN_HOLD, cut: true, stoppedSeconds: 0 }), 0);
});

test('shows the last car out crash before cutting to the winner', () => {
    const field = [
        { path: Array.from({ length: 101 }, () => [0, 0, 0]), progress: 1, finished: true, outcome: 'finished' },
        { path: Array.from({ length: 91 }, () => [0, 0, 0]), progress: 0.7, finished: false, outcome: 'crashed' },
    ];
    // Nobody is racing at frame 105, but car 1 crashed only a second ago: stay on it.
    assert.equal(call({ cars: field, frame: 105, focus: 1, stoppedSeconds: 1 }), 1);
    assert.equal(call({ cars: field, frame: 105, focus: 1, stoppedSeconds: 3 }), 0);
});

test('a focus past the field falls back to the first car', () => {
    assert.equal(call({ focus: 5 }), 0);
});
