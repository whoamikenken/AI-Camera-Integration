import { test as base, expect } from '@playwright/test';
import { getE2eEnv, isProdCanaryEnabled, isProdTarget } from './env.mjs';

export const SAFE_READ_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);
export const CANARY_PREFIX = 'E2E-CANARY-';
export const CANARY_DATE = '2099-12-31';

export const HARDWARE_PROBE_GET_PATTERN =
    /^\/api\/devices\/[^/]+\/(sys-param|mqtt-param|search-camera-list|subscribe|device-info|search-person-num|handshake-data|flow-count|audit|stream-credentials)$/i;

export const PHILYRA_HOST_PATTERN = /(^|\.)philyra\.cloud$/i;
export const CANARY_HOLIDAY_COLLECTION_PATTERN = /^\/api\/holidays$/i;
export const CANARY_HOLIDAY_ITEM_PATTERN = /^\/api\/holidays\/\d+$/i;

export class ProdSafetyViolationError extends Error {
    constructor(message, details = {}) {
        super(message);
        this.name = 'ProdSafetyViolationError';
        this.details = details;
    }
}

function normalizePathname(pathname) {
    if (!pathname || pathname === '/') {
        return '/';
    }
    return pathname.replace(/\/+$/, '');
}

function parseJsonBody(postData) {
    if (postData === undefined || postData === null) {
        return null;
    }
    if (typeof postData === 'object' && !Buffer.isBuffer(postData)) {
        return postData;
    }
    const raw = Buffer.isBuffer(postData) ? postData.toString('utf8') : String(postData);
    if (!raw.trim()) {
        return null;
    }
    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

function validateCanaryHolidayPayload(payload) {
    if (!payload || typeof payload !== 'object') {
        return {
            valid: false,
            reason: 'Canary Holiday write requires a JSON body with E2E-CANARY- name, date 2099-12-31, and is_recurring: false',
        };
    }

    const name = typeof payload.name === 'string' ? payload.name : '';
    if (!name.startsWith(CANARY_PREFIX)) {
        return {
            valid: false,
            reason: `Canary Holiday name must start with "${CANARY_PREFIX}" (received "${name}")`,
        };
    }

    if (payload.date !== CANARY_DATE) {
        return {
            valid: false,
            reason: `Canary Holiday date must be "${CANARY_DATE}" (received "${payload.date}")`,
        };
    }

    if (payload.is_recurring !== false) {
        return {
            valid: false,
            reason: `Canary Holiday must set is_recurring: false (received ${JSON.stringify(payload.is_recurring)})`,
        };
    }

    return { valid: true, reason: null };
}

/**
 * Layer 2 fixture guard: throws ProdSafetyViolationError when E2E_TARGET=prod
 * unless E2E_PROD_CANARY=true and the operation targets the verified Holiday
 * canary payload (E2E-CANARY- prefix, date 2099-12-31, is_recurring: false).
 */
export function assertProdSafeOperation(operation = {}) {
    if (!isProdTarget()) {
        return true;
    }

    if (!isProdCanaryEnabled()) {
        throw new ProdSafetyViolationError(
            `[Prod Safety Violation] Refusing mutating operation on Prod while E2E_PROD_CANARY is disabled: ${JSON.stringify(operation)}`,
            { operation }
        );
    }

    const entity = String(operation.entity || '').trim().toLowerCase();
    if (entity !== 'holiday') {
        throw new ProdSafetyViolationError(
            `[Prod Safety Violation] Only the "holiday" canary entity is permitted on Prod (received "${operation.entity}")`,
            { operation }
        );
    }

    const payloadCheck = validateCanaryHolidayPayload({
        name: operation.name,
        date: operation.date,
        is_recurring: operation.is_recurring,
    });

    if (!payloadCheck.valid) {
        throw new ProdSafetyViolationError(
            `[Prod Safety Violation] ${payloadCheck.reason}`,
            { operation }
        );
    }

    return true;
}

/**
 * Shared request validator used by both Layer 2 (prodSafeApiRequest) and
 * Layer 3 (prodNetworkFirewall) so browser and Node API calls enforce the
 * exact same Prod safety rules.
 */
export function validateProdRequest({ method = 'GET', url, postData = null, prodOrigin = null } = {}) {
    if (!isProdTarget()) {
        return { allowed: true, reason: null };
    }

    const resolvedProdOrigin = new URL(prodOrigin || getE2eEnv({ target: 'prod' }).baseUrl).origin;
    const normalizedMethod = String(method || 'GET').trim().toUpperCase();

    let parsedUrl;
    try {
        parsedUrl = new URL(String(url), resolvedProdOrigin);
    } catch {
        return {
            allowed: false,
            reason: `Blocked malformed request URL "${url}" on Prod`,
        };
    }

    if (PHILYRA_HOST_PATTERN.test(parsedUrl.hostname)) {
        return {
            allowed: false,
            reason: `Blocked outbound edge camera domain request to "${parsedUrl.hostname}" (*.philyra.cloud)`,
        };
    }

    if (parsedUrl.origin !== resolvedProdOrigin) {
        return { allowed: true, reason: null };
    }

    const pathname = normalizePathname(parsedUrl.pathname);

    if (SAFE_READ_METHODS.has(normalizedMethod)) {
        if (normalizedMethod === 'GET' && HARDWARE_PROBE_GET_PATTERN.test(pathname)) {
            return {
                allowed: false,
                reason: `Blocked hardware-probing GET endpoint "${pathname}" on Prod`,
            };
        }
        return { allowed: true, reason: null };
    }

    if (pathname === '/api/auth/logout') {
        return {
            allowed: false,
            reason: 'Blocked /api/auth/logout on Prod to preserve shared storageState Sanctum token',
        };
    }

    if (pathname === '/api/holidays/sync-public') {
        return {
            allowed: false,
            reason: 'Blocked /api/holidays/sync-public on Prod (external date.nager.at + bulk write)',
        };
    }

    if (
        normalizedMethod === 'POST' &&
        (pathname === '/api/auth/login' || pathname === '/broadcasting/auth')
    ) {
        return { allowed: true, reason: null };
    }

    if (isProdCanaryEnabled()) {
        if (normalizedMethod === 'POST' && CANARY_HOLIDAY_COLLECTION_PATTERN.test(pathname)) {
            const payloadCheck = validateCanaryHolidayPayload(parseJsonBody(postData));
            if (payloadCheck.valid) {
                return { allowed: true, reason: null };
            }
            return { allowed: false, reason: payloadCheck.reason };
        }

        if (normalizedMethod === 'PUT' && CANARY_HOLIDAY_ITEM_PATTERN.test(pathname)) {
            const payloadCheck = validateCanaryHolidayPayload(parseJsonBody(postData));
            if (payloadCheck.valid) {
                return { allowed: true, reason: null };
            }
            return { allowed: false, reason: payloadCheck.reason };
        }

        if (normalizedMethod === 'DELETE' && CANARY_HOLIDAY_ITEM_PATTERN.test(pathname)) {
            return { allowed: true, reason: null };
        }
    }

    return {
        allowed: false,
        reason: `Blocked non-read ${normalizedMethod} request to "${pathname}" on Prod`,
    };
}

function createProdSafeApiRequest(request, blockedRequests, prodOrigin) {
    const guardAndCall = (method, url, options) => {
        const verdict = validateProdRequest({
            method,
            url,
            postData: options?.data ?? null,
            prodOrigin,
        });

        if (!verdict.allowed) {
            const entry = {
                method: String(method).toUpperCase(),
                url: String(url),
                reason: verdict.reason,
            };
            blockedRequests.push(entry);
            throw new ProdSafetyViolationError(
                `[Prod API Guard] ${verdict.reason} (${entry.method} ${entry.url})`,
                entry
            );
        }

        return request[method.toLowerCase()](url, options);
    };

    return {
        get: (url, options) => guardAndCall('GET', url, options),
        head: (url, options) => guardAndCall('HEAD', url, options),
        post: (url, options) => guardAndCall('POST', url, options),
        put: (url, options) => guardAndCall('PUT', url, options),
        patch: (url, options) => guardAndCall('PATCH', url, options),
        delete: (url, options) => guardAndCall('DELETE', url, options),
        fetch: (urlOrRequest, options = {}) => {
            const url = typeof urlOrRequest === 'string' ? urlOrRequest : urlOrRequest.url();
            const method =
                options?.method ||
                (typeof urlOrRequest === 'string' ? 'GET' : urlOrRequest.method());
            const verdict = validateProdRequest({
                method,
                url,
                postData: options?.data ?? null,
                prodOrigin,
            });

            if (!verdict.allowed) {
                const entry = {
                    method: String(method).toUpperCase(),
                    url: String(url),
                    reason: verdict.reason,
                };
                blockedRequests.push(entry);
                throw new ProdSafetyViolationError(
                    `[Prod API Guard] ${verdict.reason} (${entry.method} ${entry.url})`,
                    entry
                );
            }

            return request.fetch(urlOrRequest, options);
        },
        storageState: (...args) => request.storageState(...args),
        dispose: (...args) => request.dispose(...args),
    };
}

export const test = base.extend({
    allowExpectedFirewallBlocks: [false, { option: true }],

    blockedRequests: async ({}, use) => {
        const list = [];
        await use(list);
    },

    prodNetworkFirewall: [
        async ({ context, blockedRequests, allowExpectedFirewallBlocks }, use) => {
            if (!isProdTarget()) {
                await use();
                return;
            }

            const prodOrigin = new URL(getE2eEnv({ target: 'prod' }).baseUrl).origin;

            const routeHandler = async (route) => {
                const req = route.request();
                const method = req.method();
                const url = req.url();
                let postData = null;
                try {
                    postData = req.postData();
                } catch {
                    postData = null;
                }

                const verdict = validateProdRequest({
                    method,
                    url,
                    postData,
                    prodOrigin,
                });

                if (!verdict.allowed) {
                    blockedRequests.push({
                        method,
                        url,
                        reason: verdict.reason,
                    });
                    await route.abort('blockedbyclient');
                    return;
                }

                await route.continue();
            };

            await context.route('**/*', routeHandler);

            if (typeof context.routeWebSocket === 'function') {
                await context.routeWebSocket(/wss?:\/\/[^/]*\.philyra\.cloud(\/|$)/i, (ws) => {
                    blockedRequests.push({
                        method: 'WEBSOCKET',
                        url: ws.url(),
                        reason: 'Blocked outbound edge camera WebSocket (*.philyra.cloud)',
                    });
                    ws.close({ code: 1008, reason: 'Blocked by Prod Safety Firewall' });
                });
            }

            try {
                await use();
            } finally {
                await context.unroute('**/*', routeHandler).catch(() => {});
            }

            if (blockedRequests.length > 0 && !allowExpectedFirewallBlocks) {
                const summary = blockedRequests
                    .map((entry) => `  - ${entry.method} ${entry.url} (${entry.reason})`)
                    .join('\n');
                throw new ProdSafetyViolationError(
                    `[Prod Network Firewall] Intercepted ${blockedRequests.length} forbidden request(s) during Prod test:\n${summary}`,
                    { blockedRequests }
                );
            }
        },
        { auto: true },
    ],

    prodSafeApiRequest: async ({ request, blockedRequests }, use) => {
        const prodOrigin = isProdTarget() ? new URL(getE2eEnv({ target: 'prod' }).baseUrl).origin : null;
        const wrapped = createProdSafeApiRequest(request, blockedRequests, prodOrigin);
        await use(wrapped);
    },
});

export { expect };
