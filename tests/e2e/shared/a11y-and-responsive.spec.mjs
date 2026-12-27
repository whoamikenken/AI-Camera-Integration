import { test, expect } from '../fixtures/a11y-theme.fixture.mjs';

const KEY_AUTH_VIEWS = [
    { id: 'live', label: 'Live Telemetry' },
    { id: 'attendance', label: 'Attendance Engine' },
    { id: 'employees', label: 'Employee Directory' },
    { id: 'logs', label: 'Access Audit Logs' },
];

function formatViolations(violations) {
    return violations
        .map((v) => `${v.impact?.toUpperCase()} [${v.id}]: ${v.help} (${v.nodes.length} node(s))`)
        .join('\n');
}

async function assertNoHorizontalOverflow(page, label) {
    const metrics = await page.evaluate(() => ({
        scrollWidth: document.documentElement.scrollWidth,
        clientWidth: document.documentElement.clientWidth,
    }));
    expect(
        metrics.scrollWidth,
        `Horizontal overflow detected on ${label}: scrollWidth=${metrics.scrollWidth} > clientWidth=${metrics.clientWidth}`
    ).toBeLessThanOrEqual(metrics.clientWidth);
}

test.describe('Shared Read-Only: WCAG 2.1 AA Accessibility & Responsive Layout', () => {
    test.describe('Unauthenticated LoginPage WCAG & Overflow', () => {
        test.use({ storageState: { cookies: [], origins: [] } });

        for (const viewport of [
            { name: 'desktop', width: 1440, height: 900 },
            { name: 'mobile', width: 390, height: 844 },
        ]) {
            test(`LoginPage passes WCAG 2.1 AA with zero horizontal overflow at ${viewport.name} (${viewport.width}x${viewport.height})`, async ({
                page,
                a11y,
            }) => {
                await page.setViewportSize({ width: viewport.width, height: viewport.height });
                await page.goto('/', { waitUntil: 'domcontentloaded' });
                await expect(page.locator('#email')).toBeVisible({ timeout: 15_000 });
                await expect(page.getByTestId('theme-switcher')).toBeVisible();

                await assertNoHorizontalOverflow(page, `LoginPage (${viewport.name})`);

                const { seriousOrCritical } = await a11y.scan({
                    tags: ['wcag2a', 'wcag2aa'],
                });
                expect(
                    seriousOrCritical,
                    `WCAG critical/serious violations on LoginPage (${viewport.name}):\n${formatViolations(seriousOrCritical)}`
                ).toEqual([]);
            });
        }
    });

    test('key authenticated views pass WCAG 2.1 AA and have zero horizontal overflow', async ({
        page,
        a11y,
    }) => {
        test.setTimeout(90_000);

        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#sidebar-nav')).toBeAttached({ timeout: 15_000 });

        const permittedLabels = await page.evaluate(() =>
            Array.from(document.querySelectorAll('#sidebar-nav nav button')).map((b) =>
                (b.textContent || '').replace(/\s+/g, ' ').trim()
            )
        );

        const targetViews = KEY_AUTH_VIEWS.filter((v) =>
            permittedLabels.some((label) => label.includes(v.label))
        );
        expect(targetViews.length).toBeGreaterThan(0);

        const vp = page.viewportSize() || { width: 1440, height: 900 };

        for (const view of targetViews) {
            await page.evaluate((id) => {
                window.location.hash = `#${id}`;
            }, view.id);
            await expect(page.locator('header h2')).toContainText(view.label, { timeout: 15_000 });

            await page
                .waitForFunction(
                    () => {
                        const main = document.querySelector('main');
                        return (
                            Boolean(main) &&
                            (main.innerText || '').trim().length > 0 &&
                            main.querySelectorAll('[aria-busy="true"]').length === 0
                        );
                    },
                    null,
                    { timeout: 10_000 }
                )
                .catch(() => {});

            await assertNoHorizontalOverflow(page, `#${view.id} (${vp.width}x${vp.height})`);

            const { seriousOrCritical } = await a11y.scan({
                tags: ['wcag2a', 'wcag2aa'],
            });
            expect(
                seriousOrCritical,
                `WCAG critical/serious violations on #${view.id} (${vp.width}x${vp.height}):\n${formatViolations(seriousOrCritical)}`
            ).toEqual([]);
        }
    });

    test('mobile sidebar drawer toggles aria-expanded and dismisses on Escape', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/#live', { waitUntil: 'domcontentloaded' });

        const trigger = page.locator('button[aria-controls="sidebar-nav"]');
        const sidebar = page.locator('#sidebar-nav');

        await expect(trigger).toBeVisible({ timeout: 15_000 });
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
        await expect(sidebar).toHaveClass(/-translate-x-full/);

        await trigger.click();
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        await expect(sidebar).toHaveClass(/translate-x-0/);
        await expect(sidebar).not.toHaveClass(/-translate-x-full/);

        await page.keyboard.press('Escape');
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
        await expect(sidebar).toHaveClass(/-translate-x-full/);
    });

    test('respects reducedMotion: reduce with motion-reduce:animate-none', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('main')).toBeVisible({ timeout: 15_000 });

        const animatedAudit = await page.evaluate(() => {
            const candidates = Array.from(
                document.querySelectorAll('.animate-pulse, .animate-ping, .animate-spin')
            );
            return candidates.map((el) => {
                const style = window.getComputedStyle(el);
                return {
                    className: String(el.className || ''),
                    hasMotionReduce: el.classList.contains('motion-reduce:animate-none'),
                    animationName: style.animationName,
                };
            });
        });

        for (const item of animatedAudit) {
            expect(
                item.hasMotionReduce,
                `Animated element missing motion-reduce:animate-none: ${item.className}`
            ).toBe(true);
            expect(
                item.animationName,
                `Animated element should compute animationName "none" under reducedMotion: reduce (${item.className})`
            ).toBe('none');
        }
    });
});
