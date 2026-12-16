// The campaign page: lock a plan, follow its training, watch its final test.
// Every map is drawn by track.js, the same picture the 3D view lays on its ground, so a track
// looks the same from above everywhere; the 3D broadcast (replay3d.js) loads only when asked.

import { CELL, drawTrack, pixelRatio, trackBox } from './track.js';
import { playbackFrame } from './campaign-playback.js';
import { carAt, drawCar } from './replay.js';

const data = JSON.parse(document.getElementById('campaign-data').textContent);
const root = document.querySelector('[data-campaign]');
const $ = (selector, scope = root) => scope.querySelector(selector);
const R = data.rules;
const T = data.tracks;
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

const OUTCOME = { finished: 'Dojelo', crashed: 'Havárie', stalled: 'Zastavilo', timeout: 'Čas vypršel' };
const MOMENT = ['start', 'půlka', 'konec'];
const VERDICT = {
    generalized: ['Zobecnilo', 'Auta jezdí i tam, kde nikdy nebyla. Naučila se řídit, ne trasu.'],
    overfit: ['Naučeno nazpaměť', 'Na tréninkových tratích jezdí, na nových ne. Naučila se trasu, ne řízení.'],
    underfit: ['Nedoučeno', 'Ani tréninkové tratě auta nezvládla. Rozpočet nestačil, nebo šel na špatné místo.'],
    partial: ['Napůl', 'Něco z řízení si auta odnesla, ale na nových tratích často končí.'],
};
const VERDICT_COLOR = { generalized: 'var(--fin)', overfit: 'var(--warn)', underfit: 'var(--warn)', partial: 'var(--stop)' };

const seconds = (steps) => (steps / data.stepsPerSecond).toFixed(2).replace('.', ',') + ' s';
const percent = (share) => Math.round(share * 100) + ' %';
const lengthOf = (track) => track?.length_m ? (track.length_m / 1000).toLocaleString('cs-CZ', { maximumFractionDigits: 1 }) + ' km' : 'cvičná trať';
const nameOf = (id) => T[id]?.name ?? `Trať ${id}`;
const tag = (name, attrs = {}, text = null) => {
    const node = document.createElement(name);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
    if (text !== null) node.textContent = text;
    return node;
};

async function getJson(url, options = {}) {
    const response = await fetch(url, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json' }, ...options });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;
        throw new Error(first ?? (response.status === 429 ? 'Moc pokusů za sebou. Chvilku počkej.' : 'Něco se nepovedlo. Zkus to znovu.'));
    }
    return body;
}

// ---------- maps ----------

/** A small map of a track, drawn to the width the canvas is shown at. */
function thumbnail(canvas, track) {
    const box = trackBox(track);
    const shown = canvas.clientWidth || 120;
    const scale = Math.min(pixelRatio(), (shown * 2) / (box.width * CELL));
    const image = drawTrack(track, box, scale, { grass: false });
    canvas.width = image.width;
    canvas.height = image.height;
    canvas.getContext('2d').drawImage(image, 0, 0);
}

/**
 * One broadcast picture: a track from above with cars driving their recorded paths, and the
 * same replay in 3D on request. Cars are drawn at a fixed screen size, so they stay visible
 * on a 20 km circuit shrunk to a phone.
 */
