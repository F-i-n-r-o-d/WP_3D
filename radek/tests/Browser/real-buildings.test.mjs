import test from 'node:test';
import assert from 'node:assert/strict';
import { footprintCells, buildingMesh, triangulate } from '../../public/js/real-buildings.js';

const flat = () => 0;
const square = (w = 2) => [10, 10, 10 + w, 10, 10 + w, 10 + w, 10, 10 + w];
const reversed = (p) => { const r = []; for (let i = p.length - 2; i >= 0; i -= 2) r.push(p[i], p[i + 1]); return r; };

// Every triangle's geometric normal (right-hand rule) must agree with its vertex normal,
// so three.js front faces look outwards and roofs look up.
function assertFacesOut(m, convex) {
    const P = m.positions, N = m.normals, I = m.index;
    for (let t = 0; t < I.length; t += 3) {
        const [a, b, c] = [I[t], I[t + 1], I[t + 2]];
        const u = [P[3 * b] - P[3 * a], P[3 * b + 1] - P[3 * a + 1], P[3 * b + 2] - P[3 * a + 2]];
        const v = [P[3 * c] - P[3 * a], P[3 * c + 1] - P[3 * a + 1], P[3 * c + 2] - P[3 * a + 2]];
        const n = [u[1] * v[2] - u[2] * v[1], u[2] * v[0] - u[0] * v[2], u[0] * v[1] - u[1] * v[0]];
        const dot = n[0] * N[3 * a] + n[1] * N[3 * a + 1] + n[2] * N[3 * a + 2];
        assert.ok(dot > 0, `triangle ${t / 3} disagrees with its normal`);
    }
    // On a convex footprint every wall normal also points away from the centre.
    if (!convex) return;
    let cx = 0, cz = 0;
    const n = P.length / 3;
    for (let i = 0; i < n; i++) { cx += P[3 * i] / n; cz += P[3 * i + 2] / n; }
    for (let i = 0; i < n; i++) {
        if (N[3 * i + 1] === 1) continue;
        const mid = (P[3 * i] - cx) * N[3 * i] + (P[3 * i + 2] - cz) * N[3 * i + 2];
        assert.ok(mid > 0, `wall vertex ${i} normal points inwards`);
    }
}

test('a 2x2 footprint covers its four cells', () => {
    const cells = footprintCells({ buildings: [{ p: square(), h: 10, k: 'block' }] });
    for (const c of ['10,10', '11,10', '10,11', '11,11']) assert.ok(cells.has(c), c);
    assert.ok(!cells.has('13,13'));
});

test('an L shape triangulates to n-2 triangles that cover its area', () => {
    const L = [0, 0, 4, 0, 4, 1, 1, 1, 1, 3, 0, 3]; // counter-clockwise, area 4 + 2 = 6
    const tris = triangulate(L);
    assert.equal(tris.length, 4);
    const area = tris.reduce((s, [a, b, c]) => s + Math.abs((L[2 * b] - L[2 * a]) * (L[2 * c + 1] - L[2 * a + 1]) - (L[2 * b + 1] - L[2 * a + 1]) * (L[2 * c] - L[2 * a])) / 2, 0);
    assert.equal(area, 6);
});

test('walls face out and roofs face up for either input winding', () => {
    for (const [p, convex] of [[square(), true], [reversed(square()), true], [[0, 0, 4, 0, 4, 1, 1, 1, 1, 3, 0, 3], false]]) {
        const m = buildingMesh({ buildings: [{ p, h: 10, k: 'block' }] }, { heightAt: flat, cellWorld: 2 });
        assert.ok(m.index.length > 0);
        assertFacesOut(m, convex);
    }
});

test('the base sits at the lowest corner and the top is h * heightScale above it', () => {
    const slope = (x) => x; // ground rises to the east
    const m = buildingMesh({ buildings: [{ p: square(), h: 20, k: 'block' }] }, { heightAt: slope, cellWorld: 2, heightScale: 0.5 });
    const ys = [];
    for (let i = 1; i < m.positions.length; i += 3) ys.push(m.positions[i]);
    assert.equal(Math.min(...ys), 10);
    assert.equal(Math.max(...ys), 20);
});

test('a self-intersecting bow tie is skipped without throwing', () => {
    const m = buildingMesh({ buildings: [{ p: [0, 0, 2, 2, 2, 0, 0, 2], h: 10, k: 'block' }] }, { heightAt: flat, cellWorld: 2 });
    assert.equal(m.index.length, 0);
});

test('groups split walls from roofs', () => {
    const m = buildingMesh({ buildings: [{ p: square(), h: 10, k: 'house' }] }, { heightAt: flat, cellWorld: 2 });
    assert.equal(m.groups[0].count, 4 * 6);
    assert.equal(m.groups[1].count, 2 * 3);
});
