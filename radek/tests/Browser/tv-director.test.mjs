import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    BLOCK_GRACE, LEAVE_RANGE, MAX_RANGE, MIN_HOLD, POST_SETBACK, POST_SPACING, createDirector, planPosts,
} from '../../public/js/tv-director.js';

const ground = (px, py, h) => ({ x: px, y: h, z: py, cell: [px, py] });
const straight = Array.from({ length: 301 }, (_, x) => [x, 0, 0]);
const road = (x, y) => Math.abs(y) < 3.5;
const east = { x: 1, z: 0 };
const car = (x) => ({ x, y: 0, z: 0 });
const post = (x, z) => ({ x, y: 7, z });
const always = () => true;

test('cameras stand a long stretch of road apart, well clear of the road', () => {
    const posts = planPosts(straight, { isDrivable: road, canFilm: always, ground });
    assert.ok(posts.length >= 4);
    for (let k = 1; k < posts.length; k++) {
        assert.ok(Math.abs(posts[k].x - posts[k - 1].x - POST_SPACING) <= 2);
    }
    posts.forEach((p) => assert.ok(Math.abs(p.z) >= 3.5 + POST_SETBACK - 1));
});

test('in a bend the camera stands on the outside, and on the inside when the outside is blocked', () => {
    // A left-hand arc (angle grows) around (0, 0) with radius 40.
    const arc = Array.from({ length: 200 }, (_, k) => {
        const t = k / 40;
        return [40 * Math.sin(t), 40 - 40 * Math.cos(t), t];
    });
    const radius = (p) => Math.hypot(p.cell[0], p.cell[1] - 40);
    planPosts(arc, { isDrivable: (x, y) => Math.abs(Math.hypot(x, y - 40) - 40) < 3.5, canFilm: always, ground })
        .forEach((p) => assert.ok(radius(p) > 43));
    const insideOnly = (px, py) => Math.hypot(px, py - 40) < 40;
    const inside = planPosts(arc, { isDrivable: (x, y) => Math.abs(Math.hypot(x, y - 40) - 40) < 3.5, canFilm: insideOnly, ground });
    assert.ok(inside.length > 0);
    inside.forEach((p) => assert.ok(radius(p) < 37));
});

test('no path, no cameras', () => {
    assert.deepEqual(planPosts([], { isDrivable: road, canFilm: always, ground }), []);
    assert.deepEqual(planPosts([[0, 0, 0]], { isDrivable: road, canFilm: always, ground }), []);
});

test('the first shot is from the nearest camera the car drives towards', () => {
    const behind = post(-5, 10), ahead = post(30, 10);
    const director = createDirector([behind, ahead], always);
    assert.deepEqual(director.update(car(0), east, 0), { post: ahead, cut: true });
});

test('a shot holds while the car passes and only cuts once it drives away', () => {
    const first = post(30, 10), next = post(150, 10);
    const director = createDirector([first, next], always);
    director.update(car(0), east, 0);
    // The car drives past at 30 m/s; just past LEAVE_RANGE but before MIN_HOLD: no cut.
    const early = 30 + LEAVE_RANGE + 2;
    assert.equal(director.update(car(early), east, MIN_HOLD - 0.5).cut, false);
    // Held long enough but still close: no cut.
    const fresh = createDirector([first, next], always);
    fresh.update(car(0), east, 0);
    assert.equal(fresh.update(car(40), east, MIN_HOLD + 1).cut, false);
    // Held long enough and far behind: cut to the next camera.
    assert.deepEqual(director.update(car(early), east, MIN_HOLD + 0.1), { post: next, cut: true });
});

test('a short block is ridden out, a longer one cuts even early', () => {
    const first = post(30, 10), other = post(60, 10);
    let blocked = false;
    const director = createDirector([first, other], (p) => !(blocked && p === first));
    director.update(car(0), east, 0);
    blocked = true;
    assert.equal(director.update(car(1), east, 0.5).cut, false);
    assert.equal(director.update(car(2), east, 0.5 + BLOCK_GRACE / 2).cut, false);
    assert.deepEqual(director.update(car(3), east, 0.5 + BLOCK_GRACE), { post: other, cut: true });
});

test('a car out of range cuts to a camera in range, and stays put when there is none', () => {
    const west = { x: -1, z: 0 };
    const first = post(30, 10), far = post(30 - MAX_RANGE - 40, 10);
    const director = createDirector([first, far], always);
    director.update(car(0), west, 0);
    const gone = 30 - MAX_RANGE - 5;
    assert.deepEqual(director.update(car(gone), west, 1), { post: far, cut: true });

    const alone = createDirector([first], always);
    alone.update(car(0), west, 0);
    assert.deepEqual(alone.update(car(gone), west, 1), { post: first, cut: false });
});

test('with no camera in reach the director waits before looking again', () => {
    let looks = 0;
    const director = createDirector([post(500, 0)], () => { looks++; return true; });
    assert.deepEqual(director.update(car(0), east, 0), { post: null, cut: false });
    director.update(car(0), east, BLOCK_GRACE / 2);
    assert.equal(looks, 0); // out of range: never even checked
    const near = createDirector([post(30, 0)], () => { looks++; return false; });
    near.update(car(0), east, 0);
    near.update(car(0), east, BLOCK_GRACE / 2);
    assert.equal(looks, 1);
    near.update(car(0), east, BLOCK_GRACE);
    assert.equal(looks, 2);
});

test('a blocked last post gives way to an overhead shot until it can see again', () => {
    const only = post(30, 10);
    let visible = true;
    const director = createDirector([only], () => visible);
    assert.equal(director.update(car(0), east, 0).post, only);
    visible = false;
    assert.equal(director.update(car(1), east, 1).post, only);
    assert.deepEqual(director.update(car(2), east, 2), { post: null, cut: true });
    visible = true;
    assert.deepEqual(director.update(car(3), east, 3), { post: only, cut: true });
});

test('street circuits fit posts in narrow verges and cut immediately behind buildings', () => {
    const posts = planPosts(straight, { isDrivable: road, canFilm: (_, y) => Math.abs(y) < 6, ground, urban: true });
    assert.ok(posts.length > 10);
    const director = createDirector(posts, (p, car) => car.x < 1, { urban: true });
    assert.ok(director.update(car(0), east, 0).post);
    assert.deepEqual(director.update(car(1), east, 0.1), { post: null, cut: true });
});
