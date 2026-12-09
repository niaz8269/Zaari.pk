import * as THREE from 'three';
import { floorTexture, plasterTexture, streetTexture, glowTexture, signTexture, directionTexture, createScreen } from '../textures.js';

/** World layout (metres). The hall is 24 wide (x) and 16 deep (z); the glass facade is at z = +8; the street lies in front. */
export const HALL = { w: 24, d: 16, h: 5.2, front: 8 };

const radialTexture = (color = '255,226,168') => {
    const c = document.createElement('canvas'); c.width = c.height = 128; const g = c.getContext('2d');
    const r = g.createRadialGradient(64, 64, 0, 64, 64, 64);
    r.addColorStop(0, `rgba(${color},.9)`); r.addColorStop(0.45, `rgba(${color},.25)`); r.addColorStop(1, `rgba(${color},0)`);
    g.fillStyle = r; g.fillRect(0, 0, 128, 128);
    const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace;
    return t;
};

/**
 * Builds the boutique. Everything is procedural geometry and canvas textures (no downloads except the wordmark).
 * `q` is the quality profile from capability.js. Returns handles for the camera rig, doors, screens and the display slots
 * that later stages fill with real products.
 */
/**
 * Store-wide lighting looks (chosen in Admin > Virtual store). Only colours and intensity multipliers: positions never change,
 * so a look cannot move or hide anything, and the quality tier still decides how many lights exist.
 */
const LOOKS = {
    warm: { sky: 0xfff0d8, ground: 0x1a1610, hemi: 1, point: 0xffd9a0, pointK: 1, door: 1, wash: 1 },
    bright: { sky: 0xffffff, ground: 0x2a2620, hemi: 1.35, point: 0xfff4e6, pointK: 1.2, door: 0.9, wash: 0.8 },
    evening: { sky: 0xffe0b8, ground: 0x100d09, hemi: 0.62, point: 0xffb870, pointK: 0.85, door: 1.25, wash: 1.4 },
};

