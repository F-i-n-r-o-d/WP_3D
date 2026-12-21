import assert from 'node:assert/strict';
import { test } from 'node:test';
import { liftAt, deckHeight, approachLevel } from '../../public/js/overpass.js';
import { stepPlayer } from '../../public/js/race-physics.js';
import { sensorRays } from '../../public/js/sensors.js';

const track = {
    width: 5, height: 5, cells: '..#....#..#####..#....#..',
    levels: { 2: 'D', 7: 'D', 10: 'U', 11: 'U', 12: 'X', 13: 'U', 14: 'U', 17: 'D', 22: 'D' },
    bridge: { x: 2.5, y: 2.5, angle: 0 },
};

test('a player cannot switch roads inside the crossing', () => {
    const physics = { surfaces: { '#': { speed: 1, grip: 1 } }, max_speed: 1, acceleration: 0, max_turn: Math.PI / 2, cell_meters: 5, hill_cap: 2, hill_pull: 0.1 };
    const player = { x: 1.5, y: 2.5, speed: 1, angle: 0, status: 'driving', steps: 0 };
    stepPlayer(player, track, physics, 0, 0);
    assert.equal(player.status, 'driving');
    stepPlayer(player, track, physics, 1, 0);
    assert.equal(player.status, 'crashed');
});

test('the crossing road is invisible to rays from either level', () => {
    for (const angle of [0, Math.PI / 2]) {
        const rays = sensorRays(track, { range: 5, drivable: '#', angles: [0, 90] }, 2.5, 2.5, angle);
        assert.deepEqual(rays.map(r => r.distance), [3, 1]);
    }
});

test('the replay puts the two cars at different heights over the same pixel', () => {
    assert.equal(liftAt(track, 2.5, 2.5, 0), 4);
    assert.equal(liftAt(track, 2.5, 2.5, Math.PI / 2), 0);
    assert.equal(deckHeight(18), 0);
    assert.equal(deckHeight(-12), deckHeight(12));
});

test('a turn or a stop on the crossing preserves the approach even after a rewind', () => {
    const path = [[1.5, 2.5, 0], [2.5, 2.5, Math.PI / 2], [2.5, 2.5, Math.PI / 2],
        [2.5, 1.5, Math.PI / 2], [2.5, 2.5, 0]];
    for (const [frame, expected] of [[1.5, 'U'], [10, 'D'], [2, 'U']]) {
        const level = approachLevel(track, path, frame);
        assert.equal(level, expected);
        const angle = expected === 'U' ? Math.PI / 2 : 0;
        assert.equal(liftAt(track, 2.5, 2.5, angle, level), expected === 'U' ? 4 : 0);
        const rays = sensorRays(track, { range: 5, drivable: '#', angles: [0] }, 2.5, 2.5, angle, level);
        assert.equal(rays[0].distance, 1);
    }
    assert.equal(approachLevel(track, [15, 25, 25, 25], 1, true), 'U');
});
