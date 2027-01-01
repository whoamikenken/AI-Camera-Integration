import AxeBuilder from '@axe-core/playwright';
import {
    test as authTest,
    expect,
    ProdSafetyViolationError,
    assertProdSafeOperation,
    validateProdRequest,
    redactSensitive,
    safeLog,
    getAuthTokenFromStorageState,
    buildAuthHeaders,
    PROD_AUTH_STORAGE_PATH,
    PROD_CANARY_AUTH_STORAGE_PATH,
    DEV_AUTH_STORAGE_PATHS,
} from './auth.fixture.mjs';

const DEFAULT_WCAG_TAGS = ['wcag2a', 'wcag2aa'];

/**
 * Run an axe-core WCAG accessibility scan on the current page.
 */
export async function runA11yScan(page, options = {}) {
    const {
        tags = DEFAULT_WCAG_TAGS,
        include = null,
        exclude = [],
        disableRules = [],
    } = options;

    let builder = new AxeBuilder({ page }).withTags(tags);

    if (include) {
        const selectors = Array.isArray(include) ? include : [include];
        for (const selector of selectors) {
            builder = builder.include(selector);
        }
    }

    for (const selector of exclude) {
        builder = builder.exclude(selector);
    }

    if (disableRules.length > 0) {
        builder = builder.disableRules(disableRules);
    }

    const results = await builder.analyze();
    const seriousOrCritical = results.violations.filter((v) =>
        ['critical', 'serious'].includes(v.impact)
    );

    return {
        results,
        violations: results.violations,
        seriousOrCritical,
    };
}

function clamp01(value) {
    return Math.min(1, Math.max(0, value));
}

function srgbChannelToLinear(c) {
    return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
}

function oklabToLinearSrgb(L, a, b) {
    const l_ = L + 0.3963377774 * a + 0.2158037573 * b;
    const m_ = L - 0.1055613458 * a - 0.0638541728 * b;
    const s_ = L - 0.0894841775 * a - 1.291485548 * b;

    const l = l_ * l_ * l_;
    const m = m_ * m_ * m_;
    const s = s_ * s_ * s_;

    return [
        clamp01(+4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s),
        clamp01(-1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s),
        clamp01(-0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s),
    ];
}

/**
 * Parse CSS rgb()/rgba()/oklab()/oklch() strings into WCAG relative luminance.
 */
export function relativeLuminanceFromCssColor(cssColor) {
    if (!cssColor || typeof cssColor !== 'string') {
        return null;
    }

    const normalized = cssColor.trim().toLowerCase();

    const rgbMatch = normalized.match(
        /^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:\s*[,/]\s*([\d.%]+))?\s*\)$/
    );
    if (rgbMatch) {
        const r = srgbChannelToLinear(Number(rgbMatch[1]) / 255);
        const g = srgbChannelToLinear(Number(rgbMatch[2]) / 255);
        const b = srgbChannelToLinear(Number(rgbMatch[3]) / 255);
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    }

    const oklchMatch = normalized.match(
        /^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)(deg|rad|turn)?(?:\s*\/\s*[\d.%]+)?\s*\)$/
    );
    if (oklchMatch) {
        const L = oklchMatch[2] === '%' ? Number(oklchMatch[1]) / 100 : Number(oklchMatch[1]);
        const C = Number(oklchMatch[3]);
        const rawH = Number(oklchMatch[4]);
        const unit = oklchMatch[5] || 'deg';
        const rad =
            unit === 'rad'
                ? rawH
                : unit === 'turn'
                  ? rawH * 2 * Math.PI
                  : (rawH * Math.PI) / 180;
        const [r, g, b] = oklabToLinearSrgb(L, C * Math.cos(rad), C * Math.sin(rad));
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    }

    const oklabMatch = normalized.match(
        /^oklab\(\s*([\d.]+)(%?)\s+([-+]?[\d.]+)\s+([-+]?[\d.]+)(?:\s*\/\s*[\d.%]+)?\s*\)$/
    );
    if (oklabMatch) {
        const L = oklabMatch[2] === '%' ? Number(oklabMatch[1]) / 100 : Number(oklabMatch[1]);
        const a = Number(oklabMatch[3]);
        const bComp = Number(oklabMatch[4]);
        const [r, g, b] = oklabToLinearSrgb(L, a, bComp);
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    }

    return null;
}

