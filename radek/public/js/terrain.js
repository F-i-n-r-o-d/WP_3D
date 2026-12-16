// The landscape around a track in the 3D view: road elevation, hills, mountains and where trees
// grow. Plain functions on the track grid, no three.js, so a Node test can check them.
//
// Heights are only visual. The simulation stays flat (docs/plan.md), so a hill never changes how a
// car drives; it only lifts the car and the scenery to the ground's height.
//
// Coordinates are cells (1 cell = 2 m in 3D), heights are meters. The height field covers the
// track grid plus MARGIN cells on every side, one value per cell corner.

const isRoad = (c) => c !== undefined && c !== '.' && c !== 'w';
export const MARGIN = 140;
const BANK_DROP = 0.15;  // m: the ground at the water's edge lies this far under the road's level
const WATER_DROP = 0.5;  // m: the water surface lies this far under the road's level, so the bank shows

/**
 * Each landscape: how much the road climbs, how high the hills beside it and the mountains far
 * away rise, and the colours of the ground. Colours are 0xRRGGBB, the same in every view.
 */
export const THEMES = {
    alpine: {
        road: 6, hill: 16, hillFrom: 4, hillTo: 26, mountain: 150, snowLine: 95, treeLine: 90,
        sky: 0x8fb4d1, horizon: 0xcfdde6, sun: 0xfff1d8, sunPower: 2.6,
        ground: [0x4e7a35, 0x5f8c3e, 0x456d30], rock: 0x7a7b74, snow: 0xf3f6f8,
        trees: { kind: 'pine', density: 0.55 }, rocks: 0.04,
    },
    canyon: {
        road: 5, hill: 34, hillFrom: 9, hillTo: 18, mountain: 90, snowLine: Infinity, treeLine: Infinity,
        sky: 0x7fb2dd, horizon: 0xf0d9b5, sun: 0xffe2b0, sunPower: 3.2,
        ground: [0xd2a46c, 0xc9955d, 0xdcb27a], rock: 0xa8573a, snow: 0xffffff,
        trees: { kind: 'cactus', density: 0.1 }, rocks: 0.12, bands: true,
    },
    snow: {
        road: 9, hill: 24, hillFrom: 4, hillTo: 22, mountain: 130, snowLine: -Infinity, treeLine: 70,
        sky: 0x9fb8cc, horizon: 0xe4ebf0, sun: 0xf4f7ff, sunPower: 2.2,
        ground: [0xeef3f6, 0xe3eaef, 0xf7fafb], rock: 0x6f767d, snow: 0xf7fafb,
        trees: { kind: 'snowpine', density: 0.6 }, rocks: 0.03,
    },
    tuscany: {
        road: 3, hill: 12, hillFrom: 6, hillTo: 40, mountain: 60, snowLine: Infinity, treeLine: Infinity,
        sky: 0x86b6df, horizon: 0xf2e6c8, sun: 0xffe9c2, sunPower: 3.0,
        ground: [0xc2ad5c, 0x8f9c4a, 0xb59a4e, 0x7f8f3f], rock: 0x9c8f78, snow: 0xffffff,
        trees: { kind: 'cypress', density: 0.3 }, rocks: 0, fields: true,
    },
};

/**
 * Turns a field of zeros and Infinity into the distance to the nearest zero, in cells
 * (chamfer 1 / √2, two passes like in scenery-plan.js).
 */
function spread(dist, W, H) {
    const D = Math.SQRT2;
    for (let y = 0; y < H; y++) {
        for (let x = 0; x < W; x++) {
            const i = y * W + x;
            if (x > 0) dist[i] = Math.min(dist[i], dist[i - 1] + 1);
            if (y > 0) dist[i] = Math.min(dist[i], dist[i - W] + 1);
            if (x > 0 && y > 0) dist[i] = Math.min(dist[i], dist[i - W - 1] + D);
            if (x < W - 1 && y > 0) dist[i] = Math.min(dist[i], dist[i - W + 1] + D);
        }
    }
    for (let y = H - 1; y >= 0; y--) {
        for (let x = W - 1; x >= 0; x--) {
            const i = y * W + x;
            if (x < W - 1) dist[i] = Math.min(dist[i], dist[i + 1] + 1);
            if (y < H - 1) dist[i] = Math.min(dist[i], dist[i + W] + 1);
            if (x < W - 1 && y < H - 1) dist[i] = Math.min(dist[i], dist[i + W + 1] + D);
            if (x > 0 && y < H - 1) dist[i] = Math.min(dist[i], dist[i + W - 1] + D);
        }
    }
}

