// The TV director: where the trackside cameras stand and when the picture cuts to another one.
// Pure math on plain {x, y, z} points (meters), so it runs the same in the browser and in tests.
//
// A broadcast holds one camera for a long stretch: the car comes towards it, passes and drives
// away, and only then the picture cuts to the next camera further on. Cutting to the nearest post
// every second (what this replaced) made the picture jump and gave the eye nothing to follow.

/** Road distance between two cameras, in cells (a cell is 2 m). */
export const POST_SPACING = 40;
/** How far past the road edge a camera stands, in cells, and how high, in meters. */
export const POST_SETBACK = 6;
export const POST_HEIGHT = 7;

/** Shortest shot in seconds. A cut sooner than this only happens when the view is lost. */
export const MIN_HOLD = 3.5;
/** A camera that cannot see the car this long cuts away (short blocks like a tree are ridden out). */
export const BLOCK_GRACE = 0.4;
/** Beyond this distance (m) the car is too small even zoomed in. */
export const MAX_RANGE = 150;
/** Once the car drives away from the camera and is this far (m), the next camera takes over. */
export const LEAVE_RANGE = 55;

/**
 * Plans the camera posts along a car's path [[x, y, angle], ...] (grid cells). A post goes up
 * every POST_SPACING cells of road, on the outside of the bend there (the side the road turns
 * away from), so it looks into the corner and sees the car longest. `canFilm(px, py, x, y)` says
 * whether a post at (px, py) is allowed and sees the road at (x, y); `ground(px, py, h)` turns a
 * grid point into a world point h meters above the ground.
 */
export function planPosts(path, { isDrivable, canFilm, ground, urban = false }) {
    const posts = [];
    if (!path || path.length < 2) return posts;
    const spacing = urban ? 10 : POST_SPACING;
    const setback = urban ? 1 : POST_SETBACK;
    let travelled = spacing / 2; // the first camera a little after the start
    for (let k = 1; k < path.length; k++) {
        travelled += Math.hypot(path[k][0] - path[k - 1][0], path[k][1] - path[k - 1][1]);
        if (travelled < spacing) continue;
        const [x, y, angle] = path[k];
        // Turn of the road around here: positive turns towards +side 1.
        const ahead = path[Math.min(path.length - 1, k + 12)][2];
        const behind = path[Math.max(0, k - 12)][2];
        const turn = Math.atan2(Math.sin(ahead - behind), Math.cos(ahead - behind));
        const outside = turn > 0 ? -1 : 1;
        for (const side of [outside, -outside]) {
            const nx = -Math.sin(angle) * side, ny = Math.cos(angle) * side;
            let d = 1;
            while (d < 14 && isDrivable(x + nx * d, y + ny * d)) d++;
            const px = x + nx * (d + setback), py = y + ny * (d + setback);
            if (canFilm(px, py, x, y)) {
                posts.push(ground(px, py, POST_HEIGHT));
                travelled = 0;
                break;
            }
        }
    }
    return posts;
}

const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y, a.z - b.z);

/**
 * The cutting decision. `sees(post, car)` says whether a post has a clear view of the car.
 * Call `update(car, forward, now)` every frame with the car's world position, its heading as a
 * world vector {x, z} and the time in seconds; it returns the post to film from (or null), and
 * whether that is a fresh cut, so the camera can jump instead of easing.
 */
