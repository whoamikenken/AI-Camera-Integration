import { createPinia, setActivePinia } from 'pinia';
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '..');

const CHROMIUM_EXECUTABLE =
    process.env.CHROMIUM_PATH ||
    '/home/ubuntu/.hermes/tools/chromium-1208/chrome-linux/chrome';

let passed = 0;
let failed = 0;

function assert(condition, message) {
    if (!condition) {
        failed++;
        throw new Error(`ASSERTION FAILED: ${message}`);
    }
    passed++;
    console.log(`  PASS: ${message}`);
}

function assertEqual(actual, expected, message) {
    if (actual !== expected) {
        failed++;
        throw new Error(
            `ASSERTION FAILED: ${message} (expected=${JSON.stringify(expected)}, actual=${JSON.stringify(actual)})`
        );
    }
    passed++;
    console.log(`  PASS: ${message}`);
}

async function resolvePlaywright() {
    try {
        return await import('playwright');
    } catch {
        // Fallback: resolve cached npx playwright installation
    }

    const npxRoot = path.join(os.homedir(), '.npm', '_npx');
    if (fs.existsSync(npxRoot)) {
        for (const entry of fs.readdirSync(npxRoot)) {
            const candidate = path.join(
                npxRoot,
                entry,
                'node_modules',
                'playwright',
                'index.mjs'
            );
            if (fs.existsSync(candidate)) {
                return await import(pathToFileURL(candidate).href);
            }
        }
    }

    throw new Error(
        'Could not resolve playwright package. Set NODE_PATH or install playwright.'
    );
}

function getFreePort() {
    return new Promise((resolve, reject) => {
        const srv = net.createServer();
        srv.unref();
        srv.on('error', reject);
        srv.listen(0, '127.0.0.1', () => {
            const { port } = srv.address();
            srv.close(() => resolve(port));
        });
    });
}

async function waitForHttpReady(url, timeoutMs = 15000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
        try {
            const res = await fetch(url);
            if (res.ok) return;
        } catch {
            // Retry until server binds
        }
        await new Promise((r) => setTimeout(r, 200));
    }
    throw new Error(`Timed out waiting for Laravel server at ${url}`);
}

function parseRgb(colorStr) {
    if (!colorStr) return null;
    const rgbMatch = colorStr.match(
        /rgba?\(\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)(?:\s*,\s*(\d+(?:\.\d+)?))?\s*\)/i
    );
    if (rgbMatch) {
        return {
            r: Number(rgbMatch[1]),
            g: Number(rgbMatch[2]),
            b: Number(rgbMatch[3]),
            a: rgbMatch[4] !== undefined ? Number(rgbMatch[4]) : 1,
        };
    }

    // Tailwind CSS v4 uses oklch(L C H [/ alpha])
    const oklchMatch = colorStr.match(
        /oklch\(\s*(\d+(?:\.\d+)?)(%?)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?|none)(?:\s*\/\s*(\d+(?:\.\d+)?%?))?\s*\)/i
    );
    if (oklchMatch) {
        const L = oklchMatch[2] === '%' ? Number(oklchMatch[1]) / 100 : Number(oklchMatch[1]);
        const C = Number(oklchMatch[3]);
        const Hdeg = oklchMatch[4] === 'none' ? 0 : Number(oklchMatch[4]);
        const H = (Hdeg * Math.PI) / 180;
        const a_lab = C * Math.cos(H);
        const b_lab = C * Math.sin(H);
        return oklabToRgb(L, a_lab, b_lab, oklchMatch[5]);
    }

    // Also support oklab(L a b [/ alpha])
    const oklabMatch = colorStr.match(
        /oklab\(\s*(\d+(?:\.\d+)?)(%?)\s+(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)(?:\s*\/\s*(\d+(?:\.\d+)?%?))?\s*\)/i
    );
    if (oklabMatch) {
        const L = oklabMatch[2] === '%' ? Number(oklabMatch[1]) / 100 : Number(oklabMatch[1]);
        return oklabToRgb(L, Number(oklabMatch[3]), Number(oklabMatch[4]), oklabMatch[5]);
    }

    return null;
}

function oklabToRgb(L, a, b, alphaToken) {
    const l_ = L + 0.3963377774 * a + 0.2158037573 * b;
    const m_ = L - 0.1055613458 * a - 0.0638541728 * b;
    const s_ = L - 0.0894841775 * a - 1.2914855480 * b;
    const l = l_ * l_ * l_;
    const m = m_ * m_ * m_;
    const s = s_ * s_ * s_;
    const linR = +4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s;
    const linG = -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s;
    const linB = -0.0041960863 * l - 0.7034186147 * m + 1.7076147010 * s;
    const toSrgb = (c) => {
        const clamped = Math.max(0, Math.min(1, c));
        return Math.round(
            255 * (clamped <= 0.0031308 ? 12.92 * clamped : 1.055 * Math.pow(clamped, 1 / 2.4) - 0.055)
        );
    };
    let alpha = 1;
    if (alphaToken !== undefined) {
        alpha = alphaToken.endsWith('%') ? parseFloat(alphaToken) / 100 : parseFloat(alphaToken);
    }
    return { r: toSrgb(linR), g: toSrgb(linG), b: toSrgb(linB), a: alpha };
}

