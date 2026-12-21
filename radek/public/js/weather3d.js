// Visual weather for the 3D broadcast: sun, rain, snow, or light fog. Purely cosmetic — the
// simulation never reads it. The three.js work lives inside addWeather (THREE is passed in) so the
// pure helpers here can be imported by node --test without loading three.js.

export const WEATHERS = ['sun', 'rain', 'snow', 'fog'];

// FNV-1a 32-bit hash of a string, turned into a positive integer.
function hashString(text) {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

export const WEATHER_LABELS = { sun: 'Slunce', rain: 'Déšť', snow: 'Sníh', fog: 'Mlha' };

// Light mist: hides distant hills but keeps the followed car (5-20 m away) crisp.
export const FOG_LOOK = { color: 0xc9cfd4, near: 35, far: 260 };

/** Deterministic weather for a run: same seed+track always gives the same kind. */
export function weatherFor(seed, trackId) {
    const pick = hashString(`${seed}:${trackId}`) % WEATHERS.length;
    return WEATHERS[pick];
}

/** Hex tint for the sky/background, or null to leave it unchanged (sun). */
export function skyTint(kind) {
    if (kind === 'rain') return 0x8a949c;
    if (kind === 'snow') return 0xb8c0c6;
    if (kind === 'fog') return 0xc9cfd4;
    return null;
}

// Small deterministic pseudo-random in [0, 1) so particle layout is stable across frames/runs.
function rand01(n) {
    let h = Math.imul(n ^ 0x9e3779b9, 0x85ebca6b);
    h = Math.imul(h ^ (h >>> 13), 0xc2b2ae35);
    return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

// Wrap a coordinate into [center - half, center + half).
function wrap(value, center, half) {
    const span = half * 2;
    let v = (value - (center - half)) % span;
    if (v < 0) v += span;
    return v + (center - half);
}

const NOOP = { update() {}, dispose() {} };

/**
 * Adds weather particles to `scene`. Returns { update(seconds, cameraPosition), dispose() }.
 * Rain/snow follow the camera inside a fixed box so the cost stays constant.
 */
export function addWeather(THREE, scene, kind, { camera } = {}) {
    if (kind === 'rain') return makeRain(THREE, scene, camera);
    if (kind === 'snow') return makeSnow(THREE, scene, camera);
    if (kind === 'fog') return makeFog(THREE, scene, camera);
    return NOOP;
}

function makeRain(THREE, scene, camera) {
    const COUNT = 6000;
    const HALF = 45;    // 90 m box around the camera: drops far away are too thin to see
    const TOP = 50;
    const SPEED = 55;   // m/s, fast fall
    const WIND_X = -4;  // slight slant
    const WIND_Z = -1.5;
    const STREAK = 2.6; // metres of visible streak

    const anchors = new Float32Array(COUNT * 3);
    const positions = new Float32Array(COUNT * 2 * 3);
    const cx = camera?.position?.x ?? 0;
    const cz = camera?.position?.z ?? 0;
    for (let i = 0; i < COUNT; i++) {
        anchors[3 * i] = cx - HALF + rand01(i * 3) * HALF * 2;
        anchors[3 * i + 1] = rand01(i * 3 + 1) * TOP;
        anchors[3 * i + 2] = cz - HALF + rand01(i * 3 + 2) * HALF * 2;
    }

    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    const material = new THREE.LineBasicMaterial({
        color: 0xd4e0ec, transparent: true, opacity: 0.6, depthWrite: false,
    });
    const lines = new THREE.LineSegments(geometry, material);
    lines.frustumCulled = false; // follows the camera, not a fixed bound
    scene.add(lines);

    function writePositions() {
        const dir = 1 / Math.hypot(SPEED, WIND_X, WIND_Z);
        const dx = WIND_X * dir * STREAK;
        const dy = -SPEED * dir * STREAK;
        const dz = WIND_Z * dir * STREAK;
        for (let i = 0; i < COUNT; i++) {
            const p = 6 * i;
            const a = 3 * i;
            positions[p] = anchors[a];
            positions[p + 1] = anchors[a + 1];
            positions[p + 2] = anchors[a + 2];
            positions[p + 3] = anchors[a] + dx;
            positions[p + 4] = anchors[a + 1] + dy;
            positions[p + 5] = anchors[a + 2] + dz;
        }
        geometry.attributes.position.needsUpdate = true;
    }

    writePositions();

    let lastSeconds = null;
    return {
        update(seconds, cameraPosition, aerial = false) {
            lines.visible = !aerial;
            if (aerial) return;
            const dt = lastSeconds === null ? 0 : Math.min(Math.max(seconds - lastSeconds, 0), 0.1);
            lastSeconds = seconds;
            const px = cameraPosition?.x ?? cx;
            const pz = cameraPosition?.z ?? cz;
            // The band of particles is centred on the camera's height: the terrain has hills.
            const py = cameraPosition?.y ?? TOP / 2;
            for (let i = 0; i < COUNT; i++) {
                const a = 3 * i;
                anchors[a] += WIND_X * dt;
                anchors[a + 1] -= SPEED * dt;
                anchors[a + 2] += WIND_Z * dt;
                // Re-centre the box on the camera and recycle drops that fell below ground.
                anchors[a] = wrap(anchors[a], px, HALF);
                anchors[a + 2] = wrap(anchors[a + 2], pz, HALF);
                anchors[a + 1] = wrap(anchors[a + 1], py, TOP / 2);
            }
            writePositions();
        },
        dispose() {
            scene.remove(lines);
            geometry.dispose();
            material.dispose();
        },
    };
}

/** A soft round dot, so flakes are not the square sprites points draw by default. */
function flakeTexture(THREE) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 32;
    const ctx = canvas.getContext('2d');
    const glow = ctx.createRadialGradient(16, 16, 0, 16, 16, 16);
    glow.addColorStop(0, 'rgba(255,255,255,1)');
    glow.addColorStop(0.45, 'rgba(255,255,255,0.8)');
    glow.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, 32, 32);
    return new THREE.CanvasTexture(canvas);
}

