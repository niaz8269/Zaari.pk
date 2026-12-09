import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { discover } from './pages.js';

// Noise that is not a defect of the site: the analytics/pixel scripts are not configured locally, browser extension chatter, etc.
const IGNORE = [/favicon/i, /ERR_BLOCKED_BY_CLIENT/i, /googletagmanager/i, /connect\.facebook/i];

test.describe('every key page', () => {
    let pages = [];
    test.beforeAll(async ({ request }) => { pages = await discover(request); });

    test('loads cleanly, fits the screen, and is photographed', async ({ page }, info) => {
        test.setTimeout(600_000);
        const dir = `tests/e2e/screenshots/${info.project.name}`;
        fs.mkdirSync(dir, { recursive: true });
        const problems = [];
        let current = '';
        page.on('console', (m) => { if (m.type() === 'error' && !IGNORE.some((r) => r.test(m.text())) && !(current === '/no-such-page-qa' && /404/.test(m.text()))) problems.push(`[console] ${current}: ${m.text().slice(0, 160)}`); });
        page.on('pageerror', (e) => problems.push(`[js error] ${current}: ${String(e).slice(0, 160)}`));
        page.on('response', (r) => { const u = r.url(); if (u.startsWith(info.project.use.baseURL || 'http://127.0.0.1:8000') && r.status() >= 400 && !/no-such-page-qa|favicon/.test(u) && !(current === '/no-such-page-qa')) problems.push(`[http ${r.status()}] ${current}: ${u.slice(0, 120)}`); });

        for (const p of pages) {
            current = p.path;
            const res = await page.goto(p.path, { waitUntil: 'load' });
            const want = p.status || 200;
            if (!(p.allowRedirect && res.status() === 200)) expect(res.status(), `${p.path} status`).toBe(want);
            await page.waitForTimeout(600);
            // scroll once so lazy images load, then check
            await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 700) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } window.scrollTo(0, 0); });
            await page.waitForTimeout(400);

            const facts = await page.evaluate(() => {
                const de = document.documentElement;
                const broken = [...document.images].filter((i) => i.complete && i.naturalWidth === 0 && i.currentSrc && !i.currentSrc.endsWith('.svg') && i.offsetParent !== null).map((i) => i.currentSrc.slice(-60));
                return {
                    overflow: de.scrollWidth - de.clientWidth,
                    lang: de.lang, title: document.title, h1: document.querySelectorAll('h1').length,
                    desc: !!document.querySelector('meta[name=description]'), broken,
                    noAlt: [...document.images].filter((i) => !i.hasAttribute('alt')).length,
                };
            });
            const where = `${info.project.name} ${p.path}`;
            if (facts.overflow > 1) problems.push(`[overflow] ${where}: page is ${facts.overflow}px wider than the screen`);
            if (!facts.lang) problems.push(`[lang] ${where}`);
            if (!facts.title) problems.push(`[title] ${where}`);
            if (facts.h1 !== 1 && p.status !== 404) problems.push(`[h1] ${where}: ${facts.h1} headings of level 1`);
            if (!facts.desc && p.status !== 404) problems.push(`[meta description] ${where}`);
            if (facts.broken.length) problems.push(`[broken image] ${where}: ${facts.broken.join(', ')}`);
            if (facts.noAlt) problems.push(`[image without alt attribute] ${where}: ${facts.noAlt}`);
            await page.screenshot({ path: `${dir}/${p.name}.png`, fullPage: false });
        }
        if (problems.length) console.log(`\n${info.project.name}: ${problems.length} problem(s)\n  ` + [...new Set(problems)].join('\n  '));
        expect([...new Set(problems)], 'problems found').toEqual([]);
    });
});
