// Run page: the broadcast of one training run. It replays a generation against the ghost of
// the track record, shows the network of the watched car, and trains more generations.
// The server computes everything; this script only draws what it gets back.

import { createPolling } from './run-polling.js';
import { CELL, drawTrack, pixelRatio, trackBox } from './track.js';
import { carAt, drawCar, drawCars, swarmAt } from './replay.js';
import { drawScores } from './score-chart.js';
import { createChase, signed } from './chase.js';
import { drawBrain, inputCount, steerText, throttleText } from './brain-view.js';
import { roadChart, roadMargins } from './road-chart.js';
import { breedingHtml, familyTree } from './breeding.js';
import { boardTable, scoreLine } from './board.js';

const data = JSON.parse(document.getElementById('run-data').textContent);
const root = document.querySelector('[data-run]');
const $ = (selector) => root.querySelector(selector);
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

const POINTS_PER_SECOND = 60; // fastest 2D replay: path points per second (4× real time)
const HOLD_POINTS = 60;       // hold the end for 1 s, so the finish/crash rings show (they take 24)
const TOWER_ROWS = 10;
const GHOST = { car: '#BB72FF', line: 'rgba(187, 114, 255, 0.7)' };

const fmt = (value, digits = 0) => Number(value).toLocaleString('cs-CZ', { minimumFractionDigits: digits, maximumFractionDigits: digits });
const seconds = (steps) => fmt(steps / data.stepsPerSecond, 2);
const carName = (car) => `Auto ${car.id + 1}`;
const isNarrow = () => window.innerWidth < 700;
// A generation can be driven on any track; the page always asks for the track it shows.
const onTrack = (url) => `${url}?track=${data.trackId}`;
const getJson = async (url, signal) => {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, signal });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    return response.json();
};

// ---------- Track ----------

const box = trackBox(data.track);
const ratio = pixelRatio();
// The track never changes, so it is drawn once and copied every frame. The grass is the
// picture's own CSS background, so the track has no visible edge.
const trackImage = drawTrack(data.track, box, ratio, { grass: false });
const canvas = $('[data-canvas]');
canvas.width = trackImage.width;
canvas.height = trackImage.height;
const ctx = canvas.getContext('2d');

// ---------- Replay ----------

let cars = [];      // the best cars of the generation: [{id, fitness, finished, steps, path: [[x, y, angle], ...]}]
let best = 0;       // index of the best car in `cars`: the car the broadcast watches
let brain = null;   // its network: {hidden, genome, trace: one row per path point}
let frame = 0;      // position along the paths in points, may be fractional
let lastFrame = 0;
let animation = null;
let lastTime = 0;   // timestamp of the previous animation frame, in milliseconds
let shownGen = 0;   // the generation whose replay is playing
let liveNewest = 0; // while training: the newest generation the replay should catch up to
let followLive = true; // false once the slider moves away from the newest generation

// ---------- The record chase ----------

let record = null;  // {steps, path, generation, run, holder}: the fastest lap on this track
let swarm = [];     // every car of the shown generation as a thin path: [{finished, last, path: [x0, y0, ...]}], tenths of a cell
let chase = null;   // the watched car against the record ghost (chase.js)

function drawFrame() {
    if (view3d && is3d) {
        view3d.render(frame);
    } else {
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(trackImage, 0, 0);
        ctx.setTransform(ratio, 0, 0, ratio, -box.x * CELL * ratio, -box.y * CELL * ratio);
        drawSwarm();
        drawGhostLine();
        drawCars(ctx, cars, best, frame, { track: data.track, sensors: data.sensors });
        drawGhostCar();
    }
    updateTower();
    updateThird();
    updateChase();
    updateBrain();
}

// The record lap as a dashed purple line on the road.
function drawGhostLine() {
    if (!record || !cars.length) return;
    ctx.save();
    ctx.strokeStyle = GHOST.line;
    ctx.lineWidth = 2;
    ctx.setLineDash([7, 6]);
    ctx.beginPath();
    for (const [x, y] of record.path) ctx.lineTo(x * CELL, y * CELL);
    ctx.stroke();
    ctx.restore();
}

// The ghost drives its record lap at the same clock as the replay.
function drawGhostCar() {
    if (!record || !cars.length) return;
    const [x, y, angle] = carAt(record.path, frame);
    drawCar(ctx, x * CELL, y * CELL, angle, GHOST.car, true);
}

