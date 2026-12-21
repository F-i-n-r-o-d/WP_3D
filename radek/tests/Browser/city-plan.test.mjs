import assert from 'node:assert/strict';
import { test } from 'node:test';
import { planCity } from '../../public/js/city-plan.js';
import { addCity } from '../../public/js/city3d.js';

// A ring road: the border is the road, the inside is off-road.
function ringTrack(width, height) {
    let cells = '';
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) cells += (x === 0 || x === width - 1 || y === 0 || y === height - 1) ? '#' : '.';
    }
    return cells;
}

const STYLES = ['apartment', 'hotel', 'tower', 'old'];

/** The cells a building footprint covers, as [x, y] pairs. */
function footprintCells(b) {
    const out = [];
    for (let y = b.y; y < b.y + b.d; y++) {
        for (let x = b.x; x < b.x + b.w; x++) out.push([x, y]);
    }
    return out;
}

test('planCity is deterministic for the same input', () => {
    const width = 16, height = 12;
    const cells = ringTrack(width, height);
    const a = planCity(cells, width, height, { seed: 5 });
    const b = planCity(cells, width, height, { seed: 5 });
    assert.deepEqual(a, b);
});

test('on a ring road no footprint touches or comes within the setback of a road cell', () => {
    const width = 16, height = 12;
    const cells = ringTrack(width, height);
    const setback = 2;
    const plan = planCity(cells, width, height, { seed: 11 });
    assert.ok(plan.length > 0);
    for (const b of plan) {
        assert.ok(b.w >= 1 && b.d >= 1, 'empty footprint');
        assert.ok(b.angle % 90 === 0, `angle ${b.angle} is not a multiple of 90`);
        assert.ok(STYLES.includes(b.style), `unknown style ${b.style}`);
        assert.ok(b.h >= 3 && b.h <= 12, `height ${b.h} outside 3..12`);
        for (const [x, y] of footprintCells(b)) {
            assert.ok(x >= 0 && y >= 0 && x + 1 <= width && y + 1 <= height, 'footprint outside the grid');
            assert.equal(cells[y * width + x], '.', 'footprint covers a road cell');
            for (let r = 0; r < cells.length; r++) {
                if (cells[r] !== '.') {
                    const rx = r % width, ry = (r - rx) / width;
                    assert.ok(
                        Math.max(Math.abs(x - rx), Math.abs(y - ry)) >= setback,
                        `cell (${x},${y}) within setback of road cell (${rx},${ry})`,
                    );
                }
            }
        }
    }
});

test('no two footprints overlap', () => {
    const width = 16, height = 12;
    const cells = ringTrack(width, height);
    const plan = planCity(cells, width, height, { seed: 3 });
    for (let i = 0; i < plan.length; i++) {
        for (let j = i + 1; j < plan.length; j++) {
            const a = new Set(footprintCells(plan[i]).map(([x, y]) => `${x},${y}`));
            for (const [x, y] of footprintCells(plan[j])) assert.ok(!a.has(`${x},${y}`), 'footprints overlap');
        }
    }
});

test('region limits where buildings go', () => {
    const width = 16, height = 12;
    const cells = ringTrack(width, height);
    const region = { x0: 2, y0: 2, x1: 10, y1: 8 };
    const plan = planCity(cells, width, height, { seed: 2, region });
    assert.ok(plan.length > 0);
    for (const b of plan) {
        for (const [x, y] of footprintCells(b)) {
            assert.ok(x >= region.x0 && x <= region.x1 && y >= region.y0 && y <= region.y1, 'footprint outside region');
        }
    }
});

test('reach keeps every footprint anchor within that distance of the road', () => {
    const width = 30, height = 30;
    const cells = ringTrack(width, height);
    const reach = 4;
    const plan = planCity(cells, width, height, { seed: 3, setback: 1, density: 1, reach });
    assert.ok(plan.length > 0, 'some buildings near the road');
    const roads = [];
    for (let i = 0; i < cells.length; i++) if (cells[i] !== '.') roads.push([i % width, Math.floor(i / width)]);
    for (const b of plan) {
        const near = Math.min(...roads.map(([rx, ry]) => Math.abs(rx - b.x) + Math.abs(ry - b.y)));
        assert.ok(near <= reach, `anchor ${b.x},${b.y} is ${near} cells from the road`);
    }
    assert.ok(plan.length < planCity(cells, width, height, { seed: 3, setback: 1, density: 1 }).length, 'reach drops far blocks');
});

test('density 0 gives no buildings', () => {
    const width = 16, height = 12;
    const cells = ringTrack(width, height);
    assert.deepEqual(planCity(cells, width, height, { density: 0 }), []);
});

