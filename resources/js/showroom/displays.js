import * as THREE from 'three';
import gsap from 'gsap';
import { money } from './data.js';

/**
 * Product displays. Every card is a REAL product from the database, shown as a photographic display (the product's own
 * photo with its name, price and condition) on a shelf or on the feature plinth. These are photo cards, not 3D shoe models:
 * a genuine GLB model replaces a card only where one has been uploaded (Stage 7).
 */
const CARD = { shelf: { w: 0.5, h: 0.56 }, plinth: { w: 0.66, h: 0.74 } };
const SHELF_ORDER = [1, 2, 0];                       // eye-level shelf first
/** Ready-made layouts chosen per department in the admin: which shelf rows are used, and whether the first product takes the feature stand. */
const LAYOUTS = { standard: { rows: [1, 2, 0], feature: true }, gallery: { rows: [1], feature: true }, shelves: { rows: [1, 2, 0], feature: false } };

function wrapText(g, text, maxW, maxLines) {
    const words = String(text).split(/\s+/); const lines = []; let line = '';
    for (const w of words) {
        const t = line ? line + ' ' + w : w;
        if (g.measureText(t).width > maxW && line) { lines.push(line); line = w; if (lines.length === maxLines - 1) break; } else line = t;
    }
    if (line && lines.length < maxLines) lines.push(line);
    if (lines.length === maxLines && words.join(' ').length > lines.join(' ').length) lines[maxLines - 1] = lines[maxLines - 1].replace(/\s*\S{0,3}$/, '') + '…';

    return lines;
}

/** Draws a product card onto a canvas. `img` is optional (text-only card until the photo has loaded). */
function drawCard(canvas, product, img, kind) {
    const w = canvas.width, h = canvas.height, g = canvas.getContext('2d');
    const u = w / 384;                                   // scale: layout designed at 384 px wide
    g.fillStyle = '#f3eee1'; g.fillRect(0, 0, w, h);
    const photoH = h * 0.7, pad = 14 * u;
    g.fillStyle = '#e8e0d1'; g.fillRect(pad, pad, w - pad * 2, photoH - pad);
    if (img && img.width) {
        const r = Math.min((w - pad * 2) / img.width, (photoH - pad) / img.height);
        const iw = img.width * r, ih = img.height * r;
        g.drawImage(img, (w - iw) / 2, pad + (photoH - pad - ih) / 2, iw, ih);
    } else {
        g.fillStyle = 'rgba(23,23,23,.18)'; g.font = `500 ${22 * u}px Inter, Arial, sans-serif`; g.textAlign = 'center'; g.fillText('PHOTO LOADING', w / 2, pad + (photoH - pad) / 2); g.textAlign = 'left';
    }
    // text block
    let y = photoH + 22 * u;
    g.fillStyle = '#A98235'; g.font = `600 ${15 * u}px Inter, Arial, sans-serif`;
    g.fillText((product.brand || 'ZAARI').toUpperCase().split('').join(' '), pad, y);
    g.fillStyle = '#171717'; g.font = `500 ${(kind === 'plinth' ? 27 : 25) * u}px "Cormorant Garamond", Georgia, serif`;
    y += 26 * u;
    for (const line of wrapText(g, product.name, w - pad * 2, 2)) { g.fillText(line, pad, y); y += 26 * u; }
    // price + condition on the bottom line
    g.font = `600 ${20 * u}px Inter, Arial, sans-serif`; g.fillStyle = '#171717';
    const price = money(product.price); const by = h - 16 * u;
    g.textAlign = 'right'; g.fillText(price, w - pad, by);
    if (product.on_sale && product.original) { const pw = g.measureText(price).width; g.font = `400 ${15 * u}px Inter, Arial, sans-serif`; g.fillStyle = '#6B665C'; const o = money(product.original); g.fillText(o, w - pad - pw - 10 * u, by); const ow = g.measureText(o).width; g.fillRect(w - pad - pw - 10 * u - ow, by - 5 * u, ow, 1.5 * u); }
    g.textAlign = 'left';
    if (product.grade) { g.fillStyle = '#7A5A18'; g.fillRect(pad, by - 19 * u, 82 * u, 25 * u); g.fillStyle = '#fff'; g.font = `600 ${14 * u}px Inter, Arial, sans-serif`; g.fillText('GRADE ' + product.grade, pad + 8 * u, by - 1 * u); }
    else if (product.preowned) { g.fillStyle = '#7A5A18'; g.font = `600 ${14 * u}px Inter, Arial, sans-serif`; g.fillText('PRE-OWNED', pad, by - 1 * u); }
}

function soldTexture() {
    const c = document.createElement('canvas'); c.width = 256; c.height = 256; const g = c.getContext('2d');
    g.fillStyle = 'rgba(23,23,23,.55)'; g.fillRect(0, 0, 256, 256);
    g.save(); g.translate(128, 128); g.rotate(-0.3); g.fillStyle = '#f3eee1'; g.font = '600 64px Inter, Arial, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText('SOLD', 0, 0); g.restore();
    const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace;

    return t;
}

