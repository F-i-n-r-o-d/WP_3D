import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createPolling } from '../../public/js/run-polling.js';

for (const outcome of ['success', 'failure']) {
    test(`restarting training ignores a late ${outcome} from the previous poll`, async () => {
        const pending = new Set();
        const timers = {
            setTimeout(fn) { pending.add(fn); return fn; },
            clearTimeout(fn) { pending.delete(fn); },
        };
        function fire() {
            const [fn] = pending;
            pending.delete(fn);
            return fn();
        }
        const old = Promise.withResolvers();
        const body = { training: true, generations: [7] };
        const results = [old.promise, Promise.resolve(body)];
        const seen = [];
        const start = createPolling(() => results.shift(), data => seen.push(...data.generations), assert.fail, timers);
        start();
        const first = fire();
        start();
        await fire();
        if (outcome === 'success') old.resolve(body);
        else old.reject(new Error('offline'));
        await first;
        assert.deepEqual(seen, [7]);
        assert.equal(pending.size, 1);
    });
}
