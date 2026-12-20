// Where the trackside models stand in the 3D replay. Plain functions on the track grid, so a Node
// test can check them; replay3d.js turns the plan into meshes. Scenery is only visual: the
// simulation never sees it, so a prop can never change how a car drives.
//
// Units are cells (1 cell = 2 m in 3D). A placed prop is { x, y, nx, ny }: its centre and the unit
// vector pointing away from the road. The model's long side runs along the road.

const isRoad = (c) => c !== undefined && c !== '.' && c !== 'w';

// Model footprints in cells, [along the road, across], from the GLB bounding boxes (docs/racing-assets.md);
// the box-built props (camTower, campTent, camper, mast) are sized to their model.
export const SIZES = {
    stand: [10, 6.4],
    pitWall: [3, 2],
    tyres: [2, 0.7],
    foam: [2, 0.5],
    fence: [2.5, 0.3],
    kerb: [2.5, 0.5],
    cone: [0.6, 0.6],
    post: [3, 3],
    flag: [1.5, 1.5],
    board: [3, 0.4],
    crowd: [2.5, 2],
    tent: [3, 3],
    truck: [4, 1.6],
    camTower: [2.5, 2.5],
    campTent: [1.5, 1.5],
    camper: [3, 1.6],
    mast: [0.8, 0.8],
};

const PROBE = 10; // radius of the circle that measures how much a bend curves

/**
 * For every cell: the distance to the nearest road cell centre (chamfer 1 / √2) and which road
 * cell that is. Two passes over the grid, like a blur, instead of a search from every cell.
 */
export function distanceField(track) {
    const { width, height, cells } = track;
    const dist = new Float32Array(width * height).fill(Infinity);
    const source = new Int32Array(width * height).fill(-1);
    for (let i = 0; i < cells.length; i++) {
        if (isRoad(cells[i])) {
            dist[i] = 0;
            source[i] = i;
        }
    }
    const pass = (from, to, step, neighbours) => {
        for (let y = from[1]; y !== to[1]; y += step) {
            for (let x = from[0]; x !== to[0]; x += step) {
                const i = y * width + x;
                for (const [dx, dy, cost] of neighbours) {
                    const ax = x + dx, ay = y + dy;
                    if (ax < 0 || ay < 0 || ax >= width || ay >= height) continue;
                    const j = ay * width + ax;
                    if (dist[j] + cost < dist[i]) {
                        dist[i] = dist[j] + cost;
                        source[i] = source[j];
                    }
                }
            }
        }
    };
    const D = Math.SQRT2;
    pass([0, 0], [width, height], 1, [[-1, 0, 1], [0, -1, 1], [-1, -1, D], [1, -1, D]]);
    pass([width - 1, height - 1], [-1, -1], -1, [[1, 0, 1], [0, 1, 1], [1, 1, D], [-1, 1, D]]);
    return { dist, source };
}

/** Steps from each road cell to the finish (search over road cells, like TrackGrid in PHP). */
export function finishDistances(track) {
    const { width, height, cells } = track;
    const steps = new Int32Array(width * height).fill(-1);
    const queue = [];
    for (let i = 0; i < cells.length; i++) {
        if (cells[i] === 'F') {
            steps[i] = 0;
            queue.push(i);
        }
    }
    for (let head = 0; head < queue.length; head++) {
        const i = queue[head];
        const x = i % width, y = (i - x) / width;
        for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
            const ax = x + dx, ay = y + dy;
            const j = ay * width + ax;
            if (ax < 0 || ay < 0 || ax >= width || ay >= height || steps[j] !== -1 || !isRoad(cells[j])) continue;
            steps[j] = steps[i] + 1;
            queue.push(j);
        }
    }
    return steps;
}

/** Area of the part of a circle (radius r) that lies more than h from its centre on one side. */
function capArea(h, r) {
    if (h >= r) return 0;
    if (h <= -r) return Math.PI * r * r;
    return r * r * Math.acos(h / r) - h * Math.sqrt(r * r - h * h);
}

