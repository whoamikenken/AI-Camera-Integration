import { devices } from '@playwright/test';
import { createBaseConfig } from './playwright.base.config.mjs';
import { getE2eEnv } from './tests/e2e/fixtures/env.mjs';

const env = getE2eEnv({ target: 'dev', loadFile: true });

if ((process.env.E2E_TARGET || 'dev').trim().toLowerCase() !== 'dev') {
    throw new Error(
        `[E2E Dev Config Error] playwright.dev.config.mjs requires E2E_TARGET=dev (received "${process.env.E2E_TARGET}").`
    );
}

const parsedBase = new URL(env.baseUrl);
const host = parsedBase.hostname.toLowerCase();
const isLocalHost = ['127.0.0.1', 'localhost', '::1', '[::1]'].includes(host);

if (!isLocalHost && process.env.E2E_ALLOW_REMOTE_DEV !== 'true') {
    throw new Error(
        `[E2E Dev Config Error] Refusing non-local E2E_BASE_URL "${env.baseUrl}" in Dev Playwright config. Use playwright.prod.config.mjs for production, or set E2E_ALLOW_REMOTE_DEV=true explicitly.`
    );
}

const port = parsedBase.port || '8100';
const skipWebServer = process.env.E2E_SKIP_WEBSERVER === 'true';

export default createBaseConfig({
    testDir: './tests/e2e',
    testIgnore: ['**/prod/**', '**/setup/auth.prod.setup.mjs'],
    fullyParallel: false,
    workers: process.env.CI ? 2 : 2,
    retries: process.env.CI ? 2 : 0,
    timeout: 45_000,
    expect: {
        timeout: 10_000,
    },
    outputDir: 'test-results/dev',
    reporter: [
        ['list'],
        ['html', { outputFolder: 'playwright-report/dev', open: 'never' }],
        ['junit', { outputFile: 'test-results/dev/junit.xml' }],
    ],
    use: {
        baseURL: env.baseUrl,
        actionTimeout: 15_000,
        navigationTimeout: 20_000,
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
        launchOptions: {
            args: [
                '--use-fake-ui-for-media-stream',
                '--use-fake-device-for-media-stream',
            ],
        },
    },
    webServer: skipWebServer
        ? undefined
        : {
              command: `bash scripts/e2e-dev-server.sh ${port}`,
              url: `${env.baseUrl}/api/settings/public`,
              // Never reuse: port 8000 is the live APP_ENV=local dev server (real MQTT gateway).
              reuseExistingServer: false,
              timeout: 120_000,
              env: {
                  ...process.env,
                  APP_ENV: 'testing',
                  CAMERA_GATEWAY_DRIVER: 'fake',
              },
          },
    projects: [
        {
            name: 'setup-dev',
            testMatch: /setup\/auth\.dev\.setup\.mjs/,
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 900 },
                reducedMotion: 'reduce',
            },
        },
        {
            name: 'dev-chromium-desktop',
            dependencies: ['setup-dev'],
            testMatch: [
                /shared\/.*\.spec\.mjs/,
                /dev\/(?!auth-negative-and-ratelimit).*\.dev\.spec\.mjs/,
            ],
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 900 },
                reducedMotion: 'reduce',
                storageState: 'tests/e2e/.auth/dev-admin.json',
            },
        },
        {
            name: 'dev-chromium-mobile',
            dependencies: ['setup-dev'],
            testMatch: /shared\/(navigation-smoke|theme-and-fouc|a11y-and-responsive)\.spec\.mjs/,
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 390, height: 844 },
                isMobile: true,
                hasTouch: true,
                reducedMotion: 'reduce',
                storageState: 'tests/e2e/.auth/dev-admin.json',
            },
        },
        {
            name: 'dev-unauthenticated',
            testMatch: /dev\/auth-negative-and-ratelimit\.dev\.spec\.mjs/,
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 900 },
                reducedMotion: 'reduce',
                storageState: { cookies: [], origins: [] },
            },
        },
    ],
});
