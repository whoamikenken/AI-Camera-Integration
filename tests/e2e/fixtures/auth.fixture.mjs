import fs from 'node:fs';
import path from 'node:path';
import {
    test as prodSafetyTest,
    expect,
    ProdSafetyViolationError,
    assertProdSafeOperation,
    validateProdRequest,
} from './prod-safety.fixture.mjs';

export const PROD_AUTH_STORAGE_PATH = path.resolve(process.cwd(), 'tests/e2e/.auth/prod-user.json');
export const PROD_CANARY_AUTH_STORAGE_PATH = path.resolve(
    process.cwd(),
    'tests/e2e/.auth/prod-canary-user.json'
);

export const DEV_AUTH_STORAGE_PATHS = {
    admin: path.resolve(process.cwd(), 'tests/e2e/.auth/dev-admin.json'),
    hr: path.resolve(process.cwd(), 'tests/e2e/.auth/dev-hr.json'),
    security: path.resolve(process.cwd(), 'tests/e2e/.auth/dev-security.json'),
    employee: path.resolve(process.cwd(), 'tests/e2e/.auth/dev-employee.json'),
};

const SENSITIVE_ENV_KEYS = [
    'E2E_PROD_PASSWORD',
    'E2E_PROD_CANARY_PASSWORD',
    'E2E_DEV_PASSWORD',
];

/**
 * Redact Bearer tokens, Sanctum tokens, passwords, and configured E2E secret
 * values before logging or attaching diagnostic output.
 */
export function redactSensitive(input) {
    if (input === null || input === undefined) {
        return input;
    }

    if (typeof input === 'string') {
        let output = input
            .replace(/Bearer\s+[A-Za-z0-9._|~-]+/gi, 'Bearer [REDACTED]')
            .replace(/(auth_token["']?\s*[:=]\s*["']?)([^"'\s,}]+)/gi, '$1[REDACTED]')
            .replace(/(password["']?\s*[:=]\s*["']?)([^"'\s,}]+)/gi, '$1[REDACTED]');

        for (const envKey of SENSITIVE_ENV_KEYS) {
            const secret = process.env[envKey];
            if (secret && secret.length >= 3) {
                output = output.split(secret).join('[REDACTED]');
            }
        }
        return output;
    }

    if (Array.isArray(input)) {
        return input.map((item) => redactSensitive(item));
    }

    if (typeof input === 'object') {
        const sanitized = {};
        for (const [key, value] of Object.entries(input)) {
            if (/password|token|authorization|secret|cookie/i.test(key)) {
                sanitized[key] = '[REDACTED]';
            } else {
                sanitized[key] = redactSensitive(value);
            }
        }
        return sanitized;
    }

    return input;
}

export function safeLog(...args) {
    console.log(...args.map((arg) => redactSensitive(arg)));
}

/**
 * Read the persisted Sanctum Bearer token (if present) from a Playwright
 * storageState JSON file without logging or mutating it.
 */
export function getAuthTokenFromStorageState(storageStatePath = PROD_AUTH_STORAGE_PATH) {
    if (!fs.existsSync(storageStatePath)) {
        return null;
    }

    try {
        const parsed = JSON.parse(fs.readFileSync(storageStatePath, 'utf8'));
        for (const originEntry of parsed.origins || []) {
            for (const item of originEntry.localStorage || []) {
                if (item.name === 'auth_token' && item.value) {
                    return item.value;
                }
            }
        }
    } catch {
        return null;
    }

    return null;
}

export function buildAuthHeaders(storageStatePath = PROD_AUTH_STORAGE_PATH) {
    const token = getAuthTokenFromStorageState(storageStatePath);
    const headers = {
        Accept: 'application/json',
    };
    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }
    return headers;
}

export const test = prodSafetyTest.extend({
    authHelpers: async ({ page }, use) => {
        await use({
            redactSensitive,
            safeLog,
            getTokenFromStorageState: getAuthTokenFromStorageState,
            getAuthHeaders: buildAuthHeaders,
            async getPageAuthState() {
                return page.evaluate(() => ({
                    hasToken: Boolean(window.localStorage.getItem('auth_token')),
                    hasUser: Boolean(window.localStorage.getItem('auth_user')),
                    roles: (() => {
                        try {
                            return JSON.parse(window.localStorage.getItem('auth_roles') || '[]');
                        } catch {
                            return [];
                        }
                    })(),
                    permissions: (() => {
                        try {
                            return JSON.parse(window.localStorage.getItem('auth_permissions') || '[]');
                        } catch {
                            return [];
                        }
                    })(),
                }));
            },
        });
    },

    apiRequestAs: async ({ playwright, baseURL }, use) => {
        const contexts = [];
        await use(async (role = 'admin') => {
            const storagePath = DEV_AUTH_STORAGE_PATHS[role] || PROD_AUTH_STORAGE_PATH;
            const headers = buildAuthHeaders(storagePath);
            const ctx = await playwright.request.newContext({
                baseURL,
                extraHTTPHeaders: headers,
            });
            contexts.push(ctx);
            return ctx;
        });
        for (const ctx of contexts) {
            await ctx.dispose();
        }
    },

    adminPage: async ({ browser }, use) => {
        const context = await browser.newContext({
            storageState: DEV_AUTH_STORAGE_PATHS.admin,
            viewport: { width: 1440, height: 900 },
            reducedMotion: 'reduce',
        });
        await context.route(/philyra\.cloud/i, (route) => route.abort('blockedbyclient'));
        const page = await context.newPage();
        await use(page);
        await context.close();
    },

    hrPage: async ({ browser }, use) => {
        const context = await browser.newContext({
            storageState: DEV_AUTH_STORAGE_PATHS.hr,
            viewport: { width: 1440, height: 900 },
            reducedMotion: 'reduce',
        });
        await context.route(/philyra\.cloud/i, (route) => route.abort('blockedbyclient'));
        const page = await context.newPage();
        await use(page);
        await context.close();
    },

    securityPage: async ({ browser }, use) => {
        const context = await browser.newContext({
            storageState: DEV_AUTH_STORAGE_PATHS.security,
            viewport: { width: 1440, height: 900 },
            reducedMotion: 'reduce',
        });
        await context.route(/philyra\.cloud/i, (route) => route.abort('blockedbyclient'));
        const page = await context.newPage();
        await use(page);
        await context.close();
    },

    employeePage: async ({ browser }, use) => {
        const context = await browser.newContext({
            storageState: DEV_AUTH_STORAGE_PATHS.employee,
            viewport: { width: 1440, height: 900 },
            reducedMotion: 'reduce',
        });
        await context.route(/philyra\.cloud/i, (route) => route.abort('blockedbyclient'));
        const page = await context.newPage();
        await use(page);
        await context.close();
    },
});

export { expect, ProdSafetyViolationError, assertProdSafeOperation, validateProdRequest };
