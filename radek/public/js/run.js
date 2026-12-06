// Run page: draws the track, replays one generation, trains more generations.
// The server computes everything; this script only draws what it gets back.

import { CELL, drawTrack, pixelRatio, trackBox } from './track.js';
import { drawCars } from './replay.js';
import { drawScores } from './score-chart.js';

const data = JSON.parse(document.getElementById('run-data').textContent);
const root = document.querySelector('[data-run]');
const $ = (selector) => root.querySelector(selector);
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

const POINTS_PER_SECOND = 60; // replay speed: path points drawn per second
const HOLD_POINTS = 60;       // hold the end for 1 s, so the finish/crash rings show (they take 24)

const colors = {
    best: '#FFD400', // selected generation in the chart
    bar: '#5F6469',
};

// ---------- Track ----------

const box = trackBox(data.track);
const ratio = pixelRatio();
// The track never changes, so it is drawn once and copied every frame.
const trackImage = drawTrack(data.track, box, ratio);
const canvas = $('[data-canvas]');
canvas.width = trackImage.width;
canvas.height = trackImage.height;
const ctx = canvas.getContext('2d');

// ---------- Replay ----------

let cars = [];      // [{fitness, finished, steps, path: [[x, y, angle], ...]}]
let best = 0;       // index of the best car
let frame = 0;      // position along the paths in points, may be fractional
let lastFrame = 0;
let animation = null;
let lastTime = 0;   // timestamp of the previous animation frame, in milliseconds

function drawFrame() {
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.drawImage(trackImage, 0, 0);
    ctx.setTransform(ratio, 0, 0, ratio, -box.x * CELL * ratio, -box.y * CELL * ratio);

    drawCars(ctx, cars, best, frame, { track: data.track, sensors: data.sensors });
    updateTower();
}

function play() {
    cancelAnimationFrame(animation);
    frame = reduceMotion ? lastFrame : 0;
    lastTime = 0;
    drawFrame();
    if (reduceMotion) return;

    const tick = (time) => {
        // Seconds since the previous frame, capped so a background tab does not jump ahead.
        const dt = lastTime === 0 ? 0 : Math.min((time - lastTime) / 1000, 0.05);
        lastTime = time;
        frame += POINTS_PER_SECOND * dt;
        if (frame > lastFrame + HOLD_POINTS) frame = 0;
        drawFrame();
        animation = requestAnimationFrame(tick);
    };
    animation = requestAnimationFrame(tick);
}

// ---------- Timing tower ----------

const tower = $('[data-tower]');

function buildTower() {
    const ranked = cars.map((car, i) => ({ car, i })).sort((a, b) => b.car.fitness - a.car.fitness);
    tower.innerHTML = '';
    ranked.forEach(({ i }, position) => {
        const li = document.createElement('li');
        li.dataset.car = i;
        li.classList.toggle('is-best', i === best);
        li.innerHTML = `<span class="pos">${position + 1}</span><span>Auto ${i + 1}</span><span class="state"></span>`;
        tower.append(li);
    });
}

function updateTower() {
    for (const li of tower.children) {
        const car = cars[li.dataset.car];
        const ended = frame >= car.path.length - 1;
        li.classList.toggle('is-out', ended && !car.finished);
        li.classList.toggle('is-finished', ended && car.finished);

        const state = li.querySelector('.state');
        const text = !ended ? 'jede' : car.finished ? `${car.steps} kr.` : 'mimo';
        if (state.textContent !== text) {
            const wasDriving = state.textContent === 'jede';
            state.textContent = text;
            // A car that just stopped or finished flashes once, so the eye catches it.
            if (wasDriving) {
                li.classList.remove('is-changed');
                void li.offsetWidth; // force a reflow, so the animation starts again
                li.classList.add('is-changed');
            }
        }
    }
}

// ---------- Generations: slider, numbers, chart ----------

const slider = $('[data-slider]');
const status = $('[data-status]');
const number = (n) => Number(n).toLocaleString('cs-CZ');

