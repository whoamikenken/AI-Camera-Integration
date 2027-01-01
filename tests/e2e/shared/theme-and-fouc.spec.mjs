import {
    test,
    expect,
    contrastRatio,
    relativeLuminanceFromCssColor,
} from '../fixtures/a11y-theme.fixture.mjs';

test.describe('Shared Read-Only: Theme System, Pre-Paint FOUC & SweetAlert2', () => {
    test.describe('Unauthenticated LoginPage Pre-Paint FOUC, Switcher & SweetAlert2', () => {
        test.use({ storageState: { cookies: [], origins: [] } });

        test('prevents pre-paint FOUC, switches Light/Dark/System, swaps logo SVG & themes SweetAlert2', async ({
            page,
            theme,
        }) => {
            await page.emulateMedia({ colorScheme: 'light' });
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            await expect(page.getByTestId('theme-switcher')).toBeVisible({ timeout: 15_000 });

            // 1. Seed dark preference and delay /build/assets/*.js to verify pre-paint script before Vue mounts
            await page.evaluate(() => {
                window.localStorage.setItem('camera_hub_theme', 'dark');
            });

            let delayAssets = true;
            const assetDelayHandler = async (route) => {
                if (delayAssets) {
                    await new Promise((resolve) => setTimeout(resolve, 350));
                }
                await route.continue().catch(() => {});
            };
            await page.route('**/build/assets/*.js', assetDelayHandler);

            await page.reload({ waitUntil: 'commit' });
            await page.waitForFunction(
                () => Boolean(document.body) && document.styleSheets.length > 0,
                null,
                { timeout: 15_000 }
            );

            const prePaint = await page.evaluate(() => {
                const root = document.documentElement;
                return {
                    hasDarkClass: root.classList.contains('dark'),
                    dataTheme: root.getAttribute('data-theme'),
                    dataThemeMode: root.getAttribute('data-theme-mode'),
                    colorScheme: root.style.colorScheme,
                    bodyBg: window.getComputedStyle(document.body).backgroundColor,
                    appMounted: (document.getElementById('app')?.children.length || 0) > 0,
                };
            });

            delayAssets = false;
            await page.unroute('**/build/assets/*.js', assetDelayHandler).catch(() => {});

            expect(prePaint.hasDarkClass, 'Pre-paint script must apply .dark before Vue mounts').toBe(true);
            expect(prePaint.dataTheme).toBe('dark');
            expect(prePaint.dataThemeMode).toBe('dark');
            expect(prePaint.colorScheme).toBe('dark');
            const prePaintLum = relativeLuminanceFromCssColor(prePaint.bodyBg);
            expect(prePaintLum, `Pre-paint body bg (${prePaint.bodyBg}) should be dark`).not.toBeNull();
            expect(prePaintLum).toBeLessThan(0.15);

            // Wait for Vue LoginPage to finish mounting
            await expect(page.getByTestId('theme-option-dark')).toHaveAttribute('aria-checked', 'true', {
                timeout: 15_000,
            });

            // 2. Capture Dark mode logo & computed contrast
            const darkMetrics = await page.evaluate(() => {
                const img = document.querySelector('img[alt*="Pinnacle"]');
                const h1 = document.querySelector('h1');
                return {
                    logoSrc: img?.getAttribute('src') || '',
                    bodyBg: window.getComputedStyle(document.body).backgroundColor,
                    headingColor: h1 ? window.getComputedStyle(h1).color : '',
                };
            });
            expect(darkMetrics.logoSrc).toBeTruthy();
            const darkContrast = contrastRatio(darkMetrics.headingColor, darkMetrics.bodyBg);
            expect(darkContrast, 'Dark mode heading/body contrast ratio should meet WCAG AA').toBeGreaterThanOrEqual(4.5);

            // 3. SweetAlert2 theming in Dark mode (read-only: cancel without submitting)
            await page.getByRole('button', { name: /Forgot password/i }).click();
            await expect(page.locator('.swal2-popup')).toBeVisible({ timeout: 10_000 });
            const swalDark = await page.evaluate(() => {
                const popup = document.querySelector('.swal2-popup');
                const title = document.querySelector('.swal2-title');
                return {
                    bg: popup ? window.getComputedStyle(popup).backgroundColor : '',
                    titleColor: title ? window.getComputedStyle(title).color : '',
                };
            });
            expect(relativeLuminanceFromCssColor(swalDark.bg)).toBeLessThan(0.15);
            expect(relativeLuminanceFromCssColor(swalDark.titleColor)).toBeGreaterThan(0.6);
            await page.locator('.swal2-cancel').click({ force: true });
            await expect(page.locator('.swal2-popup')).toHaveCount(0);

            // 4. Switch to Light mode via ThemeSwitcher and verify persistence + logo swap + contrast
            await theme.setMode('light');
            await expect(page.getByTestId('theme-option-light')).toHaveAttribute('aria-checked', 'true');
            await page.waitForFunction(() => !document.documentElement.classList.contains('dark'));

            const lightState = await theme.getState();
            expect(lightState.hasDarkClass).toBe(false);
            expect(lightState.dataTheme).toBe('light');
            expect(lightState.dataThemeMode).toBe('light');
            expect(lightState.colorScheme).toBe('light');
            expect(lightState.storedMode).toBe('light');

            const lightMetrics = await page.evaluate(() => {
                const img = document.querySelector('img[alt*="Pinnacle"]');
                const h1 = document.querySelector('h1');
                return {
                    logoSrc: img?.getAttribute('src') || '',
                    bodyBg: window.getComputedStyle(document.body).backgroundColor,
                    headingColor: h1 ? window.getComputedStyle(h1).color : '',
                };
            });
            expect(lightMetrics.logoSrc).toBeTruthy();
            expect(
                lightMetrics.logoSrc,
                'Pinnacle logo SVG should swap between light and dark modes'
            ).not.toBe(darkMetrics.logoSrc);
            expect(relativeLuminanceFromCssColor(lightMetrics.bodyBg)).toBeGreaterThan(0.8);
            const lightContrast = contrastRatio(lightMetrics.headingColor, lightMetrics.bodyBg);
            expect(lightContrast, 'Light mode heading/body contrast ratio should meet WCAG AA').toBeGreaterThanOrEqual(4.5);

            // 5. SweetAlert2 theming in Light mode (read-only: cancel without submitting)
            await page.getByRole('button', { name: /Forgot password/i }).click();
            await expect(page.locator('.swal2-popup')).toBeVisible({ timeout: 10_000 });
            const swalLight = await page.evaluate(() => {
                const popup = document.querySelector('.swal2-popup');
                const title = document.querySelector('.swal2-title');
                return {
                    bg: popup ? window.getComputedStyle(popup).backgroundColor : '',
                    titleColor: title ? window.getComputedStyle(title).color : '',
                };
            });
            expect(relativeLuminanceFromCssColor(swalLight.bg)).toBeGreaterThan(0.8);
            expect(relativeLuminanceFromCssColor(swalLight.titleColor)).toBeLessThan(0.25);
            await page.locator('.swal2-cancel').click({ force: true });
            await expect(page.locator('.swal2-popup')).toHaveCount(0);

            // 6. Keyboard ArrowRight navigation on ThemeSwitcher: Light -> Dark -> System
            const lightOption = page.getByTestId('theme-option-light');
            await lightOption.focus();
            await page.keyboard.press('ArrowRight');
            await expect(page.getByTestId('theme-option-dark')).toBeFocused();
            expect((await theme.getState()).dataThemeMode).toBe('dark');

            await page.keyboard.press('ArrowRight');
            await expect(page.getByTestId('theme-option-system')).toBeFocused();
            expect((await theme.getState()).dataThemeMode).toBe('system');
            expect((await theme.getState()).storedMode).toBe('system');

            // 7. System mode dynamically tracks prefers-color-scheme via emulateMedia
            await page.emulateMedia({ colorScheme: 'dark' });
            await page.waitForFunction(() => document.documentElement.classList.contains('dark'));
            expect((await theme.getState()).dataTheme).toBe('dark');

            await page.emulateMedia({ colorScheme: 'light' });
            await page.waitForFunction(() => !document.documentElement.classList.contains('dark'));
            expect((await theme.getState()).dataTheme).toBe('light');
        });
    });

    test('authenticated shell swaps sidebar Pinnacle logo and maintains accessible header contrast', async ({
        page,
        theme,
    }) => {
        await page.goto('/#live', { waitUntil: 'domcontentloaded' });
        await expect(page.getByTestId('theme-switcher')).toBeVisible({ timeout: 15_000 });

        await theme.setMode('light');
        await page.waitForFunction(() => !document.documentElement.classList.contains('dark'));
        const lightLogo = await page.evaluate(
            () => document.querySelector('#sidebar-nav img[alt*="Pinnacle"]')?.getAttribute('src') || ''
        );

        await theme.setMode('dark');
        await page.waitForFunction(() => document.documentElement.classList.contains('dark'));
        const darkLogo = await page.evaluate(
            () => document.querySelector('#sidebar-nav img[alt*="Pinnacle"]')?.getAttribute('src') || ''
        );

        expect(lightLogo).toBeTruthy();
        expect(darkLogo).toBeTruthy();
        expect(darkLogo).not.toBe(lightLogo);

        const darkShellColors = await page.evaluate(() => {
            const shell = document.querySelector('#sidebar-nav')?.parentElement;
            const h2 = document.querySelector('header h2');
            return {
                shellBg: shell ? window.getComputedStyle(shell).backgroundColor : '',
                h2Color: h2 ? window.getComputedStyle(h2).color : '',
            };
        });
        expect(relativeLuminanceFromCssColor(darkShellColors.shellBg)).toBeLessThan(0.15);
        expect(contrastRatio(darkShellColors.h2Color, darkShellColors.shellBg)).toBeGreaterThanOrEqual(4.5);

        // Restore system mode so subsequent tests start cleanly
        await theme.setMode('system');
    });
});
