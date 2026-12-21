// Original racing silhouettes. Metres, +Z forward, wheel contact at y=0.
// Each station runs across the body at a given distance from the centre.
// Colours come from the curated livery palette; the first matching design is the default.
import { LIVERIES } from './gt-liveries.js';
export { LIVERIES };
export const DESIGNS = ['cup', 'endurance', 'prototype'];
const defaultLivery = Object.fromEntries(DESIGNS.map(design => {
    const livery = LIVERIES.find(({ design: d }) => d === design);
    return [design, livery];
}));

const specs = {
    cup: {
        length: 4.6, width: 1.9, height: 1.28, axle: 1.27, radius: 0.34,
        // z, half width, shoulder height, centre height
        body: [[2.28,.63,.40,.48],[2.23,.77,.48,.52],[2.09,.87,.61,.55],
            [1.91,.91,.74,.58],[1.68,.93,.82,.62],[1.29,.94,.85,.67],[.91,.91,.81,.72],
            [.68,.88,.79,.76],[.32,.87,.77,.77],[-.47,.89,.78,.79],[-.88,.94,.84,.80],
            [-1.25,.97,.87,.82],[-1.62,.96,.83,.80],[-1.93,.94,.77,.76],
            [-2.14,.86,.72,.72],[-2.23,.76,.61,.65]],
        // z, half width at the belt, half width at the roof, roof height
        cabin: [[.83,.77,.64,.76],[.26,.76,.61,1.19],[.04,.76,.59,1.28],
            [-.24,.75,.58,1.31],[-.54,.74,.57,1.28],[-.86,.73,.56,1.19],
            [-1.18,.71,.55,1.055],[-1.50,.68,.52,.89],[-1.79,.64,.49,.78]],
        wing: 1.24, stripe: -.21, belt: .74, rearGlass: 6,
    },
    endurance: {
        length: 4.2, width: 1.78, height: 1, axle: 1.23, radius: .30,
        body: [[2.10,.68,.28,.31],[1.96,.81,.42,.38],[1.60,.89,.66,.48],
            [1.23,.89,.73,.54],[.87,.86,.66,.58],[.54,.82,.60,.59],[-.44,.82,.58,.61],
            [-.92,.88,.67,.64],[-1.23,.90,.76,.65],[-1.64,.88,.68,.62],[-2.05,.82,.55,.57]],
        cabin: [[1.03,.69,.50,.57],[.36,.70,.51,.99],[.06,.69,.50,1.06],
            [-.43,.67,.48,1.065],[-.79,.63,.42,.93],[-1.41,.57,.34,.64]],
        wing: .92, stripe: 0, belt: .56, rearGlass: 5,
    },
    prototype: {
        length: 5, width: 2, height: 1.05, axle: 1.53, radius: .33,
        body: [[2.46,.72,.32,.44],[2.30,.90,.51,.53],[1.93,.97,.72,.60],
            [1.53,.99,.78,.62],[1.10,.94,.72,.63],[.50,.90,.69,.66],[.12,.88,.66,.68],
            [-.68,.9,.68,.68],[-1.06,.95,.73,.69],[-1.53,1,.79,.71],[-2.04,.96,.69,.64],[-2.4,.84,.55,.58]],
        cabin: [[.45,.74,.60,.68],[-.19,.74,.55,1.07],[-.44,.73,.53,1.13],
            [-.88,.71,.51,1.14],[-1.16,.68,.48,1.07],[-1.90,.62,.40,.70]],
        wing: 1.02, stripe: .11, belt: .64, rearGlass: 5,
    },
};