function createStage(host) {
    const canvas = $('[data-canvas]', host);
    const stage3d = $('[data-stage3d]', host);
    const cams = $('[data-cams]', host);
    const status = $('[data-status]', host);
    const clock = $('[data-clock]', host);
    const clockLabel = $('[data-clock-label]', host);
    const views = host.querySelectorAll('[data-view]');
    const ctx = canvas.getContext('2d');
    const mode = host.dataset.stage;
    let shown = null;
    let map = null;   // {image, box, scale, x, y}
    let frame = 0;
    let animation = 0;
    let view3d = null;
    let view3dTrack = null;
    let is3d = false;
    let prefer3d = false;
    try { prefer3d = localStorage.getItem('neuroauta.view') === '3d'; } catch { /* private mode */ }

    /** Sizes the 2D map to the canvas. A hidden canvas (3D view) has no size, so it waits. */
    function fit() {
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        map = null;
        if (!width || !height) return;
        const ratio = pixelRatio();
        const box = trackBox(shown.track, 6);
        const scale = Math.min(width / (box.width * CELL), height / (box.height * CELL));
        map = {
            image: drawTrack(shown.track, box, scale * ratio, { grass: false }),
            box,
            scale,
            x: (width - box.width * CELL * scale) / 2,
            y: (height - box.height * CELL * scale) / 2,
            ratio,
        };
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
    }

    const toScreen = (x, y) => [map.x + (x - map.box.x) * CELL * map.scale, map.y + (y - map.box.y) * CELL * map.scale];

    function draw2d() {
        if (!map) fit();
        if (!map) return;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(map.image, Math.round(map.x * map.ratio), Math.round(map.y * map.ratio));
        ctx.setTransform(map.ratio, 0, 0, map.ratio, 0, 0);
        const { cars, best } = shown;
        // Trails first, the best car last, so it is on top of everything.
        cars.forEach((car, i) => {
            const end = Math.min(Math.floor(frame), car.path.length - 1);
            ctx.beginPath();
            for (let k = 0; k <= end; k++) ctx.lineTo(...toScreen(car.path[k][0], car.path[k][1]));
            ctx.lineTo(...toScreen(...carAt(car.path, frame)));
            ctx.strokeStyle = i === best ? 'rgba(255, 255, 255, 0.75)' : 'rgba(200, 205, 210, 0.35)';
            ctx.lineWidth = i === best ? 2 : 1.4;
            ctx.stroke();
        });
        const order = cars.map((_, i) => i).filter((i) => i !== best).concat(cars[best] ? [best] : []);
        for (const i of order) {
            const car = cars[i];
            const [x, y, angle] = carAt(car.path, frame);
            const [sx, sy] = toScreen(x, y);
            const over = frame >= car.path.length - 1;
            if (over && (car.crashed || car.outcome === 'crashed')) cross(sx, sy);
            const color = over && !car.finished ? 'rgba(160, 165, 170, 0.5)' : i === best ? '#FFFFFF' : '#C3C8CD';
            drawCar(ctx, sx, sy, angle, color, !(over && !car.finished));
        }
    }

    function cross(x, y) {
        ctx.save();
        ctx.strokeStyle = '#FF6A63';
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        ctx.moveTo(x - 7, y - 7); ctx.lineTo(x + 7, y + 7);
        ctx.moveTo(x + 7, y - 7); ctx.lineTo(x - 7, y + 7);
        ctx.stroke();
        ctx.restore();
    }

    function drawFrame() {
        if (!shown) return;
        if (is3d && view3d) view3d.render(frame);
        else draw2d();
        clock.textContent = (Math.min(frame, shown.last) * shown.every / data.stepsPerSecond).toFixed(1).replace('.', ',');
    }

    function run(onEnd) {
        const started = performance.now();
        clockLabel.textContent = mode === 'training' ? 'Záznam ×2' : 'Záznam';
        if (reduce) {
            frame = shown.last;
            drawFrame();
            return;
        }
        const tick = (now) => {
            frame = playbackFrame((now - started) / 1000, data.stepsPerSecond, shown.every, mode, shown.last);
            drawFrame();
            if (frame === shown.last) {
                onEnd?.();
                return;
            }
            animation = requestAnimationFrame(tick);
        };
        animation = requestAnimationFrame(tick);
    }

    async function load3d(replay) {
        if (view3d && view3dTrack === replay.track) return;
        view3d?.dispose();
        view3d = null;
        const module = await import('./replay3d.js');
        if (shown !== replay) return;
        const view = await module.createReplay3D(stage3d, replay.track, {
            pathEvery: replay.every,
            onCamera: (id) => cams.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.cam === id))),
        });
        if (shown !== replay) {
            view.dispose();
            return;
        }
        view3d = view;
        view3dTrack = replay.track;
        cams.replaceChildren(...module.CAMERAS.map((c) => tag('button', { type: 'button', 'data-cam': c.id, 'aria-pressed': 'false' }, c.label)));
        view3d.setCamera('tv');
    }

    async function setView(want3d) {
        prefer3d = want3d;
        const replay = shown;
        if (!replay) return;
        views.forEach((b) => { b.disabled = true; });
        if (want3d) {
            status.textContent = 'Načítám 3D…';
            try {
                stage3d.hidden = false;
                await load3d(replay);
                if (shown !== replay) return;
                view3d.setCars(replay.cars, replay.best);
                status.textContent = '';
            } catch {
                if (shown !== replay) return;
                prefer3d = want3d = false;
                status.textContent = '3D se v tomto prohlížeči nepodařilo spustit.';
            }
        }
        is3d = want3d;
        stage3d.hidden = !is3d;
        canvas.hidden = is3d;
        cams.hidden = !is3d;
        views.forEach((b) => { b.disabled = false; b.setAttribute('aria-pressed', String((b.dataset.view === '3d') === is3d)); });
        view3d?.resize();
        if (shown) drawFrame();
    }

    views.forEach((b) => b.addEventListener('click', () => {
        try { localStorage.setItem('neuroauta.view', b.dataset.view); } catch { /* private mode */ }
        setView(b.dataset.view === '3d');
    }));
    cams.addEventListener('click', (event) => {
        const button = event.target.closest('[data-cam]');
        if (button && view3d) {
            view3d.setCamera(button.dataset.cam);
            drawFrame();
        }
    });
    window.addEventListener('resize', () => {
        if (!shown) return;
        fit();
        view3d?.resize();
        drawFrame();
    });

    return {
        async show({ track, cars, every, onEnd }) {
            cancelAnimationFrame(animation);
            const ready = cars.map((car) => ({ ...car, finished: car.finished ?? car.outcome === 'finished' }));
            const scores = ready.map((car) => (car.finished ? 2 - car.path.length / 1e6 : car.progress ?? 0));
            const best = scores.indexOf(Math.max(...scores));
            shown = { track, cars: ready, best: Math.max(0, best), every, last: Math.max(1, ...ready.map((c) => c.path.length - 1)) };
            const current = shown;
            frame = 0;
            fit();
            if (prefer3d) await setView(true);
            if (shown === current) run(onEnd);
        },
        get best() { return shown?.best ?? 0; },
        stop() { cancelAnimationFrame(animation); shown = null; },
    };
}

