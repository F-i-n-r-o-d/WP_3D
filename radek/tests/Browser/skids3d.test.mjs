import assert from 'node:assert/strict';
import { test } from 'node:test';
import { slipAlong, skidSegments, T0, T1, createSkids } from '../../public/js/skids3d.js';

class FakeBufferAttribute {
    constructor(array, itemSize) {
        this.array = array;
        this.itemSize = itemSize;
        this.count = array.length / itemSize;
        this.needsUpdate = false;
    }
}

class FakeBufferGeometry {
    constructor() {
        this.attributes = {};
        this.drawRange = { start: 0, count: Infinity };
        this.disposed = false;
    }
    setAttribute(name, attr) { this.attributes[name] = attr; }
    getAttribute(name) { return this.attributes[name]; }
    setDrawRange(start, count) { this.drawRange = { start, count }; }
    dispose() { this.disposed = true; }
}

class FakeMaterial {
    constructor(opts = {}) {
        this.opts = opts;
        this.disposed = false;
    }
    dispose() { this.disposed = true; }
}

class FakeMesh {
    constructor(geometry, material) {
        this.geometry = geometry;
        this.material = material;
    }
}

class FakePoints {
    constructor(geometry, material) {
        this.geometry = geometry;
        this.material = material;
        this.frustumCulled = true;
    }
}

function makeFakeTHREE() {
    return {
        MeshBasicMaterial: FakeMaterial,
        PointsMaterial: FakeMaterial,
        BufferGeometry: FakeBufferGeometry,
        Float32BufferAttribute: FakeBufferAttribute,
        Mesh: FakeMesh,
        Points: FakePoints,
    };
}

function makeScene() {
    const added = [];
    return {
        added,
        add(obj) { added.push(obj); },
        remove(obj) { this.removed = this.removed || []; this.removed.push(obj); },
    };
}

const toWorld = (x, y) => ({ x, z: y, h: 0 });

// ---- slipAlong ----

test('slipAlong of a straight line is all 0', () => {
    const path = [[0, 0, 0], [1, 0, 0], [2, 0, 0], [3, 0, 0], [4, 0, 0]];
    const slip = slipAlong(path);
    assert.deepEqual(slip, new Float32Array(path.length).fill(0));
});

test('slipAlong max > 0.5 for sharp fast turn', () => {
    // turn 0.25 rad while moving 1.5 cells per step
    const path = [[0, 0, 0], [1.5, 0, 0.25], [3, 0, 0.5], [4.5, 0, 0.6]];
    const slip = slipAlong(path);
    const maxSlip = Math.max(...slip);
    assert.ok(maxSlip > 0.5, `expected max slip > 0.5, got ${maxSlip}`);
});

test('slipAlong last point is 0', () => {
    const path = [[0, 0, 0], [1, 0, 0.5], [2, 0, 0]];
    const slip = slipAlong(path);
    assert.ok(slip[slip.length - 1] === 0, `last point slip should be 0, got ${slip[slip.length - 1]}`);
});

// ---- skidSegments ----

test('skidSegments drops ranges shorter than 2 points', () => {
    const path = [[0, 0, 0], [1, 0, 0], [2, 0, 0], [3, 0, 0], [4, 0, 0]];
    const slip = new Float32Array([0, 0.5, 0.5, 0, 0]);
    const ranges = skidSegments(path, slip, 0.35);
    // 2 consecutive points (indices 1,2) with slip >= 0.35 form range [1,2] — kept since not shorter than 2
    assert.strictEqual(ranges.length, 1, 'range of 2 points should be kept; only shorter dropped');
    assert.deepStrictEqual(ranges[0], [1, 2]);
});

test('skidSegments merges ranges separated by < 3 points', () => {
    const path = [[0, 0, 0], [1, 0, 0], [2, 0, 0], [3, 0, 0], [4, 0, 0], [5, 0, 0]];
    // slip >= 0.35 at points 1,2 and 4,5, with point 3 in between having low slip
    const slip = new Float32Array([0, 0.5, 0.5, 0.2, 0.5, 0.5]);
    const ranges = skidSegments(path, slip, 0.35);
    // gap between range [1,2] and [4,5] is 1 point (index 3), gap=1 < 3, so they merge into [1,5]
    assert.strictEqual(ranges.length, 1, `expected 1 merged range, got ${ranges.length}`);
    assert.deepStrictEqual(ranges[0], [1, 5], `expected [1,5], got ${JSON.stringify(ranges[0])}`);
});

