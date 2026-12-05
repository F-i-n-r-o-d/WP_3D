// Draws cars driving along their recorded paths. Used by the run page and the home page.

import { CELL } from './track.js';

export const CAR_COLORS = {
    trail: 'rgba(236, 237, 238, 0.18)',
    car: '#ECEDEE',
    best: '#FFD400',
    out: 'rgba(236, 237, 238, 0.25)',
};

/**
 * Draws every car at path point `frame` with its trail so far.
 * `ctx` must already be transformed so that 1 unit = 1 CSS pixel of the track at CELL size.
 * cars: [{finished, path: [[x, y, angle], ...]}], best: index of the highlighted car.
 */
export function drawCars(ctx, cars, best, frame) {
    // The best car last, so it is drawn on top.
    const order = cars.map((car, i) => i).filter((i) => i !== best).concat(cars.length ? [best] : []);
    for (const i of order) {
        const car = cars[i];
        const isBest = i === best;
        const end = Math.min(frame, car.path.length - 1);

        ctx.strokeStyle = isBest ? CAR_COLORS.best : CAR_COLORS.trail;
        ctx.lineWidth = isBest ? 2.5 : 1;
        ctx.beginPath();
        for (let k = 0; k <= end; k++) {
            const [x, y] = car.path[k];
            if (k === 0) ctx.moveTo(x * CELL, y * CELL); else ctx.lineTo(x * CELL, y * CELL);
        }
        ctx.stroke();

        const [x, y, angle] = car.path[end];
        const crashed = frame >= car.path.length - 1 && !car.finished;
        drawCar(ctx, x * CELL, y * CELL, angle, crashed ? CAR_COLORS.out : isBest ? CAR_COLORS.best : CAR_COLORS.car, !crashed);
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
