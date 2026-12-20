// Ambient life for the 3D race replay: a TV helicopter circling the focus,
// bird flocks, hot-air balloons and a camera drone. The pure pose helpers are
// exported for node --test; the scene work takes THREE as a parameter.

const RED = 0xe10600;
const WHITE = 0xffffff;
const CHARCOAL = 0x1d1f22;

const HELI_LAP = 24;      // seconds per helicopter lap
const HELI_ALTITUDE = 38; // metres
const HELI_BANK = 0.25;
const BIRD_COUNT = 7;
const FLAP_STRENGTH = 0.7;

function turnAngle(t, lap) {
    return (((t % lap) + lap) % lap) / lap * Math.PI * 2;
}

// TV helicopter: circles `focus` at `radius` on the focus's altitude plane,
// one lap per HELI_LAP seconds. yaw faces along the flight direction, bank is
// the lean into the turn.
export function heliPose(t, focus, radius = 45) {
    const a = turnAngle(t, HELI_LAP);
    return {
        x: focus.x + radius * Math.cos(a),
        z: focus.z + radius * Math.sin(a),
        y: HELI_ALTITUDE,
        yaw: Math.atan2(-Math.sin(a), Math.cos(a)),
        bank: HELI_BANK,
    };
}

// Bird i of flock k: lazy figure-8 around `centre` at 25-40 m altitude.
// Birds are offset in a loose V around the centre.
const ORIGIN = { x: 0, z: 0 };

export function flockPose(t, k, i, centre) {
    const phase = (i / BIRD_COUNT) * Math.PI * 2;
    const v = Math.sin(phase) * 1.6; // loose V offset
    const bx = centre.x + v;
    const bz = centre.z + v * 0.5;
    const w = t * 1.1 + phase * 2; // figure-8 angular frequency
    const R = 5;
    return {
        x: bx + R * Math.sin(w),
        z: bz + R * Math.sin(w) * Math.cos(w),
        y: 25 + 15 * (0.5 + 0.5 * Math.sin(t * 0.8 + phase)),
        flap: Math.sin(t * 2.6 + phase * 1.7),
    };
}

