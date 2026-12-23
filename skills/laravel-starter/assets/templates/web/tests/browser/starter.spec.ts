import { test, expect } from '@playwright/test';
import { randomBytes } from 'node:crypto';

test.use({
    baseURL: 'https://' + process.env.TEST_HOST,
    channel: process.env.STARTER_BROWSER === 'chrome' ? 'chrome' : undefined,
    ignoreHTTPSErrors: true,
    launchOptions: { chromiumSandbox: process.env.STARTER_BROWSER === 'chrome' },
});
test('accept a Mailpit invitation, sign in, and verify authorization', async ({page}) => {
    const password=randomBytes(20).toString('hex');
    await page.goto('/join/' + process.env.INVITATION);
    await page.locator('#name').fill('Browser Guest');
    await page.locator('#password').fill(password);
    await page.locator('#confirm').fill(password);
    await page.getByRole('button',{name:'Accept invitation'}).click();
    await expect(page.getByRole('heading',{name:'Welcome back'})).toBeVisible();
    for (const width of [1280,390]) {
        await page.setViewportSize({width,height:820});
        await page.goto('/login');
        await page.locator('#email').fill(process.env.TEST_EMAIL!);
        await page.locator('#password').fill(password);
        await page.getByRole('button',{name:'Sign in'}).click();
        await expect(page.getByRole('heading',{name:'Welcome, Browser Guest'})).toBeVisible();
        expect((await page.request.get('/admin')).status()).toBe(403);
        await page.context().clearCookies();
    }
});
