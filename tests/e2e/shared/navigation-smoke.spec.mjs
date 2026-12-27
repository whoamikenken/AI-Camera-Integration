import { test, expect } from '../fixtures/a11y-theme.fixture.mjs';

const CANONICAL_TOP_LEVEL_ROUTES = [
    { id: 'live', label: 'Live Telemetry' },
    { id: 'strangers', label: 'Stranger Snaps' },
    { id: 'alerts', label: 'AI Alerts & Alarms' },
    { id: 'devices', label: 'Camera Devices' },
    { id: 'selfservice', label: 'Self-Service Portal' },
    { id: 'attendance', label: 'Attendance Engine' },
    { id: 'leave', label: 'Leave & Quotas' },
    { id: 'employees', label: 'Employee Directory' },
    { id: 'schedules', label: 'Work Schedules' },
    { id: 'visitors', label: 'Visitor Management' },
    { id: 'personnel', label: 'Personnel & Faces' },
    { id: 'logs', label: 'Access Audit Logs' },
    { id: 'reports', label: 'Reports & Analytics' },
    { id: 'payroll', label: 'Payroll' },
    { id: 'sync', label: 'Sync Outbox Queue' },
    { id: 'settings', label: 'Settings & Org' },
];

const SUB_HUB_ROUTE_IDS = new Set([
    'attendance',
    'leave',
    'schedules',
    'visitors',
    'payroll',
    'settings',
]);

async function waitForMainContentSettled(page) {
    await expect(page.locator('main')).toBeVisible({ timeout: 15_000 });

    // Wait for async route chunk to mount non-empty text inside <main>
    await page.waitForFunction(
        () => {
            const main = document.querySelector('main');
            return Boolean(main && (main.innerText || '').trim().length > 0);
        },
        null,
        { timeout: 15_000 }
    );

    // Wait for animate-pulse loading skeletons inside <main> to detach (never use networkidle)
    await page
        .waitForFunction(
            () => {
                const main = document.querySelector('main');
                if (!main) return false;
                const busyNodes = main.querySelectorAll('[aria-busy="true"]');
                const skeletonNodes = main.querySelectorAll('.animate-pulse');
                return busyNodes.length === 0 && skeletonNodes.length === 0;
            },
            null,
            { timeout: 10_000 }
        )
        .catch(() => {
            // Allow views with decorative/non-blocking pulse indicators to continue
        });
}

async function assertNoErrorModal(page, contextLabel) {
    const popupCount = await page.locator('.swal2-popup').count();
    if (popupCount > 0) {
        const popupText = await page.locator('.swal2-popup').first().innerText().catch(() => '');
        expect(popupCount, `Unexpected SweetAlert2 modal on ${contextLabel}: ${popupText}`).toBe(0);
    }
}

test.describe('Shared Read-Only: Navigation Smoke Across Permitted Routes & Sub-Hubs', () => {
    test('sweeps all RBAC-permitted top-level hash routes and sub-hub tabs with zero 5xx or error modals', async ({
        page,
    }) => {
        test.setTimeout(120_000);

        const pageErrors = [];
        const serverErrors = [];

        page.on('pageerror', (err) => {
            pageErrors.push(err.message);
        });

        page.on('response', (res) => {
            if (res.url().includes('/api/') && res.status() >= 500) {
                serverErrors.push(`${res.status()} ${res.request().method()} ${res.url()}`);
            }
        });

        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#sidebar-nav')).toBeAttached({ timeout: 15_000 });
        await waitForMainContentSettled(page);

        // Discover permitted sidebar links for the authenticated role (gracefully skipping RBAC-hidden tabs)
        const permittedSidebarLabels = await page.evaluate(() => {
            const buttons = Array.from(document.querySelectorAll('#sidebar-nav nav button'));
            return buttons.map((btn) => (btn.textContent || '').replace(/\s+/g, ' ').trim());
        });

        const permittedRoutes = CANONICAL_TOP_LEVEL_ROUTES.filter((route) =>
            permittedSidebarLabels.some((label) => label.includes(route.label))
        );

        expect(
            permittedRoutes.length,
            'Authenticated user should have at least one permitted top-level route in #sidebar-nav'
        ).toBeGreaterThan(0);

        for (const route of permittedRoutes) {
            await page.evaluate((hashId) => {
                window.location.hash = `#${hashId}`;
            }, route.id);

            // Wait for header title to sync with the selected route
            await expect(page.locator('header h2')).toContainText(route.label, {
                timeout: 15_000,
            });
            await waitForMainContentSettled(page);

            const mainText = (await page.locator('main').innerText()).trim();
            expect(
                mainText.length,
                `Route #${route.id} (${route.label}) should render non-empty content`
            ).toBeGreaterThan(0);

            await assertNoErrorModal(page, `#${route.id}`);

            // Sweep sub-hub tabs when visiting any of the 6 hub modules
            if (SUB_HUB_ROUTE_IDS.has(route.id)) {
                const tabButtons = page.locator('main [role="tablist"] [role="tab"]');
                const tabCount = await tabButtons.count();

                for (let idx = 0; idx < tabCount; idx++) {
                    const tabBtn = tabButtons.nth(idx);
                    if (!(await tabBtn.isVisible())) {
                        continue;
                    }

                    const tabLabel = ((await tabBtn.innerText()) || `tab-${idx}`).trim();
                    const isSelected = await tabBtn.getAttribute('aria-selected');
                    if (isSelected !== 'true') {
                        await tabBtn.click();
                        await expect(tabBtn).toHaveAttribute('aria-selected', 'true', {
                            timeout: 10_000,
                        });
                    }

                    await waitForMainContentSettled(page);

                    const activePanelText = (await page.locator('main').innerText()).trim();
                    expect(
                        activePanelText.length,
                        `Sub-hub #${route.id} tab "${tabLabel}" should render non-empty content`
                    ).toBeGreaterThan(0);

                    await assertNoErrorModal(page, `#${route.id} -> ${tabLabel}`);
                }
            }
        }

        expect(
            serverErrors,
            `Encountered 5xx API responses during navigation smoke: ${serverErrors.join('; ')}`
        ).toEqual([]);
        expect(
            pageErrors,
            `Encountered uncaught pageerrors during navigation smoke: ${pageErrors.join('; ')}`
        ).toEqual([]);
    });
});
