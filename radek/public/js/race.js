import { CELL, drawTrack, pixelRatio, trackBox } from './track.js';
import { CAR_COLORS, drawCar } from './replay.js';
import { opponentPosition, startPlayer, startPosition, stepPlayer } from './race-physics.js';

const root = document.querySelector('[data-race]');
const desktop = matchMedia('(min-width: 1024px)');
if (desktop.matches) setupRace();
else desktop.addEventListener('change', setupRace, { once: true });

function setupRace() {
    const { track, opponent, physics } = JSON.parse(document.getElementById('race-data').textContent);
    const canvas = root.querySelector('[data-race-canvas]');
    const play = root.querySelector('[data-race-play]');
    const reset = root.querySelector('[data-race-reset]');
    const result = root.querySelector('[data-race-result]');
    const lights = root.querySelector('[data-race-lights]');
    const playerReadout = root.querySelector('[data-player]');
    const opponentReadout = root.querySelector('[data-opponent]');
    const box = trackBox(track);
    const scale = pixelRatio();
    const background = drawTrack(track, box, scale);
    const start = startPosition(track);
    const keys = new Set();
    const arrows = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'];
    const stepsPerSecond = 30;
    const stepDuration = 1000 / stepsPerSecond;
    const launchDelay = 3 * stepsPerSecond;
    let countdown = launchDelay;
    let player = startPlayer(track);
    let elapsed = 0;
    let completed = false;
    let animation = null;
    let previousFrame = null;
    let remainder = 0;

    canvas.width = background.width;
    canvas.height = background.height;
    const context = canvas.getContext('2d');

    function showLights() {
        lights.hidden = countdown === 0;
        lights.dataset.stage = String(3 - Math.ceil(countdown / stepsPerSecond));
    }

    function draw() {
        const ghost = opponentPosition(opponent, start, elapsed, physics.path_every);
        context.setTransform(1, 0, 0, 1, 0, 0);
        context.drawImage(background, 0, 0);
        context.setTransform(scale, 0, 0, scale, -box.x * CELL * scale, -box.y * CELL * scale);
        drawCar(context, ghost.x * CELL, ghost.y * CELL, ghost.angle, CAR_COLORS.best, true);
        drawCar(context, player.x * CELL, player.y * CELL, player.angle, CAR_COLORS.car, true);
        playerReadout.textContent = player.steps;
        opponentReadout.textContent = completed && opponent.finished ? opponent.steps : Math.min(opponent.steps, elapsed);
    }

    function pause() {
        if (animation === null) return;
        cancelAnimationFrame(animation);
        animation = null;
        previousFrame = null;
        remainder = 0;
        keys.clear();
        play.textContent = 'Pokračovat';
        result.textContent = 'Závod je pozastavený.';
    }

    function outcome() {
        if (player.status === 'crashed') return 'Vyjel jsi z trati.';
        if (player.status === 'timed-out') return 'Čas vypršel.';
        if (!opponent.finished || player.steps < opponent.steps) return 'Vyhrál jsi!';
        if (player.steps === opponent.steps) return 'Remíza.';
        return 'Vyhrála AI.';
    }

    function frame(timestamp) {
        if (previousFrame !== null) remainder += Math.min(timestamp - previousFrame, 100);
        previousFrame = timestamp;
        while (remainder >= stepDuration) {
            remainder -= stepDuration;
            if (countdown > 0) {
                countdown--;
                showLights();
                if (countdown === 0) result.textContent = 'Start!';
                continue;
            }

            elapsed++;
            stepPlayer(player, track, physics,
                Number(keys.has('ArrowRight')) - Number(keys.has('ArrowLeft')),
                Number(keys.has('ArrowUp')) - Number(keys.has('ArrowDown')));
            if (player.status !== 'driving') {
                completed = true;
                animation = null;
                keys.clear();
                play.disabled = true;
                result.textContent = outcome();
                draw();
                return;
            }
        }
        draw();
        animation = requestAnimationFrame(frame);
    }

    play.addEventListener('pointerdown', (event) => {
        if (animation !== null) event.preventDefault();
    });
    play.addEventListener('click', () => {
        if (animation !== null) {
            pause();
            return;
        }
        canvas.focus({ preventScroll: true });
        play.textContent = 'Pozastavit';
        reset.disabled = false;
        result.textContent = countdown > 0 ? 'Připrav se na start.' : '';
        showLights();
        animation = requestAnimationFrame(frame);
    });
    reset.addEventListener('click', () => {
        pause();
        player = startPlayer(track);
        completed = false;
        elapsed = remainder = 0;
        countdown = launchDelay;
        lights.hidden = true;
        previousFrame = null;
        play.textContent = 'Start';
        play.disabled = false;
        reset.disabled = true;
        result.textContent = '';
        draw();
        play.focus();
    });
    canvas.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            pause();
        } else if (arrows.includes(event.key) && animation !== null) {
            event.preventDefault();
            keys.add(event.key);
        }
    });
    canvas.addEventListener('keyup', (event) => keys.delete(event.key));
    canvas.addEventListener('blur', pause);
    desktop.addEventListener('change', pause);
    window.addEventListener('blur', pause);
    document.addEventListener('visibilitychange', () => { if (document.hidden) pause(); });
    draw();
}