export function buildCar(THREE, design, livery) {
    if (!DESIGNS.includes(design)) throw new Error(`Unknown car design: ${design}`);
    const spec = specs[design];
    const { length, width, height, radius, axle, body, cabin, wing } = spec;
    // Palette: the livery argument wins, then the first matching design in LIVERIES.
    const colors = {
        ...defaultLivery[design],
        ...Object.fromEntries(Object.entries(livery ?? {}).filter(([, v]) => v != null)),
    };
    const cup = design === 'cup', proto = design === 'prototype';
    const group = new THREE.Group();
    group.name = 'car-' + design;
    group.userData.dimensions = { length, width, height, radius };
    const carbon = 0x131a22, rubber = 0x17181c, glass = 0x193246;
    const primary = new THREE.MeshStandardMaterial({ name: 'paint_primary', color: colors.paint, metalness: .4, roughness: .35 });
    const detail = new THREE.MeshStandardMaterial({ name: 'paint_secondary', vertexColors: true, metalness: .28, roughness: .39 });
    const lamps = new THREE.MeshBasicMaterial({ name: 'lights', vertexColors: true });

    // Batch the trim, lights and painted surfaces separately to keep the TV replay cheap.
    function batch(parent, material) {
        const points = [], colors = [];
        const color = new THREE.Color();
        function triangle(a, b, c, tint) {
            points.push(...a, ...b, ...c);
            if (material.vertexColors) {
                color.setHex(tint);
                for (let i = 0; i < 3; i++) colors.push(color.r, color.g, color.b);
            }
        }
        function quad(a, b, c, d, tint) {
            triangle(a, b, c, tint);
            triangle(a, c, d, tint);
        }
        function solid(geo, tint) {
            const pos = geo.attributes.position;
            const vertex = i => {
                const k = geo.index ? geo.index.getX(i) : i;
                return [pos.getX(k), pos.getY(k), pos.getZ(k)];
            };
            for (let i = 0; i < (geo.index?.count ?? pos.count); i += 3) {
                triangle(vertex(i), vertex(i + 1), vertex(i + 2), tint);
            }
            geo.dispose();
        }
        function box(tint, x, y, z, w, h, d, angle = 0) {
            solid(new THREE.BoxGeometry(w, h, d).rotateX(angle).translate(x, y, z), tint);
        }
        function strut(tint, a, b, thickness, depth = thickness) {
            const start = new THREE.Vector3(...a), end = new THREE.Vector3(...b);
            const axis = end.clone().sub(start);
            const beam = new THREE.BoxGeometry(thickness, axis.length(), depth);
            beam.applyQuaternion(new THREE.Quaternion().setFromUnitVectors(new THREE.Vector3(0, 1, 0), axis.normalize()));
            solid(beam.translate(...start.lerp(end, .5).toArray()), tint);
        }
        function finish() {
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.Float32BufferAttribute(points, 3));
            if (colors.length) geo.setAttribute('color', new THREE.Float32BufferAttribute(colors, 3));
            geo.computeVertexNormals();
            if (material === primary) {
                // Blend the loft across panel seams, retaining hard edges at the sills.
                const normals = geo.attributes.normal;
                const seams = new Map();
                for (let i = 0; i < normals.count; i++) {
                    const key = points.slice(3*i, 3*i+3).join(',');
                    const normal = new THREE.Vector3().fromBufferAttribute(normals, i);
                    if (!seams.has(key)) seams.set(key, []);
                    seams.get(key).push({ i, normal });
                }
                for (const seam of seams.values()) for (const { i, normal } of seam) {
                    const smooth = new THREE.Vector3();
                    for (const other of seam) if (normal.dot(other.normal) > .58) smooth.add(other.normal);
                    normals.setXYZ(i, ...smooth.normalize().toArray());
                }
            }
            const mesh = new THREE.Mesh(geo, material);
            mesh.castShadow = true;
            parent.add(mesh);
        }
        return { triangle, quad, solid, box, strut, finish };
    }
    const shell = batch(group, primary), trim = batch(group, detail), light = batch(group, lamps);

    // Connect neighbouring cross sections, closing the nose and tail.
    function loft(rows, surface) {
        for (let i = 1; i < rows.length; i++) {
            const a = rows[i - 1], b = rows[i];
            for (let j = 0; j < a.length; j++) {
                const k = (j + 1) % a.length;
                surface(i, j).quad(a[j], a[k], b[k], b[j], glass);
            }
        }
        for (const [i, reverse] of [[0, true], [rows.length - 1, false]]) {
            const row = reverse ? [...rows[i]].reverse() : rows[i];
            for (let j = 2; j < row.length; j++) shell.triangle(row[0], row[j - 1], row[j]);
        }
    }
    // Sample the arches more closely than the long, flat door and bonnet sections.
    const sections = [];
    for (let i = 1; i < body.length; i++) {
        const a = body[i-1], b = body[i];
        const steps = Math.ceil((a[0] - b[0]) / .095);
        for (let k = 0; k < steps; k++) {
            sections.push(a.map((value, j) => value + (b[j] - value) * k / steps));
        }
    }
    sections.push(body.at(-1));
    function crossSection([z, w, shoulder, h]) {
        const arch = Math.abs(Math.abs(z) - axle);
        const sill = arch > radius + .035 ? .13 : Math.min(shoulder - .06,
            radius + Math.sqrt(Math.max(0, (radius + .035)**2 - arch**2)));
        const flare = Math.max(0, 1 - (arch / (radius + .25)) ** 2);
        w += .027 * flare;
        shoulder += .017 * flare;
        return [[-.78*w,.13,z],[-.98*w,sill,z],[-w,shoulder-.06,z],[-.9*w,shoulder,z],
            [-.72*w,h-.025,z],[-.48*w,h,z],[.48*w,h,z],[.72*w,h-.025,z],
            [.9*w,shoulder,z],[w,shoulder-.06,z],[.98*w,sill,z],[.78*w,.13,z]];
    }
    loft(sections.map(crossSection), () => shell);
    // Black inner wheel wells close the space between the tub and the tyres.
    trim.box(carbon, 0, .21, 0, width*.69, .16, 2*axle+.16);
    const belt = spec.belt;
    const roof = cabin.map(([z,w,r,h]) => [
        [-w,belt,z],[-r,h-.045,z],[-r*.77,h,z],[r*.77,h,z],[r,h-.045,z],[w,belt,z],
    ]);
    loft(roof, (i, j) => j === 0 || j === 4 || i === 1 || i >= spec.rearGlass ? trim : shell);

    // A continuous offset stripe across the bonnet and roof, split down the middle on the GT.
    function ribbon(rows, centre, span, tint) {
        const edge = ([z,h], side) => [centre + side * span / 2, h + .006, z];
        for (let i = 1; i < rows.length; i++) {
            const a = rows[i-1], b = rows[i];
            trim.quad(edge(a,-1), edge(a,1), edge(b,1), edge(b,-1), tint);
        }
    }
    const bonnet = body.filter(([z]) => z > cabin[0][0] - .4).map(([z,,,h]) => [z,h]);
    const roofTop = cabin.slice(1,spec.rearGlass).map(([z,,,h]) => [z,h]);
    for (const rows of [bonnet, roofTop]) {
        ribbon(rows, spec.stripe, cup ? .24 : .19, colors.accent);
        ribbon(rows, spec.stripe + (cup ? .16 : 0), .035, carbon);
    }

    // Window surrounds run along the glass itself, including the swept rear quarter.
    for (const side of [-1, 1]) {
        const rail = cabin.map(([z,w,r,h]) => [side * (r + .006), h - .045, z]);
        for (let i = 1; i < rail.length; i++) {
            trim.strut(carbon, rail[i-1], rail[i], .028);
        }
        const foot = i => [side * cabin[i][1], belt, cabin[i][0]];
        trim.strut(carbon, foot(0), rail[1], .045);
        trim.strut(carbon, foot(cabin.length - 1), rail[spec.rearGlass - 1], .05);
        trim.strut(carbon, foot(0), foot(cabin.length - 1), .032);
    }
    const tail = body.at(-1)[0], nose = body[0][0];
    const rearY = body.at(-1)[3] - .105;
    // Taper the splitter around the front corners.
    trim.box(carbon, 0,.108,nose-.12, width*.75,.052,.39);
    for (const side of [-1, 1]) {
        trim.strut(carbon, [side*width*.36,.11,nose+.062], [side*width*.49,.11,nose-.30], .105,.058);
        trim.box(carbon, side*width*.46,.155,nose-.28,.028,.12,.24);
    }
    trim.box(carbon, 0,.235,nose+.008, width*.47,.15,.035);
    trim.box(carbon, 0,.32,nose+.006, width*.38,.026,.032);
    trim.box(carbon, 0,.16,tail+.11,width*.82,.16,.34);
    trim.box(carbon, 0,rearY,tail-.014,width*.84,.135,.05);
    trim.box(carbon, 0,wing,tail+.075,width*.98,.044,.30,-.10);
    trim.box(carbon, 0,wing+.063,tail-.073,width*.98,.024,.115,.35);
    trim.box(colors.accent, 0,wing+.014,tail-.084,width*.98,.048,.025);
    for (let i = -3; i <= 3; i++) trim.box(carbon,i*.18,.12,tail+.05,.025,.18,.38);
    for (const side of [-1,1]) {
        const post = side * (cup ? .38 : .32);
        const hook = [post, wing+.095, tail+.26];
        trim.strut(carbon, [post, rearY+.06, tail+.45], hook, .041, .095);
        trim.strut(carbon, hook, [post,wing+.055,tail+.04], .044, .058);
        trim.box(colors.accent,side*width*.49,wing-.04,tail+.075,.034,.18,.36);
        trim.box(carbon,side*width*.44,.13,0,.15,.09,2*(axle-radius));
        trim.box(colors.accent,side*width*.47,.185,0,.04,.055,2*(axle-radius));
        const flank = side * width;
        const intake = [ [flank*.466,.22,-.27], [flank*.496,.24,-.80],
            [flank*.498,belt-.08,-.78], [flank*.47,belt-.155,-.49] ];
        trim.quad(...(side > 0 ? intake : intake.reverse()), carbon);
        trim.strut(colors.accent, [flank*.48,.205,-.21], [flank*.50,belt-.13,-.72], .036);
        trim.box(carbon, flank*.466,belt-.10,-.18,.023,.032,.144);
        const mirrorZ = proto ? -.23 : .22;
        trim.box(carbon,side*width*.36,belt+.095,mirrorZ,width*.25,.036,.055);
        trim.box(colors.accent,side*width*.485,belt+.135,mirrorZ,.16,.095,.16);

        // Project both LED strips onto the sloping shoulder of each front wing.
        const panel = side < 0 ? 3 : 7;
        function lens(batch, tint, a, b, low, high, lift) {
            for (let i = 0; i < sections.length - 1; i++) {
                const z0 = body[1][0], span = z0 - body[2][0];
                const from = (z0 - sections[i][0]) / span;
                const to = (z0 - sections[i+1][0]) / span;
                if (to <= low || from >= high) continue;
                const start = crossSection(sections[i]), end = crossSection(sections[i+1]);
                function point(u, v) {
                    const t = (v - from) / (to - from);
                    const edge = (row, k) => row[panel][k] * (1-u) + row[panel+1][k] * u;
                    return [0,1,2].map(k => edge(start,k) * (1-t) + edge(end,k) * t + (k === 1 ? lift : 0));
                }
                const l = Math.max(from,low), h = Math.min(to,high);
                batch.quad(point(a,l),point(b,l),point(b,h),point(a,h),tint);
            }
        }
        if (cup) {
            // Recessed round projectors with a four-point daytime signature.
            const lamp = (geo, batch, tint) => batch.solid(geo.rotateX(-.76)
                .translate(side*.715,.688,1.936), tint);
            lamp(new THREE.SphereGeometry(.167,12,7).scale(1,1.12,.47),trim,carbon);
            lamp(new THREE.TorusGeometry(.132,.012,4,16).translate(0,0,.052),light,0xeafaff);
            for (const x of [-.046,.046]) for (const y of [-.046,.046]) {
                lamp(new THREE.BoxGeometry(.044,.032,.018).translate(x,y,.081),light,0xffffff);
            }
            // Wrap the brake ducts around the bumper, tapering into the wheel arch.
            const duct = [[.465,.17,2.307],[.792,.19,2.262],[.738,.391,2.278],[.504,.364,2.307]]
                .map(([x,y,z]) => [side*x,y,z]);
            trim.quad(...(side > 0 ? duct : duct.reverse()), carbon);
            for (const y of [.222,.275,.328]) {
                trim.strut(0x48515a,[side*.50,y,2.317],[side*.744,y,2.282],.013);
            }
            trim.strut(carbon,[side*.705,.158,2.285],[side*.884,.23,2.066],.043,.082);
            trim.strut(colors.accent,[side*.689,.144,2.302],[side*.881,.177,2.06],.018,.034);
            trim.strut(carbon,[side*.364,.318,2.302],[side*.432,.155,2.315],.039);
            trim.box(colors.accent,side*.56,.165,2.28,.27,.025,.048);
            light.box(0xffffff,side*.56,.375,2.276,.26,.018,.02);
            for (let i=0; i<4; i++) trim.box(carbon,side*.785,.837-i*.007,1.26-i*.08,.165,.022,.042);
            trim.box(carbon,side*.32,.685,1.16,.19,.018,.235,.13);

        } else {
            trim.box(carbon,side*width*.32,.233,nose-.014,.31,.138,.08);
            for (let i=0; i<3; i++) trim.box(0x424953,side*width*.32,.19+i*.04,nose+.029,.28,.009,.02);
            lens(trim, carbon, 0, 1, .05, .96, .009);
            for (const v of [.25,.60]) lens(light, 0xe7fcff, .08, .92, v, v+.16, .021);
        }
        const count = proto ? 3 : 1;
        for (let i = 0; i < count; i++) {
            light.box(0xff1910,side*(width*.31+i*.07),rearY,tail-.046,proto ? .032 : .38,proto ? .1 : .045,.018);
        }
        // Match the divider to the rake of the side glass.
        const [z,w,r,h] = cabin[cup ? 4 : 3];
        const rise = h - .045 - belt;
        trim.solid(new THREE.BoxGeometry(.035,Math.hypot(w-r,rise),.052)
            .rotateZ(side*Math.atan2(w-r,rise)).translate(side*((w+r)/2+.008),belt+rise/2,z), carbon);
    }
    if (cup) {
        light.box(0xff2117,0,rearY,tail-.046,.86,.019,.016);
        for (const y of [.19,.23,.27]) trim.box(0x38414b,0,y,2.312,.77,.009,.012);
        trim.box(colors.accent,0,.128,2.336,1.37,.018,.021);
    }
    group.userData.exhaust = { x: cup ? .09 : proto ? .34 : .52, y: .221, z: tail-.175 };
    for (const side of [-1, 1]) {
        const pipe = side * group.userData.exhaust.x;
        trim.solid(new THREE.CylinderGeometry(.065,.065,.16,12).rotateX(Math.PI/2)
            .translate(pipe,.221,tail-.09),0x808995);
        trim.solid(new THREE.CylinderGeometry(.048,.048,.17,12).rotateX(Math.PI/2)
            .translate(pipe,.221,tail-.09),carbon);
        for (const z of [-axle, axle]) {
            trim.box(0xdf3521,side*(width/2+.038),radius,z-radius*.48,.012,radius*.53,.046);
        }
        // Mirror glass faces the driver.
        trim.box(0x899daa,side*width*.485,belt+.135,(proto ? -.23 : .22)-.081,.132,.068,.008);
    }
    if (proto) {
        const blade = [[0,1.14,-.83],[0,1.13,-2.16],[0,.66,-2.22],[0,.66,-.83]];
        trim.quad(...blade, carbon);
        trim.quad(...blade.reverse(), carbon);
        trim.box(colors.accent,0,1.137,-1.50,.028,.018,1.36);
        for (const side of [-1,1]) for (let i=0; i<5; i++) {
            trim.box(carbon,side*.32,.636+i*.004,1.42-i*.093,.27,.024,.056);
        }
    }
    shell.finish();
    trim.finish();
    light.finish();

    for (const z of [-axle, axle]) for (const side of [-1,1]) {
        const wheel = new THREE.Group();
        wheel.name = 'wheel';
        wheel.position.set(side*(width/2-.117),radius,z);
        const parts = batch(wheel, detail);
        const disc = (r,d,x,tint) => parts.solid(new THREE.CylinderGeometry(r,r,d,20)
            .rotateZ(Math.PI/2).translate(side*x,0,0), tint);
        // A stepped sidewall, open split spokes and an inset rotor behind the caliper.
        disc(radius,.23,0,rubber);
        disc(radius*.93,.022,.119,0x21242a);
        disc(radius*.74,.016,.133,colors.rim);
        const face = (r,x,tint) => parts.solid(new THREE.CircleGeometry(r,20)
            .rotateY(side*Math.PI/2).translate(side*x,0,0), tint);
        face(radius*.68,.146,carbon);
        face(radius*.55,.152,0x69717a);
        for (let i=0; i<5; i++) {
            const a = i * Math.PI * .4;
            const spoke = (r, angle) => [side*.168, r*Math.cos(angle), r*Math.sin(angle)];
            for (const offset of [-.14,.14]) {
                parts.strut(colors.rim, spoke(.038,a), spoke(radius*.717,a+offset), .021,.022);
            }
        }
        disc(.054,.028,.166,carbon);
        disc(.032,.014,.183,colors.accent);
        parts.finish();
        group.add(wheel);
    }
    return group;
}

export function triCount(group) {
    let count = 0;
    group.traverse(obj => {
        if (obj.isMesh) count += (obj.geometry.index?.count ?? obj.geometry.attributes.position.count) / 3;
    });
    return count;
}