export function createDisplays({ scene, store, departments, q, quality, reducedMotion = false }) {
    const group = new THREE.Group(); scene.add(group);
    const geoShelf = new THREE.PlaneGeometry(CARD.shelf.w, CARD.shelf.h), geoPlinth = new THREE.PlaneGeometry(CARD.plinth.w, CARD.plinth.h);
    const frameShelf = new THREE.BoxGeometry(CARD.shelf.w + 0.035, CARD.shelf.h + 0.035, 0.018), framePlinth = new THREE.BoxGeometry(CARD.plinth.w + 0.05, CARD.plinth.h + 0.05, 0.022);
    const frameMat = new THREE.MeshStandardMaterial({ color: 0xb08d3c, roughness: 0.4, metalness: 0.85 });
    const soldTex = soldTexture();
    // soft halo behind each feature display (not on the lowest quality)
    const hc = document.createElement('canvas'); hc.width = hc.height = 128; { const g = hc.getContext('2d'); const r = g.createRadialGradient(64, 64, 8, 64, 64, 64); r.addColorStop(0, 'rgba(255,226,168,.55)'); r.addColorStop(1, 'rgba(255,226,168,0)'); g.fillStyle = r; g.fillRect(0, 0, 128, 128); }
    const haloTex = new THREE.CanvasTexture(hc); haloTex.colorSpace = THREE.SRGBColorSpace;
    const haloGeo = new THREE.PlaneGeometry(2.1, 2.3), haloMat = new THREE.MeshBasicMaterial({ map: haloTex, transparent: true, opacity: 0.4, blending: THREE.AdditiveBlending, depthWrite: false, toneMapped: false });
    const soldMat = new THREE.MeshBasicMaterial({ map: soldTex, transparent: true, toneMapped: false, depthWrite: false });
    const maxProducts = Math.max(1, quality.products || 13);
    const items = [];                                         // every display
    const byBay = store.bays.map(() => []);
    const live = { photosFor: new Set() };
    // texture sizes follow the quality tier: less memory and bandwidth on phones and in Performance mode
    const pxPerCard = q.detail === 'full' ? { shelf: 384, plinth: 512 } : q.detail === 'reduced' ? { shelf: 320, plinth: 384 } : { shelf: 256, plinth: 320 };
    let disposed = false;

    /* ---- build one display per product (text-only card first, photo later) ---- */
    store.bays.forEach((bay, bi) => {
        const products = (departments[bi]?.products || []).slice(0, maxProducts);
        const layout = LAYOUTS[departments[bi]?.layout] || LAYOUTS.standard;
        const shelfSlots = [];
        for (const s of layout.rows) for (let c = 0; c < 4; c++) shelfSlots.push(bay.slots[s * 4 + c]);
        products.forEach((p, pi) => {
            const kind = layout.feature && pi === 0 ? 'plinth' : 'shelf';
            const slot = kind === 'plinth' ? bay.slots[12] : shelfSlots[pi - (layout.feature ? 1 : 0)];
            if (!slot) return;
            const dim = CARD[kind], px = pxPerCard[kind];
            const canvas = document.createElement('canvas'); canvas.width = px; canvas.height = Math.round(px * dim.h / dim.w);
            drawCard(canvas, p, null, kind);
            const tex = new THREE.CanvasTexture(canvas); tex.colorSpace = THREE.SRGBColorSpace; tex.anisotropy = 4;
            const mat = new THREE.MeshBasicMaterial({ map: tex, toneMapped: false, color: 0xe9e6e0 });
            const card = new THREE.Mesh(kind === 'plinth' ? geoPlinth : geoShelf, mat);
            const frame = new THREE.Mesh(kind === 'plinth' ? framePlinth : frameShelf, frameMat); frame.position.z = -0.012; card.add(frame);
            const sold = new THREE.Mesh(kind === 'plinth' ? geoPlinth : geoShelf, soldMat); sold.position.z = 0.004; sold.visible = false; card.add(sold);
            const baseY = kind === 'plinth' ? 0.7 : slot.y + 0.025 + dim.h / 2;
            const x = kind === 'plinth' ? slot.x : slot.x + (bay.side < 0 ? -0.04 : 0.04);
            card.position.set(x, baseY, slot.z);
            card.rotation.y = bay.faceRot;
            if (kind === 'plinth' && q.detail !== 'minimal') { const halo = new THREE.Mesh(haloGeo, haloMat); halo.position.z = -0.06; card.add(halo); }
            card.userData = { product: p, bay: bi, kind, baseY, baseRot: bay.faceRot, phase: Math.random() * 6 };
            if (!reducedMotion) card.scale.setScalar(0.001);                       // hidden until the reveal
            group.add(card);
            const it = { mesh: card, product: p, bay: bi, kind, canvas, tex, mat, sold, photo: null, loading: false };
            items.push(it); byBay[bi].push(it);
        });
    });

    /* ---- photos: loaded only for the current department and its neighbours, released when far away ---- */
    const queue = []; let running = 0; const MAX = 2;
    const pump = () => {
        while (running < MAX && queue.length) {
            const it = queue.shift(); if (disposed || !live.photosFor.has(it.bay) || it.photo || !it.product.images?.length) { it.loading = false; continue; }
            running++;
            const img = new Image(); img.crossOrigin = 'anonymous'; img.decoding = 'async';
            img.onload = () => { running--; it.loading = false; if (!disposed && live.photosFor.has(it.bay)) { it.photo = true; drawCard(it.canvas, it.product, img, it.kind); it.tex.needsUpdate = true; } pump(); };
            img.onerror = () => { running--; it.loading = false; pump(); };
            img.src = it.product.images[0].url;
        }
    };
    function ensurePhotos(centerBay) {
        const n = store.bays.length; const want = new Set();
        if (n) for (const d of [-1, 0, 1]) want.add(((centerBay + d) % n + n) % n);
        for (const b of live.photosFor) if (!want.has(b)) {                   // release what is no longer near
            for (const it of byBay[b] || []) if (it.photo) { drawCard(it.canvas, it.product, null, it.kind); it.tex.needsUpdate = true; it.photo = null; }
        }
        live.photosFor = want;
        for (const b of want) for (const it of byBay[b] || []) if (!it.photo && !it.loading) { it.loading = true; queue.push(it); }
        pump();
    }

    /* ---- live availability ---- */
    function applyAvailability(list) {
        for (const a of list) for (const it of items) if (it.product.id === a.id) {
            const soldNow = !a.available;
            it.product.sold = soldNow; it.sold.visible = soldNow; it.mat.color.setHex(soldNow ? 0x8d8a85 : 0xe9e6e0);
            if (a.sizes) it.product.sizes = a.sizes;
            if (typeof a.units === 'number') it.product.units = a.units;
            if (a.price) it.product.price = a.price;
            if ('original' in a) it.product.original = a.original;
            it.product.in_stock = !soldNow;
        }
    }

    /* ---- per frame: the feature display sways gently; everything else is still ---- */
    const update = (time, calm) => {
        if (calm) return;
        for (const it of items) if (it.kind === 'plinth' && it.mesh.visible) { it.mesh.rotation.y = it.mesh.userData.baseRot + Math.sin(time * 0.5 + it.mesh.userData.phase) * 0.32; it.mesh.position.y = it.mesh.userData.baseY + Math.sin(time * 0.9 + it.mesh.userData.phase) * 0.02; }
    };

    /** The displays appear one after another as the hall opens up (instantly with reduced motion). */
    function reveal({ instant = false } = {}) {
        if (instant || reducedMotion) { items.forEach((i) => i.mesh.scale.setScalar(1)); return; }
        const order = items.slice().sort((a, b) => (a.bay - b.bay) || (a.kind === 'plinth' ? -1 : 1));
        order.forEach((it, k) => gsap.to(it.mesh.scale, { x: 1, y: 1, z: 1, duration: 0.7, delay: Math.min(1.8, k * 0.03), ease: 'back.out(1.5)' }));
    }
    /** A small lift when a display is chosen. */
    function pulse(mesh) {
        if (reducedMotion) return;
        gsap.fromTo(mesh.scale, { x: 1, y: 1 }, { x: 1.06, y: 1.06, duration: 0.22, yoyo: true, repeat: 1, ease: 'power2.out' });
    }

    const pickables = () => items.map((i) => i.mesh);
    const find = (mesh) => items.find((i) => i.mesh === mesh);
    /** Where the camera should stand to look at a display. */
    function focusPose(mesh) {
        const it = find(mesh); const bay = store.bays[it.bay];
        const c = new THREE.Vector3(); mesh.getWorldPosition(c);
        const n = new THREE.Vector3(-bay.side, 0, 0);          // facing into the hall
        const aspect = Math.max(0.4, innerWidth / Math.max(1, innerHeight));
        const dist = (it.kind === 'plinth' ? 2.6 : 3.0) * (aspect < 1 ? 1 + (1 - aspect) * 0.6 : 1);   // stand back: the shoe stays in front of its shelf, not blocking it
        const pos = c.clone().addScaledVector(n, dist); pos.y = Math.max(1.35, Math.min(1.8, c.y + 0.05));
        const look = c.clone(); look.y = c.y - (it.kind === 'plinth' ? 0.05 : 0.02);

        return { pos, look };
    }

    function dispose() {
        disposed = true; queue.length = 0;
        scene.remove(group);
        for (const it of items) { it.tex.dispose(); it.mat.dispose(); }
        haloGeo.dispose(); haloMat.dispose(); haloTex.dispose();
        geoShelf.dispose(); geoPlinth.dispose(); frameShelf.dispose(); framePlinth.dispose(); frameMat.dispose(); soldTex.dispose(); soldMat.dispose();
    }

    return { items, byBay, ensurePhotos, applyAvailability, update, reveal, pulse, pickables, find, focusPose, dispose, idsForBay: (b) => (byBay[b] || []).map((i) => i.product.id) };
}
