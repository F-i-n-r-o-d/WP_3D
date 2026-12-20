import * as THREE from 'three';
import { SIZES } from './scenery-plan.js';

const orange = 0xff570c, white = 0xfff9ec, charcoal = 0x242730, red = 0xe10600, steel = 0xa8b1b8;
const grey = 0x9a9ea6; // concrete for the crowd riser
const denim = 0x3b4a6b;
const skinTones = [0xe8c39e, 0xc68642, 0x8d5524];
// Lively crowd shirts and team truck colours, picked per prop from a deterministic hash.
const shirts = [0xe10600, 0xff570c, 0xe8b923, 0x0e7c86, 0x2f9e44, 0x3b5bdb, 0x9c36b5, 0xffffff];
const truckColours = [0xe10600, 0x0e7c86, 0xe8b923, 0x3b5bdb, 0xffffff, 0x2f9e44];
const tentColours = [0xe10600, 0xff570c, 0xe8b923, 0x0e7c86, 0x3b5bdb, 0x2f9e44]; // camp tent fabrics

/**
 * A tiny deterministic hash of two integers, so the same person always gets the same
 * shirt and pose. No Math.random: the crowd must not reshuffle on every load.
 */
const hash = (a, b) => {
    let h = (a * 374761393 + b * 668265263) | 0;
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    return ((h ^ (h >>> 16)) >>> 0);
};

// Fictional sponsor boards, drawn once to a canvas each: bold text on a solid ground.
const SPONSORS = [
    { name: 'NEUROAUTA', bg: 0xe10600, fg: '#ffffff' },
    { name: 'GENOM', bg: 0x242730, fg: '#ffffff' },
    { name: 'SYNAPSE OIL', bg: 0xfff9ec, fg: '#242730' },
    { name: 'VECTOR TYRES', bg: 0xff570c, fg: '#242730' },
    { name: 'GRADIENT', bg: 0x0e7c86, fg: '#ffffff' },
    { name: 'BACKPROP', bg: 0xe8b923, fg: '#242730' },
];
function sponsorTexture(sponsor) {
    // Same 6:1 shape as the board face, so the letters are not stretched.
    const canvas = document.createElement('canvas');
    canvas.width = 768;
    canvas.height = 128;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#' + sponsor.bg.toString(16).padStart(6, '0');
    ctx.fillRect(0, 0, 768, 128);
    ctx.fillStyle = sponsor.fg;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    // Shrink long names until they fit with a margin.
    let size = 84;
    do ctx.font = `900 ${size--}px system-ui, sans-serif`;
    while (ctx.measureText(sponsor.name).width > 690);
    ctx.fillText(sponsor.name, 384, 68);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace; // the canvas is sRGB, or the board washes out
    texture.anisotropy = 4;
    return texture;
}

// One standing person: legs, torso and a head, all added to the animated crowd batches.
function addPerson(put, crowdParts, heads, x, y, z, seed) {
    const legs = hash(seed[0] * 31 + 1, seed[1]) % 10 < 5 ? denim : charcoal;
    const shirt = shirts[hash(seed[0] * 37 + 2, seed[1]) % shirts.length];
    const skin = skinTones[hash(seed[0] * 41 + 3, seed[1]) % skinTones.length];
    put(crowdParts, legs, x, y + 0.425, z, 0.36, 0.85, 0.24);
    put(crowdParts, shirt, x, y + 1.15, z, 0.46, 0.6, 0.28);
    const cheer = hash(seed[0] * 19, seed[1]) % 4;
    for (const side of [-1, 1]) {
        const raised = cheer === 0 || (cheer === 1 && side === 1);
        put(crowdParts, shirt, x + side*.286, y + (raised ? 1.49 : 1.18), z, .13, .36, .16);
        put(crowdParts, skin, x + side*.286, y + (raised ? 1.8 : .87), z, .115, .31, .135);
    }
    put(heads, skin, x, y + 1.61, z, 0.26, 0.26, 0.26);
}