// A training has up to 1000 cars but the replay drives only the best ones in detail. The
// rest are the swarm: one short stroke per car, light while it drives, dark where it
// stopped, green in the finish. All of them go into three canvas paths, so a thousand
// cars cost three draw calls.
function drawSwarm() {
    if (!swarm.length) return;
    const shown = new Set(cars.map((car) => car.id));
    const driving = new Path2D(), out = new Path2D(), home = new Path2D();
    swarm.forEach((car, id) => {
        if (shown.has(id)) return;
        const [x, y, dx, dy, stopped] = swarmAt(car, frame, data.swarmEvery);
        const px = x * CELL, py = y * CELL;
        const body = stopped ? (car.finished ? home : out) : driving;
        body.moveTo(px - dx * 3.5, py - dy * 3.5);
        body.lineTo(px + dx * 3.5, py + dy * 3.5);
    });
    ctx.save();
    ctx.lineWidth = 4.5;
    ctx.lineCap = 'round';
    ctx.strokeStyle = 'rgba(20, 22, 26, 0.5)';      // wrecks: dark, so the road shows where the field failed
    ctx.stroke(out);
    ctx.strokeStyle = 'rgba(34, 197, 94, 0.75)';
    ctx.stroke(home);
    ctx.strokeStyle = 'rgba(214, 218, 222, 0.8)';
    ctx.stroke(driving);
    ctx.restore();
}

const lap = $('[data-lap]');

function setCars(replay, n) {
    cars = replay.cars;
    best = replay.best;
    brain = replay.brain;
    swarm = [];
    shownGen = n;
    lastFrame = cars.length ? Math.max(...cars.map((car) => car.path.length - 1)) : 0;
    buildChase();
}

function buildChase() {
    const car = cars[best];
    chase = record && car ? createChase(car.path, record.path, data.pathEvery / data.stepsPerSecond) : null;
    lap.hidden = !chase;
    const none = $('[data-chase-none]');
    none.hidden = Boolean(chase);
    none.textContent = data.generations.length === 0
        ? `Pusť první trénink: ${fmt(data.populationSize)} aut s náhodnou sítí vyjede na trať.`
        : 'Na této trati ještě žádné auto nedojelo do cíle. První, které to zvládne, zajede rekord trati.';
    $('[data-third-gap-box]').hidden = !chase;
    if (!chase) return;
    $('[data-ghost-tag]').textContent = `Rekord ${seconds(record.steps)}`;
    $('[data-car-tag]').textContent = carName(car);
}

function updateChase() {
    if (!chase) return;
    const now = chase.at(frame);
    const ahead = now.gap < -0.004;
    lap.style.setProperty('--me', now.me.toFixed(4));
    lap.style.setProperty('--ghost', now.ghost.toFixed(4));
    $('[data-third-gap]').textContent = `${signed(now.gap)} s`;
    $('[data-third-gap-label]').textContent = ahead ? 'před duchem rekordu' : 'za duchem rekordu';
    $('[data-third-gap-box]').classList.toggle('is-ahead', ahead);
}

// ---------- The brain of the watched car ----------

const brainBox = $('[data-brain]');
const brainCanvas = $('[data-brain-canvas]');

function updateBrain() {
    brainBox.hidden = !brain || cars.length === 0;
    if (brainBox.hidden) return;
    // One trace row per path point; after the car stops the last row stays.
    const row = brain.trace[Math.max(0, Math.min(brain.trace.length - 1, Math.floor(frame)))];
    drawBrain(brainCanvas, row, brain);
    const outputsAt = inputCount(brain.genome.length, brain.hidden) + brain.hidden;
    const steer = row[outputsAt];
    // The pedal the car really pressed comes after the outputs (Simulation::flatTrace).
    const throttle = row[outputsAt + 2] ?? 0;
    $('[data-steer]').textContent = steerText(steer);
    $('[data-steer-gauge]').style.setProperty('--v', steer);
    $('[data-throttle]').textContent = throttleText(throttle);
    $('[data-throttle-gauge]').style.setProperty('--v', Math.abs(throttle));
    $('[data-throttle-wrap]').classList.toggle('is-braking', throttle < 0);
}

// ---------- Lower third and stinger ----------

const third = $('[data-third]');

function updateThird() {
    third.hidden = cars.length === 0;
    if (third.hidden) return;
    // 2D always watches the best car; in 3D a click on the tower can put the camera on another.
    const watched = is3d && view3d ? view3d.focus : best;
    const rank = ranking.indexOf(watched) + 1;
    const name = carName(cars[watched]);
    if ($('[data-third-name]').textContent !== name) $('[data-third-name]').textContent = name;
    $('[data-third-pos]').textContent = `P${rank}`;
    // With the swarm loaded the count is the whole generation, not only the replayed cars.
    const field = swarm.length ? swarm.map((car) => car.last) : cars.map((car) => car.path.length - 1);
    $('[data-third-alive]').textContent = `${field.filter((last) => frame < last).length} / ${field.length}`;
    if (is3d && view3d) $('[data-third-speed]').textContent = view3d.speed;
    // The gap is measured for the best car only.
    $('[data-third-gap-box]').hidden = !chase || watched !== best;
}

