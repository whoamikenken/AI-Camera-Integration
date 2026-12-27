import { test, expect } from '../fixtures/a11y-theme.fixture.mjs';
import { isProdTarget } from '../fixtures/env.mjs';

test.describe('Shared Read-Only: Health & Security Headers', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('unauthenticated root returns 200 with SecurityHeaders and no Vite dev server refs on Prod', async ({
        prodSafeApiRequest,
    }) => {
        const response = await prodSafeApiRequest.get('/', {
            headers: { Accept: 'text/html' },
        });

        expect(response.status(), 'GET / should return HTTP 200').toBe(200);

        const headers = response.headers();
        expect(headers['x-frame-options']).toBe('DENY');
        expect(headers['x-content-type-options']).toBe('nosniff');
        expect(headers['referrer-policy']).toBe('strict-origin-when-cross-origin');
        expect(headers['permissions-policy'] || '').toContain('camera=(self)');

        const csp = headers['content-security-policy'] || '';
        expect(csp, 'Content-Security-Policy header should be present').toContain("default-src 'self'");
        expect(csp).toContain("frame-ancestors 'none'");

        if (isProdTarget()) {
            expect(
                headers['strict-transport-security'] || '',
                'Prod HTTPS response must include Strict-Transport-Security'
            ).toContain('max-age=');
        }

        const html = await response.text();
        expect(html).toContain('<div id="app">');

        if (isProdTarget()) {
            expect(html, 'Prod HTML must not reference Vite dev port :5173').not.toContain(':5173');
            expect(html, 'Prod HTML must not reference /@vite/client').not.toContain('/@vite/client');
            expect(html, 'Prod HTML must not reference vite.hot').not.toContain('vite.hot');
            expect(html, 'Prod HTML should reference built /build/assets/ bundle').toMatch(
                /\/build\/assets\/[^"']+\.js/
            );
        }
    });

    test('GET /api/settings/public returns 200 JSON without debug trace leaks', async ({
        prodSafeApiRequest,
    }) => {
        const response = await prodSafeApiRequest.get('/api/settings/public', {
            headers: { Accept: 'application/json' },
        });

        expect(response.status(), 'GET /api/settings/public should return HTTP 200').toBe(200);
        const contentType = response.headers()['content-type'] || '';
        expect(contentType.toLowerCase()).toContain('application/json');

        const rawBody = await response.text();
        expect(rawBody).not.toMatch(/Whoops!|Stack trace|Illuminate\\|APP_KEY/i);

        const parsed = JSON.parse(rawBody);
        expect(parsed).toBeTruthy();
        expect(typeof parsed).toBe('object');
    });

    test('unauthenticated root renders LoginPage with zero pageerrors', async ({ page }) => {
        const pageErrors = [];
        page.on('pageerror', (err) => {
            pageErrors.push(err.message);
        });

        await page.goto('/', { waitUntil: 'domcontentloaded' });

        await expect(page.locator('#email')).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('#password')).toBeVisible();
        await expect(page.getByTestId('theme-switcher')).toBeVisible();
        await expect(page.getByRole('button', { name: /Sign In to Console/i })).toBeVisible();

        expect(pageErrors, `Unexpected pageerrors: ${pageErrors.join('; ')}`).toEqual([]);
    });
});
