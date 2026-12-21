// Draws a track on a canvas. Used by the run page, the track previews and the editor.
// Cells: . grass, # road, m mud, i ice, w water, b bridge, F finish (docs/plan.md).
//
// The physics works with square cells, but drawn as squares the road looks like stairs.
// So every surface is drawn in three steps:
//   1. a mask: its cells as white squares,
//   2. blur the mask and cut it at 50 % again: corners get round, edges stay where they were,
//   3. fill the mask with the surface's colour or texture.

export const CELL = 6; // CSS pixels per track cell at full size

// Colours are listed in DESIGN.md ("Track").
const COLORS = {
    grass: '#262E28',
    grassStripe: '#29312B',
    asphalt: '#41454A',
    cone: '#FF570C',
    kerbRed: '#E10600',
    kerbWhite: '#ECEDEE',
    mud: '#6B5434',
    ice: '#B7D3E0',
    water: '#3A8AB2',
    waterShallow: '#62AFCF',
    waterDeep: '#276C95',
    waterBank: 'rgba(12, 24, 30, 0.2)', // wet ground at the water's edge; see-through, so it works on any landscape
    bridge: '#6E6253',
    start: '#ECEDEE',
};

/** One flat colour per cell type, for quick drawing while the editor brush moves. */
export const FLAT_COLORS = {
    '.': COLORS.grass, '#': COLORS.asphalt, s: COLORS.asphalt, m: COLORS.mud, i: COLORS.ice,
    w: COLORS.water, b: COLORS.bridge, F: '#ECEDEE',
};

const isDrivable = (cell) => cell !== '.' && cell !== 'w';

/** The part of the grid with something on it, plus a margin, so a small track is not tiny. */
export function trackBox(track, margin = 4) {
    let x0 = track.width, y0 = track.height, x1 = 0, y1 = 0;
    for (let y = 0; y < track.height; y++) {
        for (let x = 0; x < track.width; x++) {
            if (track.cells[y * track.width + x] !== '.') {
                x0 = Math.min(x0, x); y0 = Math.min(y0, y);
                x1 = Math.max(x1, x); y1 = Math.max(y1, y);
            }
        }
    }
    if (x0 > x1) return { x: 0, y: 0, width: track.width, height: track.height }; // empty track
    x0 = Math.max(0, x0 - margin); y0 = Math.max(0, y0 - margin);
    x1 = Math.min(track.width - 1, x1 + margin); y1 = Math.min(track.height - 1, y1 + margin);
    return { x: x0, y: y0, width: x1 - x0 + 1, height: y1 - y0 + 1 };
}

export const pixelRatio = () => Math.min(2, window.devicePixelRatio || 1);

/**
 * Returns a new canvas with the track drawn on it.
 * `scale` is device pixels per CSS pixel; one cell is CELL * scale device pixels.
 * With `grass: false` the grass stays transparent and the page's CSS draws it (previews).
 * With `trackside: false` the painted tyre stacks and barriers are left out (3D places models there).
 */
