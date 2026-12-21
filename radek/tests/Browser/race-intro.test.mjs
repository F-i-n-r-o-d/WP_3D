import { gridArrival } from '../../public/js/grid-arrival.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { photoSpots, introShot, drawPortrait } from '../../public/js/race-intro.js';

const read = file => readFileSync(new URL('../../database/data/tracks/' + file, import.meta.url), 'utf8');
for (const [key, track] of Object.entries(JSON.parse(read('circuits.json')))) {
    test(key + ' has three separate on-road GT portrait sites', () => {
        const grid = read(track.file).trim().split(/\r?\n/);
        const spots = photoSpots[key];
        assert.equal(spots.length, 3);
        for (const [i, [x, y, angle]] of spots.entries()) {
            for (const [a, b] of spots.slice(0, i)) assert.ok(Math.hypot(x - a, y - b) > 20);
            const start = gridArrival(0).offset / 2;
            for (let d = start - 1.4; d <= 1.401; d += .1) {
                const row = grid[Math.floor(y + Math.sin(angle) * d)];
                assert.match(row[Math.floor(x + Math.cos(angle) * d)], /^[#mibs]$/);
            }
        }
    });
}

test('the title, aerial and GT cuts all fit before the 12 second start', () => {
    const cuts = [0, 2.5, 5, 7.25, 9.5, 12];
    for (let i = 0; i < cuts.length - 1; i++) {
        assert.deepEqual(introShot(cuts[i]), { index: i - 1, progress: 0 });
        assert.equal(introShot((cuts[i] + cuts[i + 1]) / 2).progress, 0.5);
    }
    assert.equal(introShot(12), null);
    assert.equal(introShot(13), null);
});

test('drawPortrait paints the passed livery and restores context state', () => {
    const calls = [];
    const ctx = new Proxy({ saved: 0, restored: 0, save() { this.saved++; },
        restore() { this.restored++; }, rotate() {}, beginPath() {}, fill() {},
        roundRect() {} }, { set(target, key, value) {
            if (key === 'fillStyle') calls.push(value);
            target[key] = value;
            return true;
        } });
    drawPortrait(ctx, 0.7, { paint: 0x0aa, accent: 0xff8800 });
    assert.equal(ctx.saved, 1);
    assert.equal(ctx.restored, 1);
    assert.ok(calls.includes('#0000aa'), 'paint');
    assert.ok(calls.includes('#ff8800'), 'accent');
});

test('Nordschleife portraits match the named landmarks shown on air', () => {
    const { landmarks } = JSON.parse(read('circuits.json')).nordschleife;
    ['Flugplatz', 'Exmühle', 'Döttinger Höhe'].forEach((name, i) => {
        const point = landmarks.find(p => p.name === name);
        const [x, y] = photoSpots.nordschleife[i];
        assert.ok(Math.hypot(point.x - x, point.y - y) < 1.5, name);
    });
});
