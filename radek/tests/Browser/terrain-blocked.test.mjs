import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildTerrain } from '../../public/js/terrain.js';

function makeTrack() {
    const width = 60, height = 40;
    let cells = '';
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const road = y >= 16 && y <= 24;
            cells += road ? (x === 58 ? 'F' : '#') : '.';
        }
    }
    return { width, height, cells };
}

function insideRect(x, y) {
    return Math.floor(x) >= 10 && Math.floor(x) < 30 && Math.floor(y) >= 5 && Math.floor(y) < 25;
}

test('blocked false and blocked null give identical scenery', () => {
    const track = makeTrack();
    const a = buildTerrain(track, 'alpine', null);
    const b = buildTerrain(track, 'alpine', () => false);
    assert.deepEqual(Array.from(b.trees), Array.from(a.trees));
    assert.deepEqual(Array.from(b.rocks), Array.from(a.rocks));
    assert.deepEqual(Array.from(b.bushes), Array.from(a.bushes));
    assert.deepEqual(Array.from(b.houses), Array.from(a.houses));
    assert.deepEqual(Array.from(b.villages), Array.from(a.villages));
});

test('big blocked rectangle keeps every tree, rock, bush, house and village out of it', () => {
    const track = makeTrack();
    const terrain = buildTerrain(track, 'alpine', (x, y) => insideRect(x, y));
    const count = { trees: 0, rocks: 0, bushes: 0, houses: 0, villages: 0 };
    for (const t of terrain.trees) {
        count.trees++;
        assert.ok(!insideRect(t.x, t.y), `tree at ${t.x.toFixed(1)},${t.y.toFixed(1)}`);
    }
    for (const r of terrain.rocks) {
        count.rocks++;
        assert.ok(!insideRect(r.x, r.y), `rock at ${r.x.toFixed(1)},${r.y.toFixed(1)}`);
    }
    for (const b of terrain.bushes) {
        count.bushes++;
        assert.ok(!insideRect(b.x, b.y), `bush at ${b.x.toFixed(1)},${b.y.toFixed(1)}`);
    }
    for (const h of terrain.houses) {
        count.houses++;
        assert.ok(!insideRect(h.x, h.y), `house centre at ${h.x.toFixed(1)},${h.y.toFixed(1)}`);
        for (const [cx, cy] of [[h.x, h.y]]) {
            assert.ok(!insideRect(cx, cy));
        }
    }
    for (const v of terrain.villages) {
        count.villages++;
        assert.ok(!insideRect(v.x, v.y), `village at ${v.x.toFixed(1)},${v.y.toFixed(1)}`);
    }
    assert.ok(count.trees + count.rocks + count.bushes > 0, 'some scenery exists outside the rectangle');
});