export function contrastRatio(foregroundCss, backgroundCss) {
    const l1 = relativeLuminanceFromCssColor(foregroundCss);
    const l2 = relativeLuminanceFromCssColor(backgroundCss);
    if (l1 === null || l2 === null) {
        return null;
    }
    const lighter = Math.max(l1, l2);
    const darker = Math.min(l1, l2);
    return (lighter + 0.05) / (darker + 0.05);
}

export async function getThemeState(page) {
    return page.evaluate(() => {
        const root = document.documentElement;
        return {
            hasDarkClass: root.classList.contains('dark'),
            dataTheme: root.getAttribute('data-theme'),
            dataThemeMode: root.getAttribute('data-theme-mode'),
            colorScheme: root.style.colorScheme,
            storedMode: window.localStorage.getItem('camera_hub_theme'),
        };
    });
}

export async function setThemeMode(page, mode) {
    const option = page.getByTestId(`theme-option-${mode}`);
    await option.click();
}

/**
 * Wait for a SweetAlert2 modal, trigger confirm/cancel/dismiss, and wait for full detachment.
 */
export async function waitForSwal(page, { action = 'confirm', timeout = 10_000 } = {}) {
    const popup = page.locator('.swal2-popup').first();
    await popup.waitFor({ state: 'visible', timeout });

    if (action === 'confirm') {
        await page.locator('.swal2-confirm').first().click();
    } else if (action === 'cancel') {
        await page.locator('.swal2-cancel').first().click();
    } else {
        await page.keyboard.press('Escape');
    }

    await page.locator('.swal2-container').waitFor({ state: 'detached', timeout }).catch(() => {});
    await page
        .waitForFunction(() => !document.body.classList.contains('swal2-shown'), null, { timeout })
        .catch(() => {});
}

/**
 * Wait for busy markers and skeleton loaders to settle without using forbidden `networkidle`.
 */
export async function waitForSkeletonsHidden(page, timeout = 15_000) {
    await page
        .waitForFunction(
            () => {
                const busy = document.querySelectorAll('[aria-busy="true"]').length;
                const skeletons = document.querySelectorAll('.animate-pulse').length;
                return busy === 0 && skeletons === 0;
            },
            null,
            { timeout }
        )
        .catch(() => {});
}

/**
 * Fill a debounced search input and wait for the matching GET response.
 */
export async function fillAndWaitForSearch(page, locator, term, apiPathRegex, timeout = 12_000) {
    const responsePromise = page.waitForResponse(
        (res) => res.request().method() === 'GET' && apiPathRegex.test(res.url()),
        { timeout }
    );
    await locator.fill(term);
    return responsePromise;
}

/**
 * Stub window.print so headless Chromium print triggers never block execution.
 */
export async function stubWindowPrint(page) {
    await page.addInitScript(() => {
        window.__printCalls = 0;
        window.print = () => {
            window.__printCalls += 1;
        };
    });
}

export const test = authTest.extend({
    a11y: async ({ page }, use) => {
        await use({
            scan: (options) => runA11yScan(page, options),
        });
    },

    theme: async ({ page }, use) => {
        await use({
            getState: () => getThemeState(page),
            setMode: (mode) => setThemeMode(page, mode),
            contrastRatio,
            relativeLuminanceFromCssColor,
        });
    },
});

export {
    expect,
    ProdSafetyViolationError,
    assertProdSafeOperation,
    validateProdRequest,
    redactSensitive,
    safeLog,
    getAuthTokenFromStorageState,
    buildAuthHeaders,
    PROD_AUTH_STORAGE_PATH,
    PROD_CANARY_AUTH_STORAGE_PATH,
    DEV_AUTH_STORAGE_PATHS,
};
