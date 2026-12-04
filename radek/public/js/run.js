// Run page: draws the track, replays one generation, trains more generations.
// The server computes everything; this script only draws what it gets back.

const data = JSON.parse(document.getElementById('run-data').textContent);
const root = document.querySelector('[data-run]');
const $ = (selector) => root.querySelector(selector);
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

const CELL = 6;             // pixels per track cell in the drawing
const STEPS_PER_FRAME = 1;  // path points advanced per animation frame
const PAUSE_FRAMES = 60;    // frames to hold the end of a replay before it loops

const colors = {
    grass: '#3A3D41',
    road: '#55595E',
    mud: '#6B5A45',
    ice: '#7C8C96',
    water: '#2D4A63',
    bridge: '#6A6E73',
    edge: '#E10600',
    trail: 'rgba(236, 237, 238, 0.18)',
    car: '#ECEDEE',
    best: '#FFD400',
    out: 'rgba(236, 237, 238, 0.25)',
    bar: '#5F6469',
};
const cellColors = { '.': colors.grass, '#': colors.road, m: colors.mud, i: colors.ice, w: colors.water, b: colors.bridge };
const track = data.track;
const cellAt = (x, y) => track.cells[y * track.width + x];
const drivable = (cell) => cell !== '.' && cell !== 'w';

// ---------- Track ----------

// Only the part of the 160 x 100 grid with road in it, plus a margin.
const box = (() => {
    let x0 = track.width, y0 = track.height, x1 = 0, y1 = 0;
    for (let y = 0; y < track.height; y++) {
        for (let x = 0; x < track.width; x++) {
            if (cellAt(x, y) !== '.') {
                x0 = Math.min(x0, x); y0 = Math.min(y0, y);
                x1 = Math.max(x1, x); y1 = Math.max(y1, y);
            }
        }
    }
    const margin = 4;
    x0 = Math.max(0, x0 - margin); y0 = Math.max(0, y0 - margin);
    x1 = Math.min(track.width - 1, x1 + margin); y1 = Math.min(track.height - 1, y1 + margin);
    return { x: x0, y: y0, width: x1 - x0 + 1, height: y1 - y0 + 1 };
})();

const pixelRatio = Math.min(2, window.devicePixelRatio || 1);
const canvas = $('[data-canvas]');
canvas.width = box.width * CELL * pixelRatio;
canvas.height = box.height * CELL * pixelRatio;
const ctx = canvas.getContext('2d');

// The track never changes, so it is drawn once into a hidden canvas and copied every frame.
const trackImage = document.createElement('canvas');
trackImage.width = canvas.width;
trackImage.height = canvas.height;
drawTrack(trackImage.getContext('2d'));

function drawTrack(g) {
    g.scale(pixelRatio, pixelRatio);
    g.translate(-box.x * CELL, -box.y * CELL);

    for (let y = box.y; y < box.y + box.height; y++) {
        for (let x = box.x; x < box.x + box.width; x++) {
            const cell = cellAt(x, y);
            g.fillStyle = cell === 'F' ? ((x + y) % 2 ? '#FFFFFF' : '#111111') : cellColors[cell];
            g.fillRect(x * CELL, y * CELL, CELL, CELL);
        }
    }

    // Red edge wherever a drivable cell touches grass or water.
    g.strokeStyle = colors.edge;
    g.lineWidth = 1.5;
    g.beginPath();
    for (let y = box.y; y < box.y + box.height; y++) {
        for (let x = box.x; x < box.x + box.width; x++) {
            const here = drivable(cellAt(x, y));
            if (x + 1 < track.width && here !== drivable(cellAt(x + 1, y))) {
                g.moveTo((x + 1) * CELL, y * CELL);
                g.lineTo((x + 1) * CELL, (y + 1) * CELL);
            }
            if (y + 1 < track.height && here !== drivable(cellAt(x, y + 1))) {
                g.moveTo(x * CELL, (y + 1) * CELL);
                g.lineTo((x + 1) * CELL, (y + 1) * CELL);
            }
        }
    }
    g.stroke();
}

// ---------- Replay ----------

let cars = [];      // [{fitness, finished, steps, path: [[x, y, angle], ...]}]
let best = 0;       // index of the best car
let frame = 0;      // index into the paths
let lastFrame = 0;
let animation = null;

function drawFrame() {
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.drawImage(trackImage, 0, 0);
    ctx.setTransform(pixelRatio, 0, 0, pixelRatio, -box.x * CELL * pixelRatio, -box.y * CELL * pixelRatio);

    // The best car last, so it is drawn on top.
    const order = cars.map((car, i) => i).filter((i) => i !== best).concat(cars.length ? [best] : []);
    for (const i of order) {
        const car = cars[i];
        const isBest = i === best;
        const end = Math.min(frame, car.path.length - 1);

        ctx.strokeStyle = isBest ? colors.best : colors.trail;
        ctx.lineWidth = isBest ? 2.5 : 1;
        ctx.beginPath();
        for (let k = 0; k <= end; k++) {
            const [x, y] = car.path[k];
            if (k === 0) ctx.moveTo(x * CELL, y * CELL); else ctx.lineTo(x * CELL, y * CELL);
        }
        ctx.stroke();

        const [x, y, angle] = car.path[end];
        const crashed = frame >= car.path.length - 1 && !car.finished;
        ctx.save();
        ctx.translate(x * CELL, y * CELL);
        ctx.rotate(angle);
        ctx.fillStyle = crashed ? colors.out : isBest ? colors.best : colors.car;
        ctx.fillRect(-7, -3.5, 14, 7);
        ctx.restore();
    }
    updateTower();
}

function play() {
    cancelAnimationFrame(animation);
    frame = reduceMotion ? lastFrame : 0;
    drawFrame();
    if (reduceMotion) return;

    const tick = () => {
        frame += STEPS_PER_FRAME;
        if (frame > lastFrame + PAUSE_FRAMES) frame = 0;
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
        li.querySelector('.state').textContent = !ended ? 'jede' : car.finished ? `${car.steps} kr.` : 'mimo';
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
    const newest = data.generations.length;
    root.querySelector('[data-empty]').hidden = true;
    slider.disabled = false;
    slider.max = newest;
    slider.value = newest;
    status.textContent = `Hotovo. Poslední generace je ${newest}.`;
    showGeneration(newest);
});

// ---------- Start ----------

if (data.generations.length === 0) {
    showEmpty();
} else {
    slider.max = data.generations.length;
    slider.value = data.generations.length;
    showGeneration(data.generations.length);
}
