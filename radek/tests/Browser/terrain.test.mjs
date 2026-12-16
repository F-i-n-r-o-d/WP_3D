import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildTerrain, groundColor, MARGIN, THEMES } from '../../public/js/terrain.js';

const WIDTH = 160;
const HEIGHT = 100;

/** A straight road along y = 47..53 with a lake under its middle (a bridge there). */
function track() {
    let cells = '';
    for (let y = 0; y < HEIGHT; y++) {
        for (let x = 0; x < WIDTH; x++) {
            const lake = Math.hypot(x - 80, y - 50) <= 9;
            const road = x >= 10 && x <= 140 && y >= 47 && y <= 53;
            cells += road ? (lake ? 'b' : x >= 138 ? 'F' : '#') : lake ? 'w' : '.';
        }
    }
    return { width: WIDTH, height: HEIGHT, cells };
}

test('the same track always gets the same landscape', () => {
    const a = buildTerrain(track(), 'alpine'), b = buildTerrain(track(), 'alpine');
    assert.deepEqual(a.heights, b.heights);
    assert.equal(a.trees.length, b.trees.length);
});

test('the road is level across its width, so a car never sits tilted sideways', () => {
    const terrain = buildTerrain(track(), 'snow');
    for (let x = 12; x < 138; x += 7) {
        const left = terrain.at(x, 47.5), right = terrain.at(x, 53.5);
        // The road's own waves are 140 m long, so over 12 m across it the height barely changes.
        assert.ok(Math.abs(left - right) < 1.2, `x = ${x}: ${left} vs ${right}`);
    }
});

test('a lake lies below the bridge that crosses it', () => {
    const terrain = buildTerrain(track(), 'canyon');
    assert.ok(terrain.at(80.5, 43.5) < terrain.at(80.5, 50.5) - 0.5);
});

test('trees grow away from the road and its trackside props', () => {
    for (const name of Object.keys(THEMES)) {
        const terrain = buildTerrain(track(), name);
        for (const tree of terrain.trees) {
            // Distance from the tree to the road rectangle x 10..141, y 47..54.
            const dx = Math.max(10 - tree.x, 0, tree.x - 141), dy = Math.max(47 - tree.y, 0, tree.y - 54);
            assert.ok(Math.hypot(dx, dy) > 12, `${name}: tree at ${tree.x}, ${tree.y}`);
        }
    }
});

test('every theme gives a real ground colour everywhere', () => {
    // Snow lines of ±Infinity once made every colour NaN, which three.js draws black.
    for (const name of Object.keys(THEMES)) {
        const terrain = buildTerrain(track(), name);
        for (let j = 0; j < terrain.rows; j += 17) {
            for (let i = 0; i < terrain.cols; i += 17) {
                const color = groundColor(terrain, i, j);
                assert.ok(color.every((c) => Number.isFinite(c) && c >= 0 && c <= 1), `${name} at ${i - MARGIN}, ${j - MARGIN}: ${color}`);
            }
        }
    }
});