/** The lower third and the timing tower of a stage. */
function caption(host, { title, sub, gen, rows }) {
    $('[data-third]', host).textContent = title;
    $('[data-third-sub]', host).textContent = sub;
    $('[data-gen]', host).textContent = gen;
    $('[data-tower]', host).replaceChildren(...rows.map((row, i) => {
        const li = tag('li');
        li.append(tag('b', {}, String(i + 1)), tag('span', {}, row.name), tag('small', { class: row.ok ? 'is-fin' : 'is-out' }, row.state));
        return li;
    }));
}

// ---------- strategy chart: the plan as one bar ----------

/** One bar of stints: width = generations, height = cars. `compact` is the scrubber version. */
function blocks(host, phases, compact = false) {
    const most = Math.max(150, ...phases.map((p) => p.cars));
    host.replaceChildren(...phases.map((phase, i) => {
        const block = tag('div', { style: `flex: ${phase.generations} 1 0; height: ${compact ? 100 : Math.max(26, (100 * phase.cars) / most)}%` });
        block.dataset.shade = String(i);
        block.append(tag('strong', {}, nameOf(phase.track_id)), tag('span', {}, compact ? `${phase.generations} gen` : `${phase.generations} gen · ${phase.cars} aut`));
        return block;
    }));
}

// ---------- 1 · plan ----------

const plan = { phases: [], start: R.starts[0], method: R.methods[0], curve: R.curves[0] };
const GEN_STEP = 5;
const CAR_STEP = 10;

