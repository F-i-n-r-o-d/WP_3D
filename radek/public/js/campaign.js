// The campaign page: lock a plan, follow its training, watch its final test.
// Every map is drawn by track.js, the same picture the 3D view lays on its ground, so a track
// looks the same from above everywhere; the 3D broadcast (replay3d.js) loads only when asked.

import { CELL, drawTrack, pixelRatio, trackBox } from './track.js';
import { celebrationFrames, endNote, playbackFrame, playbackSeconds, podium, poseAt } from './campaign-playback.js';
import { gridLiveries } from './gt-liveries.js';
import { gridArrival } from './grid-arrival.js';
import { drawPortrait, introShot, photoSpots } from './race-intro.js';
import { carAt, drawCar } from './replay.js';
import { drawBrain, inputCount, steerText } from './brain-view.js';
import { WEATHER_LABELS, weatherFor } from './weather3d.js';

const data = JSON.parse(document.getElementById('campaign-data').textContent);
const root = document.querySelector('[data-campaign]');
const $ = (selector, scope = root) => scope.querySelector(selector);
const R = data.rules;
const T = data.tracks;
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const motion = matchMedia('(prefers-reduced-motion: reduce)');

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
    // Only the test stage has a transport: the player replays the final run as they like.
    const playButton = $('[data-play]', host);
    const endCard = $('[data-end]', host);
    const seek = $('[data-seek]', host);
    const brainBox = $('[data-brain]', host);
    const rates = host.querySelectorAll('[data-rate]');
    const brainToggle = $('[data-brain-toggle]', host);
    // The brain overlay starts folded on a phone, where it would cover most of the picture.
    if (brainBox && matchMedia('(max-width: 700px)').matches) setBrainOpen(false);
    function setBrainOpen(open) {
        brainBox.dataset.open = String(open);
        brainToggle?.setAttribute('aria-expanded', String(open));
        if (open) updateBrain();
    }
    brainToggle?.addEventListener('click', () => setBrainOpen(brainBox.dataset.open !== 'true'));
    const ctx = canvas.getContext('2d');
    const mode = host.dataset.stage;
    let shown = null;
    let map = null;   // {image, box, scale, x, y}
    let frame = 0;
    let animation = 0;
    let elapsed = 0;     // playback seconds at 1x, so seeking and speed changes keep their place
    let rate = 1;
    let playing = false;
    let ended = null;    // called once when the run reaches its last frame
    let view3d = null;
    let view3dTrack = null;
    let is3d = false;
    let prefer3d = mode === 'test' && !motion.matches;
    try {
        const saved = localStorage.getItem('neuroauta.view');
        if (saved) prefer3d = saved === '3d';
    } catch { /* private mode */ }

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

    /** Where car `i` is: the exam starts from a grid and lets finishers celebrate; training cars just follow their path. */
    const poseOf = (car, at, i) => (mode === 'test' ? poseAt(car, at, i, shown.every, data.stepsPerSecond) : carAt(car.path, at));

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
            ctx.lineTo(...toScreen(...poseOf(car, frame, i)));
            ctx.strokeStyle = i === best ? 'rgba(255, 255, 255, 0.75)' : 'rgba(200, 205, 210, 0.35)';
            ctx.lineWidth = i === best ? 2 : 1.4;
            ctx.stroke();
        });
        const order = cars.map((_, i) => i).filter((i) => i !== best).concat(cars[best] ? [best] : []);
        for (const i of order) {
            const car = cars[i];
            const [x, y, angle] = poseOf(car, frame, i);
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

    /** The leading car's network at this frame. Only the test replay carries a brain trace. */
    function updateBrain() {
        if (!brainBox) return;
        const brains = shown?.brains;
        brainBox.hidden = !brains?.length || shown.cars.length === 0;
        if (brainBox.hidden) return;
        // One trace row per path point; after the car stops the last row stays.
        if (brainBox.dataset.open !== 'true') {
            $('[data-brain-car]', brainBox).textContent = String(shown.best + 1);
            return;
        }
        const brain = brains[Math.min(brains.length - 1, shown.best)];
        const row = brain.trace[Math.max(0, Math.min(brain.trace.length - 1, Math.floor(frame)))];
        drawBrain($('[data-brain-canvas]', brainBox), row, brain);
        const outputsAt = inputCount(brain.genome.length, brain.hidden) + brain.hidden;
        const steer = row[outputsAt];
        // The pedal the car really pressed comes after the outputs (Simulation::flatTrace).
        const throttle = row[outputsAt + 2] ?? 0;
        $('[data-brain-car]', brainBox).textContent = String(shown.best + 1);
        $('[data-steer]', brainBox).textContent = steerText(steer);
        $('[data-steer-gauge]', brainBox).style.setProperty('--v', steer);
        $('[data-throttle]', brainBox).textContent = percent(Math.max(0, throttle));
        $('[data-throttle-gauge]', brainBox).style.setProperty('--v', Math.max(0, throttle));
        $('[data-brake]', brainBox).textContent = percent(Math.max(0, -throttle));
        $('[data-brake-gauge]', brainBox).style.setProperty('--v', Math.max(0, -throttle));
    }

    function drawFrame() {
        if (!shown) return;
        if (is3d && view3d) view3d.render(frame);
        else draw2d();
        clock.textContent = (Math.min(frame, shown.last) * shown.every / data.stepsPerSecond).toFixed(1).replace('.', ',');
        if (seek) seek.value = String(frame);
        updateBrain();
    }

    function setPlaying(on) {
        playing = on;
        if (!playButton) return;
        const label = on ? 'Pauza' : frame >= (shown?.last ?? 0) ? 'Znovu' : 'Přehrát';
        playButton.dataset.state = on ? 'pause' : frame >= (shown?.last ?? 0) ? 'again' : 'play';
        playButton.setAttribute('aria-label', label);
        playButton.querySelector('span').textContent = label;
    }

    const skip = $('[data-skip-intro]', host);
    const introLabel = $('[data-intro-label]', host);
    const ident = $('[data-ident]', host);
    const title = $('.cp-title', host);
    let intro = null;

    function closeIntro() {
        if (!intro) return;
        cancelAnimationFrame(animation);
        intro.observer.disconnect();
        intro = null;
        host.classList.remove('is-intro');
        if (document.activeElement === skip) playButton.focus({ preventScroll: true });
        ident.classList.remove('is-map');
        skip.hidden = true;
        introLabel.hidden = true;
        ident.hidden = true;
    }

    // The map broadcast also works on devices without WebGL. Rasterize each
    // shot once, then pan the cached image rather than rebuilding the road.
    function mapIntro(spot, index, t) {
        const { width, height } = canvas;
        const car = index > 0 ? (index - 1) % shown.cars.length : -1;
        if (!width || !height || !map) return car;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, width, height);
        if (!index) {
            const zoom = .84 + t * .1;
            const image = map.image;
            ctx.drawImage(image, (width - image.width * zoom) / 2, (height - image.height * zoom) / 2,
                image.width * zoom, image.height * zoom);
            return car;
        }
        const [x, y, angle] = spot;
        const size = index < 0 ? 80 : 12;
        const box = { x: Math.floor(x) - size / 2, y: Math.floor(y) - size / 2, width: size, height: size };
        if (index !== intro.index || !intro.image) {
            intro.image = drawTrack(shown.track, box, Math.min(1400, width) / size / CELL, { crisp: true });
        }
        const scale = Math.max(width, height) * (1.14 + .22*t) / size;
        ctx.drawImage(intro.image, width/2 - (x - box.x)*scale, height/2 - (y - box.y)*scale, size*scale, size*scale);
        if (car >= 0) {
            ctx.setTransform(scale / CELL, 0, 0, scale / CELL, width/2, height/2);
            const { offset, smoke } = gridArrival(t, motion.matches);
            ctx.save();
            ctx.rotate(angle);
            ctx.translate(offset * CELL * .32, 0);
            if (smoke > 0) {
                const radius = 2 + t * 3;
                const plume = ctx.createRadialGradient(-9, 0, 0, -9, 0, radius);
                plume.addColorStop(0, `rgba(225,232,240,${smoke})`);
                plume.addColorStop(1, 'rgba(225,232,240,0)');
                ctx.fillStyle = plume;
                ctx.fillRect(-9-radius, -radius, radius*2, radius*2);
            }
            drawPortrait(ctx, 0, shown.grid[car]);
            ctx.restore();
        }
        return car;
    }

    function startIntro(spots) {
        const track = shown.track;
        const weather = WEATHER_LABELS[weatherOf(track.id)];
        const countries = {
            monaco: 'Monacké knížectví', silverstone: 'Velká Británie', spa: 'Belgie', 'monza-gp': 'Itálie',
            suzuka: 'Japonsko', nordschleife: 'Německo', baku: 'Ázerbájdžán', 'red-bull-ring': 'Rakousko',
            zandvoort: 'Nizozemsko', imola: 'Itálie', bahrain: 'Bahrajn',
        };
        $('small', title).textContent = countries[track.circuit] ?? 'Testovací jízda';
        $('strong', title).textContent = track.name;
        title.style.setProperty('--title-size', Math.min(12, 118 / track.name.length) + 'cqw');
        $('span', title).textContent = lengthOf(track) + '   /   ' + weather;
        title.hidden = false;
        ident.hidden = true;
        const observer = new IntersectionObserver(([entry]) => {
            if (intro?.observer !== observer) return;
            cancelAnimationFrame(animation);
            intro.before = null;
            if (entry.intersectionRatio >= .25) animation = requestAnimationFrame(tick);
        }, { threshold: .25 });
        intro = { observer, before: null, time: 0 };
        host.classList.add('is-intro');
        skip.hidden = false;
        introLabel.hidden = true;
        const tick = (now) => {
            intro.time += (now - (intro.before ?? now)) / 1000;
            intro.before = now;
            ident.hidden = false;
            const shot = introShot(intro.time);
            if (!shot) return play();
            // Face across Baku's waterfront straight to include the bay in the flyover.
            const spot = is3d && shot.index === -1 && track.circuit === 'baku'
                ? [242, 154, 0.1] : spots[Math.max(0, shot.index - 1)];
            const car = (is3d ? view3d.renderIntro : mapIntro)(spot, shot.index, shot.progress);
            if (shot.index !== intro.index && shot.index >= 0) {
                title.hidden = true;
                if (shot.index === 0) ident.classList.add('is-map');
                else ident.classList.remove('is-map');
                introLabel.hidden = false;
                const location = track.circuit === 'nordschleife'
                    ? ['Nordschleife', 'Flugplatz', 'Exmühle', 'Döttinger Höhe'][shot.index]
                    : track.name;
                $('b', introLabel).textContent = car < 0 ? 'GT' : String(car + 1).padStart(2, '0');
                $('small', introLabel).textContent = car < 0 ? 'Před startem · ' + lengthOf(track)
                    : track.name + ' / ' + WEATHER_LABELS[weatherOf(track.id)];
                $('strong', introLabel).textContent = location === track.name && car >= 0 ? 'Auto ' + (car + 1) : location;
            }
            intro.index = shot.index;
            animation = requestAnimationFrame(tick);
        };
        observer.observe(is3d ? stage3d : canvas);
    }

    if (skip) document.addEventListener('visibilitychange', () => {
        if (intro) intro.before = null;
    });
    skip?.addEventListener('click', play);
    if (skip) document.addEventListener('keydown', (event) => {
        if (intro && event.key === 'Escape') play();
    });

    function showEnd(on) {
        if (!endCard) return;
        endCard.hidden = !on || !shown;
        if (endCard.hidden) return;
        const note = endNote(shown.cars);
        endCard.querySelector('strong').textContent = note.title;
        endCard.querySelector('span').textContent = note.sub;
        const list = $('[data-podium]', endCard);
        if (!list) return;
        list.hidden = mode !== 'test' || !shown.cars.length;
        if (list.hidden) return;
        list.replaceChildren(...podium(shown.cars, data.stepsPerSecond).slice(0, 3).map((entry) => {
            const paint = shown.grid?.[entry.index]?.paint;
            const item = tag('li', { 'data-place': String(entry.place), class: entry.finished ? '' : 'is-out' });
            item.append(
                tag('b', {}, String(entry.place)),
                tag('strong', {}, `Auto ${entry.index + 1}`),
                tag('span', {}, entry.finished ? entry.time : `${OUTCOME[entry.outcome] ?? 'Nedojelo'} ${percent(entry.progress)}`),
                tag('small', {}, entry.gap ?? ''),
            );
            if (paint !== undefined) item.style.setProperty('--paint', '#' + paint.toString(16).padStart(6, '0'));
            return item;
        }));
    }

    function play() {
        if (intro) {
            closeIntro();
            drawFrame();
        }
        cancelAnimationFrame(animation);
        showEnd(false);
        if (!shown) return;
        if (frame >= shown.last) elapsed = 0;
        setPlaying(true);
        let before = performance.now();
        const tick = (now) => {
            elapsed += Math.max(0, now - before) / 1000 * rate;
            before = now;
            frame = playbackFrame(elapsed, data.stepsPerSecond, shown.every, mode, shown.last);
            drawFrame();
            if (frame === shown.last) {
                setPlaying(false);
                showEnd(true);
                const done = ended;
                ended = null;
                done?.();
                return;
            }
            animation = requestAnimationFrame(tick);
        };
        animation = requestAnimationFrame(tick);
    }

    function pause() {
        cancelAnimationFrame(animation);
        setPlaying(false);
    }

    motion.addEventListener('change', () => {
        if (!motion.matches || !shown || (!intro && !playing)) return;
        closeIntro();
        pause();
        run();
    });

    function run(onEnd) {
        clockLabel.textContent = mode === 'training' ? 'Záznam ×2' : 'Záznam';
        elapsed = 0;
        ended = onEnd ?? null;
        if (seek) seek.max = String(shown.last);
        showEnd(false);
        if (motion.matches) {
            frame = shown.last;
            drawFrame();
            setPlaying(false);
            showEnd(true);
            return;
        }
        const spots = photoSpots[shown.track.circuit];
        if (mode === 'test' && spots && shown.cars.length) {
            frame = 0;
            drawFrame();
            setPlaying(false);
            startIntro(spots);
        } else play();
    }

    endCard?.querySelector('[data-replay]').addEventListener('click', () => { if (shown) run(); });
    playButton?.addEventListener('click', () => {
        if (playing) pause();
        else if (!motion.matches && shown && frame >= shown.last) run();
        else play();
    });
    seek?.addEventListener('input', () => {
        if (!shown) return;
        frame = Math.min(shown.last, Number(seek.value));
        if (intro) play();
        showEnd(frame >= shown.last && !playing);
        elapsed = playbackSeconds(frame, data.stepsPerSecond, shown.every, mode);
        drawFrame();
        if (!playing) setPlaying(false);
    });
    rates.forEach((b) => b.addEventListener('click', () => {
        rate = Number(b.dataset.rate);
        rates.forEach((r) => r.setAttribute('aria-pressed', String(r === b)));
    }));

    async function load3d(replay) {
        if (view3d && view3dTrack === replay.track) return;
        view3d?.dispose();
        view3d = null;
        const module = await import('./replay3d.js');
        if (shown !== replay) return;
        const view = await module.createReplay3D(stage3d, replay.track, {
            pathEvery: replay.every,
            weather: weatherOf(replay.track.id),
            poseOf: (car, at, i) => poseOf(car, at, i),
            // The broadcast cut to another car: the tower and the brain panel follow it.
            onFocus: (i) => {
                if (!shown) return;
                shown.best = i;
                host.querySelectorAll('[data-tower] li').forEach((li) => li.classList.toggle('is-followed', Number(li.dataset.car) === i));
            },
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
                view3d.setCars(replay.cars, replay.best, replay.grid);
                // Without a picked car the exam is a broadcast that cuts between the cars still racing.
                view3d.setAutoFocus(mode === 'test' && replay.picked === null);
                if (mode === 'test' && !motion.matches) view3d.prepareIntro(photoSpots[replay.track.circuit]);
                if (mode === 'test') await view3d.ready;
                if (shown !== replay) return;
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
        if (intro) play();
        try { localStorage.setItem('neuroauta.view', b.dataset.view); } catch { /* private mode */ }
        setView(b.dataset.view === '3d');
    }));
    cams.addEventListener('click', (event) => {
        const button = event.target.closest('[data-cam]');
        if (button && view3d) {
            if (intro) play();
            view3d.setCamera(button.dataset.cam);
            drawFrame();
        }
    });
    // Fullscreen takes the whole stage, transport included, so the replay stays controllable.
    const fullButton = $('[data-fullscreen]', host);
    if (fullButton && !host.requestFullscreen) fullButton.hidden = true;
    const toggleFull = () => (document.fullscreenElement === host ? document.exitFullscreen() : host.requestFullscreen()).catch(() => {});
    fullButton?.addEventListener('click', toggleFull);
    if (fullButton) document.addEventListener('keydown', (event) => {
        if (event.key !== 'f' || event.ctrlKey || event.metaKey || event.altKey || !shown) return;
        if (event.target.closest?.('input, textarea, select, [contenteditable]')) return;
        toggleFull();
    });
    document.addEventListener('fullscreenchange', () => {
        fullButton?.setAttribute('aria-pressed', String(document.fullscreenElement === host));
        if (!shown) return;
        fit();
        view3d?.resize();
        if (!intro) drawFrame();
    });
    window.addEventListener('resize', () => {
        if (!shown) return;
        fit();
        view3d?.resize();
        if (!intro) drawFrame();
    });

    return {
        async show({ track, cars, every, brains, onEnd, focus = null }) {
            closeIntro();
            cancelAnimationFrame(animation);
            const ready = cars.map((car) => ({ ...car, finished: car.finished ?? car.outcome === 'finished' }));
            const scores = ready.map((car) => (car.finished ? 2 - car.path.length / 1e6 : car.progress ?? 0));
            const best = scores.indexOf(Math.max(...scores));
            // A car the player picked is followed instead of the leader.
            const followed = focus !== null && ready[focus] ? focus : Math.max(0, best);
            const end = Math.max(1, ...ready.map((c) => c.path.length - 1));
            // In the exam a finished car drives on past the line and celebrates before the results.
            const party = mode === 'test' && ready.some((c) => c.finished) ? Math.ceil(celebrationFrames(every, data.stepsPerSecond)) : 0;
            const lastFinish = Math.max(0, ...ready.filter((c) => c.finished).map((c) => c.path.length - 1));
            shown = { track, cars: ready, best: followed, picked: focus !== null && ready[focus] ? focus : null, every, brains, last: Math.max(end, lastFinish + party) };
            // The same genome keeps its team colours across every test circuit.
            if (mode === 'test') shown.grid = gridLiveries(campaign.id - 1);
            const current = shown;
            frame = 0;
            fit();
            if (prefer3d) await setView(true);
            if (shown === current) run(onEnd);
        },
        get best() { return shown?.best ?? 0; },
        stop() { closeIntro(); cancelAnimationFrame(animation); playing = false; shown = null; showEnd(false); },
    };
}

