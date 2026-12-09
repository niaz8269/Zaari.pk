/**
 * Optional showroom sound, synthesised in the browser (no audio files to download or license).
 *  - OFF by default. Nothing is created or played until the visitor presses the sound button (a user gesture), so the
 *    browser's autoplay rules are respected and the silent experience is complete.
 *  - One master volume, a mute (the toggle), remembered per browser. A remembered "on" only re-arms: sound starts at
 *    the first tap or key press inside the showroom, never by itself.
 *  - Sounds are soft and short; the ambient bed is a very quiet pad plus room tone, unless the store has uploaded its own
 *    music track (Admin > Virtual store), which then loops instead, under the same mute and volume.
 */
const K = { on: 'zs_audio', vol: 'zs_volume' };
const read = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } };
const write = (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} };

export function createAudio({ onChange = () => {}, music = '' } = {}) {
    let ctx = null, master = null, bed = null, noiseSrc = null, on = false, armed = read(K.on, '0') === '1', vol = Math.max(0, Math.min(1, parseFloat(read(K.vol, '0.5')) || 0.5));
    const nodes = [];
    let track = null;                                                                  // the store's own music file, when one is uploaded

    const AC = window.AudioContext || window.webkitAudioContext;
    const supported = !!AC;

    function ensure() {
        if (ctx || !supported) return !!ctx;
        ctx = new AC();
        master = ctx.createGain(); master.gain.value = 0;
        const comp = ctx.createDynamicsCompressor(); comp.threshold.value = -24; comp.ratio.value = 4;       // keeps every sound gentle
        master.connect(comp); comp.connect(ctx.destination);
        return true;
    }

    function tone(freq, { type = 'sine', at = 0, dur = 0.6, gain = 0.06, attack = 0.01, to = null } = {}) {
        if (!ctx || !on) return;
        const t = ctx.currentTime + at, o = ctx.createOscillator(), g = ctx.createGain();
        o.type = type; o.frequency.setValueAtTime(freq, t); if (to) o.frequency.exponentialRampToValueAtTime(to, t + dur);
        g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(gain, t + attack); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        o.connect(g); g.connect(master); o.start(t); o.stop(t + dur + 0.05);
    }
    function swoosh({ dur = 0.45, from = 300, to = 1400, gain = 0.035 } = {}) {
        if (!ctx || !on) return;
        const t = ctx.currentTime, len = Math.floor(ctx.sampleRate * dur), buf = ctx.createBuffer(1, len, ctx.sampleRate), d = buf.getChannelData(0);
        for (let i = 0; i < len; i++) d[i] = (Math.random() * 2 - 1) * Math.sin(Math.PI * i / len);
        const src = ctx.createBufferSource(); src.buffer = buf;
        const f = ctx.createBiquadFilter(); f.type = 'bandpass'; f.Q.value = 0.9; f.frequency.setValueAtTime(from, t); f.frequency.exponentialRampToValueAtTime(to, t + dur);
        const g = ctx.createGain(); g.gain.value = gain; src.connect(f); f.connect(g); g.connect(master); src.start(t);
    }

    const SOUNDS = {
        chime: () => { tone(784, { dur: 1.6, gain: 0.05, attack: 0.02 }); tone(1175, { at: 0.12, dur: 1.8, gain: 0.04, attack: 0.02 }); tone(1568, { at: 0.26, dur: 2.0, gain: 0.025, attack: 0.03 }); },
        arrive: () => swoosh({ dur: 0.5, from: 260, to: 1100, gain: 0.03 }),
        open: () => { tone(520, { dur: 0.22, gain: 0.04, to: 700 }); },
        add: () => { tone(660, { dur: 0.22, gain: 0.05 }); tone(990, { at: 0.11, dur: 0.4, gain: 0.05 }); },
        tick: () => tone(1500, { dur: 0.05, gain: 0.03, type: 'triangle' }),
    };

    /** The uploaded track loops through the same master gain, mute and compressor. Returns false if it cannot play (then the synthesised bed is used). */
    function startMusic() {
        if (!music || !ctx) return false;
        if (!track) {
            try {
                const el = new Audio(); el.src = music; el.loop = true; el.preload = 'auto'; el.crossOrigin = 'anonymous';
                el.addEventListener('error', () => { track = null; if (on && !bed) startBed(true); }, { once: true });
                const g = ctx.createGain(); g.gain.value = 0.8; ctx.createMediaElementSource(el).connect(g); g.connect(master);
                track = el;
            } catch (e) { track = null; return false; }
        }
        const p = track.play(); if (p && p.catch) p.catch(() => { track = null; if (on && !bed) startBed(true); });

        return true;
    }

    function startBed(force = false) {
        if (!force && startMusic()) return;
        if (bed || !ctx) return;
        bed = ctx.createGain(); bed.gain.value = 0; bed.connect(master);
        const lp = ctx.createBiquadFilter(); lp.type = 'lowpass'; lp.frequency.value = 520; lp.connect(bed);
        for (const [f, g] of [[110, 0.5], [164.81, 0.35], [220.5, 0.22], [277.2, 0.12]]) {            // a soft open chord
            const o = ctx.createOscillator(), og = ctx.createGain(); o.type = 'sine'; o.frequency.value = f; og.gain.value = g * 0.05;
            const lfo = ctx.createOscillator(), lg = ctx.createGain(); lfo.frequency.value = 0.05 + Math.random() * 0.05; lg.gain.value = og.gain.value * 0.5; lfo.connect(lg); lg.connect(og.gain);
            o.connect(og); og.connect(lp); o.start(); lfo.start(); nodes.push(o, lfo);
        }
        const len = ctx.sampleRate * 3, buf = ctx.createBuffer(1, len, ctx.sampleRate), d = buf.getChannelData(0); let last = 0;
        for (let i = 0; i < len; i++) { last = (last + (Math.random() * 2 - 1) * 0.04) / 1.04; d[i] = last * 6; }       // brown-ish room tone
        noiseSrc = ctx.createBufferSource(); noiseSrc.buffer = buf; noiseSrc.loop = true;
        const nf = ctx.createBiquadFilter(); nf.type = 'lowpass'; nf.frequency.value = 380; const ng = ctx.createGain(); ng.gain.value = 0.018;
        noiseSrc.connect(nf); nf.connect(ng); ng.connect(bed); noiseSrc.start();
        bed.gain.linearRampToValueAtTime(1, ctx.currentTime + 4);                                        // fades in slowly
    }

    function level() { return on ? vol * 0.9 : 0; }
    function apply() { if (master) master.gain.cancelScheduledValues(ctx.currentTime), master.gain.linearRampToValueAtTime(level(), ctx.currentTime + 0.4); }

    async function enable() {
        if (!supported) return false;
        if (!ensure()) return false;
        try { await ctx.resume(); } catch (e) { return false; }
        on = true; armed = true; write(K.on, '1'); if (track) { track.play().catch(() => {}); } else { startBed(); } apply(); onChange({ on, vol });

        return true;
    }
    function disable() {
        if (track) track.pause();
        on = false; armed = false; write(K.on, '0'); if (ctx) { apply(); setTimeout(() => { if (!on && ctx && ctx.state === 'running') ctx.suspend(); }, 500); } onChange({ on, vol });
    }
    function setVolume(v) { vol = Math.max(0, Math.min(1, v)); write(K.vol, String(vol)); if (ctx && on) apply(); onChange({ on, vol }); }
    function play(name) { if (on && SOUNDS[name]) SOUNDS[name](); }

    /** A remembered "on" starts at the first real tap or key press, never on its own. */
    function armOnGesture(el) {
        if (!armed || on || !supported) return () => {};
        const go = () => { cleanup(); enable(); };
        const cleanup = () => { el.removeEventListener('pointerdown', go); el.removeEventListener('keydown', go); };
        el.addEventListener('pointerdown', go, { once: true }); el.addEventListener('keydown', go, { once: true });

        return cleanup;
    }

    function dispose() {
        on = false;
        if (track) { try { track.pause(); track.removeAttribute('src'); track.load(); } catch (e) {} track = null; }
        for (const n of nodes) { try { n.stop(); } catch (e) {} }
        try { noiseSrc && noiseSrc.stop(); } catch (e) {}
        if (ctx) { ctx.close().catch(() => {}); ctx = null; }
    }

    return { supported, get on() { return on; }, get armed() { return armed; }, get volume() { return vol; }, enable, disable, setVolume, play, armOnGesture, dispose, get started() { return !!ctx; } };
}
