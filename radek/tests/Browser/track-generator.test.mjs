import assert from 'node:assert/strict';
import { test } from 'node:test';
import { generateTrack } from '../../public/js/track-generator.js';

const WIDTH = 160;
const HEIGHT = 100;
const DRIVABLE = '#mibF';

/** Breadth-first search from the start through drivable cells; true when a finish cell is reached. */
function reachesFinish(track) {
    const start = track.start_y * WIDTH + track.start_x;
    const seen = new Uint8Array(track.cells.length);
    seen[start] = 1;
    const queue = [start];
    while (queue.length > 0) {
        const index = queue.pop();
        if (track.cells[index] === 'F') return true;
        const x = index % WIDTH;
        const y = (index - x) / WIDTH;
        for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
            const nx = x + dx;
            const ny = y + dy;
            if (nx < 0 || ny < 0 || nx >= WIDTH || ny >= HEIGHT) continue;
            const next = ny * WIDTH + nx;
            if (seen[next] || !DRIVABLE.includes(track.cells[next])) continue;
            seen[next] = 1;
            queue.push(next);
        }
    }
    return false;
}

test('seeds 1 to 20 give a complete track with a reachable finish', () => {
    for (let seed = 1; seed <= 20; seed++) {
        const track = generateTrack(WIDTH, HEIGHT, seed);
        assert.equal(track.cells.length, WIDTH * HEIGHT, `seed ${seed}: cell count`);
        assert.equal(track.cells[track.start_y * WIDTH + track.start_x], '#', `seed ${seed}: start cell`);
        assert.ok(track.cells.includes('F'), `seed ${seed}: no finish`);
        assert.ok(reachesFinish(track), `seed ${seed}: finish is not reachable`);
    }
});

test('the same seed gives the same track', () => {
    for (const seed of [1, 7, 20, 123456]) {
        const first = generateTrack(WIDTH, HEIGHT, seed);
        const second = generateTrack(WIDTH, HEIGHT, seed);
        assert.equal(first.cells, second.cells, `seed ${seed}: cells differ`);
        assert.deepEqual(
            [first.start_x, first.start_y, first.start_angle],
            [second.start_x, second.start_y, second.start_angle],
            `seed ${seed}: start differs`,
        );
    }
});

/** Shortest number of cell steps from the start to any finish cell, or Infinity. */
function distanceToFinish(track) {
    const start = track.start_y * WIDTH + track.start_x;
    const distance = new Int32Array(track.cells.length).fill(-1);
    distance[start] = 0;
    const queue = [start];
    for (let head = 0; head < queue.length; head++) {
        const index = queue[head];
        if (track.cells[index] === 'F') return distance[index];
        const x = index % WIDTH;
        const y = (index - x) / WIDTH;
        for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
            const nx = x + dx;
            const ny = y + dy;
            if (nx < 0 || ny < 0 || nx >= WIDTH || ny >= HEIGHT) continue;
            const next = ny * WIDTH + nx;
            if (distance[next] !== -1 || !DRIVABLE.includes(track.cells[next])) continue;
            distance[next] = distance[index] + 1;
            queue.push(next);
        }
    }
    return Infinity;
}

test('the finish is only reached by driving the whole loop, not by turning back', () => {
    for (let seed = 1; seed <= 200; seed++) {
        const distance = distanceToFinish(generateTrack(WIDTH, HEIGHT, seed));
        assert.ok(distance > 150 && distance < Infinity, `seed ${seed}: start is ${distance} cells from the finish`);
    }
});