function stinger() {
    if (reduceMotion) return;
    const el = $('[data-stinger]');
    el.classList.remove('is-on');
    void el.offsetWidth; // restart the animation
    el.classList.add('is-on');
}

// One broken frame must not freeze the picture: the loop schedules the next frame before it
// draws, so a thrown error costs that frame only, and the first failure is reported once.
let frameErrorShown = false;

function reportFrameError(error) {
    if (frameErrorShown) return;
    frameErrorShown = true;
    console.error('Snímek jízdy se nepodařilo vykreslit.', error);
}

function drawFrameSafely() {
    try {
        drawFrame();
    } catch (error) {
        reportFrameError(error);
    }
}

function play() {
    cancelAnimationFrame(animation);
    // An empty replay has no lap to drive: without cars lastFrame would be -Infinity and the
    // loop would spin forever drawing nothing. The page keeps its empty state instead.
    if (cars.length === 0) {
        frame = 0;
        lastFrame = 0;
        showEmpty();
        return;
    }
    frame = reduceMotion ? lastFrame : 0;
    lastTime = 0;
    drawFrameSafely();
    if (reduceMotion) return;

    const tick = (time) => {
        animation = requestAnimationFrame(tick); // first, so an error below never ends the loop
        try {
            // Seconds since the previous frame, capped so a background tab does not jump ahead.
            const dt = lastTime === 0 ? 0 : Math.min((time - lastTime) / 1000, 0.05);
            lastTime = time;
            // 3D plays in real time, so the speed feels like a car's.
            const realTime = data.stepsPerSecond / data.pathEvery;
            // The map is faster, up to 4×, but a short lap is not rushed: a replay lasts 8 s or its real time.
            frame += (is3d ? realTime : Math.max(realTime, Math.min(POINTS_PER_SECOND, lastFrame / 8))) * dt;
            if (frame > lastFrame + HOLD_POINTS) {
                // During training a finished lap hands over to the newest generation.
                if (followLive && liveNewest > shownGen) {
                    cancelAnimationFrame(animation); // the new replay starts its own loop
                    loadReplay(liveNewest, { live: true });
                    return;
                }
                frame = 0;
            }
            drawFrame();
        } catch (error) {
            reportFrameError(error);
        }
    };
    animation = requestAnimationFrame(tick);
}

// ---------- Timing tower ----------

const tower = $('[data-tower]');
let ranking = []; // indexes into `cars`, best fitness first

function buildTower() {
    ranking = cars.map((car, i) => i).sort((a, b) => cars[b].fitness - cars[a].fitness);
    tower.innerHTML = '';
    ranking.slice(0, TOWER_ROWS).forEach((i, position) => {
        const li = document.createElement('li');
        li.dataset.car = i;
        li.tabIndex = is3d ? 0 : -1;
        li.classList.toggle('is-best', i === best);
        li.classList.toggle('is-focus', is3d && i === (view3d?.focus ?? best));
        li.innerHTML = `<span class="pos">${position + 1}</span><span class="name">${carName(cars[i])}</span><span class="state"></span>`;
        tower.append(li);
    });
    const more = data.populationSize - tower.children.length;
    $('[data-tower-more]').hidden = more <= 0;
    $('[data-tower-more]').textContent = `+${fmt(more)} dalších aut`;
}

function updateTower() {
    for (const li of tower.children) {
        const car = cars[li.dataset.car];
        if (!car) continue;
        const ended = frame >= car.path.length - 1;
        li.classList.toggle('is-out', ended && !car.finished);
        li.classList.toggle('is-finished', ended && car.finished);

        const state = li.querySelector('.state');
        const text = !ended ? 'jede' : car.finished ? seconds(car.steps) : 'mimo';
        if (state.textContent !== text) {
            const wasDriving = state.textContent === 'jede';
            state.textContent = text;
            // A car that just crashed flashes once, so the eye catches it.
            if (wasDriving && !car.finished) {
                li.classList.remove('is-changed');
                void li.offsetWidth; // force a reflow, so the animation starts again
                li.classList.add('is-changed');
            }
        }
    }
}

// ---------- Generations: counters, road to the record, slider ----------

const slider = $('[data-slider]');
const status = $('[data-status]');
const road = $('[data-road]');
let target = data.target;

