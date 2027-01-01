import fs from 'node:fs';
import path from 'node:path';

export const DEFAULT_PROD_BASE_URL = 'https://camera-dev.8gategames.com';
export const DEFAULT_PROD_ALLOWED_HOSTS = ['camera-dev.8gategames.com'];
export const DEFAULT_API_LATENCY_BUDGET_MS = 1500;

const BLOCKED_LOCAL_HOSTS = new Set([
    'localhost',
    '127.0.0.1',
    '::1',
    '[::1]',
    '0.0.0.0',
]);

/**
 * Parse a simple KEY=VALUE .env file without external dependencies.
 * Existing process.env values are never overwritten.
 */
export function loadE2eEnvFile(target = process.env.E2E_TARGET || 'prod', cwd = process.cwd()) {
    const fileName = target === 'dev' ? '.env.playwright.dev' : '.env.playwright.prod';
    const fullPath = path.resolve(cwd, fileName);

    if (!fs.existsSync(fullPath)) {
        return { loaded: false, path: fullPath };
    }

    const content = fs.readFileSync(fullPath, 'utf8');
    for (const rawLine of content.split(/\r?\n/)) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) {
            continue;
        }
        const eqIdx = line.indexOf('=');
        if (eqIdx === -1) {
            continue;
        }
        const key = line.slice(0, eqIdx).trim();
        let value = line.slice(eqIdx + 1).trim();

        if (
            (value.startsWith('"') && value.endsWith('"')) ||
            (value.startsWith("'") && value.endsWith("'"))
        ) {
            value = value.slice(1, -1);
        }

        if (key && process.env[key] === undefined) {
            process.env[key] = value;
        }
    }

    return { loaded: true, path: fullPath };
}

export function getAllowedProdHosts(rawOverride = process.env.E2E_PROD_ALLOWED_HOSTS) {
    if (!rawOverride || !rawOverride.trim()) {
        return [...DEFAULT_PROD_ALLOWED_HOSTS];
    }

    const hosts = rawOverride
        .split(',')
        .map((host) => host.trim().toLowerCase())
        .filter(Boolean);

    if (hosts.length === 0) {
        return [...DEFAULT_PROD_ALLOWED_HOSTS];
    }

    for (const host of hosts) {
        if (BLOCKED_LOCAL_HOSTS.has(host) || host.endsWith('.local') || host.endsWith('.localhost')) {
            throw new Error(
                `[E2E Prod Config Error] Refusing local/loopback host "${host}" in E2E_PROD_ALLOWED_HOSTS.`
            );
        }
    }

    return hosts;
}

/**
 * Strictly validate that a production base URL uses HTTPS and matches the
 * explicit allowlist (rejecting http://, localhost, 127.0.0.1, or typos such as
 * camera-dev8gategames.com).
 */
export function validateProdBaseUrl(rawUrl, allowedHosts = getAllowedProdHosts()) {
    if (!rawUrl || typeof rawUrl !== 'string' || !rawUrl.trim()) {
        throw new Error(
            '[E2E Prod Config Error] E2E_BASE_URL must be set to an allowlisted HTTPS production URL (e.g., https://camera-dev.8gategames.com).'
        );
    }

    let parsed;
    try {
        parsed = new URL(rawUrl.trim());
    } catch {
        throw new Error(
            `[E2E Prod Config Error] Invalid E2E_BASE_URL "${rawUrl}". Expected a valid HTTPS URL such as ${DEFAULT_PROD_BASE_URL}.`
        );
    }

    const hostname = parsed.hostname.toLowerCase();

    if (parsed.protocol !== 'https:') {
        throw new Error(
            `[E2E Prod Config Error] E2E_BASE_URL "${rawUrl}" must use https:// protocol (received "${parsed.protocol}").`
        );
    }

    if (
        BLOCKED_LOCAL_HOSTS.has(hostname) ||
        hostname.endsWith('.local') ||
        hostname.endsWith('.localhost')
    ) {
        throw new Error(
            `[E2E Prod Config Error] E2E_BASE_URL "${rawUrl}" points to a local/loopback host ("${hostname}"), which is forbidden for production runs.`
        );
    }

    if (!allowedHosts.includes(hostname)) {
        throw new Error(
            `[E2E Prod Config Error] Hostname "${hostname}" in E2E_BASE_URL "${rawUrl}" is not in the production allowlist [${allowedHosts.join(', ')}]. Verify the canonical domain (${DEFAULT_PROD_BASE_URL}).`
        );
    }

    return parsed.origin;
}

export function isProdTarget() {
    return (process.env.E2E_TARGET || '').trim().toLowerCase() === 'prod';
}

export function isProdCanaryEnabled() {
    return isProdTarget() && (process.env.E2E_PROD_CANARY || '').trim().toLowerCase() === 'true';
}

export function getE2eEnv(options = {}) {
    const target = (options.target || process.env.E2E_TARGET || 'dev').trim().toLowerCase();
    if (options.loadFile !== false) {
        loadE2eEnvFile(target);
    }

    const allowedProdHosts = getAllowedProdHosts();
    const rawBaseUrl =
        process.env.E2E_BASE_URL || (target === 'prod' ? DEFAULT_PROD_BASE_URL : 'http://127.0.0.1:8100');

    const baseUrl =
        target === 'prod' ? validateProdBaseUrl(rawBaseUrl, allowedProdHosts) : rawBaseUrl.replace(/\/+$/, '');

    const parsedBudget = Number.parseInt(process.env.E2E_PROD_API_LATENCY_BUDGET_MS || '', 10);

    return {
        target,
        isDev: target === 'dev',
        isProd: target === 'prod',
        baseUrl,
        baseURL: baseUrl,
        e2ePrefix: 'E2E-',
        allowedProdHosts,
        prodEmail: (process.env.E2E_PROD_EMAIL || '').trim(),
        prodPassword: process.env.E2E_PROD_PASSWORD || '',
        canaryEnabled: target === 'prod' && (process.env.E2E_PROD_CANARY || '').trim().toLowerCase() === 'true',
        canaryEmail: (process.env.E2E_PROD_CANARY_EMAIL || '').trim(),
        canaryPassword: process.env.E2E_PROD_CANARY_PASSWORD || '',
        apiLatencyBudgetMs: Number.isFinite(parsedBudget) && parsedBudget > 0 ? parsedBudget : DEFAULT_API_LATENCY_BUDGET_MS,
        devCredentials: {
            admin: {
                email: (process.env.E2E_DEV_ADMIN_EMAIL || 'admin@camera.hub').trim(),
                password: process.env.E2E_DEV_ADMIN_PASSWORD || 'password',
            },
            hr: {
                email: (process.env.E2E_DEV_HR_EMAIL || 'hr@camera.hub').trim(),
                password: process.env.E2E_DEV_HR_PASSWORD || 'password',
            },
            security: {
                email: (process.env.E2E_DEV_SECURITY_EMAIL || 'security@camera.hub').trim(),
                password: process.env.E2E_DEV_SECURITY_PASSWORD || 'password',
            },
            employee: {
                email: (process.env.E2E_DEV_EMPLOYEE_EMAIL || 'employee@camera.hub').trim(),
                password: process.env.E2E_DEV_EMPLOYEE_PASSWORD || 'password',
            },
        },
    };
}
