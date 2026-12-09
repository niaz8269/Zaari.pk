// End-to-end QA (development only; nothing here ships to the live site).
// Run the app first (php artisan serve), then:  npx playwright test
// Uses the Chrome already installed on the machine (no browser download). Override the address with E2E_BASE_URL.
import { defineConfig } from '@playwright/test';

const base = process.env.E2E_BASE_URL || 'http://127.0.0.1:8000';
const chrome = { channel: 'chrome', launchOptions: { args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] } };

export default defineConfig({
    testDir: './tests/e2e',
    outputDir: './tests/e2e/.results',
    timeout: 120_000,
    retries: 0,
    workers: 1,
    reporter: [['list'], ['json', { outputFile: 'tests/e2e/.results/report.json' }]],
    use: { baseURL: base, trace: 'off', ignoreHTTPSErrors: true, ...chrome },
    projects: [
        { name: 'mobile-375', use: { viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2, userAgent: 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Mobile Safari/537.36', ...chrome } },
        { name: 'tablet-768', use: { viewport: { width: 768, height: 1024 }, hasTouch: true, ...chrome } },
        { name: 'laptop-1280', use: { viewport: { width: 1280, height: 800 }, ...chrome } },
        { name: 'desktop-1920', use: { viewport: { width: 1920, height: 1080 }, ...chrome } },
    ],
});