// Local +Z faces the racing line. Batch all copies of a shape across the circuit.
export function addTrackside(scene, plan, ground) {
    const boxes = [], poles = [], tyres = [], roofs = [], wheels = [];
    const bands = [[], [], [], []];
    const crowdParts = [], heads = [];
    const boardFaces = SPONSORS.map(() => []); // one list per sponsor
    const part = new THREE.Object3D();
    // `size` is the prop's footprint in cells: it stands on the lowest ground under it, so on
    // a slope its uphill edge sinks in instead of the downhill edge floating.
    function at({ x, y, nx, ny }, size = [0, 0]) {
        const base = new THREE.Object3D();
        const r = Math.max(...size) / 2;
        base.position.copy(ground(x, y));
        for (const [dx, dy] of [[-r, -r], [r, -r], [-r, r], [r, r]]) {
            base.position.y = Math.min(base.position.y, ground(x + dx, y + dy).y);
        }
        base.rotation.y = Math.atan2(-nx, -ny);
        base.updateMatrix();
        return (batch, color, x, y, z, w = 1, h = 1, d = 1) => {
            part.position.set(x, y, z);
            part.scale.set(w, h, d);
            part.updateMatrix();
            batch.push({ matrix: base.matrix.clone().multiply(part.matrix), color });
        };
    }

    function axle(put, x, radius, halfWidth) {
        for (const side of [-1, 1]) {
            put(wheels, 0x141820, x, radius, side * halfWidth, radius, radius, 0.32);
            put(wheels, steel, x, radius, side * (halfWidth + 0.16), radius * .57, radius * .57, .05);
        }
    }

    for (const spot of plan.cones) {
        const put = at(spot);
        put(boxes, charcoal, 0, 0.045, 0, 0.62, 0.09, 0.62);
        bands.forEach((batch, i) => put(batch, i === 1 || i === 3 ? white : orange, 0, 0.19 + i * 0.2, 0));
    }
    for (const spot of plan.posts) {
        const put = at(spot, SIZES.post);
        for (const x of [-1.85, 1.85]) {
            for (const z of [-1.85, 1.85]) put(boxes, steel, x, 1.12, z, 0.09, 2.56, 0.09);
        }
        put(roofs, red, 0, 2.92, 0);
        put(boxes, white, 0, 2.32, 0, 4.4, 0.21, 4.4);
        put(boxes, charcoal, 0, 0.55, -1.84, 3.8, 1.35, 0.1);
        // Marshals in high-visibility jackets, with a reflective belt and helmet.
        for (const x of [-0.95, 0.18]) {
            put(boxes, charcoal, x, 0.4, 0.65, 0.44, 0.86, 0.32);
            put(boxes, orange, x, 1.15, 0.65, 0.58, 0.74, 0.38);
            put(boxes, white, x, 1.02, 0.65, 0.6, 0.1, 0.4);
            put(poles, white, x, 1.69, 0.65, 0.21, 0.34, 0.21);
            put(boxes, charcoal, x, 1.69, 0.82, 0.28, 0.12, 0.09);
        }
        for (const x of [0.96, 1.85]) {
            for (let i = 0; i < 4; i++) put(tyres, i === 2 ? red : charcoal, x, 0.13 + i * 0.25, 1.44);
        }
    }
    // Sponsor boards: a charcoal body on two legs, a painted face a hair in front.
    for (const [k, spot] of (plan.boards ?? []).entries()) {
        const put = at(spot, SIZES.board);
        put(boxes, charcoal, 0, 0.75, 0, 6, 1.0, 0.12);
        for (const x of [-2.6, 2.6]) put(boxes, charcoal, x, 0.125, 0, 0.14, 0.25, 0.14);
        // Board k shares a sponsor with its neighbour, so the pairs read like a real circuit.
        boardFaces[Math.floor(k / 2) % 6].push(put);
    }
    // A crowd spot: a concrete riser at the back and two rows of four standing people.
    for (const [spotIndex, spot] of (plan.crowd ?? []).entries()) {
        const put = at(spot, SIZES.crowd);
        put(boxes, grey, 0, 0.25, -1.0, 5, 0.5, 2);
        for (let row = 0; row < 2; row++) {
            const y = row * 0.5, z = row === 0 ? 1.0 : -0.5; // front row on the ground, back on the riser
            for (let i = 0; i < 4; i++) {
                // Jitter x from a hash of the spot and person, so every load is identical.
                const jitter = ((hash(spotIndex, row * 4 + i) % 1000) / 1000 - 0.5) * 0.5;
                addPerson(put, crowdParts, heads, -1.69 + i * 1.13 + jitter, y, z, [spotIndex, row * 4 + i]);
            }
        }
    }
    // Hospitality tent: four steel posts, a pyramid roof, a counter and two guests.
    for (const [t, spot] of (plan.tents ?? []).entries()) {
        const put = at(spot, SIZES.tent);
        for (const x of [-3, 3]) for (const z of [-3, 3]) put(boxes, steel, x, 1.2, z, 0.12, 2.4, 0.12);
        // The cone batch is a square 3.12 * sqrt(2) = 4.41 m a side; 1.42 widens it to 6.26 m,
        // over the posts at +-3 m.
        put(roofs, [red, white, orange, charcoal][t % 4], 0, 2.92, 0, 1.42, 0.9, 1.42);
        put(boxes, white, 0, 2.39, 0, 6.24, .20, 6.24);
        put(boxes, charcoal, 0, 1.14, -2.96, 6, 2.3, .08);
        put(boxes, white, 0, 0.5, 2.2, 2.4, 1.0, 0.5);
        put(boxes, charcoal, 0, 1.01, 2.2, 2.58, .08, .68);
        for (let i = 0; i < 2; i++) addPerson(put, crowdParts, heads, -0.7 + i * 1.5, 0, 2.9, [t * 2 + 10, i]);
    }
    // Team transporter, 8 m long like its footprint: a coloured trailer with a stripe, a cab and three wheels a side.
    for (const [t, spot] of (plan.trucks ?? []).entries()) {
        const put = at(spot, SIZES.truck);
        const team = truckColours[t % truckColours.length];
        put(boxes, team, .9, 2.38, 0, 6.2, 2.85, 2.5);
        put(boxes, white, .9, 3.81, 0, 6.2, .08, 2.53);
        put(boxes, charcoal, .9, 1.27, 0, 6.2, .63, 2.54);
        put(boxes, white, .9, 1.64, 0, 6.2, .09, 2.55);
        put(boxes, charcoal, 0, .74, 0, 7.8, .39, 1.94);
        put(boxes, team, -3.08, 1.35, 0, 1.72, 1.16, 2.38);
        put(boxes, 0x173349, -3.08, 2.35, 0, 1.68, .87, 2.34);
        put(boxes, team, -3.02, 2.99, 0, 1.78, .43, 2.44);
        put(boxes, charcoal, -3.96, 1.32, 0, .06, .48, 1.45);
        for (const side of [-1, 1]) {
            put(boxes, white, -3.96, 1.03, side * .94, .08, .16, .37);
            put(boxes, red, 3.98, 1.16, side * .97, .09, .28, .23);
            put(boxes, steel, -2.46, 2.38, side * 1.18, .16, .9, .06);
        }
        for (const x of [-3.02, 2.18, 3.24]) axle(put, x, .49, 1.08);
    }

    // TV camera towers: four steel legs, cross braces, a platform, the camera head and an operator.
    for (const [k, spot] of (plan.camTowers ?? []).entries()) {
        const put = at(spot, SIZES.camTower);
        for (const x of [-1.2, 1.2]) for (const z of [-1.2, 1.2]) put(boxes, steel, x, 3, z, 0.16, 6, 0.16);
        for (const z of [-1.2, 1.2]) put(boxes, steel, 0, 3, z, 2.4, 0.1, 0.1);
        for (const x of [-1.6, 1.6]) {
            for (const z of [-1.5, 1.5]) put(boxes, steel, x, 6.75, z, .07, 1.1, .07);
            put(boxes, steel, x, 7.3, 0, .08, .08, 3.1);
        }
        put(boxes, steel, 0, 7.3, -1.5, 3.2, .08, .08);
        put(boxes, red, 0, 7.38, .68, .22, .13, .22);
        // Platform, camera head and lens, facing the road (+Z).
        put(boxes, charcoal, 0, 6.15, 0, 3.4, 0.3, 3.4);
        put(boxes, charcoal, 0, 6.8, 0.5, 1.2, 1.0, 1.4);
        put(boxes, steel, 0, 6.85, 1.4, 0.5, 0.5, 0.5);
        addPerson(put, crowdParts, heads, 0.95, 6.3, -0.9, [k + 60, 11]);
    }
    // Fan campsites: small tent pyramids in two staggered rows, a camper van in front.
    for (const [c, camp] of (plan.camps ?? []).entries()) {
        for (const [t, tent] of camp.tents.entries()) {
            const put = at(tent, SIZES.campTent);
            put(roofs, tentColours[(c * 4 + t) % tentColours.length], 0, 0.9, 0, 0.6, 1.8, 0.6);
            put(boxes, charcoal, 0, 0.3, 1.3, 0.7, 0.5, 0.1);
        }
        const put = at(camp.van, SIZES.camper);
        put(boxes, white, 0, 1.5, 0, 4.6, 1.9, 2.0);
        put(boxes, charcoal, 0, 1.9, 0, 4.0, 0.7, 2.06);
        for (const x of [-1.5, 1.5]) axle(put, x, .4, .94);
        put(boxes, tentColours[c % tentColours.length], 0, 1.32, 0, 4.6, .18, 2.04);
        for (const x of [-1, .5, 1.4]) put(boxes, white, x, 1.9, 0, .1, .72, 2.08);
        put(boxes, steel, .28, 2.54, 0, 1.05, .2, 1.12);
    }
    // Floodlight masts: a 12 m pole with a light bar on top.
    for (const spot of (plan.masts ?? [])) {
        const put = at(spot);
        put(poles, steel, 0, 6, 0, 0.22, 12, 0.22);
        put(boxes, charcoal, 0, 0.4, 0, 1.1, 0.8, 1.1);
        put(boxes, steel, 0, 12.3, 0, 0.3, 0.6, 0.3);
        put(boxes, charcoal, 0, 12.6, 0.35, 4.2, 0.7, 0.3);
        for (let i = 0; i < 4; i++) put(boxes, white, -1.5 + i, 12.6, 0.55, 0.6, 0.5, 0.15);
    }

    // Flags: a steel pole on a charcoal base, and a flat cloth the shader waves and leans.
    const flagCloth = [];
    for (const [i, spot] of plan.flags.entries()) {
        const put = at(spot);
        put(poles, steel, -0.62, 2.8, 0, 0.045, 5.6, 0.045);
        put(boxes, charcoal, -0.62, 0.18, 0, 0.45, 0.36, 0.45);
        put(flagCloth, [red, white, charcoal][i % 3], -0.62, 4.93, 0);
    }

    // Shared clock: the shaders read uTime, and reduce-motion keeps it at zero.
    const uTime = { value: 0 };
    const still = matchMedia('(prefers-reduced-motion: reduce)');
    const material = new THREE.MeshStandardMaterial({ roughness: 0.82 });
    const crowdMaterial = new THREE.MeshStandardMaterial({ roughness: 0.82 });
    // A small hop per person, phased by where they stand so the row ripples like a wave.
    crowdMaterial.onBeforeCompile = (shader) => {
        shader.uniforms.uTime = uTime;
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', '#include <common>\nuniform float uTime;')
            .replace(
                '#include <begin_vertex>',
                '#include <begin_vertex>\n'
                + 'transformed.y += 0.12 * pow(max(0.0, sin(uTime * 2.2 + instanceMatrix[3].x * 1.3 + instanceMatrix[3].z * 0.7)), 3.0);',
            );
    };
    function batch(items, geometry, paint = material) {
        if (!items.length) return;
        const mesh = new THREE.InstancedMesh(geometry, paint, items.length);
        items.forEach(({ matrix, color }, i) => {
            mesh.setMatrixAt(i, matrix);
            if (color !== undefined) mesh.setColorAt(i, new THREE.Color(color));
        });
        mesh.castShadow = mesh.receiveShadow = true;
        scene.add(mesh);
    }
    batch(boxes, new THREE.BoxGeometry());
    batch(wheels, new THREE.CylinderGeometry(1, 1, 1, 14).rotateX(Math.PI / 2));
    batch(poles, new THREE.CylinderGeometry(1, 1, 1, 10));
    const canvas = new THREE.MeshStandardMaterial({ roughness: .92 });
    canvas.onBeforeCompile = shader => {
        shader.uniforms.uTime = uTime;
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', '#include <common>\nuniform float uTime;')
            .replace('#include <begin_vertex>', `#include <begin_vertex>
                float gust = sin(2.1 * uTime + .13 * instanceMatrix[3].x + .09 * instanceMatrix[3].z);
                transformed.x += .07 * gust * (transformed.y + .5);`);
    };
    batch(roofs, new THREE.ConeGeometry(3.12, 1, 4).rotateY(Math.PI / 4), canvas);
    batch(tyres, new THREE.TorusGeometry(0.3, 0.13, 6, 14).rotateX(Math.PI / 2));
    bands.forEach((items, i) => batch(items, new THREE.CylinderGeometry(0.21 - i * 0.05, 0.26 - i * 0.05, 0.2, 12)));
    batch(crowdParts, new THREE.BoxGeometry(), crowdMaterial);
    batch(heads, new THREE.SphereGeometry(1, 10, 8), crowdMaterial);
    // One instanced mesh per sponsor: a plain painted plane, a hair in front of the body.
    boardFaces.forEach((puts, s) => {
        if (!puts.length) return;
        const faces = [];
        // put() scales the unit plane, so the geometry stays 1×1 here.
        puts.forEach((put) => put(faces, undefined, 0, 0.75, 0.065, 5.7, 0.95, 0.01));
        const mesh = new THREE.InstancedMesh(
            new THREE.PlaneGeometry(),
            new THREE.MeshStandardMaterial({ map: sponsorTexture(SPONSORS[s]), roughness: 0.82 }),
            faces.length,
        );
        faces.forEach(({ matrix }, i) => mesh.setMatrixAt(i, matrix));
        mesh.castShadow = mesh.receiveShadow = true;
        scene.add(mesh);
    });
    if (flagCloth.length) {
        const flag = new THREE.PlaneGeometry(1.86, 1.1, 10, 1).translate(0.93, 0, 0);
        flag.computeVertexNormals();
        const flagMaterial = new THREE.MeshStandardMaterial({ side: THREE.DoubleSide, roughness: 0.82 });
        flagMaterial.onBeforeCompile = (shader) => {
            shader.uniforms.uTime = uTime;
            shader.vertexShader = shader.vertexShader
                .replace('#include <common>', '#include <common>\nuniform float uTime;')
                .replace(
                    '#include <begin_vertex>',
                    '#include <begin_vertex>\n'
                    + 'float k = clamp(transformed.x / 1.86, 0.0, 1.0);\n'
                    + 'transformed.z += sin(transformed.x * 4.0 - uTime * 6.0 + instanceMatrix[3].x * 0.9 + instanceMatrix[3].z * 0.4) * 0.16 * k;\n'
                    + 'transformed.y -= transformed.x * 0.12;\n'
                    + 'float cf = cos(0.55), sf = sin(0.55);\n'
                    + 'transformed.xz = vec2(cf * transformed.x + sf * transformed.z, -sf * transformed.x + cf * transformed.z);',
                );
        }
        batch(flagCloth, flag, flagMaterial);
    }

    return {
        update(seconds) {
            if (still.matches) return;
            uTime.value = seconds;
        },
    };
}