function showCounters() {
    const count = data.generations.length;
    const training = root.classList.contains('is-training');
    const of = training ? target : count;
    const shown = data.generations[(shownGen || count) - 1];
    $('[data-count-gen]').textContent = shownGen || count || '–';
    $('[data-count-of]').textContent = `/ ${data.epochs}`; // the budget
    $('[data-bug-gen]').textContent = `G${shownGen || count || '–'}`;
    $('[data-bug-of]').textContent = `/ ${of}`;
    // A generation that trained on another track only visits this one.
    $('[data-replay-bug]').textContent = shown && !shown.here ? 'Na zkoušku' : 'Záznam';
    $('[data-gen-short]').textContent = count ? `G${shownGen || count}` : '';
    $('[data-count-drives]').textContent = fmt(count * data.populationSize);
    $('[data-count-score]').textContent = data.board.score === null ? '–' : fmt(data.board.score, 1);
    // The race is against the best car trained on this track, so there must be one.
    $('[data-race-link]').hidden = !data.generations.some((g) => g.here);

    // The time to beat, in one row: the record, this run's best lap here, and what is missing.
    $('[data-count-record]').innerHTML = record ? `${seconds(record.steps)}<small>s</small>` : '–';
    const times = data.generations.map((g) => g.best_time).filter((t) => t !== null);
    const bestTime = times.length ? Math.min(...times) : null;
    $('[data-count-best]').innerHTML = bestTime === null ? '–' : `${seconds(bestTime)}<small>s</small>`;
    const holds = record && bestTime !== null && bestTime <= record.steps;
    $('[data-gap-label]').textContent = holds ? 'Rekord' : 'Na rekord chybí';
    $('[data-count-gap]').innerHTML = !record || bestTime === null ? '–' : holds ? 'vyrovnán' : `${seconds(bestTime - record.steps)}<small>s</small>`;
    $('[data-gap-cell]').classList.toggle('is-ahead', Boolean(holds));
}

/** The score table and the line of the overall score. */
function drawBoard() {
    $('[data-board-score]').textContent = data.board.score === null ? '–' : fmt(data.board.score, 1);
    $('[data-board]').innerHTML = boardTable(data.board, {
        viewed: data.trackId,
        standsOn: data.standsOn,
        runUrl: data.runUrl,
        stepsPerSecond: data.stepsPerSecond,
    });
    $('[data-board-line]').innerHTML = scoreLine(data.generations);
}

/** One sentence that says what to do next, from the state of the run. */
function showCoach() {
    const count = data.generations.length;
    const rows = data.board.rows;
    const here = rows.find((row) => row.id === data.trackId);
    const unseen = rows.filter((row) => row.counts && row.epochs === 0);
    let text;
    if (root.classList.contains('is-training')) {
        text = 'Auta trénují. Každá epocha: všechna projedou trať a z nejlepších vznikne další generace.';
    } else if (count === 0) {
        text = 'Začni tady: zmáčkni Trénovat. Auta s náhodnou sítí vyjedou na trať a začnou se učit.';
    } else if (data.epochsLeft === 0) {
        text = 'Rozpočet epoch je vyčerpaný. Závoď proti nejlepšímu autu, nebo založ nový trénink s jiným nastavením a zkus vyšší celkové skóre.';
    } else if (here && !here.finished) {
        text = 'Na této trati auta ještě nedojela do cíle. Přidej epochy, nebo je nech trénovat jinde a vrať se.';
    } else if (unseen.length > 0) {
        text = `Tuhle trať auta umí. ${unseen.length === 1 ? 'Jednu trať' : `${unseen.length} tratě`} ale ještě neviděla: vyber jinou v nabídce „Kde trénovat“ a celkové skóre poroste.`;
    } else {
        text = 'Auta už trénovala na všech tratích. Zbylé epochy dej tam, kde mají nejméně bodů.';
    }
    $('[data-coach]').textContent = text;
}

let recordKnown = false; // the record arrives after the page; until then the headline does not judge

/** The headline over the chart: where this run stands against the record, in one sentence. */
function roadHeadline() {
    const times = data.generations.map((g) => g.best_time).filter((t) => t !== null);
    const best = times.length ? Math.min(...times) : null;
    if (data.generations.length === 0) {
        return ['Cesta k rekordu', 'Po prvním tréninku tu uvidíš, jak se nejlepší čas generace blíží k rekordu trati.'];
    }
    if (best === null) {
        return ['Zatím žádné auto nedojelo', 'Čas se začne počítat s prvním autem v cíli. Do té doby sleduj skóre ve Studiu: roste i bez cíle.'];
    }
    const sub = data.generations.some((g) => !g.here)
        ? 'Nejlepší čas každé generace na této trati. Šedé pásy: auta trénovala jinde a sem zajelo na zkoušku jen to nejlepší.'
        : 'Nejlepší čas každé generace. Sloupce dole: kolik aut dojelo do cíle.';
    if (!recordKnown) return ['Cesta k rekordu', sub];
    if (!record || best <= record.steps) {
        const mine = !record || record.run === data.runId;
        return [`${mine ? 'Rekord trati drží tento trénink' : 'Rekord trati je vyrovnaný'}: <b class="is-record">${seconds(best)} s</b>`, sub];
    }
    return [`Na rekord chybí <b>${seconds(best - record.steps)} s</b>`, sub];
}

