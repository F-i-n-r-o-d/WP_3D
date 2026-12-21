import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildTerrain } from '../../public/js/terrain.js';

function makeTrack(withHeights) {
    const width = 40, height = 20;
    let cells = '';
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const road = y >= 8 && y <= 12;
            cells += road ? (x === 38 ? 'F' : '#') : '.';
        }
    }
    const track = { width, height, cells };
    if (withHeights) {
        // rises 10 m (dm 0 -> 100) left to right over the track width
        track.heights = { every: 39, w: 2, h: 2, dm: [0, 100, 0, 100] };
    }
    return track;
}

test('flat track with heights null matches terrain without heights key', () => {
    const base = makeTrack(false);
    const withNull = { ...makeTrack(false), heights: null };
    const a = buildTerrain(base, 'alpine');
    const b = buildTerrain(withNull, 'alpine');
    assert.deepEqual(Array.from(b.heights), Array.from(a.heights));
    assert.deepEqual(b.trees, a.trees);
    assert.deepEqual(b.rocks, a.rocks);
    assert.deepEqual(b.bushes, a.bushes);
    assert.deepEqual(b.houses, a.houses);
});

test('real heights raise the right end of the road by about 4 m', () => {
    const terrain = buildTerrain(makeTrack(true), 'alpine');
    const left = terrain.at(1, 10);   // road cell near left end
    const right = terrain.at(39, 10); // road cell near right end
    assert.ok(Math.abs((right - left) - 4) < 0.5, `left=${left} right=${right} diff=${right - left}`);
});

test('trees still exist on a real-height track when they exist on the flat one', () => {
    const flat = buildTerrain(makeTrack(false), 'alpine');
    const hilly = buildTerrain(makeTrack(true), 'alpine');
    assert.ok(flat.trees.length > 0, `flat trees=${flat.trees.length}`);
    assert.ok(hilly.trees.length > 0, `hilly trees=${hilly.trees.length}`);
});

test('steep desert slopes on a real-height circuit stay rock, not forest', async () => {
    // The canyon theme has no tree line (Infinity); Bahrain's hills once turned forest green.
    const { groundColor } = await import('../../public/js/terrain.js');
    const terrain = buildTerrain(makeTrack(true), 'canyon');
    let steep = 0;
    for (let j = 0; j < terrain.rows; j++) {
        for (let i = 0; i < terrain.cols; i++) {
            if (terrain.slope(i, j) < 0.8) continue;
            steep++;
            const [r, g] = groundColor(terrain, i, j);
            assert.ok(r > g, `green ground at ${i},${j}: ${r} ${g}`);
        }
    }
    assert.ok(steep > 0, 'no steep cells to check');
});
