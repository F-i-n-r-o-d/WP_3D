// Draws the landscape from terrain.js with three.js: the ground, the track painted onto it, the
// sky and low-poly trees and rocks. Everything here is scenery; the simulation never sees it.

import { CELL, drawTrack } from './track.js';
import * as THREE from 'three';
import { buildTerrain, groundColor, MARGIN, noise } from './terrain.js';

// Repeat in metres so the material has the same scale on every circuit.
function detailTexture(cols, rows, cellM, period, sample) {
    const size = 128;
    const pixels = new Uint8Array(size * size * 4);
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const i = (y * size + x) * 4;
            pixels.fill(Math.round(255 * sample(x / size, y / size)), i, i + 3);
            pixels[i + 3] = 255;
        }
    }
    const tile = new THREE.DataTexture(pixels, size, size);
    tile.wrapS = tile.wrapT = THREE.RepeatWrapping;
    tile.repeat.set(cols * cellM / period, rows * cellM / period);
    tile.generateMipmaps = true;
    tile.minFilter = THREE.LinearMipmapLinearFilter;
    tile.magFilter = THREE.LinearFilter;
    tile.needsUpdate = true;
    return tile;
}

/** A grid of corners (i0..i1, j0..j1) of the height field as one mesh, 1 corner = 1 cell. */
function gridGeometry(terrain, cellM, i0, j0, i1, j1, { colors = false, uv = null, tint = null } = {}) {
    const { cols, heights } = terrain;
    const nx = i1 - i0 + 1, ny = j1 - j0 + 1;
    const position = new Float32Array(nx * ny * 3);
    const color = colors ? new Float32Array(nx * ny * 3) : null;
    const uvs = uv ? new Float32Array(nx * ny * 2) : null;
    for (let j = 0; j < ny; j++) {
        for (let i = 0; i < nx; i++) {
            const k = j * nx + i;
            const ci = i0 + i, cj = j0 + j;
            position[3 * k] = (ci - MARGIN) * cellM;
            position[3 * k + 1] = heights[cj * cols + ci];
            position[3 * k + 2] = (cj - MARGIN) * cellM;
            if (color) {
                const c = groundColor(terrain, ci, cj);
                // Fade the distant terrain into the black map backdrop.
                const edge = Math.min(i, j, nx - 1 - i, ny - 1 - j);
                const shade = Math.min(1, edge / MARGIN);
                const rgb = tint ? tint(c) : c;
                for (let channel = 0; channel < 3; channel++) color[3 * k + channel] = rgb[channel] * shade;
            }
            if (uvs) {
                uvs[2 * k] = i / (nx - 1);
                uvs[2 * k + 1] = 1 - j / (ny - 1);
            }
        }
    }
    const index = [];
    for (let j = 0; j < ny - 1; j++) {
        for (let i = 0; i < nx - 1; i++) {
            const a = j * nx + i, b = a + 1, c = a + nx, d = c + 1;
            index.push(a, c, b, b, c, d);
        }
    }
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(position, 3));
    if (color) geometry.setAttribute('color', new THREE.BufferAttribute(color, 3));
    if (uvs) geometry.setAttribute('uv', new THREE.BufferAttribute(uvs, 2));
    geometry.setIndex(index);
    geometry.computeVertexNormals();
    return geometry;
}

/**
 * The surface of every river and lake: one see-through sheet over the water cells. It follows the
 * road's level like the bed under it, so a river runs downhill; where the bed rises to the bank it
 * cuts through the sheet, and that line is the shore. Shallow water is lighter than deep water.
 */
function waterSurface(terrain, track, cellM) {
    const shallow = new THREE.Color(0x74bdd8), deep = new THREE.Color(0x2a7aa6);
    const position = [], color = [];
    const corner = (x, y) => {
        const level = terrain.waterAt(x, y);
        position.push(x * cellM, level, y * cellM);
        const depth = THREE.MathUtils.clamp((level - terrain.at(x, y)) / 1.2, 0, 1);
        color.push(...shallow.clone().lerp(deep, depth).toArray());
    };
    for (let y = 0; y < track.height; y++) {
        for (let x = 0; x < track.width; x++) {
            if (track.cells[y * track.width + x] !== 'w') continue;
            // Two triangles per cell, facing up.
            corner(x, y); corner(x, y + 1); corner(x + 1, y);
            corner(x + 1, y); corner(x, y + 1); corner(x + 1, y + 1);
        }
    }
    if (position.length === 0) return null;
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(position, 3));
    geometry.setAttribute('color', new THREE.Float32BufferAttribute(color, 3));
    geometry.computeVertexNormals();
    const sheet = new THREE.Mesh(geometry, new THREE.MeshStandardMaterial({
        vertexColors: true, roughness: 0.12, metalness: 0.1, transparent: true, opacity: 0.88,
    }));
    sheet.receiveShadow = true;
    return sheet;
}

