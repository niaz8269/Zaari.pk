import * as THREE from 'three';

/** Drifting dust motes in the light of the hall. High quality only, and never with reduced motion. A handful of points, updated cheaply. */
export function createDust({ scene, count = 70 }) {
    const c = document.createElement('canvas'); c.width = c.height = 32; const g = c.getContext('2d');
    const r = g.createRadialGradient(16, 16, 0, 16, 16, 16); r.addColorStop(0, 'rgba(255,236,200,.9)'); r.addColorStop(1, 'rgba(255,236,200,0)'); g.fillStyle = r; g.fillRect(0, 0, 32, 32);
    const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace;
    const geo = new THREE.BufferGeometry(); const pos = new Float32Array(count * 3), seed = new Float32Array(count);
    for (let i = 0; i < count; i++) { pos[i * 3] = (Math.random() - 0.5) * 20; pos[i * 3 + 1] = 0.4 + Math.random() * 4.2; pos[i * 3 + 2] = (Math.random() - 0.5) * 14; seed[i] = Math.random() * 6.28; }
    geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
    const mat = new THREE.PointsMaterial({ map: tex, size: 0.07, transparent: true, opacity: 0.35, depthWrite: false, blending: THREE.AdditiveBlending, sizeAttenuation: true, fog: false });
    const pts = new THREE.Points(geo, mat); pts.frustumCulled = false; scene.add(pts);

    return {
        update(time, dt) {
            const a = geo.attributes.position.array;
            for (let i = 0; i < count; i++) {
                a[i * 3 + 1] += dt * (0.012 + (i % 5) * 0.004); a[i * 3] += Math.sin(time * 0.2 + seed[i]) * dt * 0.02;
                if (a[i * 3 + 1] > 4.8) a[i * 3 + 1] = 0.3;
            }
            geo.attributes.position.needsUpdate = true;
        },
        dispose() { scene.remove(pts); geo.dispose(); mat.dispose(); tex.dispose(); },
    };
}
