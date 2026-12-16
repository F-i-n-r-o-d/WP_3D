// The record chase: where a car is against the ghost of the track record.
// Both paths have one point every `pathEvery` simulation steps, so a difference
// in points is a difference in time.

/**
 * For every point of `mine`: the (fractional) index of the ghost's point at the same place
 * on the track. The search only looks a little ahead of the previous match, so a road that
 * passes close to itself cannot make the match jump to another part of the lap.
 */
export function matchGhost(mine, ghost) {
    const match = [];
    let from = 0;
    for (const [x, y] of mine) {
        let nearest = Infinity;
        let at = from;
        for (let j = Math.max(0, from - 2); j <= Math.min(ghost.length - 2, from + 12); j++) {
            const [ax, ay] = ghost[j];
            const dx = ghost[j + 1][0] - ax;
            const dy = ghost[j + 1][1] - ay;
            // How far along the segment j → j + 1 the car is, between 0 and 1.
            const t = Math.max(0, Math.min(1, ((x - ax) * dx + (y - ay) * dy) / (dx * dx + dy * dy || 1)));
            const distance = Math.hypot(x - ax - dx * t, y - ay - dy * t);
            if (distance < nearest) { nearest = distance; at = j + t; }
        }
        from = Math.floor(at);
        match.push(at);
    }
    return match;
}

/**
 * Everything the chase graphics need for one car against the ghost.
 * `stepSeconds` is the time between two path points.
 */
export function createChase(mine, ghost, stepSeconds) {
    const match = matchGhost(mine, ghost);
    const lastGhost = ghost.length - 1;
    const lastMine = mine.length - 1;
    // Seconds behind the ghost at my path point i (negative = ahead).
    const gapOf = (i) => (i - match[i]) * stepSeconds;

    // The lap is cut into three equal parts of the ghost's lap; a sector the car never reached is null.
    const sectors = [1, 2, 3].map((k) => {
        const i = match.findIndex((m) => m >= (k / 3) * lastGhost - 1e-6);
        return i < 0 ? null : i;
    });
    const sectorLoss = sectors.map((i, k) => {
        if (i === null) return null;
        return gapOf(i) - (k > 0 ? gapOf(sectors[k - 1]) : 0);
    });

    return {
        match, sectors, sectorLoss, gapOf,
        /** State at a (fractional) replay frame: lap time, gap, and both positions as a share of the lap. */
        at(frame) {
            const i = Math.max(0, Math.min(lastMine, frame));
            const a = Math.floor(i);
            const b = Math.min(lastMine, a + 1);
            const matched = match[a] + (match[b] - match[a]) * (i - a);
            return {
                time: i * stepSeconds,
                gap: (i - matched) * stepSeconds,
                me: matched / lastGhost,
                ghost: Math.max(0, Math.min(1, frame / lastGhost)),
            };
        },
    };
}

/** "+1,24" or "−0,10": a gap in seconds the way timing screens write it. */
export function signed(seconds) {
    const sign = seconds < -0.004 ? '−' : '+';
    return sign + Math.abs(seconds).toLocaleString('cs-CZ', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
