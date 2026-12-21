// The server records one path point every "every" simulation steps.
import { carAt } from './replay.js';

const speedOf = (mode) => (mode === 'training' ? 2 : 1);

export function playbackFrame(elapsed, stepsPerSecond, every, mode, last) {
    return Math.min(last, Math.max(0, elapsed) * stepsPerSecond * speedOf(mode) / every);
}

/** The playback time at which a frame is shown: the inverse of playbackFrame, for seeking. */
export function playbackSeconds(frame, stepsPerSecond, every, mode) {
    return Math.max(0, frame) * every / (stepsPerSecond * speedOf(mode));
}

/**
 * What the end card says once a replay reaches its last frame, so a short replay of cars that
 * crashed early reads as a result and not as a frozen video.
 *
 * @param {Array<{finished?: boolean, outcome?: string, crashed?: boolean, progress?: number}>} cars
 * @returns {{title: string, sub: string}}
 */
export function endNote(cars) {
    const done = cars.filter((car) => car.finished || car.outcome === 'finished').length;
    if (done === cars.length) return { title: 'Všechna auta dojela', sub: 'Konec záznamu' };
    if (done > 0) return { title: `Do cíle dojela ${done} z ${cars.length}`, sub: 'Konec záznamu' };
    const out = cars.every((car) => car.crashed || car.outcome === 'crashed');
    const furthest = Math.max(0, ...cars.map((car) => car.progress ?? 0));
    return {
        title: out ? 'Všechna auta vyjela z trati' : 'Žádné auto nedojelo',
        sub: `Nejdál ${Math.round(furthest * 100)} % kola · konec záznamu`,
    };
}

// How long the start grid holds before the cars are on their own.
export const GRID_SECONDS = 2.5;
// How long a finished car celebrates (roll + donut) after its last frame.
export const CELEBRATION_SECONDS = 4.5;
// The straight roll after the finish line, and one donut turn.
const ROLL_SECONDS = 1.6;
const DONUT_SECONDS = 1.1;
const DONUT_RADIUS = 0.35;

const isFinished = (car) => car.finished === true || car.outcome === 'finished';
const smoothstep = (u) => u * u * (3 - 2 * u);

/** The number of path frames that a finish celebration lasts. */
export function celebrationFrames(every, stepsPerSecond) {
    return CELEBRATION_SECONDS * stepsPerSecond / every;
}

/**
 * The pose of car `index` at `frame`: [x, y, angle, phase], phase being
 * 'race' | 'roll' | 'donut' | 'stopped'. Cars start on a 2-wide grid, and a
 * finished car rolls on, does a donut and then stops.
 */
export function poseAt(car, frame, index, every, stepsPerSecond) {
    const path = car.path;
    const last = path.length - 1;

    if (frame <= last) {
        const [x, y, angle] = carAt(path, frame);
        const t = Math.max(0, frame) * every / stepsPerSecond;
        const fade = 1 - smoothstep(Math.min(1, t / GRID_SECONDS));
        const back = index * 1.1 * fade;
        const side = (index % 2 === 0 ? -0.6 : 0.6) * fade;
        // Behind is -heading, and left of heading is (sin a, -cos a).
        return [
            x - Math.cos(angle) * back + Math.sin(angle) * side,
            y - Math.sin(angle) * back - Math.cos(angle) * side,
            angle,
            'race',
        ];
    }

    const [x, y, a] = path[last];
    if (!isFinished(car)) return [x, y, a, 'stopped'];

    const s = (frame - last) * every / stepsPerSecond;
    const v0 = path.length < 2
        ? 0
        : Math.hypot(x - path[last - 1][0], y - path[last - 1][1]) * stepsPerSecond / every;
    const left = [Math.sin(a), -Math.cos(a)];
    const rollEnd = v0 * ROLL_SECONDS / 2;
    const px = x + Math.cos(a) * rollEnd;
    const py = y + Math.sin(a) * rollEnd;

    if (s <= ROLL_SECONDS) {
        const d = v0 * s - v0 * s * s / (2 * ROLL_SECONDS);
        return [x + Math.cos(a) * d, y + Math.sin(a) * d, a, 'roll'];
    }

    // The donut is clamped at the end, so a car past it keeps one pose.
    const at = Math.min(s, CELEBRATION_SECONDS);
    const w = (at - ROLL_SECONDS) * 2 * Math.PI / DONUT_SECONDS;
    const cos = Math.cos(w);
    const sin = Math.sin(w);
    const cx = px + left[0] * DONUT_RADIUS;
    const cy = py + left[1] * DONUT_RADIUS;
    return [
        cx - (left[0] * cos - left[1] * sin) * DONUT_RADIUS,
        cy - (left[0] * sin + left[1] * cos) * DONUT_RADIUS,
        a + w + 0.9 * Math.min(1, (at - ROLL_SECONDS) / 0.3),
        s > CELEBRATION_SECONDS ? 'stopped' : 'donut',
    ];
}

/** 'm:ss,cc' for a number of seconds, e.g. 68.3 -> '1:08,30'. */
function clockTime(seconds) {
    const cs = Math.round(seconds * 100);
    const m = Math.floor(cs / 6000);
    const s = Math.floor(cs / 100) % 60;
    return `${m}:${String(s).padStart(2, '0')},${String(cs % 100).padStart(2, '0')}`;
}

/**
 * The final ranking: finished cars by steps, then the rest by progress.
 * Each item: { index, place, finished, outcome, time, gap, progress }.
 */
export function podium(cars, stepsPerSecond) {
    const entries = cars.map((car, index) => ({ car, index, done: isFinished(car) }));
    entries.sort((a, b) => {
        if (a.done !== b.done) return a.done ? -1 : 1;
        const diff = a.done
            ? a.car.steps - b.car.steps
            : (b.car.progress ?? 0) - (a.car.progress ?? 0);
        return diff || a.index - b.index;
    });
    const winner = entries.find((entry) => entry.done);
    return entries.map(({ car, index, done }, i) => ({
        index,
        place: i + 1,
        finished: done,
        outcome: car.outcome,
        time: done ? clockTime(car.steps / stepsPerSecond) : null,
        gap: done && i > 0
            ? `+${((car.steps - winner.car.steps) / stepsPerSecond).toFixed(2).replace('.', ',')} s`
            : null,
        progress: done ? 1 : car.progress ?? 0,
    }));
}
