import * as THREE from 'three';
import gsap from 'gsap';

/**
 * Showroom navigation. Deliberately not a free-fly camera:
 *  - waypoint travel with eased glides (speed and acceleration are capped by the duration formula),
 *  - drag-to-look with hard yaw/pitch limits and damping (no roll, no unbounded spin),
 *  - an optional cinematic tour that stops the moment the visitor does anything.
 */
const UP = new THREE.Vector3(0, 1, 0);
const clamp = (v, a, b) => Math.max(a, Math.min(b, v));

function ringTexture() {
    const c = document.createElement('canvas'); c.width = c.height = 128; const g = c.getContext('2d');
    const r = g.createRadialGradient(64, 64, 8, 64, 64, 62);
    r.addColorStop(0, 'rgba(255,226,168,.0)'); r.addColorStop(0.55, 'rgba(255,226,168,.12)'); r.addColorStop(0.7, 'rgba(255,226,168,.95)'); r.addColorStop(0.78, 'rgba(255,226,168,.25)'); r.addColorStop(1, 'rgba(255,226,168,0)');
    g.fillStyle = r; g.fillRect(0, 0, 128, 128);
    g.fillStyle = 'rgba(255,240,205,.95)'; g.beginPath(); g.arc(64, 64, 6, 0, Math.PI * 2); g.fill();
    const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace;
    return t;
}

