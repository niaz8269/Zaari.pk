import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

/**
 * Viewer for a genuine 3D model (GLB) uploaded for a product: rotate, zoom, pan, reset, lighting presets, labelled hotspots.
 * Loaded only when a visitor presses "View in 3D" on a product that has a model, in its own small chunk.
 */
const LIGHTS = {
    studio: { key: 0xffffff, fill: 0xffffff, env: 0.9, bg: 0xe8e0d1 },
    warm: { key: 0xffd9a0, fill: 0xffb870, env: 0.55, bg: 0xdccdb4 },
    cool: { key: 0xdce8ff, fill: 0xa8c4ff, env: 0.7, bg: 0xd3dae3 },
};

export async function openModelViewer({ host, model, reducedMotion = false, dpr = 1.75, onError = () => {} }) {
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, dpr));
    renderer.toneMapping = THREE.ACESFilmicToneMapping; renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.domElement.className = 'block h-full w-full touch-none'; renderer.domElement.setAttribute('aria-hidden', 'true');
    host.appendChild(renderer.domElement);

    const scene = new THREE.Scene(); scene.background = new THREE.Color(LIGHTS.studio.bg);
    const camera = new THREE.PerspectiveCamera(38, 1, 0.05, 100);
    const pmrem = new THREE.PMREMGenerator(renderer); const env = pmrem.fromScene(new RoomEnvironment(), 0.04).texture; scene.environment = env;
    const key = new THREE.DirectionalLight(0xffffff, 2.2); key.position.set(3, 5, 4); const fill = new THREE.DirectionalLight(0xffffff, 0.8); fill.position.set(-4, 2, -3);
    scene.add(key, fill);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true; controls.dampingFactor = 0.08; controls.enablePan = true; controls.screenSpacePanning = true; controls.minDistance = 1.2; controls.maxDistance = 9; controls.autoRotate = false; controls.autoRotateSpeed = 1.2;
    controls.listenToKeyEvents(host);                                                    // arrow keys rotate when the viewer has focus
    let obj = null; const pins = [];

    const resize = () => { const w = host.clientWidth || 300, h = host.clientHeight || 220; renderer.setSize(w, h, false); camera.aspect = w / h; camera.updateProjectionMatrix(); };
    const ro = new ResizeObserver(resize); ro.observe(host); resize();

    // load the model; it is fitted to a 2 unit box and centred, whatever units it was made in
    try {
        const gltf = await new GLTFLoader().loadAsync(model.url);
        obj = gltf.scene;
        const box = new THREE.Box3().setFromObject(obj), size = box.getSize(new THREE.Vector3()), centre = box.getCenter(new THREE.Vector3());
        const s = 2 / Math.max(size.x, size.y, size.z || 1, 0.0001);
        obj.scale.setScalar(s); obj.position.sub(centre.multiplyScalar(s));
        scene.add(obj);
    } catch (e) {
        dispose(); onError('The 3D model could not be loaded. Showing the photographs instead.'); return null;
    }

    const home = new THREE.Vector3(2.4, 1.3, 3.0);
    function reset() { camera.position.copy(home); controls.target.set(0, 0, 0); controls.update(); }
    reset();

    // hotspots: small labelled points that follow the model
    for (const h of (model.hotspots || []).slice(0, 8)) {
        const el = document.createElement('button'); el.type = 'button';
        el.className = 'absolute z-10 -translate-x-1/2 -translate-y-1/2 whitespace-nowrap border border-ink/60 bg-ivory/90 px-1.5 py-0.5 text-[10px] uppercase tracking-[.12em] text-ink';
        el.textContent = h.label; el.setAttribute('aria-label', `Point of interest: ${h.label}`); el.style.display = 'none';
        host.appendChild(el); pins.push({ el, v: new THREE.Vector3(h.x, h.y, h.z) });
    }
    const tmp = new THREE.Vector3();

    function setLight(name) {
        const L = LIGHTS[name] || LIGHTS.studio;
        key.color.setHex(L.key); fill.color.setHex(L.fill); scene.environmentIntensity = L.env; scene.background.setHex(L.bg);
    }
    setLight('studio');

    let running = true;
    renderer.setAnimationLoop(() => {
        controls.update();
        renderer.render(scene, camera);
        const w = host.clientWidth, h = host.clientHeight;
        for (const p of pins) {
            tmp.copy(p.v).project(camera);
            const visible = tmp.z < 1 && Math.abs(tmp.x) < 1.05 && Math.abs(tmp.y) < 1.05;
            p.el.style.display = visible ? '' : 'none';
            if (visible) { p.el.style.left = `${(tmp.x * 0.5 + 0.5) * w}px`; p.el.style.top = `${(-tmp.y * 0.5 + 0.5) * h}px`; }
        }
    });
    const onVis = () => { if (document.hidden) { renderer.setAnimationLoop(null); running = false; } };
    document.addEventListener('visibilitychange', onVis);

    function dispose() {
        renderer.setAnimationLoop(null); document.removeEventListener('visibilitychange', onVis); ro.disconnect();
        try { controls.dispose(); } catch (e) {}
        scene.traverse((o) => {
            if (o.geometry) o.geometry.dispose();
            if (o.material) for (const m of [].concat(o.material)) { for (const k in m) if (m[k] && m[k].isTexture) m[k].dispose(); m.dispose(); }
        });
        env.dispose(); pmrem.dispose(); renderer.dispose();
        pins.forEach((p) => p.el.remove()); renderer.domElement.remove();
    }

    return { dispose, reset, setLight, setAutoRotate: (on) => { controls.autoRotate = !!on && !reducedMotion; }, get autoRotate() { return controls.autoRotate; } };
}