/** Splits the budget evenly over the chosen tracks, in whole steps. */
function rebalance() {
    const n = plan.phases.length;
    if (!n) return;
    const genUnits = R.generations / GEN_STEP;
    const carUnits = R.cars / CAR_STEP;
    plan.phases.forEach((phase, i) => {
        phase.generations = (Math.floor(genUnits / n) + (i < genUnits % n ? 1 : 0)) * GEN_STEP;
        phase.cars = (Math.floor(carUnits / n) + (i < carUnits % n ? 1 : 0)) * CAR_STEP;
    });
}

/** Moves one step of `key` to stint `i` (delta +1) or away from it (delta -1), keeping the total. */
function shift(i, key, delta) {
    const step = key === 'generations' ? GEN_STEP : CAR_STEP;
    const min = key === 'generations' ? GEN_STEP : R.minCars;
    const phases = plan.phases;
    if (delta > 0) {
        // Take from the stint that has the most to give.
        const donors = phases.map((p, k) => k).filter((k) => k !== i && phases[k][key] - step >= min);
        if (!donors.length) return;
        const donor = donors.reduce((a, b) => (phases[b][key] > phases[a][key] ? b : a));
        phases[donor][key] -= step;
        phases[i][key] += step;
    } else {
        if (phases[i][key] - step < min || phases.length < 2) return;
        phases[i][key] -= step;
        phases[i + 1 < phases.length ? i + 1 : i - 1][key] += step;
    }
    renderPlan();
}

function renderPool() {
    const pool = $('[data-pool]');
    pool.replaceChildren(...data.pool.map((id) => {
        const order = plan.phases.findIndex((p) => p.track_id === id);
        const button = tag('button', { type: 'button', 'aria-pressed': String(order >= 0) });
        const map = tag('canvas', { 'aria-hidden': 'true' });
        const text = tag('span');
        text.append(tag('strong', {}, nameOf(id)), tag('span', {}, lengthOf(T[id])));
        button.append(map, text);
        if (order >= 0) button.append(tag('i', {}, String(order + 1)));
        button.disabled = order < 0 && plan.phases.length >= R.maxTracks;
        button.addEventListener('click', () => {
            if (order >= 0) plan.phases.splice(order, 1);
            else plan.phases.push({ track_id: id, generations: 0, cars: 0 });
            rebalance();
            renderPool();
            renderPlan();
        });
        requestAnimationFrame(() => thumbnail(map, T[id]));
        return button;
    }));
}

function stepper(label, value, unit, onMinus, onPlus, locked) {
    const box = tag('div', { class: 'cp-stepper', role: 'group', 'aria-label': label });
    const minus = tag('button', { type: 'button', 'aria-label': `${label}: méně` }, '−');
    const plus = tag('button', { type: 'button', 'aria-label': `${label}: více` }, '+');
    minus.disabled = plus.disabled = locked;
    minus.addEventListener('click', onMinus);
    plus.addEventListener('click', onPlus);
    box.append(minus, tag('output', {}, `${value} ${unit}`), plus);
    return box;
}

function renderPlan() {
    blocks($('[data-blocks]'), plan.phases);
    $('[data-axis]').textContent = plan.phases.length ? `${R.generations} generací · ${R.cars} aut celkem` : 'Zatím žádná trať';
    const budget = $('[data-budget]');
    const single = plan.phases.length < 2;
    budget.replaceChildren(...plan.phases.map((phase, i) => {
        const row = tag('div', { class: 'cp-row' });
        row.append(
            tag('strong', {}, `${i + 1}. ${nameOf(phase.track_id)}`),
            stepper(`Generace na trati ${nameOf(phase.track_id)}`, phase.generations, 'gen', () => shift(i, 'generations', -1), () => shift(i, 'generations', 1), single),
            stepper(`Auta na trati ${nameOf(phase.track_id)}`, phase.cars, 'aut', () => shift(i, 'cars', -1), () => shift(i, 'cars', 1), single),
        );
        return row;
    }));
    $('[data-submit]').disabled = plan.phases.length === 0;
}

