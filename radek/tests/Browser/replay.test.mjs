import assert from 'node:assert/strict';
import { test } from 'node:test';
import { carAt } from '../../public/js/replay.js';

const path = [[0, 0, 0], [10, 0, 0], [20, 0, 0]];

test('carAt interpolates between recorded points', () => {
    assert.deepEqual(carAt(path, 0.5), [5, 0, 0]);
});

test('carAt holds the first point for a frame before the start', () => {
    // requestAnimationFrame can stamp a frame slightly before performance.now(), so frame < 0 happens.
    assert.deepEqual(carAt(path, -0.01), [0, 0, 0]);
});

test('carAt holds the last point past the end', () => {
    assert.deepEqual(carAt(path, 99), [20, 0, 0]);
});