test('skidSegments does not merge ranges separated by >= 3 points', () => {
    const path = [[0, 0, 0], [1, 0, 0], [2, 0, 0], [3, 0, 0], [4, 0, 0], [5, 0, 0], [6, 0, 0]];
    // slip >= 0.35 at indices 1,2 and 6, with points 3,4,5 in between (gap=3, not < 3, so no merge)
    const slip = new Float32Array([0, 0.5, 0.5, 0, 0, 0, 0.5]);
    const ranges = skidSegments(path, slip, 0.35);
    // gap between [1,2] and [6,6] is 3, so no merge. But [6,6] has 1 point < 2, so it is dropped.
    // Only [1,2] remains.
    assert.strictEqual(ranges.length, 1, `expected 1 range (other dropped as <2 pts), got ${ranges.length}: ${JSON.stringify(ranges)}`);
    assert.deepStrictEqual(ranges[0], [1, 2]);
});

test('skidSegments threshold default 0.35', () => {
    const path = [[0, 0, 0], [1, 0, 0], [2, 0, 0]];
    const slip = new Float32Array([0, 0.5, 0]);
    const ranges = skidSegments(path, slip);
    // point 1 has slip 0.5 >= 0.35, range [1,1] has 1 point < 2, so it is dropped
    assert.strictEqual(ranges.length, 0, `expected 0 ranges (1-pt range dropped), got ${ranges.length}`);
});

// ---- constants ----

test('T0 and T1 are exported', () => {
    assert.ok(T0 > 0 && T1 > T0, 'T0 and T1 should be positive with T1 > T0');
});
// ---- createSkids ----

function slidingPath() {
    // Sharp turn while moving fast over points 0..4, then straightens.
    return [
        [0, 0, 0],
        [2, 0, 0.5],
        [4, 0, 1.0],
        [6, 0, 1.5],
        [8, 0, 2.0],
        [10, 0, 2.0],
    ];
}

test('update() limits mark drawRange to current frame and restores on seek back', () => {
    const THREE = makeFakeTHREE();
    const scene = makeScene();
    const skids = createSkids(THREE, scene, toWorld);
    skids.setCars([{ path: slidingPath() }]);

    const markMesh = scene.added.find((o) => o instanceof FakeMesh && o.geometry.getAttribute('pathIndex'));
    assert.ok(markMesh, 'expected a mark mesh');

    skids.update(0);
    const countAt0 = markMesh.geometry.drawRange.count;

    skids.update(4);
    const countAt4 = markMesh.geometry.drawRange.count;

    assert.ok(countAt0 < countAt4, `expected drawRange at frame 0 (${countAt0}) < frame 4 (${countAt4})`);

    skids.update(0);
    const countBackAt0 = markMesh.geometry.drawRange.count;
    assert.equal(countBackAt0, countAt0, 'drawRange should restore when seeking back to frame 0');

    skids.dispose();
});

test('setCars() does not dispose shared mark material; dispose() does', () => {
    const THREE = makeFakeTHREE();
    const scene = makeScene();
    const skids = createSkids(THREE, scene, toWorld);

    skids.setCars([{ path: slidingPath() }]);
    const firstMesh = scene.added.find((o) => o instanceof FakeMesh && o.geometry.getAttribute('pathIndex'));
    assert.ok(firstMesh, 'expected a mark mesh');
    const markMat = firstMesh.material;

    skids.setCars([{ path: slidingPath() }]);
    assert.equal(markMat.disposed, false, 'shared mark material must not be disposed by setCars()');

    const newMesh = scene.added.filter((o) => o instanceof FakeMesh && o.geometry.getAttribute('pathIndex')).at(-1);
    assert.ok(newMesh, 'expected a new mark mesh after second setCars()');
    assert.equal(newMesh.material, markMat, 'new mesh should reuse shared mark material');
    assert.equal(newMesh.material.disposed, false, 'new mesh material must not be disposed');

    skids.dispose();
    assert.equal(markMat.disposed, true, 'dispose() must dispose shared mark material');
});

function straightDriftingPath() {
    // Moves straight along x, but heading is 0.5 rad off the travel direction:
    // the drift angle makes every point except the last slip >= 0.35.
    return [[0, 0, 0.5], [2, 0, 0.5], [4, 0, 0.5], [6, 0, 0.5], [8, 0, 0.5]];
}

