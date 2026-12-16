// Recorded paths have a heading but no level. On the shared cells the two roads
// cross almost at right angles, so the heading identifies the visible road.
export function roadLevel(track, x, y, angle) {
    const cell = track.levels?.[Math.floor(y) * track.width + Math.floor(x)];
    if (cell !== 'X') return cell;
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

export function liftAt(track, x, y, angle) {
    if (!track.bridge || roadLevel(track, x, y, angle) !== 'U') return 0;
    const b = track.bridge;
    return deckHeight((x - b.x) * Math.cos(b.angle) + (y - b.y) * Math.sin(b.angle));
}
