export function tvSightline(plan) {
    // TV posts keep clear of buildings, so a camera never films from inside a stand or the start gantry.
    const buildings = [
        ...plan.stands.map((p) => [p.x, p.y, 9]),
        ...(plan.posts ?? []).map((p) => [p.x, p.y, 2]),
        ...plan.pitWall.map((p) => [p.x, p.y, 4]),
        ...(plan.tents ?? []).map((p) => [p.x, p.y, 2.2]),
        ...(plan.trucks ?? []).map((p) => [p.x, p.y, 2.5]),
    ];
    const clearOfBuildings = (x, y) => buildings.every(([bx, by, r]) => Math.hypot(x - bx, y - by) > r);
    /** A post at (px, py) films the road at (x, y) only when no building stands in between. */
    const clearLine = (px, py, x, y) => {
        const { gantry } = plan;
        if (Math.hypot(px - gantry.x, py - gantry.y) <= gantry.span / 2 + 5) return false;
        const steps = Math.ceil(Math.hypot(px - x, py - y) / 2);
        for (let k = 0; k <= steps; k++) {
            if (!clearOfBuildings(x + ((px - x) * k) / steps, y + ((py - y) * k) / steps)) return false;
        }
        return true;
    };
    return clearLine;
}
