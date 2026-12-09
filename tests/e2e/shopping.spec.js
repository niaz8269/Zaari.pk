import { test, expect } from '@playwright/test';
import { discover } from './pages.js';

test.describe('shopping journey', () => {
    let product;
    test.beforeAll(async ({ request }) => { product = (await discover(request)).find((p) => p.name === 'product').path; });

    test('skip link, product page, add to bag, bag page, checkout form', async ({ page }, info) => {
        const dir = `tests/e2e/screenshots/${info.project.name}`;
        await page.goto(product);

        // keyboard: the first Tab stop is the "Skip to content" link and it moves focus into the page
        await page.keyboard.press('Tab');
        await expect(page.locator(':focus')).toHaveText(/skip to content/i);

        // choose the first available size, then add to bag
        const size = page.locator('[role=radiogroup][aria-label=Size] [role=radio]:not([disabled])').first();
        await size.click();
        const add = page.getByRole('button', { name: /add to bag|add to cart/i }).first();
        await add.click();
        await expect(page.locator('[data-cart-count], #cart-count, [aria-label*="bag" i]').first()).toBeVisible();
        await page.waitForTimeout(1200);
        await page.screenshot({ path: `${dir}/journey-1-added.png` });

        await page.goto('/cart');
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expect(page.locator('body')).not.toContainText(/your bag is empty/i);
        await page.screenshot({ path: `${dir}/journey-2-cart.png` });

        await page.goto('/checkout');
        await expect(page.locator('form[action*="checkout"]')).toBeVisible();
        for (const field of ['customer_name', 'phone', 'ship_city']) await expect(page.locator(`[name=${field}]`).first()).toBeVisible();
        await page.screenshot({ path: `${dir}/journey-3-checkout.png` });
        // the form refuses an empty submission with readable messages (nothing is ordered)
        await page.getByRole('button', { name: /place order|confirm order/i }).first().click();
        await expect(page.locator('.err, [role=alert], :invalid').first()).toBeVisible();
    });

    test('search suggestions and an empty result both work', async ({ page }) => {
        await page.goto('/');
        await page.getByRole('button', { name: /search/i }).first().click();
        const box = page.locator('input[type=search], input[name=q]').first();
        await box.fill('sneak');
        await expect(page.locator('body')).toContainText(/sneaker/i, { timeout: 8000 });
        await page.goto('/search?q=zzzzqqqq');
        await expect(page.locator('body')).toContainText(/no|nothing|not find|couldn/i);
    });

    test('the lead pop-up can be dismissed and stays away afterwards', async ({ page }) => {
        await page.goto('/');
        const dialog = page.getByRole('dialog').first();
        await expect(dialog).toBeVisible({ timeout: 10000 });
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
        await page.reload();
        await page.waitForTimeout(7000);
        await expect(page.getByRole('dialog').first()).toBeHidden();
    });
});
