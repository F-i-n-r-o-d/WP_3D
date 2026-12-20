// City plan for street circuits (Monaco, Baku): a pure function on the track grid, so a Node
// test can check it; city3d.js turns the plan into three.js meshes. Planning is visual only:
// a building never changes how a car drives.
//
// Units are cells (1 cell = 2 m in 3D). The track string is row-major, one char per cell:
// '.' is off-road, any other char is a road/kerb/finish cell. A building footprint is an
// axis-aligned rectangle of cells: x, y is the top-left cell, w runs along x, d along y.
// angle is snapped to multiples of 90 degrees, so the footprint walls stay parallel to the
// road axes, and it is the direction from the building to its nearest road cell.

const STYLES = ['apartment', 'hotel', 'tower', 'old'];
const MAX_SIDE = 4; // longest side of a footprint, in cells

/** Deterministic PRNG (mulberry32): the same seed gives the same sequence. */
function rng(seed) {
    let a = (seed >>> 0) || 1;
    return () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** Snap a direction angle to a multiple of 90 degrees. */
function snapAngle(dx, dy) {
    const deg = Math.atan2(dy, dx) * 180 / Math.PI;
    const a = Math.round(deg / 90) * 90;
    return ((a % 360) + 360) % 360;
}

export function planCity(cells, width, height, options) {
    options = options || {};
    const setback = options.setback === undefined ? 2 : options.setback;
    const density = options.density === undefined ? 0.5 : options.density;
    const minH = options.minH === undefined ? 3 : options.minH;
    let maxH = options.maxH === undefined ? 12 : options.maxH;
    if (maxH < minH) maxH = minH;
    const seed = typeof options.seed === 'number' ? options.seed : 1;
    const region = options.region || null;
    // reach: no footprint anchors farther than this many cells (walking distance) from the
    // road, and anchors thin out linearly past half of it, so the city edge follows the track.
    const reach = options.reach === undefined ? Infinity : options.reach;
    const n = width * height;
    if (cells.length !== n) throw new Error(`track string has ${cells.length} cells, expected ${n}`);

    // source[i]: the road cell nearest to cell i (multi-source BFS); dist[i] is its distance.
    // -1 when a cell is unreachable from any road cell.
    const source = new Int32Array(n).fill(-1);
    const dist = new Int32Array(n).fill(-1);
    const queue = [];
    for (let i = 0; i < n; i++) {
        if (cells[i] !== '.') {
            source[i] = i;
            dist[i] = 0;
            queue.push(i);
        }
    }
    for (let head = 0; head < queue.length; head++) {
        const i = queue[head];
        const x = i % width, y = (i - x) / width;
        for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
            const nx = x + dx, ny = y + dy;
            if (nx < 0 || ny < 0 || nx >= width || ny >= height) continue;
            const j = ny * width + nx;
            if (dist[j] !== -1) continue;
            dist[j] = dist[i] + 1;
            source[j] = source[i];
            queue.push(j);
        }
    }

    // A cell can host a footprint only when it is off-road and outside the setback square of
    // every road cell: max(|dx|, |dy|) >= setback for all road cells.
    const blocked = new Uint8Array(n);
    if (setback > 0) {
        for (let i = 0; i < n; i++) {
            if (cells[i] === '.') continue;
            const rx = i % width, ry = (i - rx) / width;
            for (let dy = -(setback - 1); dy <= setback - 1; dy++) {
                for (let dx = -(setback - 1); dx <= setback - 1; dx++) {
                    const nx = rx + dx, ny = ry + dy;
                    if (nx < 0 || ny < 0 || nx >= width || ny >= height) continue;
                    blocked[ny * width + nx] = 1;
                }
            }
        }
    }

    // Candidate cells: off-road, outside every road setback square, inside the region.
    const usable = new Uint8Array(n);
    let avail = 0;
    for (let i = 0; i < n; i++) {
        if (cells[i] !== '.' || blocked[i]) continue;
        const x = i % width, y = (i - x) / width;
        if (region && (x < region.x0 || x > region.x1 || y < region.y0 || y > region.y1)) continue;
        usable[i] = 1;
        avail++;
    }
    if (!(density > 0)) return [];
    let target = Math.min(avail, Math.round(density * avail));

    // Anchors are tried nearest the road first, so the blocks line the streets; ties by row.
    const order = [];
    for (let i = 0; i < n; i++) if (usable[i]) order.push(i);
    order.sort((a, b) => (dist[a] < 0 ? Infinity : dist[a]) - (dist[b] < 0 ? Infinity : dist[b]) || a - b);

    // Place footprints greedily; each takes the free run down its column and right along the
    // rows it spans, so footprints never overlap.
    const used = new Uint8Array(n);
    const freeAt = (x, y) => {
        if (x < 0 || y < 0 || x >= width || y >= height) return false;
        const i = y * width + x;
        return usable[i] && !used[i];
    };
    const random = rng(seed);
    const buildings = [];
    let placed = 0; // cells covered so far, measured against target
    for (let k = 0; k < order.length && placed < target; k++) {
        const i = order[k];
        if (used[i]) continue;
        if (reach !== Infinity && dist[i] < 0) continue; // cell with no reachable road
        if (dist[i] > reach || (dist[i] > reach / 2 && random() < (dist[i] - reach / 2) / (reach / 2))) continue;
        const x = i % width, y = (i - x) / width;
        let d = 1;
        while (d < MAX_SIDE && y + d < height && freeAt(x, y + d)) d++;
        let w = 1;
        while (w < MAX_SIDE && x + w < width) {
            let ok = true;
            for (let yy = y; yy < y + d; yy++) {
                if (!freeAt(x + w, yy)) {
                    ok = false;
                    break;
                }
            }
            if (!ok) break;
            w++;
        }
        for (let yy = y; yy < y + d; yy++) {
            for (let xx = x; xx < x + w; xx++) used[yy * width + xx] = 1;
        }
        // angle: direction from the footprint to its nearest road cell, snapped to 90 degrees.
        const cx = x + w / 2, cy = y + d / 2;
        const r = source[i] >= 0 ? source[i] : -1;
        const rx = r >= 0 ? r % width : 0;
        const ry = r >= 0 ? (r - rx) / width : 0;
        const angle = r >= 0 ? snapAngle(rx - cx, ry - cy) : 0;
        const h = minH + Math.floor(random() * (maxH - minH + 1));
        const style = STYLES[Math.floor(random() * STYLES.length)];
        buildings.push({ x, y, w, d, h, angle, style, seed });
        placed += w * d;
    }
    return buildings;
}
