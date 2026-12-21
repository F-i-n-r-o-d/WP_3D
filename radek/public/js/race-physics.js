import { sameRoad } from './overpass.js';

export function startPosition(track) {
    return { x: track.start_x + 0.5, y: track.start_y + 0.5, angle: track.start_angle };
}

export function startPlayer(track) {
    return { ...startPosition(track), speed: 0, steps: 0, status: 'driving' };
}

function surfaceAt(track, x, y) {
    const column = Math.floor(x), row = Math.floor(y);
    if (column < 0 || column >= track.width || row < 0 || row >= track.height) return undefined;
    return track.cells[row * track.width + column];
}

// heightAt: metres, bilinear interpolation of height grid.
// heights = {every, w, h, dm} or null/undefined → 0 everywhere.
export function heightAt(heights, x, y) {
    if (!heights) return 0;
    const every = heights.every, w = heights.w, h = heights.h, dm = heights.dm;
    if (every == null || w < 2 || h < 2 || dm == null) return 0;
    const clamp = (value, low, high) => Math.max(low, Math.min(high, value));
    const gx = clamp(x / every, 0, w - 1);
    const gy = clamp(y / every, 0, h - 1);
    const i = Math.min(Math.floor(gx), w - 2);
    const j = Math.min(Math.floor(gy), h - 2);
    const fx = gx - i;
    const fy = gy - j;
    const top = dm[j * w + i] * (1 - fx) + dm[j * w + i + 1] * fx;
    const bottom = dm[(j + 1) * w + i] * (1 - fx) + dm[(j + 1) * w + i + 1] * fx;
    return (top * (1 - fy) + bottom * fy) / 10;
}

// slope: positive = uphill. (heightAt(x+cos,a,y+sin,a) - heightAt(x-cos,a,y-sin,a)) / (2 * cellMeters)
export function slope(heights, x, y, angle, cellMeters) {
    if (!heights) return 0;
    const h1 = heightAt(heights, x + Math.cos(angle), y + Math.sin(angle));
    const h2 = heightAt(heights, x - Math.cos(angle), y - Math.sin(angle));
    return Math.max(-0.2, Math.min(0.2, (h1 - h2) / (2 * cellMeters))); // TrackGrid::MAX_SLOPE
}

// Same steering, throttle and surface rules as App\Neuro\Car. The race stays local.
export function stepPlayer(player, track, physics, steer, throttle) {
    if (player.status !== 'driving') return;
    const surface = physics.surfaces[surfaceAt(track, player.x, player.y)];
    if (!surface) {
        player.status = 'crashed';
        return;
    }

    if (track.levels) {
        const level = track.levels[Math.floor(player.y) * track.width + Math.floor(player.x)];
        if (level !== 'X') player.level = level;
    }
    player.angle += steer * physics.max_turn * surface.grip;

    // New v2 slope-based speed update; on flat track (track.heights == null) slope=0 → identical to before.
    const s = slope(track.heights, player.x, player.y, player.angle, physics.cell_meters);
    const cap = physics.max_speed * surface.speed * Math.max(0.6, Math.min(1.15, 1 - physics.hill_cap * s));
    player.speed = Math.max(0, Math.min(cap, player.speed + throttle * physics.acceleration - physics.hill_pull * s));
    player.x += Math.cos(player.angle) * player.speed;
    player.y += Math.sin(player.angle) * player.speed;
    player.steps++;

    const cell = surfaceAt(track, player.x, player.y);
    const next = track.levels?.[Math.floor(player.y) * track.width + Math.floor(player.x)];
    if (!sameRoad(player.level, next)) player.status = 'crashed';
    else if (cell === 'F') player.status = 'finished';
    else if (!physics.surfaces[cell]) player.status = 'crashed';
    else if (player.steps >= physics.max_steps) player.status = 'timed-out';
}

export function opponentPosition(opponent, start, step, interval) {
    if (step === 0) return start;
    const { path, steps } = opponent;
    const end = path[path.length - 1];
    if (step >= steps) return { x: end[0], y: end[1], angle: end[2] };

    const sample = Math.floor(step / interval);
    const previousStep = sample * interval;
    const from = sample === 0 ? [start.x, start.y, start.angle] : path[sample - 1];
    const to = path[sample];
    const ratio = (step - previousStep) / (Math.min(steps, previousStep + interval) - previousStep);
    const [x, y, angle] = from.map((value, index) => value + (to[index] - value) * ratio);
    return { x, y, angle };
}