export function createAmbient(THREE, scene, options = {}) {
    const centre = options.centre || { x: 0, z: 0 };
    const radius = options.radius || 45;
    const still = options.still === true;

    // Everything we create, so dispose can free it all.
    const geometries = [];
    const materials = [];
    const roots = [];

    function box(w, h, d, color) {
        const geo = new THREE.BoxGeometry(w, h, d);
        geometries.push(geo);
        const mat = new THREE.MeshStandardMaterial({ color });
        materials.push(mat);
        return new THREE.Mesh(geo, mat);
    }

    function flat(w, h, color) {
        const geo = new THREE.PlaneGeometry(w, h);
        geometries.push(geo);
        const mat = new THREE.MeshStandardMaterial({ color, side: THREE.DoubleSide });
        materials.push(mat);
        return new THREE.Mesh(geo, mat);
    }

    function ball(r, color) {
        const geo = new THREE.SphereGeometry(r, 12, 8);
        geometries.push(geo);
        const mat = new THREE.MeshStandardMaterial({ color });
        materials.push(mat);
        return new THREE.Mesh(geo, mat);
    }

    function top() {
        const n = new THREE.Object3D();
        roots.push(n);
        return n;
    }

    function node() {
        return new THREE.Object3D();
    }

    function put(obj, x, y, z) {
        obj.position.x = x;
        obj.position.y = y;
        obj.position.z = z;
    }

    // TV helicopter: red+white body boxes, tail boom, spinning main rotor,
    // tail rotor.
    const heli = top();
    const fuselage = box(2.2, 0.55, 1.5, RED);
    put(fuselage, 0, 0.85, 0);
    const cockpit = box(1.1, 0.3, 0.5, WHITE);
    put(cockpit, 0, 1.25, 0.45);
    const tailBoom = box(0.24, 0.24, 2.4, CHARCOAL);
    put(tailBoom, 0, 0.9, -1.5);
    const mainRotor = box(0.14, 0.14, 1.8, CHARCOAL);
    put(mainRotor, 0, 2.1, 0);
    const tailRotor = box(0.14, 0.14, 0.9, CHARCOAL);
    put(tailRotor, 0, 2.2, -1.5);
    heli.add(fuselage);
    heli.add(cockpit);
    heli.add(tailBoom);
    heli.add(mainRotor);
    heli.add(tailRotor);

    // Bird flocks: 3 flocks of 7 birds each, placed around the centre at
    // ~0.5*radius. Each bird has two flat dark wing quads flapping with its
    // flap value.
    const flocks = [];
    for (let k = 0; k < 3; k++) {
        const a = (k / 3) * Math.PI * 2;
        const root = top();
        put(root, centre.x + 0.5 * radius * Math.cos(a), 0, centre.z + 0.5 * radius * Math.sin(a));
        const birds = [];
        for (let i = 0; i < BIRD_COUNT; i++) {
            const bird = node();
            const left = flat(0.5, 0.07, CHARCOAL);
            const right = flat(0.5, 0.07, CHARCOAL);
            put(left, -0.32, 0.05, 0);
            put(right, 0.32, 0.05, 0);
            left.rotation.x = 0;
            right.rotation.x = 0;
            bird.add(left);
            bird.add(right);
            bird.left = left;
            bird.right = right;
            root.add(bird);
            birds.push(bird);
        }
        flocks.push({ root, birds });
    }

    // Balloons: 2, at 0.6*radius from the centre on opposite sides, drifting
    // at 60-90 m. Red/white sphere and a small charcoal basket.
    const balloons = [];
    for (let k = 0; k < 2; k++) {
        const root = top();
        const a = k * Math.PI;
        put(root, centre.x + 0.6 * radius * Math.cos(a), 0, centre.z + 0.6 * radius * Math.sin(a));
        const sphereMesh = ball(0.7, RED);
        put(sphereMesh, 0, 1.7, 0);
        const cap = ball(0.28, WHITE);
        put(cap, 0, 2.45, 0);
        const basket = box(0.9, 0.3, 0.9, CHARCOAL);
        put(basket, 0, -0.1, 0);
        root.add(sphereMesh);
        root.add(cap);
        root.add(basket);
        balloons.push(root);
    }

    // Camera drone: small dark box with 4 tiny rotors, hovering ~12 m above
    // and ~15 m behind the focus.
    const drone = top();
    const droneBody = box(0.7, 0.7, 0.7, CHARCOAL);
    put(droneBody, 0, 0.35, 0);
    const droneRotors = [];
    for (let sx = -1; sx <= 1; sx += 2) {
        for (let sz = -1; sz <= 1; sz += 2) {
            const rotor = box(0.1, 0.1, 0.4, CHARCOAL);
            put(rotor, sx * 0.28, 0.3, sz * 0.28);
            drone.add(rotor);
            droneRotors.push(rotor);
        }
    }
    drone.add(droneBody);

    function detach(obj) {
        for (let i = obj.children.length - 1; i >= 0; i--) {
            const child = obj.children[i];
            detach(child);
            scene.remove(child);
        }
        scene.remove(obj);
    }

    for (const root of roots) scene.add(root);

    return {
        // `still` keeps everything at t=0: the option makes update ignore t.
        update(t, focus) {
            const now = still ? 0 : t;
            if (!focus) focus = centre;
            // Helicopter films the focus, circling with a banked turn.
            const pose = heliPose(now, focus);
            put(heli, pose.x, pose.y, pose.z);
            heli.rotation.y = pose.yaw;
            heli.rotation.x = pose.bank;
            mainRotor.rotation.y = now * 8;
            tailRotor.rotation.y = now * 2.5;
            // Bird flocks: figure-8s around the track centre.
            for (let k = 0; k < flocks.length; k++) {
                for (let i = 0; i < BIRD_COUNT; i++) {
                    const bird = flocks[k].birds[i];
                    const p = flockPose(now, k, i, ORIGIN); // the flock root already sits out on the ring
                    put(bird, p.x, p.y, p.z);
                    bird.left.rotation.x = p.flap * FLAP_STRENGTH;
                    bird.right.rotation.x = p.flap * FLAP_STRENGTH;
                }
            }
            // Balloons drift slowly on opposite sides.
            for (let k = 0; k < balloons.length; k++) {
                const a = k * Math.PI + now * 0.2;
                const y = 60 + k * 15 + Math.sin(now * 0.6) * 1.5;
                put(balloons[k], centre.x + 0.6 * radius * Math.cos(a), y, centre.z + 0.6 * radius * Math.sin(a));
            }
            // Drone hovers ~12 m above and ~15 m behind the focus, with a bob.
            put(drone, focus.x + Math.sin(now * 1.1) * 0.6, 12 + Math.sin(now * 1.4) * 1.2, focus.z - 15 + Math.cos(now * 1.1) * 0.6);
            for (const rotor of droneRotors) rotor.rotation.y = now * 3;
        },

        dispose() {
            for (const root of roots) detach(root);
            for (const geo of geometries) geo.dispose();
            for (const mat of materials) mat.dispose();
        },
    };
}
