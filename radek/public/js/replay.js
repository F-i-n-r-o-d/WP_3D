// Draws cars driving along their recorded paths. Used by the run page and the home page.

import { CELL } from './track.js';
import { sensorRays } from './sensors.js';

// How many frames the crash and finish rings stay around a stopped car.
const MARK_FRAMES = 24;

export const CAR_COLORS = {
    trail: 'rgba(236, 237, 238, 0.18)',
    car: '#ECEDEE',
    best: '#FFD400',
    out: 'rgba(236, 237, 238, 0.25)',
};

/**
 * Draws every car at path point `frame` with its trail so far.
 * `frame` may be fractional (12.4) and is then interpolated between path points.
 * `ctx` must already be transformed so that 1 unit = 1 CSS pixel of the track at CELL size.
 * cars: [{finished, path: [[x, y, angle], ...]}], best: index of the highlighted car.
 * With `track` and `sensors` given, the best car also shows its sensor rays.
 */
export function drawCars(ctx, cars, best, frame, { track = null, sensors = null } = {}) {
    if (!cars.length) return;

    // The sensor rays of the best car, while it is still driving.
    const bestCar = cars[best];
    if (bestCar && track && sensors && frame < bestCar.path.length - 1) {
        const [x, y, angle] = carAt(bestCar.path, frame);
        drawSensors(ctx, x, y, sensorRays(track, sensors, x, y, angle), sensors.range);
    }

    // Trails first, then marks, then car bodies, so nothing hides a mark.
    cars.forEach((car, i) => drawTrail(ctx, car.path, frame, i === best));
    cars.forEach((car) => drawMark(ctx, car, frame));

    // The best car last, so it is drawn on top.
    const order = cars.map((car, i) => i).filter((i) => i !== best);
    if (bestCar) order.push(best);
    for (const i of order) {
        const car = cars[i];
        const isBest = i === best;
        const crashed = frame >= car.path.length - 1 && !car.finished;
        const [x, y, angle] = carAt(car.path, frame);
        drawCar(ctx, x * CELL, y * CELL, angle, crashed ? CAR_COLORS.out : isBest ? CAR_COLORS.best : CAR_COLORS.car, !crashed);
    }
}

/** The position and angle of a car at a (possibly fractional) frame, in cells. */
function carAt(path, frame) {
    const last = path.length - 1;
    const at = Math.floor(frame);
    if (at >= last) return path[last];
    const t = frame - at; // 0 at point `at`, 1 at the next point
    const [x0, y0, a0] = path[at];
    const [x1, y1, a1] = path[at + 1];
    return [
        x0 + (x1 - x0) * t,
        y0 + (y1 - y0) * t,
        a0 + shorterTurn(a1 - a0) * t,
    ];
}

/** The difference between two angles, wrapped into -PI..PI so the shorter turn wins. */
function shorterTurn(diff) {
    while (diff > Math.PI) diff -= 2 * Math.PI;
    while (diff < -Math.PI) diff += 2 * Math.PI;
    return diff;
}

/** The line the car has driven so far, up to its current interpolated position. */
function drawTrail(ctx, path, frame, isBest) {
    const last = path.length - 1;
    const end = Math.min(Math.floor(frame), last);

    ctx.strokeStyle = isBest ? CAR_COLORS.best : CAR_COLORS.trail;
    ctx.lineWidth = isBest ? 2.5 : 1;
    ctx.beginPath();
    for (let k = 0; k <= end; k++) {
        const [x, y] = path[k];
        if (k === 0) ctx.moveTo(x * CELL, y * CELL); else ctx.lineTo(x * CELL, y * CELL);
    }
    if (end < last) {
        const [x, y] = carAt(path, frame);
        ctx.lineTo(x * CELL, y * CELL);
    }
    ctx.stroke();
}

/** A fading ring where the car ended, or a small cross when a crashed car is long gone. */
function drawMark(ctx, car, frame) {
    const last = car.path.length - 1;
    const age = frame - last; // frames since the car ended
    if (age < 0) return; // still driving
    const px = car.path[last][0] * CELL;
    const py = car.path[last][1] * CELL;

    if (age < MARK_FRAMES) {
        ctx.save();
        ctx.globalAlpha = 1 - age / MARK_FRAMES;
        ctx.strokeStyle = car.finished ? '#3DDC84' : '#E10600';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.arc(px, py, 3 + age * 0.5, 0, 2 * Math.PI);
        ctx.stroke();
        ctx.restore();
    } else if (!car.finished) {
        ctx.strokeStyle = 'rgba(236, 237, 238, 0.6)';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(px - 3, py - 3);
        ctx.lineTo(px + 3, py + 3);
        ctx.moveTo(px + 3, py - 3);
        ctx.lineTo(px - 3, py + 3);
        ctx.stroke();
    }
}

/** One thin line per sensor ray, plus a dot at the end of a ray that hit something. */
function drawSensors(ctx, x, y, rays, range) {
    const px = x * CELL;
    const py = y * CELL;
    ctx.strokeStyle = 'rgba(255, 212, 0, 0.5)';
    ctx.lineWidth = 1;
    for (const ray of rays) {
        // `angle` is absolute, `distance` is in cells.
        const ex = (x + Math.cos(ray.angle) * ray.distance) * CELL;
        const ey = (y + Math.sin(ray.angle) * ray.distance) * CELL;
        ctx.beginPath();
        ctx.moveTo(px, py);
        ctx.lineTo(ex, ey);
        ctx.stroke();
        if (ray.distance < range) {
            ctx.fillStyle = '#FFD400';
            ctx.beginPath();
            ctx.arc(ex, ey, 2, 0, 2 * Math.PI);
            ctx.fill();
        }
    }
}

/** A small race car seen from above, pointing along `angle`. */
export function drawCar(ctx, x, y, angle, color, withCockpit) {
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(angle);
    ctx.fillStyle = color;
    ctx.beginPath();
    ctx.roundRect(-6, -3, 12, 6, 2);
    ctx.fill();
    if (withCockpit) {
        ctx.fillStyle = 'rgba(0, 0, 0, 0.5)';
        ctx.fillRect(-1, -1.5, 3, 3);
    }
    ctx.restore();
}
