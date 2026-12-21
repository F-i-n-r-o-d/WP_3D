import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { buildTerrain, bayDistance, THEMES } from '../../public/js/terrain.js';

const read = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('Baku keeps the entire road and mapped buildings above the Caspian', () => {
    const rows = read('database/data/tracks/baku.txt').trim().split(/\r?\n/);
    const track = { circuit: 'baku', cells: rows.join(''), width: rows[0].length, height: rows.length,
        heights: JSON.parse(read('database/data/tracks/baku.heights.json')) };
    const terrain = buildTerrain(track);
    assert.equal(terrain.theme, THEMES.caspian);
    assert.equal(terrain.at(240, 310), -1);
    for (const [y, row] of rows.entries()) {
        for (let x = 0; x < row.length; x++) {
            if (row[x] === '.') continue;
            assert.ok(bayDistance(x, y) < -10);
            assert.ok(Math.abs(terrain.at(x, y) - terrain.roadLevel(x, y)) < .001);
        }
    }
    for (const { p } of JSON.parse(read('public/data/buildings/baku.json')).buildings) {
        for (let i = 0; i < p.length; i += 2) assert.ok(bayDistance(p[i], p[i+1]) < 0);
    }
    for (const { x, y } of [...terrain.trees, ...terrain.bushes, ...terrain.houses]) {
        assert.ok(bayDistance(x, y) < 0);
    }
});