export function drawTrack(track, box, scale, { grass = true, trackside = true, crisp = false } = {}) {
    const px = CELL * scale; // device pixels per cell
    const width = Math.round(box.width * px);
    const height = Math.round(box.height * px);
    const blank = () => {
        const c = document.createElement('canvas');
        c.width = width;
        c.height = height;
        return c;
    };

    // Step 1: cells that pass `test` as white squares.
    const maskOf = (test) => {
        const mask = blank();
        const g = mask.getContext('2d');
        g.fillStyle = '#fff';
        for (let y = Math.max(0, box.y); y < Math.min(track.height, box.y + box.height); y++) {
            for (let x = Math.max(0, box.x); x < Math.min(track.width, box.x + box.width); x++) {
                if (test(track.cells[y * track.width + x])) {
                    // +1 px overlap so neighbouring squares leave no hairline gap
                    g.fillRect((x - box.x) * px, (y - box.y) * px, px + 1, px + 1);
                }
            }
        }
        return mask;
    };

    // Step 2: blur, then keep what is above `cut` (0.5 = the original edge, lower = wider).
    // A wider blur (in cells) rounds the shape more and lets a high cut keep only its middle.
    const smooth = (mask, cut = 0.5, blur = 0.8) => {
        const out = blank();
        const g = out.getContext('2d');
        g.filter = `blur(${px * blur}px)`;
        g.drawImage(mask, 0, 0);
        g.filter = 'none';
        const image = g.getImageData(0, 0, width, height);
        const a = image.data;
        const level = cut * 255;
        for (let i = 3; i < a.length; i += 4) {
            // a short ramp instead of a hard cut, so the edge is anti-aliased
            a[i] = Math.max(0, Math.min(255, (a[i] - level) * (crisp ? 64 : 8) + 128));
        }
        g.putImageData(image, 0, 0);
        return out;
    };

    // Step 3: fill a mask with a colour or a pattern and put it on the track.
    const result = blank();
    const ctx = result.getContext('2d');
    const paint = (mask, fill) => {
        const layer = blank();
        const g = layer.getContext('2d');
        g.drawImage(mask, 0, 0);
        g.globalCompositeOperation = 'source-in';
        g.fillStyle = fill;
        g.fillRect(0, 0, width, height);
        ctx.drawImage(layer, 0, 0);
    };

    // Grass with mowing stripes.
    if (grass) drawGrass(ctx, width, height, px);
    if (trackside) drawTrackside(ctx, track, box, px);

    const drivable = maskOf(isDrivable);
    const has = (cell) => track.cells.includes(cell);

    if (has('w')) {
        const water = maskOf((c) => c === 'w');
        // Like on a map: a wet bank, light shallows along it and a darker channel down the middle.
        paint(smooth(water, 0.28), COLORS.waterBank);
        paint(smooth(water, 0.45), COLORS.waterShallow);
        paint(smooth(water, 0.62, 1.2), COLORS.water);
        paint(smooth(water, 0.8, 2.4), COLORS.waterDeep);
    }

    // Kerb: the road shape made a bit wider, under the road, so only a rim shows.
    paint(smooth(drivable, 0.2), kerbPattern(ctx, px));
    // A continuous white line separates the racing surface from the striped kerb.
    if (px >= 5) paint(smooth(drivable, 0.43), COLORS.kerbWhite);
    paint(smooth(drivable), trackside ? asphaltPattern(ctx, scale) : COLORS.asphalt);

    if (has('m')) paint(smooth(maskOf((c) => c === 'm')), speckle(ctx, COLORS.mud, 'rgba(0,0,0,0.25)', 3 * scale, 0.35));
    if (has('i')) paint(smooth(maskOf((c) => c === 'i')), speckle(ctx, COLORS.ice, 'rgba(255,255,255,0.6)', 2 * scale, 0.25));
    if (has('b')) paint(smooth(maskOf((c) => c === 'b')), planks(ctx, px));
    if (has('F')) paint(smooth(maskOf((c) => c === 'F')), checker(ctx, px));

    if (track.bridge && trackside) {
        const { x, y, angle } = track.bridge;
        ctx.save();
        ctx.translate((x - box.x) * px, (y - box.y) * px);
        ctx.rotate(angle);
        ctx.scale(px, px);
        ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
        ctx.fillRect(-6, -2, 12, 5);
        ctx.fillStyle = COLORS.kerbWhite;
        ctx.fillRect(-6, -2.25, 12, 4.5);
        ctx.fillStyle = COLORS.asphalt;
        ctx.fillRect(-6, -2, 12, 4);
        ctx.restore();
    }

    if (track.start_x !== undefined) drawStart(ctx, track, box, px);

    return result;
}

/**
 * Every <canvas data-track='{"width":..,"height":..,"cells":".."}'> on the page gets its track.
 * A list that shows one track many times prints it once as <script data-track-json="7"> and
 * its canvases say <canvas data-track-of="7">.
 */
