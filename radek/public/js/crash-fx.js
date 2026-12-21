// Crash effects for the 3D replay: a spark burst, flash, smoke, and a deterministic car pose.
// Purely visual — the simulation never reads it. THREE is passed in so crashPose can be imported
// by node --test without loading three.js.

function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

// Small deterministic pseudo-random in [0, 1), stable per index (same pattern as weather3d.js).
function rand01(n) {
    let h = Math.imul(n ^ 0x9e3779b9, 0x85ebca6b);
    h = Math.imul(h ^ (h >>> 13), 0xc2b2ae35);
    return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

function _fillPose(age, out) {
    if (!Number.isFinite(age) || age < 0) {
        out.roll = 0; out.pitch = 0; out.lift = 0; out.slide = 0;
        out.flash = 0; out.smoke = 0; out.sparks = 0;
        return out;
    }

    const t = age;

    // Flash: 1 at impact, gone by 0.25 s.
    out.flash = clamp(1 - t / 0.25, 0, 1);

    // Sparks: 1 at impact, gone by 0.8 s.
    out.sparks = clamp(1 - t / 0.8, 0, 1);

    // Smoke: ramps 0 -> 1 over 0.5 s, then settles to 0.6 and stays (smouldering wreck).
    if (t < 0.5) {
        out.smoke = t / 0.5;
    } else if (t < 1.5) {
        // ease down from the peak (1) to the smoulder level (0.6)
        out.smoke = 1 - ((t - 0.5) / 1.0) * 0.4;
    } else {
        out.smoke = 0.6;
    }

    // Slide: eases 0 -> ~3.5 m by 1.2 s, then stays.
    const slideT = clamp(t / 1.2, 0, 1);
    out.slide = 3.5 * (1 - Math.pow(1 - slideT, 3));

    // Lift: single damped bounce up to ~0.9 m and back to 0 by 1.2 s.
    if (t >= 1.2) {
        out.lift = 0;
    } else {
        const u = t / 1.2;
        // Parabolic bump peaking at 0.9 mid-way, plus a tiny secondary hop that dies out.
        out.lift = 0.9 * 4 * u * (1 - u) + 0.12 * Math.sin(u * Math.PI) * Math.sin(u * Math.PI * 2);
        if (out.lift < 0) out.lift = 0;
    }

    // Roll: tips over to a final ~1.2 rad (on its side) and settles (no endless spin).
    const rollT = clamp(t / 1.2, 0, 1);
    const rollEase = 1 - Math.pow(1 - rollT, 3);
    const rollWobble = (1 - rollT) * Math.sin(t * 11) * 0.06;
    out.roll = 1.2 * rollEase + rollWobble;

    // Pitch: small wobble settling to ~0.15 rad.
    const pitchT = clamp(t / 0.9, 0, 1);
    const pitchEase = 1 - Math.pow(1 - pitchT, 3);
    const pitchWobble = (1 - clamp(t / 1.2, 0, 1)) * Math.sin(t * 13) * 0.05;
    out.pitch = 0.15 * pitchEase + pitchWobble;

    return out;
}

/**
 * Deterministic crash pose/effect amounts for a car `age` seconds after the crash.
 * age < 0 (or non-finite/huge) is safe: negative gives zeros, huge settles to the final pose.
 * Returns { roll, pitch, lift, slide, flash, smoke, sparks }.
 */
export function crashPose(age) {
    return _fillPose(age, { roll: 0, pitch: 0, lift: 0, slide: 0, flash: 0, smoke: 0, sparks: 0 });
}

export function makeCircleTexture(THREE) {
    if (typeof document === 'undefined') {
        // Node/test fallback: no canvas, PointsMaterial will render as squares (never called in tests).
        return null;
    }
    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');
    const g = ctx.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
    g.addColorStop(0, 'rgba(255,255,255,1)');
    g.addColorStop(0.35, 'rgba(255,255,255,0.9)');
    g.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, size, size);
    const texture = new THREE.CanvasTexture(canvas);
    texture.needsUpdate = true;
    return texture;
}

/**
 * Creates crash visual effects for cars in a three.js scene.
 * Returns { update(index, x, y, z, heading, age), hide(index), dispose() }.
 */