export function buildShowroom({ scene, q, departments, wordmark, envMap, screenText, lighting = 'warm' }) {
    const look = LOOKS[lighting] || LOOKS.warm;
    const track = { geo: new Set(), mat: new Set(), tex: new Set() };
    const G = (g) => (track.geo.add(g), g);
    const M = (m) => (track.mat.add(m), m);
    const T = (t) => (track.tex.add(t), t);
    const full = q.detail === 'full';
    const reduced = q.detail !== 'minimal';

    const std = (color, o = {}) => M(new THREE.MeshStandardMaterial({ color, roughness: o.rough ?? 0.6, metalness: o.metal ?? 0, envMap: q.envMap ? envMap : null, envMapIntensity: o.env ?? 0.6, emissive: o.emissive ?? 0x000000, emissiveIntensity: o.ei ?? 1, map: o.map ?? null, transparent: !!o.transparent, opacity: o.opacity ?? 1, side: o.side ?? THREE.FrontSide }));
    const basic = (color, o = {}) => M(new THREE.MeshBasicMaterial({ color, transparent: true, opacity: o.opacity ?? 1, blending: o.additive ? THREE.AdditiveBlending : THREE.NormalBlending, depthWrite: false, map: o.map ?? null, side: o.side ?? THREE.FrontSide, fog: o.fog ?? true }));
    const add = (parent, geo, mat, x = 0, y = 0, z = 0) => { const m = new THREE.Mesh(G(geo), mat); m.position.set(x, y, z); parent.add(m); return m; };

    const BRASS = 0xb08d3c, IVORY = 0xece6d8, CHAR = 0x17151a, WARM = 0xffd9a0;
    const brass = std(BRASS, { rough: 0.38, metal: 0.85, env: 0.55 });
    const brassGlow = std(BRASS, { rough: 0.4, metal: 0.8, emissive: 0xb08d3c, ei: 0.5, env: 0.5 });
    const ivory = std(IVORY, { rough: 0.55, env: 0.5 });
    const charcoal = std(CHAR, { rough: 0.7, env: 0.4 });
    const glass = std(0xcfe0e6, { rough: 0.04, metal: 0.1, env: 1.4, transparent: true, opacity: 0.13, side: THREE.DoubleSide });
    glass.depthWrite = false;

    const root = new THREE.Group(); scene.add(root);
    const lights = []; const pulse = [];
    const updaters = [];

    /* ---------------- Street and surroundings ---------------- */
    const street = add(root, new THREE.PlaneGeometry(160, 160), std(q.envMap ? 0x5a5a5e : 0xa4a4aa, { map: T(streetTexture()), rough: 0.3, metal: 0.2, env: 0.55 }), 0, 0, 8 + 70);
    street.rotation.x = -Math.PI / 2;
    for (const sx of [-1, 1]) {
        add(root, new THREE.BoxGeometry(30, 16, 30), std(0x0c0e12, { rough: 0.8, env: 0.3 }), sx * (14 + 15.2), 8, 8 - 15 + 0.01);
    }
    // wide pavement strip lit by the shop
    const pave = add(root, new THREE.PlaneGeometry(40, 5), std(0x2a2824, { rough: 0.28, metal: 0.2, env: 0.5 }), 0, 0.006, 8 + 2.5); pave.rotation.x = -Math.PI / 2;

    /* ---------------- Facade ---------------- */
    const FZ = HALL.front;
    add(root, new THREE.BoxGeometry(28.4, 2.7, 0.8), charcoal, 0, 5.15, FZ);                         // upper band
    add(root, new THREE.BoxGeometry(28.4, 0.09, 0.06), brassGlow, 0, 3.82, FZ + 0.42);              // brass rule under the band
    add(root, new THREE.BoxGeometry(28.4, 0.09, 0.06), brass, 0, 6.45, FZ + 0.42);
    for (const x of [-14, -7, -2.2, 2.2, 7, 14]) add(root, new THREE.BoxGeometry(0.42, 3.82, 0.55), charcoal, x, 1.91, FZ);
    for (const [a, b] of [[-14, -7], [-7, -2.2], [2.2, 7], [7, 14]]) {
        const w = b - a - 0.42; add(root, new THREE.PlaneGeometry(w, 3.8), glass, (a + b) / 2, 1.9, FZ);
    }
    add(root, new THREE.BoxGeometry(4.4, 0.12, 0.6), brass, 0, 3.76, FZ);                           // door header
    add(root, new THREE.BoxGeometry(4.4, 0.05, 0.62), charcoal, 0, 0.025, FZ);                       // threshold

    // sliding glass doors
    const doorL = new THREE.Group(), doorR = new THREE.Group();
    for (const [grp, sx] of [[doorL, -1], [doorR, 1]]) {
        grp.position.set(sx * 1.06, 0, FZ - 0.12); root.add(grp);
        add(grp, new THREE.PlaneGeometry(2.0, 3.6), glass, 0, 1.85, 0);
        add(grp, new THREE.BoxGeometry(0.05, 3.6, 0.07), brass, sx * -0.97, 1.85, 0);               // meeting stile
        add(grp, new THREE.BoxGeometry(0.05, 3.6, 0.07), brass, sx * 0.97, 1.85, 0);
        add(grp, new THREE.BoxGeometry(2.0, 0.06, 0.07), brass, 0, 3.64, 0);
        add(grp, new THREE.BoxGeometry(2.0, 0.06, 0.07), brass, 0, 0.06, 0);
        add(grp, new THREE.CylinderGeometry(0.018, 0.018, 1.1, 10), brass, sx * -0.82, 1.2, 0.07);  // pull handle
    }

    // ZAARI sign (real brand wordmark) with a soft wash
    const signGlow = add(root, new THREE.PlaneGeometry(9, 2.4), basic(0xffd9a0, { map: T(radialTexture('255,214,150')), additive: true, opacity: 0.55, fog: false }), 0, 5.2, FZ + 0.45);
    let signMat = null;
    if (wordmark) {
        T(wordmark); wordmark.colorSpace = THREE.SRGBColorSpace;
        const sw = 5.6, sh = sw * (wordmark.image.height / wordmark.image.width);
        signMat = M(new THREE.MeshBasicMaterial({ map: wordmark, transparent: true, toneMapped: false, fog: false }));
        add(root, new THREE.PlaneGeometry(sw, sh), signMat, 0, 5.2, FZ + 0.43);
    }
    pulse.push({ mat: signGlow.material, base: 0.55, amp: 0.07, speed: 0.6 });

    /* ---------------- Interior shell ---------------- */
    const hallZ = FZ - HALL.d / 2;
    const floor = add(root, new THREE.PlaneGeometry(HALL.w, HALL.d), std(q.envMap ? 0x2f2f33 : 0x6a6a70, { map: T(floorTexture()), rough: 0.14, metal: 0.35, env: 0.65 }), 0, 0.004, hallZ); floor.rotation.x = -Math.PI / 2;
    const ceil = add(root, new THREE.PlaneGeometry(HALL.w, HALL.d), std(0x14120f, { rough: 0.9 }), 0, HALL.h, hallZ); ceil.rotation.x = Math.PI / 2;
    const wallMat = std(0xffffff, { map: T(plasterTexture(256, '#e9e2d2')), rough: 0.8, env: 0.4 });
    for (const sx of [-1, 1]) { const w = add(root, new THREE.PlaneGeometry(HALL.d, HALL.h), wallMat, sx * HALL.w / 2, HALL.h / 2, hallZ); w.rotation.y = sx < 0 ? Math.PI / 2 : -Math.PI / 2; }
    const back = add(root, new THREE.PlaneGeometry(HALL.w, HALL.h), std(0x2b2823, { rough: 0.85, env: 0.3 }), 0, HALL.h / 2, hallZ - HALL.d / 2);

    // ceiling light strips and cove
    const stripCount = reduced ? (full ? 7 : 5) : 3;
    const strips = new THREE.InstancedMesh(G(new THREE.BoxGeometry(0.14, 0.05, HALL.d - 1.2)), M(new THREE.MeshBasicMaterial({ color: 0xffe6bd, toneMapped: false })), stripCount);
    const dummy = new THREE.Object3D();
    for (let i = 0; i < stripCount; i++) { dummy.position.set(((i + 0.5) / stripCount - 0.5) * (HALL.w - 3), HALL.h - 0.04, hallZ); dummy.updateMatrix(); strips.setMatrixAt(i, dummy.matrix); }
    root.add(strips);
    add(root, new THREE.BoxGeometry(HALL.w, 0.12, 0.12), brass, 0, HALL.h - 0.06, hallZ - HALL.d / 2 + 0.06);

    /* ---------------- Back wall digital screen ---------------- */
    const screen = createScreen(wordmark ? wordmark.image : null, screenText); T(screen.texture);
    const screenMesh = add(root, new THREE.PlaneGeometry(10.4, 3.25), M(new THREE.MeshBasicMaterial({ map: screen.texture, toneMapped: false })), 0, 3.0, hallZ - HALL.d / 2 + 0.03);
    add(root, new THREE.BoxGeometry(10.7, 3.5, 0.02), brass, 0, 3.0, hallZ - HALL.d / 2 + 0.005);      // frame sits behind the screen plane
    const screenGlow = add(root, new THREE.PlaneGeometry(15, 6.5), basic(0xc9a24a, { map: T(radialTexture('201,162,74')), additive: true, opacity: 0.1 }), 0, 3.0, hallZ - HALL.d / 2 + 0.02);
    pulse.push({ mat: screenGlow.material, base: 0.1, amp: 0.025, speed: 0.4 });
    if (q.screens) updaters.push({ every: 1 / 12, t: 0, run: (time) => screen.update(time) });

    /* ---------------- Department bays ---------------- */
    const bayLen = 3.2;
    const shelfGeo = G(new THREE.BoxGeometry(0.46, 0.05, 2.7));
    const ledGeo = G(new THREE.BoxGeometry(0.03, 0.025, 2.6));
    const total = departments.length;
    const shelves = new THREE.InstancedMesh(shelfGeo, ivory, total * 3);
    const leds = new THREE.InstancedMesh(ledGeo, M(new THREE.MeshBasicMaterial({ color: 0xffe0aa, toneMapped: false })), total * 3);
    const bays = [];
    const ringGeo = G(new THREE.TorusGeometry(0.52, 0.02, 8, reduced ? 40 : 24));
    const plinthGeo = G(new THREE.CylinderGeometry(0.5, 0.52, 0.24, reduced ? 40 : 24));
    const poolMat = basic(0xffd9a0, { map: T(radialTexture('255,214,150')), additive: true, opacity: 0.35 });
    const poolGeo = G(new THREE.CircleGeometry(1.15, 24));

    // Only departments that have products are built. They are split between the two walls and centred along each.
    const leftCount = Math.ceil(total / 2), rightCount = total - leftCount, rings = [];
    departments.forEach((d, i) => {
        const side = i < leftCount ? -1 : 1, idx = side < 0 ? i : i - leftCount, count = side < 0 ? leftCount : rightCount;
        const z = hallZ + (idx - (count - 1) / 2) * bayLen;
        const wallX = side * (HALL.w / 2);
        const faceRot = side < 0 ? Math.PI / 2 : -Math.PI / 2;
        const accent = new THREE.Color(d.accent || '#C9A24A');

        add(root, new THREE.BoxGeometry(0.08, 3.5, 2.95), std(0x1c1a16, { rough: 0.8 }), wallX - side * 0.05, 1.9, z);          // backing panel
        add(root, new THREE.BoxGeometry(0.1, 3.5, 0.05), M(new THREE.MeshBasicMaterial({ color: accent, toneMapped: false })), wallX - side * 0.06, 1.9, z - 1.5); // accent edge
        for (let s = 0; s < 3; s++) {
            const k = i * 3 + s, y = 0.85 + s * 0.8;
            dummy.position.set(wallX - side * 0.3, y, z); dummy.rotation.set(0, 0, 0); dummy.updateMatrix();
            shelves.setMatrixAt(k, dummy.matrix);
            dummy.position.set(wallX - side * 0.5, y - 0.04, z); dummy.updateMatrix(); leds.setMatrixAt(k, dummy.matrix);
        }
        const signTex = T(signTexture(d.title, d.tagline || '', d.accent || '#C9A24A', i + 1));
        const sign = add(root, new THREE.PlaneGeometry(2.9, 0.725), M(new THREE.MeshBasicMaterial({ map: signTex, toneMapped: false })), wallX - side * 0.12, 3.95, z);
        sign.rotation.y = faceRot;

        // floor plinth in front of the bay
        const px = wallX - side * 2.6;
        const plinth = add(root, plinthGeo, std(IVORY, { rough: 0.4, metal: 0.05, env: 0.8 }), px, 0.12, z);
        const ring = add(root, ringGeo, brassGlow, px, 0.26, z); ring.rotation.x = Math.PI / 2; rings.push(ring);
        const pool = add(root, poolGeo, poolMat, px, 0.012, z); pool.rotation.x = -Math.PI / 2;

        // slot positions the real products will occupy (stage 4)
        const slots = [];
        for (let s = 0; s < 3; s++) for (let c = 0; c < 4; c++) slots.push({ kind: 'shelf', x: wallX - side * 0.32, y: 0.88 + s * 0.8, z: z - 1.0 + c * 0.66, facing: side < 0 ? 1 : -1 });
        slots.push({ kind: 'plinth', x: px, y: 0.27, z, facing: side < 0 ? 1 : -1 });
        bays.push({ index: i, key: d.key, title: d.title, side, z, wallX, plinthX: px, faceRot, accent: d.accent || '#C9A24A', slots, viewPos: new THREE.Vector3(wallX - side * 7.2, 1.65, z), plinthTop: new THREE.Vector3(px, 0.55, z), lookAt: new THREE.Vector3(wallX - side * 0.5, 1.45, z) });
    });
    updaters.push({ every: 0, t: 0, run: (time, dt) => { for (const r of rings) r.rotation.z += dt * 0.35; } });   // the plinth rings turn slowly
    shelves.instanceMatrix.needsUpdate = true; leds.instanceMatrix.needsUpdate = true; root.add(shelves); root.add(leds);

    /* ---------------- Atrium centre ---------------- */
    add(root, new THREE.BoxGeometry(6.2, 0.46, 1.5), ivory, 0, 0.23, hallZ + 2.0);
    add(root, new THREE.BoxGeometry(6.3, 0.05, 1.6), std(0x25221e, { rough: 0.5, env: 0.4 }), 0, 0.47, hallZ + 2.0);
    add(root, new THREE.BoxGeometry(5.9, 0.12, 1.3), charcoal, 0, 0.06, hallZ + 2.0);
    const rug = add(root, new THREE.CircleGeometry(4.6, 64), std(0x0f0e0c, { rough: 0.9 }), 0, 0.007, hallZ + 2.0); rug.rotation.x = -Math.PI / 2;
    const rugRing = add(root, new THREE.RingGeometry(4.5, 4.6, 64), brassGlow, 0, 0.009, hallZ + 2.0); rugRing.rotation.x = -Math.PI / 2;
    const chand = add(root, new THREE.TorusGeometry(2.3, 0.035, 10, 72), M(new THREE.MeshBasicMaterial({ color: 0xffe3b0, toneMapped: false })), 0, 4.35, hallZ + 2.0); chand.rotation.x = Math.PI / 2;
    const chand2 = add(root, new THREE.TorusGeometry(1.4, 0.03, 10, 56), M(new THREE.MeshBasicMaterial({ color: 0xffe3b0, toneMapped: false })), 0, 4.2, hallZ + 2.0); chand2.rotation.x = Math.PI / 2;
    for (let k = 0; k < 4; k++) { const a = k * Math.PI / 2 + Math.PI / 4; add(root, new THREE.CylinderGeometry(0.01, 0.01, 0.85, 6), brass, Math.cos(a) * 2.3, 4.8, hallZ + 2.0 + Math.sin(a) * 2.3); }
    const chandGlow = add(root, new THREE.CircleGeometry(3.4, 48), basic(0xffd9a0, { map: T(radialTexture('255,214,150')), additive: true, opacity: 0.4 }), 0, 0.014, hallZ + 2.0); chandGlow.rotation.x = -Math.PI / 2;
    updaters.push({ every: 0, t: 0, run: (time, dt) => { chand.rotation.z += dt * 0.05; chand2.rotation.z -= dt * 0.07; } });

    /* ---------------- Directional signage ---------------- */
    const half = Math.ceil(total / 2);
    const names = (list) => list.map((d) => d.title);
    for (const [sx, arrow, list] of [[-1, '←', departments.slice(0, half)], [1, '→', departments.slice(half)]]) {
        if (!list.length) continue;
        const board = add(root, new THREE.PlaneGeometry(2.6, 0.81), M(new THREE.MeshBasicMaterial({ map: T(directionTexture(names(list).slice(0, 3), arrow)), toneMapped: false, side: THREE.DoubleSide })), sx * 5.6, 4.15, hallZ + 1.2);
        for (const dx of [-1.1, 1.1]) add(root, new THREE.CylinderGeometry(0.008, 0.008, HALL.h - 4.15, 6), brass, sx * 5.6 + dx, 4.15 + (HALL.h - 4.15) / 2, hallZ + 1.2);
    }

    /* ---------------- Light ---------------- */
    const hemi = new THREE.HemisphereLight(look.sky, look.ground, (q.lights === 'minimal' ? 0.9 : 0.55) * look.hemi); root.add(hemi);
    const pts = q.lights === 'full' ? [[-6.5, 4.3, -3.5], [6.5, 4.3, -3.5], [-6.5, 4.3, 3.5], [6.5, 4.3, 3.5], [0, 3.9, hallZ + 2.0]] : q.lights === 'reduced' ? [[-6, 4.3, 0], [6, 4.3, 0], [0, 3.9, hallZ + 2.0]] : [[0, 4.2, 2]];
    for (const [x, y, z] of pts) { const p = new THREE.PointLight(look.point, (q.lights === 'minimal' ? 55 : 32) * look.pointK, 15, 2); p.position.set(x, y, z === 3.5 ? z : z); root.add(p); lights.push(p); }
    const door = new THREE.PointLight(0xffd9a0, 40 * look.door, 12, 2); door.position.set(0, 2.6, FZ - 1.6); root.add(door); lights.push(door);
    if (q.lights !== 'minimal') {
        const wash = new THREE.SpotLight(0xffe2b8, 120 * look.wash, 18, Math.PI / 5, 0.6, 1.6); wash.position.set(0, 2.4, FZ + 7); wash.target.position.set(0, 5.1, FZ + 0.4); root.add(wash, wash.target); lights.push(wash);
    }
    // warm spill on the pavement
    const spill = add(root, new THREE.PlaneGeometry(12, 7), basic(0xffd9a0, { map: T(radialTexture('255,214,150')), additive: true, opacity: 0.38 }), 0, 0.012, FZ + 3.4); spill.rotation.x = -Math.PI / 2;
    pulse.push({ mat: spill.material, base: 0.38, amp: 0.04, speed: 0.5 });

    // faint light shafts through the glass in the hall (cheap vertical gradient planes)
    if (full) {
        const shaftTex = T(glowTexture('#ffe2a8'));
        for (const sx of [-1, 1]) for (let k = 0; k < 2; k++) {
            const sh = add(root, new THREE.PlaneGeometry(1.1, 4.8), basic(0xffffff, { map: shaftTex, additive: true, opacity: 0.1, side: THREE.DoubleSide }), sx * (2.8 + k * 4.2), 2.6, FZ - 2.2 - k * 1.4);
            sh.rotation.z = sx * 0.05;
        }
    }

    scene.fog = new THREE.FogExp2(0x0a0c10, 0.011);

    /* ---------------- Per-frame ---------------- */
    // Light level (0..1) drives the entrance: the sign and the hall "switch on". Afterwards the lights breathe very slightly.
    const lvl = { v: 1 }; let baseI = null; const hemiBase = hemi.intensity;
    const setLightLevel = (v) => {
        lvl.v = v; baseI ||= lights.map((l) => l.intensity);
        lights.forEach((l, i) => (l.intensity = baseI[i] * v)); hemi.intensity = hemiBase * (0.35 + 0.65 * v);
    };
    const update = (time, dt, calm = false) => {
        for (const p of pulse) p.mat.opacity = (p.base + Math.sin(time * p.speed * 2) * p.amp) * lvl.v;
        if (!calm && lvl.v >= 1 && q.lights !== 'minimal') { baseI ||= lights.map((l) => l.intensity); lights.forEach((l, i) => (l.intensity = baseI[i] * (1 + Math.sin(time * 0.3 + i * 1.7) * 0.03))); }
        for (const u of updaters) { u.t += dt; if (u.every === 0) u.run(time, dt); else if (u.t >= u.every) { u.t = 0; u.run(time, dt); } }
    };

    const dispose = () => {
        root.traverse((o) => { if (o.isInstancedMesh) o.dispose(); });
        scene.remove(root); scene.fog = null;
        track.geo.forEach((g) => g.dispose()); track.mat.forEach((m) => m.dispose()); track.tex.forEach((t) => t.dispose());
    };

    return { root, doors: { left: doorL, right: doorR, closedX: 1.06 }, bays, screen, update, dispose, hallZ, fx: { signMat, setLightLevel } };
}