export function drawPreviews() {
    listenForResize();

    const shared = new Map();
    for (const script of document.querySelectorAll('script[data-track-json]')) {
        shared.set(script.dataset.trackJson, JSON.parse(script.textContent));
    }
    for (const canvas of document.querySelectorAll('canvas[data-track], canvas[data-track-of]')) {
        const track = canvas.dataset.track ? JSON.parse(canvas.dataset.track) : shared.get(canvas.dataset.trackOf);
        if (!track) continue;
        const box = trackBox(track);
        // Draw about twice the size the canvas is shown at: sharp, but not wasted work.
        const shown = canvas.clientWidth || 300;
        const scale = Math.min(pixelRatio(), (shown * 2) / (box.width * CELL));
        const image = drawTrack(track, box, scale, { grass: false });
        canvas.width = image.width;
        canvas.height = image.height;
        canvas.getContext('2d').drawImage(image, 0, 0);
    }
}

let resizeTimer = null;
let resizeListening = false;

/** The scale depends on the width the preview is shown at, so a resize redraws all of them. */
function listenForResize() {
    if (resizeListening) return;
    resizeListening = true;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(drawPreviews, 150);
    });
}

// ---------- textures ----------

// Fitted to the road verge once when the track canvas is built.
function drawTrackside(ctx, track, box, px) {
    const cell = (x, y) => x >= 0 && y >= 0 && x < track.width && y < track.height
        ? track.cells[y * track.width + x]
        : undefined;
    const directions = [[1, 0], [0, 1], [-1, 0], [0, -1]];

    for (let y = 4; y < track.height - 4; y += 6) {
        for (let x = 4; x < track.width - 4; x += 6) {
            if (x < box.x + 2 || y < box.y + 2 || x >= box.x + box.width - 2 || y >= box.y + box.height - 2) continue;
            const clear = directions.every(([dx, dy]) => cell(x + dx, y + dy) === '.');
            if (!clear || cell(x, y) !== '.') continue;
            const side = directions.findIndex(([dx, dy]) => {
                const nearby = cell(x + 3 * dx, y + 3 * dy);
                return nearby !== undefined && isDrivable(nearby);
            });
            if (side === -1) continue;

            ctx.save();
            ctx.translate((x + 0.5 - box.x) * px, (y + 0.5 - box.y) * px);
            ctx.rotate(side * Math.PI / 2);
            const tyreBank = (x + 2 * y) % 12 === 0;
            if (px >= 4 && !tyreBank) {
                for (const offset of [-0.9, 0, 0.9]) {
                    ctx.fillStyle = '#242730';
                    ctx.fillRect(0.52 * px, (offset - 0.2) * px, 0.4 * px, 0.4 * px);
                    ctx.beginPath();
                    ctx.arc(0.72 * px, offset * px, 0.17 * px, 0, 2 * Math.PI);
                    ctx.fillStyle = COLORS.cone;
                    ctx.fill();
                    ctx.fillStyle = COLORS.kerbWhite;
                    ctx.fillRect(0.66 * px, (offset - 0.06) * px, 0.12 * px, 0.12 * px);
                }
            }
            ctx.fillStyle = 'rgba(0, 0, 0, 0.22)';
            ctx.fillRect(-0.2 * px, -1.5 * px, 0.85 * px, 3 * px);
            if (tyreBank) {
                for (let offset = -1; offset <= 1; offset++) {
                    ctx.beginPath();
                    ctx.arc(0, offset * px, 0.48 * px, 0, 2 * Math.PI);
                    ctx.fillStyle = '#171a19';
                    ctx.fill();
                    ctx.beginPath();
                    ctx.arc(0, offset * px, 0.23 * px, 0, 2 * Math.PI);
                    ctx.fillStyle = '#56605b';
                    ctx.fill();
                }
            } else {
                ctx.fillStyle = '#9b9d92';
                ctx.fillRect(-0.28 * px, -1.45 * px, 0.56 * px, 2.9 * px);
                ctx.fillStyle = '#d7d6c9';
                ctx.fillRect(-0.28 * px, -1.45 * px, 0.14 * px, 2.9 * px);
            }
            ctx.restore();
        }
    }
}