/** A number from a string, so every track gets its own but always the same landscape. */
function hashOf(text) {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

/** Pseudo-random value in [0, 1) for a lattice point. */
function lattice(seed, x, y) {
    let h = Math.imul(x, 374761393) + Math.imul(y, 668265263) + Math.imul(seed, 2246822519);
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

/** Smooth noise in [-1, 1]: random values on a grid, blended with a smooth curve between them. */
export function noise(seed, x, y) {
    const x0 = Math.floor(x), y0 = Math.floor(y);
    const fx = x - x0, fy = y - y0;
    const sx = fx * fx * (3 - 2 * fx), sy = fy * fy * (3 - 2 * fy);
    const a = lattice(seed, x0, y0), b = lattice(seed, x0 + 1, y0);
    const c = lattice(seed, x0, y0 + 1), d = lattice(seed, x0 + 1, y0 + 1);
    return 2 * (a + (b - a) * sx + (c - a) * sy + (a - b - c + d) * sx * sy) - 1;
}

const smoothstep = (from, to, x) => {
    const t = Math.max(0, Math.min(1, (x - from) / (to - from)));
    return t * t * (3 - 2 * t);
};

/**
 * Builds the height field. Returns { cols, rows, heights, distance, at(x, y), slope(x, y),
 * trees, theme } where heights[j * cols + i] is the height of the cell corner
 * (i - MARGIN, j - MARGIN) in track cells.
 */
export function buildTerrain(track, themeName = 'alpine') {
    const theme = THEMES[themeName] ?? THEMES.alpine;
    const seed = hashOf(track.cells);
    const cols = track.width + 2 * MARGIN + 1, rows = track.height + 2 * MARGIN + 1;

    // Distance from every cell of the big grid to the nearest road or water cell, in cells.
    // Water counts, so rivers and lakes lie in flat ground and the hills start beside them.
    const W = cols - 1, H = rows - 1;
    const dist = new Float32Array(W * H).fill(Infinity);
    const water = new Uint8Array(W * H);
    for (let y = 0; y < track.height; y++) {
        for (let x = 0; x < track.width; x++) {
            const c = track.cells[y * track.width + x];
            const i = (y + MARGIN) * W + x + MARGIN;
            if (isRoad(c) || c === 'w') dist[i] = 0;
            if (c === 'w') water[i] = 1;
        }
    }
    spread(dist, W, H);

    // How far each water cell is from the bank, so the bed can slope down from the shore.
    const shore = new Float32Array(W * H);
    for (let i = 0; i < shore.length; i++) shore[i] = water[i] ? Infinity : 0;
    spread(shore, W, H);

    /** The road's own height: long, gentle waves, so it climbs and dips like a real circuit. */
    const roadLevel = (x, y) => theme.road * (0.65 * noise(seed, x / 70, y / 70) + 0.35 * noise(seed + 1, x / 33, y / 33));

    // Corner heights. A corner takes the smallest distance of the four cells around it, so the
    // ground stays level right up to the road edge.
    const heights = new Float32Array(cols * rows);
    const distance = new Float32Array(cols * rows);
    for (let j = 0; j < rows; j++) {
        for (let i = 0; i < cols; i++) {
            let d = Infinity, wet = false, road = false, deep = Infinity;
            for (const [di, dj] of [[0, 0], [-1, 0], [0, -1], [-1, -1]]) {
                const ci = i + di, cj = j + dj;
                if (ci < 0 || cj < 0 || ci >= W || cj >= H) continue;
                d = Math.min(d, dist[cj * W + ci]);
                wet ||= water[cj * W + ci] === 1;
                deep = Math.min(deep, shore[cj * W + ci]);
                road ||= dist[cj * W + ci] === 0 && water[cj * W + ci] === 0;
            }
            const x = i - MARGIN, y = j - MARGIN;
            // Hills beside the road: some sides rise, some fall away, so the track runs along a hillside.
            const side = 0.75 * noise(seed + 2, x / 40, y / 40) + 0.25;
            const hill = theme.hill * smoothstep(theme.hillFrom, theme.hillTo, d) * side;
            // Mountains in the distance, with sharper ridges.
            const ridge = 1 - Math.abs(noise(seed + 3, x / 45, y / 45));
            const mountain = theme.mountain * smoothstep(75, 165, d) * (0.35 + 0.65 * ridge * ridge);
            const bumps = 1.2 * noise(seed + 4, x / 7, y / 7) * smoothstep(2, 7, d);
            let h = roadLevel(x, y) + hill + mountain + bumps;
            // The bed of a river or lake: just under the bank at the shore, deeper towards the middle.
            if (wet && !road) h = roadLevel(x, y) - BANK_DROP - 0.55 * Math.min(deep, 3);
            heights[j * cols + i] = h;
            distance[j * cols + i] = d;
        }
    }

    /** Height of the ground at any point (in track cells), the same as the drawn mesh. */
    function at(x, y) {
        const fx = Math.max(0, Math.min(cols - 1.001, x + MARGIN));
        const fy = Math.max(0, Math.min(rows - 1.001, y + MARGIN));
        const i = Math.floor(fx), j = Math.floor(fy);
        const tx = fx - i, ty = fy - j;
        const h = (a, b) => heights[(j + b) * cols + i + a];
        return (h(0, 0) * (1 - tx) + h(1, 0) * tx) * (1 - ty) + (h(0, 1) * (1 - tx) + h(1, 1) * tx) * ty;
    }

    /** Steepness at a corner: height change per meter (1 cell = 2 m). */
    function slope(i, j) {
        const h = (a, b) => heights[Math.max(0, Math.min(rows - 1, b)) * cols + Math.max(0, Math.min(cols - 1, a))];
        return Math.hypot(h(i + 1, j) - h(i - 1, j), h(i, j + 1) - h(i, j - 1)) / 4;
    }

    // Trees grow away from the road and the trackside props, in clumps (where a slow noise is
    // positive), thinning out towards the mountains. One try every 3 cells, jittered.
    const trees = [];
    const rocks = [];
    for (let j = 2; j < rows - 2; j += 3) {
        for (let i = 2; i < cols - 2; i += 3) {
            const x = i - MARGIN + (lattice(seed + 5, i, j) - 0.5) * 2.6;
            const y = j - MARGIN + (lattice(seed + 6, i, j) - 0.5) * 2.6;
            const d = distance[Math.round(y + MARGIN) * cols + Math.round(x + MARGIN)];
            if (d < 14 || slope(Math.round(x + MARGIN), Math.round(y + MARGIN)) > 0.9) continue;
            const clump = noise(seed + 7, x / 16, y / 16);
            const chance = theme.trees.density * (clump > 0 ? 1 : 0.15) * (1 - smoothstep(60, 130, d));
            const roll = lattice(seed + 8, i, j);
            const height = at(x, y);
            if (roll < chance && height < theme.treeLine) trees.push({ x, y, h: height, size: 0.75 + lattice(seed + 9, i, j) * 0.6, turn: roll * 40 });
            else if (roll > 1 - theme.rocks) rocks.push({ x, y, h: height, size: 0.6 + lattice(seed + 10, i, j) * 1.8, turn: roll * 40 });
        }
    }

    /** Height of the water surface at a point (in track cells): it follows the road's level, below the bridge. */
    const waterAt = (x, y) => roadLevel(x, y) - WATER_DROP;

    return { cols, rows, heights, distance, at, waterAt, slope, trees, rocks, theme, seed };
}

/** Ground colour of a corner, as [r, g, b] from 0 to 1. */
export function groundColor(terrain, i, j) {
    const { theme, heights, cols, seed } = terrain;
    const h = heights[j * cols + i];
    const x = i - MARGIN, y = j - MARGIN;
    const hex = (value) => [(value >> 16 & 255) / 255, (value >> 8 & 255) / 255, (value & 255) / 255];
    const mix = (a, b, t) => a.map((v, k) => v + (b[k] - v) * t);

    let base;
    if (theme.fields) {
        // Patchwork of fields, each one its own crop colour, with a darker edge.
        const fx = Math.floor((x + 1000) / 14 + noise(seed + 11, x / 30, y / 30) * 0.6);
        const fy = Math.floor((y + 1000) / 11 + noise(seed + 12, x / 30, y / 30) * 0.6);
        base = hex(theme.ground[Math.floor(lattice(seed + 13, fx, fy) * theme.ground.length)]);
    } else {
        const n = (noise(seed + 14, x / 9, y / 9) + 1) / 2;
        base = mix(hex(theme.ground[0]), hex(theme.ground[1]), n);
        base = mix(base, hex(theme.ground[2]), Math.max(0, noise(seed + 15, x / 25, y / 25)));
    }
    if (!theme.bands && theme.snowLine > 0 && (i + j) % 10 < 5) {
        const verge = 1 - smoothstep(8, 15, terrain.distance[j * cols + i]);
        base = base.map((value) => value * (1 - 0.13 * verge));
    }
    if (theme.bands) {
        // Layers of red sandstone in the canyon walls.
        const band = (Math.sin(h * 0.9 + noise(seed + 16, x / 20, y / 20) * 2) + 1) / 2;
        base = mix(base, hex(theme.rock), band * smoothstep(4, 14, h));
    }
    const steep = smoothstep(0.35, 0.8, terrain.slope(i, j));
    base = mix(base, hex(theme.rock), steep);
    // Snow above the snow line. ±Infinity means everywhere or nowhere (smoothstep would give NaN).
    const above = Number.isFinite(theme.snowLine) ? smoothstep(theme.snowLine, theme.snowLine + 20, h) : Number(theme.snowLine < 0);
    const snow = above * (1 - steep * 0.85);
    return mix(base, hex(theme.snow), snow);
}
