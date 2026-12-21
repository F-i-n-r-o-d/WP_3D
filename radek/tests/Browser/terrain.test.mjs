import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildTerrain, groundColor, MARGIN, noise, THEMES } from '../../public/js/terrain.js';

const WIDTH = 160;
const HEIGHT = 100;

/** A straight road along y = 47..53 with a lake under its middle (a bridge there). */
function track() {
    let cells = '';
    for (let y = 0; y < HEIGHT; y++) {
        for (let x = 0; x < WIDTH; x++) {
            const lake = Math.hypot(x - 80, y - 50) <= 9;
            const road = x >= 10 && x <= 140 && y >= 47 && y <= 53;
            cells += road ? (lake ? 'b' : x >= 138 ? 'F' : '#') : lake ? 'w' : '.';
        }
    }
    return { width: WIDTH, height: HEIGHT, cells };
}

test('the same track always gets the same landscape', () => {
    const a = buildTerrain(track(), 'alpine'), b = buildTerrain(track(), 'alpine');
    assert.deepEqual(a.heights, b.heights);
    assert.equal(a.trees.length, b.trees.length);
});

test('the road is level across its width, so a car never sits tilted sideways', () => {
    const terrain = buildTerrain(track(), 'snow');
    for (let x = 12; x < 138; x += 7) {
        const left = terrain.at(x, 47.5), right = terrain.at(x, 53.5);
        // The road's own waves are 140 m long, so over 12 m across it the height barely changes.
        assert.ok(Math.abs(left - right) < 1.2, `x = ${x}: ${left} vs ${right}`);
    }
});

test('a lake lies below the bridge that crosses it', () => {
    const terrain = buildTerrain(track(), 'canyon');
    assert.ok(terrain.at(80.5, 43.5) < terrain.at(80.5, 50.5) - 0.5);
});

test('trees grow away from the road and its trackside props', () => {
    for (const name of Object.keys(THEMES)) {
        const terrain = buildTerrain(track(), name);
        for (const tree of terrain.trees) {
            // Distance from the tree to the road rectangle x 10..141, y 47..54.
            const dx = Math.max(10 - tree.x, 0, tree.x - 141), dy = Math.max(47 - tree.y, 0, tree.y - 54);
            assert.ok(Math.hypot(dx, dy) > 12, `${name}: tree at ${tree.x}, ${tree.y}`);
        }
    }
});

/** One terrain per theme, built once and shared by the village tests below. */
const byTheme = new Map();
function terrainFor(name) {
    if (!byTheme.has(name)) byTheme.set(name, buildTerrain(track(), name));
    return byTheme.get(name);
}

const distAt = (terrain, x, y) => terrain.distance[Math.round(y + MARGIN) * terrain.cols + Math.round(x + MARGIN)];

/** Footprint corners of a building in cells; `angle` turns local x towards +y. */
function cornersOf(b) {
    const cos = Math.cos(b.angle), sin = Math.sin(b.angle);
    return [[-b.w / 2, -b.d / 2], [b.w / 2, -b.d / 2], [b.w / 2, b.d / 2], [-b.w / 2, b.d / 2]]
        .map(([lx, ly]) => [b.x + lx * cos - ly * sin, b.y + lx * sin + ly * cos]);
}

function insideRect(px, py, b, pad) {
    const dx = px - b.x, dy = py - b.y;
    const cos = Math.cos(b.angle), sin = Math.sin(b.angle);
    return Math.abs(dx * cos + dy * sin) <= b.w / 2 + pad && Math.abs(-dx * sin + dy * cos) <= b.d / 2 + pad;
}

/** True when the two rotated footprints overlap (separating-axis test). */
function rectsOverlap(a, b) {
    const ca = cornersOf(a), cb = cornersOf(b);
    const axes = [];
    for (const r of [a, b]) axes.push([Math.cos(r.angle), Math.sin(r.angle)], [-Math.sin(r.angle), Math.cos(r.angle)]);
    return axes.every(([ax, ay]) => {
        const pa = ca.map(([x, y]) => x * ax + y * ay), pb = cb.map(([x, y]) => x * ax + y * ay);
        return Math.max(...pa) >= Math.min(...pb) && Math.max(...pb) >= Math.min(...pa);
    });
}

const cellAt = (t, x, y) => {
    const cx = Math.floor(x), cy = Math.floor(y);
    return cx < 0 || cy < 0 || cx >= t.width || cy >= t.height ? '.' : t.cells[cy * t.width + cx];
};

test('every theme gives a real ground colour everywhere', () => {
    // Snow lines of ±Infinity once made every colour NaN, which three.js draws black.
    for (const name of Object.keys(THEMES)) {
        const terrain = buildTerrain(track(), name);
        for (let j = 0; j < terrain.rows; j += 17) {
            for (let i = 0; i < terrain.cols; i += 17) {
                const color = groundColor(terrain, i, j);
                assert.ok(color.every((c) => Number.isFinite(c) && c >= 0 && c <= 1), `${name} at ${i - MARGIN}, ${j - MARGIN}: ${color}`);
            }
        }
    }
});

