import assert from 'node:assert/strict';
import { test } from 'node:test';
import { topThree } from '../../public/js/car-rank.js';

test('topThree: finished beat unfinished', () => {
    const cars = [
        { finished: false, path: [1, 2, 3], progress: 0.5 },
        { finished: true, path: [1, 2], progress: 1 },
    ];
    assert.deepEqual(topThree(cars), [1, 0]);
});

test('topThree: faster finished first', () => {
    const cars = [
        { finished: true, path: [1, 2, 3, 4, 5], progress: 1 },
        { finished: true, path: [1, 2], progress: 1 },
    ];
    assert.deepEqual(topThree(cars), [1, 0]);
});

test('topThree: ties by lower index', () => {
    const cars = [
        { finished: true, path: [1, 2], progress: 1 },
        { finished: true, path: [1, 2], progress: 1 },
        { finished: true, path: [1, 2], progress: 1 },
    ];
    assert.deepEqual(topThree(cars), [0, 1, 2]);
});

test('topThree: fewer than 3 cars', () => {
    const cars = [
        { finished: true, path: [1, 2], progress: 1 },
    ];
    assert.deepEqual(topThree(cars), [0]);
});

test('topThree: empty array', () => {
    const cars = [];
    assert.deepEqual(topThree(cars), []);
});

test('topThree: unfinished longer path first', () => {
    const cars = [
        { finished: false, path: [1, 2, 3], progress: 0.5 },
        { finished: false, path: [1, 2], progress: 0.5 },
    ];
    assert.deepEqual(topThree(cars), [0, 1]);
});

test('topThree: unfinished higher progress first', () => {
    const cars = [
        { finished: false, path: [1, 2], progress: 0.8 },
        { finished: false, path: [1, 2, 3], progress: 0.5 },
    ];
    assert.deepEqual(topThree(cars), [0, 1]);
});