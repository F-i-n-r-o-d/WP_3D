// Look back from the requested frame so scrubbing never depends on the previous render.
// Swarm samples are flat pairs in tenths of a cell, ordinary paths are [x, y, angle] tuples.
export function approachLevel(track, path, frame, packed = false) {
    if (!track.levels || !path) return;
    const count = packed ? path.length / 2 : path.length;
    for (let i = Math.min(Math.floor(frame), count - 1); i >= 0; i--) {
        const x = packed ? path[2 * i] / 10 : path[i][0];
        const y = packed ? path[2 * i + 1] / 10 : path[i][1];
        const cell = track.levels[Math.floor(y) * track.width + Math.floor(x)];
        if (cell !== 'X') return cell;
    }
}

// A clip starting inside the crossing may have no approach samples.
export function roadLevel(track, x, y, angle, level) {
    const cell = track.levels?.[Math.floor(y) * track.width + Math.floor(x)];
    if (cell !== 'X') return cell;
    if (level) return level;
    return Math.abs(Math.cos(angle - track.bridge.angle)) > Math.SQRT1_2 ? 'U' : 'D';
}

export function sameRoad(level, next) {
    return !level || !next || next === 'X' || level === next;
}

// Metres above the terrain. The flat centre clears the lower road, then the
// ramps ease into the asphalt over 15 cells on either side.
export function deckHeight(along) {
    const t = Math.max(0, Math.min(1, (18 - Math.abs(along)) / 15));
    return 4 * t * t * (3 - 2 * t);
}

export function liftAt(track, x, y, angle, level) {
    if (!track.bridge || roadLevel(track, x, y, angle, level) !== 'U') return 0;
    const b = track.bridge;
    return deckHeight((x - b.x) * Math.cos(b.angle) + (y - b.y) * Math.sin(b.angle));
}