function drawGrass(ctx, width, height, px) {
    ctx.fillStyle = COLORS.grass;
    ctx.fillRect(0, 0, width, height);
    ctx.save();
    ctx.translate(width / 2, height / 2);
    ctx.rotate(-Math.PI / 6);
    ctx.fillStyle = COLORS.grassStripe;
    const stripe = px * 5;
    const reach = Math.hypot(width, height);
    for (let s = -reach; s < reach; s += stripe * 2) {
        ctx.fillRect(s, -reach, stripe, reach * 2);
    }
    ctx.restore();
}

function patternFrom(ctx, size, draw) {
    const tile = document.createElement('canvas');
    tile.width = tile.height = Math.max(2, Math.round(size));
    draw(tile.getContext('2d'), tile.width);
    return ctx.createPattern(tile, 'repeat');
}

// Red and white blocks; along any edge direction they alternate like real kerbs.
function kerbPattern(ctx, px) {
    return patternFrom(ctx, px * 2.4, (g, s) => {
        g.fillStyle = COLORS.kerbRed;
        g.fillRect(0, 0, s, s);
        g.fillStyle = COLORS.kerbWhite;
        g.fillRect(0, 0, s / 2, s / 2);
        g.fillRect(s / 2, s / 2, s / 2, s / 2);
    });
}

// Fixed pseudo-random numbers, so the texture looks the same every time.
function noise(seed) {
    let state = seed;
    return () => {
        state = (state * 1103515245 + 12345) & 0x7fffffff;
        return state / 0x7fffffff;
    };
}

function asphaltPattern(ctx, scale) {
    return speckle(ctx, COLORS.asphalt, 'rgba(255,255,255,0.05)', 1.5 * scale, 0.5);
}

function speckle(ctx, base, dot, dotSize, density) {
    return patternFrom(ctx, 48 * Math.max(1, dotSize / 2), (g, s) => {
        const random = noise(7);
        g.fillStyle = base;
        g.fillRect(0, 0, s, s);
        g.fillStyle = dot;
        const count = Math.round((s * s) / (dotSize * dotSize * 8) * density);
        for (let i = 0; i < count; i++) {
            g.fillRect(random() * s, random() * s, dotSize, dotSize);
        }
    });
}

function planks(ctx, px) {
    return patternFrom(ctx, px * 1.5, (g, s) => {
        g.fillStyle = COLORS.bridge;
        g.fillRect(0, 0, s, s);
        g.fillStyle = 'rgba(0,0,0,0.3)';
        g.fillRect(0, s - Math.max(1, s / 8), s, Math.max(1, s / 8));
    });
}

function checker(ctx, px) {
    return patternFrom(ctx, px * 2, (g, s) => {
        g.fillStyle = '#FFFFFF';
        g.fillRect(0, 0, s, s);
        g.fillStyle = '#111111';
        g.fillRect(0, 0, s / 2, s / 2);
        g.fillRect(s / 2, s / 2, s / 2, s / 2);
    });
}

// A white start line across the road and an arrow in the driving direction.
function drawStart(ctx, track, box, px) {
    const x = (track.start_x - box.x + 0.5) * px;
    const y = (track.start_y - box.y + 0.5) * px;
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(track.start_angle);
    ctx.fillStyle = COLORS.start;
    ctx.fillRect(-px * 0.25, -px * 2.5, px * 0.5, px * 5);
    ctx.beginPath();
    ctx.moveTo(px * 1.2, -px * 1.1);
    ctx.lineTo(px * 2.6, 0);
    ctx.lineTo(px * 1.2, px * 1.1);
    ctx.lineWidth = px * 0.45;
    ctx.strokeStyle = COLORS.start;
    ctx.lineJoin = 'round';
    ctx.stroke();
    ctx.restore();
}
