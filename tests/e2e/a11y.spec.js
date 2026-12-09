import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs';
import { discover } from './pages.js';

// Automated accessibility scan (WCAG 2.0/2.1 A and AA rules). Automated tools find roughly a third of real problems, so this is a floor, not a certificate.
test.describe('accessibility (axe)', () => {
    let pages = [];
    test.beforeAll(async ({ request }) => { pages = (await discover(request)).filter((p) => !p.status && p.name !== 'virtual-store'); });

    test('no critical or serious violations', async ({ page }, info) => {
        test.setTimeout(600_000);
        const report = [];
        await page.emulateMedia({ reducedMotion: 'reduce' });   // scroll-reveal fades otherwise make colours look half-transparent mid-animation
        for (const p of pages) {
            await page.goto(p.path, { waitUntil: 'load' });
            await page.waitForTimeout(700);
            const dialog = page.getByRole('dialog').first();
            if (await dialog.isVisible().catch(() => false)) await page.keyboard.press('Escape');
            const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
            for (const v of r.violations) report.push({ page: p.path, id: v.id, impact: v.impact, help: v.help, count: v.nodes.length, sample: v.nodes[0]?.html.slice(0, 140), target: v.nodes[0]?.target?.join(' ') });
        }
        fs.mkdirSync('tests/e2e/.results', { recursive: true });
        fs.writeFileSync(`tests/e2e/.results/a11y-${info.project.name}.json`, JSON.stringify(report, null, 2));
        const bad = report.filter((v) => ['critical', 'serious'].includes(v.impact));
        if (bad.length) console.log(`\n${info.project.name}: ${bad.length} critical/serious\n` + bad.map((v) => `  ${v.impact} ${v.id} ${v.page} x${v.count}  ${v.target}`).join('\n'));
        expect(bad, 'critical or serious accessibility violations').toEqual([]);
    });
});