function showStats(generation) {
    $('[data-gen]').textContent = generation.number;
    $('[data-gen-short]').textContent = `G${generation.number}`;
    $('[data-finished]').textContent = `${generation.finished_count} / ${data.populationSize}`;
    $('[data-time]').textContent = generation.best_time === null ? '–' : `${generation.best_time} kroků`;
    $('[data-avg]').textContent = number(Math.round(generation.avg_fitness));
}

function drawChart(selected) {
    const svg = $('[data-chart]');
    const width = 300, height = 64;
    const barWidth = width / data.generations.length;
    svg.innerHTML = data.generations.map((g, i) => {
        const isSelected = g.number === selected;
        // The selected bar is never shorter than 6 px, so it stays visible when no car finished.
        const h = Math.max(isSelected ? 6 : 2, (g.finished_count / data.populationSize) * (height - 4));
        const fill = isSelected ? colors.best : colors.bar;
        return `<rect x="${i * barWidth + 1}" y="${height - h}" width="${Math.max(1, barWidth - 2)}" height="${h}" fill="${fill}"></rect>`;
    }).join('');
}

let replayRequest = null; // the replay being downloaded; aborted when the slider moves on

async function showGeneration(n) {
    // Generations are numbered 1, 2, 3, ... with no gaps, so number n is at index n - 1.
    const generation = data.generations[n - 1];
    showStats(generation);
    drawChart(n);

    replayRequest?.abort();
    const mine = new AbortController();
    replayRequest = mine;

    try {
        const response = await fetch(`${data.runUrl}/generations/${n}/replay`, {
            headers: { Accept: 'application/json' },
            signal: mine.signal,
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const replay = await response.json();
        if (replayRequest !== mine) return; // the slider moved on while this was loading

        cars = replay.cars;
        best = replay.best;
        lastFrame = Math.max(...cars.map((car) => car.path.length - 1));
        buildTower();
        play();
    } catch (error) {
        if (error.name === 'AbortError') return;
        // Do not keep animating a different generation than the numbers show.
        cancelAnimationFrame(animation);
        cars = [];
        tower.innerHTML = '';
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.drawImage(trackImage, 0, 0);
        status.textContent = 'Jízdu se nepodařilo načíst.';
    }
}

function showEmpty() {
    root.querySelector('[data-empty]').hidden = false;
    tower.innerHTML = '<li class="tower-empty">Pořadí aut se ukáže po prvním tréninku.</li>';
    slider.disabled = true;
    ctx.drawImage(trackImage, 0, 0);
}

slider.addEventListener('input', () => showGeneration(Number(slider.value)));

// ---------- Train ----------

const form = $('[data-train]');
const button = form.querySelector('button');

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    button.textContent = 'Trénuju…';
    status.textContent = '';

    let body;
    try {
        const response = await fetch(data.trainUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ count: Number(form.count.value) }),
        });
        if (response.status === 419) {
            status.textContent = 'Platnost stránky vypršela. Obnov ji a zkus to znovu.';
            return;
        }
        if (response.status === 422) {
            status.textContent = (await response.json()).errors.count[0];
            return;
        }
        if (!response.ok) {
            status.textContent = 'Trénink se nepovedl.';
            return;
        }
        body = await response.json();
    } catch {
        status.textContent = 'Server neodpověděl. Zkus to znovu.';
        return;
    } finally {
        button.disabled = false;
        button.textContent = 'Trénuj';
    }

    // Someone trained this run in another tab, so this page is missing generations.
    if (body.generations[0].number !== data.generations.length + 1) {
        location.reload();
        return;
    }

    data.generations.push(...body.generations);
    drawScores(root, data.generations, data.comparison?.generations);
    const newest = data.generations.length;
    root.querySelector('[data-empty]').hidden = true;
    slider.disabled = false;
    slider.max = newest;
    slider.value = newest;
    status.textContent = `Hotovo. Poslední generace je ${newest}.`;
    showGeneration(newest);
});

// ---------- Start ----------

drawScores(root, data.generations, data.comparison?.generations);

if (data.generations.length === 0) {
    showEmpty();
} else {
    slider.max = data.generations.length;
    slider.value = data.generations.length;
    showGeneration(data.generations.length);
}
