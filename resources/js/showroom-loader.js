/**
 * Tiny loader for /virtual-store. Does nothing heavy: it checks the device, and only when the visitor presses
 * "Enter Showroom" does it fetch the 3D code (three + gsap) as a separate chunk.
 */
import { detectCapability } from './showroom/capability.js';
import { configure, track } from './showroom/analytics.js';

const root = document.getElementById('sr-root');
if (root) {
    const $ = (s) => root.querySelector(s);
    const stage = $('#sr-stage'), mount = $('#sr-canvas'), loader = $('#sr-loader'), bar = $('#sr-bar'), status = $('#sr-status'), err = $('#sr-error'), errText = $('#sr-error-text');
    const skipBtn = $('#sr-skip'), hud = $('#sr-hud'), tierEl = $('#sr-tier'), enterBtns = root.querySelectorAll('[data-sr-enter]'), unsupported = $('#sr-unsupported');
    const cap = detectCapability(root.dataset.quality);
    let ctl = null, opening = false;
    configure({ url: root.dataset.eventsUrl, tier: cap.tier });
    track('view');                                                              // the landing page was seen (before anything 3D is loaded)

    if (!cap.ok) {
        enterBtns.forEach((b) => { b.setAttribute('disabled', 'true'); b.classList.add('opacity-40', 'cursor-not-allowed'); });
        if (unsupported) { unsupported.textContent = cap.reason + ' You can keep shopping normally.'; unsupported.classList.remove('hidden'); }
    }

    const setProgress = (p, text) => { bar.style.transform = `scaleX(${p})`; if (text) status.textContent = text; };
    const showError = (msg) => { loader.classList.add('hidden'); err.classList.remove('hidden'); errText.textContent = msg; };

    const close = () => {
        if (ctl) { track('exit'); ctl.dispose(); ctl = null; }
        stage.classList.add('hidden'); stage.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('overflow-hidden');
        hud.classList.add('hidden'); hud.classList.remove('flex'); skipBtn.classList.add('hidden'); err.classList.add('hidden');
        opening = false;
        document.getElementById('sr-enter-main')?.focus();
    };

    async function open() {
        if (opening || !cap.ok) return;
        opening = true; track('enter');
        stage.style.opacity = '0'; stage.classList.remove('hidden'); stage.removeAttribute('aria-hidden');
        requestAnimationFrame(() => { stage.style.transition = 'opacity .5s ease'; stage.style.opacity = '1'; });
        document.body.classList.add('overflow-hidden');
        loader.classList.remove('hidden'); err.classList.add('hidden'); setProgress(0.04, 'Loading the 3D engine');
        try {
            const mod = await import('./showroom/index.js');
            ctl = await mod.startShowroom({
                root, mount, dataUrl: root.dataset.dataUrl, screenText: root.dataset.screenText, availUrl: root.dataset.availUrl, tier: cap.tier, coarse: !!cap.coarse, reducedMotion: matchMedia('(prefers-reduced-motion: reduce)').matches, wordmarkUrl: root.dataset.wordmark,
                onProgress: setProgress, onError: showError,
                onEntered: () => { skipBtn.classList.add('hidden'); hud.classList.remove('hidden'); hud.classList.add('flex'); },
            });
            if (['127.0.0.1', 'localhost'].includes(location.hostname)) window.__zaariShowroom = ctl;   // debugging handle, local development only
            tierEl && (tierEl.textContent = ctl.tier === 'high' ? 'High quality' : ctl.tier === 'balanced' ? 'Balanced' : 'Performance mode');
            // the loading screen fades away rather than cutting
            loader.style.transition = 'opacity .6s ease'; loader.style.opacity = '0';
            setTimeout(() => { loader.classList.add('hidden'); loader.style.opacity = ''; loader.style.transition = ''; }, 650);
            hud.classList.remove('hidden'); hud.classList.add('flex');
            if (!matchMedia('(prefers-reduced-motion: reduce)').matches) skipBtn.classList.remove('hidden');
            ctl.play();
            $('#sr-exit')?.focus();
        } catch (e) {
            console.error(e);
            showError(e && e.message && /restock|stock/i.test(e.message) ? e.message + ' Please browse the normal shop in the meantime.' : 'The showroom could not be loaded on this device. Please continue shopping normally.');
            opening = false;
        }
    }

    enterBtns.forEach((b) => b.addEventListener('click', open));
    skipBtn.addEventListener('click', () => ctl && ctl.skipIntro());
    root.querySelectorAll('[data-sr-exit]').forEach((b) => b.addEventListener('click', close));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !stage.classList.contains('hidden')) close(); });
}
