import assert from 'node:assert/strict';
import { test } from 'node:test';
import { planScenery, SIZES } from '../../public/js/scenery-plan.js';

/** Build a grid from a predicate; 'F' marks the finish, everything road-ish counts as road. */
function makeTrack(width, height, road, start) {
    let cells = '';
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const value = road(x, y);
            cells += value === 'F' ? 'F' : value && value !== '.' ? '#' : '.';
        }
    }
    return { width, height, cells, ...start };
}

test('gantry span stays within the road when the start road touches the grid edge', () => {
    // A vertical road strip at the right edge (x = 37..39) and a second strip at the left edge
    // (x = 0..2), both spanning rows 5..25. The start is at the right edge facing along -y, so
    // "across" points in +x: stepping past x = 39 used to wrap to column 0 of the next row and
    // count that strip as a continuation of the road, inflating the span.
    const width = 40, height = 30;
    const track = makeTrack(width, height, (x, y) => {
        const inRows = y >= 5 && y <= 25;
        if (inRows && x >= 37) return x === 39 ? 'F' : '#';
        return inRows && x <= 2 ? '#' : '.';
    }, { start_x: 39, start_y: 15, start_angle: -Math.PI / 2 });

    const { gantry } = planScenery(track);
    const roadWidth = 3; // columns 37, 38, 39
    assert.ok(Number.isFinite(gantry.span), `non-finite gantry span ${gantry.span}`);
    assert.ok(gantry.span <= roadWidth + 1, `gantry span ${gantry.span} exceeds road width ${roadWidth} + 1`);
});

test('hairpin never places two props of one row closer than 0.95 * spacing', () => {
    // Two parallel legs joined into a U at the right end, with the finish on the bottom leg.
    // Spots from the two legs can fall into the same row run; without the fixed guard a prop
    // could be placed almost on top of an earlier one from the other leg.
    const width = 160, height = 100;
    const track = makeTrack(width, height, (x, y) => {
        const r = Math.hypot(x - 110, y - 50);
        if (x >= 110) return r >= 9 && r <= 15 ? '#' : '.';
        return x >= 20 && ((y >= 35 && y <= 41) || (y >= 59 && y <= 65)) ? (x <= 22 && y >= 59 ? 'F' : '#') : '.';
    }, { start_x: 24, start_y: 38, start_angle: 0 });

    const plan = planScenery(track);
    // The lists filled by row(): spacing is the along-road size of each prop.
    // Hard-coded from SIZES in public/js/scenery-plan.js (SIZES.tyres[0] ... SIZES.crowd[0]).
    const rows = [
        ['tyres', SIZES.tyres[0]],
        ['foam', SIZES.foam[0]],
        ['fences', SIZES.fence[0]],
        ['boards', SIZES.board[0]],
        ['crowd', SIZES.crowd[0]],
    ];
    for (const [kind, spacing] of rows) {
        const list = plan[kind];
        const min = spacing * 0.95;
        for (let i = 0; i < list.length; i++) {
            for (let j = i + 1; j < list.length; j++) {
                const d = Math.hypot(list[i].x - list[j].x, list[i].y - list[j].y);
                assert.ok(d >= min - 1e-9, `${kind}: spots ${i} and ${j} only ${d.toFixed(3)} apart, need >= ${min}`);
            }
        }
    }
});