test('density sets the share of usable cells covered, not the number of buildings', () => {
    const width = 60, height = 40;
    const cells = ringTrack(width, height);
    const seed = 7;
    const covered = (density) => planCity(cells, width, height, { seed, setback: 1, density })
        .reduce((sum, b) => sum + b.w * b.d, 0);
    const at1 = covered(1);
    const at02 = covered(0.2);
    assert.ok(at1 > 0, 'some cells covered at density 1');
    assert.ok(at02 < at1, 'density 0.2 covers fewer cells than density 1');
    assert.ok(at02 <= Math.round(0.2 * at1) + 16, `density 0.2 covers ${at02}, more than round(0.2*${at1}) + 16`);
    assert.ok(at02 >= 0.2 * at1 - 16, `density 0.2 covers ${at02}, less than 0.2*${at1} - 16`);
});

test('a 400x300 grid plans in under 300 ms', () => {
    const width = 400, height = 300;
    const cells = ringTrack(width, height);
    const t0 = process.hrtime.bigint();
    const plan = planCity(cells, width, height, { seed: 9 });
    const ms = Number(process.hrtime.bigint() - t0) / 1e6;
    assert.ok(ms < 300, `planned in ${ms.toFixed(1)} ms`);
    assert.ok(plan.length > 0);
});

test('city3d is importable without a DOM', () => {
    assert.equal(typeof addCity, 'function');
});

function mockTHREE() {
    const geometries = [];
    const meshes = [];
    return {
        geometries,
        meshes,
        BoxGeometry: class BoxGeometry {
            constructor() {
                this.disposed = false;
                geometries.push(this);
            }
            dispose() { this.disposed = true; }
        },
        InstancedMesh: class InstancedMesh {
            constructor(geometry, material, count) {
                this.geometry = geometry;
                this.material = material;
                this.count = count;
                this.matrices = [];
                this.colors = [];
                meshes.push(this);
            }
            dispose() {}
            setMatrixAt(i, m) { this.matrices[i] = m; }
            setColorAt(i, c) { this.colors[i] = c; }
        },
        MeshStandardMaterial: class MeshStandardMaterial {
            constructor() { this.disposed = false; }
            dispose() { this.disposed = true; }
        },
        Matrix4: class Matrix4 {
            compose(p, q, s) { this.p = p; this.q = q; this.s = s; return this; }
        },
        Vector3: class Vector3 {
            constructor(x, y, z) { this.x = x; this.y = y; this.z = z; }
        },
        Quaternion: class Quaternion {
            constructor(x, y, z, w) { this.x = x; this.y = y; this.z = z; this.w = w; }
        },
        Color: class Color {
            set(s) { this.s = s; return this; }
        },
        SRGBColorSpace: 'srgb',
    };
}

test('building body sits on the ground: centre at base + h * cellH / 2', () => {
    const THREE = mockTHREE();
    const scene = { add() {} };
    const buildings = [{ x: 2, y: 3, w: 2, d: 2, h: 4, angle: 0, style: 'apartment', seed: 1 }];
    const toWorld = (x, y) => ({ x: x * 2, z: y * 2 }); // cellH = 2
    addCity(THREE, scene, buildings, toWorld, () => 10);
    const bodies = THREE.meshes[0];
    assert.ok(bodies.matrices[0], 'body matrix recorded');
    assert.equal(bodies.matrices[0].p.y, 10 + 4 * 2 / 2, 'body centre at base + h/2 on flat ground');
    const parapets = THREE.meshes[1];
    assert.ok(parapets.matrices[0], 'parapet matrix recorded');
    assert.equal(parapets.matrices[0].p.y, 10 + 4 * 2 + 0.15 * 2, 'parapet caps the real roof');
});

test('dispose() disposes every geometry it created', () => {
    const THREE = mockTHREE();
    const scene = { add() {} };
    const buildings = [
        { x: 0, y: 0, w: 1, d: 1, h: 3, angle: 0, style: 'apartment', seed: 1 },
        { x: 5, y: 0, w: 1, d: 1, h: 3, angle: 0, style: 'old', seed: 1 },
    ];
    const toWorld = (x, y) => ({ x: x * 2, z: y * 2 });
    const city = addCity(THREE, scene, buildings, toWorld, () => 10);
    assert.equal(THREE.geometries.length, 4, 'two BoxGeometries per style group');
    city.dispose();
    for (const g of THREE.geometries) assert.ok(g.disposed, 'geometry disposed');
    for (const m of THREE.meshes) assert.ok(m.material.disposed, 'material disposed');
});

test('unreachable anchors are skipped when reach is finite', () => {
    const width = 10, height = 10;
    const cells = '.'.repeat(width * height); // no road at all
    assert.deepEqual(planCity(cells, width, height, { reach: 0, density: 1 }), []);
});
