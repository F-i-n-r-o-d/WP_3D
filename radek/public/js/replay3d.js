// 3D view of a replay: the same cars and paths as the 2D canvas, drawn with three.js.
// Loaded only when the viewer switches to 3D, so the 2D page stays light.
//
// World units are meters. One grid cell is CELL_M meters, grid x → world x, grid y → world z,
// +y is up. A car angle a (0 = +x, clockwise on screen) points along (cos a, 0, sin a).

import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { KTX2Loader } from 'three/addons/loaders/KTX2Loader.js';
import { MeshoptDecoder } from 'three/addons/libs/meshopt_decoder.module.js';
import { CELL, drawTrack, trackBox } from './track.js';
import { swarmAt } from './replay.js';
import { approachLevel, deckHeight, liftAt } from './overpass.js';
import { tvSightline } from './tv-sightline.js';
import { createDirector, planPosts, pickFocus } from './tv-director.js';
import { GRID_SECONDS } from './campaign-playback.js';
import { planScenery } from './scenery-plan.js';
import { planCity } from './city-plan.js';
import { addCity } from './city3d.js';
import { addRealBuildings, footprintCells } from './real-buildings.js';
import { addTrackside } from './trackside3d.js';
import { createLandscape } from './landscape3d.js';
import { addWeather, skyTint } from './weather3d.js';
import { gridArrival } from './grid-arrival.js';
import { crashPose, createCrashFx, makeCircleTexture } from './crash-fx.js';
import { createSkids } from './skids3d.js';
import { createAmbient } from './ambient3d.js';
import { DESIGNS, buildCar } from './car-designs.js';
import { topThree } from './car-rank.js';

const CELL_M = 2;           // meters per cell: the 7-cell road is 14 m wide, like a real circuit
const STEPS_PER_SECOND = 30; // simulation steps per real second, the same as the race page
const ASSETS = '/assets/racing/';
const PAINT = { car: 0x8f969d, best: 0xffffff, out: 0x4a4e53, ghost: 0xbb72ff };

export const CAMERAS = [
    { id: 'tv', label: 'TV kamera', key: '1' },
    { id: 'chase', label: 'Za autem', key: '2' },
    { id: 'onboard', label: 'Z kokpitu', key: '3' },
    { id: 'heli', label: 'Vrtulník', key: '4' },
    { id: 'overview', label: 'Celá trať', key: '5' },
    { id: 'top', label: 'Shora', key: '6' },
];

const world = (x, y, height = 0) => new THREE.Vector3(x * CELL_M, height, y * CELL_M);
const heading = (angle) => new THREE.Vector3(Math.cos(angle), 0, Math.sin(angle));
// The car model faces +Z; turning +Z by θ around +Y gives (sin θ, 0, cos θ).
const yaw = (angle) => Math.PI / 2 - angle;

// A continuous ribbon with concrete sides. Both the mesh and the cars use deckHeight.
function addOverpass(scene, bridge, ground) {
    const dx = Math.cos(bridge.angle), dy = Math.sin(bridge.angle);
    const strip = (left, right, bottom, top, color) => {
        const points = [], indices = [];
        for (let i = 0; i <= 36; i++) {
            const along = i - 18;
            for (const [offset, height] of [[left, bottom], [right, top]]) {
                const x = bridge.x + along * dx - offset * dy;
                const y = bridge.y + along * dy + offset * dx;
                points.push(...ground(x, y, deckHeight(along) + height).toArray());
            }
            const n = i * 2;
            if (i) indices.push(n - 2, n - 1, n, n, n - 1, n + 1);
        }
        const geometry = new THREE.BufferGeometry();
        geometry.setAttribute('position', new THREE.Float32BufferAttribute(points, 3));
        geometry.setIndex(indices);
        geometry.computeVertexNormals();
        const mesh = new THREE.Mesh(geometry, new THREE.MeshStandardMaterial({ color, side: THREE.DoubleSide }));
        mesh.castShadow = mesh.receiveShadow = true;
        scene.add(mesh);
    };
    strip(-2.2, 2.2, 0, 0, 0x4a4e53);
    for (const side of [-1, 1]) {
        strip(2.2 * side, 2.2 * side, -0.5, 0.45, 0x919599);
        strip(1.95 * side, 2.05 * side, 0.02, 0.02, 0xecedee);
    }
}

/** FNV-1a over the circuit key, so a circuit always gets the same city layout. */
function stableHash(text) {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

// The import keeps 5 m per cell while the 3D view draws a cell as CELL_M metres, so real
// heights shrink by the same ratio to keep buildings in proportion with their footprints.
const REAL_HEIGHT_SCALE = CELL_M / 5;

/** The circuit's OpenStreetMap buildings, or null when the import has none for it. */
async function loadRealBuildings(circuit) {
    if (!circuit) return null;
    try {
        const response = await fetch(`/data/buildings/${circuit}.json`);
        if (!response.ok) return null;
        const data = await response.json();
        return data.buildings?.length ? data : null;
    } catch {
        return null;
    }
}

/** True when a generated building, grown by `margin` cells on every side, touches a taken cell. */
function overlaps(b, taken, margin) {
    for (let y = b.y - margin; y < b.y + b.d + margin; y++) {
        for (let x = b.x - margin; x < b.x + b.w + margin; x++) if (taken.has(`${x},${y}`)) return true;
    }
    return false;
}

/** Every cell of every building footprint, as "x,y" cell-key strings. */
function footprintSet(buildings) {
    const taken = new Set();
    for (const b of buildings) {
        for (let y = b.y; y < b.y + b.d; y++) {
            for (let x = b.x; x < b.x + b.w; x++) taken.add(`${x},${y}`);
        }
    }
    return taken;
}

/** Drops scenery items whose centre cell stands inside a building footprint. */
function clipScenery(plan, taken) {
    const keep = (item) => !taken.has(`${Math.floor(item.x)},${Math.floor(item.y)}`);
    for (const [key, items] of Object.entries(plan)) {
        if (Array.isArray(items)) plan[key] = items.filter(keep);
    }
    // A camp is a cluster: one tent or the van inside a building drops the whole cluster.
    plan.camps = plan.camps.filter((camp) => camp.tents.every(keep) && (!camp.van || keep(camp.van)));
    return plan;
}

function shorterTurn(diff) {
    while (diff > Math.PI) diff -= 2 * Math.PI;
    while (diff < -Math.PI) diff += 2 * Math.PI;
    return diff;
}

/** Position and angle of a car at a fractional path point, in cells (same as replay.js). */
function carAt(path, frame) {
    const last = path.length - 1;
    const at = Math.floor(frame);
    if (at >= last) return path[last];
    const t = frame - at;
    const [x0, y0, a0] = path[at];
    const [x1, y1, a1] = path[at + 1];
    return [x0 + (x1 - x0) * t, y0 + (y1 - y0) * t, a0 + shorterTurn(a1 - a0) * t];
}

let ktx2;
function loader(renderer) {
    ktx2 ??= new KTX2Loader().setTranscoderPath('/vendor/three/examples/jsm/libs/basis/').detectSupport(renderer);
    return new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).setKTX2Loader(ktx2);
}