function calmThenSlidePath() {
    // Starts with aligned heading and motion (no slip), then slides from frame 2.
    return [[0, 0, 0], [2, 0, 0], [4, 0, 0], [6, 0, 0.5], [8, 0, 1.0], [10, 0, 1.5]];
}

const toWorldHigh = (x, y) => ({ x, z: y, h: 5 });

function findSmoke(scene) {
    const smoke = scene.added.find((o) => o instanceof FakePoints && o.geometry.getAttribute('age'));
    assert.ok(smoke, 'expected smoke Points with an age attribute');
    return smoke;
}

test('buildMarkGeometry draws quads on both sides of the heading, 0.7 m apart from the path', () => {
    const THREE = makeFakeTHREE();
    const scene = makeScene();
    const skids = createSkids(THREE, scene, toWorld);
    const path = straightDriftingPath();
    skids.setCars([{ path }]);

    const markMesh = scene.added.find((o) => o instanceof FakeMesh && o.geometry.getAttribute('pathIndex'));
    assert.ok(markMesh, 'expected a mark mesh');

    const pos = markMesh.geometry.getAttribute('position').array;
    const idx = markMesh.geometry.getAttribute('pathIndex').array;
    assert.equal(pos.length, 3 * 8 * 4, '4 marked points x 2 quads x 4 vertices');

    for (let group = 0; group < idx.length / 8; group++) {
        const base = group * 8;
        const pointIndex = idx[base];
        assert.equal(idx[base + 7], pointIndex, 'each group of 8 vertices belongs to one path point');
        const [x, y, angle] = path[pointIndex];
        const lx = -Math.sin(angle), lz = Math.cos(angle); // left across heading
        const centre = (vertex) => {
            let cx = 0, cz = 0;
            for (let j = 0; j < 4; j++) {
                cx += pos[3 * (vertex + j)];
                cz += pos[3 * (vertex + j) + 2];
            }
            return [cx / 4, cz / 4];
        };
        const [ax, az] = centre(base);
        const [bx, bz] = centre(base + 4);
        const sideA = (ax - x) * lx + (az - y) * lz;
        const sideB = (bx - x) * lx + (bz - y) * lz;
        assert.ok(Math.abs(sideA - 0.7) < 1e-3, `left quad should sit +0.7 m across heading, got ${sideA}`);
        assert.ok(Math.abs(sideB + 0.7) < 1e-3, `right quad should sit -0.7 m across heading, got ${sideB}`);
        assert.ok(Math.abs(sideA - sideB - 1.4) < 1e-3, `quad centres should differ by ~1.4 m, got ${sideA - sideB}`);
    }
    skids.dispose();
});

test('visible smoke sits at or above toWorld ground height', () => {
    const THREE = makeFakeTHREE();
    const scene = makeScene();
    const skids = createSkids(THREE, scene, toWorldHigh);
    skids.setCars([{ path: slidingPath() }]);
    const smoke = findSmoke(scene);

    skids.update(3);
    const pos = smoke.geometry.getAttribute('position').array;
    let visible = 0;
    for (let i = 0; i < pos.length / 3; i++) {
        const y = pos[3 * i + 1];
        if (y > -1000) {
            visible++;
            assert.ok(y >= 5, `visible particle ${i} at y=${y} should be >= toWorld height 5`);
        }
    }
    assert.ok(visible > 0, 'expected visible smoke at a skidding frame');
    skids.dispose();
});

test('smoke particles are parked at y = -1e4 initially and once slip ends', () => {
    const THREE = makeFakeTHREE();
    const scene = makeScene();
    const skids = createSkids(THREE, scene, toWorldHigh);
    const path = calmThenSlidePath();
    const slip = slipAlong(path);
    assert.equal(slip[0], 0, 'path start must not skid');
    assert.ok(slip[3] > 0.35, 'a later frame must skid');
    skids.setCars([{ path }]);
    const smoke = findSmoke(scene);

    const assertAllHidden = (label) => {
        const pos = smoke.geometry.getAttribute('position').array;
        for (let i = 0; i < pos.length / 3; i++) {
            assert.equal(pos[3 * i + 1], -1e4, `${label}: particle ${i} y=${pos[3 * i + 1]} should be parked`);
        }
    };
    assertAllHidden('before first update');
    skids.update(3);
    skids.update(0);
    assertAllHidden('after slip ends');
    skids.dispose();
});
