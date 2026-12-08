import * as THREE from 'three';

/** Small procedural textures drawn on canvases, so the building needs no image downloads. */
const tex = (canvas, opts = {}) => {
    const t = new THREE.CanvasTexture(canvas);
    t.colorSpace = THREE.SRGBColorSpace;
    t.anisotropy = opts.anisotropy ?? 4;
    if (opts.repeat) { t.wrapS = t.wrapT = THREE.RepeatWrapping; t.repeat.set(...opts.repeat); }
    return t;
};
const mk = (w, h) => { const c = document.createElement('canvas'); c.width = w; c.height = h; return [c, c.getContext('2d')]; };
const noise = (ctx, w, h, amount, seed = 1) => {
    const img = ctx.getImageData(0, 0, w, h); const d = img.data; let s = seed;
    for (let i = 0; i < d.length; i += 4) { s = (s * 16807) % 2147483647; const n = ((s / 2147483647) - 0.5) * amount; d[i] += n; d[i + 1] += n; d[i + 2] += n; }
    ctx.putImageData(img, 0, 0);
};

export function skyTexture() {
    const [c, g] = mk(8, 512);
    const grad = g.createLinearGradient(0, 0, 0, 512);
    grad.addColorStop(0, '#05070b'); grad.addColorStop(0.55, '#10151d'); grad.addColorStop(1, '#2a2620');
    g.fillStyle = grad; g.fillRect(0, 0, 8, 512);
    return tex(c);
}

/** Polished dark stone with a fine grid of brass-toned joints. */
export function floorTexture(size = 512) {
    const [c, g] = mk(size, size);
    g.fillStyle = '#1c1b19'; g.fillRect(0, 0, size, size);
    noise(g, size, size, 14, 7);
    g.strokeStyle = 'rgba(169,130,53,.28)'; g.lineWidth = 2;
    g.strokeRect(1, 1, size - 2, size - 2);
    return tex(c, { repeat: [10, 7] });
}

export function plasterTexture(size = 256, base = '#ece6d8') {
    const [c, g] = mk(size, size);
    g.fillStyle = base; g.fillRect(0, 0, size, size);
    noise(g, size, size, 10, 3);
    return tex(c, { repeat: [6, 2] });
}

export function streetTexture(size = 512) {
    const [c, g] = mk(size, size);
    g.fillStyle = '#16171a'; g.fillRect(0, 0, size, size);
    noise(g, size, size, 22, 11);
    g.strokeStyle = 'rgba(255,255,255,.05)'; g.lineWidth = 3;
    for (let i = 0; i < 4; i++) { g.beginPath(); g.moveTo(0, (i + .5) * size / 4); g.lineTo(size, (i + .5) * size / 4); g.stroke(); }
    return tex(c, { repeat: [6, 14] });
}

/** Vertical soft gradient used for light shafts and glow planes (alpha only). */
export function glowTexture(color = '#ffe2a8') {
    const [c, g] = mk(64, 256);
    const grad = g.createLinearGradient(0, 0, 0, 256);
    grad.addColorStop(0, 'rgba(255,255,255,0)'); grad.addColorStop(0.4, color); grad.addColorStop(1, 'rgba(255,255,255,0)');
    g.fillStyle = grad; g.fillRect(0, 0, 64, 256);
    const h = g.createLinearGradient(0, 0, 64, 0);
    h.addColorStop(0, 'rgba(0,0,0,1)'); h.addColorStop(0.5, 'rgba(0,0,0,0)'); h.addColorStop(1, 'rgba(0,0,0,1)');
    g.globalCompositeOperation = 'destination-out'; g.fillStyle = h; g.fillRect(0, 0, 64, 256);
    return tex(c);
}

/** Signage plate: department name + small number, brass rule. */
export function signTexture(title, tagline, accent = '#C9A24A', n = null) {
    const [c, g] = mk(1024, 256);
    g.fillStyle = '#15130f'; g.fillRect(0, 0, 1024, 256);
    g.fillStyle = accent; g.fillRect(40, 44, 6, 168);
    g.fillStyle = '#f3eee1'; g.font = '500 92px "Cormorant Garamond", Georgia, serif'; g.textBaseline = 'alphabetic';
    let size = 92; while (g.measureText(title).width > 760 && size > 40) { size -= 4; g.font = `500 ${size}px "Cormorant Garamond", Georgia, serif`; }
    g.fillText(title, 76, 140);
    g.fillStyle = accent; g.font = '500 28px Inter, Arial, sans-serif';
    g.fillText(tagline.toUpperCase().split('').join(' '), 78, 196);
    if (n !== null) { g.fillStyle = 'rgba(243,238,225,.35)'; g.font = '300 120px "Cormorant Garamond", Georgia, serif'; g.textAlign = 'right'; g.fillText(String(n).padStart(2, '0'), 986, 190); }
    return tex(c);
}

/** Directional board hanging from the ceiling. */
export function directionTexture(lines, arrow = '←') {
    const [c, g] = mk(1024, 320);
    g.fillStyle = '#15130f'; g.fillRect(0, 0, 1024, 320);
    g.strokeStyle = '#C9A24A'; g.lineWidth = 3; g.strokeRect(14, 14, 996, 292);
    g.fillStyle = '#C9A24A'; g.font = '300 150px Georgia, serif'; g.textBaseline = 'middle';
    arrow === '←' ? (g.textAlign = 'left', g.fillText(arrow, 50, 164)) : (g.textAlign = 'right', g.fillText(arrow, 974, 164));
    g.fillStyle = '#f3eee1'; g.font = '500 44px Inter, Arial, sans-serif'; g.textAlign = arrow === '←' ? 'left' : 'right';
    lines.forEach((l, i) => g.fillText(l.toUpperCase(), arrow === '←' ? 230 : 794, 96 + i * 62));
    return tex(c);
}

/** The big digital wall: wordmark with a slow light sweep. Call update(time) at ~12 fps. */
export function createScreen(wordmarkImg, caption = 'THE VIRTUAL STORE') {
    const [c, g] = mk(1536, 480);
    const t = tex(c);
    const draw = (time = 0) => {
        g.fillStyle = '#0b0a09'; g.fillRect(0, 0, 1536, 480);
        const sweep = ((time * 0.12) % 1.6) - 0.3;
        const grad = g.createLinearGradient(sweep * 1536 - 400, 0, sweep * 1536 + 400, 0);
        grad.addColorStop(0, 'rgba(201,162,74,0)'); grad.addColorStop(0.5, 'rgba(201,162,74,.18)'); grad.addColorStop(1, 'rgba(201,162,74,0)');
        g.fillStyle = grad; g.fillRect(0, 0, 1536, 480);
        if (wordmarkImg && wordmarkImg.width) { const w = 760; const h = w * wordmarkImg.height / wordmarkImg.width; g.drawImage(wordmarkImg, (1536 - w) / 2, 150, w, h); }
        else { g.fillStyle = '#C9A24A'; g.font = '300 150px Georgia, serif'; g.textAlign = 'center'; g.fillText('ZAARI', 768, 270); }
        g.fillStyle = 'rgba(243,238,225,.7)'; g.font = '500 30px Inter, Arial, sans-serif'; g.textAlign = 'center';
        g.fillText(String(caption || '').toUpperCase().split('').join(' '), 768, 400);
        t.needsUpdate = true;
    };
    draw(0);

    return { texture: t, update: draw };
}
