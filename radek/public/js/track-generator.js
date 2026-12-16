// Two ways to a finished track in the editor: the "Náhodná trať" button (N) and one drawn line.
// Both end with the same painting: a road about 7 cells wide along a smooth path.
// The random track is a smooth closed loop: 8–12 control points around the centre with random radii,
// joined with Catmull-Rom and painted as a road about 7 cells wide. Right behind the start
// a grass wall cuts the road, and the finish sits just behind that wall, so the only way
// from the start to the finish is the whole loop (like the gap on the Monza straight).
// Everything comes from a small seeded PRNG: the same seed gives the same track.

const ROAD_RADIUS = 3.5; // cells from the centreline; the road is about 7 cells wide
const WALL_BACK = 4;     // cells from the start back to the grass wall
const FINISH_BACK = 7;   // cells from the start back to the finish band

/** mulberry32: a tiny seeded PRNG, so a track never needs Math.random. */
function prng(seed) {
    let state = (Number(seed) || 0) >>> 0;
    return () => {
        state = (state + 0x6D2B79F5) >>> 0;
        let t = state;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

const clamp = (value, low, high) => Math.max(low, Math.min(high, value));
const DRIVABLE = '#mibF';

/** Fewest cell steps from `start` to a finish cell (breadth-first search), or Infinity. */
function stepsToFinish(cells, width, height, start) {
    const distance = new Int32Array(cells.length).fill(-1);
    distance[start] = 0;
    const queue = [start];
    for (let head = 0; head < queue.length; head++) {
        const index = queue[head];
        if (cells[index] === 'F') return distance[index];
        const x = index % width;
        const neighbours = [x > 0 ? index - 1 : -1, x < width - 1 ? index + 1 : -1, index - width, index + width];
        for (const next of neighbours) {
            if (next < 0 || next >= cells.length || distance[next] !== -1 || !DRIVABLE.includes(cells[next])) continue;
            distance[next] = distance[index] + 1;
            queue.push(next);
        }
    }
    return Infinity;
}

/** One point on the Catmull-Rom spline through p1 and p2; p0 and p3 shape the bend. */
function catmullRom(p0, p1, p2, p3, t) {
    const t2 = t * t;
    const t3 = t2 * t;
    const axis = (i) => 0.5 * (
        2 * p1[i]
        + (-p0[i] + p2[i]) * t
        + (2 * p0[i] - 5 * p1[i] + 4 * p2[i] - p3[i]) * t2
        + (-p0[i] + 3 * p1[i] - 3 * p2[i] + p3[i]) * t3
    );
    return [axis(0), axis(1)];
}

/** Every cell whose centre is within the road radius of `point` becomes road. */
function paintRoad(cells, width, height, point) {
    const [cx, cy] = point;
    for (let y = Math.max(0, Math.floor(cy - ROAD_RADIUS)); y <= Math.min(height - 1, Math.ceil(cy + ROAD_RADIUS)); y++) {
        for (let x = Math.max(0, Math.floor(cx - ROAD_RADIUS)); x <= Math.min(width - 1, Math.ceil(cx + ROAD_RADIUS)); x++) {
            if (Math.hypot(x + 0.5 - cx, y + 0.5 - cy) > ROAD_RADIUS) continue;
            cells[y * width + x] = '#';
        }
    }
}

/** Direction of travel at a path point, from the neighbours on either side. */
function direction(path, index) {
    const before = path[(index - 1 + path.length) % path.length];
    const after = path[(index + 1) % path.length];
    const angle = Math.atan2(after[1] - before[1], after[0] - before[0]);
    return { x: Math.cos(angle), y: Math.sin(angle), angle };
}

/** A band across the road at a path point: `along` cells thick, every road cell becomes `cell`. */
function paintBand(cells, width, height, point, heading, cell, along) {
    const [cx, cy] = point;
    const x0 = Math.floor(cx), y0 = Math.floor(cy);
    for (let y = y0 - 6; y <= y0 + 6; y++) {
        for (let x = x0 - 6; x <= x0 + 6; x++) {
            if (x < 0 || y < 0 || x >= width || y >= height) continue;
            const dx = x + 0.5 - cx;
            const dy = y + 0.5 - cy;
            const ahead = dx * heading.x + dy * heading.y;   // distance along the road
            const across = -dx * heading.y + dy * heading.x; // distance from the centreline
            if (Math.abs(ahead) <= along / 2 && Math.abs(across) <= ROAD_RADIUS + 1) {
                const index = y * width + x;
                if (cells[index] === '#') cells[index] = cell;
            }
        }
    }
}

/**
 * Puts the start, a grass wall and the finish on a closed road. Walking back from the start
 * comes the wall, then the finish: driving backwards hits the wall, so a car reaches the finish
 * only after the whole loop. Where a tight bend lets the wall leak, the search finds a short way
 * to the finish and the next start position is tried. `share` is how much of the loop the
 * shortest way to the finish must be. Returns null when no position works.
 */
function closeLoop(cells, width, height, path, first, share) {
    const loopLength = path.reduce((sum, point, i) => sum + Math.hypot(point[0] - path[(i + 1) % path.length][0], point[1] - path[(i + 1) % path.length][1]), 0);
    for (let tries = 0; tries < path.length; tries += 8) {
        const startIndex = (first + tries) % path.length;
        const behind = (distance) => {
            let index = startIndex;
            for (let walked = 0; walked < distance;) {
                const previous = (index - 1 + path.length) % path.length;
                walked += Math.hypot(path[index][0] - path[previous][0], path[index][1] - path[previous][1]);
                index = previous;
            }
            return index;
        };
        const attempt = cells.slice();
        const wallIndex = behind(WALL_BACK);
        const finishIndex = behind(FINISH_BACK);
        paintBand(attempt, width, height, path[wallIndex], direction(path, wallIndex), '.', 2);
        paintBand(attempt, width, height, path[finishIndex], direction(path, finishIndex), 'F', 1);

        const x = Math.floor(path[startIndex][0]);
        const y = Math.floor(path[startIndex][1]);
        if (attempt[y * width + x] !== '#') continue;
        const steps = stepsToFinish(attempt, width, height, y * width + x);
        if (steps === Infinity || steps < loopLength * share) continue;

        return { cells: attempt.join(''), start_x: x, start_y: y, start_angle: direction(path, startIndex).angle };
    }

    return null;
}

/**
 * Builds a random track on a width × height grid.
 * Returns {cells, start_x, start_y, start_angle}; the same seed always gives the same track.
 */
export function generateTrack(width, height, seed) {
    const random = prng(seed);
    const cells = new Array(width * height).fill('.');
    const cx = width / 2;
    const cy = height / 2;
    const rx = Math.max(8, width / 2 - 10); // leaves room for the road and the 6-cell margin
    const ry = Math.max(8, height / 2 - 10);

    // 8–12 control points around the centre, each at a random radius.
    const count = 8 + Math.floor(random() * 5);
    const step = (Math.PI * 2) / count;
    const points = [];
    for (let i = 0; i < count; i++) {
        const angle = i * step + (random() - 0.5) * step * 0.5;
        const radius = 0.45 + random() * 0.55;
        points.push([
            clamp(cx + Math.cos(angle) * rx * radius, 6, width - 6),
            clamp(cy + Math.sin(angle) * ry * radius, 6, height - 6),
        ]);
    }

    // Catmull-Rom through the points, closed and sampled densely enough to stay smooth.
    const path = [];
    const perSegment = 32;
    for (let i = 0; i < count; i++) {
        const p0 = points[(i - 1 + count) % count];
        const p1 = points[i];
        const p2 = points[(i + 1) % count];
        const p3 = points[(i + 2) % count];
        for (let s = 0; s < perSegment; s++) {
            const point = catmullRom(p0, p1, p2, p3, s / perSegment);
            // The spline can overshoot the control points a little; keep the road inside the grid.
            path.push([clamp(point[0], 4, width - 4), clamp(point[1], 4, height - 4)]);
        }
    }

    for (const point of path) paintRoad(cells, width, height, point);

    const first = Math.floor(random() * path.length);

    // When no start position works (very unlikely), the next seed is tried.
    return closeLoop(cells, width, height, path, first, 0.5) ?? generateTrack(width, height, seed + 1);
}

// ---------- a track from one drawn line ----------

const LINE_STEP = 7;   // cells between the control points taken from the drawn line
const CLOSE_GAP = 12;  // a line that ends this close to its beginning becomes a circuit
const MIN_LINE = 30;   // a shorter line is not a track
const EDGE = 5;        // the road keeps this many cells from the edge of the grid

const gap = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]);
const lineLength = (points) => points.reduce((sum, point, i) => (i ? sum + gap(points[i - 1], point) : 0), 0);

