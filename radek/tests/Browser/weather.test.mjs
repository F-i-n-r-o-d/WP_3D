import assert from 'node:assert/strict';
import { test } from 'node:test';
import { FOG_LOOK, WEATHERS, WEATHER_LABELS, skyTint, weatherFor } from '../../public/js/weather3d.js';

test('weatherFor is deterministic for the same seed and track', () => {
    const a = weatherFor(42, 'track-abc');
    const b = weatherFor(42, 'track-abc');
    assert.equal(a, b);
});

test('weatherFor returns only known weather values', () => {
    for (let seed = 1; seed <= 60; seed++) {
        assert.ok(WEATHERS.includes(weatherFor(seed, 'track-abc')), `unexpected weather for seed ${seed}`);
    }
});

test('weatherFor spreads across all four kinds over seeds 1..60', () => {
    const kinds = new Set();
    for (let seed = 1; seed <= 60; seed++) {
        kinds.add(weatherFor(seed, 'track-abc'));
    }
    assert.deepEqual([...kinds].sort(), [...WEATHERS].sort());
});

test('fog is a known weather with a Czech label', () => {
    assert.ok(WEATHERS.includes('fog'));
    assert.equal(WEATHER_LABELS.fog, 'Mlha');
});

test('fog look stays light: near keeps the car crisp, far hides distant hills', () => {
    assert.ok(FOG_LOOK.near < FOG_LOOK.far);
    assert.ok(FOG_LOOK.near >= 25);
});

test('skyTint leaves the sun sky unchanged and tints the rest', () => {
    assert.equal(skyTint('sun'), null);
    assert.equal(skyTint('rain'), 0x8a949c);
    assert.equal(skyTint('snow'), 0xb8c0c6);
    assert.equal(skyTint('fog'), 0xc9cfd4);
});