function makeSnow(THREE, scene, camera) {
    const COUNT = 7000;
    const HALF = 40;   // 80 m box around the camera
    const TOP = 50;
    const SPEED = 3.2; // m/s, gentle fall

    const anchors = new Float32Array(COUNT * 3);
    // Per-flake phase so sideways drift is not uniform.
    const phase = new Float32Array(COUNT);
    const cx = camera?.position?.x ?? 0;
    const cz = camera?.position?.z ?? 0;
    for (let i = 0; i < COUNT; i++) {
        anchors[3 * i] = cx - HALF + rand01(i * 5) * HALF * 2;
        anchors[3 * i + 1] = rand01(i * 5 + 1) * TOP;
        anchors[3 * i + 2] = cz - HALF + rand01(i * 5 + 2) * HALF * 2;
        phase[i] = rand01(i * 5 + 3) * Math.PI * 2;
    }

    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(anchors, 3));
    const material = new THREE.PointsMaterial({
        color: 0xf5f8fb, size: 0.5, map: flakeTexture(THREE), alphaTest: 0.05,
        transparent: true, opacity: 0.95, depthWrite: false,
    });
    const points = new THREE.Points(geometry, material);
    points.frustumCulled = false; // follows the camera, not a fixed bound
    scene.add(points);

    let lastSeconds = null;
    return {
        update(seconds, cameraPosition, aerial = false) {
            points.visible = !aerial;
            if (aerial) return;
            const dt = lastSeconds === null ? 0 : Math.min(Math.max(seconds - lastSeconds, 0), 0.1);
            lastSeconds = seconds;
            const px = cameraPosition?.x ?? cx;
            const pz = cameraPosition?.z ?? cz;
            // The band of particles is centred on the camera's height: the terrain has hills.
            const py = cameraPosition?.y ?? TOP / 2;
            // A slow shared wobble; phase offsets keep flakes from moving in lockstep.
            const wobble = seconds * 0.6;
            for (let i = 0; i < COUNT; i++) {
                const a = 3 * i;
                const drift = Math.sin(wobble + phase[i]) * 0.8;
                anchors[a] += drift * dt;
                anchors[a + 1] -= (SPEED + (i % 5) * 0.15) * dt;
                anchors[a + 2] += Math.cos(wobble + phase[i] * 1.3) * 0.4 * dt;
                anchors[a] = wrap(anchors[a], px, HALF);
                anchors[a + 2] = wrap(anchors[a + 2], pz, HALF);
                anchors[a + 1] = wrap(anchors[a + 1], py, TOP / 2);
            }
            geometry.attributes.position.needsUpdate = true;
        },
        dispose() {
            scene.remove(points);
            geometry.dispose();
            material.map.dispose();
            material.dispose();
        },
    };
}