function drawRoad(selected) {
    const count = data.generations.length;
    const [title, sub] = roadHeadline();
    $('[data-road-title]').innerHTML = title;
    $('[data-road-sub]').textContent = sub;
    slider.hidden = count === 0;
    $('[data-road-hint]').hidden = count === 0;
    if (count === 0) {
        road.innerHTML = '';
        return;
    }
    const span = Math.max(10, target, count);
    const narrow = isNarrow();
    road.innerHTML = roadChart(data.generations, {
        recordSteps: record?.steps ?? null,
        selected,
        span,
        population: data.populationSize,
        stepsPerSecond: data.stepsPerSecond,
        narrow,
    });
    // The slider lies under the chart's columns: it starts at G1 and ends at the newest generation.
    const { left, right, width } = roadMargins(narrow);
    slider.style.setProperty('--plot-left', `${(left / width) * 100}%`);
    slider.style.setProperty('--plot-right', `${(right / width) * 100}%`);
    slider.style.setProperty('--share', (count - 1) / (span - 1));
}

let replayRequest = null; // the replay being downloaded; aborted when the slider moves on
let replayTimer = null;

// The page counts generations 1..count; the server knows them by their stored number, which skips
// ahead where a run kept only some generations (a pretrained starter keeps its last one).
const generationUrl = (n) => `${data.runUrl}/generations/${data.generations[n - 1]?.number ?? n}`;

async function loadReplay(n, { live = false } = {}) {
    clearTimeout(replayTimer);
    replayRequest?.abort();
    const mine = new AbortController();
    replayRequest = mine;
    root.classList.add('is-loading');

    try {
        const replay = await getJson(onTrack(`${generationUrl(n)}/replay`), mine.signal);
        if (replayRequest !== mine) return; // the slider moved on while this was loading

        setCars(replay, n);
        // A replay without cars has no lap to drive: no loop starts and the page keeps its empty state.
        if (cars.length === 0) {
            showEmpty();
            return;
        }
        if (live) {
            slider.value = n;
            drawRoad(n);
        }
        showCounters();
        stinger();
        view3d?.setCars(cars, best);
        loadSwarm(n);
        buildTower();
        $('[data-brain-name]').textContent = `auta ${cars[best].id + 1}`;
        play();
        scheduleStudio();
        if (status.textContent === 'Jízdu se nepodařilo načíst.') status.textContent = '';
    } catch (error) {
        if (error.name === 'AbortError') return;
        // Do not keep animating a different generation than the numbers show.
        cancelAnimationFrame(animation);
        cars = [];
        swarm = [];
        brain = null;
        chase = null;
        view3d?.setCars([], 0);
        view3d?.setSwarm([]);
        tower.innerHTML = '';
        drawFrame();
        status.textContent = 'Jízdu se nepodařilo načíst.';
    } finally {
        if (replayRequest === mine) {
            root.classList.remove('is-loading');
            replayRequest = null;
        }
    }
}

function selectGeneration(n) {
    slider.value = n;
    followLive = n === Number(slider.max);
    drawRoad(n);
    clearTimeout(replayTimer);
    replayTimer = setTimeout(() => loadReplay(n), 200);
}

slider.addEventListener('input', () => selectGeneration(Number(slider.value)));
road.addEventListener('click', (event) => {
    const column = event.target.closest('[data-gen]');
    if (column) selectGeneration(Number(column.dataset.gen));
});

// The record and the end points come in one request, after the page: the replay does not wait for them.
// The swarm joins the replay a moment later: it is every car of the generation, so the
// server drives them all once (then it is cached). Small generations are replayed whole.
let swarmRequest = null;

async function loadSwarm(n) {
    swarmRequest?.abort();
    view3d?.setSwarm([]);
    if (data.populationSize <= cars.length) return;
    const mine = new AbortController();
    swarmRequest = mine;
    try {
        const body = await getJson(onTrack(`${generationUrl(n)}/swarm`), mine.signal);
        if (swarmRequest !== mine || shownGen !== n) return; // the page moved on to another generation
        swarm = body.cars;
        showSwarm3d();
        if (reduceMotion) drawFrame();
    } catch { /* the replay works without the swarm */ }
}

