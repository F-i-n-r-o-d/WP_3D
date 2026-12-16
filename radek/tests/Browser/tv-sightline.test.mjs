import assert from 'node:assert/strict';
import { test } from 'node:test';
import { tvSightline } from '../../public/js/tv-sightline.js';

const sees = tvSightline({
    gantry: { x: 0, y: 0, span: 8 },
    posts: [{ x: 70, y: 30 }],
    stands: [{ x: 30, y: 30 }],
    pitWall: [{ x: 40, y: 0 }],
});

test('a TV post sees the car under the gantry but cannot stand inside it', () => {
    assert.equal(sees(-20, 10, 0, 0), true);
    assert.equal(sees(0, 2, 20, 0), false);
});

test('stands and the pit wall still obscure cars behind them', () => {
    assert.equal(sees(10, 30, 50, 30), false);
    assert.equal(sees(40, -10, 40, 10), false);
});

test('a marshal tent blocks the TV shot but leaves adjacent shots clear', () => {
    assert.equal(sees(60, 30, 80, 30), false);
    assert.equal(sees(60, 35, 80, 35), true);
});

test('hospitality tents and team trucks block the TV shot too', () => {
    const blocked = tvSightline({
        gantry: { x: 0, y: 0, span: 8 },
        stands: [],
        pitWall: [],
        tents: [{ x: 100, y: 50 }],
        trucks: [{ x: 100, y: 80 }],
    });
    assert.equal(blocked(90, 50, 110, 50), false);
    assert.equal(blocked(90, 80, 110, 80), false);
    assert.equal(blocked(90, 60, 110, 60), true);
});
