import fs from 'node:fs';
import path from 'node:path';
import {
    test as setup,
    expect,
    validateProdRequest,
    PROD_AUTH_STORAGE_PATH,
    PROD_CANARY_AUTH_STORAGE_PATH,
} from '../fixtures/a11y-theme.fixture.mjs';
import { getE2eEnv } from '../fixtures/env.mjs';

async function authenticateViaLoginUi(page, { email, password, storageStatePath, label }) {
    if (!email || !password) {
        throw new Error(
            `[E2E Prod Auth Setup] Missing credentials for ${label}. Set E2E_PROD_EMAIL and E2E_PROD_PASSWORD (in .env.playwright.prod or CI secrets) before running production tests.`
        );
    }

    await page.goto('/', { waitUntil: 'domcontentloaded' });

    const emailInput = page.locator('#email');
    const passwordInput = page.locator('#password');
    const submitButton = page.locator('form button[type="submit"]');

    await expect(emailInput).toBeVisible({ timeout: 20_000 });
    await emailInput.fill(email);
    await passwordInput.fill(password);

    const loginResponsePromise = page.waitForResponse(
        (res) => res.request().method() === 'POST' && new URL(res.url()).pathname === '/api/auth/login',
        { timeout: 25_000 }
    );

    const userHydrationPromise = page
        .waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                /^\/api\/auth\/(user|me|profile)$/.test(new URL(res.url()).pathname),
            { timeout: 25_000 }
        )
        .catch(() => null);

    await submitButton.click();

    const loginResponse = await loginResponsePromise;
    const status = loginResponse.status();

    if (status === 429) {
        throw new Error(
            `[E2E Prod Auth Setup] Login rate-limited (HTTP 429) for ${label} (${email}). Wait 60s before retrying and ensure workers=1 and no overlapping CI runs.`
        );
    }

    if (status === 401 || status === 422) {
        throw new Error(
            `[E2E Prod Auth Setup] Login rejected (HTTP ${status}) for ${label} (${email}). Aborting immediately to prevent triggering the 5-failure 60s lockout.`
        );
    }

    if (status < 200 || status >= 300) {
        throw new Error(
            `[E2E Prod Auth Setup] Unexpected login response HTTP ${status} for ${label} (${email}).`
        );
    }

    await expect(page.locator('#sidebar-nav')).toBeVisible({ timeout: 25_000 });

    const authState = await page.evaluate(() => ({
        hasToken: Boolean(window.localStorage.getItem('auth_token')),
        hasUser: Boolean(window.localStorage.getItem('auth_user')),
    }));

    const cookies = await page.context().cookies();
    const hasSessionCookie = cookies.some((c) => /session|xsrf|sanctum/i.test(c.name));

    if (!authState.hasToken && !hasSessionCookie) {
        throw new Error(
            `[E2E Prod Auth Setup] Authenticated shell rendered for ${label}, but neither localStorage.auth_token nor a Sanctum session cookie was persisted.`
        );
    }

    const userRes = await userHydrationPromise;
    if (userRes && userRes.status() !== 200) {
        throw new Error(
            `[E2E Prod Auth Setup] Post-login user hydration returned HTTP ${userRes.status()} for ${label}.`
        );
    }

    fs.mkdirSync(path.dirname(storageStatePath), { recursive: true });
    await page.context().storageState({ path: storageStatePath });
}

setup('authenticate dedicated Prod QA user once and save storageState', async ({ page, browser }) => {
    const env = getE2eEnv({ target: 'prod' });

    await authenticateViaLoginUi(page, {
        email: env.prodEmail,
        password: env.prodPassword,
        storageStatePath: PROD_AUTH_STORAGE_PATH,
        label: 'read-only Prod QA user',
    });

    if (
        env.canaryEnabled &&
        env.canaryEmail &&
        env.canaryPassword &&
        env.canaryEmail !== env.prodEmail
    ) {
        const canaryContext = await browser.newContext({
            baseURL: env.baseUrl,
            ignoreHTTPSErrors: false,
        });
        await canaryContext.route('**/*', async (route) => {
            const req = route.request();
            const verdict = validateProdRequest({
                method: req.method(),
                url: req.url(),
                postData: req.postData(),
                prodOrigin: env.baseUrl,
            });
            if (!verdict.allowed) {
                await route.abort('blockedbyclient');
                return;
            }
            await route.continue();
        });
        const canaryPage = await canaryContext.newPage();
        try {
            await authenticateViaLoginUi(canaryPage, {
                email: env.canaryEmail,
                password: env.canaryPassword,
                storageStatePath: PROD_CANARY_AUTH_STORAGE_PATH,
                label: 'opt-in Prod Canary user',
            });
        } finally {
            await canaryContext.close();
        }
    }
});