function showSwarm3d() {
    view3d?.setSwarm(swarm, data.swarmEvery, new Set(cars.map((car) => car.id)));
}

async function loadChase() {
    try {
        const body = await getJson(data.chaseUrl);
        record = body.record;
        recordKnown = true;
        view3d?.setGhost(record?.path ?? null);
        buildChase();
        showCounters();
        drawRoad(Number(slider.value));
        if (cars.length) drawFrame();
    } catch { /* the page works without the ghost; the next training asks again */ }
}

function showEmpty() {
    $('[data-empty]').hidden = false;
    tower.innerHTML = '<li class="tower-empty">Pořadí aut se ukáže po prvním tréninku.</li>';
    slider.disabled = true;
    drawFrame();
}

// ---------- Studio: how the watched car was bred ----------
// Asked for only when the replay has settled, never while training switches generations.

let studioTimer = null;
let studioRequest = null;

function scheduleStudio() {
    clearTimeout(studioTimer);
    if (root.classList.contains('is-training') || cars.length === 0) return;
    studioTimer = setTimeout(loadStudio, 400);
}

async function loadStudio() {
    studioRequest?.abort();
    const mine = new AbortController();
    studioRequest = mine;
    const car = cars[best];
    const url = `${generationUrl(shownGen)}/cars/${car.id}`;
    try {
        const [lineage, { line }] = await Promise.all([getJson(`${url}/lineage`, mine.signal), getJson(`${url}/ancestry`, mine.signal)]);
        // An elite is an unchanged copy, often for many generations. The interesting part is how the
        // original was bred, so the family line is followed back to the first car that is not a copy.
        const original = lineage.kind === 'elite' ? line.find((step) => step.kind !== 'elite') : null;
        const born = original
            ? await getJson(`${data.runUrl}/generations/${original.generation}/cars/${original.car}/lineage`, mine.signal)
            : null;
        if (studioRequest !== mine) return;
        $('[data-breeding-title]').textContent = `Jak vzniklo ${carName(car)} v generaci ${lineage.generation}`;
        $('[data-breeding-body]').innerHTML = breedingHtml(lineage, born);
        $('[data-family-body]').innerHTML = line.length > 1
            ? familyTree(line, data.populationSize, isNarrow())
            : '<p>První generace nemá předky: její váhy vznikly bez rodičů.</p>';
    } catch (error) {
        if (error.name !== 'AbortError') $('[data-breeding-body]').innerHTML = '<p>Rodiče tohoto auta se nepodařilo načíst.</p>';
    }
}

// The three studio views share one place on the page; the choice is remembered in this browser.
const tabs = root.querySelectorAll('[data-tab]');

function showTab(name) {
    for (const tab of tabs) tab.setAttribute('aria-pressed', String(tab.dataset.tab === name));
    for (const panel of root.querySelectorAll('[data-panel]')) panel.hidden = panel.dataset.panel !== name;
    // The score chart measures its own width, so it is drawn when its panel is on screen.
    if (name === 'score') drawScores(root, data.generations, data.comparison?.generations);
}

for (const tab of tabs) {
    tab.addEventListener('click', () => {
        showTab(tab.dataset.tab);
        try { localStorage.setItem('neuroauta.studio', tab.dataset.tab); } catch { /* private mode: just do not remember */ }
    });
}

// ---------- 3D view ----------
// The same replay drawn with three.js (replay3d.js). The module and the car model load
// the first time 3D is switched on; the choice is remembered in this browser.

const stage3d = $('[data-stage3d]');
const camBar = $('[data-cams]');
const viewButtons = root.querySelectorAll('[data-view]');
let view3d = null;
let is3d = false;
let cameras = [];

function rememberView(value) {
    try { localStorage.setItem('neuroauta.view', value); } catch { /* private mode: just do not remember */ }
}