/**
 * Creates the 3D view inside `container` and returns its controls:
 * setCars(cars, best), setSwarm(swarm, every, skip), setGhost(path), render(frame),
 * setCamera(id), setFocus(index), setAutoFocus(on), resize(), dispose().
 * `poseOf(car, frame, index)` places a car; by default it follows its path and stops at the end.
 */
export async function createReplay3D(container, track, { pathEvery = 2, onCamera = () => {}, onFocus = () => {}, poseOf = (car, frame) => carAt(car.path, frame), weather = 'sun' } = {}) {
    const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    try {
        return await buildReplay(renderer, container, track, pathEvery, onCamera, onFocus, poseOf, weather);
    } catch (error) {
        releaseRenderer(renderer);
        throw error;
    }
}

function releaseRenderer(renderer) {
    renderer.dispose();
    renderer.forceContextLoss();
    renderer.domElement.remove();
}

async function buildReplay(renderer, container, track, pathEvery, onCamera, onFocus, poseOf, weather) {
    renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
    renderer.toneMapping = THREE.NeutralToneMapping; // keeps hues, where ACES washed the grass to mint
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    container.prepend(renderer.domElement); // before the caption and camera bar, which sit on top or below

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(45, 16 / 10, 0.3, 6000);

    // ---------- city on the three street circuits ----------
    // Monaco and Baku are packed with blocks around the track; Monza gets a sparse fringe of
    // low buildings. Everything else keeps its open landscape.
    const CITY = {
        // OpenStreetMap maps only part of Monaco's blocks, so generated ones fill the gaps.
        monaco: { setback: 2, density: 0.8, minH: 4, maxH: 14, reach: 16, fillsReal: true },
        baku: { setback: 2, density: 0.8, minH: 4, maxH: 10, reach: 14 },
        'monza-gp': { setback: 3, density: 0.15, minH: 2, maxH: 5 },
    };
    // Real OpenStreetMap buildings where the import has them. The generated city stands in for
    // a circuit without that file, and fills the gaps of a circuit marked fillsReal.
    const real = await loadRealBuildings(track.circuit);
    const cityStyle = !real || CITY[track.circuit]?.fillsReal ? CITY[track.circuit] : null;
    let cityPlan = cityStyle
        ? planCity(track.cells, track.width, track.height, { ...cityStyle, seed: stableHash(track.circuit) })
        : [];
    // planCity tries anchors nearest the road first, so the front of the list is the closest
    // to the road; past 4000 the rest would not be seen anyway.
    if (cityPlan.length > 4000) cityPlan = cityPlan.slice(0, 4000);
    const realCells = real ? footprintCells(real) : new Set();
    // A generated block keeps a cell of street from every real building.
    if (real) cityPlan = cityPlan.filter((b) => !overlaps(b, realCells, 1));
    const taken = new Set([...realCells, ...footprintSet(cityPlan)]);

    // ---------- light (colours from the landscape theme, set below) ----------
    const sky = new THREE.HemisphereLight(0xdfe8ee, 0x3a4236, 1.5);
    scene.add(sky);
    const sun = new THREE.DirectionalLight(0xfff4e0, 2.4);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    Object.assign(sun.shadow.camera, { left: -60, right: 60, top: 60, bottom: -60, near: 1, far: 300 });
    sun.shadow.bias = -0.0005;
    scene.add(sun, sun.target);

    // ---------- landscape: hills, the track drawing on them, sky and trees ----------
    const isDrivable = (x, y) => {
        const cx = Math.floor(x), cy = Math.floor(y);
        if (cx < 0 || cy < 0 || cx >= track.width || cy >= track.height) return false;
        return track.cells[cy * track.width + cx] !== '.' && track.cells[cy * track.width + cx] !== 'w';
    };
    const isGrass = (x, y) => {
        const cx = Math.floor(x), cy = Math.floor(y);
        return cx >= 0 && cy >= 0 && cx < track.width && cy < track.height && track.cells[cy * track.width + cx] === '.';
    };

    const box = trackBox(track, 12);
    const maxSize = Math.min(4096, renderer.capabilities.maxTextureSize);
    const scale = Math.min(4, maxSize / (Math.max(box.width, box.height) * CELL));
    // Grass is left transparent and the tyre stacks out: the landscape and the models stand there.
    // Crisp cuts keep the kerb and road edges sharp at the 4096 px texture cap.
    const texture = new THREE.CanvasTexture(drawTrack(track, box, scale, { grass: false, trackside: false, crisp: true }));
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.anisotropy = renderer.capabilities.getMaxAnisotropy();
    const { heightAt, portraitRoad, preparePortraits, highlightCircuit, theme, sky: skyDome } = createLandscape(scene, track, box, texture, CELL_M, weather, (x, y) => taken.has(`${Math.floor(x)},${Math.floor(y)}`), { villages: !real });
    sky.color.setHex(theme.sky);
    sky.groundColor.setHex(theme.ground[0]).multiplyScalar(0.45);
    sky.intensity = 1.1;
    sun.color.setHex(theme.sun);
    sun.intensity = theme.sunPower;
    // Bad weather dims the lights so the scene reads as overcast, not midday sun.
    if (weather === 'rain') {
        sky.color.multiplyScalar(0.6);
        sky.intensity = 0.7;
        sun.intensity *= 0.35;
        sun.color.lerp(new THREE.Color(0x9aa3aa), 0.6);
    } else if (weather === 'snow') {
        sky.color.lerp(new THREE.Color(0xdde3e8), 0.5);
        sky.intensity = 0.85;
        sun.intensity *= 0.55;
        sun.color.lerp(new THREE.Color(0xe6eaee), 0.45);
    }
    /** A point on the ground, in meters, for a point in cells. */
    const ground = (x, y, above = 0) => world(x, y, heightAt(x, y) + above);
    const road = (x, y, angle, level, above = 0) => ground(x, y, above + liftAt(track, x, y, angle, level));
    if (track.bridge) addOverpass(scene, track.bridge, ground);
    const groundY = (v) => heightAt(v.x / CELL_M, v.z / CELL_M);

    const center = ground(box.x + box.width / 2, box.y + box.height / 2);
    // Include the nearer edge of the tilted track when fitting a narrow viewport.
    function overviewPosition(fov) {
        const direction = new THREE.Vector3(0, 3, 2).normalize();
        const halfHeight = Math.max(box.width / camera.aspect, box.height * direction.y) / 2;
        const distance = halfHeight / Math.tan(THREE.MathUtils.degToRad(fov / 2)) + box.height * direction.z / 2;
        return center.clone().addScaledVector(direction, distance * CELL_M);
    }

    // A long circuit seen whole puts the camera kilometres out: past the fixed fog and outside the
    // sky dome. The dome follows the camera and the fog starts behind the far edge of the track.
    const halfSpan = Math.hypot(box.width, box.height) * CELL_M / 2;
    const FOG = { near: scene.fog.near, far: scene.fog.far };
    function keepSkyAround(eye, aerial) {
        skyDome.position.set(eye.x, 0, eye.z);
        // Mist stays close around the car; only the far cameras look through it at the whole track.
        if (weather === 'fog' && !aerial && !['overview', 'top', 'heli'].includes(mode)) {
            scene.fog.near = FOG.near;
            scene.fog.far = FOG.far;
            return;
        }
        const reach = eye.distanceTo(center) + halfSpan;
        scene.fog.far = Math.max(FOG.far, reach * 1.15);
        scene.fog.near = Math.max(FOG.near, scene.fog.far - (FOG.far - FOG.near) * 2);
    }

    // Particle weather follows the camera; purely visual.
    const weatherFx = addWeather(THREE, scene, weather, { camera });
    if (weather === 'fog') {
        weatherFx.applyFog(scene.fog);
        Object.assign(FOG, { near: scene.fog.near, far: scene.fog.far });
    }
    const tint = skyTint(weather);
    if (tint !== null) skyDome.material.color.setHex(tint);

    // Crashes and tyre marks: purely visual, worked out from the replayed paths.
    const crashFx = createCrashFx(THREE, scene);
    const skids = createSkids(THREE, scene, (x, y) => {
        const v = ground(x, y);
        return { x: v.x, z: v.z, h: v.y };
    });
    const along = new THREE.Vector3();

    // Life above the track: a TV helicopter over the followed car, birds, balloons, a drone.
    // Its heights count from the middle of the track, so it sits on this ground, not at sea level.
    const ambientRoot = new THREE.Group();
    ambientRoot.position.y = center.y;
    scene.add(ambientRoot);
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const ambient = createAmbient(THREE, ambientRoot, {
        centre: { x: center.x, z: center.z },
        radius: halfSpan,
        still: motion.matches,
    });
    const ambientFocus = { x: 0, y: 0, z: 0 };

    // ---------- models ----------
    const gltf = loader(renderer);
    const carModel = (await gltf.loadAsync(`${ASSETS}formula-car-lod2.glb`)).scene;
    carModel.traverse((node) => {
        if (node.isMesh) node.castShadow = true;
    });

    /** A copy of the car with its own materials, so its paint and opacity can change on their own. */
    function makeCar(design = null, livery = null) {
        let car;
        if (design) {
            car = buildCar(THREE, design, livery);
            // Measure GLB length once and scale the design group uniformly so all cars match.
            const glbBox = new THREE.Box3().setFromObject(carModel).getSize(new THREE.Vector3());
            const designBox = new THREE.Box3().setFromObject(car).getSize(new THREE.Vector3());
            const scale = glbBox.z / designBox.z;
            car.scale.set(scale, scale, scale);
            // A designed car has a closed cabin, so its onboard camera sits on the roof (a T-cam)
            // instead of behind the driver, where the roof would fill the picture.
            const roof = new THREE.Box3().setFromObject(car).max.y;
            car.userData.eye = { ahead: 0, up: roof + 0.15 };
        } else {
            car = carModel.clone(true);
            // The open formula car: just above the driver's helmet.
            car.userData.eye = { ahead: -0.9, up: 1.35 };
        }
        const paints = [];
        const all = [];
        car.traverse((node) => {
            if (!node.isMesh) return;
            const materials = Array.isArray(node.material) ? node.material : [node.material];
            const copies = materials.map((material) => {
                const copy = material.clone();
                all.push(copy);
                if (material.name.startsWith('paint_primary')) {
                    copy.userData.livery = copy.color.getHex();
                    paints.push(copy);
                }
                return copy;
            });
            // A designed car's own materials are used only by this car, so free them now.
            if (design) materials.forEach((material) => material.dispose());
            node.material = Array.isArray(node.material) ? copies : copies[0];
        });
        let shownColor = null;
        let shownOpacity = 1;
        // A GLB car shares geometry with the loaded model; a designed car owns its geometry too.
        car.userData.dispose = () => {
            all.forEach((material) => material.dispose());
            if (design && car.traverse) {
                car.traverse((obj) => {
                    if (obj.isMesh && obj.geometry) obj.geometry.dispose();
                });
            }
        };
        if (design) {
            car.userData.paint = (color) => {
                if (color === shownColor) return;
                shownColor = color;
                if (color === PAINT.out) {
                    paints.forEach((material) => material.color.setHex(PAINT.out));
                } else {
                    paints.forEach((material) => material.color.setHex(material.userData.livery));
                }
            };
        } else {
            car.userData.paint = (color) => {
                if (color === shownColor) return;
                shownColor = color;
                paints.forEach((material) => material.color.setHex(color));
            };
        }
        // Cars of one generation never touch each other in the simulation, so a car close to the
        // followed one is drawn as a see-through ghost instead of blocking the view.
        car.userData.opacity = (opacity) => {
            if (Math.abs(opacity - shownOpacity) < 0.02) return;
            shownOpacity = opacity;
            const ghost = opacity < 0.99;
            for (const material of all) {
                material.opacity = opacity;
                if (material.transparent !== ghost) {
                    material.transparent = ghost;
                    material.depthWrite = !ghost;
                    material.needsUpdate = true;
                }
            }
            car.traverse((node) => { if (node.isMesh) node.castShadow = !ghost; });
        };
        return car;
    }

    // Scenery, loaded after the cars so the replay shows sooner. Only visual: the simulation never sees it.
    const plan = clipScenery(planScenery(track), taken);
    const trackside = addTrackside(scene, plan, ground);
    const realCity = real && addRealBuildings(THREE, scene, real, { heightAt, cellWorld: CELL_M, heightScale: REAL_HEIGHT_SCALE });
    const generatedCity = addCity(THREE, scene, cityPlan, (x, y) => ({ x: x * CELL_M, z: y * CELL_M }), heightAt);
    // The ODbL asks for visible credit wherever the OpenStreetMap buildings are shown.
    const credit = real ? document.createElement('small') : null;
    if (credit) {
        credit.className = 'osm-credit';
        credit.textContent = real.source ?? '© OpenStreetMap contributors';
        container.append(credit);
    }
    const scenery = new AbortController();
    const sceneryReady = placeScenery(gltf, scene, plan, ground, scenery.signal, (group) => renderer.compileAsync(group, camera, scene)).catch(() => {});
    const clearLine = tvSightline(plan);
    const noCity = taken.size === 0;
    /** False when the post cell, or a cell between the post and the car, is inside a city building. */
    const cityClear = (px, py, x, y) => {
        if (noCity) return true;
        if (taken.has(`${Math.floor(px)},${Math.floor(py)}`)) return false;
        const dx = x - px, dy = y - py;
        const length = Math.hypot(dx, dy);
        // A ray to the centre alone can leave half the car behind a corner.
        if (!length) return true;
        const ox = -dy / length * 0.65, oy = dx / length * 0.65;
        for (let d = 0; d < length; d += 0.5) {
            const t = d / length;
            const cx = px + dx * t, cy = py + dy * t;
            if (taken.has(`${Math.floor(cx)},${Math.floor(cy)}`)
                || taken.has(`${Math.floor(cx + ox * t)},${Math.floor(cy + oy * t)}`)
                || taken.has(`${Math.floor(cx - ox * t)},${Math.floor(cy - oy * t)}`)) return false;
        }
        return true;
    };
    const canFilm = (px, py, x, y) => isGrass(px, py) && clearLine(px, py, x, y) && cityClear(px, py, x, y);
    /** Whether the post at world position `p` sees the car at world position `car` past every building. */
    const sees = (p, car) => {
        const px = p.x / CELL_M, py = p.z / CELL_M, x = car.x / CELL_M, y = car.z / CELL_M;
        return clearLine(px, py, x, y) && cityClear(px, py, x, y);
    };

    // ---------- cars ----------
    let cars = [];
    let best = 0;
    let focus = 0;
    let meshes = [];
    let leaders = [];
    let director = createDirector([], sees); // picks the trackside camera and when to cut
    const aim = new THREE.Vector3();         // where the TV camera points, eased towards the car
    let zoom = null;                         // the TV camera's field of view, eased the same way

    let warming = null; // the compile started by setCars, until it finishes

    // `grid` (optional): one livery per car index, so a test car keeps its body and colours
    // on every circuit whatever its finishing position. Without it the top three get a design by rank.
    function setCars(nextCars, nextBest, grid = null) {
        meshes.forEach((mesh) => {
            scene.remove(mesh);
            mesh.userData.dispose();
        });
        cars.forEach((_, i) => crashFx.hide(i));
        cars = nextCars;
        best = nextBest;
        focus = nextBest;
        skids.setCars(cars);
        leaders = topThree(nextCars);
        meshes = nextCars.map((car, i) => {
            const rank = leaders.indexOf(i);
            const livery = grid?.[i] ?? null;
            const design = livery ? livery.design : rank >= 0 ? DESIGNS[rank] : null;
            const mesh = makeCar(design, livery);
            scene.add(mesh);
            return mesh;
        });
        const longest = nextCars.reduce((a, b) => (b.path.length > a.path.length ? b : a), nextCars[0]);
        const posts = planPosts(longest?.path, { isDrivable, canFilm, ground, urban: !noCity });
        director = createDirector(posts, sees, { urban: !noCity });
        swing = null;
        // A shader compiled during play freezes that frame on a real GPU. Compile every material in
        // the scene now, in parallel off the main thread, and draw once it is done.
        warm();
    }

    function warm() {
        const compiling = renderer.compileAsync(scene, camera).catch(() => {});
        warming = compiling;
        compiling.then(() => { if (warming === compiling) warming = null; });
    }

    /** Build the intro's close-up road tiles and upload their textures before the intro plays. */
    function prepareIntro(spots) {
        if (!spots?.length) return;
        preparePortraits(spots).forEach((texture) => renderer.initTexture(texture));
        warm();
    }

    // ---------- swarm: every other car of the generation ----------
    // One simple body drawn up to a thousand times in a single draw call. The detailed model
    // stays for the replayed cars; from a camera's distance the swarm reads as a field of cars.
    const swarmBody = swarmCarShape();
    const swarmPaint = new THREE.MeshLambertMaterial({ vertexColors: true });
    const swarmColors = { out: new THREE.Color(PAINT.out), home: new THREE.Color(0x22c55e) };
    // A few shades of the field's grey, so a thousand overlapping cars do not melt into one blob.
    const swarmShades = [0.62, 0.74, 0.86, 1].map((light) => new THREE.Color(PAINT.car).multiplyScalar(light * 1.35));
    const instance = new THREE.Object3D();
    let swarm = [];
    let swarmEvery = 1;
    let swarmMesh = null;

    function setSwarm(nextSwarm, every = 1, skip = new Set()) {
        if (swarmMesh) {
            scene.remove(swarmMesh);
            swarmMesh.dispose();
            swarmMesh = null;
        }
        // The replayed cars already have their own model.
        swarm = nextSwarm.filter((car, id) => !skip.has(id));
        swarmEvery = every;
        if (!swarm.length) return;
        swarmMesh = new THREE.InstancedMesh(swarmBody, swarmPaint, swarm.length);
        swarmMesh.frustumCulled = false; // the instances move, so the first bounding box would be wrong
        scene.add(swarmMesh);
    }

    function poseSwarm(frame, near, ghosts) {
        if (!swarmMesh) return;
        swarm.forEach((car, i) => {
            const [x, y, dx, dy, stopped] = swarmAt(car, frame, swarmEvery);
            instance.position.copy(road(x, y, Math.atan2(dy, dx), approachLevel(track, car.path, frame / swarmEvery, true)));
            instance.rotation.set(0, yaw(Math.atan2(dy, dx)), 0);
            // A car right in front of a close camera would block the view, so it is left out.
            const blocks = ghosts && instance.position.distanceTo(near) < 7;
            // A stopped car sinks to a low marker, so the cars still driving stand out.
            instance.scale.set(blocks ? 0 : 1, stopped ? 0.35 : 1, blocks ? 0 : 1);
            instance.updateMatrix();
            swarmMesh.setMatrixAt(i, instance.matrix);
            swarmMesh.setColorAt(i, !stopped ? swarmShades[i % swarmShades.length] : car.finished ? swarmColors.home : swarmColors.out);
        });
        swarmMesh.instanceMatrix.needsUpdate = true;
        swarmMesh.instanceColor.needsUpdate = true;
    }

    // ---------- the record ghost ----------
    // The fastest lap ever driven on this track: a see-through purple car and its line on the road.
    let ghostPath = null;
    let ghostCar = null;
    let ghostLine = null;

    function setGhost(path) {
        if (ghostCar) {
            scene.remove(ghostCar, ghostLine);
            ghostCar.userData.dispose();
            ghostLine.geometry.dispose();
            ghostLine.material.dispose();
            ghostCar = ghostLine = null;
        }
        ghostPath = path;
        if (!path) return;
        ghostCar = makeCar();
        ghostCar.userData.paint(PAINT.ghost);
        ghostCar.userData.opacity(0.55);
        // Short purple dashes painted on the road, one for every third path point.
        const marks = path.filter((point, i) => i % 3 === 0);
        ghostLine = new THREE.InstancedMesh(
            new THREE.PlaneGeometry(2.2, 0.4).rotateX(-Math.PI / 2),
            new THREE.MeshBasicMaterial({ color: PAINT.ghost, transparent: true, opacity: 0.8, depthWrite: false }),
            marks.length,
        );
        marks.forEach(([x, y, angle], i) => {
            instance.position.copy(road(x, y, angle, approachLevel(track, path, i * 3), 0.12));
            instance.rotation.set(0, yaw(angle), 0);
            instance.scale.set(1, 1, 1);
            instance.updateMatrix();
            ghostLine.setMatrixAt(i, instance.matrix);
        });
        ghostLine.frustumCulled = false;
        scene.add(ghostCar, ghostLine);
    }

    function poseGhost(frame) {
        if (!ghostCar) return;
        ghostCar.visible = cars.length > 0;
        ghostLine.visible = cars.length > 0;
        const [x, y, angle] = carAt(ghostPath, frame);
        ghostCar.position.copy(road(x, y, angle, approachLevel(track, ghostPath, frame)));
        pose(ghostCar, ghostPath, frame, x, y, angle);
    }

    function setFocus(index) {
        if (cars[index]) {
            focus = index;
            swing = null;
            director.reset();
        }
    }

    // ---------- broadcast focus ----------
    // With auto focus on, the TV camera cuts between every car still racing, like a real
    // broadcast, instead of following one car. Timers run in replay seconds, not wall clock,
    // so pausing holds the picture.
    let autoFocus = false;
    let focusSince = 0;           // the replay frame the focus last changed at
    let lastCut = false;          // the director's cut flag from the previous frame
    let gridShot = false;         // the wide start-line shot was on in the previous frame
    const setAutoFocus = (on) => {
        autoFocus = !!on;
        focusSince = 0;
    };

    // ---------- cameras ----------
    let mode = 'chase';
    let swing = null;    // the heading the follow cameras look along, eased towards the car's
    let lastRender = 0;
    const lookAt = new THREE.Vector3();

    function setCamera(id) {
        mode = CAMERAS.some((c) => c.id === id) ? id : 'chase';
        swing = null;
        director.reset();
        onCamera(mode);
    }

    function placeCamera(position, angle, speed, eye) {
        // Follow cameras stay a fixed distance from the car and only ease their heading, so they swing
        // smoothly through corners without falling behind. The easing is per second, not per frame.
        const now = performance.now();
        const dt = lastRender === 0 ? 0 : Math.min((now - lastRender) / 1000, 0.25);
        lastRender = now;
        if (swing === null) swing = angle;
        else swing += shorterTurn(angle - swing) * (1 - Math.exp(-5 * dt));

        const forward = heading(mode === 'chase' || mode === 'heli' ? swing : angle);
        let target;
        let fov = 45;
        camera.up.set(0, 1, 0);

        if (mode === 'chase') {
            target = position.clone().addScaledVector(forward, -9.5);
            // Above the car, and never inside a hill behind it.
            target.y = Math.max(position.y + 3.4, groundY(target) + 1.5);
            lookAt.copy(position).addScaledVector(forward, 8).setY(position.y + 1.2);
            fov = 55 + speed * 0.04; // a touch wider at speed
        } else if (mode === 'onboard') {
            // The followed car's own eye point, looking down the nose.
            target = position.clone().addScaledVector(forward, eye.ahead).setY(position.y + eye.up);
            lookAt.copy(position).addScaledVector(forward, 30);
            lookAt.y = groundY(lookAt) + 0.9;
            fov = 72;
        } else if (mode === 'heli') {
            target = position.clone().addScaledVector(forward, -38).add(new THREE.Vector3(14, 46, 14));
            target.y = Math.max(target.y, groundY(target) + 25);
            lookAt.copy(position);
            fov = 34;
        } else if (mode === 'top') {
            // Straight down like the 2D view, north up, following the car.
            target = position.clone().setY(position.y + 95);
            lookAt.copy(position);
            camera.up.set(0, 0, -1);
            fov = 40;
        } else if (mode === 'overview') {
            target = overviewPosition(40);
            lookAt.copy(center);
            fov = 40;
        } else {
            // TV: one trackside camera films the car coming, passing and leaving, then the picture
            // cuts to the next one (tv-director.js). Between cuts it pans and zooms smoothly.
            const { post, cut } = director.update(position, forward, now / 1000);
            lastCut = cut;
            const at = post ?? position.clone().add(new THREE.Vector3(0, 27, 0));
            if (!post) camera.up.set(0, 0, -1);
            const subject = position.clone().setY(position.y + 0.8);
            // Wide enough to show the road around the car, not only the car.
            const wanted = THREE.MathUtils.clamp(THREE.MathUtils.radToDeg(2 * Math.atan(12 / at.distanceTo(position))), 8, 55);
            if (!post || cut || zoom === null) {
                aim.copy(subject);
                zoom = wanted;
            } else {
                aim.lerp(subject, 1 - Math.exp(-9 * dt));
                zoom += (wanted - zoom) * (1 - Math.exp(-3 * dt));
            }
            target = at;
            lookAt.copy(aim);
            fov = zoom;
        }

        camera.position.copy(target);
        camera.fov = fov;
        camera.updateProjectionMatrix();
        camera.lookAt(lookAt);
    }

    // ---------- car body motion (only for the eye; the simulation car has no body) ----------
    const tilt = new THREE.Euler(0, 0, 0, 'YXZ');
    /**
     * Sits the car on the slope and adds body motion: it leans out of corners, squats when it
     * speeds up and dives when it slows down. All from the path, so every replay looks the same.
     */
    function pose(mesh, path, frame, x, y, angle) {
        const fx = Math.cos(angle), fy = Math.sin(angle);
        const lx = Math.sin(angle), ly = -Math.cos(angle); // the car's left side, in cells
        const level = approachLevel(track, path, frame);
        const slopeAhead = (road(x + fx, y + fy, angle, level).y - road(x - fx, y - fy, angle, level).y) / (2 * CELL_M);
        const slopeLeft = (heightAt(x + lx * 0.8, y + ly * 0.8) - heightAt(x - lx * 0.8, y - ly * 0.8)) / (1.6 * CELL_M);

        // Speed and turn per path point, from the points around this frame.
        const [px, py, pa] = carAt(path, Math.max(0, frame - 1));
        const [nx, ny, na] = carAt(path, frame + 1);
        const speedBefore = Math.hypot(x - px, y - py), speedAfter = Math.hypot(nx - x, ny - y);
        const turn = shorterTurn(na - pa) / 2;
        const accel = speedAfter - speedBefore;

        // Pitch: positive tips the nose down. Roll: positive lifts the left side.
        const pitch = -Math.atan(slopeAhead) - THREE.MathUtils.clamp(accel * 0.35, -0.035, 0.035);
        const roll = Math.atan(slopeLeft) - THREE.MathUtils.clamp(turn * speedAfter * 0.25, -0.06, 0.06);
        tilt.set(pitch, yaw(angle), roll);
        mesh.rotation.copy(tilt);
    }

    // ---------- frame ----------
    let speedKmh = 0;

    /**
     * The wide start-line shot: in front of the grid, looking back at every car, until the
     * broadcast hands over to the trackside cameras a couple of seconds in.
     */
    function gridCamera(focusAngle) {
        const mid = meshes[0].position.clone();
        for (let i = 1; i < meshes.length; i++) mid.add(meshes[i].position);
        mid.divideScalar(meshes.length);
        camera.up.set(0, 1, 0);
        camera.position.copy(mid).addScaledVector(heading(focusAngle), 16);
        camera.position.y = Math.max(mid.y + 6, groundY(camera.position) + 4);
        camera.fov = 40;
        camera.updateProjectionMatrix();
        camera.lookAt(mid);
    }

    function render(frame) {
        exhaust.visible = false;
        portraitRoad(null);
        // The broadcast: cut to another racing car when the TV picture cuts.
        if (autoFocus && cars.length) {
            const focusCar = cars[focus];
            const seconds = (frames) => frames * pathEvery / STEPS_PER_SECOND;
            const stoppedFrames = focusCar ? Math.max(0, frame - (focusCar.path.length - 1)) : Infinity;
            if (frame < focusSince) focusSince = frame; // seeked back: the shot starts again here
            const next = pickFocus({
                cars, frame, focus,
                heldSeconds: seconds(frame - focusSince),
                cut: lastCut,
                stoppedSeconds: seconds(stoppedFrames),
            });
            if (next !== focus) {
                setFocus(next);
                focusSince = frame;
                onFocus(next);
            }
        }
        let focusPosition = center;
        let focusAngle = 0;
        const [fx, fy, headingAngle] = cars[focus] ? poseOf(cars[focus], frame, focus) : [0, 0];
        const near = road(fx, fy, headingAngle, approachLevel(track, cars[focus]?.path, frame));
        // Overview and helicopter are far away, so nothing needs to be see-through there.
        // The TV camera films the road, so the cars next to the followed one stay solid.
        const ghosts = mode === 'chase' || mode === 'onboard';

        cars.forEach((car, i) => {
            const [x, y, angle] = poseOf(car, frame, i);
            const mesh = meshes[i];
            mesh.position.copy(road(x, y, angle, approachLevel(track, car.path, frame)));
            pose(mesh, car.path, frame, x, y, angle);
            const stopped = frame >= car.path.length - 1;
            // A crash throws the car: it bounces, rolls and slides on, with a flash, sparks and smoke.
            if (stopped && (car.outcome === 'crashed' || car.crashed)) {
                const age = (frame - (car.path.length - 1)) * pathEvery / STEPS_PER_SECOND;
                const hit = crashPose(age);
                mesh.position.addScaledVector(along.copy(heading(angle)), hit.slide);
                mesh.position.y += hit.lift;
                mesh.rotation.x += hit.pitch;
                mesh.rotation.z += hit.roll;
                crashFx.update(i, mesh.position.x, mesh.position.y, mesh.position.z, angle, age);
            } else {
                crashFx.hide(i);
            }
            mesh.userData.paint(stopped && !car.finished ? PAINT.out : i === best ? PAINT.best : PAINT.car);
            const gap = mesh.position.distanceTo(near);
            const opacity = i === focus || !ghosts ? 1 : THREE.MathUtils.clamp((gap - 6) / 24, 0, 1);
            mesh.visible = opacity > 0.04;
            mesh.userData.opacity(Math.max(opacity, 0.04));
            if (i === focus) {
                focusPosition = mesh.position.clone();
                focusAngle = angle;
                // Speed from the distance between the two path points around this frame.
                const at = Math.min(Math.floor(frame), car.path.length - 2);
                const [ax, ay] = car.path[Math.max(0, at)];
                const [bx, by] = car.path[Math.max(0, at + 1)] ?? car.path[at];
                const cellsPerStep = stopped ? 0 : Math.hypot(bx - ax, by - ay) / pathEvery;
                speedKmh = Math.round(cellsPerStep * CELL_M * STEPS_PER_SECOND * 3.6);
            }
        });

        skids.update(frame);
        poseSwarm(frame, near, ghosts);
        poseGhost(frame);

        if (cars.length) {
            // The wide start-line shot, looking back at the grid, before the director takes over.
            const grid = autoFocus && mode === 'tv' && frame * pathEvery / STEPS_PER_SECOND < GRID_SECONDS;
            if (gridShot && !grid) director.reset(); // the first trackside shot starts afresh
            gridShot = grid;
            if (grid) gridCamera(focusAngle);
            else placeCamera(focusPosition, focusAngle, speedKmh, meshes[focus].userData.eye);
        }
        else {
            camera.up.set(0, 1, 0); // the top camera may have left it pointing north
            camera.position.copy(overviewPosition(camera.fov));
            camera.lookAt(center);
        }
        drawScene(focusPosition);
    }

    // A single reusable plume for the featured car. Normal replay never emits it.
    const exhaust = new THREE.Group();
    exhaust.renderOrder = 2; // The transparent portrait road draws at order 1.
    exhaust.visible = false;
    scene.add(exhaust);
    const vapour = makeCircleTexture(THREE);
    for (let i = 0; i < 10; i++) {
        exhaust.add(new THREE.Sprite(new THREE.SpriteMaterial({
            map: vapour, color: 0xd9e1e6, transparent: true, depthWrite: false,
        })));
    }
    function arrive(car, spot, t) {
        const { offset, smoke } = gridArrival(t, motion.matches);
        const angle = spot[2];
        const x = spot[0] + Math.cos(angle) * offset / CELL_M;
        const y = spot[1] + Math.sin(angle) * offset / CELL_M;
        const point = [x, y, angle];
        car.position.copy(road(x, y, angle));
        pose(car, [point], 0, x, y, angle);
        const pipe = car.userData.exhaust;
        if (!pipe) return;
        for (const wheel of car.children) {
            if (wheel.name === 'wheel') wheel.rotation.x = offset / (car.scale.x * wheel.position.y);
        }
        exhaust.visible = smoke > .001;
        if (!exhaust.visible) return;
        exhaust.position.copy(car.position);
        exhaust.quaternion.copy(car.quaternion);
        exhaust.scale.copy(car.scale);
        exhaust.children.forEach((puff, i) => {
            const age = (t * 1.65 + Math.floor(i / 2) / 5) % 1;
            const side = i % 2 ? 1 : -1;
            puff.position.set(side * (pipe.x + age * .16) + age * age * .45,
                pipe.y + .07 + age * age * .68, pipe.z - .09 - age * 1.85);
            puff.scale.setScalar(.24 + age * 1.16);
            puff.material.opacity = smoke * (1 - age) * Math.min(1, age * 8);
        });
    }

    const raceLight = sky.clone();
    // Stage portraits on the circuit without moving a single recorded path point.
    function renderIntro(spot, index, t) {
        exhaust.visible = false;
        portraitRoad(index > 0 ? spot : null);
        const subject = index > 0 ? leaders[(index - 1) % leaders.length] : -1;
        meshes.forEach((mesh, i) => {
            mesh.visible = i === subject;
            crashFx.hide(i);
        });
        camera.up.set(0, 1, 0);
        let target = center;
        if (index === -1) {
            // Fly across the road tangent, keeping the bend visible above the title.
            const [x, y, angle] = spot;
            target = ground(x, y);
            const forward = heading(angle);
            const across = heading(angle + Math.PI / 2);
            camera.position.copy(target).addScaledVector(forward, -95 + 40*t)
                .addScaledVector(across, 62 - 76*t);
            camera.position.y = Math.max(target.y + 83 - 38*t, groundY(camera.position) + 35);
            target.addScaledVector(forward, 26);
            camera.fov = 54 - 8*t;
        } else if (!index) {
            camera.fov = 46;
            camera.position.copy(overviewPosition(camera.fov)).sub(center).multiplyScalar(1.22 - .12 * t).add(center);
        } else {
            const angle = spot[2];
            const car = meshes[subject];
            car.userData.paint(PAINT.car);
            car.userData.opacity(1);
            arrive(car, spot, t);
            target = car.position.clone();
            target.y += .8;
            // Low front dolly, high rear sweep, then a descending three-quarter view.
            const ring = track.circuit === 'nordschleife';
            const orbit = ring ? [.22 + .73*t, 4.1 - .86*t, -1.31 + 1.05*t] : [.45 + .39*t, 3.65 + .55*t, -1.18 + .62*t];
            const bearing = angle + orbit[index - 1];
            const heights = ring ? [1.3 + .8*t, 9 - 6*t, 3.5 - 2.2*t] : [1.65 + .55*t, 6 - 2*t, 4.4 - 2.6*t];
            const height = heights[index - 1];
            camera.fov = 35 * Math.max(1, 1.4 / camera.aspect);
            camera.position.copy(car.position).addScaledVector(heading(bearing), 8.8 - t);
            if (!sees(camera.position, car.position)) {
                camera.position.copy(car.position).addScaledVector(heading(angle), index === 2 ? -8 : 8);
            }
            camera.position.y = Math.max(car.position.y + height, groundY(camera.position) + 1.3);
        }
        camera.updateProjectionMatrix();
        camera.lookAt(target);
        // Soft studio fill keeps the shaded side readable even in the rain.
        sky.color.setHex(0xf2f6ff);
        sky.groundColor.setHex(0xa6a0a0);
        sky.intensity = index ? 2.4 : 1.5;
        if (!index) highlightCircuit(true);
        drawScene(target, !index);
        if (subject >= 0) {
            for (const wheel of meshes[subject].children) {
                if (wheel.name === 'wheel') wheel.rotation.x = 0;
            }
        }
        if (!index) highlightCircuit(false);
        sky.color.copy(raceLight.color);
        sky.groundColor.copy(raceLight.groundColor);
        sky.intensity = raceLight.intensity;
        return subject;
    }

    function drawScene(focusPosition, aerial = false) {
        // Keep the sharp shadow area around the car the camera looks at.
        sun.position.copy(focusPosition).add(new THREE.Vector3(-60, 110, -40));
        sun.target.position.copy(focusPosition);

        keepSkyAround(camera.position, aerial);
        const nowSeconds = performance.now() / 1000;
        trackside.update(nowSeconds);
        weatherFx.update(nowSeconds, camera.position, aerial);
        if (!motion.matches) ambient.update(nowSeconds, Object.assign(ambientFocus, { x: focusPosition.x, y: focusPosition.y - center.y, z: focusPosition.z }));
        if (!warming) renderer.render(scene, camera);
    }

    function resize() {
        // The container is the broadcast picture: its CSS decides the shape.
        const width = container.clientWidth;
        const height = container.clientHeight;
        renderer.setSize(width, height);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
    }

    function dispose() {
        scenery.abort();
        realCity?.dispose();
        generatedCity.dispose();
        credit?.remove();
        weatherFx.dispose();
        crashFx.dispose();
        ambient.dispose();
        skids.dispose();
        const resources = new Set([texture, swarmBody, swarmPaint, sun.shadow]);
        // The loaded formula car is never added to the scene; its clones share its geometry.
        carModel.traverse((node) => {
            if (node.geometry) resources.add(node.geometry);
            for (const material of [node.material ?? []].flat()) resources.add(material);
        });
        scene.traverse((node) => {
            if (node.isInstancedMesh) resources.add(node);
            if (node.geometry) resources.add(node.geometry);
            if (!node.material) return;
            for (const material of [node.material].flat()) {
                resources.add(material);
                for (const value of Object.values(material)) {
                    if (value?.isTexture) resources.add(value);
                }
            }
        });
        for (const resource of resources) resource.dispose();
        scene.clear();
        releaseRenderer(renderer);
    }

    resize();
    return {
        setCars, prepareIntro, setSwarm, setGhost, setFocus, setCamera, setAutoFocus, render, renderIntro, resize, dispose, sceneryReady,
        get ready() { return warming; },
        get speed() { return speedKmh; },
        get focus() { return focus; },
    };
}

