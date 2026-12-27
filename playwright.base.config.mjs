import { defineConfig } from '@playwright/test';

export const basePlaywrightConfig = {
    testDir: './tests/e2e',
    forbidOnly: !!process.env.CI,
    timeout: 30_000,
    expect: {
        timeout: 10_000,
    },
    use: {
        actionTimeout: 15_000,
        navigationTimeout: 30_000,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
    },
};

export function createBaseConfig(overrides = {}) {
    return defineConfig({
        ...basePlaywrightConfig,
        ...overrides,
        expect: {
            ...basePlaywrightConfig.expect,
            ...(overrides.expect || {}),
        },
        use: {
            ...basePlaywrightConfig.use,
            ...(overrides.use || {}),
        },
    });
}

export default defineConfig(basePlaywrightConfig);
