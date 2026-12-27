import { devices } from '@playwright/test';
import { createBaseConfig } from './playwright.base.config.mjs';
import {
    DEFAULT_PROD_BASE_URL,
    loadE2eEnvFile,
    validateProdBaseUrl,
} from './tests/e2e/fixtures/env.mjs';

loadE2eEnvFile('prod');

const target = (process.env.E2E_TARGET || '').trim().toLowerCase();
if (target !== 'prod') {
    throw new Error(
        `[E2E Prod Config Error] playwright.prod.config.mjs requires E2E_TARGET=prod (received "${process.env.E2E_TARGET ?? ''}").`
    );
}

const rawBaseUrl = process.env.E2E_BASE_URL || DEFAULT_PROD_BASE_URL;
const prodBaseUrl = validateProdBaseUrl(rawBaseUrl);
const canaryEnabled = (process.env.E2E_PROD_CANARY || '').trim().toLowerCase() === 'true';

const testIgnore = ['**/dev/**'];
if (!canaryEnabled) {
    testIgnore.push('**/prod/prod-canary.prod.spec.mjs');
}

export const PROD_STORAGE_STATE = 'tests/e2e/.auth/prod-user.json';

export default createBaseConfig({
    testDir: './tests/e2e',
    testIgnore,
    webServer: undefined,
    fullyParallel: false,
    workers: 1,
    retries: 1,
    timeout: 45_000,
    expect: {
        timeout: 10_000,
    },
    outputDir: 'test-results/prod/artifacts',
    reporter: [
        ['list'],
        ['html', { outputFolder: 'playwright-report/prod', open: 'never' }],
        ['junit', { outputFile: 'test-results/prod/junit.xml' }],
    ],
    use: {
        baseURL: prodBaseUrl,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        ignoreHTTPSErrors: false,
    },
    projects: [
        {
            name: 'prod-setup',
            testMatch: /setup\/auth\.prod\.setup\.mjs/,
            retries: 0,
        },
        {
            name: 'prod-chromium-desktop',
            testMatch: /(shared\/.*\.spec\.mjs|prod\/.*\.prod\.spec\.mjs)/,
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 900 },
                reducedMotion: 'reduce',
                storageState: PROD_STORAGE_STATE,
            },
            dependencies: ['prod-setup'],
        },
        {
            name: 'prod-chromium-mobile',
            testMatch: /(shared\/.*\.spec\.mjs|prod\/prod-smoke\.prod\.spec\.mjs)/,
            use: {
                ...devices['Pixel 7'],
                viewport: { width: 390, height: 844 },
                isMobile: true,
                hasTouch: true,
                reducedMotion: 'reduce',
                storageState: PROD_STORAGE_STATE,
            },
            dependencies: ['prod-setup'],
        },
    ],
});