/** One kind of tree as a list of parts, each a geometry, a colour and its height above the ground. */
function treeParts(kind) {
    const cone = (r, h, y, color) => ({ geometry: new THREE.ConeGeometry(r, h, 7), y, color });
    const trunk = (h, color = 0x5a4030) => ({ geometry: new THREE.CylinderGeometry(0.22, 0.32, h, 6), y: h / 2, color });
    switch (kind) {
        case 'snowpine':
            return [trunk(2.4), cone(2.7, 4.4, 3.8, 0x2c4a3a), cone(2.0, 3.6, 5.9, 0x2c4a3a), cone(1.3, 2.8, 7.7, 0x2c4a3a),
                cone(2.0, 1.4, 5.0, 0xf4f7fa), cone(1.45, 1.2, 6.9, 0xf4f7fa), cone(0.85, 1.1, 8.6, 0xf4f7fa)];
        case 'cypress':
            return [trunk(1.4, 0x4d3a2a), { geometry: new THREE.SphereGeometry(1, 8, 6).scale(1.25, 5.2, 1.25), y: 5.6, color: 0x34502c }];
        case 'cactus':
            return [{ geometry: new THREE.CylinderGeometry(0.42, 0.5, 5, 7), y: 2.5, color: 0x5d7d3c },
                { geometry: new THREE.CylinderGeometry(0.3, 0.3, 2.2, 6).translate(1.05, 3.5, 0), y: 0, color: 0x5d7d3c },
                { geometry: new THREE.CylinderGeometry(0.28, 0.28, 1.1, 6).rotateZ(Math.PI / 2).translate(0.55, 2.5, 0), y: 0, color: 0x5d7d3c },
                { geometry: new THREE.CylinderGeometry(0.28, 0.28, 1.8, 6).translate(-0.9, 3.0, 0), y: 0, color: 0x5d7d3c },
                { geometry: new THREE.CylinderGeometry(0.26, 0.26, 0.9, 6).rotateZ(Math.PI / 2).translate(-0.45, 2.1, 0), y: 0, color: 0x5d7d3c }];
        default: // pine
            return [trunk(2.4), cone(2.7, 4.6, 3.8, 0x2f5a2f), cone(2.0, 3.8, 6.0, 0x356634), cone(1.3, 3.0, 7.9, 0x3b7038)];
    }
}

/** Puts `items` ({ x, y, h, size, turn }) into the scene as instanced copies of `parts`. */
function plant(scene, parts, items, cellM, { shadows = true } = {}) {
    if (!items.length) return;
    const matrix = new THREE.Matrix4();
    const tint = new THREE.Color();
    const up = new THREE.Vector3(0, 1, 0);
    for (const part of parts) {
        const material = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9, flatShading: true });
        const mesh = new THREE.InstancedMesh(part.geometry, material, items.length);
        items.forEach((item, k) => {
            matrix.compose(
                new THREE.Vector3(item.x * cellM, item.h + part.y * item.size, item.y * cellM),
                new THREE.Quaternion().setFromAxisAngle(up, item.turn),
                new THREE.Vector3(item.size, item.size, item.size),
            );
            mesh.setMatrixAt(k, matrix);
            // Each tree a little lighter or darker, so a forest does not look copied.
            mesh.setColorAt(k, tint.setHex(part.color).multiplyScalar(0.82 + ((k * 7919) % 100) / 400));
        });
        mesh.computeBoundingSphere();
        mesh.castShadow = shadows;
        mesh.receiveShadow = true;
        scene.add(mesh);
    }
}

