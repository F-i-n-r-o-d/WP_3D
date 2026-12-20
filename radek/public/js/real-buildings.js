// Real buildings: OpenStreetMap footprints around a circuit (public/data/buildings/<key>.json,
// written by database/data/tracks/import-buildings.php) extruded into one merged mesh.
// The geometry is built by pure functions so Node tests can check it without three.js.
//
// Footprints are in grid cells (x right, y down) at the importer's 5 m per cell, heights in real
// metres. The 3D view draws a cell smaller than 5 m, so heights are scaled down too
// (heightScale) to keep buildings from turning into needles.

import { styleTexture } from './city3d.js';

const WALLS = ['#f1e7d3', '#e9d2a6', '#dcb48a', '#f6f1e8', '#d6a77d', '#e7cdb0', '#c9b79c'];
const HOUSE_WALLS = ['#f4efe4', '#efe6d2', '#e8dcc4', '#f7f4ee'];
const ROOFS = {
    house: ['#a4553a', '#9a4b33', '#b0644a', '#8e4a36'],
    industrial: ['#b9bcbf', '#a9adb1', '#c4c6c8'],
    other: ['#8f8a82', '#9a958c', '#857f77', '#a39d93'],
};
// One facade tile: 8 windows across and 8 floors up.
const FLOOR_M = 3.2;
const WINDOW_M = 3;

function hash(a, b) {
    let h = (Math.round(a * 10) * 374761393 + Math.round(b * 10) * 668265263) | 0;
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    return (h ^ (h >>> 16)) >>> 0;
}

function rgb(hex) {
    const n = parseInt(hex.slice(1), 16);
    return [((n >> 16) & 255) / 255, ((n >> 8) & 255) / 255, (n & 255) / 255];
}

function pointIn(px, py, p) {
    let inside = false;
    for (let i = 0, j = p.length - 2; i < p.length; j = i, i += 2) {
        const xi = p[i], yi = p[i + 1], xj = p[j], yj = p[j + 1];
        if ((yi > py) !== (yj > py) && px < ((xj - xi) * (py - yi)) / (yj - yi) + xi) inside = !inside;
    }
    return inside;
}

/** Twice the signed area; positive when the vertices run counter-clockwise in x-right, y-up. */
function signedArea2(p) {
    let s = 0;
    for (let i = 0, j = p.length - 2; i < p.length; j = i, i += 2) s += p[j] * p[i + 1] - p[i] * p[j + 1];
    return s;
}

/** Every grid cell a footprint covers, as "cx,cy", so scenery and trees keep out. */
export function footprintCells(data) {
    const cells = new Set();
    for (const b of data?.buildings ?? []) {
        const p = b.p;
        let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
        for (let i = 0; i < p.length; i += 2) {
            x0 = Math.min(x0, p[i]); x1 = Math.max(x1, p[i]);
            y0 = Math.min(y0, p[i + 1]); y1 = Math.max(y1, p[i + 1]);
            cells.add(`${Math.floor(p[i])},${Math.floor(p[i + 1])}`);
        }
        for (let cy = Math.floor(y0); cy <= Math.floor(y1); cy++) {
            for (let cx = Math.floor(x0); cx <= Math.floor(x1); cx++) {
                if (pointIn(cx + 0.5, cy + 0.5, p)) cells.add(`${cx},${cy}`);
            }
        }
    }
    return cells;
}

function segmentsCross(ax, ay, bx, by, cx, cy, dx, dy) {
    const o = (px, py, qx, qy, rx, ry) => Math.sign((qx - px) * (ry - py) - (qy - py) * (rx - px));
    const o1 = o(ax, ay, bx, by, cx, cy), o2 = o(ax, ay, bx, by, dx, dy);
    const o3 = o(cx, cy, dx, dy, ax, ay), o4 = o(cx, cy, dx, dy, bx, by);
    return o1 * o2 < 0 && o3 * o4 < 0;
}

function selfIntersects(p) {
    const n = p.length / 2;
    for (let i = 0; i < n; i++) {
        const a = i, b = (i + 1) % n;
        for (let j = i + 2; j < n; j++) {
            const c = j, d = (j + 1) % n;
            if (d === a) continue; // neighbours share a vertex
            if (segmentsCross(p[2 * a], p[2 * a + 1], p[2 * b], p[2 * b + 1], p[2 * c], p[2 * c + 1], p[2 * d], p[2 * d + 1])) return true;
        }
    }
    return false;
}

/**
 * Ear clipping of a simple polygon given counter-clockwise (positive signedArea2).
 * Returns vertex index triples, or null when no ear can be found.
 */
export function triangulate(p) {
    const n = p.length / 2;
    const left = Array.from({ length: n }, (_, i) => i);
    const tris = [];
    const x = (i) => p[2 * i], y = (i) => p[2 * i + 1];
    const cross = (a, b, c) => (x(b) - x(a)) * (y(c) - y(a)) - (y(b) - y(a)) * (x(c) - x(a));
    const inTri = (q, a, b, c) => cross(a, b, q) >= 0 && cross(b, c, q) >= 0 && cross(c, a, q) >= 0;
    let guard = n * n + 10;
    while (left.length > 3 && guard-- > 0) {
        let clipped = false;
        for (let k = 0; k < left.length; k++) {
            const a = left[(k + left.length - 1) % left.length], b = left[k], c = left[(k + 1) % left.length];
            if (cross(a, b, c) <= 1e-9) continue; // reflex or flat
            if (left.some((q) => q !== a && q !== b && q !== c && inTri(q, a, b, c))) continue;
            tris.push([a, b, c]);
            left.splice(k, 1);
            clipped = true;
            break;
        }
        if (!clipped) return null;
    }
    if (left.length === 3) tris.push(left.slice());
    return tris;
}