for (const group of root.querySelectorAll('[data-choice]')) {
    const key = { starts: 'start', methods: 'method', curves: 'curve' }[group.dataset.choice];
    group.addEventListener('click', (event) => {
        const button = event.target.closest('[data-value]');
        if (!button || button.disabled) return;
        plan[key] = button.dataset.value;
        group.querySelectorAll('[data-value]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    });
}

$('[data-submit]').addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const error = $('[data-error]');
    button.disabled = true;
    error.hidden = true;
    try {
        await getJson('/kampan', { method: 'POST', body: JSON.stringify(plan) });
        location.reload();
    } catch (failure) {
        error.textContent = failure.message;
        error.hidden = false;
        button.disabled = false;
    }
});

/** A locked plan: the same chart, read-only, with the choices that were made. */
function showLocked(locked) {
    $('[data-plan-edit]').hidden = true;
    $('[data-lock]').hidden = true;
    $('[data-plan-title]').textContent = 'Plán je zamčený';
    plan.phases = locked.phases;
    renderPlan();
    $('[data-budget]').hidden = true;
    for (const group of root.querySelectorAll('[data-choice]')) {
        const value = locked[{ starts: 'start', methods: 'method', curves: 'curve' }[group.dataset.choice]];
        group.querySelectorAll('[data-value]').forEach((b) => {
            b.setAttribute('aria-pressed', String(b.dataset.value === value));
            b.disabled = true;
        });
    }
}

function openPlan() {
    root.querySelector('[data-step="plan"]').hidden = false;
    root.querySelector('[data-step="training"]').hidden = true;
    root.querySelector('[data-step="test"]').hidden = true;
    $('[data-new]').hidden = true;
    renderPool();
    renderPlan();
}

// ---------- 2 · training ----------

const trainingHost = root.querySelector('[data-stage="training"]');
const testHost = root.querySelector('[data-stage="test"]');
const training = createStage(trainingHost);
const test = createStage(testHost);
const replays = new Map();
let campaign = null;
let moments = [];
let watching = -1;
let picked = false;
let touring = false;

function momentsOf(state) {
    return state.timeline.flatMap((phase) => [phase.start, phase.middle, phase.end].map((generation, which) => ({
        generation, which, phase: phase.number, track: phase.track_id,
        cars: state.phases.find((p) => p.number === phase.number).cars,
    })));
}

function renderTimeline(state) {
    blocks($('[data-scrub-blocks]'), state.phases, true);
    const marks = $('[data-marks]');
    marks.replaceChildren(...moments.map((moment, i) => {
        const button = tag('button', { type: 'button', style: `left: ${((moment.generation - 0.5) / R.generations) * 100}%` });
        button.append(tag('span', {}, MOMENT[moment.which]));
        button.setAttribute('aria-label', `${nameOf(moment.track)}, ${MOMENT[moment.which]}, generace ${moment.generation}`);
        // The end of a stint sits next to the start of the next one: one label is enough there.
        if (moment.which === 2 && i < moments.length - 1) button.classList.add('is-edge');
        button.addEventListener('click', () => { picked = true; touring = false; watch(i); });
        return button;
    }));
}

function updateProgress(state) {
    const done = state.generation;
    $('[data-head]').style.left = `${(Math.max(0.5, done - 0.5) / R.generations) * 100}%`;
    [...$('[data-marks]').children].forEach((button, i) => {
        const reached = moments[i].generation <= done;
        button.disabled = !reached;
        button.classList.toggle('is-seen', reached);
    });
    const title = $('[data-training-title]');
    if (state.status === 'finished') title.textContent = 'Trénink je hotový';
    else if (state.status === 'failed') title.textContent = 'Trénink selhal';
    else if (done >= R.generations) title.textContent = 'Testuje se na neviděných tratích…';
    else title.textContent = `Generace ${done} z ${R.generations} se jedou v pozadí`;
}

async function replayOf(generation) {
    if (!replays.has(generation)) {
        replays.set(generation, getJson(`/kampan/${campaign.id}/generace/${generation}`).catch((error) => {
            replays.delete(generation);
            throw error;
        }));
    }
    return replays.get(generation);
}

async function watch(i, onEnd) {
    watching = i;
    const moment = moments[i];
    [...$('[data-marks]').children].forEach((b, k) => b.toggleAttribute('aria-current', k === i));
    const loading = $('[data-loading]', trainingHost);
    loading.hidden = false;
    try {
        const replay = await replayOf(moment.generation);
        if (watching !== i) return;
        const which = MOMENT[moment.which];
        caption(trainingHost, {
            title: nameOf(moment.track),
            sub: `${which[0].toUpperCase() + which.slice(1)} tratě ${moment.phase} · ${moment.cars} aut v generaci`,
            gen: `GEN ${moment.generation}`,
            rows: replay.cars
                .map((car, k) => ({ car, k }))
                .sort((a, b) => (b.car.finished - a.car.finished) || (a.car.finished ? a.car.steps - b.car.steps : b.car.progress - a.car.progress))
                .slice(0, 4)
                .map(({ car, k }) => ({ name: `Auto ${k + 1}`, ok: car.finished, state: car.finished ? seconds(car.steps) : percent(car.progress) })),
        });
        await training.show({ track: T[moment.track], cars: replay.cars, every: data.pathEvery.training, onEnd });
    } catch (error) {
        $('[data-status]', trainingHost).textContent = error.message;
    } finally {
        if (watching === i) loading.hidden = true;
    }
}

function tour() {
    const reached = moments.filter((m) => m.generation <= campaign.state.generation).length;
    if (!reached) return;
    touring = true;
    picked = true;
    const go = (i) => watch(i, () => {
        if (!touring) return;
        if (i + 1 < reached) go(i + 1);
        else touring = false;
    });
    go(0);
}
if (reduce) $('[data-tour]').hidden = true;
$('[data-tour]').addEventListener('click', tour);

// ---------- 3 · test ----------

function renderTest(state) {
    const exam = state.exam;
    const [title, text] = VERDICT[exam.verdict];
    const verdict = $('[data-verdict]');
    verdict.style.borderLeftColor = VERDICT_COLOR[exam.verdict];
    const head = tag('div');
    head.append(tag('p', { class: 'cp-big' }, title), tag('p', {}, text));
    const scores = tag('dl');
    for (const [label, part] of [['Trénink', exam.train], ['Test', exam.test]]) {
        const item = tag('div');
        item.append(tag('dt', { class: 'kicker' }, label), tag('dd', {}, `${part.clean}/${part.drives}`));
        scores.append(item);
    }
    verdict.replaceChildren(head, scores);

    const table = $('[data-class]');
    const thead = tag('thead');
    const top = tag('tr');
    ['Trať', 'Auto 1', 'Auto 2', 'Auto 3'].forEach((label) => top.append(tag('th', { scope: 'col' }, label)));
    thead.append(top);
    const body = tag('tbody');
    let role = null;
    for (const track of exam.tracks) {
        if (track.role !== role) {
            role = track.role;
            const group = tag('tr', { class: 'cp-group' });
            group.append(tag('td', { colspan: '4' }, role === 'train' ? 'Tréninkové tratě' : 'Test · nikdy neviděné'));
            body.append(group);
        }
        const row = tag('tr', { tabindex: '0', 'data-track': String(track.track_id) });
        const name = tag('th', { scope: 'row' }, track.name);
        name.append(tag('small', {}, lengthOf(T[track.track_id])));
        row.append(name);
        for (const drive of track.drives) {
            const ok = drive.outcome === 'finished';
            const cell = tag('td', ok ? {} : { class: 'is-no' });
            cell.append(
                tag('b', { class: ok ? 'is-fin' : drive.outcome === 'crashed' ? 'is-out' : 'is-stop' }, ok ? seconds(drive.steps) : OUTCOME[drive.outcome]),
                tag('small', {}, ok ? 'dojelo' : `${percent(drive.progress)}${drive.landmark ? ' · ' + drive.landmark : ''}`),
            );
            row.append(cell);
        }
        row.addEventListener('click', () => playTest(track));
        row.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); playTest(track); }
        });
        body.append(row);
    }
    table.replaceChildren(thead, body);
    playTest(exam.tracks.find((t) => t.role === 'test') ?? exam.tracks[0]);
}