export function createCrashFx(THREE, scene) {
    const effects = new Map();
    const smokeTexture = makeCircleTexture(THREE);
    const sparkTexture = makeCircleTexture(THREE);
    const pose = { roll: 0, pitch: 0, lift: 0, slide: 0, flash: 0, smoke: 0, sparks: 0 };

    function createEffect(index) {
        const group = new THREE.Group();
        group.visible = false;
        scene.add(group);

        // --- Flash: an additive orange sprite scaled by flash amount. ---
        const flashMaterial = new THREE.SpriteMaterial({
            color: 0xffcc66,
            transparent: true,
            opacity: 0,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
            toneMapped: false,
        });
        if (sparkTexture) flashMaterial.map = sparkTexture;
        const flashSprite = new THREE.Sprite(flashMaterial);
        flashSprite.position.set(0, 0.6, 0);
        flashSprite.scale.set(1, 1, 1);
        group.add(flashSprite);

        // --- Sparks: 40 additive points flying out ballistically. ---
        const sparkCount = 40;
        const sparkGeom = new THREE.BufferGeometry();
        const sparkPositions = new Float32Array(sparkCount * 3);
        const sparkColors = new Float32Array(sparkCount * 3);
        // Fixed per-spark seeded random parameters (local frame: forward/side/up).
        const sparkFwd = new Float32Array(sparkCount);
        const sparkSide = new Float32Array(sparkCount);
        const sparkUp = new Float32Array(sparkCount);
        const sparkDrag = new Float32Array(sparkCount);
        for (let i = 0; i < sparkCount; i++) {
            const base = index * 1000 + i * 17;
            // Forward-heavy burst with sideways spread.
            sparkFwd[i] = 2 + rand01(base + 1) * 9;         // m/s along heading
            sparkSide[i] = (rand01(base + 2) - 0.5) * 10;   // m/s sideways
            sparkUp[i] = 2 + rand01(base + 3) * 7;           // m/s upward
            sparkDrag[i] = 0.85 + rand01(base + 4) * 0.25;   // per-spark speed factor
            // Warm colours: orange/yellow/red mix.
            const warm = rand01(base + 5);
            sparkColors[3 * i] = 1.0;
            sparkColors[3 * i + 1] = 0.45 + warm * 0.45;
            sparkColors[3 * i + 2] = 0.05 + (1 - warm) * 0.15;
        }
        sparkGeom.setAttribute('position', new THREE.BufferAttribute(sparkPositions, 3));
        sparkGeom.setAttribute('color', new THREE.BufferAttribute(sparkColors, 3));
        const sparkMaterial = new THREE.PointsMaterial({
            size: 0.28,
            vertexColors: true,
            transparent: true,
            opacity: 1,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
            toneMapped: false,
            sizeAttenuation: true,
        });
        if (sparkTexture) {
            sparkMaterial.map = sparkTexture;
            sparkMaterial.alphaTest = 0.01;
        }
        const sparkPoints = new THREE.Points(sparkGeom, sparkMaterial);
        sparkPoints.frustumCulled = false;
        group.add(sparkPoints);

        // --- Smoke: 20 grey puffs rising and growing, looping after 2 s. ---
        const smokeCount = 20;
        const smokeGeom = new THREE.BufferGeometry();
        const smokePositions = new Float32Array(smokeCount * 3);
        const smokeOffsets = new Float32Array(smokeCount); // phase offset (seconds)
        const smokeDriftX = new Float32Array(smokeCount);
        const smokeDriftZ = new Float32Array(smokeCount);
        const smokeRise = new Float32Array(smokeCount);
        for (let i = 0; i < smokeCount; i++) {
            const base = index * 2000 + i * 31;
            smokeOffsets[i] = rand01(base + 1) * 2.0; // 0..2s loop
            smokeDriftX[i] = (rand01(base + 2) - 0.5) * 1.4;
            smokeDriftZ[i] = (rand01(base + 3) - 0.5) * 1.4;
            smokeRise[i] = 0.7 + rand01(base + 4) * 1.1;
        }
        smokeGeom.setAttribute('position', new THREE.BufferAttribute(smokePositions, 3));
        const smokeMaterial = new THREE.PointsMaterial({
            color: 0x555555,
            size: 0.9,
            transparent: true,
            opacity: 0,
            depthWrite: false,
            sizeAttenuation: true,
        });
        if (smokeTexture) {
            smokeMaterial.map = smokeTexture;
            smokeMaterial.alphaTest = 0.01;
        }
        const smokePoints = new THREE.Points(smokeGeom, smokeMaterial);
        smokePoints.frustumCulled = false;
        group.add(smokePoints);

        return {
            group,
            flashSprite,
            flashMaterial,
            sparkGeom,
            sparkPositions,
            sparkFwd,
            sparkSide,
            sparkUp,
            sparkDrag,
            sparkMaterial,
            sparkPoints,
            smokeGeom,
            smokePositions,
            smokeOffsets,
            smokeDriftX,
            smokeDriftZ,
            smokeRise,
            smokeMaterial,
            smokePoints,
        };
    }

    function getEffect(index) {
        let effect = effects.get(index);
        if (!effect) {
            effect = createEffect(index);
            effects.set(index, effect);
        }
        return effect;
    }

    function hide(index) {
        const effect = effects.get(index);
        if (effect) effect.group.visible = false;
    }

    function update(index, x, y, z, heading, age) {
        const effect = getEffect(index);
        _fillPose(age, pose);

        if (age < 0 || !Number.isFinite(age)) {
            effect.group.visible = false;
            return;
        }

        effect.group.visible = true;
        effect.group.position.set(x, y, z);

        // Flash: bright additive sprite that pops then fades.
        const flashScale = 0.6 + pose.flash * 3.5;
        effect.flashSprite.scale.set(flashScale, flashScale, flashScale);
        effect.flashMaterial.opacity = pose.flash * 0.95;
        effect.flashSprite.position.set(0, 0.8, 0);

        // Sparks: ballistic trajectories from the crash point, no accumulation.
        const sparkCount = effect.sparkPositions.length / 3;
        const cosH = Math.cos(heading);
        const sinH = Math.sin(heading);
        const gravity = -14; // m/s^2, punchy but readable
        for (let i = 0; i < sparkCount; i++) {
            const vx = (cosH * effect.sparkFwd[i] - sinH * effect.sparkSide[i]) * effect.sparkDrag[i];
            const vz = (sinH * effect.sparkFwd[i] + cosH * effect.sparkSide[i]) * effect.sparkDrag[i];
            const vy = effect.sparkUp[i];
            // Ballistic position from origin at (0, 0.5, 0) in group-local space.
            const px = vx * age;
            const py = 0.5 + vy * age + 0.5 * gravity * age * age;
            const pz = vz * age;
            const p = 3 * i;
            effect.sparkPositions[p] = px;
            effect.sparkPositions[p + 1] = Math.max(0.05, py);
            effect.sparkPositions[p + 2] = pz;
        }
        effect.sparkGeom.attributes.position.needsUpdate = true;
        effect.sparkMaterial.opacity = pose.sparks;
        effect.sparkPoints.visible = pose.sparks > 0.001;

        // Smoke: puffs rise and grow, looping every 2 s so the wreck keeps smouldering.
        const smokeCount = effect.smokePositions.length / 3;
        for (let i = 0; i < smokeCount; i++) {
            const p = (age + effect.smokeOffsets[i]) % 2.0; // 0..2s local cycle
            const life = p / 2.0; // 0..1
            const driftScale = 0.6 + life * 0.8;
            const sx = effect.smokeDriftX[i] * driftScale;
            const sy = 0.4 + p * effect.smokeRise[i];
            const sz = effect.smokeDriftZ[i] * driftScale;
            const idx3 = 3 * i;
            effect.smokePositions[idx3] = sx;
            effect.smokePositions[idx3 + 1] = sy;
            effect.smokePositions[idx3 + 2] = sz;
        }
        effect.smokeGeom.attributes.position.needsUpdate = true;
        // Fade puffs over their cycle; overall opacity follows the smoke pose amount.
        // Per-puff fade is baked into size/opacity feel via a constant material opacity scaled by smoke.
        effect.smokeMaterial.opacity = pose.smoke * 0.45;
        // Grow the points as smoke builds (size is uniform per material, so use a reasonable fixed size
        // and let opacity carry the "builds up" feel; keep it cheap / no per-frame allocation).
        effect.smokeMaterial.size = 0.7 + pose.smoke * 0.8;
        effect.smokePoints.visible = pose.smoke > 0.001;
    }

    function dispose() {
        for (const effect of effects.values()) {
            effect.group.remove(effect.flashSprite);
            effect.group.remove(effect.sparkPoints);
            effect.group.remove(effect.smokePoints);
            scene.remove(effect.group);

            effect.flashMaterial.dispose();
            effect.sparkGeom.dispose();
            effect.sparkMaterial.dispose();
            effect.smokeGeom.dispose();
            effect.smokeMaterial.dispose();
        }
        effects.clear();
        if (smokeTexture) smokeTexture.dispose();
        if (sparkTexture && sparkTexture !== smokeTexture) sparkTexture.dispose();
    }

    // One hidden effect from the start, so its shaders are compiled with the scene, not at the first crash.
    getEffect(-1);

    return { update, hide, dispose };
}
