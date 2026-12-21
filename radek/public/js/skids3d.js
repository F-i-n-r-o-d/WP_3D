// Pure module for 3D skid marks and tyre smoke.
// Modules take THREE as a parameter and must NOT import 'three' (node tests load them).
// House style: see public/js/weather3d.js.

const T0 = 0.1;
const T1 = 0.5;

export { T0, T1 };

/** Shortest signed angle difference, result in [-π, π]. */
function shorterTurn(diff) {
    while (diff > Math.PI) diff -= 2 * Math.PI;
    while (diff < -Math.PI) diff += 2 * Math.PI;
    return diff;
}

/** Compute slip amount per path point: high when heading turns sharply while moving fast. */
export function slipAlong(path) {
    const n = path.length;
    const raw = new Float32Array(n);

    for (let i = 0; i < n; i++) {
        if (i === n - 1) {
            raw[i] = 0;
            continue;
        }
        const [x0, y0, a0] = path[i];
        const [x1, y1, a1] = path[i + 1];
        const speed = Math.hypot(x1 - x0, y1 - y0);
        const turn = Math.abs(shorterTurn(a1 - a0));
        // Drift angle: angle between heading and direction of travel (atan2 of movement)
        const dir = Math.atan2(y1 - y0, x1 - x0);
        const driftAngle = Math.abs(shorterTurn(dir - a0));
        // Effective turn includes both turning and sliding sideways
        const effectiveTurn = turn + driftAngle;
        const slip = Math.max(0, Math.min(1, (effectiveTurn * speed - T0) / (T1 - T0)));
        raw[i] = slip;
    }

    // 3-point moving average; last point stays 0
    const smoothed = new Float32Array(n);
    for (let i = 0; i < n; i++) {
        if (i === n - 1) {
            smoothed[i] = 0;
            continue;
        }
        if (i === 0) {
            smoothed[i] = (raw[0] + raw[1]) / 2;
        } else {
            smoothed[i] = (raw[i - 1] + raw[i] + raw[i + 1]) / 3;
        }
    }
    smoothed[n - 1] = 0;
    return smoothed;
}

/** Return [start, end] index ranges (end inclusive) where slip >= threshold,
 *  merging ranges separated by fewer than 3 points, dropping ranges shorter than 2 points. */
export function skidSegments(path, slip, threshold = 0.35) {
    const n = slip.length;
    const ranges = [];

    // Collect initial contiguous ranges where slip >= threshold
    let i = 0;
    while (i < n) {
        if (slip[i] >= threshold) {
            let start = i;
            while (i < n && slip[i] >= threshold) i++;
            ranges.push([start, i - 1]);
        } else {
            i++;
        }
    }

    // Merge ranges separated by fewer than 3 points
    const merged = [];
    for (const range of ranges) {
        if (merged.length === 0) {
            merged.push([range[0], range[1]]);
        } else {
            const prev = merged[merged.length - 1];
            const gap = range[0] - prev[1] - 1;
            if (gap < 3) {
                prev[1] = range[1];
            } else {
                merged.push([range[0], range[1]]);
            }
        }
    }

    // Drop ranges shorter than 2 points
    return merged.filter(([start, end]) => end - start + 1 >= 2);
}

/** Create skid marks and tyre smoke for the 3D replay.
 *  Returns { setCars(cars), update(frame), dispose() }. */