export function createNavigator({ scene, camera, mount, rig, store, departments, reducedMotion, coarse, getPickables = () => [] }) {
    const handlers = {};
    const on = (e, fn) => ((handlers[e] ||= []).push(fn), () => handlers[e].splice(handlers[e].indexOf(fn), 1));
    const emit = (e, d) => (handlers[e] || []).slice().forEach((fn) => fn(d));

    /* ---- waypoints: 0 = the hall, 1..n = departments ---- */
    const waypoints = [{ index: 0, key: 'hall', title: 'The hall', tagline: 'Welcome to ZAARI', link: null, pos: new THREE.Vector3(0, 1.68, 4.2), look: new THREE.Vector3(0, 2.4, -6) }];
    store.bays.forEach((b, i) => waypoints.push({ index: i + 1, key: b.key, title: b.title, tagline: departments[i]?.tagline || '', link: departments[i]?.link || null, accent: b.accent, pos: b.viewPos.clone(), look: b.lookAt.clone(), bay: b }));

    let current = 0, active = false, tween = null, tourOn = false, tourTimer = null;
    /* ---- zoom: narrows the field of view (1x to 3.2x) by pinch, wheel or the + / - buttons. It resets whenever the camera travels. ---- */
    const ZMAX = 3.2; let zoom = 1, tz = 1, lastT = 0;
    const setZoom = (z, snap = false) => { tz = clamp(z, 1, ZMAX); if (snap) zoom = tz; emit('zoom', tz); };
    const zoomBy = (f) => { stopTour(true); setZoom(tz * f); };
    function applyFov() { const f = (camera.userData.baseFov || camera.fov) / zoom; if (Math.abs(camera.fov - f) > 0.01) { camera.fov = f; camera.updateProjectionMatrix(); } }
    const off = { yaw: 0, pitch: 0, ty: 0, tp: 0 };

    /* ---- hotspots (glowing rings over each department's plinth) ---- */
    const tex = ringTexture();
    const spriteMat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, opacity: 0.9, fog: false });
    const hotspots = store.bays.map((b, i) => {
        const s = new THREE.Sprite(spriteMat.clone()); s.material.map = tex;
        s.position.copy(b.plinthTop); s.scale.setScalar(coarse ? 0.95 : 0.7); s.userData = { wp: i + 1, label: b.title, base: coarse ? 0.95 : 0.7 };
        s.visible = false; scene.add(s);

        return s;
    });
    const raycaster = new THREE.Raycaster();
    const ndc = new THREE.Vector2();
    const pick = (clientX, clientY) => {
        const r = mount.getBoundingClientRect();
        ndc.set(((clientX - r.left) / r.width) * 2 - 1, -((clientY - r.top) / r.height) * 2 + 1);
        raycaster.setFromCamera(ndc, camera);
        // product displays take priority over travel rings
        const shown = getPickables().filter((m) => m.visible);
        const d = raycaster.intersectObjects(shown, false)[0];
        if (d) return { type: 'display', object: d.object, label: d.object.userData.product?.name || 'Product' };
        const hit = raycaster.intersectObjects(hotspots.filter((h) => h.visible), false)[0];

        return hit ? { type: 'ring', object: hit.object, label: hit.object.userData.label } : null;
    };

    /* ---- focusing a display (the camera eases in front of it; release() returns to the department view) ---- */
    let focused = false;
    function focusOn(pose) {
        if (!active) return;
        stopTour(true); if (tween) tween.kill(); focused = true; off.ty = 0; off.tp = 0; setZoom(1);
        hotspots.forEach((h) => (h.visible = false));
        if (reducedMotion) { rig.pos.copy(pose.pos); rig.look.copy(pose.look); return; }
        const dur = clamp(0.8 + rig.pos.distanceTo(pose.pos) * 0.12, 1.0, 2.2);
        tween = gsap.timeline();
        tween.to(rig.pos, { x: pose.pos.x, y: pose.pos.y, z: pose.pos.z, duration: dur, ease: 'power2.inOut' }, 0)
             .to(rig.look, { x: pose.look.x, y: pose.look.y, z: pose.look.z, duration: dur, ease: 'power2.inOut' }, 0);
    }
    function release() {
        if (!focused) return;
        focused = false; goTo(current);
    }

    /* ---- travel ---- */
    function goTo(i, { instant = false } = {}) {
        if (!active) return;                                  // not while the entrance sequence is still playing
        i = ((i % waypoints.length) + waypoints.length) % waypoints.length;
        if (tween) tween.kill(); setZoom(1);
        const wp = waypoints[i];
        emit('depart', { from: waypoints[current], to: wp });
        off.ty = 0; off.tp = 0;
        const done = () => { current = i; hotspots.forEach((h) => (h.visible = active && h.userData.wp !== i)); emit('arrive', wp); };
        current = i;
        if (instant || reducedMotion) { rig.pos.copy(wp.pos); rig.look.copy(wp.look); done(); return; }
        focused = false;
        const dist = rig.pos.distanceTo(wp.pos);
        const dur = clamp(0.9 + dist * 0.11, 1.3, 3.4);
        tween = gsap.timeline({ onComplete: done });
        tween.to(rig.pos, { x: wp.pos.x, y: wp.pos.y, z: wp.pos.z, duration: dur, ease: 'power2.inOut' }, 0)
             .to(rig.look, { x: wp.look.x, y: wp.look.y, z: wp.look.z, duration: dur * 0.92, ease: 'power2.inOut' }, 0);
        hotspots.forEach((h) => (h.visible = false));
    }
    const next = () => { stopTour(true); goTo(current + 1); };
    const prev = () => { stopTour(true); goTo(current - 1); };

    /* ---- tour ---- */
    function tourStep() {
        if (!tourOn) return;
        const nextIndex = (current + 1) % waypoints.length;
        goTo(nextIndex);
        const dwell = 3800;
        // schedule the following step after arrival + dwell
        const off1 = on('arrive', function once() { off1(); if (!tourOn) return; tourTimer = setTimeout(tourStep, dwell); });
    }
    function startTour() {
        if (reducedMotion || !active) return false;
        tourOn = true; emit('tour', true); tourStep(); return true;
    }
    function stopTour(silent = false) {
        if (!tourOn) return;
        tourOn = false; clearTimeout(tourTimer); emit('tour', false);
    }

    /* ---- drag to look + tap to travel ---- */
    let drag = null; const pts = new Map(); let pinchD = 0;
    const fov = () => (camera.fov * Math.PI) / 180;
    const gap = () => { const [a, b] = [...pts.values()]; return Math.hypot(a.x - b.x, a.y - b.y) || 1; };
    const onDown = (e) => {
        if (!active || e.button > 0) return;
        pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pts.size === 2) { drag = null; pinchD = gap(); stopTour(true); return; }       // two fingers: pinch to zoom, not a tap or a drag
        drag = { id: e.pointerId, x: e.clientX, y: e.clientY, moved: 0, sx: e.clientX, sy: e.clientY };
        mount.setPointerCapture?.(e.pointerId);
        mount.style.cursor = 'grabbing';
    };
    const onMove = (e) => {
        if (pts.has(e.pointerId)) pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pinchD && pts.size === 2) { const d = gap(); setZoom(tz * (d / pinchD), true); pinchD = d; return; }
        if (drag && e.pointerId === drag.id) {
            const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
            drag.x = e.clientX; drag.y = e.clientY; drag.moved += Math.abs(dx) + Math.abs(dy);
            if (drag.moved > 6) { stopTour(); }
            const w = mount.clientWidth || 1, h = mount.clientHeight || 1;
            off.ty = clamp(off.ty + dx * (fov() * (w / h)) / w, -1.0, 1.0);
            off.tp = clamp(off.tp + dy * fov() / h, -0.4, 0.4);
        } else if (active && e.pointerType === 'mouse') {
            const h = pick(e.clientX, e.clientY);
            mount.style.cursor = h ? 'pointer' : 'grab';
            emit('hover', h ? { label: h.label, x: e.clientX, y: e.clientY } : null);
        }
    };
    const onUp = (e) => {
        pts.delete(e.pointerId); if (pts.size < 2) pinchD = 0;
        if (!drag || e.pointerId !== drag.id) return;
        const wasTap = drag.moved <= 6;
        drag = null; mount.style.cursor = 'grab';
        mount.releasePointerCapture?.(e.pointerId);
        if (wasTap && active) {
            const h = pick(e.clientX, e.clientY);
            if (h?.type === 'display') { stopTour(); emit('hover', null); emit('select', h.object); }
            else if (h?.type === 'ring') { stopTour(); goTo(h.object.userData.wp); }
        }
    };
    const onLeave = () => emit('hover', null);
    const onWheel = (e) => { if (!active) return; e.preventDefault(); stopTour(true); setZoom(tz * Math.exp(-e.deltaY * 0.0012)); };
    mount.addEventListener('wheel', onWheel, { passive: false });
    mount.addEventListener('pointerdown', onDown); mount.addEventListener('pointermove', onMove);
    mount.addEventListener('pointerup', onUp); mount.addEventListener('pointercancel', onUp); mount.addEventListener('pointerleave', onLeave);
    mount.style.cursor = 'default';

    /* ---- per frame ---- */
    const dir = new THREE.Vector3(), right = new THREE.Vector3();
    function lookTarget(out, dt) {
        const k = Math.min(1, dt * 7);
        off.yaw += (off.ty - off.yaw) * k; off.pitch += (off.tp - off.pitch) * k;
        dir.copy(rig.look).sub(rig.pos).normalize();
        dir.applyAxisAngle(UP, off.yaw);
        right.crossVectors(dir, UP).normalize();
        dir.applyAxisAngle(right, off.pitch);

        return out.copy(rig.pos).addScaledVector(dir, 10);
    }
    function update(time) {
        const dt = Math.min(0.1, Math.max(0, time - lastT)); lastT = time;
        if (Math.abs(tz - zoom) > 0.001) zoom += (tz - zoom) * Math.min(1, dt * 9); else zoom = tz;
        applyFov();
        if (!active) return;
        const pulse = 1 + Math.sin(time * 2.2) * 0.08;
        for (const h of hotspots) if (h.visible) { h.scale.setScalar(h.userData.base * pulse); h.material.opacity = 0.75 + Math.sin(time * 2.2 + h.userData.wp) * 0.2; }
    }

    function activate() {
        active = true; mount.style.cursor = 'grab';
        hotspots.forEach((h) => (h.visible = h.userData.wp !== current));
        emit('arrive', waypoints[current]);
    }

    function dispose() {
        stopTour(true); if (tween) tween.kill();
        mount.removeEventListener('pointerdown', onDown); mount.removeEventListener('pointermove', onMove);
        mount.removeEventListener('pointerup', onUp); mount.removeEventListener('pointercancel', onUp); mount.removeEventListener('pointerleave', onLeave); mount.removeEventListener('wheel', onWheel);
        hotspots.forEach((h) => { scene.remove(h); h.material.dispose(); }); spriteMat.dispose(); tex.dispose();
    }

    return { waypoints, on, zoomBy, zoomReset: () => setZoom(1), get zoom() { return tz; }, goTo, next, prev, focusOn, release, startTour, stopTour, lookTarget, update, activate, dispose, get focused() { return focused; }, get busy() { return !!drag || pinchD > 0 || Math.abs(tz - zoom) > 0.002 || !!(tween && tween.isActive()); }, get current() { return current; }, get touring() { return tourOn; }, get active() { return active; } };
}