export function createDirector(posts, sees, { urban = false } = {}) {
    let post = null;
    let since = 0;        // when the current shot started
    let blockedSince = null;

    const ahead = (p, car, forward) => (p.x - car.x) * forward.x + (p.z - car.z) * forward.z;

    /**
     * The camera to cut to: the nearest one in range the car is driving towards, else the nearest
     * in range, else null. Only cameras with a clear view count; the check runs nearest first and
     * stops at the first hit, so a long circuit with many posts stays cheap.
     */
    function choose(car, forward, except) {
        const ranked = posts
            .filter((p) => p !== except)
            .map((p) => ({ p, d: distance(p, car), behind: ahead(p, car, forward) <= 0 }))
            .filter(({ d }) => d <= MAX_RANGE)
            // A camera ahead films the car coming and going; one behind only sees it leave.
            .sort((a, b) => (a.behind - b.behind) || (a.d - b.d));
        return ranked.find(({ p }) => sees(p, car))?.p ?? null;
    }

    let retryAt = -Infinity; // when no camera could take the car, the next look is a little later

    function update(car, forward, now) {
        if (!post) {
            if (now < retryAt) return { post: null, cut: false };
            post = choose(car, forward, null);
            since = now;
            blockedSince = null;
            if (!post) retryAt = now + BLOCK_GRACE;
            return { post, cut: post !== null };
        }

        const visible = sees(post, car);
        if (visible) blockedSince = null;
        else blockedSince ??= now;

        const d = distance(post, car);
        const held = now - since >= MIN_HOLD;
        const lost = (blockedSince !== null && (urban || now - blockedSince >= BLOCK_GRACE)) || d > MAX_RANGE;
        const leaving = held && d > LEAVE_RANGE && ahead(post, car, forward) < 0;

        if ((lost || leaving) && (!visible || now >= retryAt)) {
            const next = choose(car, forward, post);
            if (next) {
                post = next;
                since = now;
                blockedSince = null;
                return { post, cut: true };
            }
            retryAt = now + BLOCK_GRACE;
            if (!visible) {
                post = null;
                return { post, cut: true };
            }
        }
        return { post, cut: false };
    }

    /** Forget the current shot, so the next update picks afresh (new cars, camera switched back). */
    function reset() {
        post = null;
        retryAt = -Infinity;
    }

    return { update, reset };
}

/**
 * Which car the broadcast follows. A car that stopped (crashed or finished) is kept for a
 * couple of seconds so the moment is seen, then the picture moves on to the car furthest
 * along the road. A car still racing is kept until the next camera cut, and then the
 * broadcast cycles to the next racing car, like a real director.
 *
 * `cars[i].progress` is 0 to 1 along the car's own path; a car that ran its whole path is
 * further along than one that stopped halfway, even if the stopped one ran a shorter road.
 * `cut` says the camera just cut; `heldSeconds` how long the current car has been followed.
 */
export function pickFocus({ cars, frame, focus, heldSeconds, cut, stoppedSeconds }) {
    if (!cars.length) return focus;
    if (!cars[focus]) return 0;
    const racing = (i) => frame < cars[i].path.length - 1;
    const racingCars = cars.map((_, i) => i).filter(racing);

    // The followed car just stopped: show the crash or finish for a moment, even if it was the last car out.
    if (!racing(focus) && stoppedSeconds < 2.5) return focus;

    if (racingCars.length === 0) {
        // Nobody is driving: the winner (the finished car with the fewest path points, the
        // first over the line), else the last focused car.
        const finished = cars
            .map((car, i) => ({ car, i }))
            .filter(({ car }) => car.finished || car.outcome === 'finished');
        const winner = finished.sort((a, b) => a.car.path.length - b.car.path.length)[0];
        return winner ? winner.i : focus;
    }

    if (!racing(focus)) {
        // The followed car stopped a while ago: move on to the racing car furthest along the road.
        return racingCars.reduce((a, b) => (distanceAlong(b, cars, frame) > distanceAlong(a, cars, frame) ? b : a));
    }

    // Still racing: hold unless the camera just cut and the shot is long enough.
    if (!cut || heldSeconds < MIN_HOLD) return focus;
    for (let step = 1; step <= cars.length; step++) {
        const i = (focus + step) % cars.length;
        if (racing(i)) return i;
    }
    return focus; // focus was the only racing car
}

/** How far along the road a racing car is, in path points. */
function distanceAlong(i, cars, frame) {
    return cars[i].progress * Math.min(1, frame / (cars[i].path.length - 1));
}