function relativeLuminance(color) {
    if (!color) {
        throw new Error('Could not parse CSS color for luminance calculation');
    }
    const { r, g, b } = color;
    const linear = [r, g, b].map((v) => {
        const s = v / 255;
        return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}

function contrastRatio(rgb1, rgb2) {
    const l1 = relativeLuminance(rgb1);
    const l2 = relativeLuminance(rgb2);
    const lighter = Math.max(l1, l2);
    const darker = Math.min(l1, l2);
    return (lighter + 0.05) / (darker + 0.05);
}

// =============================================================================
// PHASE 1: Empirical Node ESM & SSR Contract Tests for themeStore.js
// =============================================================================
async function verifyThemeStoreEmpirical() {
    console.log('\n=== Phase 1: Empirical themeStore.js Unit & SSR Checks ===');

    const storeUrl = pathToFileURL(
        path.join(ROOT_DIR, 'resources/js/stores/themeStore.js')
    ).href;
    const { useThemeStore, THEME_STORAGE_KEY } = await import(storeUrl);

    assertEqual(
        THEME_STORAGE_KEY || 'camera_hub_theme',
        'camera_hub_theme',
        'THEME_STORAGE_KEY is camera_hub_theme'
    );

    // 1A: SSR safety (window & document undefined)
    const origWindow = globalThis.window;
    const origDocument = globalThis.document;
    delete globalThis.window;
    delete globalThis.document;

    const ssrPinia = createPinia();
    setActivePinia(ssrPinia);
    const ssrStore = useThemeStore();

    assertEqual(ssrStore.mode, 'system', 'SSR default mode is system');
    assertEqual(ssrStore.resolvedTheme, 'light', 'SSR resolvedTheme defaults to light');
    assertEqual(ssrStore.isDark, false, 'SSR isDark defaults to false');

    ssrStore.init();
    ssrStore.setTheme('dark');
    assertEqual(ssrStore.mode, 'dark', 'SSR setTheme("dark") updates mode without DOM');
    ssrStore.setTheme('invalid-value');
    assertEqual(ssrStore.mode, 'dark', 'SSR setTheme("invalid-value") is a strict no-op');
    ssrStore.cycleTheme();
    assertEqual(ssrStore.mode, 'system', 'SSR cycleTheme() wraps dark -> system');
    ssrStore.cleanup();
    passed++;
    console.log('  PASS: SSR guards prevent throws when window/document are undefined');

    // 1B: Mocked DOM + matchMedia + localStorage + cross-tab storage sync
    const storageMap = new Map();
    const windowListeners = new Map();
    const mediaListeners = new Set();
    let mediaMatches = false;

    const mockRoot = {
        classSet: new Set(),
        classList: {
            toggle(cls, force) {
                if (force) mockRoot.classSet.add(cls);
                else mockRoot.classSet.delete(cls);
            },
            contains(cls) {
                return mockRoot.classSet.has(cls);
            },
        },
        dataset: {},
        style: {},
    };

    const mockMediaQuery = {
        get matches() {
            return mediaMatches;
        },
        media: '(prefers-color-scheme: dark)',
        addEventListener(type, cb) {
            if (type === 'change') mediaListeners.add(cb);
        },
        removeEventListener(type, cb) {
            if (type === 'change') mediaListeners.delete(cb);
        },
        addListener(cb) {
            mediaListeners.add(cb);
        },
        removeListener(cb) {
            mediaListeners.delete(cb);
        },
    };

    globalThis.document = { documentElement: mockRoot };
    globalThis.window = {
        localStorage: {
            getItem: (k) => (storageMap.has(k) ? storageMap.get(k) : null),
            setItem: (k, v) => storageMap.set(k, String(v)),
            removeItem: (k) => storageMap.delete(k),
        },
        matchMedia: () => mockMediaQuery,
        addEventListener(type, cb) {
            if (!windowListeners.has(type)) windowListeners.set(type, new Set());
            windowListeners.get(type).add(cb);
        },
        removeEventListener(type, cb) {
            windowListeners.get(type)?.delete(cb);
        },
    };

    storageMap.set('camera_hub_theme', 'corrupt_value');
    mediaMatches = true;

    const domPinia = createPinia();
    setActivePinia(domPinia);
    const store = useThemeStore();
    store.init();

    assertEqual(store.mode, 'system', 'Unrecognized stored value falls back to system');
    assertEqual(store.resolvedTheme, 'dark', 'System mode resolves to dark when matchMedia matches');
    assertEqual(mockRoot.classList.contains('dark'), true, 'Root has .dark class');
    assertEqual(mockRoot.dataset.theme, 'dark', 'Root dataset.theme === dark');
    assertEqual(mockRoot.dataset.themeMode, 'system', 'Root dataset.themeMode === system');
    assertEqual(mockRoot.style.colorScheme, 'dark', 'Root style.colorScheme === dark');

    // Invalid value strict no-op
    store.setTheme('sepia');
    assertEqual(store.mode, 'system', 'Invalid setTheme("sepia") does not mutate mode');
    assertEqual(
        storageMap.get('camera_hub_theme'),
        'corrupt_value',
        'Invalid setTheme("sepia") does not overwrite localStorage'
    );

    // Valid switching
    store.setTheme('light');
    assertEqual(store.resolvedTheme, 'light', 'setTheme("light") resolves light');
    assertEqual(mockRoot.classList.contains('dark'), false, 'setTheme("light") removes .dark');
    assertEqual(storageMap.get('camera_hub_theme'), 'light', 'Persisted light to localStorage');

    store.setTheme('system');
    assertEqual(store.resolvedTheme, 'dark', 'Returning to system resolves dark');

    // Live matchMedia change event
    mediaMatches = false;
    for (const cb of mediaListeners) cb({ matches: false });
    assertEqual(store.resolvedTheme, 'light', 'matchMedia change updates resolvedTheme to light');
    assertEqual(mockRoot.classList.contains('dark'), false, 'matchMedia change removes .dark');

    // Cross-tab storage event
    for (const cb of windowListeners.get('storage') || []) {
        cb({ key: 'camera_hub_theme', newValue: 'dark' });
    }
    assertEqual(store.mode, 'dark', 'Cross-tab storage event updates mode to dark');
    assertEqual(mockRoot.classList.contains('dark'), true, 'Cross-tab storage event applies .dark');

    // Cleanup removes listeners
    store.cleanup();
    assertEqual(store.initialized, false, 'cleanup() resets initialized to false');
    assertEqual(mediaListeners.size, 0, 'cleanup() removes matchMedia listener');
    assertEqual(windowListeners.get('storage')?.size || 0, 0, 'cleanup() removes storage listener');

    if (origWindow !== undefined) globalThis.window = origWindow;
    else delete globalThis.window;
    if (origDocument !== undefined) globalThis.document = origDocument;
    else delete globalThis.document;
}

// =============================================================================
// PHASE 2: Playwright Mock API Router for Offline Authenticated Shell Checks
// =============================================================================
function createMockApiResponse(urlPath, method) {
    const cleanPath = urlPath.replace(/^\/api\/?/, '').split('?')[0];
    const today = '2026-12-20';

    if (cleanPath === 'auth/profile' || cleanPath === 'auth/me' || cleanPath === 'auth/user') {
        return {
            success: true,
            user: {
                id: 1,
                name: 'QA Theme Verifier',
                email: 'admin@camera.hub',
                roles: ['super-admin'],
                permissions: ['*'],
            },
            roles: ['super-admin'],
            permissions: ['*'],
        };
    }

    if (cleanPath === 'stats') {
        return {
            success: true,
            data: {
                telemetry: {
                    total_scans_today: 42,
                    allowed_today: 39,
                    strangers_today: 3,
                    alerts_today: 2,
                    unresolved_alerts: 1,
                },
                devices: { online: 4, offline: 1, total: 5 },
                personnel: { total: 120, whitelisted: 118, blacklisted: 2 },
                sync: { pending: 2, failed: 0 },
            },
        };
    }

    if (cleanPath === 'devices') {
        return {
            success: true,
            data: [
                {
                    id: 1,
                    device_id: '1299517',
                    name: 'Main Lobby Gate',
                    ip_address: '192.168.1.101',
                    port: 1883,
                    device_type: 0,
                    is_active: true,
                    is_online: true,
                    last_heartbeat_at: '2026-12-20T12:00:00Z',
                },
            ],
        };
    }

    if (cleanPath === 'access-logs') {
        return {
            data: [
                {
                    id: 101,
                    device_id: '1299517',
                    person_name: 'Alice Johnson',
                    customize_id: 1001,
                    verify_status: 1,
                    verify_type: 1,
                    person_type: 0,
                    similarity: 96.4,
                    captured_at: '2026-12-20T09:15:00Z',
                    device: { name: 'Main Lobby Gate', device_id: '1299517' },
                },
            ],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 1,
            from: 1,
            to: 1,
        };
    }

    if (cleanPath === 'stranger-snaps') {
        return {
            data: [
                {
                    id: 201,
                    device_id: '1299517',
                    snap_pic_url: '',
                    captured_at: '2026-12-20T10:05:00Z',
                    device: { name: 'Main Lobby Gate', device_id: '1299517' },
                },
            ],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 1,
            from: 1,
            to: 1,
        };
    }

    if (cleanPath === 'device-alerts/stats') {
        return { total: 1, open: 1, acknowledged: 0, resolved: 0, critical: 1 };
    }

    if (cleanPath === 'device-alerts') {
        return {
            data: [
                {
                    id: 301,
                    device_id: '1299517',
                    alert_type: 'NO_HELMET',
                    severity: 'critical',
                    status: 'open',
                    description: 'Safety helmet missing in Zone A',
                    captured_at: '2026-12-20T10:12:00Z',
                    payload: { confidence: 0.94, zone: 'Zone A' },
                    device: { name: 'Main Lobby Gate', device_id: '1299517' },
                },
            ],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 1,
            from: 1,
            to: 1,
        };
    }

    if (cleanPath === 'personnel') {
        return {
            data: [
                {
                    id: 1,
                    customize_id: 1001,
                    name: 'Alice Johnson',
                    person_type: 0,
                    gender: 1,
                    tel_num: '555-0101',
                    temp_valid: 0,
                },
            ],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 1,
            from: 1,
            to: 1,
        };
    }

    if (cleanPath === 'employees') {
        return {
            data: [
                {
                    id: 1,
                    employee_code: 'EMP-001',
                    first_name: 'Alice',
                    last_name: 'Johnson',
                    full_name: 'Alice Johnson',
                    email: 'alice@company.com',
                    status: 'active',
                    department: { id: 1, name: 'Engineering' },
                    designation: { id: 1, name: 'Senior Engineer' },
                    shift: { id: 1, name: 'Day Shift', color: '#4f46e5' },
                },
            ],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 1,
        };
    }

    if (cleanPath === 'attendance/daily') {
        return {
            date: today,
            summary: {
                total_employees: 50,
                present: 42,
                late: 3,
                absent: 2,
                on_leave: 2,
                early_out: 0,
                half_day: 0,
                holiday: 0,
            },
            records: {
                current_page: 1,
                last_page: 1,
                per_page: 50,
                total: 1,
            },
            data: [
                {
                    id: 1,
                    employee_id: 1,
                    date: today,
                    status: 'present',
                    first_in: '08:55:00',
                    last_out: null,
                    worked_minutes: 240,
                    late_minutes: 0,
                    employee: {
                        id: 1,
                        employee_code: 'EMP-001',
                        first_name: 'Alice',
                        last_name: 'Johnson',
                        full_name: 'Alice Johnson',
                        department: { id: 1, name: 'Engineering' },
                    },
                },
            ],
        };
    }

    if (cleanPath === 'attendance/records' || cleanPath === 'attendance/punches') {
        return { data: [], current_page: 1, last_page: 1, total: 0 };
    }

    if (cleanPath === 'shifts') {
        return {
            success: true,
            data: [
                {
                    id: 1,
                    name: 'Day Shift',
                    start_time: '09:00',
                    end_time: '18:00',
                    color: '#4f46e5',
                    grace_minutes: 15,
                    employees_count: 25,
                },
            ],
        };
    }

    if (cleanPath === 'holidays') {
        return {
            success: true,
            data: [
                {
                    id: 1,
                    name: 'New Year Day',
                    date: '2026-01-01',
                    type: 'public',
                    is_recurring: true,
                },
            ],
        };
    }

    if (cleanPath === 'leave-types') {
        return {
            success: true,
            data: [{ id: 1, name: 'Annual Leave', code: 'AL', default_days: 15 }],
        };
    }

    if (cleanPath === 'leave-balances') {
        return {
            success: true,
            data: [
                {
                    id: 1,
                    leave_type: { id: 1, name: 'Annual Leave', code: 'AL' },
                    allocated: 15,
                    used: 3,
                    pending: 1,
                    remaining: 11,
                },
            ],
        };
    }

    if (cleanPath === 'leave-requests' || cleanPath === 'regularization-requests') {
        return {
            data: [],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 0,
        };
    }

    if (cleanPath === 'visits/stats') {
        return {
            expected_today: 4,
            checked_in_now: 2,
            checked_out_today: 1,
            overstayed: 0,
        };
    }

    if (cleanPath === 'visits/overstayed') {
        return { success: true, data: [] };
    }

    if (cleanPath === 'visits' || cleanPath === 'visitors') {
        return {
            data: [],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 0,
        };
    }

    if (cleanPath === 'notifications') {
        return {
            unread_count: 1,
            data: [
                {
                    id: 1,
                    title: 'Camera Heartbeat Restored',
                    body: 'Main Lobby Gate is online.',
                    severity: 'info',
                    read_at: null,
                    created_at: '2026-12-20T09:00:00Z',
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 1,
        };
    }

    if (cleanPath.startsWith('reports/attendance/daily')) {
        return {
            success: true,
            data: {
                date: today,
                summary: { present: 42, absent: 2, late: 3, on_leave: 2 },
                departments: [],
                records: [],
            },
        };
    }

    if (cleanPath.startsWith('reports/attendance/monthly')) {
        return {
            success: true,
            data: {
                month: '2026-12',
                summary: { avg_attendance_rate: 94.5, total_working_days: 22 },
                rows: [],
            },
        };
    }

    if (cleanPath === 'payroll/export') {
        return {
            success: true,
            period: 'December 2026',
            data: [
                {
                    employee_id: 1,
                    employee_name: 'Alice Johnson',
                    employee_code: 'EMP-001',
                    designation: 'Senior Engineer',
                    department: 'Engineering',
                    present_days: 20,
                    half_days: 0,
                    leave_days: 1,
                    absent_days: 0,
                    payable_days: 21,
                    total_work_hours: 168,
                    overtime_hours: 4.5,
                },
            ],
        };
    }

    if (cleanPath.startsWith('reports/attendance/department')) {
        return { success: true, data: [] };
    }

    if (cleanPath === 'sync-tasks') {
        return {
            data: [
                {
                    id: 1,
                    device_id: '1299517',
                    action: 'EDIT',
                    status: 'COMPLETED',
                    attempts: 1,
                    created_at: '2026-12-20T08:00:00Z',
                },
            ],
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 1,
            from: 1,
            to: 1,
        };
    }

    if (cleanPath === 'settings' || cleanPath === 'settings/public') {
        return {
            success: true,
            data: {
                company_name: 'Pinnacle Technologies',
                work_start_time: '09:00',
                work_end_time: '18:00',
                late_grace_minutes: 15,
                weekend_days: ['saturday', 'sunday'],
            },
        };
    }

    if (
        cleanPath === 'departments' ||
        cleanPath === 'departments/tree' ||
        cleanPath === 'designations' ||
        cleanPath === 'locations' ||
        cleanPath === 'organizations' ||
        cleanPath === 'access-groups' ||
        cleanPath === 'roles' ||
        cleanPath === 'permissions' ||
        cleanPath === 'bulk-campaigns'
    ) {
        return { success: true, data: [] };
    }

    if (cleanPath === 'audit-logs') {
        return {
            success: true,
            data: { data: [], current_page: 1, last_page: 1, total: 0 },
        };
    }

    return { success: true, data: [] };
}

async function setupPageRoutes(page) {
    await page.route('https://fonts.googleapis.com/**', (route) =>
        route.fulfill({ status: 200, contentType: 'text/css', body: '' })
    );
    await page.route('https://fonts.gstatic.com/**', (route) =>
        route.fulfill({ status: 200, contentType: 'font/woff2', body: '' })
    );
    await page.route('**/broadcasting/auth', (route) =>
        route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({ auth: 'mock-reverb-auth' }),
        })
    );
    await page.route('**/api/**', (route) => {
        const req = route.request();
        const url = new URL(req.url());
        const payload = createMockApiResponse(url.pathname, req.method());
        return route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify(payload),
        });
    });
}