/**
 * How much a bend curves around the point `away` cells out from the road edge point (qx, qy).
 * Counts road cells inside a circle there and divides by what a straight road of the same width
 * would put inside it: about 1 on a straight, more on the inside of a bend (the road wraps
 * around the apex), less on the outside, where the road curves away. With `toFinish` and `s` (steps to the finish
 * at that edge), road from another part of the track that passes close by is not counted.
 */
export function bendRatio(track, qx, qy, nx, ny, away = 3, toFinish = null, s = 0) {
    const cell = (x, y) => track.cells[Math.floor(y) * track.width + Math.floor(x)];
    const inside = (x, y) => x >= 0 && y >= 0 && x < track.width && y < track.height;

    // Road width: step across the road from the edge until it ends. Starting a quarter cell in
    // copes with an edge point that is a little off the exact cell border.
    let roadWidth = 0;
    let gap = 0;
    for (let d = 0.25; d < 30; d += 0.5) {
        const x = qx - nx * d, y = qy - ny * d;
        if (inside(x, y) && isRoad(cell(x, y))) {
            roadWidth = d + 0.25;
            gap = 0;
        } else if (roadWidth > 0 || ++gap > 2) break;
    }

    const cx = qx + nx * away, cy = qy + ny * away;
    let road = 0;
    for (let y = Math.floor(cy - PROBE); y <= cy + PROBE; y++) {
        for (let x = Math.floor(cx - PROBE); x <= cx + PROBE; x++) {
            if (!inside(x, y) || (x + 0.5 - cx) ** 2 + (y + 0.5 - cy) ** 2 > PROBE * PROBE) continue;
            const i = y * track.width + x;
            if (isRoad(track.cells[i]) && (!toFinish || Math.abs(toFinish[i] - s) < 2 * PROBE + 10)) road++;
        }
    }
    const straight = capArea(away, PROBE) - capArea(away + roadWidth, PROBE);
    return straight < 4 ? 1 : road / straight;
}

/**
 * Scenery for one circuit, in grid coordinates.
 * Props are placed in order of importance; each takes its footprint on the grass, so later props
 * never overlap earlier ones or the road.
 */