const tests = new Map();
let testRequest = 0;
async function playTest(track) {
    const request = ++testRequest;
    root.querySelectorAll('[data-class] tr[data-track]').forEach((row) => row.toggleAttribute('aria-current', Number(row.dataset.track) === track.track_id));
    const loading = $('[data-loading]', testHost);
    loading.hidden = false;
    $('[data-status]', testHost).textContent = '';
    try {
        if (!tests.has(track.track_id)) tests.set(track.track_id, getJson(`/kampan/${campaign.id}/test/${track.track_id}`));
        const replay = await tests.get(track.track_id);
        if (request !== testRequest) return;
        caption(testHost, {
            title: track.name,
            sub: track.role === 'train' ? 'Tréninková trať' : 'Nikdy neviděná trať',
            gen: 'GEN ' + R.generations,
            rows: track.drives.map((drive, k) => ({
                name: `Auto ${k + 1}`,
                ok: drive.outcome === 'finished',
                state: drive.outcome === 'finished' ? seconds(drive.steps) : `${OUTCOME[drive.outcome]} ${percent(drive.progress)}`,
            })),
        });
        await test.show({ track: T[track.track_id], cars: replay.cars, every: data.pathEvery.test });
    } catch (error) {
        tests.delete(track.track_id);
        if (request !== testRequest) return;
        $('[data-status]', testHost).textContent = error.message;
    } finally {
        if (request === testRequest) loading.hidden = true;
    }
}

