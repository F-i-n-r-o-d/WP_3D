// The server records one path point every "every" simulation steps.
export function playbackFrame(elapsed, stepsPerSecond, every, mode, last) {
    const speed = mode === 'training' ? 2 : 1;
    return Math.min(last, Math.max(0, elapsed) * stepsPerSecond * speed / every);
}
