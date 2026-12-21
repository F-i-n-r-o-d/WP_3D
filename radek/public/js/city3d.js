// City 3D: turns a city plan (city-plan.js) into three.js meshes. THREE is passed in as a
// parameter (like the other *_3d.js modules take what they need), so the module can be
// imported in Node, where there is no document: canvas textures are skipped there.
// World units are meters; a building's x, y, w, d, h are in cells as produced by planCity.

const hasDocument = () => typeof document !== 'undefined' && typeof document.createElement === 'function';

/** A tiny deterministic hash, so window patterns do not reshuffle on every load. */
function hash(a, b) {
    let h = (a * 374761393 + b * 668265263) | 0;
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    return ((h ^ (h >>> 16)) >>> 0);
}

/**
 * One procedural daytime facade per style: a white wall (tinted per building through the
 * instance colour) with rows of glass windows. Apartments get balconies, the old buildings
 * a stone base floor with shop windows.
 */
export function styleTexture(THREE, style) {
    if (!hasDocument() || typeof THREE.CanvasTexture !== 'function') return null;
    const size = 256;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');
    const cols = 8, rows = 8, cw = size / cols, ch = size / rows;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, size, size);
    for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
            const x = c * cw, y = r * ch;
            if (style === 'old' && r >= rows - 2) {
                // Stone base floor with a wide shop window.
                ctx.fillStyle = '#b8ad9c';
                ctx.fillRect(x, y, cw, ch);
                ctx.fillStyle = '#3d4a56';
                ctx.fillRect(x + cw * 0.15, y + ch * 0.25, cw * 0.7, ch * 0.75);
                continue;
            }
            // Glass: mostly sky reflection, some windows dark behind open shutters.
            ctx.fillStyle = hash(c * 31, r * 17) % 4 === 0 ? '#2e3742' : '#6f8496';
            ctx.fillRect(x + cw * 0.28, y + ch * 0.22, cw * 0.44, ch * 0.56);
            if (style === 'apartment' && hash(c * 7, r * 13) % 3 === 0) {
                // A balcony slab and rail under the window.
                ctx.fillStyle = '#d9d4cc';
                ctx.fillRect(x + cw * 0.18, y + ch * 0.78, cw * 0.64, ch * 0.08);
                ctx.fillStyle = '#4a4f57';
                ctx.fillRect(x + cw * 0.18, y + ch * 0.68, cw * 0.64, ch * 0.04);
            }
        }
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

/** Warm, sun-bleached wall colours of a harbour or old town. */
const WALLS = ['#f1e7d3', '#e9d2a6', '#dcb48a', '#f6f1e8', '#d6a77d', '#e7cdb0', '#c9b79c'];

/**
 * Draws the buildings from a plan: one InstancedMesh per style for the bodies (window
 * texture) and one for the roofs with a small parapet, so a scene with many buildings has
 * few draw calls. `toWorld(x, y)` maps cell coords to {x, z} meters, `heightAt(x, y)`
 * gives the ground y. Returns { dispose() }.
 */
export function addCity(THREE, scene, buildings, toWorld, heightAt) {
    if (!buildings || !buildings.length) return { dispose() {} };
    // Cell size in meters, taken from the first building's cell step.
    const b0 = buildings[0];
    const cx0 = b0.x + b0.w / 2, cy0 = b0.y + b0.d / 2;
    const p0 = toWorld(cx0, cy0);
    const p1 = toWorld(cx0 + 1, cy0);
    const q1 = toWorld(cx0, cy0 + 1);
    let cellW = Math.abs(p1.x - p0.x) || 2;
    let cellH = Math.abs(q1.z - p0.z) || 2;

    // Group by style: one pair of instanced meshes per style.
    const groups = {};
    for (const b of buildings) (groups[b.style] ??= []).push(b);
    const disposables = [];
    for (const [style, list] of Object.entries(groups)) {
        const texture = styleTexture(THREE, style);
        const material = new THREE.MeshStandardMaterial({ map: texture || undefined, roughness: 0.85 });
        const roof = new THREE.MeshStandardMaterial({ color: 0x9c958b, roughness: 0.95 });
        // Bodies: a unit box per building, scaled by its size in cells.
        const bodyGeo = new THREE.BoxGeometry(1, 1, 1);
        const bodies = new THREE.InstancedMesh(bodyGeo, material, list.length);
        // Parapets: thin slabs capping the roof edge.
        const paraGeo = new THREE.BoxGeometry(1, 1, 1);
        const parapets = new THREE.InstancedMesh(paraGeo, roof, list.length);
        const wall = new THREE.Color();
        const identity = new THREE.Quaternion(0, 0, 0, 1); // angles are snapped, footprints stay axis-aligned
        list.forEach((b, i) => {
            const bx = b.x + b.w / 2, by = b.y + b.d / 2;
            const wp = toWorld(bx, by);
            // Base at the lowest of the centre and the 4 footprint corners, so the building
            // never floats on a slope; the uphill side just goes into the ground.
            const base = Math.min(
                heightAt(bx, by),
                heightAt(b.x, b.y),
                heightAt(b.x + b.w, b.y),
                heightAt(b.x, b.y + b.d),
                heightAt(b.x + b.w, b.y + b.d),
            );
            const top = base + b.h * cellH;
            const m = new THREE.Matrix4();
            m.compose(new THREE.Vector3(wp.x, base + (b.h * cellH) / 2, wp.z), identity, new THREE.Vector3(b.w * cellW, b.h * cellH, b.d * cellH));
            bodies.setMatrixAt(i, m);
            if (bodies.setColorAt) bodies.setColorAt(i, wall.set(WALLS[hash(b.x, b.y) % WALLS.length]));
            const mp = new THREE.Matrix4();
            mp.compose(
                new THREE.Vector3(wp.x, top + 0.15 * cellH, wp.z),
                identity,
                new THREE.Vector3(b.w * cellW * 0.96, 0.3 * cellH, b.d * cellH * 0.96),
            );
            parapets.setMatrixAt(i, mp);
        });
        bodies.castShadow = bodies.receiveShadow = true;
        parapets.castShadow = parapets.receiveShadow = true;
        scene.add(bodies);
        scene.add(parapets);
        disposables.push({ mesh: bodies, geometry: bodyGeo, material, texture });
        disposables.push({ mesh: parapets, geometry: paraGeo, material: roof });
    }
    return {
        dispose() {
            for (const d of disposables) {
                d.mesh.dispose();
                if (d.geometry) d.geometry.dispose();
                if (d.material) d.material.dispose();
                if (d.texture) d.texture.dispose();
            }
        },
    };
}
