import * as THREE from 'three';
import gsap from 'gsap';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { QUALITY } from './capability.js';
import { skyTexture } from './textures.js';
import { buildShowroom, HALL } from './scene/building.js';

/**
 * Starts the virtual store inside `mount`. Loaded lazily: this file (and three + gsap) is only fetched when a visitor presses "Enter Showroom".
 * Returns a controller: { dispose, skipIntro, onReady, tier }.
 */
export async function startShowroom({ mount, departments, tier = 'balanced', reducedMotion = false, wordmarkUrl, onProgress = () => {}, onError = () => {}, onEntered = () => {} }) {
    const q = QUALITY[tier] || QUALITY.balanced;
    onProgress(0.08, 'Preparing the showroom');

    const renderer = new THREE.WebGLRenderer({ antialias: q.antialias, powerPreference: tier === 'performance' ? 'low-power' : 'high-performance', alpha: false });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, q.dpr));
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.05;
    renderer.domElement.className = 'h-full w-full block touch-none';
    renderer.domElement.setAttribute('aria-hidden', 'true');
    mount.appendChild(renderer.domElement);

    const scene = new THREE.Scene();
    scene.background = skyTexture();
    const camera = new THREE.PerspectiveCamera(window.innerWidth < 700 ? 62 : 52, 1, 0.1, 140);

    let env = null, pmrem = null;
    if (q.envMap) {
        pmrem = new THREE.PMREMGenerator(renderer);
        env = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
        scene.environmentIntensity = 0.5;
    }
    onProgress(0.3, 'Building the store');

    let wordmark = null;
    if (wordmarkUrl) {
        try { wordmark = await new THREE.TextureLoader().loadAsync(wordmarkUrl); } catch (e) { wordmark = null; }
    }
    onProgress(0.55, 'Lighting the hall');
    await new Promise((r) => requestAnimationFrame(r));            // let the loader paint before the heavy build

    const store = buildShowroom({ scene, q, departments, wordmark, envMap: env });
    onProgress(0.9, 'Opening the doors');

    /* ---------------- Camera rig ---------------- */
    const rig = { pos: new THREE.Vector3(0, 1.65, 28), look: new THREE.Vector3(0, 3.6, HALL.front), fov: camera.fov };
    const look = { x: 0, y: 0 };                  // pointer parallax, only inside the hall
    let parallax = false;
    const target = new THREE.Vector3();

    const resize = () => {
        const w = mount.clientWidth || window.innerWidth, h = mount.clientHeight || window.innerHeight;
        renderer.setSize(w, h, false); camera.aspect = w / h;
        camera.fov = w < 700 ? 62 : 52; camera.updateProjectionMatrix();
    };
    const ro = new ResizeObserver(resize); ro.observe(mount); resize();

    const onPointer = (e) => {
        if (!parallax || e.pointerType === 'touch') return;
        const r = mount.getBoundingClientRect();
        look.tx = ((e.clientX - r.left) / r.width - 0.5) * 2; look.ty = ((e.clientY - r.top) / r.height - 0.5) * 2;
    };
    mount.addEventListener('pointermove', onPointer);
    look.tx = 0; look.ty = 0;

    /* ---------------- Render loop ---------------- */
    const clock = new THREE.Clock(); let time = 0, last = 0, running = true, rafId = 0;
    const frame = () => {
        const dt = Math.min(clock.getDelta(), 0.1); time += dt;
        if (q.fpsCap && (performance.now() - last) < 1000 / q.fpsCap - 2) return;
        last = performance.now();
        store.update(time, dt);
        look.x += (look.tx - look.x) * Math.min(1, dt * 3); look.y += (look.ty - look.y) * Math.min(1, dt * 3);
        camera.position.copy(rig.pos);
        target.copy(rig.look);
        if (parallax) { target.x += look.x * 1.3; target.y -= look.y * 0.55; }
        camera.lookAt(target);
        renderer.render(scene, camera);
    };
    renderer.setAnimationLoop(frame);
    const onVis = () => { if (document.hidden) { renderer.setAnimationLoop(null); running = false; } else if (!running) { clock.getDelta(); renderer.setAnimationLoop(frame); running = true; } };
    document.addEventListener('visibilitychange', onVis);

    const lost = (e) => { e.preventDefault(); onError('The 3D view was interrupted by the device. You can reopen it or continue shopping normally.'); };
    renderer.domElement.addEventListener('webglcontextlost', lost);

    /* ---------------- Entrance sequence ---------------- */
    const doors = store.doors;
    const open = { v: 0 };
    const applyDoors = () => { doors.left.position.x = -doors.closedX - open.v * 2.1; doors.right.position.x = doors.closedX + open.v * 2.1; };
    applyDoors();

    const final = { pos: new THREE.Vector3(0, 1.68, 4.2), look: new THREE.Vector3(0, 2.4, -6) };
    let tl = null;
    const enterHall = () => { parallax = true; onEntered(); };

    const play = () => {
        if (reducedMotion) {
            rig.pos.copy(final.pos); rig.look.copy(final.look); open.v = 1; applyDoors(); enterHall(); return;
        }
        tl = gsap.timeline({ defaults: { ease: 'power2.inOut' }, onComplete: enterHall });
        tl.to(rig.pos, { z: 15.5, y: 1.62, duration: 4.2, ease: 'power1.inOut' }, 0)
          .to(rig.look, { y: 2.6, z: HALL.front - 1, duration: 4.2, ease: 'power1.inOut' }, 0)
          .to(open, { v: 1, duration: 1.8, ease: 'power2.inOut', onUpdate: applyDoors }, 3.0)
          .to(rig.pos, { z: 9.6, duration: 2.6, ease: 'power2.in' }, 4.0)
          .to(rig.look, { x: 0, y: 2.5, z: -4, duration: 2.6 }, 4.0)
          .to(rig.pos, { z: final.pos.z, y: final.pos.y, duration: 3.0, ease: 'power3.out' }, 6.5)
          .to(rig.look, { y: final.look.y, z: final.look.z, duration: 3.0, ease: 'power3.out' }, 6.5);
    };
    // establishing shot first, so the first frame is already beautiful
    rig.pos.set(0, 1.65, 28); rig.look.set(0, 3.6, HALL.front);
    onProgress(1, 'Ready');

    const skipIntro = () => {
        if (!tl || !tl.isActive()) return;
        tl.timeScale(6);
    };

    const dispose = () => {
        if (tl) tl.kill();
        renderer.setAnimationLoop(null);
        document.removeEventListener('visibilitychange', onVis);
        mount.removeEventListener('pointermove', onPointer);
        renderer.domElement.removeEventListener('webglcontextlost', lost);
        ro.disconnect();
        store.dispose();
        if (env) env.dispose(); if (pmrem) pmrem.dispose();
        if (scene.background && scene.background.dispose) scene.background.dispose();
        renderer.dispose();
        renderer.domElement.remove();
    };

    /** Render statistics for the performance budgets (draw calls, triangles, GPU memory objects). */
    const stats = () => ({ calls: renderer.info.render.calls, triangles: renderer.info.render.triangles, geometries: renderer.info.memory.geometries, textures: renderer.info.memory.textures, dpr: renderer.getPixelRatio() });

    /** Synchronous render benchmark (ms per frame, GPU included). Used for the performance report, not in normal use. */
    const bench = (frames = 60) => {
        const gl = renderer.getContext(); renderer.setAnimationLoop(null);
        gl.finish(); const t0 = performance.now();
        for (let i = 0; i < frames; i++) { camera.position.copy(rig.pos); camera.lookAt(rig.look); renderer.render(scene, camera); }
        gl.finish(); const ms = (performance.now() - t0) / frames;
        if (running) renderer.setAnimationLoop(frame);

        return { msPerFrame: Math.round(ms * 100) / 100, fpsPotential: Math.round(1000 / ms) };
    };

    return { play, skipIntro, dispose, tier, bays: store.bays, camera, rig, stats, bench };
}