async function setView(want3d) {
    if (want3d && !view3d) {
        viewButtons.forEach((button) => { button.disabled = true; });
        status.textContent = 'Načítám 3D…';
        try {
            stage3d.hidden = false;
            const module = await import('./replay3d.js');
            cameras = module.CAMERAS;
            view3d = await module.createReplay3D(stage3d, data.track, {
                pathEvery: data.pathEvery,
                onCamera: (id) => camBar.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.cam === id))),
            });
            camBar.innerHTML = cameras.map((c) => `<button type="button" data-cam="${c.id}" aria-pressed="false"><kbd>${c.key}</kbd>${c.label}</button>`).join('');
            view3d.setCamera('tv'); // the trackside camera shows the leader with the field behind it
            if (cars.length) view3d.setCars(cars, best);
            showSwarm3d();
            view3d.setGhost(record?.path ?? null);
            status.textContent = '';
        } catch {
            stage3d.hidden = true;
            view3d = null;
            want3d = false;
            status.textContent = '3D se v tomto prohlížeči nepodařilo spustit.';
        } finally {
            viewButtons.forEach((button) => { button.disabled = false; });
        }
    }
    is3d = want3d;
    canvas.hidden = is3d;
    stage3d.hidden = !is3d;
    camBar.hidden = !is3d;
    root.classList.toggle('is-3d', is3d);
    viewButtons.forEach((button) => button.setAttribute('aria-pressed', String((button.dataset.view === '3d') === is3d)));
    view3d?.resize();
    rememberView(is3d ? '3d' : '2d');
    if (cars.length) {
        buildTower();
        play(); // start the lap again, so the switch does not land on the end of the replay
    } else {
        drawFrame();
    }
}

function focusCar(li) {
    if (!is3d || !li?.dataset.car) return;
    view3d.setFocus(Number(li.dataset.car));
    tower.querySelectorAll('li').forEach((row) => row.classList.toggle('is-focus', row === li));
    drawFrame();
}

viewButtons.forEach((button) => button.addEventListener('click', () => setView(button.dataset.view === '3d')));
camBar.addEventListener('click', (event) => {
    const button = event.target.closest('[data-cam]');
    if (button) { view3d.setCamera(button.dataset.cam); drawFrame(); }
});
tower.addEventListener('click', (event) => focusCar(event.target.closest('li')));
tower.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); focusCar(event.target.closest('li')); }
});
document.addEventListener('keydown', (event) => {
    if (!is3d || event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input, textarea, select')) return;
    const camera = cameras.find((c) => c.key === event.key);
    if (camera) { view3d.setCamera(camera.id); drawFrame(); }
});

let wasNarrow = isNarrow();
window.addEventListener('resize', () => {
    view3d?.resize();
    if (wasNarrow !== isNarrow()) {
        // The charts have a phone and a desktop drawing.
        wasNarrow = isNarrow();
        drawRoad(Number(slider.value));
        scheduleStudio();
    }
    if (reduceMotion || !cars.length) drawFrame();
});

// ---------- Train ----------
// "Trénovat" only plans the generations; a queue job trains them on the server.
const COUNTS = [1, 5, 10, 20, 30, 50, 100]; // what the − and + buttons step through
const form = $('[data-train]');
const button = form.querySelector('[type="submit"]');
const stopButton = $('[data-stop]');
const progress = $('[data-progress]');
const caption = $('[data-train-caption]');

function showCaption() {
    const left = data.epochsLeft;
    const count = Math.max(1, Math.min(100, left, Number(form.count.value) || 1));
    const words = count === 1 ? '1 epocha' : count < 5 ? `${count} epochy` : `${count} epoch`;
    const where = form.track.selectedOptions[0]?.textContent.trim() ?? '';
    caption.textContent = left === 0
        ? `Rozpočet ${data.epochs} epoch je vyčerpaný`
        : `${words} na trati ${where} = ${fmt(count * data.populationSize)} jízd · zbývá ${left} z ${data.epochs} epoch`;
    button.disabled = left === 0;
    form.count.max = Math.max(1, Math.min(100, left));
}

form.addEventListener('click', (event) => {
    const step = Number(event.target.closest('[data-step]')?.dataset.step);
    if (!step) return;
    const now = Number(form.count.value) || 1;
    form.count.value = step > 0 ? COUNTS.find((c) => c > now) ?? 100 : COUNTS.findLast((c) => c < now) ?? 1;
    showCaption();
});
form.count.addEventListener('input', showCaption);
form.track.addEventListener('change', showCaption);

async function send(url, payload) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(payload ?? {}),
    });
    if (response.status === 419) throw new Error('Platnost stránky vypršela. Obnov ji a zkus to znovu.');
    if (response.status === 422) {
        const body = await response.json();
        throw new Error(body.errors?.count?.[0] ?? body.errors?.track_id?.[0] ?? body.message);
    }
    if (!response.ok) throw new Error('Trénink se nepovedl.');
    return response.json();
}

function setTraining(on) {
    button.textContent = on ? 'Přidat' : 'Trénovat';
    stopButton.hidden = !on;
    progress.hidden = !on;
    root.classList.toggle('is-training', on);
    $('[data-live]').hidden = !on;
    $('[data-replay-bug]').hidden = on;
    showCounters();
    showCoach();
}

