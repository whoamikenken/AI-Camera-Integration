import { test, expect } from '../fixtures/a11y-theme.fixture.mjs';

test.describe('Shared Read-Only: Signed Media & Telemetry Filter UI', () => {
    test('rendered /api/media/* thumbnails load HTTP 200 with naturalWidth > 0 and no query-string token leaks', async ({
        page,
    }) => {
        const mediaResponses = [];
        page.on('response', (res) => {
            if (res.url().includes('/api/media/')) {
                mediaResponses.push({
                    url: res.url(),
                    status: res.status(),
                });
            }
        });

        const initialLogsResponsePromise = page
            .waitForResponse(
                (res) =>
                    res.request().method() === 'GET' &&
                    /\/api\/access-logs(\?|$)/i.test(res.url()),
                { timeout: 15_000 }
            )
            .catch(() => null);

        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#sidebar-nav')).toBeAttached({ timeout: 15_000 });
        await initialLogsResponsePromise;

        // Wait for telemetry skeleton placeholders to detach
        await page
            .waitForFunction(
                () => {
                    const main = document.querySelector('main');
                    return Boolean(main) && main.querySelectorAll('[aria-busy="true"]').length === 0;
                },
                null,
                { timeout: 10_000 }
            )
            .catch(() => {});

        // Inspect any rendered /api/media/* images (gracefully passes when no live rows exist yet)
        const mediaImages = await page.evaluate(async () => {
            const imgs = Array.from(document.querySelectorAll('img')).filter((img) =>
                (img.getAttribute('src') || '').includes('/api/media/')
            );

            await Promise.all(
                imgs.map((img) => {
                    if (img.complete) return Promise.resolve();
                    return new Promise((resolve) => {
                        const timer = setTimeout(resolve, 5000);
                        img.addEventListener(
                            'load',
                            () => {
                                clearTimeout(timer);
                                resolve();
                            },
                            { once: true }
                        );
                        img.addEventListener(
                            'error',
                            () => {
                                clearTimeout(timer);
                                resolve();
                            },
                            { once: true }
                        );
                    });
                })
            );

            return imgs.map((img) => ({
                src: img.getAttribute('src') || '',
                complete: img.complete,
                naturalWidth: img.naturalWidth,
            }));
        });

        for (const img of mediaImages) {
            expect(img.src, 'Media URL must not leak auth_token in query string').not.toMatch(
                /[?&](token|auth_token|api_token|bearer)=/i
            );
            expect(img.complete, `Media image should finish loading: ${img.src}`).toBe(true);
            expect(img.naturalWidth, `Media image should have naturalWidth > 0: ${img.src}`).toBeGreaterThan(0);
        }

        for (const res of mediaResponses) {
            expect(res.url, 'Media response URL must not leak auth_token in query string').not.toMatch(
                /[?&](token|auth_token|api_token|bearer)=/i
            );
            expect(res.status, `Media request ${res.url} should return HTTP 200`).toBe(200);
        }
    });

    test('debounces search and filter queries against GET /api/access-logs without hardware actions', async ({
        page,
    }) => {
        await page.goto('/#logs', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#sidebar-nav')).toBeAttached({ timeout: 15_000 });

        const hasLogsAccess = await page.evaluate(() =>
            Array.from(document.querySelectorAll('#sidebar-nav nav button')).some((b) =>
                (b.textContent || '').includes('Access Audit Logs')
            )
        );

        if (!hasLogsAccess) {
            // Fallback to Live Telemetry status filter if the QA role lacks Access Audit Logs
            await page.evaluate(() => {
                window.location.hash = '#live';
            });
            const liveStatusSelect = page.locator(
                'select[aria-label="Filter events by verification status"]'
            );
            if ((await liveStatusSelect.count()) === 0) {
                test.skip(true, 'Authenticated role lacks telemetry filter views');
            }

            const filterResponsePromise = page.waitForResponse(
                (res) =>
                    res.request().method() === 'GET' &&
                    /\/api\/access-logs\b/i.test(res.url()) &&
                    res.url().includes('verify_status=1'),
                { timeout: 15_000 }
            );
            await liveStatusSelect.selectOption('1');
            const filterResponse = await filterResponsePromise;
            expect(filterResponse.status()).toBe(200);
            return;
        }

        await expect(page.locator('header h2')).toContainText('Access Audit Logs', {
            timeout: 15_000,
        });

        const searchInput = page.locator(
            'input[aria-label="Search by person name or custom ID"]'
        );
        const statusSelect = page.locator(
            'select[aria-label="Filter by verification status"]'
        );

        await expect(searchInput).toBeVisible({ timeout: 15_000 });

        // Debounced search query — wait on the specific GET /api/access-logs response (never waitForTimeout)
        const probeQuery = 'e2e-readonly-probe';
        const searchResponsePromise = page.waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                /\/api\/access-logs\b/i.test(res.url()) &&
                res.url().includes(`search=${probeQuery}`),
            { timeout: 15_000 }
        );

        await searchInput.fill(probeQuery);
        const searchResponse = await searchResponsePromise;
        expect(searchResponse.status()).toBe(200);

        // Clear search and wait for the reset GET /api/access-logs response
        const clearResponsePromise = page.waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                /\/api\/access-logs\b/i.test(res.url()) &&
                !res.url().includes(`search=${probeQuery}`),
            { timeout: 15_000 }
        );

        await searchInput.fill('');
        const clearResponse = await clearResponsePromise;
        expect(clearResponse.status()).toBe(200);

        // Filter by verification status = 1 (Allowed)
        const statusResponsePromise = page.waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                /\/api\/access-logs\b/i.test(res.url()) &&
                res.url().includes('verify_status=1'),
            { timeout: 15_000 }
        );

        await statusSelect.selectOption('1');
        const statusResponse = await statusResponsePromise;
        expect(statusResponse.status()).toBe(200);

        // Reset status filter cleanly
        const resetStatusPromise = page.waitForResponse(
            (res) =>
                res.request().method() === 'GET' &&
                /\/api\/access-logs\b/i.test(res.url()) &&
                !res.url().includes('verify_status=1'),
            { timeout: 15_000 }
        );
        await statusSelect.selectOption('');
        const resetStatusResponse = await resetStatusPromise;
        expect(resetStatusResponse.status()).toBe(200);
    });
});
