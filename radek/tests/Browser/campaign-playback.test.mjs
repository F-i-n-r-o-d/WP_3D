import assert from 'node:assert/strict';
import { test } from 'node:test';
import { playbackFrame, playbackSeconds } from '../../public/js/campaign-playback.js';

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

test('seeking to a frame and playing from there shows that frame', () => {
    for (const [every, mode] of [[4, 'test'], [2, 'training']]) {
        for (const frame of [0, 37.5, 120]) {
            assert.equal(playbackFrame(playbackSeconds(frame, 30, every, mode), 30, every, mode, 120), frame);
        }
    }
});

test('the end card says when every car left the road and how far the best one got', async () => {
    const { endNote } = await import('../../public/js/campaign-playback.js');
    const note = endNote([
        { outcome: 'crashed', progress: 0.1 },
        { outcome: 'crashed', progress: 0.117 },
        { outcome: 'crashed', progress: 0.05 },
    ]);
    assert.deepEqual(note, { title: 'Všechna auta vyjela z trati', sub: 'Nejdál 12 % kola · konec záznamu' });
});

test('the end card counts finishers in training and test replays alike', async () => {
    const { endNote } = await import('../../public/js/campaign-playback.js');
    assert.equal(endNote([{ finished: true }, { finished: false, crashed: true, progress: 0.4 }]).title, 'Do cíle dojela 1 z 2');
    assert.equal(endNote([{ outcome: 'finished' }]).title, 'Všechna auta dojela');
    assert.equal(endNote([{ outcome: 'stalled', progress: 0.3 }, { outcome: 'crashed', progress: 0.2 }]).title, 'Žádné auto nedojelo');
});
