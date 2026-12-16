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
    player.speed = Math.max(0, Math.min(physics.max_speed * surface.speed,
        player.speed + throttle * physics.acceleration));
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