function showProgress() {
    const done = data.generations.length;
    const first = Number(progress.dataset.from ?? 0);
    const share = target > first ? (done - first) / (target - first) : 1;
    progress.querySelector('span').style.width = `${Math.round(Math.min(1, share) * 100)}%`;
    status.textContent = `Trénuju: generace ${done} z ${target}`;
    showCounters();
}

function addGenerations(list) {
    if (list.length === 0) return;
    data.generations.push(...list);
    drawScores(root, data.generations, data.comparison?.generations);
    const newest = data.generations.length;
    $('[data-empty]').hidden = true;
    slider.disabled = false;
    slider.max = newest;
    if (followLive) {
        // The live replay catches up when its lap ends; numbers follow the replay that plays.
        liveNewest = newest;
        // Without animation no lap ends, so reduced motion switches straight away.
        if (cars.length === 0 || reduceMotion) loadReplay(newest, { live: true });
    }
    drawRoad(followLive ? shownGen || newest : Number(slider.value));
    // A lap faster than the record makes this run the new record holder: ask for the new ghost.
    if (list.some((g) => g.best_time !== null && (!record || g.best_time < record.steps))) loadChase();
}

const restartPolling = createPolling(
    () => getJson(`${data.progressUrl}&after=${data.generations.at(-1)?.number ?? 0}`),
    (body) => {
        target = body.target;
        data.epochsLeft = body.epochsLeft;
        if (body.generations.length > 0) {
            data.board = body.board;
            drawBoard();
        }
        addGenerations(body.generations);
        showCaption();
        if (body.training) {
            showProgress();
            return;
        }
        setTraining(false);
        const newest = data.generations.length;
        status.textContent = newest > 0 ? `Hotovo. Poslední generace je ${newest}.` : '';
        loadChase(); // the end points of the new generations
        if (newest > 0 && followLive && cars.length > 0 && !reduceMotion) {
            liveNewest = newest; // the playing lap ends first, then the last generation follows
            if (shownGen === newest) scheduleStudio();
        } else if (newest > 0) {
            selectGeneration(newest);
        }
    },
    () => {
        status.textContent = 'Spojení se serverem se přerušilo. Obnov stránku.';
        setTraining(false);
    },
);

function startPolling() {
    if (!root.classList.contains('is-training')) followLive = slider.disabled || Number(slider.value) === Number(slider.max);
    setTraining(true);
    showProgress();
    drawRoad(Number(slider.value));
    restartPolling();
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    try {
        const body = await send(data.trainUrl, { count: Number(form.count.value), track: Number(form.track.value) });
        // The cars moved to another track: the whole page follows them there.
        if (body.track !== data.trackId) {
            location.href = `${data.runUrl}?track=${body.track}`;
            return;
        }
        if (!root.classList.contains('is-training')) progress.dataset.from = data.generations.length;
        data.standsOn = body.track;
        target = body.target;
        startPolling();
    } catch (error) {
        status.textContent = error.message || 'Server neodpověděl. Zkus to znovu.';
    } finally {
        showCaption(); // also decides whether the button is usable: an empty budget keeps it off
    }
});

stopButton.addEventListener('click', async () => {
    stopButton.disabled = true;
    try {
        target = (await send(data.stopUrl)).target;
        status.textContent = 'Zastavuju po aktuální generaci…';
    } catch (error) {
        status.textContent = error.message;
    } finally {
        stopButton.disabled = false;
    }
});

// ---------- Start ----------

try {
    // A comparison was just asked for on the score view, so the page comes back to it.
    const saved = data.comparison ? 'score' : localStorage.getItem('neuroauta.studio');
    if ([...tabs].some((tab) => tab.dataset.tab === saved)) showTab(saved);
} catch { /* no storage: the first view stays */ }
drawScores(root, data.generations, data.comparison?.generations);
showCaption();
showCounters();
drawBoard();
showCoach();

if (data.generations.length === 0) {
    showEmpty();
    drawRoad(null);
} else {
    slider.max = data.generations.length;
    slider.value = data.generations.length;
    drawRoad(data.generations.length);
    loadReplay(data.generations.length);
}
loadChase();

try {
    // 3D is the main picture on a wide screen; a phone starts with the lighter map. A choice made here before wins.
    const saved = localStorage.getItem('neuroauta.view');
    const want3d = saved ? saved === '3d' : matchMedia('(min-width: 900px)').matches;
    if (want3d && data.generations.length > 0) setView(true);
} catch { /* no storage: stay in 2D */ }

if (data.training) {
    progress.dataset.from = data.generations.length;
    startPolling();
}
