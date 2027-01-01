import fs from 'node:fs';
import path from 'node:path';
import { test as setup, expect, request as pwRequest } from '@playwright/test';
import { getE2eEnv } from '../fixtures/env.mjs';
import { DEV_AUTH_STORAGE_PATHS } from '../fixtures/auth.fixture.mjs';

const env = getE2eEnv({ target: 'dev', loadFile: true });
const AUTH_DIR = path.resolve(process.cwd(), 'tests/e2e/.auth');

async function loginRole(browser, role, { email, password }, storagePath) {
    const context = await browser.newContext({
        baseURL: env.baseUrl,
        viewport: { width: 1440, height: 900 },
        reducedMotion: 'reduce',
    });
    const page = await context.newPage();

    try {
        await page.goto('/', { waitUntil: 'domcontentloaded' });

        const emailInput = page.locator('#login-email, input[type="email"]').first();
        const passwordInput = page.locator('#login-password, input[type="password"]').first();
        const submitButton = page.locator('button[type="submit"]').first();

        await expect(emailInput).toBeVisible({ timeout: 15_000 });
        await emailInput.fill(email);
        await passwordInput.fill(password);

        const [loginRes] = await Promise.all([
            page.waitForResponse(
                (res) => res.request().method() === 'POST' && /\/api\/(?:v1\/)?auth\/login(?:\?|$)/.test(res.url()),
                { timeout: 20_000 }
            ),
            submitButton.click(),
        ]);

        expect(
            loginRes.status(),
            `Dev setup login failed for role "${role}" (${email}) with HTTP ${loginRes.status()}`
        ).toBe(200);

        await expect(page.locator('#sidebar-nav')).toBeVisible({ timeout: 20_000 });
        await page.waitForFunction(() => Boolean(window.localStorage.getItem('auth_token')), null, {
            timeout: 10_000,
        });

        fs.mkdirSync(AUTH_DIR, { recursive: true });
        await context.storageState({ path: storagePath });
    } finally {
        await context.close();
    }
}

function hasFreshState(storagePath, maxAgeMs = 20 * 60 * 1000) {
    try {
        const stat = fs.statSync(storagePath);
        if (Date.now() - stat.mtimeMs > maxAgeMs) return false;
        return fs.readFileSync(storagePath, 'utf8').includes('auth_token');
    } catch {
        return false;
    }
}

async function tokenIsValid(storagePath) {
    try {
        const parsed = JSON.parse(fs.readFileSync(storagePath, 'utf8'));
        const token = (parsed.origins || [])
            .flatMap((o) => o.localStorage || [])
            .find((i) => i.name === 'auth_token')?.value;
        if (!token) return false;
        const ctx = await pwRequest.newContext({
            baseURL: env.baseUrl,
            extraHTTPHeaders: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
        });
        const res = await ctx.get('/api/auth/user');
        await ctx.dispose();
        return res.status() === 200;
    } catch {
        return false;
    }
}

setup('authenticate all 4 dev RBAC roles via LoginPage', async ({ browser }) => {
    const roles = ['admin', 'hr', 'security', 'employee'];
    for (const role of roles) {
        // Reuse fresh cached state to stay under the 10/min login throttle across re-runs.
        if (process.env.E2E_FORCE_RELOGIN !== 'true' && hasFreshState(DEV_AUTH_STORAGE_PATHS[role]) && (await tokenIsValid(DEV_AUTH_STORAGE_PATHS[role]))) {
            continue;
        }
        await loginRole(browser, role, env.devCredentials[role], DEV_AUTH_STORAGE_PATHS[role]);
    }
});