/**
 * A racing car from eight boxes (nose forward along +z, like the loaded model): chassis,
 * side pods, two wings and four dark wheels. It is drawn up to a thousand times, so it has
 * 96 triangles instead of the model's thousands.
 */
function swarmCarShape() {
    const body = [1, 1, 1], tyre = [0.12, 0.12, 0.13];
    // [width x, height y, length z, centre x, y, z, colour]
    const parts = [
        [0.8, 0.42, 4.5, 0, 0.36, 0, body],
        [1.7, 0.4, 1.9, 0, 0.36, -0.3, body],
        [1.8, 0.1, 0.5, 0, 0.14, 2.15, body],
        [1.7, 0.5, 0.25, 0, 0.82, -2.1, body],
        [0.42, 0.66, 0.7, 0.86, 0.33, 1.45, tyre],
        [0.42, 0.66, 0.7, -0.86, 0.33, 1.45, tyre],
        [0.46, 0.7, 0.74, 0.86, 0.35, -1.5, tyre],
        [0.46, 0.7, 0.74, -0.86, 0.35, -1.5, tyre],
    ];
    const positions = [], normals = [], colors = [], index = [];
    for (const [w, h, l, x, y, z, color] of parts) {
        const box = new THREE.BoxGeometry(w, h, l).translate(x, y, z);
        const first = positions.length / 3;
        positions.push(...box.attributes.position.array);
        normals.push(...box.attributes.normal.array);
        for (let i = 0; i < box.attributes.position.count; i++) colors.push(...color);
        index.push(...Array.from(box.index.array, (i) => i + first));
        box.dispose();
    }
    const shape = new THREE.BufferGeometry();
    shape.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
    shape.setAttribute('normal', new THREE.Float32BufferAttribute(normals, 3));
    shape.setAttribute('color', new THREE.Float32BufferAttribute(colors, 3));
    shape.setIndex(index);
    return shape;
}