test('villages sit in the distance band, spaced and capped, on flat clear ground', () => {
    const t = track();
    for (const name of Object.keys(THEMES)) {
        const terrain = terrainFor(name);
        assert.ok(terrain.villages.length >= 1 && terrain.villages.length <= 12, `${name}: ${terrain.villages.length} villages`);
        for (const v of terrain.villages) {
            const d = distAt(terrain, v.x, v.y);
            assert.ok(d >= 45 && d <= 120, `${name}: village centre distance ${d}`);
        }
        for (let a = 0; a < terrain.villages.length; a++) {
            for (let b = a + 1; b < terrain.villages.length; b++) {
                const gap = Math.hypot(terrain.villages[a].x - terrain.villages[b].x, terrain.villages[a].y - terrain.villages[b].y);
                assert.ok(gap >= 120, `${name}: villages ${a} and ${b} only ${gap} cells apart`);
            }
        }
        assert.ok(terrain.houses.length <= 12 * 9, `${name}: ${terrain.houses.length} buildings over the cap`);

        // Villages rebuilt from the flat list by proximity: buildings in one village chain
        // within 30 cells, villages are at least 120 apart, so the clusters cannot merge.
        const unseen = new Set(terrain.houses.keys());
        const clusters = [];
        while (unseen.size) {
            const cluster = [unseen.values().next().value];
            unseen.delete(cluster[0]);
            for (let k = 0; k < cluster.length; k++) {
                for (const m of [...unseen]) {
                    const p = terrain.houses[cluster[k]], q = terrain.houses[m];
                    if (Math.hypot(p.x - q.x, p.y - q.y) < 30) { cluster.push(m); unseen.delete(m); }
                }
            }
            clusters.push(cluster);
        }
        assert.equal(clusters.length, terrain.villages.length, `${name}: clusters vs villages`);
        for (const cluster of clusters) {
            assert.ok(cluster.length >= 4 && cluster.length <= 9, `${name}: village of ${cluster.length}`);
        }

        for (const [k, b] of terrain.houses.entries()) {
            const d = distAt(terrain, b.x, b.y);
            assert.ok(d >= 45 && d <= 120, `${name}: building ${k} distance ${d}`);
            assert.ok(b.kind === 'house' || b.kind === 'barn', `${name}: building ${k} kind ${b.kind}`);
            if (b.kind === 'house') assert.ok(b.w >= 3.5 && b.w <= 4.8 && b.d >= 4.5 && b.d <= 5.8, `${name}: house ${k} is ${b.w}x${b.d}`);
            else assert.ok(b.w >= 5.5 && b.w <= 6.8 && b.d >= 8.3 && b.d <= 9.7, `${name}: barn ${k} is ${b.w}x${b.d}`);
            // Not on a road or water cell, fairly flat, and clear of trees (footprint + 1 cell).
            for (const [x, y] of [[b.x, b.y], ...cornersOf(b)]) {
                assert.equal(cellAt(t, x, y), '.', `${name}: building ${k} on '${cellAt(t, x, y)}' at ${x}, ${y}`);
            }
            const hs = cornersOf(b).map(([x, y]) => terrain.at(x, y));
            hs.push(terrain.at(b.x, b.y));
            assert.ok(Math.max(...hs) - Math.min(...hs) <= 2, `${name}: building ${k} on a slope`);
            assert.ok(terrain.slope(Math.round(b.x + MARGIN), Math.round(b.y + MARGIN)) <= 0.35, `${name}: building ${k} steep`);
            for (const tree of terrain.trees) {
                assert.ok(!insideRect(tree.x, tree.y, b, 1), `${name}: tree inside building ${k}`);
            }
            // Within its village, buildings stand 6 to ~10 cells from their nearest neighbour.
            let nearest = Infinity;
            terrain.houses.forEach((q, m) => { if (m !== k) nearest = Math.min(nearest, Math.hypot(q.x - b.x, q.y - b.y)); });
            assert.ok(nearest >= 6 && nearest <= 10.5, `${name}: building ${k} nearest neighbour ${nearest}`);
        }
        for (let a = 0; a < terrain.houses.length; a++) {
            for (let b = a + 1; b < terrain.houses.length; b++) {
                assert.ok(!rectsOverlap(terrain.houses[a], terrain.houses[b]), `${name}: buildings ${a} and ${b} overlap`);
            }
        }
    }
});

test('bushes grow near the tree clumps, never in the desert, capped and clear of roads and houses', () => {
    const t = track();
    for (const name of Object.keys(THEMES)) {
        const terrain = terrainFor(name);
        assert.ok(terrain.bushes.length <= 4000, `${name}: ${terrain.bushes.length} bushes over the cap`);
        if (name === 'canyon') assert.equal(terrain.bushes.length, 0, 'desert bushes');
        else assert.ok(terrain.bushes.length > 0, `${name}: no bushes`);
        for (const bush of terrain.bushes) {
            assert.ok(Number.isFinite(bush.x) && Number.isFinite(bush.y) && Number.isFinite(bush.h), `${name}: bush ${bush.x}, ${bush.y}`);
            assert.ok(bush.size >= 0.6 && bush.size <= 1.7, `${name}: bush size ${bush.size}`);
            assert.ok(distAt(terrain, bush.x, bush.y) >= 12, `${name}: bush too close to road or water at ${bush.x}, ${bush.y}`);
            assert.equal(cellAt(t, bush.x, bush.y), '.', `${name}: bush on a road or water cell`);
            for (const b of terrain.houses) {
                assert.ok(!insideRect(bush.x, bush.y, b, 1), `${name}: bush inside a building`);
            }
            // Outside the fields theme, every bush sits where trees clump (the same slow noise).
            if (!terrain.theme.fields) {
                assert.ok(noise(terrain.seed + 7, bush.x / 16, bush.y / 16) > 0.1, `${name}: bush away from tree clumps at ${bush.x}, ${bush.y}`);
            }
        }
    }
});

test('houses, villages and bushes are the same for the same track', () => {
    const a = buildTerrain(track(), 'alpine'), b = buildTerrain(track(), 'alpine');
    assert.deepEqual(a.houses, b.houses);
    assert.deepEqual(a.villages, b.villages);
    assert.deepEqual(a.bushes, b.bushes);
});
