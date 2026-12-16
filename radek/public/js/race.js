import { CELL, drawTrack, pixelRatio, trackBox } from './track.js';
import { drawCar } from './replay.js';
import { opponentPosition, startPlayer, startPosition, stepPlayer } from './race-physics.js';

// The two cars of the duel; the same two colours mark their clocks in the page (.duel-car).
const PAINT = { me: '#FFFFFF', ai: '#4CC9F0' };

const root = document.querySelector('[data-race]');
const desktop = matchMedia('(min-width: 1024px)');
if (desktop.matches) setupRace();
else desktop.addEventListener('change', setupRace, { once: true });

function setupRace() {
    const { track, opponent, physics, lapsUrl } = JSON.parse(document.getElementById('race-data').textContent);
    const canvas = root.querySelector('[data-race-canvas]');
    const play = root.querySelector('[data-race-play]');
    const reset = root.querySelector('[data-race-reset]');
    const result = root.querySelector('[data-race-result]');
    const lights = root.querySelector('[data-race-lights]');
    const playerReadout = root.querySelector('[data-player]');
    const opponentReadout = root.querySelector('[data-opponent]');
    const box = trackBox(track);
    const scale = pixelRatio();
    const background = drawTrack(track, box, scale, { grass: false });
    const start = startPosition(track);
    const keys = new Set();
    const arrows = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'];
    const stepsPerSecond = physics.steps_per_second;
    const stepDuration = 1000 / stepsPerSecond;
    const launchDelay = 3 * stepsPerSecond;
    let countdown = launchDelay;
    let player = startPlayer(track);
    let elapsed = 0;
    let completed = false;
    let animation = null;
    let previousFrame = null;
    let remainder = 0;
    let inputs = ''; // one key code per step, sent to the server when the lap ends (LapCheck.php)
    let greenSteps = 0; // how long the green light stays on after the start

    canvas.width = background.width;
    canvas.height = background.height;
    const context = canvas.getContext('2d');

    /** Simulation steps as the time on the clock: 372 steps at 30 per second is "12,40 s". */
    function seconds(steps) {
        return `${(steps / stepsPerSecond).toFixed(2).replace('.', ',')} s`;
    }

    function showLights() {
        lights.hidden = countdown === 0 && greenSteps === 0;
        lights.dataset.stage = countdown === 0 ? 'go' : String(3 - Math.ceil(countdown / stepsPerSecond));
    }

    function draw() {
        const ghost = opponentPosition(opponent, start, elapsed, physics.path_every);
        context.setTransform(1, 0, 0, 1, 0, 0);
        context.clearRect(0, 0, canvas.width, canvas.height);
        context.drawImage(background, 0, 0);
        context.setTransform(scale, 0, 0, scale, -box.x * CELL * scale, -box.y * CELL * scale);
        drawCar(context, ghost.x * CELL, ghost.y * CELL, ghost.angle, PAINT.ai, true);
        drawCar(context, player.x * CELL, player.y * CELL, player.angle, PAINT.me, true);
        playerReadout.textContent = seconds(player.steps);
        // The AI clock runs with the race. Its final time is in the result text, not here.
        opponentReadout.textContent = seconds(Math.min(opponent.steps, elapsed));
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
        const ai = opponent.finished ? ` AI dojela za ${seconds(opponent.steps)}.` : ' AI do cíle nedojela.';
        if (!opponent.finished || player.steps < opponent.steps) return `Vyhrál jsi!${ai}`;
        if (player.steps === opponent.steps) return `Remíza.${ai}`;
        return `Vyhrála AI.${ai}`;
    }

    async function sendLap() {
        const sent = inputs;
        result.textContent = `${outcome()} Server ověřuje tvoje kolo…`;
        try {
            const response = await fetch(lapsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ inputs: sent }),
            });
            const body = await response.json();
            if (sent !== inputs) return; // restarted meanwhile
            if (response.ok) {
                const best = body.personal_best < body.steps ? ` Tvůj rekord je ${seconds(body.personal_best)}.` : ' Nový osobní rekord!';
                result.textContent = `${outcome()} Ověřeno: ${seconds(body.steps)}, ${body.place}. místo mezi řidiči.${best}`;
            } else {
                result.textContent = `${outcome()} ${body.message ?? 'Kolo se nepodařilo ověřit.'}`;
            }
        } catch {
            if (sent === inputs) result.textContent = `${outcome()} Kolo se nepodařilo odeslat.`;
        }
    }

    function frame(timestamp) {
        if (previousFrame !== null) remainder += Math.min(timestamp - previousFrame, 100);
        previousFrame = timestamp;
        while (remainder >= stepDuration) {
            remainder -= stepDuration;
            if (countdown > 0) {
                countdown--;
                if (countdown === 0) {
                    greenSteps = stepsPerSecond;
                    result.textContent = 'Start!';
                }
                showLights();
                continue;
            }
            if (greenSteps > 0) {
                greenSteps--;
                showLights();
            }

            elapsed++;
            const steer = Number(keys.has('ArrowRight')) - Number(keys.has('ArrowLeft'));
            const throttle = Number(keys.has('ArrowUp')) - Number(keys.has('ArrowDown'));
            inputs += String((steer + 1) * 3 + (throttle + 1));
            stepPlayer(player, track, physics, steer, throttle);
            if (player.status !== 'driving') {
                completed = true;
                animation = null;
                keys.clear();
                greenSteps = 0;
                showLights();
                play.disabled = true;
                play.textContent = 'Dojeto';
                result.textContent = outcome();
                draw();
                if (player.status === 'finished') sendLap();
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
        elapsed = remainder = greenSteps = 0;
        inputs = '';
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