/** A large, very soft white blob for mist planes. */
function mistTexture(THREE) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 64;
    const ctx = canvas.getContext('2d');
    const glow = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);
    glow.addColorStop(0, 'rgba(255,255,255,0.85)');
    glow.addColorStop(0.5, 'rgba(255,255,255,0.35)');
    glow.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, 64, 64);
    return new THREE.CanvasTexture(canvas);
}

function makeFog(THREE, scene, camera) {
    const COUNT = 12;   // a few big, nearly invisible sheets
    const HALF = 35;    // 70 m box around the camera
    const MIN_Y = 2;    // metres above the ground
    const MAX_Y = 8;

    const anchors = new Float32Array(COUNT * 3);
    const phase = new Float32Array(COUNT);
    const cx = camera?.position?.x ?? 0;
    const cy = camera?.position?.y ?? 0;
    const cz = camera?.position?.z ?? 0;
    for (let i = 0; i < COUNT; i++) {
        anchors[3 * i] = cx - HALF + rand01(i * 7) * HALF * 2;
        anchors[3 * i + 1] = cy + MIN_Y + rand01(i * 7 + 1) * (MAX_Y - MIN_Y);
        anchors[3 * i + 2] = cz - HALF + rand01(i * 7 + 2) * HALF * 2;
        phase[i] = rand01(i * 7 + 3) * Math.PI * 2;
    }

    const geometry = new THREE.PlaneGeometry(1, 1);
    const texture = mistTexture(THREE);
    const material = new THREE.MeshBasicMaterial({
        color: 0xffffff, map: texture, transparent: true, opacity: 0.1,
        depthWrite: false, side: THREE.DoubleSide,
    });
    const group = new THREE.Group();
    group.frustumCulled = false;
    const planes = [];
    for (let i = 0; i < COUNT; i++) {
        const plane = new THREE.Mesh(geometry, material);
        const size = 18 + rand01(i * 7 + 4) * 18;
        plane.scale.set(size, size * 0.55, 1);
        plane.frustumCulled = false;
        plane.position.set(anchors[3 * i], anchors[3 * i + 1], anchors[3 * i + 2]);
        group.add(plane);
        planes.push(plane);
    }
    scene.add(group);

    let lastSeconds = null;
    return {
        /** Rewrites an existing THREE.Fog to the light-mist look (the caller owns scene.fog). */
        applyFog(fog) {
            if (!fog) return;
            fog.color.setHex(FOG_LOOK.color);
            fog.near = FOG_LOOK.near;
            fog.far = FOG_LOOK.far;
        },
        update(seconds, cameraPosition, aerial = false) {
            group.visible = !aerial;
            if (aerial) return;
            const dt = lastSeconds === null ? 0 : Math.min(Math.max(seconds - lastSeconds, 0), 0.1);
            lastSeconds = seconds;
            const px = cameraPosition?.x ?? cx;
            const pz = cameraPosition?.z ?? cz;
            const py = cameraPosition?.y ?? cy;
            const midY = py + (MIN_Y + MAX_Y) / 2;
            for (let i = 0; i < COUNT; i++) {
                const a = 3 * i;
                // Slow, per-sheet drift so the mist breathes instead of moving as a block.
                anchors[a] += Math.sin(seconds * 0.05 + phase[i]) * 0.6 * dt;
                anchors[a + 2] += Math.cos(seconds * 0.04 + phase[i] * 1.3) * 0.6 * dt;
                anchors[a] = wrap(anchors[a], px, HALF);
                anchors[a + 2] = wrap(anchors[a + 2], pz, HALF);
                anchors[a + 1] = wrap(anchors[a + 1], midY, (MAX_Y - MIN_Y) / 2);
                const plane = planes[i];
                plane.position.set(anchors[a], anchors[a + 1], anchors[a + 2]);
                if (camera?.quaternion) plane.quaternion.copy(camera.quaternion);
                plane.rotateZ(phase[i] + seconds * 0.03);
            }
        },
        dispose() {
            scene.remove(group);
            geometry.dispose();
            texture.dispose();
            material.dispose();
        },
    };
}
