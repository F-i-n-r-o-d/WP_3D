import assert from 'node:assert/strict';
import { test } from 'node:test';
import { playbackFrame } from '../../public/js/campaign-playback.js';

test('test laps stay in real time even on a long circuit', () => {
    for (const last of [100, 10000]) {
        assert.equal(playbackFrame(1, 30, 4, 'test', last), 7.5);
    }
});

test('training and its tour use twice real time regardless of sampling interval', () => {
    assert.equal(playbackFrame(1, 30, 2, 'training', 100), 30);
    assert.equal(playbackFrame(1, 30, 4, 'training', 10000), 15);
});

test('the first and last samples hold outside the recorded interval', () => {
    for (const mode of ['training', 'test']) {
        assert.equal(playbackFrame(-0.01, 30, 2, mode, 120), 0);
        assert.equal(playbackFrame(60, 30, 2, mode, 120), 120);
    }
});