/** This campaign's weather on a track: random per campaign, the same on every reload. Only the 3D view shows it. */
function weatherOf(trackId) {
    return weatherFor(campaign?.id ?? 0, trackId);
}

/** The lower third and the timing tower of a stage. */
function caption(host, { title, sub, gen, rows }) {
    $('[data-third]', host).textContent = title;
    $('[data-third-sub]', host).textContent = sub;
    $('[data-gen]', host).textContent = gen;
    $('[data-tower]', host).replaceChildren(...rows.map((row, i) => {
        const li = tag('li');
        li.dataset.car = String(row.car);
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

/** The preset that generalized best in the sweep (6.2 of 9 unseen tracks over six seeds). */
const RECOMMENDED = { tracks: ['Monako', 'Monza GP', 'Spa-Francorchamps'], curve: 'decay' };
const plan = {
    phases: [],
    start: R.starts[0],
    method: R.methods[0],
    curve: R.curves.includes(RECOMMENDED.curve) ? RECOMMENDED.curve : R.curves[0],
    style: R.styles?.[0] ?? 'distance_time',
};
/** Each choice group of the plan and the plan field it sets. */
const CHOICE_KEYS = { starts: 'start', methods: 'method', curves: 'curve', styles: 'style' };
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

/** Fills the stints with the recommended tracks that are in the pool, budget split evenly. */
function recommendedPhases() {
    plan.phases = RECOMMENDED.tracks
        .map((name) => data.pool.find((id) => T[id]?.name === name))
        .filter((id) => id !== undefined)
        .slice(0, R.maxTracks)
        .map((track_id) => ({ track_id, generations: 0, cars: 0 }));
    rebalance();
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

// ---------- saved brains ----------

/** The player's kept brains: extra Start buttons, and a list to throw them away from. */
const saved = data.saved;
const startGroup = root.querySelector('[data-choice="starts"]');

function renderSaved() {
    // Mozek 1-3 are the player's own slots: a kept brain fills one, an empty one only explains itself.
    const locked = $('[data-lock]').hidden;
    startGroup.querySelectorAll('[data-slot]').forEach((button, i) => {
        const brain = saved[i];
        button.textContent = brain ? brain.name : 'Prázdné místo';
        if (brain) {
            button.dataset.value = brain.start;
            button.removeAttribute('aria-disabled');
            button.disabled = locked;
        } else {
            delete button.dataset.value;
            button.setAttribute('aria-disabled', 'true');
            button.disabled = false;
        }
        button.setAttribute('aria-pressed', String(Boolean(brain) && plan.start === brain.start));
    });
    if (!saved.some((brain) => brain.start === plan.start) && plan.start.startsWith('saved:')) selectStart(R.starts[0]);
    showHint(startGroup);

    const list = $('[data-saved-list]');
    list.replaceChildren(...saved.map((brain) => {
        const item = tag('li', {}, brain.name);
        item.append(tag('button', { type: 'button', 'data-forget': String(brain.id), 'aria-label': `Smazat mozek ${brain.name}` }, 'Smazat'));
        return item;
    }));
    list.prepend(tag('li', { class: 'cp-saved-count' }, `Uložené mozky ${saved.length}/${data.savedLimit}`));
    list.hidden = saved.length === 0;
}

function selectStart(value) {
    plan.start = value;
    startGroup.querySelectorAll('[data-value]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.value === value)));
    showHint(startGroup);
}

/**
 * The text under a choice group speaks about one option: the pressed one, or an empty slot
 * the player poked. The panel's notch points at that button through --at.
 */
function showHint(group, button = group.querySelector('[aria-pressed="true"]')) {
    const panel = group.parentElement.querySelector('[data-hint]');
    if (!panel) return;
    panel.hidden = !button;
    if (!button) return;
    const hints = JSON.parse(panel.dataset.hint);
    const brain = saved.find((b) => b.start === button.dataset.value);
    const text = button.dataset.slot === undefined
        ? hints[button.dataset.value]
        : brain ? hints[':saved'].replace('{name}', brain.name) : hints[':empty'];
    $('[data-hint-lead]', panel).textContent = button.textContent;
    $('[data-hint-text]', panel).textContent = text ?? '';
    panel.dataset.for = button.dataset.value ?? 'empty';
    const box = panel.getBoundingClientRect();
    const at = button.getBoundingClientRect();
    panel.style.setProperty('--at', `${Math.round(at.left + at.width / 2 - box.left)}px`);
}

$('[data-saved-list]').addEventListener('click', async (event) => {
    const button = event.target.closest('[data-forget]');
    if (!button) return;
    const error = $('[data-error]');
    button.disabled = true;
    error.hidden = true;
    try {
        await getJson(`/mozky/${button.dataset.forget}`, { method: 'DELETE' });
        saved.splice(saved.findIndex((brain) => String(brain.id) === button.dataset.forget), 1);
        renderSaved();
        renderKeep();
    } catch (failure) {
        error.textContent = failure.message;
        error.hidden = false;
        button.disabled = false;
    }
});

/** The row under the verdict that keeps the best car of a finished campaign in the account. */
function renderKeep() {
    const keep = $('[data-keep]');
    if (!keep || !campaign) return;
    const button = $('[data-keep-button]', keep);
    const note = $('[data-keep-note]', keep);
    const mine = saved.find((brain) => brain.campaign === campaign.id);
    const full = saved.length >= data.savedLimit;
    button.disabled = Boolean(mine) || full;
    button.textContent = mine ? 'Uloženo v účtu' : 'Uložit mozek auta 1';
    note.textContent = mine
        ? `Najdeš ho v plánu příští kampaně jako „${mine.name}“.`
        : full
            ? `Máš plno (${data.savedLimit}/${data.savedLimit}). Smaž nějaký mozek v plánu nové kampaně.`
            : `Nejlepší auto téhle kampaně. Příští kampaň z něj můžeš začít. Místa ${saved.length}/${data.savedLimit}.`;
}

async function keepBrain(event) {
    const button = event.currentTarget;
    const note = $('[data-keep-note]');
    button.disabled = true;
    try {
        const brain = await getJson(`/kampan/${campaign.id}/mozek`, { method: 'POST' });
        if (!saved.some((b) => b.id === brain.id)) saved.push({ ...brain, campaign: campaign.id });
        renderSaved();
    } catch (failure) {
        note.textContent = failure.message;
        button.disabled = false;
        return;
    }
    renderKeep();
}

for (const group of root.querySelectorAll('[data-choice]')) {
    const key = CHOICE_KEYS[group.dataset.choice];
    group.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button || button.disabled) return;
        if (button.getAttribute('aria-disabled') === 'true') {
            showHint(group, button);
            return;
        }
        plan[key] = button.dataset.value;
        group.querySelectorAll('[data-value]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        showHint(group, button);
    });
    // Buttons wrap differently at each width, so the notch follows them.
    new ResizeObserver(() => showHint(group)).observe(group);
    // The page marks the first option; the plan may start on another (the recommended curve).
    if (key !== 'start') {
        group.querySelectorAll('[data-value]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.value === plan[key])));
        showHint(group);
    }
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
    // Keep the made choices in the plan too, so a redraw of the saved-brain buttons and a
    // later "Nová kampaň" both start from what the buttons show.
    Object.assign(plan, { start: locked.start, method: locked.method, curve: locked.curve, style: locked.style ?? 'distance_time' });
    renderPlan();
    $('[data-budget]').hidden = true;
    for (const group of root.querySelectorAll('[data-choice]')) {
        const value = locked[CHOICE_KEYS[group.dataset.choice]] ?? (group.dataset.choice === 'styles' ? 'distance_time' : undefined);
        group.querySelectorAll('[data-value]').forEach((b) => {
            b.setAttribute('aria-pressed', String(b.dataset.value === value));
            b.disabled = true;
        });
        showHint(group);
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
            sub: `${which[0].toUpperCase() + which.slice(1)} tratě ${moment.phase} · ${moment.cars} aut v generaci · ${WEATHER_LABELS[weatherOf(moment.track)]}`,
            gen: `GEN ${moment.generation}`,
            rows: replay.cars
                .map((car, k) => ({ car, k }))
                .sort((a, b) => (b.car.finished - a.car.finished) || (a.car.finished ? a.car.steps - b.car.steps : b.car.progress - a.car.progress))
                .slice(0, 4)
                .map(({ car, k }) => ({ car: k, name: `Auto ${k + 1}`, ok: car.finished, state: car.finished ? seconds(car.steps) : percent(car.progress) })),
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
function syncTourMotion() {
    if (motion.matches) touring = false;
    $('[data-tour]').hidden = motion.matches;
}
syncTourMotion();
motion.addEventListener('change', syncTourMotion);
$('[data-tour]').addEventListener('click', tour);

// ---------- 3 · test ----------

/**
 * Each track's best lap against its record, one line per track: "Monza GP  41,77 s / rekord 40,93 s".
 * A track without a record (a player's own) shows only the time.
 */
function records(tracks) {
    const list = tag('ol', { class: 'cp-records', 'aria-label': 'Čas proti rekordu trati' });
    for (const [n, track] of tracks.entries()) {
        const times = track.drives.filter((d) => d.outcome === 'finished').map((d) => d.steps);
        const best = times.length ? Math.min(...times) : null;
        const record = T[track.track_id]?.record ?? null;
        const beaten = best !== null && record !== null && best < record;
        const item = tag('li', { class: beaten ? 'is-record' : best === null ? 'is-dnf' : '', style: `--n: ${n}` });
        item.append(tag('span', { class: 'cp-rec-name' }, track.name));
        item.append(tag('b', {}, best === null ? 'nedojelo' : seconds(best)));
        if (record !== null) item.append(tag('span', { class: 'cp-rec-wr' }, `rekord ${seconds(record)}`));
        if (beaten) item.append(tag('em', {}, 'Nový rekord'));
        else if (best !== null && record !== null) item.append(tag('small', {}, `+${seconds(best - record)}`));
        list.append(item);
    }
    return list;
}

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
    const keep = tag('div', { class: 'cp-keep', 'data-keep': '' });
    const keepButton = tag('button', { type: 'button', 'data-keep-button': '' });
    keepButton.addEventListener('click', keepBrain);
    keep.append(keepButton, tag('p', { 'data-keep-note': '', role: 'status' }));
    verdict.replaceChildren(head, scores, records(exam.tracks), keep);
    renderKeep();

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
        for (const [k, drive] of track.drives.entries()) {
            const ok = drive.outcome === 'finished';
            const cell = tag('td', ok ? {} : { class: 'is-no' });
            // A car's own cell replays the track following only that car.
            const pick = tag('button', { type: 'button', class: 'cp-car', 'data-car': String(k), 'aria-label': `${track.name}: přehrát auto ${k + 1}` });
            pick.append(
                tag('b', { class: ok ? 'is-fin' : drive.outcome === 'crashed' ? 'is-out' : 'is-stop' }, ok ? seconds(drive.steps) : OUTCOME[drive.outcome]),
                tag('small', {}, ok ? 'dojelo' : `${percent(drive.progress)}${drive.landmark ? ' · ' + drive.landmark : ''}`),
            );
            pick.addEventListener('click', (event) => {
                event.stopPropagation();
                playTest(track, k);
                $('[data-stage="test"]').scrollIntoView({ behavior: motion.matches ? 'auto' : 'smooth', block: 'start' });
            });
            cell.append(pick);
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
async function playTest(track, focus = null) {
    const request = ++testRequest;
    test.stop();
    root.querySelectorAll('[data-class] tr[data-track]').forEach((row) => row.toggleAttribute('aria-current', Number(row.dataset.track) === track.track_id));
    root.querySelectorAll('[data-class] [data-car]').forEach((b) => b.setAttribute('aria-pressed', String(focus !== null
        && Number(b.closest('tr').dataset.track) === track.track_id && Number(b.dataset.car) === focus)));
    const loading = $('[data-loading]', testHost);
    loading.hidden = false;
    $('[data-status]', testHost).textContent = '';
    try {
        if (!tests.has(track.track_id)) tests.set(track.track_id, getJson(`/kampan/${campaign.id}/test/${track.track_id}`));
        const replay = await tests.get(track.track_id);
        if (request !== testRequest) return;
        caption(testHost, {
            title: track.name,
            sub: `${track.role === 'train' ? 'Tréninková trať' : 'Nikdy neviděná trať'} · ${WEATHER_LABELS[weatherOf(track.track_id)]}`,
            gen: 'GEN ' + R.generations,
            // Standings: finishers by time, then the rest by how far they got.
            rows: track.drives
                .map((drive, k) => ({ drive, k, ok: drive.outcome === 'finished' }))
                .sort((a, b) => (b.ok - a.ok) || (a.ok ? a.drive.steps - b.drive.steps : b.drive.progress - a.drive.progress))
                .map(({ drive, k, ok }) => ({
                    car: k,
                    name: `Auto ${k + 1}`,
                    ok,
                    state: ok ? seconds(drive.steps) : `${OUTCOME[drive.outcome]} ${percent(drive.progress)}`,
                })),
        });
        $('[data-tower-title]', testHost).textContent = focus === null ? 'Test' : `Auto ${focus + 1}`;
        testHost.querySelectorAll('[data-tower] li').forEach((li) => li.classList.toggle('is-followed', Number(li.dataset.car) === focus));
        await test.show({ track: T[track.track_id], cars: replay.cars, every: data.pathEvery.test, brains: replay.brains, focus });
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
    recommendedPhases();
    $('[data-plan-edit]').hidden = false;
    $('[data-lock]').hidden = false;
    $('[data-budget]').hidden = false;
    $('[data-plan-title]').textContent = 'Kam pošleš svůj rozpočet?';
    root.querySelectorAll('[data-choice] [data-value]').forEach((b) => { b.disabled = false; });
    openPlan();
    root.querySelector('[data-step="plan"]').scrollIntoView({ behavior: motion.matches ? 'auto' : 'smooth' });
});

renderSaved();

if (data.campaign) {
    campaign = { id: data.campaign.id, state: null };
    follow().catch(retry);
} else {
    recommendedPhases();
    openPlan();
}
