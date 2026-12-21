import assert from 'node:assert/strict';
import { test } from 'node:test';
import { heliPose, flockPose, createAmbient } from '../../public/js/ambient3d.js';

test('heliPose keeps the helicopter on the focus circle at ~radius and ~38 m', () => {
    const focus = { x: 12, z: -7 };
    for (let t = 0; t <= 24; t += 0.37) {
        const p = heliPose(t, focus);
        const d = Math.hypot(p.x - focus.x, p.z - focus.z);
        assert.ok(Math.abs(d - 45) <= 1, `t=${t} distance ${d}`);
        assert.ok(p.y >= 30 && p.y <= 45, `t=${t} altitude ${p.y}`);
        assert.ok(Number.isFinite(p.yaw));
        assert.ok(Math.abs(p.bank - 0.25) < 1e-9);
    }
});

test('heliPose honours a custom radius', () => {
    const focus = { x: 0, z: 0 };
    for (let t = 0; t < 24; t += 0.5) {
        const p = heliPose(t, focus, 30);
        const d = Math.hypot(p.x - focus.x, p.z - focus.z);
        assert.ok(Math.abs(d - 30) <= 1, `t=${t} distance ${d}`);
    }
});

test('heliPose is deterministic', () => {
    const focus = { x: 3, z: 4 };
    for (const t of [0, 1.5, 7.3, 23.9]) {
        assert.deepEqual(heliPose(t, focus), heliPose(t, focus));
    }
});

test('heliPose yaw faces along the flight direction', () => {
    const focus = { x: 0, z: 0 };
    for (let t = 0; t < 24; t += 0.9) {
        const p = heliPose(t, focus);
        const a = Math.atan2(p.z - focus.z, p.x - focus.x);
        assert.ok(Math.abs(Math.sin(p.yaw) + Math.sin(a)) < 1e-6, `t=${t} yaw=${p.yaw} a=${a}`);
        assert.ok(Math.abs(Math.cos(p.yaw) - Math.cos(a)) < 1e-6, `t=${t} yaw=${p.yaw} a=${a}`);
    }
});

test('flockPose keeps birds at 25-40 m and flap in [-1,1]', () => {
    const centre = { x: 5, z: -3 };
    for (let t = 0; t <= 30; t += 0.6) {
        for (let k = 0; k < 3; k++) {
            for (let i = 0; i < 7; i++) {
                const p = flockPose(t, k, i, centre);
                assert.ok(p.y >= 20 && p.y <= 45, `t=${t} k=${k} i=${i} y=${p.y}`);
                assert.ok(p.y >= 25 && p.y <= 40, `t=${t} k=${k} i=${i} y=${p.y}`);
                assert.ok(p.flap >= -1 && p.flap <= 1, `t=${t} k=${k} i=${i} flap=${p.flap}`);
                assert.ok(Number.isFinite(p.x) && Number.isFinite(p.z));
            }
        }
    }
});

test('flockPose is deterministic per bird', () => {
    const centre = { x: 0, z: 0 };
    for (const t of [0, 2.5, 13]) {
        for (const k of [0, 1, 2]) {
            for (const i of [0, 3, 6]) {
                assert.deepEqual(flockPose(t, k, i, centre), flockPose(t, k, i, centre));
            }
        }
    }
});

test('ambient3d exports the scene factory without importing three', () => {
    assert.equal(typeof createAmbient, 'function');
});

// --- createAmbient with a minimal fake THREE (scene-level API only) ---

class FakeVec3 {
    constructor() { this.x = 0; this.y = 0; this.z = 0; }
}
class FakeEuler {
    constructor() { this.x = 0; this.y = 0; this.z = 0; }
}
class FakeObject3D {
    constructor() {
        this.children = [];
        this.position = new FakeVec3();
        this.rotation = new FakeEuler();
    }
    add(o) { this.children.push(o); }
    remove(o) {
        const i = this.children.indexOf(o);
        if (i >= 0) this.children.splice(i, 1);
    }
}
class FakeGeometry {
    constructor() { this.disposed = false; }
    dispose() { this.disposed = true; }
}
class FakeMaterial {
    constructor() { this.disposed = false; }
    dispose() { this.disposed = true; }
}
class FakeMesh extends FakeObject3D {
    constructor(geo, mat) {
        super();
        this.geometry = geo;
        this.material = mat;
    }
}
const fakeTHREE = {
    DoubleSide: 2,
    Object3D: FakeObject3D,
    BoxGeometry: class extends FakeGeometry {},
    PlaneGeometry: class extends FakeGeometry {},
    SphereGeometry: class extends FakeGeometry {},
    MeshStandardMaterial: FakeMaterial,
    Mesh: FakeMesh,
};
class FakeScene {
    constructor() { this.list = []; }
    add(o) { this.list.push(o); }
    remove(o) {
        const i = this.list.indexOf(o);
        if (i >= 0) this.list.splice(i, 1);
    }
}
function collectMeshes(obj, out = []) {
    for (const child of obj.children) {
        if (child.geometry) out.push(child);
        collectMeshes(child, out);
    }
    return out;
}

test('bird flocks fly near their own flock root, not at the track centre', () => {
    const scene = new FakeScene();
    const amb = createAmbient(fakeTHREE, scene, { centre: { x: 1000, z: -800 }, radius: 45 });
    amb.update(3);
    const flockRoots = scene.list.filter(
        (root) => root.children.length === 7 && root.children.every((c) => !c.geometry && c.children.length === 2),
    );
    assert.equal(flockRoots.length, 3, 'expected 3 flock roots with 7 birds each');
    for (const root of flockRoots) {
        for (const bird of root.children) {
            assert.ok(Math.abs(bird.position.x) < 20, `bird x=${bird.position.x} must be local to its root`);
            assert.ok(Math.abs(bird.position.z) < 20, `bird z=${bird.position.z} must be local to its root`);
        }
    }
    amb.dispose();
});

test('createAmbient builds the props with a fake THREE, still freezes motion, dispose cleans up', () => {
    const scene = new FakeScene();
    const amb = createAmbient(fakeTHREE, scene, { centre: { x: 0, z: 0 }, radius: 45 });
    assert.ok(scene.list.length >= 5, 'roots must be added to the scene');
    const meshes = [];
    for (const root of scene.list) collectMeshes(root, meshes);
    assert.ok(meshes.length >= 50, `expected ~58 meshes, got ${meshes.length}`);
    amb.update(1.5, { x: 5, z: -5 });
    amb.update(3.0, { x: 5, z: -5 });

    const stillScene = new FakeScene();
    const still = createAmbient(fakeTHREE, stillScene, { centre: { x: 0, z: 0 }, radius: 45, still: true });
    still.update(0, { x: 1, z: 1 });
    const snapshot = () => stillScene.list.map((r) => [r.position.x, r.position.y, r.position.z]);
    const before = snapshot();
    still.update(99, { x: 1, z: 1 });
    assert.deepEqual(snapshot(), before, 'still must ignore t');

    still.dispose();
    assert.equal(stillScene.list.length, 0, 'still dispose removes roots');
    amb.dispose();
    assert.equal(scene.list.length, 0, 'dispose removes roots');
    for (const m of meshes) {
        assert.ok(m.geometry.disposed, 'geometry freed');
        assert.ok(m.material.disposed, 'material freed');
    }
});
