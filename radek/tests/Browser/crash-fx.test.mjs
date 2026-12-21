import assert from 'node:assert/strict';
import { test } from 'node:test';
import { crashPose } from '../../public/js/crash-fx.js';

test('crashPose(-1) returns all zeros', () => {
    const pose = crashPose(-1);
    assert.deepEqual(pose, { roll: 0, pitch: 0, lift: 0, slide: 0, flash: 0, smoke: 0, sparks: 0 });
});

test('crashPose(0) has full flash', () => {
    const pose = crashPose(0);
    assert.equal(pose.flash, 1);
});

test('crashPose(5) is settled: no lift/flash/sparks, final roll/slide, smouldering smoke', () => {
    const pose = crashPose(5);
    assert.ok(Math.abs(pose.lift) < 1e-6, `lift should be ~0, got ${pose.lift}`);
    assert.ok(Math.abs(pose.roll - 1.2) < 0.05, `roll should settle near 1.2, got ${pose.roll}`);
    assert.ok(Math.abs(pose.slide - 3.5) < 1e-6, `slide should be ~3.5, got ${pose.slide}`);
    assert.equal(pose.smoke, 0.6);
    assert.equal(pose.sparks, 0);
    assert.equal(pose.flash, 0);
});

test('crashPose is deterministic for repeated calls', () => {
    const ages = [-1, 0, 0.1, 0.3, 0.8, 1.2, 5];
    for (const age of ages) {
        const a = crashPose(age);
        const b = crashPose(age);
        assert.deepEqual(a, b, `pose differs for age ${age}`);
    }
});

test('lift never goes negative over 0..3 s sampled every 0.01', () => {
    for (let age = 0; age <= 3.0001; age += 0.01) {
        const pose = crashPose(age);
        assert.ok(pose.lift >= -1e-9, `lift went negative at age ${age.toFixed(2)}: ${pose.lift}`);
    }
});
