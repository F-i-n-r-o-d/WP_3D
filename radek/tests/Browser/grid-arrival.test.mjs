import test from 'node:test';
import assert from 'node:assert/strict';
import { gridArrival } from '../../public/js/grid-arrival.js';

test('portraits decelerate into the photo spot and hold the final pose', () => {
    let last = gridArrival(0).offset, speed = Infinity;
    assert.ok(last < 0);
    for (let frame = 1; frame <= 100; frame++) {
        const { offset, smoke } = gridArrival(frame / 100);
        assert.ok(offset >= last && offset - last <= speed + 1e-8);
        assert.ok(smoke >= 0 && smoke <= 1);
        if (frame >= 80) assert.equal(offset, 0);
        speed = offset - last;
        last = offset;
    }
    assert.ok(gridArrival(.45).smoke > .2);
    assert.equal(gridArrival(0).smoke, 0);
    assert.deepEqual(gridArrival(1), { offset: 0, smoke: 0 });
});

test('reduced motion goes straight to the still portrait', () => {
    for (const t of [0, .35, .9, 1]) assert.deepEqual(gridArrival(t, true), { offset: 0, smoke: 0 });
});