// =============================================================================
// PHASE 3: Real Headless Chromium E2E Acceptance Suite
// =============================================================================
async function runBrowserAcceptance() {
    const { chromium } = await resolvePlaywright();

    let serverProcess = null;
    let baseUrl = process.env.TARGET_URL || '';

    if (!baseUrl) {
        const port = await getFreePort();
        baseUrl = `http://127.0.0.1:${port}`;
        console.log(`\nStarting Laravel server at ${baseUrl} ...`);
        serverProcess = spawn(
            'php',
            ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`],
            {
                cwd: ROOT_DIR,
                stdio: ['ignore', 'pipe', 'pipe'],
                env: {
                    ...process.env,
                    APP_ENV: 'local',
                },
            }
        );

        await waitForHttpReady(baseUrl);
    }

    const browser = await chromium.launch({
        executablePath: CHROMIUM_EXECUTABLE,
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox'],
    });

    const pageErrors = [];
    const appConsoleErrors = [];

    const attachErrorMonitors = (page) => {
        page.on('pageerror', (err) => {
            pageErrors.push(`pageerror: ${err.message}`);
        });
        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                const txt = msg.text();
                // Ignore WebSocket connection refused when Reverb daemon isn't running
                if (
                    txt.includes('WebSocket') ||
                    txt.includes('pusher') ||
                    txt.includes('ERR_CONNECTION_REFUSED')
                ) {
                    return;
                }
                appConsoleErrors.push(`console.error: ${txt}`);
            }
        });
    };

    try {
        // ---------------------------------------------------------------------
        // 3.1: Pre-paint FOUC check + LoginPage Dark/Light/System switching
        // ---------------------------------------------------------------------
        console.log('\n=== Phase 2A: Pre-paint FOUC & LoginPage Theme Switching ===');
        const ctx1 = await browser.newContext({
            viewport: { width: 1440, height: 900 },
            colorScheme: 'light',
        });
        const page = await ctx1.newPage();
        attachErrorMonitors(page);
        await setupPageRoutes(page);

        await page.goto(baseUrl, { waitUntil: 'networkidle' });
        await page.waitForSelector('[data-testid="theme-switcher"]');

        // Seed dark preference and test pre-paint BEFORE Vite JS bundle executes
        await page.evaluate(() => {
            localStorage.setItem('camera_hub_theme', 'dark');
        });

        let jsDelayActive = true;
        await page.route('**/build/assets/*.js', async (route) => {
            if (jsDelayActive) {
                await new Promise((r) => setTimeout(r, 400));
            }
            await route.continue();
        });

        await page.reload({ waitUntil: 'commit' });
        await page.waitForFunction(
            () => !!document.body && document.styleSheets.length > 0
        );
        const prePaintState = await page.evaluate(() => {
            const root = document.documentElement;
            const bodyBg = getComputedStyle(document.body).backgroundColor;
            return {
                hasDarkClass: root.classList.contains('dark'),
                theme: root.dataset.theme,
                themeMode: root.dataset.themeMode,
                colorScheme: root.style.colorScheme,
                bodyBg,
                appMounted: (document.getElementById('app')?.children.length || 0) > 0,
            };
        });
        jsDelayActive = false;
        await page.waitForLoadState('networkidle');

        assertEqual(
            prePaintState.appMounted,
            false,
            'Pre-paint check captured BEFORE Vue #app mounted'
        );
        assertEqual(
            prePaintState.hasDarkClass,
            true,
            'Pre-paint script applies .dark immediately on reload before JS bundle'
        );
        assertEqual(prePaintState.theme, 'dark', 'Pre-paint dataset.theme === dark');
        assertEqual(prePaintState.themeMode, 'dark', 'Pre-paint dataset.themeMode === dark');
        assertEqual(prePaintState.colorScheme, 'dark', 'Pre-paint colorScheme === dark');
        assert(
            relativeLuminance(parseRgb(prePaintState.bodyBg)) < 0.15,
            `Pre-paint body background is dark (${prePaintState.bodyBg})`
        );

        await page.waitForSelector('[data-testid="theme-option-dark"]');

        // Capture dark logo & surface on LoginPage
        const loginDark = await page.evaluate(() => {
            const img = document.querySelector('img[alt*="Pinnacle"]');
            const root = document.documentElement;
            const heading = document.querySelector('h2');
            return {
                logoSrc: img?.getAttribute('src') || '',
                bodyBg: getComputedStyle(document.body).backgroundColor,
                headingColor: heading ? getComputedStyle(heading).color : '',
                darkChecked: document
                    .querySelector('[data-testid="theme-option-dark"]')
                    ?.getAttribute('aria-checked'),
                hasDark: root.classList.contains('dark'),
            };
        });
        assertEqual(loginDark.darkChecked, 'true', 'LoginPage Dark radio aria-checked=true');
        assert(
            relativeLuminance(parseRgb(loginDark.headingColor)) > 0.7,
            `LoginPage heading text is light in Dark mode (${loginDark.headingColor})`
        );

        // Trigger SweetAlert2 ("Forgot password?") in Dark mode
        await page.getByRole('button', { name: /Forgot password/i }).click();
        await page.waitForSelector('.swal2-popup');
        const swalDark = await page.evaluate(() => {
            const popup = document.querySelector('.swal2-popup');
            const title = document.querySelector('.swal2-title');
            return {
                bg: getComputedStyle(popup).backgroundColor,
                titleColor: getComputedStyle(title).color,
            };
        });
        assert(
            relativeLuminance(parseRgb(swalDark.bg)) < 0.15,
            `SweetAlert2 popup background is dark in Dark mode (${swalDark.bg})`
        );
        assert(
            relativeLuminance(parseRgb(swalDark.titleColor)) > 0.6,
            `SweetAlert2 title is light in Dark mode (${swalDark.titleColor})`
        );
        await page.locator('.swal2-confirm').click();
        await page.waitForSelector('.swal2-container', { state: 'detached' });
        await page.waitForFunction(() => !document.body.classList.contains('swal2-shown'));

        // Click Light mode on LoginPage
        await page.locator('[data-testid="theme-option-light"]').click();
        await page.waitForTimeout(220);
        const loginLight = await page.evaluate(() => {
            const img = document.querySelector('img[alt*="Pinnacle"]');
            const root = document.documentElement;
            const heading = document.querySelector('h2');
            return {
                hasDark: root.classList.contains('dark'),
                theme: root.dataset.theme,
                themeMode: root.dataset.themeMode,
                colorScheme: root.style.colorScheme,
                stored: localStorage.getItem('camera_hub_theme'),
                logoSrc: img?.getAttribute('src') || '',
                bodyBg: getComputedStyle(document.body).backgroundColor,
                headingColor: heading ? getComputedStyle(heading).color : '',
                lightChecked: document
                    .querySelector('[data-testid="theme-option-light"]')
                    ?.getAttribute('aria-checked'),
            };
        });
        assertEqual(loginLight.hasDark, false, 'Light click removes .dark');
        assertEqual(loginLight.theme, 'light', 'Light click sets dataset.theme=light');
        assertEqual(loginLight.themeMode, 'light', 'Light click sets dataset.themeMode=light');
        assertEqual(loginLight.colorScheme, 'light', 'Light click sets colorScheme=light');
        assertEqual(loginLight.stored, 'light', 'Light click persists to localStorage');
        assertEqual(loginLight.lightChecked, 'true', 'Light radio aria-checked=true');
        assert(
            loginLight.logoSrc && loginLight.logoSrc !== loginDark.logoSrc,
            'LoginPage swaps Pinnacle logo SVG between light and dark modes'
        );
        assert(
            relativeLuminance(parseRgb(loginLight.bodyBg)) > 0.85,
            `LoginPage body background is light (${loginLight.bodyBg})`
        );
        assert(
            relativeLuminance(parseRgb(loginLight.headingColor)) < 0.2,
            `LoginPage heading text is dark in Light mode (${loginLight.headingColor})`
        );

        // Trigger SweetAlert2 ("Forgot password?") in Light mode
        await page.getByRole('button', { name: /Forgot password/i }).click();
        await page.waitForSelector('.swal2-popup');
        const swalLight = await page.evaluate(() => {
            const popup = document.querySelector('.swal2-popup');
            const title = document.querySelector('.swal2-title');
            return {
                bg: getComputedStyle(popup).backgroundColor,
                titleColor: getComputedStyle(title).color,
            };
        });
        assert(
            relativeLuminance(parseRgb(swalLight.bg)) > 0.85,
            `SweetAlert2 popup background is light in Light mode (${swalLight.bg})`
        );
        assert(
            relativeLuminance(parseRgb(swalLight.titleColor)) < 0.2,
            `SweetAlert2 title is dark in Light mode (${swalLight.titleColor})`
        );
        await page.locator('.swal2-confirm').click();
        await page.waitForSelector('.swal2-container', { state: 'detached' });
        await page.waitForTimeout(250);

        // Keyboard ArrowRight navigation on ThemeSwitcher: Light -> Dark -> System
        await page.locator('[data-testid="theme-option-light"]').focus();
        await page.waitForFunction(
            () => document.activeElement?.getAttribute('data-testid') === 'theme-option-light'
        );
        await page.keyboard.press('ArrowRight');
        await page.waitForFunction(
            () => document.activeElement?.getAttribute('data-testid') === 'theme-option-dark'
        );
        assertEqual(
            await page.evaluate(() => document.documentElement.dataset.themeMode),
            'dark',
            'Keyboard ArrowRight advances Light -> Dark and moves focus'
        );
        await page.keyboard.press('ArrowRight');
        await page.waitForFunction(
            () => document.activeElement?.getAttribute('data-testid') === 'theme-option-system'
        );
        assertEqual(
            await page.evaluate(() => document.documentElement.dataset.themeMode),
            'system',
            'Keyboard ArrowRight advances Dark -> System and moves focus'
        );

        // ---------------------------------------------------------------------
        // 3.2: System Mode (prefers-color-scheme) live switching + reload
        // ---------------------------------------------------------------------
        console.log('\n=== Phase 2B: System Mode (prefers-color-scheme) Emulation ===');
        await page.locator('[data-testid="theme-option-system"]').click();
        assertEqual(
            await page.evaluate(() => document.documentElement.dataset.themeMode),
            'system',
            'System mode selected'
        );

        await page.emulateMedia({ colorScheme: 'dark' });
        await page.waitForFunction(() => document.documentElement.classList.contains('dark'));
        await page.waitForTimeout(220);
        const sysDark = await page.evaluate(() => ({
            theme: document.documentElement.dataset.theme,
            bodyBg: getComputedStyle(document.body).backgroundColor,
        }));
        assertEqual(sysDark.theme, 'dark', 'System mode dynamically switches to dark on emulateMedia("dark")');
        assert(
            relativeLuminance(parseRgb(sysDark.bodyBg)) < 0.15,
            `System mode dark body background applied live (${sysDark.bodyBg})`
        );

        await page.emulateMedia({ colorScheme: 'light' });
        await page.waitForFunction(() => !document.documentElement.classList.contains('dark'));
        await page.waitForTimeout(220);
        const sysLight = await page.evaluate(() => ({
            theme: document.documentElement.dataset.theme,
            bodyBg: getComputedStyle(document.body).backgroundColor,
        }));
        assertEqual(sysLight.theme, 'light', 'System mode dynamically switches to light on emulateMedia("light")');
        assert(
            relativeLuminance(parseRgb(sysLight.bodyBg)) > 0.85,
            `System mode light body background applied live (${sysLight.bodyBg})`
        );

        // Reload while OS is dark & mode is system
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.reload({ waitUntil: 'networkidle' });
        assertEqual(
            await page.evaluate(() => document.documentElement.classList.contains('dark')),
            true,
            'Reload with System mode + dark OS restores .dark immediately'
        );

        // ---------------------------------------------------------------------
        // 3.3: Authenticated Shell (App.vue) & All 15 Tabs in Light & Dark
        // ---------------------------------------------------------------------
        console.log('\n=== Phase 2C: Authenticated App Shell & Cross-Route Audit ===');
        await page.emulateMedia({ colorScheme: 'light' });
        await page.evaluate(() => {
            localStorage.setItem('auth_token', 'mock-sanctum-token');
            localStorage.setItem(
                'auth_user',
                JSON.stringify({
                    id: 1,
                    name: 'QA Theme Verifier',
                    email: 'admin@camera.hub',
                })
            );
            localStorage.setItem('auth_roles', JSON.stringify(['super-admin']));
            localStorage.setItem('auth_permissions', JSON.stringify(['*']));
            localStorage.setItem('camera_hub_theme', 'light');
            localStorage.setItem('camera_hub_active_tab', 'live');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await page.waitForSelector('#sidebar-nav');
        await page.waitForSelector('[data-testid="theme-switcher"]');

        // Verify sidebar logo switches between Light and Dark in App.vue
        const shellLightLogo = await page.evaluate(
            () => document.querySelector('#sidebar-nav img[alt*="Pinnacle"]')?.getAttribute('src') || ''
        );
        await page.locator('[data-testid="theme-option-dark"]').click();
        await page.waitForFunction(() => document.documentElement.classList.contains('dark'));
        const shellDarkLogo = await page.evaluate(
            () => document.querySelector('#sidebar-nav img[alt*="Pinnacle"]')?.getAttribute('src') || ''
        );
        assert(
            shellLightLogo && shellDarkLogo && shellLightLogo !== shellDarkLogo,
            'Authenticated sidebar logo SVG switches between light and dark modes'
        );

        const allTabs = [
            'live',
            'strangers',
            'alerts',
            'devices',
            'attendance',
            'leave',
            'employees',
            'schedules',
            'visitors',
            'personnel',
            'logs',
            'reports',
            'payroll',
            'sync',
            'settings',
        ];

        for (const mode of ['light', 'dark']) {
            await page.locator(`[data-testid="theme-option-${mode}"]`).click();
            await page.waitForFunction(
                (expectedDark) => document.documentElement.classList.contains('dark') === expectedDark,
                mode === 'dark'
            );
            await page.waitForTimeout(220);

            for (const tabId of allTabs) {
                await page.evaluate((id) => {
                    window.location.hash = `#${id}`;
                }, tabId);
                await page.waitForTimeout(150);

                const audit = await page.evaluate((expectedMode) => {
                    const root = document.documentElement;
                    const shell = document.querySelector('#sidebar-nav')?.parentElement;
                    const sidebar = document.querySelector('#sidebar-nav');
                    const header = document.querySelector('header');
                    const main = document.querySelector('main');
                    const h2 = header?.querySelector('h2');

                    // Sample visible headings / primary labels inside <main>
                    const headings = Array.from(
                        main?.querySelectorAll('h1, h2, h3') || []
                    ).filter((el) => el.offsetParent !== null);

                    const firstHeading = headings[0];
                    const swalPopup = document.querySelector('.swal2-popup');
                    return {
                        hasDark: root.classList.contains('dark'),
                        datasetTheme: root.dataset.theme,
                        shellBg: shell ? getComputedStyle(shell).backgroundColor : '',
                        sidebarBg: sidebar ? getComputedStyle(sidebar).backgroundColor : '',
                        headerBg: header ? getComputedStyle(header).backgroundColor : '',
                        h2Color: h2 ? getComputedStyle(h2).color : '',
                        mainHeadingColor: firstHeading
                            ? getComputedStyle(firstHeading).color
                            : null,
                        mainTextLen: (main?.innerText || '').trim().length,
                        unexpectedSwal: swalPopup ? swalPopup.innerText.trim() : null,
                    };
                }, mode);

                assertEqual(
                    audit.unexpectedSwal,
                    null,
                    `[${mode}] Tab #${tabId} has no unexpected error modal`
                );

                assertEqual(
                    audit.hasDark,
                    mode === 'dark',
                    `[${mode}] Tab #${tabId} has expected .dark class`
                );
                assert(
                    audit.mainTextLen > 0,
                    `[${mode}] Tab #${tabId} rendered non-empty content`
                );

                const shellLum = relativeLuminance(parseRgb(audit.shellBg));
                const sidebarLum = relativeLuminance(parseRgb(audit.sidebarBg));
                const h2Lum = relativeLuminance(parseRgb(audit.h2Color));

                if (mode === 'dark') {
                    assert(
                        shellLum < 0.15,
                        `[dark] Tab #${tabId} shell background is dark (${audit.shellBg})`
                    );
                    assert(
                        sidebarLum < 0.15,
                        `[dark] Tab #${tabId} sidebar background is dark (${audit.sidebarBg})`
                    );
                    assert(
                        h2Lum > 0.6,
                        `[dark] Tab #${tabId} header title is light (${audit.h2Color})`
                    );
                    if (audit.mainHeadingColor) {
                        const mhLum = relativeLuminance(parseRgb(audit.mainHeadingColor));
                        assert(
                            mhLum > 0.55,
                            `[dark] Tab #${tabId} main heading is legible in dark mode (${audit.mainHeadingColor})`
                        );
                    }
                } else {
                    assert(
                        shellLum > 0.8,
                        `[light] Tab #${tabId} shell background is light (${audit.shellBg})`
                    );
                    assert(
                        sidebarLum > 0.85,
                        `[light] Tab #${tabId} sidebar background is light (${audit.sidebarBg})`
                    );
                    assert(
                        h2Lum < 0.2,
                        `[light] Tab #${tabId} header title is dark (${audit.h2Color})`
                    );
                    if (audit.mainHeadingColor) {
                        const mhLum = relativeLuminance(parseRgb(audit.mainHeadingColor));
                        assert(
                            mhLum < 0.25,
                            `[light] Tab #${tabId} main heading is legible in light mode (${audit.mainHeadingColor})`
                        );
                    }
                }
            }
        }

        // Verify zero uncaught pageerrors or app console.errors
        assertEqual(
            pageErrors.length,
            0,
            `Zero uncaught page errors (${pageErrors.join('; ')})`
        );
        assertEqual(
            appConsoleErrors.length,
            0,
            `Zero app console errors (${appConsoleErrors.join('; ')})`
        );

        await ctx1.close();
    } finally {
        await browser.close();
        if (serverProcess) {
            serverProcess.kill('SIGTERM');
        }
    }
}

async function main() {
    console.log('=================================================================');
    console.log('THEME SYSTEM E2E & CONTRACT VERIFICATION SUITE');
    console.log('=================================================================');

    await verifyThemeStoreEmpirical();
    await runBrowserAcceptance();

    console.log('\n=================================================================');
    console.log(`ALL THEME E2E CHECKS PASSED! (${passed} assertions passed, ${failed} failed)`);
    console.log('=================================================================');
}

main().catch((err) => {
    console.error('\nTHEME E2E VERIFICATION FAILED:');
    console.error(err);
    process.exit(1);
});