/** True when a drawn line ends near its beginning, so the track will be a circuit. */
export function isCircuit(points) {
    return points.length > 2 && lineLength(points) > 4 * CLOSE_GAP && gap(points[0], points[points.length - 1]) < CLOSE_GAP;
}

/**
 * Builds a whole track from one line drawn by hand. `points` are [x, y] in cells.
 * The line is smoothed and painted as a road. A line that ends near its beginning becomes
 * a circuit with the start where the drawing began; any other line becomes a track from its
 * first point (start) to its last (finish). Returns null when the line is too short.
 */
export function trackFromLine(width, height, points) {
    if (points.length < 2 || lineLength(points) < MIN_LINE) return null;
    const closed = isCircuit(points);

    // A hand shakes, so only one point every LINE_STEP cells is kept as a control point.
    let control = [points[0]];
    let walked = 0;
    for (let i = 1; i < points.length; i++) {
        walked += gap(points[i - 1], points[i]);
        if (walked < LINE_STEP) continue;
        control.push(points[i]);
        walked = 0;
    }
    const end = points[points.length - 1];
    if (closed) {
        // The end overlaps the beginning: drop the points that would double the road there.
        while (control.length > 4 && gap(control[control.length - 1], control[0]) < LINE_STEP) control.pop();
    } else if (gap(control[control.length - 1], end) < LINE_STEP / 2 && control.length > 2) {
        control[control.length - 1] = end;
    } else {
        control.push(end);
    }

    // Each control point moves halfway to the middle of its neighbours, which rounds the corners.
    const count = control.length;
    const at = (i) => (closed ? control[(i + count) % count] : control[clamp(i, 0, count - 1)]);
    control = control.map((point, i) => [0, 1].map((axis) => 0.5 * point[axis] + 0.25 * (at(i - 1)[axis] + at(i + 1)[axis])));

    const path = [];
    const perSegment = 12;
    for (let i = 0; i < (closed ? count : count - 1); i++) {
        for (let step = 0; step < perSegment; step++) {
            const point = catmullRom(at(i - 1), at(i), at(i + 1), at(i + 2), step / perSegment);
            path.push([clamp(point[0], EDGE, width - EDGE), clamp(point[1], EDGE, height - EDGE)]);
        }
    }

    const cells = new Array(width * height).fill('.');
    for (const point of path) paintRoad(cells, width, height, point);

    if (closed) {
        // First the honest circuit (the finish is at least half a lap away). A line that crosses
        // itself offers a shortcut, so the second try accepts any circuit whose finish can be reached.
        const circuit = closeLoop(cells, width, height, path, 0, 0.5) ?? closeLoop(cells, width, height, path, 0, 0);
        if (circuit) return { ...circuit, closed: true };
    }

    // From the first point to the last: the start a few cells in, the finish as a band before the end.
    const along = (cellsFromEnd, fromStart) => {
        let index = fromStart ? 0 : path.length - 1;
        const step = fromStart ? 1 : -1;
        for (let done = 0; done < cellsFromEnd && path[index + step];) {
            done += gap(path[index], path[index + step]);
            index += step;
        }
        return index;
    };
    const heading = (index) => {
        const before = path[Math.max(0, index - 1)];
        const after = path[Math.min(path.length - 1, index + 1)];
        const angle = Math.atan2(after[1] - before[1], after[0] - before[0]);
        return { x: Math.cos(angle), y: Math.sin(angle), angle };
    };
    const startIndex = along(4, true);
    const finishIndex = along(2, false);
    paintBand(cells, width, height, path[finishIndex], heading(finishIndex), 'F', 3);

    return {
        cells: cells.join(''),
        start_x: Math.floor(path[startIndex][0]),
        start_y: Math.floor(path[startIndex][1]),
        start_angle: Math.round(heading(startIndex).angle * 1000) / 1000,
        closed: false,
    };
}
