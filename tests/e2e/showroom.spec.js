import { test, expect } from '@playwright/test';

test.describe('virtual store', () => {
    test('landing is usable without 3D, and the 3D store opens and closes', async ({ page }, info) => {
        const dir = `tests/e2e/screenshots/${info.project.name}`;
        const errors = [];
        page.on('pageerror', (e) => errors.push(String(e).slice(0, 200)));
        await page.goto('/virtual-store');
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expect(page.getByRole('link', { name: /continue shopping|normal shop/i }).first()).toBeVisible();
        await page.screenshot({ path: `${dir}/showroom-1-landing.png` });

        const webgl = await page.evaluate(() => { try { return !!document.createElement('canvas').getContext('webgl2'); } catch (e) { return false; } });
        test.skip(!webgl, 'no WebGL in this browser');
        await page.getByRole('button', { name: /enter showroom/i }).first().click();
        await expect(page.locator('#sr-hud')).toBeVisible({ timeout: 45_000 });
        await page.waitForTimeout(2500);
        await page.screenshot({ path: `${dir}/showroom-2-inside.png` });
        await page.getByRole('button', { name: /exit showroom/i }).first().click();
        await expect(page.locator('#sr-hud')).toBeHidden();
        expect(errors, 'no uncaught errors').toEqual([]);
    });
});