// Which way each model's front (the side that faces the cars) points in its own file.
const PROPS = {
    stands: { file: 'grandstand-lod1.glb', turn: 0 },
    pitWall: { file: 'pit-wall-lod2.glb', turn: 0 },
    tyres: { file: 'tyre-barrier-lod2.glb', turn: 0 },
    foam: { file: 'foam-barrier-lod2.glb', turn: 0 },
    fences: { file: 'catch-fence-lod2.glb', turn: 0 },
};

/**
 * Puts the planned props (scenery-plan.js) into the scene. Each model loads once and every mesh in
 * it becomes one InstancedMesh, so 100 fence panels cost one draw call, not 100.
 */
async function placeScenery(gltf, scene, plan, ground, signal, compile) {
    // Built off-scene and compiled first, so the props never stall a frame when they appear.
    const stage = new THREE.Group();
    const shadows = (object) => object.traverse((node) => {
        if (node.isMesh) {
            node.castShadow = true;
            node.receiveShadow = true;
        }
    });

    // The gantry spans the road. With rotation yaw(a) the model's X axis lies across the road,
    // so a model that is widest along Z is turned a further quarter.
    const { gantry: g } = plan;
    const gantry = (await gltf.loadAsync(`${ASSETS}start-gantry-lod2.glb`)).scene;
    if (signal.aborted) return;
    const size = new THREE.Box3().setFromObject(gantry).getSize(new THREE.Vector3());
    gantry.scale.setScalar(((g.span + 2) * CELL_M) / Math.max(size.x, size.z));
    gantry.rotation.y = yaw(g.angle) + (size.x >= size.z ? 0 : Math.PI / 2);
    gantry.position.copy(ground(g.x, g.y));
    shadows(gantry);
    stage.add(gantry);

    const up = new THREE.Vector3(0, 1, 0);
    await Promise.all(Object.entries(PROPS).map(async ([name, { file, turn }]) => {
        const items = plan[name];
        if (!items.length) return;
        const model = (await gltf.loadAsync(ASSETS + file)).scene;
        if (signal.aborted) return;
        model.updateMatrixWorld(true);
        // Model +Z turned by θ points along (sin θ, 0, cos θ); we want it to face the road, (-nx, 0, -ny).
        const placements = items.map((item) => new THREE.Matrix4().compose(
            ground(item.x, item.y),
            new THREE.Quaternion().setFromAxisAngle(up, Math.atan2(-item.nx, -item.ny) + turn),
            new THREE.Vector3(1, 1, 1),
        ));
        model.traverse((node) => {
            if (!node.isMesh) return;
            const mesh = new THREE.InstancedMesh(node.geometry, node.material, items.length);
            placements.forEach((placement, k) => mesh.setMatrixAt(k, placement.clone().multiply(node.matrixWorld)));
            mesh.computeBoundingSphere();
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            stage.add(mesh);
        });
    }));
    if (signal.aborted) return;
    await compile(stage);
    if (!signal.aborted) scene.add(stage);
}