// ---------- the campaign, followed while it trains ----------

async function follow() {
    const state = await getJson(`/kampan/${campaign.id}`);
    const first = !campaign.state;
    campaign.state = state;
    if (first) {
        moments = momentsOf(state);
        showLocked(state.plan);
        root.querySelector('[data-step="training"]').hidden = false;
        renderTimeline(state);
    }
    updateProgress(state);
    // Follow the newest moment until the player picks one.
    const reached = moments.filter((m) => m.generation <= state.generation).length - 1;
    if (!picked && reached >= 0 && reached !== watching) watch(reached);

    if (state.status === 'finished') {
        $('[data-new]').hidden = false;
        if (!state.exam) return;
        const testStep = root.querySelector('[data-step="test"]');
        if (testStep.hidden) {
            // The test circuits are only on the page once a campaign is finished: reload for them.
            if (state.exam.tracks.some((t) => !T[t.track_id])) { location.reload(); return; }
            testStep.hidden = false;
            renderTest(state);
        }
        return;
    }
    if (state.status === 'failed') {
        $('[data-new]').hidden = false;
        $('[data-status]', trainingHost).textContent = 'Trénink se nepovedl dokončit. Zkus nový plán.';
        return;
    }
    setTimeout(() => follow().catch(retry), 3000);
}

function retry(error) {
    $('[data-status]', trainingHost).textContent = error.message;
    setTimeout(() => follow().catch(retry), 6000);
}

$('[data-new]').addEventListener('click', () => {
    testRequest++;
    training.stop();
    test.stop();
    plan.phases = [];
    $('[data-plan-edit]').hidden = false;
    $('[data-lock]').hidden = false;
    $('[data-budget]').hidden = false;
    $('[data-plan-title]').textContent = 'Kam pošleš svůj rozpočet?';
    root.querySelectorAll('[data-choice] [data-value]').forEach((b) => { b.disabled = false; });
    openPlan();
    root.querySelector('[data-step="plan"]').scrollIntoView({ behavior: reduce ? 'auto' : 'smooth' });
});

if (data.campaign) {
    campaign = { id: data.campaign.id, state: null };
    follow().catch(retry);
} else {
    openPlan();
}
