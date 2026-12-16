import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { bendRatio, planScenery, SIZES } from '../../public/js/scenery-plan.js';

const WIDTH = 160;
const HEIGHT = 100;
const SIZE_OF = {
    stands: SIZES.stand,
    pitWall: SIZES.pitWall,
    tyres: SIZES.tyres,
    foam: SIZES.foam,
    fences: SIZES.fence,
    cones: SIZES.cone,
    posts: SIZES.post,
    flags: SIZES.flag,
    boards: SIZES.board,
    crowd: SIZES.crowd,
    tents: SIZES.tent,
    trucks: SIZES.truck,
};

/** A track from a function that says which cells are road; the finish is a column at x = 140. */
function makeTrack(isRoad, start) {
    let cells = '';
    for (let y = 0; y < HEIGHT; y++) {
        for (let x = 0; x < WIDTH; x++) cells += isRoad(x, y) ? (x >= 140 ? 'F' : '#') : '.';
    }
    return { width: WIDTH, height: HEIGHT, cells, ...start };
}

const straight = makeTrack((x, y) => x >= 10 && x <= 140 && y >= 47 && y <= 53, { start_x: 14, start_y: 50, start_angle: 0 });

// A hairpin: along y = 38 to the right, round a half circle centred at (110, 50), back along y = 62.
const uTurn = makeTrack((x, y) => {
    const r = Math.hypot(x - 110, y - 50);
    if (x >= 110) return r >= 9 && r <= 15;
    return x >= 20 && ((y >= 35 && y <= 41) || (y >= 59 && y <= 65));
}, { start_x: 24, start_y: 38, start_angle: 0 });
// The finish of the U-turn is at the end of the bottom leg, not at x = 140.
uTurn.cells = uTurn.cells.replaceAll('F', '#');
uTurn.cells = uTurn.cells.split('').map((c, i) => (c === '#' && i % WIDTH <= 22 && Math.floor(i / WIDTH) >= 60 ? 'F' : c)).join('');

function presets() {
    // The preset list is PHP (database/data/tracks/presets.php); PHP is installed wherever the app runs.
    const file = new URL('../../database/data/tracks/presets.php', import.meta.url).pathname;
    const list = Object.values(JSON.parse(execFileSync('php', ['-r', `echo json_encode(require '${file}');`], { encoding: 'utf8' })));
    return list.map((p) => ({
        name: p.file,
        track: {
            width: WIDTH, height: HEIGHT, start_x: p.start_x, start_y: p.start_y, start_angle: p.start_angle,
            cells: readFileSync(new URL(`../../database/data/tracks/${p.file}`, import.meta.url), 'utf8').replace(/\s/g, ''),
        },
    }));
}

function circuits() {
    const list = JSON.parse(readFileSync(new URL('../../database/data/tracks/circuits.json', import.meta.url), 'utf8'));
    return Object.values(list).map((c) => {
        const rows = readFileSync(new URL(`../../database/data/tracks/${c.file}`, import.meta.url), 'utf8').trim().split(/\r?\n/);
        return {
            name: c.file,
            track: { ...c, width: rows[0].length, height: rows.length, cells: rows.join('').replace(/[UDX]/g, '#') },
        };
    });
}

/** Every cell a prop covers, sampled like the planner does. */
function coveredCells(item, [along, across]) {
    const out = [];
    const tx = -item.ny, ty = item.nx;
    for (let u = -along / 2 + 0.25; u <= along / 2 - 0.25 + 1e-6; u += 0.5) {
        for (let v = -across / 2 + 0.25; v <= Math.max(across / 2 - 0.25, -across / 2 + 0.25) + 1e-6; v += 0.5) {
            out.push([Math.floor(item.x + tx * u + item.nx * v), Math.floor(item.y + ty * u + item.ny * v)]);
        }
    }
    return out;
}

test('a straight road measures about 1, the outside of a bend less and the apex more', () => {
    // The top edge of the straight road is the line y = 47.
    assert.ok(Math.abs(bendRatio(straight, 70, 47, 0, -1) - 1) < 0.15);
    // On the hairpin, 60° up from its middle: outside edge at radius 15.5, apex at 8.5.
    const [dx, dy] = [Math.cos(-Math.PI / 3), Math.sin(-Math.PI / 3)];
    assert.ok(bendRatio(uTurn, 110 + 15.5 * dx, 50 + 15.5 * dy, dx, dy) < 0.85);
    assert.ok(bendRatio(uTurn, 110 + 8.5 * dx, 50 + 8.5 * dy, -dx, -dy) > 1.2);
});

test('a straight gets fences, and bend props only around its two ends', () => {
    const plan = planScenery(straight);
    const middle = (p) => p.x > 30 && p.x < 120;
    assert.ok(plan.fences.length > 10);
    assert.equal(plan.kerbs.length, 0);
    assert.equal([...plan.tyres, ...plan.foam].filter(middle).length, 0);
});

test('a hairpin gets barriers on the outside and kerbs on the inside', () => {
    const plan = planScenery(uTurn);
    const radius = (p) => Math.hypot(p.x - 110, p.y - 50);
    const bend = [...plan.tyres, ...plan.foam].filter((p) => p.x > 112);
    assert.ok(bend.length > 4);
    assert.ok(bend.every((p) => radius(p) > 15));
    const kerbs = plan.kerbs.filter((p) => p.x > 112);
    assert.ok(kerbs.length > 2);
    assert.ok(kerbs.every((p) => radius(p) < 10));
});

test('on every preset and circuit no prop stands on the road, on water or on another prop', () => {
    for (const { name, track } of [...presets(), ...circuits()]) {
        const plan = planScenery(track);
        const owner = new Map();
        for (const [kind, size] of Object.entries(SIZE_OF)) {
            plan[kind].forEach((item, k) => {
                for (const [x, y] of coveredCells(item, size)) {
                    assert.equal(track.cells[y * track.width + x], '.', `${name}: ${kind} on ${track.cells[y * track.width + x]} at ${x},${y}`);
                    const key = y * track.width + x;
                    const other = owner.get(key);
                    assert.ok(!other || other.startsWith(`${kind}:`), `${name}: ${kind} overlaps ${other} at ${x},${y}`);
                    owner.set(key, `${kind}:${k}`);
                }
            });
        }
        assert.ok(plan.stands.length >= 1, `${name}: no grandstand`);
        assert.ok(plan.pitWall.length >= 3, `${name}: no pit wall`);
    }
});

test('Suzuka keeps the same cones, marshal posts and flags on every visit', () => {
    const { track } = circuits().find(({ name }) => name === 'suzuka.txt');
    const plan = planScenery(track);
    const again = planScenery(track);

    for (const kind of ['cones', 'posts', 'flags', 'boards', 'crowd', 'tents', 'trucks']) {
        assert.ok(plan[kind].length > 0, `suzuka: no ${kind}`);
        assert.deepEqual(plan[kind], again[kind]);
    }
});

test('a straight road gets sponsor boards and crowds', () => {
    const plan = planScenery(straight);
    assert.ok(plan.boards.length > 10, `only ${plan.boards.length} boards`);
    assert.ok(plan.crowd.length > 5, `only ${plan.crowd.length} crowd spots`);
});

test('every circuit gets at least one board and one crowd spot', () => {
    for (const { name, track } of circuits()) {
        const plan = planScenery(track);
        assert.ok(plan.boards.length >= 1, `${name}: no boards (crowd ${plan.crowd.length})`);
        assert.ok(plan.crowd.length >= 1, `${name}: no crowd (boards ${plan.boards.length})`);
    }
});