export function planScenery(track) {
    const { width, height, cells } = track;
    const { dist, source } = distanceField(track);
    const toFinish = finishDistances(track);
    const used = new Uint8Array(width * height);
    const grassAt = (x, y) => {
        const cx = Math.floor(x), cy = Math.floor(y);
        return cx >= 0 && cy >= 0 && cx < width && cy < height && cells[cy * width + cx] === '.';
    };

    /** Footprint cells of a prop, or null when any of them is road, water or taken. */
    function footprint(x, y, nx, ny, [along, across]) {
        const tx = -ny, ty = nx;
        const taken = [];
        // Sampled a quarter cell inside the edge, so two sections that touch end to end do not share a cell.
        for (let u = -along / 2 + 0.25; u <= along / 2 - 0.25 + 1e-6; u += 0.5) {
            for (let v = -across / 2 + 0.25; v <= Math.max(across / 2 - 0.25, -across / 2 + 0.25) + 1e-6; v += 0.5) {
                const px = x + tx * u + nx * v, py = y + ty * u + ny * v;
                if (!grassAt(px, py) || used[Math.floor(py) * width + Math.floor(px)]) return null;
                taken.push(Math.floor(py) * width + Math.floor(px));
            }
        }
        return taken;
    }
    function claim(x, y, nx, ny, size, margin = 0) {
        const cellsTaken = footprint(x, y, nx, ny, [size[0] + margin, size[1] + margin]);
        if (!cellsTaken) return false;
        cellsTaken.forEach((i) => { used[i] = 1; });
        return true;
    }

    // ---------- start: gantry across the line, one grandstand beside it ----------
    const sx = track.start_x + 0.5, sy = track.start_y + 0.5, a = track.start_angle;
    const fx = Math.cos(a), fy = Math.sin(a); // along the road
    const ax = -fy, ay = fx;                   // across the road
    const roadAt = (x, y) => {
        const cx = Math.floor(x), cy = Math.floor(y);
        return cx >= 0 && cy >= 0 && cx < width && cy < height && isRoad(cells[cy * width + cx]);
    };
    let left = 0, right = 0;
    while (left < 15 && roadAt(sx - ax * (left + 1), sy - ay * (left + 1))) left++;
    while (right < 15 && roadAt(sx + ax * (right + 1), sy + ay * (right + 1))) right++;
    const gantry = { x: sx + ax * (right - left) / 2, y: sy + ay * (right - left) / 2, angle: a, span: left + right + 1 };
    // Keep the gantry posts clear of other props.
    for (const side of [-(left + 2), right + 2]) {
        const px = sx + ax * side, py = sy + ay * side;
        for (let dy = -2; dy <= 2; dy++) {
            for (let dx = -2; dx <= 2; dx++) {
                const cx = Math.floor(px) + dx, cy = Math.floor(py) + dy;
                if (cx >= 0 && cy >= 0 && cx < width && cy < height) used[cy * width + cx] = 1;
            }
        }
    }

    // ---------- pit wall along the start straight, on the side with more room ----------
    // Sections end to end from just past the gantry, down the straight the cars start on.
    function pitRow(side) {
        const offset = (side > 0 ? right : left) + 2 + SIZES.pitWall[1] / 2;
        const row = [];
        for (let k = 0; k < 8; k++) {
            const along = 4 + (k + 0.5) * SIZES.pitWall[0];
            const x = sx + fx * along + ax * side * offset, y = sy + fy * along + ay * side * offset;
            const cellsTaken = footprint(x, y, ax * side, ay * side, SIZES.pitWall);
            if (!cellsTaken) break;
            row.push({ x, y, nx: ax * side, ny: ay * side, cellsTaken });
        }
        return row;
    }
    const rows = [pitRow(1), pitRow(-1)].sort((p, q) => q.length - p.length);
    const pitWall = rows[0].length >= 3 ? rows[0] : [];
    for (const section of pitWall) {
        section.cellsTaken.forEach((i) => { used[i] = 1; });
        delete section.cellsTaken;
    }

    const stands = [];
    const standAt = (x, y, nx, ny) => {
        if (claim(x, y, nx, ny, SIZES.stand, 1)) {
            stands.push({ x, y, nx, ny });
            return true;
        }
        return false;
    };
    startStand: for (const along of [8, -8, 16, -16, 26, -26]) {
        for (const side of [1, -1]) {
            const offset = (side > 0 ? right : left) + 3 + SIZES.stand[1] / 2;
            if (standAt(sx + fx * along + ax * side * offset, sy + fy * along + ay * side * offset, ax * side, ay * side)) break startStand;
        }
    }

    // ---------- candidate spots at a given distance from the road ----------
    /** Grass cells `from`–`to` cells out from the road, with the direction away from it, the bend
     *  ratio there, and where along the track they are, sorted so each road side reads in order. */
    function ring(from, to) {
        const spots = [];
        for (let i = 0; i < cells.length; i++) {
            if (cells[i] !== '.' || dist[i] < from || dist[i] >= to || source[i] < 0) continue;
            const x = i % width, y = (i - x) / width;
            const r = source[i], rx = r % width, ry = (r - rx) / width;
            const len = Math.hypot(x - rx, y - ry);
            const nx = (x - rx) / len, ny = (y - ry) / len;
            const qx = rx + 0.5 + nx * 0.5, qy = ry + 0.5 + ny * 0.5; // the road edge
            const s = toFinish[r];
            if (s < 0) continue;
            spots.push({ x: x + 0.5, y: y + 0.5, nx, ny, s, side: roadSide(r, nx, ny), bend: bendRatio(track, qx, qy, nx, ny, 3, toFinish, s) });
        }
        return spots.sort((p, q) => p.side - q.side || q.s - p.s);
    }

    /** +1 or -1: which side of the direction of travel the normal points to. */
    function roadSide(r, nx, ny) {
        const x = r % width, y = (r - x) / width;
        const at = (dx, dy) => {
            const cx = x + dx, cy = y + dy;
            const value = cx >= 0 && cy >= 0 && cx < width && cy < height ? toFinish[cy * width + cx] : -1;
            return value < 0 ? toFinish[r] : value;
        };
        // Cars drive towards fewer steps to the finish.
        const dx = at(-1, 0) - at(1, 0), dy = at(0, -1) - at(0, 1);
        return dx * ny - dy * nx >= 0 ? 1 : -1;
    }

    /**
     * Walks the spots in track order and places a prop every `spacing` cells. Runs shorter than
     * `minRun` props are dropped, so a lone fence panel never stands in a field.
     */
    function row(spots, size, spacing, minRun) {
        const runs = [];
        let run = [];
        let last = null;
        for (const spot of spots) {
            const gap = last ? Math.hypot(spot.x - last.x, spot.y - last.y) : Infinity;
            if (gap < spacing * 0.95) continue;
            if (!last || gap > spacing * 1.8 || spot.side !== last.side) {
                runs.push(run);
                run = [];
            }
            const cellsTaken = footprint(spot.x, spot.y, spot.nx, spot.ny, size);
            if (!cellsTaken) continue;
            run.push({ spot, cellsTaken });
            last = spot;
        }
        runs.push(run);
        // Sections of this row may share a border cell with each other (2), never with other props (1).
        const placed = [];
        for (const r of runs) {
            if (r.length < minRun) continue;
            for (const { spot, cellsTaken } of r) {
                if (cellsTaken.some((i) => used[i] === 1)) continue;
                // A run that comes back past an earlier one (a hairpin) must not stack props.
                if (placed.some((p) => Math.hypot(p.x - spot.x, p.y - spot.y) < spacing * 0.95)) continue;
                cellsTaken.forEach((i) => { used[i] = 2; });
                placed.push({ x: spot.x, y: spot.y, nx: spot.nx, ny: spot.ny });
            }
        }
        used.forEach((value, i) => { if (value === 2) used[i] = 1; });
        return placed;
    }

    // ---------- grandstands on the outside of the two sharpest bends ----------
    const standRing = ring(5, 6.5).filter((p) => p.bend < 0.7).sort((p, q) => p.bend - q.bend);
    for (const spot of standRing) {
        if (stands.length >= 3) break;
        const x = spot.x + spot.nx * SIZES.stand[1] / 2, y = spot.y + spot.ny * SIZES.stand[1] / 2;
        if (stands.some((s) => Math.hypot(s.x - x, s.y - y) < 30)) continue;
        standAt(x, y, spot.nx, spot.ny);
    }

    // ---------- barriers on the outside of bends, fences along straights ----------
    const barrierRing = ring(3.5, 4.5);
    const tyres = row(barrierRing.filter((p) => p.bend <= 0.82), SIZES.tyres, SIZES.tyres[0], 2);
    const foam = row(barrierRing.filter((p) => p.bend > 0.82 && p.bend <= 0.88), SIZES.foam, SIZES.foam[0], 2);
    const fences = row(ring(7, 8).filter((p) => p.bend > 0.9 && p.bend < 1.15), SIZES.fence, SIZES.fence[0], 4);

    // ---------- kerbs on the road edge on the inside of bends (the apex) ----------
    const kerbs = [];
    const kerbSpots = [];
    for (let i = 0; i < cells.length; i++) {
        if (!isRoad(cells[i]) || cells[i] === 'b' || toFinish[i] < 0) continue;
        const x = i % width, y = (i - x) / width;
        // Only cells on the edge: a grass cell right next to it.
        if (![[1, 0], [-1, 0], [0, 1], [0, -1]].some(([dx, dy]) => grassAt(x + dx + 0.5, y + dy + 0.5))) continue;
        // Direction to the grass, averaged over a circle of radius 3, so the stair steps of the grid
        // do not tilt the kerb by 45°.
        let nx = 0, ny = 0;
        for (let dy = -3; dy <= 3; dy++) {
            for (let dx = -3; dx <= 3; dx++) {
                if (dx * dx + dy * dy > 9) continue;
                const sign = grassAt(x + dx + 0.5, y + dy + 0.5) ? 1 : -1;
                nx += sign * dx;
                ny += sign * dy;
            }
        }
        const len = Math.hypot(nx, ny);
        if (len < 1) continue;
        nx /= len;
        ny /= len;
        const qx = x + 0.5 + nx * 0.5, qy = y + 0.5 + ny * 0.5;
        // Not at the two ends of the road: they curve like an apex, but nobody turns there.
        if (Math.hypot(x - sx, y - sy) < 8 || toFinish[i] < 8) continue;
        const bend = bendRatio(track, qx, qy, nx, ny, 3, toFinish, toFinish[i]);
        if (bend < 1.35) continue;
        kerbSpots.push({ x: qx + nx * 0.2, y: qy + ny * 0.2, nx, ny, s: toFinish[i], side: roadSide(i, nx, ny) });
    }
    kerbSpots.sort((p, q) => p.side - q.side || q.s - p.s);
    let lastKerb = null;
    for (const spot of kerbSpots) {
        if (lastKerb && Math.hypot(spot.x - lastKerb.x, spot.y - lastKerb.y) < SIZES.kerb[0] * 0.95) continue;
        if (kerbs.some((k) => Math.hypot(spot.x - k.x, spot.y - k.y) < SIZES.kerb[0] * 0.9)) continue;
        kerbs.push({ x: spot.x, y: spot.y, nx: spot.nx, ny: spot.ny });
        lastKerb = spot;
    }

    const posts = [], cones = [], flags = [];
    function place(items, size, spot, along, out) {
        const { nx, ny } = spot;
        const x = spot.x + nx * out - ny * along;
        const y = spot.y + ny * out + nx * along;
        if (claim(x, y, nx, ny, size, 0.5)) items.push({ x, y, nx, ny });
    }

    // Mark the pit exit and the apexes in short groups, leaving gaps between corners.
    for (const side of [-1, 1]) {
        const start = { x: sx, y: sy, nx: ax * side, ny: ay * side };
        for (let d = 5; d <= 21; d += 2) {
            place(cones, SIZES.cone, start, -side * d, (side > 0 ? right : left) + 1.8);
        }
    }
    for (const kerb of kerbs) {
        if (cones.length > 237) break;
        if (cones.some((p) => Math.hypot(p.x - kerb.x, p.y - kerb.y) < 9)) continue;
        for (const d of [-1.6, 0, 1.6]) place(cones, SIZES.cone, kerb, d, 1.55);
    }

    // Marshal stations sit behind the tyre walls. Flags frame spectator areas.
    for (const wall of tyres) {
        if (posts.length >= 24) break;
        if (posts.some((p) => Math.hypot(p.x - wall.x, p.y - wall.y) < 36)) continue;
        place(posts, SIZES.post, wall, 0, 2.6);
    }
    for (const stand of stands) {
        for (const side of [-1, 1]) {
            for (const d of [7, 10, 13]) place(flags, SIZES.flag, stand, side * d, -2);
        }
    }
    for (const fence of fences) {
        if (flags.length > 69) break;
        if (flags.some((p) => Math.hypot(p.x - fence.x, p.y - fence.y) < 50)) continue;
        for (const d of [-3, 0, 3]) place(flags, SIZES.flag, fence, d, -2);
    }

    // ---------- paddock, advertising and crowds out on the grass ----------
    // Team trucks park in the paddock behind the pit wall, before the boards take that band.
    const trucks = [];
    for (const section of pitWall) {
        for (const out of [5, 7, 9]) {
            const before = trucks.length;
            place(trucks, SIZES.truck, section, 0, out);
            if (trucks.length > before) break;
        }
    }

    // Sponsor boards line the straights, just behind the fences.
    const boards = row(ring(5, 5.8), SIZES.board, SIZES.board[0], 3);
    // Crowds stand on the outside of the gentle bends, where they have a view.
    // At most 600 groups (about 5000 people), taken evenly around the lap, so a long circuit
    // stays light on a phone and every part of it still has spectators.
    const banks = row(ring(9, 10.5).filter((p) => p.bend < 1.15), SIZES.crowd, SIZES.crowd[0], 3);
    const crowd = banks.filter((_, i) => Math.floor((i * 600) / banks.length) !== Math.floor(((i - 1) * 600) / banks.length));

    // Hospitality tents dot the infield, spaced out so they never crowd each other.
    const tents = [];
    for (const spot of ring(11, 12).filter((p) => p.bend < 1.15)) {
        if (tents.length >= 24) break;
        if (tents.some((t) => Math.hypot(t.x - spot.x, t.y - spot.y) < 14)) continue;
        place(tents, SIZES.tent, spot, 0, 0);
    }

    // ---------- TV camera towers on the tight bends, the opposite side of the crowds ----------
    // Bend ratio >= 1.15 means the road wraps around the spot, so this is where the crowds
    // (which take the gentle outsides) do not stand.
    const camTowers = [];
    for (const spot of ring(7, 9).filter((p) => p.bend >= 1.15)) {
        if (camTowers.length >= 40) break;
        if (camTowers.some((t) => Math.hypot(t.x - spot.x, t.y - spot.y) < 30)) continue;
        if (claim(spot.x, spot.y, spot.nx, spot.ny, SIZES.camTower)) camTowers.push({ x: spot.x, y: spot.y, nx: spot.nx, ny: spot.ny });
    }

    // ---------- fan campsites out in the open grass ----------
    // A cluster is 3 to 6 small tents in two staggered rows plus one camper van parked
    // in front; clusters are 25 cells apart, at most 30.
    const camps = [];
    for (const spot of ring(14, 22)) {
        if (camps.length >= 30) break;
        if (camps.some((c) => Math.hypot(c.x - spot.x, c.y - spot.y) < 25)) continue;
        const cluster = { x: spot.x, y: spot.y, nx: spot.nx, ny: spot.ny, tents: [], van: null };
        // The count varies with the spot, so every load is identical but never alike.
        const count = 3 + (Math.floor(Math.abs(spot.x * 4 + spot.y * 9)) % 4);
        // The cluster only stands when all of it fits; otherwise its claims are undone.
        const restore = used.slice();
        let ok = true;
        for (let i = 0; i < count; i++) {
            const before = cluster.tents.length;
            place(cluster.tents, SIZES.campTent, spot, (i % 3 - 1) * 4 + (i > 2 ? 2 : 0), Math.floor(i / 3) * 3);
            if (cluster.tents.length === before) ok = false;
        }
        const vans = [];
        place(vans, SIZES.camper, spot, 0, -4);
        if (ok && vans.length === 1) {
            cluster.van = vans[0];
            camps.push(cluster);
        } else {
            used.set(restore);
        }
    }

    // ---------- floodlight masts behind the fences, every ~12 cells along the pit straight ----------
    const masts = [];
    for (const side of [1, -1]) {
        const base = (side > 0 ? right : left);
        for (let d = 12; masts.length < 16 && d <= 156; d += 12) {
            const i = Math.floor(sy + fy * d) * width + Math.floor(sx + fx * d);
            if (!isRoad(cells[i])) break;
            for (const out of [base + 8, base + 11, base + 14, base + 17]) {
                const before = masts.length;
                place(masts, SIZES.mast, { x: sx, y: sy, nx: ax * side, ny: ay * side }, -side * d, out);
                if (masts.length > before) break;
            }
        }
    }

    return { gantry, stands, pitWall, tyres, foam, fences, kerbs, posts, cones, flags, boards, crowd, tents, trucks, camTowers, camps, masts };
}
