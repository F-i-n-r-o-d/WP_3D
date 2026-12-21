import { LIVERIES, gridLiveries } from '../../public/js/gt-liveries.js';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import * as THREE from '../../public/vendor/three/build/three.module.min.js';
import { DESIGNS, buildCar } from '../../public/js/car-designs.js';

// Only dimensions stated in the task are enforced.
const SPECS = {
    cup:        { length: 4.6, width: 1.9, height: 1.28 },
    endurance:  { length: 4.2, width: 1.78, height: 1.0 },
    prototype:  { length: 5.0, width: 2.0, height: 1.05 },
};

function boxSize(group) {
    const box = new THREE.Box3().setFromObject(group);
    const size = new THREE.Vector3();
    box.getSize(size);
    return { x: size.x, y: size.y, z: size.z, box };
}

function triCount(group) {
    let n = 0;
    group.traverse((obj) => {
        if (!obj.isMesh || !obj.geometry) return;
        const g = obj.geometry;
        n += g.index ? g.index.count / 3 : g.attributes.position.count / 3;
    });
    return Math.round(n);
}

function paintMaterials(group) {
    const found = [];
    group.traverse((obj) => {
        if (!obj.isMesh) return;
        const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
        for (const m of mats) {
            if (m && typeof m.name === 'string' && m.name.startsWith('paint_primary')) found.push(m);
        }
    });
    return found;
}

function wheelCount(group) {
    let n = 0;
    group.traverse((obj) => { if (obj.name === 'wheel') n++; });
    return n;
}

test('DESIGNS lists the three cars', () => {
    assert.deepEqual(DESIGNS, ['cup', 'endurance', 'prototype']);
});

for (const design of DESIGNS) {
    test(`${design}: builds and matches spec`, () => {
        const car = buildCar(THREE, design);
        assert.ok(car.isGroup, 'buildCar returns a Group');

        const { x: width, y: height, z: length, box } = boxSize(car);
        const spec = SPECS[design];
        const tol = 0.10;

        assert.ok(Math.abs(length - spec.length) / spec.length <= tol,
            `length ${length.toFixed(3)}m outside 10% of ${spec.length}m`);
        assert.ok(Math.abs(width - spec.width) / spec.width <= tol,
            `width ${width.toFixed(3)}m outside 10% of ${spec.width}m`);
        assert.ok(Math.abs(height - spec.height) / spec.height <= tol,
            `height ${height.toFixed(3)}m outside 10% of ${spec.height}m`);

        // Wheels on ground: bottom of bounding box near y=0.
        assert.ok(box.min.y > -0.05 && box.min.y < 0.08,
            `bottom ${box.min.y.toFixed(3)} should sit on y=0`);
        // Centred on ground: origin roughly at centre.
        assert.ok(Math.abs((box.min.x + box.max.x) / 2) < 0.15, 'centred on x');
        assert.ok(Math.abs((box.min.z + box.max.z) / 2) < 0.25, 'centred on z');

        // At least one paint_primary material.
        const paints = paintMaterials(car);
        assert.ok(paints.length >= 1, 'has paint_primary material');
        for (const p of paints) {
            assert.equal(p.name, 'paint_primary');
            assert.ok(p.isMeshStandardMaterial, 'paint is MeshStandardMaterial');
            assert.ok(Math.abs(p.metalness - 0.4) < 0.05, `metalness ${p.metalness}`);
            assert.ok(Math.abs(p.roughness - 0.35) < 0.05, `roughness ${p.roughness}`);
        }

        // 4 wheels.
        assert.equal(wheelCount(car), 4, 'has 4 wheels');
        let meshes = 0;
        car.traverse((node) => {
            if (!node.isMesh) return;
            meshes++;
            assert.ok(node.geometry.attributes.normal.array.every(Number.isFinite), 'finite normals');
            assert.ok(node.geometry.attributes.position.array.every(Number.isFinite), 'finite vertices');
        });
        assert.ok(meshes <= 7, 'keep trim and wheels batched');

        // Triangle count under 6000.
        const tris = triCount(car);
        assert.ok(tris > 200, `triangle count ${tris} suspiciously low`);
        assert.ok(tris < 6000, `triangle count ${tris} >= 6000`);

        // Every mesh casts shadow.
        car.traverse((obj) => {
            if (obj.isMesh) assert.equal(obj.castShadow, true, `mesh ${obj.name || '(unnamed)'} missing castShadow`);
        });
    });

    test(`${design}: deterministic`, () => {
        const a = buildCar(THREE, design);
        const b = buildCar(THREE, design);
        assert.equal(triCount(a), triCount(b), 'triangle count matches');
        const sa = boxSize(a);
        const sb = boxSize(b);
        for (const k of ['x', 'y', 'z']) {
            assert.ok(Math.abs(sa[k] - sb[k]) < 1e-6, `bbox ${k} matches`);
        }
        // Same number of meshes and same names in order.
        const namesA = [];
        const namesB = [];
        a.traverse((o) => { if (o.isMesh) namesA.push(o.name); });
        b.traverse((o) => { if (o.isMesh) namesB.push(o.name); });
        assert.deepEqual(namesA, namesB);
    });
}

test('endurance has paint_secondary stripe material', () => {
    const car = buildCar(THREE, 'endurance');
    const names = [];
    car.traverse((obj) => {
        if (!obj.isMesh) return;
        const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
        for (const m of mats) if (m?.name) names.push(m.name);
    });
    assert.ok(names.includes('paint_secondary'), 'has paint_secondary material');
});

test('ten liveries rotate across campaigns without expanding the three-car field', () => {
    const seen = new Set();
    assert.deepEqual(gridLiveries(0), LIVERIES.slice(0, 3));
    for (let campaign = 0; campaign < 12; campaign++) {
        const grid = gridLiveries(campaign);
        assert.deepEqual(grid.map(l => l.design), DESIGNS);
        assert.deepEqual(gridLiveries(campaign), grid);
        for (const livery of grid) seen.add(livery);
    }
    assert.equal(seen.size, 10);
    for (const livery of seen) {
        const car = buildCar(THREE, livery.design, livery);
        assert.equal(paintMaterials(car)[0].color.getHex(), livery.paint);
        const wheelColors = new Set();
        car.getObjectByName('wheel').traverse(node => {
            if (!node.isMesh) return;
            const attribute = node.geometry.attributes.color;
            const color = new THREE.Color();
            for (let i = 0; i < attribute.count; i++) {
                wheelColors.add(color.fromBufferAttribute(attribute, i).getHex());
            }
        });
        assert.ok(wheelColors.has(livery.rim), 'spokes match the livery');
        assert.ok(wheelColors.has(livery.accent), 'centre locks match the livery');
        assert.equal(triCount(car), triCount(buildCar(THREE, livery.design)));
    }
});