export function createSkids(THREE, scene, toWorld) {
    let cars = [];
    let slipArrays = [];
    let markGeometries = [];
    let markMat = null;
    let markMeshes = [];
    let smoke = null; // THREE.Points pool
    let particlePos = null;
    let particleAge = null;
    let frameRef = 0;

    // --- Mark material (tyre marks on asphalt) ---
    markMat = new THREE.MeshBasicMaterial({
        color: 0x111111,
        transparent: true,
        opacity: 0.55,
        depthWrite: false,
        polygonOffset: true,
        polygonOffsetFactor: 1,
        polygonOffsetUnits: 1,
    });

    // --- Smoke material (shared tyre smoke pool) ---
    const smokeMat = new THREE.PointsMaterial({
        color: 0xcccccc,
        transparent: true,
        opacity: 0.8,
        size: 0.15,
        sizeAttenuation: true,
    });

    // --- Build mark geometry per car ---
    function buildMarkGeometry(car) {
        const slip = slipArrays[cars.indexOf(car)];
        const segments = skidSegments(car.path, slip, 0.35);
        const positions = [];
        const pathIndices = [];

        for (const [segStart, segEnd] of segments) {
            for (let i = segStart; i <= segEnd; i++) {
                const [x, y, angle] = car.path[i];
                const { x: wx, z: wz, h: height } = toWorld(x, y);
                const h = height + 0.03; // lifted 0.03 above toWorld height

                const cosA = Math.cos(angle);
                const sinA = Math.sin(angle);
                // Forward along heading, Left perpendicular across heading
                const fx = cosA, fz = sinA; // forward
                const lx = -sinA, lz = cosA; // left

                // Two tyre marks per point: left offset -0.7m, right offset +0.7m across heading
                const hw = 0.125; // half-width 0.25m
                const hl = 0.5;   // half-length 1.0m

                for (const [offsetX, offsetZ, sign] of [
                    [lx * 0.7, lz * 0.7, -1], // left tyre: 0.7m to the left
                    [-lx * 0.7, -lz * 0.7, 1], // right tyre: 0.7m to the right
                ]) {
                    const cx = wx + offsetX;
                    const cz = wz + offsetZ;

                    // Quad vertices (Y = h), in XZ plane, centred at (cx, cz)
                    // V0: forward * (-hl) + left * (-hw)
                    // V1: forward * (-hl) + left * (hw)
                    // V2: forward * (hl) + left * (hw)
                    // V3: forward * (hl) + left * (-hw)
                    // But we use the sign-flipped left for the right tyre

                    const leftX = sign * lx;
                    const leftZ = sign * lz;

                    const v0x = cx + fx * (-hl) + leftX * (-hw);
                    const v0z = cz + fz * (-hl) + leftZ * (-hw);
                    const v1x = cx + fx * (-hl) + leftX * (hw);
                    const v1z = cz + fz * (-hl) + leftZ * (hw);
                    const v2x = cx + fx * (hl) + leftX * (hw);
                    const v2z = cz + fz * (hl) + leftZ * (hw);
                    const v3x = cx + fx * (hl) + leftX * (-hw);
                    const v3z = cz + fz * (hl) + leftZ * (-hw);

                    // Add 4 vertices for this tyre mark quad
                    positions.push(v0x, h, v0z);
                    positions.push(v1x, h, v1z);
                    positions.push(v2x, h, v2z);
                    positions.push(v3x, h, v3z);

                    // All 4 vertices belong to path point i
                    pathIndices.push(i, i, i, i);
                }
            }
        }

        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
        geo.setAttribute('pathIndex', new THREE.Float32BufferAttribute(pathIndices, 1));
        return geo;
    }

    // --- Build shared smoke pool (~200 particles) ---
    const particleCount = 200;
    particlePos = new Float32Array(particleCount * 3);
    particleAge = new Float32Array(particleCount);
    const HIDDEN_Y = -1e4; // a free particle waits far below the ground
    for (let i = 0; i < particleCount; i++) {
        particlePos[3 * i + 1] = HIDDEN_Y;
        particleAge[i] = 1; // start fully alive
    }
    const smokeGeo = new THREE.BufferGeometry();
    smokeGeo.setAttribute('position', new THREE.Float32BufferAttribute(particlePos, 3));
    smokeGeo.setAttribute('age', new THREE.Float32BufferAttribute(particleAge, 1));
    smoke = new THREE.Points(smokeGeo, smokeMat);
    smoke.frustumCulled = false;
    scene.add(smoke);

    return {
        setCars(nextCars) {
            // Dispose old meshes
            markMeshes.forEach((m) => {
                scene.remove(m);
                m.geometry.dispose();
            });

            cars = nextCars;
            slipArrays = cars.map((c) => slipAlong(c.path));
            markGeometries = cars.map(buildMarkGeometry);
            markMeshes = cars.map((c, ci) => {
                const mesh = new THREE.Mesh(markGeometries[ci], markMat);
                scene.add(mesh);
                return mesh;
            });

            frameRef = 0;
        },

        update(frame) {
            frameRef = Math.floor(frame);

            // --- Update draw range for each car's mark mesh ---
            markMeshes.forEach((mesh, ci) => {
                const idxAttr = mesh.geometry.getAttribute('pathIndex');
                const count = (() => {
                    // Count vertices whose pathIndex <= frameRef
                    // Vertices are built in path-index order, so we can scan
                    const arr = idxAttr.array;
                    let c = 0;
                    for (let j = 0; j < arr.length; j++) {
                        if (arr[j] <= frameRef) c++;
                        else break; // sorted non-decreasing
                    }
                    return c;
                })();
                mesh.geometry.setDrawRange(0, count);
            });

            // --- Tyre smoke pool update ---
            // For each car whose slip at floor(frame) > threshold, place particles
            // behind the car deterministically from (carIndex, frame)
            const threshold = 0.35;
            // Only the last 20 points of a skid smoke, so puffs from earlier frames are cleared.
            for (let i = 0; i < particleCount; i++) particlePos[3 * i + 1] = HIDDEN_Y;
            for (let ci = 0; ci < cars.length; ci++) {
                const slip = slipArrays[ci];
                const cr = cars[ci];
                const f = Math.floor(frame);
                if (slip[f] > threshold) {
                    // Last ~20 path points with slip
                    for (let k = 0; k < 20; k++) {
                        const idx = f - k;
                        if (idx < 0) break;
                        if (slip[idx] <= threshold) continue;

                        // Deterministic particle index from (carIndex, frame, k)
                        const pIdx = (ci * 997 + f * 991 + k) % particleCount;

                        const [x, y, angle] = cr.path[idx];
                        const { x: wx, z: wz, h: ground } = toWorld(x, y);
                        const cosA = Math.cos(angle);
                        const sinA = Math.sin(angle);
                        const fx = cosA, fz = sinA; // forward
                        const lx = -sinA, lz = cosA; // left

                        // Particle "behind" the car, risen and spread by k points ago
                        const distance = 1.0 + k * 0.5; // how far behind
                        const heightRise = k * 0.1;    // how much risen
                        const lateralSpread = k * 0.05; // how much spread

                        const px = wx - fx * distance + lx * lateralSpread;
                        const pz = wz - fz * distance + lz * lateralSpread;
                        const py = ground + heightRise; // risen above the road

                        particlePos[3 * pIdx] = px;
                        particlePos[3 * pIdx + 1] = py;
                        particlePos[3 * pIdx + 2] = pz;
                        particleAge[pIdx] = 1.0 - k / 20.0; // fade with age
                    }
                }
            }

            // Update smoke geometry
            smokeGeo.attributes.position.needsUpdate = true;
            smokeGeo.attributes.age.needsUpdate = true;
        },

        dispose() {
            markMeshes.forEach((m) => {
                scene.remove(m);
                m.geometry.dispose();
            });
            markMat.dispose();
            scene.remove(smoke);
            smoke.geometry.dispose();
            smoke.material.dispose();
            markMeshes.length = 0;
            cars = [];
            slipArrays = [];
            markGeometries.length = 0;
        },
    };
}