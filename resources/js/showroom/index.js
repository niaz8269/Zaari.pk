import * as THREE from 'three';
import gsap from 'gsap';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { QUALITY } from './capability.js';
import { skyTexture } from './textures.js';
import { buildShowroom, HALL } from './scene/building.js';
import { createNavigator } from './navigation.js';
import { bindUi } from './ui.js';
import { createDisplays } from './displays.js';
import { bindPanel } from './panel.js';
import { fetchShowroomData, fetchAvailability } from './data.js';
import { track } from './analytics.js';
import { createAudio } from './audio.js';
import { createDust } from './fx.js';
import { createMonitor } from './perf.js';

/**
 * Starts the virtual store inside `mount`. Loaded lazily: this file (and three + gsap) is only fetched when a visitor presses "Enter Showroom".
 * Returns a controller: { play, skipIntro, dispose, tier, nav, ... }.
 */
export async function startShowroom({ root, mount, dataUrl, availUrl, screenText, lighting = 'warm', tier = 'balanced', instant = false, startAt = 0, onSlow = () => {}, reducedMotion = false, coarse = false, wordmarkUrl, onProgress = () => {}, onError = () => {}, onLost = null, onEntered = () => {} }) {
    const q = QUALITY[tier] || QUALITY.balanced;
    onProgress(0.08, 'Checking what is in stock');
    // The real stock decides which departments exist. Empty departments are never built.
    const departments = await fetchShowroomData(dataUrl);
    if (!departments.length) throw new Error('The shelves are being restocked.');
    onProgress(0.14, 'Preparing the showroom');

    const renderer = new THREE.WebGLRenderer({
        antialias: q.antialias && !(coarse && tier !== 'high'),                               // phones: smoother and lighter on memory (iOS Safari kills heavy WebGL pages)
        powerPreference: coarse ? 'default' : (tier === 'performance' ? 'low-power' : 'high-performance'), alpha: false,
    });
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

    const store = buildShowroom({ scene, q, departments, wordmark, envMap: env, screenText, lighting });
    onProgress(0.9, 'Opening the doors');

    /* ---------------- Camera rig and navigation ---------------- */
    if (!reducedMotion && !instant) { store.fx.setLightLevel(0.2); if (store.fx.signMat) store.fx.signMat.opacity = 0; }      // dark until the entrance switches the building on
    const rig = { pos: new THREE.Vector3(0, 1.65, 28), look: new THREE.Vector3(0, 3.6, HALL.front) };
    const target = new THREE.Vector3();
    const displays = createDisplays({ scene, store, departments, q, quality: q, reducedMotion });
    const nav = createNavigator({ scene, camera, mount, rig, store, departments, reducedMotion, coarse, getPickables: displays.pickables });
    const ext = {};
    const ui = bindUi({ root, nav, departments, reducedMotion, coarse, ext });
    const panel = bindPanel({ root, nav, displays, availUrl, reducedMotion });
    ext.panel = panel;

    /* ---------------- Optional sound (off by default; nothing plays until the visitor turns it on) ---------------- */
    const sndBtn = root.querySelector('#sr-audio'), volEl = root.querySelector('#sr-vol'), live = root.querySelector('#sr-live');
    const audio = createAudio({ music: root.dataset.music || '', onChange: ({ on, vol }) => syncSound(on, vol) });
    function syncSound(on, vol) {
        if (!sndBtn) return;
        sndBtn.setAttribute('aria-pressed', on ? 'true' : 'false'); sndBtn.setAttribute('aria-label', on ? 'Turn sound off' : 'Turn sound on'); sndBtn.title = on ? 'Sound is on' : 'Sound is off';
        sndBtn.querySelector('[data-snd="on"]').classList.toggle('hidden', !on); sndBtn.querySelector('[data-snd="off"]').classList.toggle('hidden', on);
        if (volEl) { volEl.classList.toggle('hidden', !on); volEl.value = Math.round(vol * 100); }
    }
    let stopArming = () => {};
    if (sndBtn) {
        if (root.dataset.audio !== '1' || !audio.supported) sndBtn.classList.add('hidden');
        else {
            sndBtn.addEventListener('click', async () => {
                if (audio.on) { audio.disable(); live.textContent = 'Sound off'; return; }
                const ok = await audio.enable();
                live.textContent = ok ? 'Sound on' : 'Sound is not available on this device';
                if (ok) audio.play('tick');
            });
            if (volEl) volEl.addEventListener('input', () => audio.setVolume(volEl.value / 100));
            syncSound(false, audio.volume);
            stopArming = audio.armOnGesture(root.querySelector('#sr-stage'));                 // a remembered "on" starts at the first tap or key, never by itself
        }
    }
    ext.toggleSound = () => sndBtn && !sndBtn.classList.contains('hidden') && sndBtn.click();

    // choosing a shoe: the camera comes to it and its real details open
    nav.on('select', (mesh) => {
        const it = displays.find(mesh); if (!it) return;
        track('select', { product: it.product.id, section: departments[it.bay]?.key });
        audio.play('open'); displays.pulse(mesh);
        nav.focusOn(displays.focusPose(mesh)); panel.open(it.product);
    });
    // arriving at a department: load its photos (and its neighbours'), and ask the server what is still available
    let firstArrival = true;
    nav.on('arrive', async (wp) => {
        if (!firstArrival) audio.play('arrive'); firstArrival = false;
        displays.ensurePhotos(Math.max(0, wp.index - 1));
        if (wp.bay) track('section', { section: wp.key });
        if (wp.bay) { const items = await fetchAvailability(availUrl, displays.idsForBay(wp.index - 1)); if (items.length) displays.applyAvailability(items); }
    });
    nav.on('depart', () => panel.close({ release: false }));
    // adding to the bag: a soft confirmation sound and a small bump on the bag icon
    const onAdded = () => { audio.play('add'); const bag = root.querySelector('#sr-bag'); if (bag && !reducedMotion) { bag.classList.remove('sr-bump'); void bag.offsetWidth; bag.classList.add('sr-bump'); } };
    root.addEventListener('sr:added', onAdded);

    // a few dust motes in the light: high quality only, never with reduced motion
    const dust = (q.detail === 'full' && !reducedMotion) ? createDust({ scene }) : null;

    const resize = () => {
        const w = mount.clientWidth || window.innerWidth, h = mount.clientHeight || window.innerHeight;
        renderer.setSize(w, h, false); camera.aspect = w / h;
        // phones held upright see a narrow slice, so use a tighter lens there: the shelves fill the screen instead of floating in it
        camera.userData.baseFov = (w / h) < 0.8 ? 46 : (w < 700 ? 62 : 52);
        camera.fov = camera.userData.baseFov; camera.updateProjectionMatrix();
    };
    const ro = new ResizeObserver(resize); ro.observe(mount); resize();

    /* ---------------- Render loop ---------------- */
    // Battery and heat: when nothing is moving or being touched for a few seconds, lighter tiers drop to 24 fps. Any input wakes it at once.
    let lastInput = performance.now(), enteredAt = 0; const wake = () => { lastInput = performance.now(); };
    for (const ev of ['pointermove', 'pointerdown', 'wheel', 'touchstart']) mount.addEventListener(ev, wake, { passive: true });
    document.addEventListener('keydown', wake);
    nav.on('zoom', wake);                                            // the + / - buttons are outside the canvas, so they must wake the renderer themselves
    const monitor = createMonitor();                                  // steps quality down once if the device cannot keep up
    const clock = new THREE.Clock(); let time = 0, last = 0, running = true;
    const frame = () => {
        const dt = Math.min(clock.getDelta(), 0.1); time += dt;
        const idle = tier !== 'high' && entered && !nav.busy && !panel.isOpen() && (performance.now() - lastInput) > 4000;
        // Any touch, zoom or drag runs at the screen's own rate, even on the lightest tier; the frame cap only applies while nothing is happening.
        const interacting = nav.busy || (performance.now() - lastInput) < 1200;
        const cap = interacting ? 0 : (q.fpsCap || (idle ? 24 : 0));
        if (cap && (performance.now() - last) < 1000 / cap - 2) return;
        last = performance.now();
        if (entered && !idle && !document.hidden && performance.now() - enteredAt > 3000 && monitor.push(dt)) onSlow(tier);
        store.update(time, dt, reducedMotion); nav.update(time); displays.update(time, reducedMotion); if (dust) dust.update(time, dt);
        camera.position.copy(rig.pos);
        camera.lookAt(nav.active ? nav.lookTarget(target, dt) : rig.look);
        renderer.render(scene, camera);
    };
    renderer.setAnimationLoop(frame);
    const onVis = () => { if (document.hidden) { renderer.setAnimationLoop(null); running = false; nav.stopTour(); } else if (!running) { clock.getDelta(); renderer.setAnimationLoop(frame); running = true; } };
    document.addEventListener('visibilitychange', onVis);

    const lost = (e) => { e.preventDefault(); if (onLost) onLost(); else onError('The 3D view was interrupted by the device. You can reopen it or continue shopping normally.'); };
    renderer.domElement.addEventListener('webglcontextlost', lost);

    /* ---------------- Entrance sequence ---------------- */
    const doors = store.doors;
    const open = { v: 0 };
    const applyDoors = () => { doors.left.position.x = -doors.closedX - open.v * 2.1; doors.right.position.x = doors.closedX + open.v * 2.1; };
    applyDoors();

    const final = nav.waypoints[0];
    let tl = null, entered = false;
    const enterHall = () => { if (entered) return; entered = true; enteredAt = performance.now(); wake(); nav.activate(); displays.reveal({ instant: reducedMotion || instant }); ui.entered(); onEntered(); };

    const play = () => {
        if (reducedMotion || instant) {
            store.fx.setLightLevel(1); rig.pos.copy(final.pos); rig.look.copy(final.look); open.v = 1; applyDoors(); enterHall();
            if (startAt > 0) nav.goTo(startAt, { instant: true });                    // a quality switch puts you back where you were
            return;
        }
        // the building switches on: sign first, then the hall lights, then the chime as the doors open
        const lightObj = { v: 0.2 }; store.fx.setLightLevel(0.2); if (store.fx.signMat) store.fx.signMat.opacity = 0;
        tl = gsap.timeline({ defaults: { ease: 'power2.inOut' }, onComplete: enterHall });
        if (store.fx.signMat) tl.to(store.fx.signMat, { opacity: 1, duration: 1.8, ease: 'power1.out' }, 0.3);
        tl.to(lightObj, { v: 1, duration: 3, ease: 'power1.inOut', onUpdate: () => store.fx.setLightLevel(lightObj.v) }, 1.0)
          .call(() => audio.play('chime'), null, 3.0);
        tl.to(rig.pos, { z: 15.5, y: 1.62, duration: 4.2, ease: 'power1.inOut' }, 0)
          .to(rig.look, { y: 2.6, z: HALL.front - 1, duration: 4.2, ease: 'power1.inOut' }, 0)
          .to(open, { v: 1, duration: 1.8, ease: 'power2.inOut', onUpdate: applyDoors }, 3.0)
          .to(rig.pos, { z: 9.6, duration: 2.6, ease: 'power2.in' }, 4.0)
          .to(rig.look, { x: 0, y: 2.5, z: -4, duration: 2.6 }, 4.0)
          .to(rig.pos, { x: final.pos.x, z: final.pos.z, y: final.pos.y, duration: 3.0, ease: 'power3.out' }, 6.5)
          .to(rig.look, { x: final.look.x, y: final.look.y, z: final.look.z, duration: 3.0, ease: 'power3.out' }, 6.5);
    };
    // establishing shot first, so the first frame is already beautiful
    rig.pos.set(0, 1.65, 28); rig.look.set(0, 3.6, HALL.front);
    onProgress(1, 'Ready');

    const skipIntro = () => {
        if (!tl || !tl.isActive()) return;
        tl.timeScale(6);
    };

    const dispose = () => {
        for (const ev of ['pointermove', 'pointerdown', 'wheel', 'touchstart']) mount.removeEventListener(ev, wake);
        document.removeEventListener('keydown', wake);
        if (tl) tl.kill();
        renderer.setAnimationLoop(null);
        document.removeEventListener('visibilitychange', onVis);
        renderer.domElement.removeEventListener('webglcontextlost', lost);
        ro.disconnect();
        stopArming(); root.removeEventListener('sr:added', onAdded); audio.dispose(); if (dust) dust.dispose();
        panel.dispose(); ui.dispose(); nav.dispose(); displays.dispose(); store.dispose();
        if (env) env.dispose(); if (pmrem) pmrem.dispose();
        if (scene.background && scene.background.dispose) scene.background.dispose();
        // give the GPU memory back at once (iOS Safari limits the total canvas memory and live contexts)
        try { renderer.forceContextLoss(); } catch (e) {}
        renderer.dispose(); renderer.setSize(0, 0, false);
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

    return { play, skipIntro, dispose, tier, bays: store.bays, camera, rig, stats, bench, nav, displays, panel, departments, audio };
}