/** Unit pitched-roof prism: width and depth from -0.5 to 0.5, base at y = 0, ridge at y = 1 along depth. */
function roofGeometry() {
    const A = [-0.5, 0, -0.5], B = [0.5, 0, -0.5], C = [0, 1, -0.5];
    const D = [-0.5, 0, 0.5], E = [0.5, 0, 0.5], F = [0, 1, 0.5];
    const triangles = [A, D, F, A, F, C, B, C, F, B, F, E, A, C, B, D, E, F, A, B, E, A, E, D];
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(triangles.flat(), 3));
    geometry.computeVertexNormals();
    return geometry;
}

/** Houses and barns as instanced wall boxes with pitched roofs, each sitting on the terrain height. */
function buildings(scene, terrain, cellM) {
    const houses = terrain.houses ?? [];
    if (!houses.length) return;
    const { theme } = terrain;
    const material = () => new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.9, flatShading: true });
    const walls = new THREE.InstancedMesh(new THREE.BoxGeometry(1, 1, 1).translate(0, 0.5, 0), material(), houses.length);
    const roofs = new THREE.InstancedMesh(roofGeometry(), material(), houses.length);
    const matrix = new THREE.Matrix4();
    const up = new THREE.Vector3(0, 1, 0);
    const tint = new THREE.Color();
    const houseWall = theme.bands ? 0xd9b380 : theme.fields ? 0xf5ead0
        : theme.trees.kind === 'snowpine' ? 0xe9e4d8 : 0xf2e8d5;
    const roofPalette = [0x7a352b, 0x6e4a33, 0x5d5f61];
    houses.forEach((b, k) => {
        const barn = b.kind === 'barn';
        const wallH = barn ? 4.6 : 3.2, roofH = barn ? 2.4 : 1.9;
        const cos = Math.cos(b.angle), sin = Math.sin(b.angle);
        const cornerH = [[-b.w / 2, -b.d / 2], [b.w / 2, -b.d / 2], [b.w / 2, b.d / 2], [-b.w / 2, b.d / 2]]
            .map(([lx, ly]) => terrain.at(b.x + lx * cos - ly * sin, b.y + lx * sin + ly * cos));
        const ground = Math.min(...cornerH, terrain.at(b.x, b.y)) - 0.25;
        // A building's angle turns local x towards +y in plan; in 3D that is a turn of -angle about Y.
        const turn = new THREE.Quaternion().setFromAxisAngle(up, -b.angle);
        matrix.compose(
            new THREE.Vector3(b.x * cellM, ground, b.y * cellM), turn,
            new THREE.Vector3(b.w * cellM, wallH, b.d * cellM));
        walls.setMatrixAt(k, matrix);
        walls.setColorAt(k, tint.setHex(barn ? (k % 2 ? 0x6b4a33 : 0xa0402f) : houseWall));
        matrix.compose(
            new THREE.Vector3(b.x * cellM, ground + wallH, b.y * cellM), turn,
            new THREE.Vector3((b.w + 0.7) * cellM, roofH, (b.d + 0.7) * cellM));
        roofs.setMatrixAt(k, matrix);
        roofs.setColorAt(k, tint.setHex(roofPalette[k % roofPalette.length]));
    });
    for (const mesh of [walls, roofs]) {
        mesh.computeBoundingSphere();
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        scene.add(mesh);
    }
}

/**
 * Builds the landscape for `track` (its `theme` picks the look) into `scene`.
 * `texture` is the track drawing (transparent where there is grass), `box` its part of the grid.
 * Returns { heightAt(x, y) in meters for a point in cells, theme, sky, weather }.
 */
