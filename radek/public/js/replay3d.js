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
import { deckHeight, liftAt } from './overpass.js';
import { tvSightline } from './tv-sightline.js';
import { planScenery } from './scenery-plan.js';
import { addTrackside } from './trackside3d.js';
import { createLandscape } from './landscape3d.js';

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
 * setCamera(id), setFocus(index), resize(), dispose().
 */
export async function createReplay3D(container, track, { pathEvery = 2, onCamera = () => {} } = {}) {
    const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    try {
        return await buildReplay(renderer, container, track, pathEvery, onCamera);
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

async function buildReplay(renderer, container, track, pathEvery, onCamera) {
    renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
    renderer.toneMapping = THREE.NeutralToneMapping; // keeps hues, where ACES washed the grass to mint
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    container.prepend(renderer.domElement); // before the caption and camera bar, which sit on top or below

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(45, 16 / 10, 0.3, 6000);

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
    const texture = new THREE.CanvasTexture(drawTrack(track, box, scale, { grass: false, trackside: false }));
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.anisotropy = renderer.capabilities.getMaxAnisotropy();
    const { heightAt, theme } = createLandscape(scene, track, box, texture, CELL_M);
    sky.color.setHex(theme.sky);
    sky.groundColor.setHex(theme.ground[0]).multiplyScalar(0.45);
    sky.intensity = 1.1;
    sun.color.setHex(theme.sun);
    sun.intensity = theme.sunPower;
    /** A point on the ground, in meters, for a point in cells. */
    const ground = (x, y, above = 0) => world(x, y, heightAt(x, y) + above);
    const road = (x, y, angle, above = 0) => ground(x, y, above + liftAt(track, x, y, angle));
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

    // ---------- models ----------
    const gltf = loader(renderer);
    const carModel = (await gltf.loadAsync(`${ASSETS}formula-car-lod2.glb`)).scene;
    carModel.traverse((node) => {
        if (node.isMesh) node.castShadow = true;
    });

    /** A copy of the car with its own materials, so its paint and opacity can change on their own. */
    function makeCar() {
        const car = carModel.clone(true);
        const paints = [];
        const all = [];
        car.traverse((node) => {
            if (!node.isMesh) return;
            const materials = Array.isArray(node.material) ? node.material : [node.material];
            const copies = materials.map((material) => {
                const copy = material.clone();
                all.push(copy);
                if (material.name.startsWith('paint_primary')) paints.push(copy);
                return copy;
            });
            node.material = Array.isArray(node.material) ? copies : copies[0];
        });
        let shownColor = null;
        let shownOpacity = 1;
        // The geometry is shared with the loaded model; only these copied materials belong to this car.
        car.userData.dispose = () => all.forEach((material) => material.dispose());
        car.userData.paint = (color) => {
            if (color === shownColor) return;
            shownColor = color;
            paints.forEach((material) => material.color.setHex(color));
        };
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
    const plan = planScenery(track);
    const trackside = addTrackside(scene, plan, ground);
    const scenery = new AbortController();
    const sceneryReady = placeScenery(gltf, scene, plan, ground, scenery.signal).catch(() => {});
    const clearLine = tvSightline(plan);
    const canFilm = (px, py, x, y) => isGrass(px, py) && clearLine(px, py, x, y);
    /** Whether the post at world position `p` sees the car at world position `car` past every building. */
    const sees = (p, car) => clearLine(p.x / CELL_M, p.z / CELL_M, car.x / CELL_M, car.z / CELL_M);

    // ---------- cars ----------
    let cars = [];
    let best = 0;
    let focus = 0;
    let meshes = [];
    let posts = [];      // TV camera positions along the track
    let post = null;     // the post in use

    function setCars(nextCars, nextBest) {
        meshes.forEach((mesh) => {
            scene.remove(mesh);
            mesh.userData.dispose();
        });
        cars = nextCars;
        best = nextBest;
        focus = nextBest;
        meshes = cars.map(() => {
            const mesh = makeCar();
            scene.add(mesh);
            return mesh;
        });
        posts = tvPosts(cars, isDrivable, canFilm, ground);
        post = null;
        swing = null;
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
            instance.position.copy(road(x, y, Math.atan2(dy, dx)));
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
            instance.position.copy(road(x, y, angle, 0.12));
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
        ghostCar.position.copy(road(x, y, angle));
        pose(ghostCar, ghostPath, frame, x, y, angle);
    }

    function setFocus(index) {
        if (cars[index]) {
            focus = index;
            swing = null;
            post = null;
        }
    }

    // ---------- cameras ----------
    let mode = 'chase';
    let swing = null;    // the heading the follow cameras look along, eased towards the car's
    let lastRender = 0;
    const lookAt = new THREE.Vector3();

    function setCamera(id) {
        mode = CAMERAS.some((c) => c.id === id) ? id : 'chase';
        swing = null;
        post = null;
        onCamera(mode);
    }

    function placeCamera(position, angle, speed) {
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
            // Just above the driver's helmet, looking down the nose.
            target = position.clone().addScaledVector(forward, -0.9).setY(position.y + 1.35);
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
            // TV: the nearest trackside post films the car with a zoom that keeps it the same size.
            // Only posts with a clear view count, so a pit building or a stand never fills the frame.
            const nearest = posts.reduce((found, p) => (
                (!found || p.distanceTo(position) < found.distanceTo(position)) && sees(p, position) ? p : found
            ), null);
            if (!post || !sees(post, position) || (nearest && nearest.distanceTo(position) < post.distanceTo(position) - 6)) post = nearest;
            const at = post ?? position.clone().add(new THREE.Vector3(20, 6, 20));
            target = at;
            lookAt.copy(position).setY(position.y + 0.8);
            fov = THREE.MathUtils.clamp(THREE.MathUtils.radToDeg(2 * Math.atan(7 / at.distanceTo(position))), 6, 50);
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
        const slopeAhead = (road(x + fx, y + fy, angle).y - road(x - fx, y - fy, angle).y) / (2 * CELL_M);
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

    function render(frame) {
        let focusPosition = center;
        let focusAngle = 0;
        const [fx, fy, headingAngle] = cars[focus] ? carAt(cars[focus].path, frame) : [0, 0];
        const near = road(fx, fy, headingAngle);
        // Overview and helicopter are far away, so nothing needs to be see-through there.
        const ghosts = mode === 'chase' || mode === 'onboard' || mode === 'tv';

        cars.forEach((car, i) => {
            const [x, y, angle] = carAt(car.path, frame);
            const mesh = meshes[i];
            mesh.position.copy(road(x, y, angle));
            pose(mesh, car.path, frame, x, y, angle);
            const stopped = frame >= car.path.length - 1;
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

        poseSwarm(frame, near, ghosts);
        poseGhost(frame);

        // Keep the sharp shadow area around the car the camera looks at.
        sun.position.copy(focusPosition).add(new THREE.Vector3(-60, 110, -40));
        sun.target.position.copy(focusPosition);

        if (cars.length) placeCamera(focusPosition, focusAngle, speedKmh);
        else {
            camera.up.set(0, 1, 0); // the top camera may have left it pointing north
            camera.position.copy(overviewPosition(camera.fov));
            camera.lookAt(center);
        }
        trackside.update(performance.now() / 1000);
        renderer.render(scene, camera);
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
        const resources = new Set([texture, swarmBody, swarmPaint, sun.shadow]);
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
        setCars, setSwarm, setGhost, setFocus, setCamera, render, resize, dispose, sceneryReady,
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

/**
 * Trackside TV cameras: every ~90 simulation steps along the longest path, a post stands on the
 * grass 4 m outside the road, 4 m up. Cars are then filmed from the nearest post.
 */
function tvPosts(cars, isDrivable, canFilm, ground) {
    const longest = cars.reduce((a, b) => (b.path.length > a.path.length ? b : a), cars[0]);
    if (!longest) return [];
    const posts = [];
    for (let k = 10; k < longest.path.length; k += 45) {
        const [x, y, angle] = longest.path[k];
        // Try the right side first, then the left; walk out until the road ends, then 2 more cells:
        // in front of the barriers and catch fences, which stand further out.
        for (const side of [1, -1]) {
            const nx = -Math.sin(angle) * side, ny = Math.cos(angle) * side;
            let d = 1;
            while (d < 12 && isDrivable(x + nx * d, y + ny * d)) d++;
            const px = x + nx * (d + 2), py = y + ny * (d + 2);
            if (canFilm(px, py, x, y)) {
                posts.push(ground(px, py, 4));
                break;
            }
        }
    }
    return posts;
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
async function placeScenery(gltf, scene, plan, ground, signal) {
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
    scene.add(gantry);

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
            scene.add(mesh);
        });
    }));
}
