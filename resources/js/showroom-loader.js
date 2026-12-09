/**
 * Tiny loader for /virtual-store. Does nothing heavy: it checks the device, and only when the visitor presses
 * "Enter Showroom" does it fetch the 3D code (three + gsap) as a separate chunk. It also runs the quality menu:
 * switching quality rebuilds the scene in place and puts the visitor back where they were.
 */
import { detectCapability } from './showroom/capability.js';
import { configure, track } from './showroom/analytics.js';
import { stepDown } from './showroom/perf.js';

const root = document.getElementById('sr-root');
if (root) {
    const $ = (s) => root.querySelector(s);
    const stage = $('#sr-stage'), mount = $('#sr-canvas'), loader = $('#sr-loader'), bar = $('#sr-bar'), status = $('#sr-status'), err = $('#sr-error'), errText = $('#sr-error-text');
    const skipBtn = $('#sr-skip'), hud = $('#sr-hud'), tierEl = $('#sr-tier'), enterBtns = root.querySelectorAll('[data-sr-enter]'), unsupported = $('#sr-unsupported');
    const qBtn = $('#sr-quality'), qMenu = $('#sr-qmenu'), toast = $('#sr-toast'), retry = $('#sr-retry'), slowNote = $('#sr-slow'), live = $('#sr-live');
    const cap = detectCapability(root.dataset.quality);
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const NAMES = { high: 'High quality', balanced: 'Balanced', performance: 'Performance mode' };
    let ctl = null, opening = false, switching = false, toastTimer = null;
    configure({ url: root.dataset.eventsUrl, tier: cap.tier });
    track('view');                                                              // the landing page was seen (before anything 3D is loaded)

    if (!cap.ok) {
        enterBtns.forEach((b) => { b.setAttribute('disabled', 'true'); b.classList.add('opacity-40', 'cursor-not-allowed'); });
        if (unsupported) { unsupported.textContent = cap.reason + ' You can keep shopping normally.'; unsupported.classList.remove('hidden'); }
    } else if ((cap.saveData || cap.slow) && slowNote) {
        slowNote.textContent = cap.saveData ? 'Data Saver is on, so the showroom starts in Performance mode. The normal shop is lighter still.' : 'Your connection looks slow. The showroom will load, but the normal shop is faster.';
        slowNote.classList.remove('hidden');
    }

    const setProgress = (p, text) => { bar.style.transform = `scaleX(${p})`; if (text) status.textContent = text; };
    const showError = (msg) => { loader.classList.add('hidden'); err.classList.remove('hidden'); errText.textContent = msg; retry && retry.classList.toggle('hidden', !ctl && !opening); };
    function say(msg) {
        if (live) live.textContent = msg;
        if (!toast) return;
        toast.textContent = msg; toast.classList.remove('hidden'); clearTimeout(toastTimer); toastTimer = setTimeout(() => toast.classList.add('hidden'), 6000);
    }

    /* ---------- quality menu ---------- */
    function syncMenu(tier) {
        if (tierEl) tierEl.textContent = NAMES[tier];
        if (qBtn) qBtn.setAttribute('aria-label', `Quality: ${NAMES[tier]}. Change quality`);
        qMenu && qMenu.querySelectorAll('[data-tier]').forEach((b) => { const on = b.dataset.tier === tier; b.setAttribute('aria-checked', on ? 'true' : 'false'); b.classList.toggle('bg-ivory/10', on); });
    }
    const menuOpen = () => qMenu && !qMenu.classList.contains('hidden');
    function toggleMenu(open) {
        if (!qMenu) return;
        const want = open ?? !menuOpen(); qMenu.classList.toggle('hidden', !want); qBtn.setAttribute('aria-expanded', want ? 'true' : 'false');
        if (want) (qMenu.querySelector('[aria-checked="true"]') || qMenu.querySelector('[data-tier]')).focus();
    }
    if (qBtn) {
        qBtn.addEventListener('click', () => toggleMenu());
        qMenu.querySelectorAll('[data-tier]').forEach((b) => b.addEventListener('click', () => { toggleMenu(false); switchTier(b.dataset.tier); }));
        document.addEventListener('click', (e) => { if (menuOpen() && !qMenu.contains(e.target) && !qBtn.contains(e.target)) toggleMenu(false); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && menuOpen()) { toggleMenu(false); qBtn.focus(); e.stopImmediatePropagation(); e.preventDefault(); } }, true);
    }

    /* ---------- starting and rebuilding the scene ---------- */
    async function launch({ instant = false, startAt = 0 } = {}) {
        const mod = await import('./showroom/index.js');
        ctl = await mod.startShowroom({
            root, mount, dataUrl: root.dataset.dataUrl, screenText: root.dataset.screenText, lighting: root.dataset.lighting || 'warm', availUrl: root.dataset.availUrl, tier: cap.tier, coarse: !!cap.coarse, reducedMotion: reduced, wordmarkUrl: root.dataset.wordmark,
            instant, startAt, onProgress: setProgress, onError: showError,
            onLost: () => { if (ctl) recover(); else showError('The 3D view was interrupted by the device. Please reopen it or continue shopping normally.'); },
            onEntered: () => { skipBtn.classList.add('hidden'); hud.classList.remove('hidden'); hud.classList.add('flex'); },
            onSlow: (tier) => {                                                   // the device cannot keep up: step down once, unless the visitor chose this quality themselves
                let manual = null; try { manual = localStorage.getItem('zs_quality'); } catch (e) {}
                const next = stepDown(tier);
                if (next && !manual) switchTier(next, { auto: true });
            },
        });
        if (['127.0.0.1', 'localhost'].includes(location.hostname)) window.__zaariShowroom = ctl;   // debugging handle, local development only
        syncMenu(ctl.tier); configure({ tier: ctl.tier });
        // the loading screen fades away rather than cutting
        loader.style.transition = 'opacity .6s ease'; loader.style.opacity = '0';
        setTimeout(() => { loader.classList.add('hidden'); loader.style.opacity = ''; loader.style.transition = ''; }, 650);
        hud.classList.remove('hidden'); hud.classList.add('flex');
        if (!reduced && !instant) skipBtn.classList.remove('hidden');
        ctl.play();
    }

    /* A phone may take the 3D view away (the app was backgrounded, the screen locked, memory ran short).
       When the visitor is back, rebuild it where they were; if that happens twice in 90 seconds, go one step lighter. */
    let recovering = false, losses = [];
    async function recover() {
        if (recovering || switching) return;
        recovering = true;
        if (document.hidden) await new Promise((res) => { const f = () => { if (!document.hidden) { document.removeEventListener('visibilitychange', f); res(); } }; document.addEventListener('visibilitychange', f); });
        if (!ctl) { recovering = false; return; }
        const now = Date.now(); losses = losses.filter((t) => now - t < 90000); losses.push(now);
        const at = ctl.nav.current; ctl.dispose(); ctl = null;
        if (losses.length > 1) cap.tier = stepDown(cap.tier) || cap.tier;
        loader.classList.remove('hidden'); loader.style.opacity = '1'; setProgress(0.3, 'Reconnecting the 3D view');
        try { await launch({ instant: true, startAt: at }); say('The 3D view was refreshed after your device paused it.'); }
        catch (e) { console.error(e); showError('The 3D view could not be restored. Please continue shopping normally.'); }
        finally { recovering = false; }
    }

    async function switchTier(tier, { auto = false } = {}) {
        if (!ctl || switching || tier === cap.tier) return;
        switching = true;
        const at = ctl.nav.current;
        try { localStorage.setItem(auto ? 'zs_quality_auto' : 'zs_quality', tier); } catch (e) {}
        ctl.dispose(); ctl = null; cap.tier = tier;
        loader.classList.remove('hidden'); loader.style.opacity = '1'; setProgress(0.3, `Switching to ${NAMES[tier]}`);
        try {
            await launch({ instant: true, startAt: at });
            say(auto ? `Switched to ${NAMES[tier]} for smoother performance. You can change this in the quality menu.` : `Quality set to ${NAMES[tier]}.`);
        } catch (e) {
            console.error(e); showError('The showroom could not be rebuilt. Please continue shopping normally.');
        } finally { switching = false; }
    }

    const close = () => {
        toggleMenu(false);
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
            await launch();
            $('#sr-exit')?.focus();
        } catch (e) {
            console.error(e);
            showError(e && e.message && /restock|stock/i.test(e.message) ? e.message + ' Please browse the normal shop in the meantime.' : 'The showroom could not be loaded on this device. Please continue shopping normally.');
            opening = false;
        }
    }

    // "Try again" after an interruption: rebuild one step lighter
    retry && retry.addEventListener('click', async () => {
        err.classList.add('hidden'); loader.classList.remove('hidden'); loader.style.opacity = '1';
        const at = ctl ? ctl.nav.current : 0;
        if (ctl) { ctl.dispose(); ctl = null; }
        cap.tier = stepDown(cap.tier) || cap.tier; setProgress(0.3, 'Starting again');
        try { await launch({ instant: true, startAt: at }); } catch (e) { showError('The showroom could not be restarted. Please continue shopping normally.'); }
    });

    enterBtns.forEach((b) => b.addEventListener('click', open));
    // Links from the menu and home page arrive with ?enter=1 and go straight in (the loading screen shows progress).
    // On Data Saver or a slow connection we stay on this page instead, so nobody downloads the 3D code by accident.
    const direct = new URLSearchParams(location.search).get('enter') === '1';
    if (direct) { try { const p = new URLSearchParams(location.search); p.delete('enter'); history.replaceState(null, '', location.pathname + (p.toString() ? '?' + p : '')); } catch (e) {} }
    if (direct && cap.ok && root.dataset.hasStock === '1' && !cap.saveData && !cap.slow) open();
    skipBtn.addEventListener('click', () => ctl && ctl.skipIntro());
    root.querySelectorAll('[data-sr-exit]').forEach((b) => b.addEventListener('click', close));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !stage.classList.contains('hidden')) close(); });
}
