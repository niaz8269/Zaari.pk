/**
 * The HTML side of the showroom: controls, department menu with a floor plan, section card, navigation guide,
 * keyboard shortcuts and screen-reader announcements. Everything here is real HTML, never drawn inside the canvas.
 */
export function bindUi({ root, nav, departments, reducedMotion, coarse, ext = {} }) {
    const $ = (s) => root.querySelector(s);
    const bar = $('#sr-nav'), menu = $('#sr-menu'), list = $('#sr-menu-list'), map = $('#sr-map'), card = $('#sr-card'), live = $('#sr-live'), tip = $('#sr-tip');
    const guide = $('#sr-guide'), guideText = $('#sr-guide-text'), guideClose = $('#sr-guide-close');
    const tourBtn = bar.querySelector('[data-nav="tour"]'), menuBtn = bar.querySelector('[data-nav="menu"]'), stage = $('#sr-stage');
    const cleanups = [];
    const listen = (el, ev, fn, opts) => { el.addEventListener(ev, fn, opts); cleanups.push(() => el.removeEventListener(ev, fn, opts)); };
    const total = nav.waypoints.length - 1;
    let isEntered = false;

    /* ---------- menu list + floor plan ---------- */
    const items = nav.waypoints.map((wp) => {
        const li = document.createElement('li');
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'flex w-full items-center gap-3 border-b border-ivory/10 px-4 py-3 text-left text-sm text-ivory/85 transition hover:bg-ivory/10 focus-visible:bg-ivory/10';
        b.innerHTML = `<span class="w-6 text-[11px] tabular-nums text-gold">${wp.index === 0 ? '·' : String(wp.index).padStart(2, '0')}</span><span class="font-display text-lg">${wp.title}</span>`;
        b.addEventListener('click', () => { nav.stopTour(); nav.goTo(wp.index); closeMenu(); });
        li.appendChild(b); list.appendChild(li);

        return b;
    });

    const NS = 'http://www.w3.org/2000/svg';
    const el = (n, a) => { const e = document.createElementNS(NS, n); for (const k in a) e.setAttribute(k, a[k]); return e; };
    map.setAttribute('viewBox', '0 0 260 180');
    map.appendChild(el('rect', { x: 10, y: 10, width: 240, height: 160, fill: 'none', stroke: 'rgba(243,238,225,.35)', 'stroke-width': 1.5 }));
    map.appendChild(el('rect', { x: 100, y: 166, width: 60, height: 8, fill: '#C9A24A' }));            // the entrance
    map.appendChild(el("rect", { x: 85, y: 102, width: 90, height: 14, fill: 'rgba(243,238,225,.15)' })); // central bench
    const px = (x) => 10 + (x + 12) * 10, py = (z) => 10 + (z + 8) * 10;
    const dots = nav.waypoints.map((wp) => {
        const g = el('g', { tabindex: '-1', style: 'cursor:pointer' });
        const pos = wp.bay ? { x: wp.bay.plinthX, z: wp.bay.z } : { x: 0, z: 4.2 };
        const c = el('circle', { cx: px(pos.x), cy: py(pos.z), r: wp.bay ? 6.5 : 7, fill: 'rgba(201,162,74,.28)', stroke: '#C9A24A', 'stroke-width': 1.2 });
        const t = el('text', { x: px(pos.x), y: py(pos.z) + 3.4, 'text-anchor': 'middle', 'font-size': 9, fill: '#f3eee1', 'font-family': 'Inter, sans-serif' }); t.textContent = wp.index === 0 ? '·' : String(wp.index);
        g.append(c, t); g.addEventListener('click', () => { nav.stopTour(); nav.goTo(wp.index); closeMenu(); }); map.appendChild(g);

        return c;
    });
    const you = el('circle', { r: 3.2, fill: '#fff', stroke: '#C9A24A', 'stroke-width': 1.5, cx: px(0), cy: py(4.2) }); map.appendChild(you);

    /* ---------- section card + announcements ---------- */
    const set = (id, text) => { const e = $(id); if (e) e.textContent = text; };
    function showCard(wp) {
        set('#sr-card-count', wp.index === 0 ? 'Welcome' : `Department ${String(wp.index).padStart(2, '0')} of ${String(total).padStart(2, '0')}`);
        set('#sr-card-title', wp.index === 0 ? 'The hall' : wp.title);
        set('#sr-card-tag', wp.index === 0 ? 'Choose a department, or take the tour.' : wp.tagline);
        const a = $('#sr-card-link');
        if (wp.link) { a.href = wp.link; a.classList.remove('hidden'); a.querySelector('span').textContent = `Browse ${wp.title}`; } else a.classList.add('hidden');
        card.classList.remove('sr-card-in'); void card.offsetWidth; card.classList.add('sr-card-in');          // restart the entrance animation
        card.style.opacity = '1';
    }
    const offDepart = nav.on('depart', () => { card.style.opacity = '0'; closeMenu(); });
    const offArrive = nav.on('arrive', (wp) => {
        if (!isEntered) return;
        showCard(wp);
        live.textContent = wp.index === 0 ? 'In the main hall' : `Now viewing ${wp.title}, department ${wp.index} of ${total}`;
        items.forEach((b, i) => { b.setAttribute('aria-current', i === wp.index ? 'true' : 'false'); b.classList.toggle('bg-ivory/10', i === wp.index); });
        dots.forEach((c, i) => c.setAttribute('fill', i === wp.index ? '#C9A24A' : 'rgba(201,162,74,.28)'));
        const d = wp.bay ? { x: wp.bay.wallX - wp.bay.side * 7.2, z: wp.bay.z } : { x: 0, z: 4.2 };
        you.setAttribute('cx', px(d.x)); you.setAttribute('cy', py(d.z));
    });
    const offHover = nav.on('hover', (h) => {
        if (!h) { tip.classList.add('hidden'); return; }
        tip.textContent = h.label; tip.style.left = `${h.x + 14}px`; tip.style.top = `${h.y + 14}px`; tip.classList.remove('hidden');
    });

    /* ---------- tour button ---------- */
    if (reducedMotion) tourBtn.classList.add('hidden');
    const offTour = nav.on('tour', (on) => {
        tourBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        tourBtn.querySelector('[data-label]').textContent = on ? 'Pause tour' : 'Tour';
        live.textContent = on ? 'Guided tour started. Press any control to take over.' : 'Guided tour stopped.';
    });
    listen(tourBtn, 'click', () => (nav.touring ? nav.stopTour() : nav.startTour()));
    listen(bar.querySelector('[data-nav="prev"]'), 'click', () => nav.prev());
    listen(bar.querySelector('[data-nav="next"]'), 'click', () => nav.next());

    /* ---------- menu ---------- */
    function openMenu() { menu.classList.remove('hidden'); menuBtn.setAttribute('aria-expanded', 'true'); items[nav.current]?.focus(); }
    function closeMenu() { if (menu.classList.contains('hidden')) return; menu.classList.add('hidden'); menuBtn.setAttribute('aria-expanded', 'false'); }
    listen(menuBtn, 'click', () => (menu.classList.contains('hidden') ? openMenu() : closeMenu()));
    listen($('#sr-menu-close'), 'click', () => { closeMenu(); menuBtn.focus(); });

    /* ---------- guide ---------- */
    guideText.innerHTML = coarse
        ? '<li><strong>Look around:</strong> drag with one finger.</li><li><strong>Zoom:</strong> pinch with two fingers, or use the + and − buttons.</li><li><strong>Move:</strong> tap a glowing ring, or use the arrows at the bottom.</li><li><strong>Departments:</strong> open the list for a floor plan.</li><li><strong>Tour:</strong> sit back and let the camera walk you through.</li><li><strong>Sound:</strong> optional, off until you tap the speaker.</li><li><strong>Leave any time:</strong> “Exit showroom” at the top.</li>'
        : '<li><strong>Look around:</strong> click and drag.</li><li><strong>Zoom:</strong> scroll wheel, or the + and − buttons.</li><li><strong>Move:</strong> click a glowing ring, or press <kbd>←</kbd> <kbd>→</kbd>. <kbd>Home</kbd> returns to the hall.</li><li><strong>Departments:</strong> press <kbd>M</kbd> for the list and floor plan.</li><li><strong>Tour:</strong> press <kbd>T</kbd> to start or pause.</li><li><strong>Sound:</strong> optional and off by default. Press <kbd>S</kbd> or use the speaker button.</li><li><strong>Leave any time:</strong> <kbd>Esc</kbd> or “Exit showroom”.</li>';
    function openGuide() { guide.classList.remove('hidden'); nav.stopTour(); guideClose.focus(); }
    function closeGuide() { if (guide.classList.contains('hidden')) return; guide.classList.add('hidden'); try { localStorage.setItem('zs_guide_seen', '1'); } catch (e) {} bar.querySelector('[data-nav="next"]').focus(); }
    listen(bar.querySelector('[data-nav="guide"]'), 'click', openGuide);
    listen(guideClose, 'click', closeGuide);

    /* ---------- keyboard ---------- */
    const visible = () => !stage.classList.contains('hidden');
    listen(document, 'keydown', (e) => {
        if (!visible() || e.ctrlKey || e.metaKey || e.altKey) return;
        const k = e.key;
        if (k === 'Escape') {
            if (!guide.classList.contains('hidden')) { closeGuide(); e.stopImmediatePropagation(); e.preventDefault(); }
            else if (!menu.classList.contains('hidden')) { closeMenu(); menuBtn.focus(); e.stopImmediatePropagation(); e.preventDefault(); }
            else if (ext.panel?.isOpen()) { ext.panel.close(); e.stopImmediatePropagation(); e.preventDefault(); }
            return;                                                           // otherwise the loader's Esc handler exits the showroom
        }
        if (!isEntered || !guide.classList.contains('hidden')) return;
        if (e.target.closest && e.target.closest('#sr-panel')) return;      // arrows inside the product panel flip photos, they do not travel
        if (ext.panel?.isOpen() && ['ArrowRight', 'ArrowLeft', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(k)) return;
        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '');
        if (typing) return;
        if (k === 'ArrowRight' || k === 'ArrowDown') { e.preventDefault(); nav.next(); }
        else if (k === 'ArrowLeft' || k === 'ArrowUp') { e.preventDefault(); nav.prev(); }
        else if (k === 'Home') { e.preventDefault(); nav.stopTour(); nav.goTo(0); }
        else if (k === 'End') { e.preventDefault(); nav.stopTour(); nav.goTo(total); }
        else if (k === 't' || k === 'T') { nav.touring ? nav.stopTour() : nav.startTour(); }
        else if (k === 'm' || k === 'M') { menu.classList.contains('hidden') ? openMenu() : closeMenu(); }
        else if (k === 'h' || k === 'H' || k === '?') { openGuide(); }
        else if ((k === 's' || k === 'S') && ext.toggleSound) { ext.toggleSound(); }
    }, true);

    const zoomBox = $('#sr-zoom');
    const zoomReset = zoomBox && zoomBox.querySelector('[data-zoom="reset"]');
    if (zoomBox) {
        listen(zoomBox.querySelector('[data-zoom="in"]'), 'click', () => nav.zoomBy(1.45));
        listen(zoomBox.querySelector('[data-zoom="out"]'), 'click', () => nav.zoomBy(1 / 1.45));
        listen(zoomReset, 'click', () => nav.zoomReset());
    }
    // A pinch fires many events per frame; the readout is written once per frame so the page is not re-laid-out dozens of times a second.
    let zReq = 0, zLast = 1;
    const offZoom = nav.on('zoom', (z) => {
        zLast = z; if (zReq) return;
        zReq = requestAnimationFrame(() => { zReq = 0; if (zoomReset) { zoomReset.classList.toggle('hidden', zLast <= 1.01); zoomReset.textContent = zLast.toFixed(1).replace('.0', '') + '×'; } });
    });

    function entered() {
        isEntered = true;
        if (zoomBox) { zoomBox.classList.remove('hidden'); zoomBox.classList.add('flex'); }
        bar.classList.remove('hidden'); bar.classList.add('flex'); card.classList.remove('hidden');
        showCard(nav.waypoints[nav.current]);
        let seen = false; try { seen = localStorage.getItem('zs_guide_seen') === '1'; } catch (e) {}
        if (!seen) setTimeout(openGuide, reducedMotion ? 0 : 600);
    }

    function dispose() {
        cleanups.forEach((f) => f()); offDepart(); offArrive(); offHover(); offTour(); offZoom(); cancelAnimationFrame(zReq);
        if (zoomBox) { zoomBox.classList.add('hidden'); zoomBox.classList.remove('flex'); }
        list.innerHTML = ''; map.innerHTML = '';
        bar.classList.add('hidden'); bar.classList.remove('flex'); card.classList.add('hidden'); menu.classList.add('hidden'); guide.classList.add('hidden'); tip.classList.add('hidden');
    }

    return { entered, dispose };
}
