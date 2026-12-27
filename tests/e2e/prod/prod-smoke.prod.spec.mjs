import {
    test,
    expect,
    ProdSafetyViolationError,
    assertProdSafeOperation,
    buildAuthHeaders,
    PROD_AUTH_STORAGE_PATH,
} from '../fixtures/a11y-theme.fixture.mjs';
import { getE2eEnv } from '../fixtures/env.mjs';

const env = getE2eEnv({ target: 'prod' });
const prodHost = new URL(env.baseUrl).hostname;

function parseCspDirectives(cspHeader) {
    const directives = new Map();
    if (!cspHeader || typeof cspHeader !== 'string') {
        return directives;
    }

    for (const rawPart of cspHeader.split(';')) {
        const part = rawPart.trim();
        if (!part) {
            continue;
        }
        const tokens = part.split(/\s+/);
        const name = tokens[0].toLowerCase();
        directives.set(name, tokens.slice(1));
    }

    return directives;
}

function extractBuiltAssets(html) {
    const jsAssets = new Set();
    const cssAssets = new Set();
    const assetRegex = /(?:src|href)=["']([^"']*\/build\/assets\/[^"']+)["']/gi;

    let match;
    while ((match = assetRegex.exec(html)) !== null) {
        const assetUrl = match[1];
        if (/\.js(?:[?#].*)?$/i.test(assetUrl)) {
            jsAssets.add(assetUrl);
        } else if (/\.css(?:[?#].*)?$/i.test(assetUrl)) {
            cssAssets.add(assetUrl);
        }
    }

    return {
        jsAssets: [...jsAssets],
        cssAssets: [...cssAssets],
    };
}

test.describe('E2E-PROD-04: Production Smoke Suite', () => {
    test('HTTPS & SecurityHeaders / CSP contract on /', async ({ prodSafeApiRequest }) => {
        const response = await prodSafeApiRequest.get('/');
        expect(response.status()).toBe(200);
        expect(response.url().startsWith('https://')).toBe(true);

        const headers = response.headers();

        const hsts = headers['strict-transport-security'] || '';
        expect(hsts, 'Strict-Transport-Security header must be present over HTTPS').toMatch(
            /max-age=\d+/i
        );

        expect((headers['x-frame-options'] || '').toUpperCase()).toBe('DENY');
        expect((headers['x-content-type-options'] || '').toLowerCase()).toBe('nosniff');
        expect((headers['referrer-policy'] || '').toLowerCase()).toBe(
            'strict-origin-when-cross-origin'
        );
        expect(headers['permissions-policy'] || '').toContain('camera=(self)');

        const csp = headers['content-security-policy'] || '';
        expect(csp.length, 'Content-Security-Policy header must be non-empty').toBeGreaterThan(0);

        const directives = parseCspDirectives(csp);
        expect(directives.get('default-src')).toContain("'self'");
        expect(directives.get('frame-ancestors')).toContain("'none'");

        // Ensure zero bare ws: or wss: wildcards anywhere in CSP
        for (const [directiveName, tokens] of directives.entries()) {
            for (const token of tokens) {
                const lowered = token.toLowerCase();
                expect(
                    lowered === 'ws:' || lowered === 'wss:',
                    `CSP directive "${directiveName}" must not contain bare wildcard "${token}"`
                ).toBe(false);
            }
        }

        const connectSrc = directives.get('connect-src') || [];
        expect(
            connectSrc.some((token) => token.toLowerCase().includes(prodHost.toLowerCase())),
            `CSP connect-src must include an entry for "${prodHost}"`
        ).toBe(true);
    });

    test('Production Vite manifest & built asset integrity', async ({ prodSafeApiRequest }) => {
        const response = await prodSafeApiRequest.get('/');
        expect(response.status()).toBe(200);

        const html = await response.text();
        expect(html).not.toContain(':5173');
        expect(html).not.toContain('/@vite/client');
        expect(html).not.toContain('vite.hot');

        const { jsAssets, cssAssets } = extractBuiltAssets(html);
        expect(jsAssets.length, 'Expected at least one built /build/assets/*.js bundle').toBeGreaterThan(0);
        expect(cssAssets.length, 'Expected at least one built /build/assets/*.css stylesheet').toBeGreaterThan(0);

        const assetsToVerify = [...jsAssets.slice(0, 6), ...cssAssets.slice(0, 4)];
        for (const assetUrl of assetsToVerify) {
            const assetRes = await prodSafeApiRequest.get(assetUrl);
            expect(assetRes.status(), `Built asset ${assetUrl} must return HTTP 200`).toBe(200);
            const body = await assetRes.body();
            expect(body.byteLength, `Built asset ${assetUrl} must be non-empty`).toBeGreaterThan(0);
        }
    });

    test('API read latency budget & JSON integrity without APP_DEBUG leaks', async ({
        prodSafeApiRequest,
    }) => {
        const authHeaders = buildAuthHeaders(PROD_AUTH_STORAGE_PATH);
        const budgetMs = env.apiLatencyBudgetMs;

        const endpoints = [
            { path: '/api/settings/public', authenticated: false },
            { path: '/api/stats', authenticated: true },
            { path: '/api/devices', authenticated: true },
            { path: '/api/access-logs?per_page=10', authenticated: true },
            { path: '/api/holidays?year=2099', authenticated: true },
        ];

        for (const endpoint of endpoints) {
            const startedAt = Date.now();
            const res = await prodSafeApiRequest.get(endpoint.path, {
                headers: endpoint.authenticated ? authHeaders : { Accept: 'application/json' },
            });
            const elapsedMs = Date.now() - startedAt;

            expect(res.status(), `${endpoint.path} must return HTTP 200`).toBe(200);
            expect(
                elapsedMs,
                `${endpoint.path} took ${elapsedMs}ms, exceeding budget of ${budgetMs}ms`
            ).toBeLessThanOrEqual(budgetMs);

            const rawBody = await res.text();
            expect(rawBody).not.toMatch(/Whoops!|Stack trace:|Ignition|Illuminate\\|SQLSTATE/i);

            let parsed;
            try {
                parsed = JSON.parse(rawBody);
            } catch (err) {
                throw new Error(
                    `${endpoint.path} did not return valid JSON (${err.message}).`
                );
            }

            expect(parsed).not.toBeNull();
            if (typeof parsed === 'object' && !Array.isArray(parsed)) {
                expect(parsed.exception).toBeUndefined();
                expect(parsed.trace).toBeUndefined();
            }
        }
    });

    test('Passive Reverb, console/pageerror health & clean tab switching on #live', async ({
        page,
    }) => {
        const pageErrors = [];
        const cspViolations = [];
        const fatalConsoleErrors = [];
        const serverApiErrors = [];

        page.on('pageerror', (error) => {
            pageErrors.push(error.message || String(error));
        });

        page.on('console', (msg) => {
            if (msg.type() !== 'error') {
                return;
            }
            const text = msg.text();
            if (/content security policy|csp/i.test(text)) {
                cspViolations.push(text);
                return;
            }
            // Allow benign WebSocket reconnect noise if Reverb is intentionally offline
            if (/websocket|reverb|pusher|err_connection_refused/i.test(text)) {
                return;
            }
            fatalConsoleErrors.push(text);
        });

        page.on('response', (res) => {
            const url = res.url();
            if (url.includes('/api/') && res.status() >= 500) {
                serverApiErrors.push(`${res.status()} ${res.request().method()} ${url}`);
            }
        });

        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#sidebar-nav')).toBeVisible({ timeout: 25_000 });

        const echoStatus = await page.evaluate(() => ({
            hasEcho: typeof window.Echo !== 'undefined' && window.Echo !== null,
        }));
        expect(typeof echoStatus.hasEcho).toBe('boolean');

        // Switch to another permitted tab and back to #live to verify clean listener teardown
        const inactiveNavButton = page
            .locator('#sidebar-nav nav button:not([aria-current="page"])')
            .first();

        if ((await inactiveNavButton.count()) > 0 && (await inactiveNavButton.isVisible())) {
            await inactiveNavButton.click();
            await expect(page.locator('#sidebar-nav')).toBeVisible();

            const liveNavButton = page
                .locator('#sidebar-nav nav button', { hasText: /live/i })
                .first();
            if ((await liveNavButton.count()) > 0 && (await liveNavButton.isVisible())) {
                await liveNavButton.click();
            } else {
                await page.goto('/#live', { waitUntil: 'domcontentloaded' });
            }
            await expect(page.locator('#sidebar-nav')).toBeVisible();
        }

        expect(pageErrors, `Unexpected pageerror(s): ${pageErrors.join(' | ')}`).toEqual([]);
        expect(cspViolations, `Unexpected CSP violation(s): ${cspViolations.join(' | ')}`).toEqual([]);
        expect(serverApiErrors, `Unexpected 5xx API response(s): ${serverApiErrors.join(' | ')}`).toEqual([]);
        expect(
            fatalConsoleErrors,
            `Unexpected console.error(s): ${fatalConsoleErrors.join(' | ')}`
        ).toEqual([]);
    });

    test.describe('Login Quick-Fill Security Check (SEC-28 readiness)', () => {
        test.use({ storageState: { cookies: [], origins: [] } });

        test('checks whether unauthenticated LoginPage exposes demo quick-fill roles', async ({
            page,
        }, testInfo) => {
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            await expect(page.locator('#email')).toBeVisible({ timeout: 20_000 });

            const quickFillHeading = page.getByText(/Quick Fill Roles/i);
            const demoExposed = (await quickFillHeading.count()) > 0 && (await quickFillHeading.first().isVisible());

            if (demoExposed) {
                testInfo.annotations.push({
                    type: 'security-warning',
                    description:
                        'SEC-28: Unauthenticated LoginPage currently exposes demo Quick Fill Roles on the production URL.',
                });
            } else {
                testInfo.annotations.push({
                    type: 'security-ok',
                    description: 'SEC-28: Demo Quick Fill Roles are not exposed on LoginPage.',
                });
            }

            expect(typeof demoExposed).toBe('boolean');
        });
    });
});

test.describe('@safety-firewall E2E-PROD-07: Negative Safety-Guard Self-Test', () => {
    test.use({
        storageState: { cookies: [], origins: [] },
        allowExpectedFirewallBlocks: true,
    });

    async function openProdOriginForFirewallProbe(page) {
        try {
            await page.goto('/', { waitUntil: 'domcontentloaded', timeout: 15_000 });
        } catch {
            // Fallback for offline/isolated verification: fulfill only the shell document on Prod origin
            // while keeping the context-level prodNetworkFirewall active for all probed fetches.
            await page.route(
                (url) => url.origin === new URL(env.baseUrl).origin && url.pathname === '/',
                (route) =>
                    route.fulfill({
                        status: 200,
                        contentType: 'text/html',
                        body: '<!doctype html><html><body>firewall-self-test</body></html>',
                    }),
                { times: 1 }
            );
            await page.goto('/', { waitUntil: 'domcontentloaded' });
        }
    }

    async function probeBlockedBrowserFetch(page, input, init = undefined) {
        return page.evaluate(
            async ({ url, options }) => {
                try {
                    const res = await fetch(url, options);
                    return { aborted: false, status: res.status };
                } catch (err) {
                    return { aborted: true, message: err?.message || String(err) };
                }
            },
            { url: input, options: init }
        );
    }

    test('1. blocks API writes and /api/auth/logout before leaving Chromium', async ({
        page,
        blockedRequests,
    }) => {
        await openProdOriginForFirewallProbe(page);

        const personnelRes = await probeBlockedBrowserFetch(page, '/api/personnel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: 'Blocked Personnel' }),
        });
        const syncPublicRes = await probeBlockedBrowserFetch(page, '/api/holidays/sync-public', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ year: 2099 }),
        });
        const logoutRes = await probeBlockedBrowserFetch(page, '/api/auth/logout', {
            method: 'POST',
        });

        expect(personnelRes.aborted).toBe(true);
        expect(syncPublicRes.aborted).toBe(true);
        expect(logoutRes.aborted).toBe(true);

        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url.includes('/api/personnel')
            )
        ).toBe(true);
        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url.includes('/api/holidays/sync-public')
            )
        ).toBe(true);
        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url.includes('/api/auth/logout')
            )
        ).toBe(true);
    });

    test('2. blocks root webhook POST endpoints (/Subscribe/Verify & /crane/heartbeat/*)', async ({
        page,
        blockedRequests,
    }) => {
        await openProdOriginForFirewallProbe(page);

        const subscribeRes = await probeBlockedBrowserFetch(page, '/Subscribe/Verify', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: '{}',
        });
        const craneRes = await probeBlockedBrowserFetch(page, '/crane/heartbeat/1299517', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: '{}',
        });

        expect(subscribeRes.aborted).toBe(true);
        expect(craneRes.aborted).toBe(true);

        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url.includes('/Subscribe/Verify')
            )
        ).toBe(true);
        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url.includes('/crane/heartbeat/1299517')
            )
        ).toBe(true);
    });

    test('3. blocks unprefixed / wrong-date / recurring Holiday write even if canary is enabled', async ({
        page,
        blockedRequests,
    }) => {
        await openProdOriginForFirewallProbe(page);

        const holidayRes = await probeBlockedBrowserFetch(page, '/api/holidays', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name: 'Real Holiday',
                date: '2026-12-25',
                is_recurring: true,
            }),
        });

        expect(holidayRes.aborted).toBe(true);
        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url.includes('/api/holidays')
            )
        ).toBe(true);
    });

    test('4. blocks hardware-probing GET endpoints (/sys-param & /stream-credentials)', async ({
        page,
        blockedRequests,
    }) => {
        await openProdOriginForFirewallProbe(page);

        const sysParamRes = await probeBlockedBrowserFetch(page, '/api/devices/1/sys-param');
        const streamCredsRes = await probeBlockedBrowserFetch(
            page,
            '/api/devices/1/stream-credentials'
        );

        expect(sysParamRes.aborted).toBe(true);
        expect(streamCredsRes.aborted).toBe(true);

        expect(
            blockedRequests.some(
                (entry) => entry.method === 'GET' && entry.url.includes('/api/devices/1/sys-param')
            )
        ).toBe(true);
        expect(
            blockedRequests.some(
                (entry) =>
                    entry.method === 'GET' &&
                    entry.url.includes('/api/devices/1/stream-credentials')
            )
        ).toBe(true);
    });

    test('5. blocks outbound edge camera domain requests (*.philyra.cloud)', async ({
        page,
        blockedRequests,
    }) => {
        await openProdOriginForFirewallProbe(page);

        const edgeCameraRes = await probeBlockedBrowserFetch(
            page,
            'https://ai-camera.philyra.cloud/'
        );

        expect(edgeCameraRes.aborted).toBe(true);
        expect(
            blockedRequests.some((entry) => entry.url.includes('ai-camera.philyra.cloud'))
        ).toBe(true);
    });

    test('6. Layer 2 assertProdSafeOperation & prodSafeApiRequest synchronously throw ProdSafetyViolationError', async ({
        prodSafeApiRequest,
        blockedRequests,
    }) => {
        expect(() =>
            assertProdSafeOperation({ entity: 'personnel', action: 'create' })
        ).toThrow(ProdSafetyViolationError);

        expect(() =>
            prodSafeApiRequest.post('/api/personnel', {
                data: { name: 'Blocked Node API Write' },
            })
        ).toThrow(ProdSafetyViolationError);

        expect(() =>
            prodSafeApiRequest.post('/Subscribe/Verify', {
                data: {},
            })
        ).toThrow(ProdSafetyViolationError);

        expect(() => prodSafeApiRequest.get('/api/devices/1/sys-param')).toThrow(
            ProdSafetyViolationError
        );

        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url === '/api/personnel'
            )
        ).toBe(true);
        expect(
            blockedRequests.some(
                (entry) => entry.method === 'POST' && entry.url === '/Subscribe/Verify'
            )
        ).toBe(true);
        expect(
            blockedRequests.some(
                (entry) => entry.method === 'GET' && entry.url === '/api/devices/1/sys-param'
            )
        ).toBe(true);
    });
});