export function createLandscape(scene, track, box, texture, cellM, weather = 'sun', blocked, { villages = true } = {}) {
    const terrain = buildTerrain(track, track.theme, blocked, { villages });
    const { theme } = terrain;

    // Weather tints the atmosphere; sun keeps today's look exactly.
    let skyColor = new THREE.Color(theme.sky);
    let horizonColor = new THREE.Color(theme.horizon);
    let fogNear = 320;
    let fogFar = 1500;
    let groundTint = null;
    if (weather === 'rain') {
        // Greyer and darker, with denser fog (~60% of today's range).
        skyColor.lerp(new THREE.Color(0x5f6870), 0.6).multiplyScalar(0.72);
        horizonColor.lerp(new THREE.Color(0x7a8288), 0.65).multiplyScalar(0.78);
        fogNear = Math.round(fogNear * 0.6);
        fogFar = Math.round(fogFar * 0.6);
    } else if (weather === 'snow') {
        // Pale grey-white sky and a bit denser fog.
        skyColor.lerp(new THREE.Color(0xd9dfe4), 0.75);
        horizonColor.lerp(new THREE.Color(0xf0f3f6), 0.8);
        fogNear = Math.round(fogNear * 0.75);
        fogFar = Math.round(fogFar * 0.75);
        // Snow cover: blend terrain colours strongly towards white, road texture stays readable.
        groundTint = (c) => {
            const color = new THREE.Color(c[0], c[1], c[2]).lerp(new THREE.Color(0.86, 0.89, 0.92), 0.65);
            return [color.r, color.g, color.b];
        };
    }

    // Sky: a dome with the theme's blue at the top fading to its haze at the horizon. The fog has
    // the haze colour, so far mountains melt into the sky.
    scene.background = horizonColor.clone();
    scene.fog = new THREE.Fog(horizonColor.clone(), fogNear, fogFar);
    const skyGeometry = new THREE.SphereGeometry(2600, 32, 16);
    const skyColors = [];
    const top = skyColor;
    const horizon = horizonColor;
    const positions = skyGeometry.attributes.position;
    for (let k = 0; k < positions.count; k++) {
        const t = Math.max(0, positions.getY(k) / 2600);
        skyColors.push(...horizon.clone().lerp(top, Math.pow(t, 0.55)).toArray());
    }
    skyGeometry.setAttribute('color', new THREE.Float32BufferAttribute(skyColors, 3));
    const sky = new THREE.Mesh(skyGeometry, new THREE.MeshBasicMaterial({ vertexColors: true, side: THREE.BackSide, fog: false, depthWrite: false }));
    sky.position.set((track.width / 2) * cellM, 0, (track.height / 2) * cellM);
    sky.renderOrder = -1;
    scene.add(sky);

    const grass = detailTexture(terrain.cols - 1, terrain.rows - 1, cellM, 20, (u, v) =>
        0.94 + 0.06 * noise(terrain.seed, u * 96, v * 96));
    const ground = new THREE.Mesh(
        gridGeometry(terrain, cellM, 0, 0, terrain.cols - 1, terrain.rows - 1, { colors: true, uv: true, tint: groundTint }),
        new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.95, flatShading: true, map: grass }),
    );
    ground.receiveShadow = true;
    scene.add(ground);

    // The track drawing on the same corners, so road and ground can never cut through each other.
    const i0 = box.x + MARGIN, j0 = box.y + MARGIN;
    const grain = detailTexture(box.width, box.height, cellM, 5, (u, v) =>
        0.5 + 0.5 * noise(terrain.seed, u * 128, v * 128));
    const paint = new THREE.Mesh(
        gridGeometry(terrain, cellM, i0, j0, i0 + box.width, j0 + box.height, { uv: true }),
        new THREE.MeshStandardMaterial({
            bumpMap: grain, bumpScale: 0.003,
            map: texture, transparent: true, alphaTest: 0.02, roughness: 0.9,
            polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2,
        }),
    );
    paint.receiveShadow = true;
    scene.add(paint);

    const water = waterSurface(terrain, track, cellM);
    if (water) scene.add(water);

    plant(scene, treeParts(theme.trees.kind), terrain.trees, cellM);
    const rock = new THREE.DodecahedronGeometry(1, 0).scale(1.5, 0.8, 1.15);
    plant(scene, [{ geometry: rock, y: 0.2, color: theme.rock }], terrain.rocks, cellM, { shadows: false });
    buildings(scene, terrain, cellM);
    const bush = new THREE.IcosahedronGeometry(1, 0).scale(1, 0.55, 1);
    plant(scene, [{ geometry: bush, y: 0.3, color: 0x33512e }], terrain.bushes ?? [], cellM, { shadows: false });

    // One close-up tile at a time. Reuse the road shader and the exact terrain
    // triangles so the sharper asphalt follows hills without floating above them.
    // preparePortraits prebuilds the tiles for the intro spots once, so the per-spot
    // work (raster + noise pass + geometry + first upload) never lands in a rendered frame.
    let tile = null;
    const tiles = []; // one hidden mesh per prepared spot, in `spots` order
    const keyOf = (spot) => `${Math.floor(spot[0])},${Math.floor(spot[1])},${Math.round(spot[2] * 1e6)}`;
    function buildTile(spot) {
        const [x, y, angle] = spot;
        const left = Math.floor(x) - 8, top = Math.floor(y) - 8;
        const px = 48;
        const canvas = drawTrack(track, { x: left, y: top, width: 16, height: 16 }, px / CELL,
            { grass: false, trackside: false, crisp: true });
        const ctx = canvas.getContext('2d');
        ctx.globalCompositeOperation = 'source-atop';
        ctx.translate((x - left) * px, (y - top) * px);
        ctx.rotate(angle);
        // Rubber laid down in the racing line and soft contact under the chassis.
        for (const side of [-1, 1]) {
            ctx.fillStyle = 'rgba(0,0,0,.13)';
            ctx.fillRect(-6*px, side*.48*px - 4, 12*px, 8);
        }
        ctx.scale(1.95*px, .87*px);
        const shade = ctx.createRadialGradient(0, 0, .35, 0, 0, 1);
        shade.addColorStop(0, 'rgba(0,0,0,.9)');
        shade.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.fillStyle = shade;
        ctx.fillRect(-1, -1, 2, 2);
        const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
        let seed = 123;
        for (let i = 0; i < image.data.length; i += 4) {
            if (!image.data[i + 3]) continue;
            seed = Math.imul(1664525, seed) + 1013904223;
            const grit = (seed >>> 27) - 15;
            for (let c = 0; c < 3; c++) image.data[i + c] += grit;
        }
        ctx.putImageData(image, 0, 0);
        const material = paint.material.clone();
        material.map = new THREE.CanvasTexture(canvas);
        material.map.colorSpace = THREE.SRGBColorSpace;
        material.map.anisotropy = texture.anisotropy;
        material.polygonOffsetFactor = material.polygonOffsetUnits = -4;
        material.roughness = weather === 'rain' ? .32 : .8;
        const a = left + MARGIN, b = top + MARGIN;
        const mesh = new THREE.Mesh(gridGeometry(terrain, cellM, a, b, a + 16, b + 16, { uv: true }), material);
        mesh.receiveShadow = true;
        mesh.renderOrder = 1;
        mesh.userData.key = keyOf(spot);
        return mesh;
    }
    function portraitRoad(spot) {
        if (!spot) {
            if (tile) tile.visible = false;
            tile = null;
            return;
        }
        if (tile?.userData.key === keyOf(spot)) return; // the visible mesh is already this spot
        const entry = tiles.find((t) => t.userData.key === keyOf(spot));
        if (entry) { // prepared before play: just switch visibility
            if (tile) tile.visible = false;
            entry.visible = true;
            tile = entry;
            return;
        }
        if (tile) tile.visible = false;
        tile = buildTile(spot); // unprepared spot (fallback path), kept for reuse
        tiles.push(tile);
        scene.add(tile);
    }
    /**
     * Prebuild and hide one close-up tile per entry of `spots`, before the intro plays.
     * Repeating a call with the same spots keeps the meshes; repeated spot entries are built
     * once. Returns one CanvasTexture per spot, in order, so the caller can
     * `renderer.initTexture` them (first GPU upload off the play path).
     */
    function preparePortraits(spots) {
        if (tile) { tile.visible = false; tile = null; }
        const existing = new Map(tiles.map((t) => [t.userData.key, t]));
        for (const spot of spots) {
            const key = keyOf(spot);
            if (existing.has(key)) continue;
            const mesh = buildTile(spot);
            mesh.visible = false;
            scene.add(mesh);
            tiles.push(mesh);
            existing.set(key, mesh);
        }
        return spots.map((spot) => tiles.find((t) => t.userData.key === keyOf(spot)).material.map);
    }

    const backdrop = scene.background;
    const mapBlack = new THREE.Color(0);
    function highlightCircuit(on) {
        sky.visible = !on;
        scene.background = on ? mapBlack : backdrop;
        ground.material.color.setHex(on ? 0x607382 : 0xffffff);
        paint.material.emissive.setHex(on ? 0xff3018 : 0);
        paint.material.emissiveIntensity = on ? 2 : 1;
    }
    return { heightAt: terrain.at, theme, sky, weather, portraitRoad, preparePortraits, highlightCircuit };
}