/**
 * Wall and roof arrays for every footprint. Walls come first in the index, then roofs:
 * groups = [{ start: 0, count: wallCount }, { start: wallCount, count: roofCount }].
 * World x = x * cellWorld, world z = y * cellWorld, world y from heightAt (in grid cells).
 */
export function buildingMesh(data, { heightAt, cellWorld, heightScale = 0.5 }) {
    const pos = [], nor = [], uv = [], col = [], walls = [], roofs = [];
    const tileU = WINDOW_M * 8 * heightScale;
    const tileV = FLOOR_M * 8 * heightScale;
    for (const b of data?.buildings ?? []) {
        let p = b.p;
        if (!p || p.length < 6 || selfIntersects(p)) continue;
        // Grid y points down, so counter-clockwise on screen is a negative area here; flip
        // to the maths orientation the ear clipper and outward normals expect.
        const flipped = p.map((v, i) => (i % 2 ? -v : v));
        if (signedArea2(flipped) < 0) {
            const r = [];
            for (let i = p.length - 2; i >= 0; i -= 2) r.push(p[i], p[i + 1]);
            p = r;
        }
        const q = p.map((v, i) => (i % 2 ? -v : v));
        const tris = triangulate(q);
        if (!tris) continue;
        const n = p.length / 2;
        let cx = 0, cy = 0;
        for (let i = 0; i < n; i++) { cx += p[2 * i]; cy += p[2 * i + 1]; }
        let base = heightAt(cx / n, cy / n);
        for (let i = 0; i < n; i++) base = Math.min(base, heightAt(p[2 * i], p[2 * i + 1]));
        const top = base + b.h * heightScale;
        const seed = hash(p[0], p[1]);
        const wall = rgb((b.k === 'house' ? HOUSE_WALLS : WALLS)[seed % (b.k === 'house' ? HOUSE_WALLS.length : WALLS.length)]);
        const roofSet = ROOFS[b.k] ?? ROOFS.other;
        const roof = rgb(roofSet[(seed >>> 4) % roofSet.length]);

        let along = 0;
        for (let i = 0; i < n; i++) {
            const j = (i + 1) % n;
            const ax = p[2 * i] * cellWorld, az = p[2 * i + 1] * cellWorld;
            const bx = p[2 * j] * cellWorld, bz = p[2 * j + 1] * cellWorld;
            const len = Math.hypot(bx - ax, bz - az);
            if (len < 1e-6) continue;
            // Counter-clockwise in maths orientation (x, -z) puts the outside on the right of
            // a→b, which in world x/z is (-dz, dx).
            const nx = -(bz - az) / len, nz = (bx - ax) / len;
            const k = pos.length / 3;
            pos.push(ax, base, az, bx, base, bz, bx, top, bz, ax, top, az);
            for (let v = 0; v < 4; v++) { nor.push(nx, 0, nz); col.push(...wall); }
            const u0 = along / tileU, u1 = (along + len) / tileU, v1 = (top - base) / tileV;
            uv.push(u0, 0, u1, 0, u1, v1, u0, v1);
            walls.push(k, k + 1, k + 2, k, k + 2, k + 3);
            along += len;
        }
        const k = pos.length / 3;
        for (let i = 0; i < n; i++) {
            pos.push(p[2 * i] * cellWorld, top, p[2 * i + 1] * cellWorld);
            nor.push(0, 1, 0);
            uv.push(0, 0);
            col.push(...roof);
        }
        for (const [a, bb, c] of tris) roofs.push(k + a, k + bb, k + c);
    }
    const index = new Uint32Array(walls.length + roofs.length);
    index.set(walls, 0);
    index.set(roofs, walls.length);
    return {
        positions: new Float32Array(pos),
        normals: new Float32Array(nor),
        uvs: new Float32Array(uv),
        colors: new Float32Array(col),
        index,
        groups: [{ start: 0, count: walls.length }, { start: walls.length, count: roofs.length }],
    };
}

/** Adds the merged mesh to the scene. Returns { cells, dispose() }. */
export function addRealBuildings(THREE, scene, data, { heightAt, cellWorld, heightScale }) {
    if (!data?.buildings?.length) return { cells: new Set(), dispose() {} };
    const m = buildingMesh(data, { heightAt, cellWorld, heightScale });
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(m.positions, 3));
    geometry.setAttribute('normal', new THREE.BufferAttribute(m.normals, 3));
    geometry.setAttribute('uv', new THREE.BufferAttribute(m.uvs, 2));
    geometry.setAttribute('color', new THREE.BufferAttribute(m.colors, 3));
    geometry.setIndex(new THREE.BufferAttribute(m.index, 1));
    for (const [i, g] of m.groups.entries()) geometry.addGroup(g.start, g.count, i);
    geometry.computeBoundingSphere();
    const texture = styleTexture(THREE, 'apartment');
    if (texture) texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    const wallMaterial = new THREE.MeshStandardMaterial({ map: texture || undefined, vertexColors: true, roughness: 0.85 });
    const roofMaterial = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.95 });
    const mesh = new THREE.Mesh(geometry, [wallMaterial, roofMaterial]);
    mesh.castShadow = mesh.receiveShadow = true;
    scene.add(mesh);
    return {
        cells: footprintCells(data),
        dispose() {
            scene.remove(mesh);
            geometry.dispose();
            wallMaterial.dispose();
            roofMaterial.dispose();
            texture?.dispose();
        },
    };
}
