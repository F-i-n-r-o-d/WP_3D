const POLL_MS = 800;
const MAX_ATTEMPTS = 5;

export function createPolling(request, update, disconnected, timers = globalThis) {
    let timer;
    let active;
    return function startPolling() {
        timers.clearTimeout(timer);
        active = poll;
        let failures = 0;
        async function poll() {
            try {
                const body = await request();
                if (active !== poll) return;
                failures = 0;
                update(body);
                if (body.training) timer = timers.setTimeout(poll, POLL_MS);
            } catch {
                if (active !== poll) return;
                if (++failures >= MAX_ATTEMPTS) return disconnected();
                timer = timers.setTimeout(poll, Math.min(1000 * 2 ** (failures - 1), 4000));
            }
        }
        timer = timers.setTimeout(poll, POLL_MS);
    };
}
