import { test, expect } from '../fixtures/a11y-theme.fixture.mjs';
import { isProdTarget } from '../fixtures/env.mjs';

const AUTH_USER_ENDPOINT_PATTERN = /\/api\/auth\/(user|me|profile)(\?.*)?$/i;

test.describe('Shared Read-Only: Auth Session & Profile Modal', () => {
    test('hydrates authenticated session via GET /api/auth/user and persists across reload', async ({
        page,
        authHelpers,
    }) => {
        const pageErrors = [];
        page.on('pageerror', (err) => pageErrors.push(err.message));

        const initialAuthResponsePromise = page.waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                AUTH_USER_ENDPOINT_PATTERN.test(res.url()),
            { timeout: 20_000 }
        );

        await page.goto('/#live', { waitUntil: 'domcontentloaded' });

        const initialAuthResponse = await initialAuthResponsePromise;
        expect(
            initialAuthResponse.status(),
            'Initial session hydration GET /api/auth/user must return 200'
        ).toBe(200);

        await expect(page.locator('#sidebar-nav')).toBeAttached({ timeout: 15_000 });
        await expect(page.locator('header')).toBeVisible();
        await expect(page.locator('#email')).toHaveCount(0);

        const stateBeforeReload = await authHelpers.getPageAuthState();
        expect(stateBeforeReload.hasUser || stateBeforeReload.hasToken).toBe(true);

        // Reload and verify session persists cleanly without dropping to LoginPage
        const reloadAuthResponsePromise = page.waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                AUTH_USER_ENDPOINT_PATTERN.test(res.url()),
            { timeout: 20_000 }
        );

        await page.reload({ waitUntil: 'domcontentloaded' });

        const reloadAuthResponse = await reloadAuthResponsePromise;
        expect(
            reloadAuthResponse.status(),
            'Reload session hydration GET /api/auth/user must return 200'
        ).toBe(200);

        await expect(page.locator('#sidebar-nav')).toBeAttached({ timeout: 15_000 });
        await expect(page.locator('button[aria-label="User profile menu"]')).toBeVisible();
        await expect(page.locator('#email')).toHaveCount(0);

        expect(pageErrors, `Unexpected pageerrors: ${pageErrors.join('; ')}`).toEqual([]);
    });

    test('opens UserProfileModal for read-only inspection and closes without mutating', async ({
        page,
    }) => {
        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('button[aria-label="User profile menu"]')).toBeVisible({
            timeout: 15_000,
        });

        await page.locator('button[aria-label="User profile menu"]').click();
        const menu = page.locator('[role="menu"][aria-label="User account actions"]');
        await expect(menu).toBeVisible();

        await menu.getByRole('menuitem', { name: /My Profile & Password/i }).click();

        const dialog = page.locator('[role="dialog"][aria-labelledby="user-profile-modal-title"]');
        await expect(dialog).toBeVisible();
        await expect(dialog.locator('#user-profile-modal-title')).toHaveText(/My Account & Security/i);

        // Inspect Profile Details tab (read-only; never submit)
        const nameValue = await dialog.locator('#prof-name').inputValue();
        const emailValue = await dialog.locator('#prof-email').inputValue();
        expect(nameValue.trim().length).toBeGreaterThan(0);
        expect(emailValue).toContain('@');

        // Switch to Change Password tab via role="tab" (read-only inspection)
        const passwordTab = dialog.locator('#profile-tab-password');
        await passwordTab.click();
        await expect(passwordTab).toHaveAttribute('aria-selected', 'true');
        await expect(dialog.locator('#profile-panel-password')).toBeVisible();
        await expect(dialog.locator('#pwd-current')).toBeVisible();
        await expect(dialog.locator('#pwd-new')).toBeVisible();
        await expect(dialog.locator('#pwd-confirm')).toBeVisible();

        // Dismiss via Escape key without submitting any form
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
    });

    if (!isProdTarget()) {
        test('non-prod logout calls POST /api/auth/logout and returns to LoginPage', async ({
            browser,
            baseURL,
        }) => {
            // Use an isolated context so non-prod logout does not affect other workers' state
            const context = await browser.newContext({
                baseURL,
                storageState: undefined,
            });
            const page = await context.newPage();

            try {
                await page.goto('/#live', { waitUntil: 'domcontentloaded' });
                const profileMenuBtn = page.locator('button[aria-label="User profile menu"]');
                if ((await profileMenuBtn.count()) === 0) {
                    test.skip(true, 'Isolated non-prod context is unauthenticated');
                }

                const logoutResponsePromise = page.waitForResponse(
                    (res) =>
                        res.request().method() === 'POST' &&
                        /\/api\/auth\/logout(\?.*)?$/i.test(res.url()),
                    { timeout: 15_000 }
                );

                await profileMenuBtn.click();
                await page
                    .locator('[role="menu"][aria-label="User account actions"]')
                    .getByRole('menuitem', { name: /Sign Out/i })
                    .click();

                const logoutResponse = await logoutResponsePromise;
                expect([200, 204]).toContain(logoutResponse.status());
                await expect(page.locator('#email')).toBeVisible({ timeout: 15_000 });
            } finally {
                await context.close();
            }
        });
    }
});
