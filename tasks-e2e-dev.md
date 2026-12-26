# Playwright E2E Testing Plan — Development Suite (`tasks-e2e-dev.md`)

> **Role:** Principal QA & Playwright E2E Test Architect  
> **Target:** Intelligent AI Camera Hub (`AI-Camera-Integration` — Local Development / `APP_ENV=testing` Harness at `http://127.0.0.1:8000`)  
> **Companion Backlog:** [`tasks-e2e-prod.md`](./tasks-e2e-prod.md) (Production Read-Only Smoke & Opt-In Canary Suite against `https://camera-dev.8gategames.com/`)  
> **Date:** 2026-12-27  
> **Status Legend:** 🔲 Open · 🔄 In Progress · ✅ Completed  

---

## 1. Executive Summary & Architectural Scope

This backlog defines the **Development Playwright E2E test suite** and the **shared E2E foundation** (configs, fixtures, Page Object Models, contract-safe `data-testid` hooks, and shared read-only specs reused by [`tasks-e2e-prod.md`](./tasks-e2e-prod.md)).

### Complementing Existing PHPUnit Suites (Zero Blind Duplication)
- **What PHPUnit already covers:**
  - `tests/Feature/Milestone5LayoutAndA11yChallengeTest.php` and `tests/Feature/ThemeSystemContractTest.php` perform **static source-code regex checks** on Vue templates, Tailwind classes, WAI-ARIA attributes, `motion-reduce:animate-none`, `welcome.blade.php` pre-paint script ordering, `themeStore.js`, and `notify.js`.
  - `tests/Feature/E2E/Tier1..4` and 60+ `tests/Feature/*Test.php` files thoroughly verify Laravel API contracts, DB schema, RBAC/BOLA enforcement, payroll/attendance math, signed media TTLs, Reverb channel auth, and `FakeCameraGateway` jobs.
- **What this Playwright suite adds:**
  - Real Chromium execution (`1440×900` desktop + `390×844` mobile) covering computed CSS/WCAG contrast, real pre-paint FOUC under delayed JS, `@axe-core/playwright` DOM accessibility, keyboard focus order & modal trapping, Vue 3 + Pinia + `apiClient` full-stack form workflows, hash-tab routing across all **16 top-level tabs**, SweetAlert2 (`notify.js`) confirmation/toast flows, biometric file uploads, `@media print` badge rendering, signed `<img>` rendering under real `SecurityHeaders` CSP, Reverb WebSocket live UI updates, and zero uncaught `pageerror` / `console.error`.
  - Formally supersedes the ad-hoc `tests/theme_e2e_verify.mjs` script (which hardcodes a missing `/home/ubuntu/.hermes/.../chrome` path and mocks all `/api/**` routes).

### Hardware & MQTT Isolation Guarantee (Dev Safety)
- `App\Providers\AppServiceProvider` (`app/Providers/AppServiceProvider.php:19-24`) binds `FakeCameraGateway` automatically whenever `APP_ENV=testing` (otherwise `MqttCameraGateway` publishes real WAN MQTT commands).
- The Development `webServer` boots Laravel explicitly under `APP_ENV=testing` against the dedicated test database (`camera_hub_test` / SQLite test DB), guaranteeing **zero outbound MQTT commands** and **zero live HTTP/WebSocket calls** to physical edge cameras (`*.philyra.cloud` or LAN camera IPs).

---

## 2. Shared File, Directory & Script Contract

The following paths and scripts are shared verbatim with [`tasks-e2e-prod.md`](./tasks-e2e-prod.md) and MUST NOT diverge:

| Artifact Category | Canonical Paths / Names | Owner Backlog |
| :--- | :--- | :--- |
| **Playwright Configs** | `playwright.base.config.mjs`, `playwright.dev.config.mjs` | `tasks-e2e-dev.md` |
| **Prod Config** | `playwright.prod.config.mjs` | `tasks-e2e-prod.md` |
| **Env Templates** | `.env.playwright.dev.example` (committed); `.env.playwright.dev` (gitignored) | `tasks-e2e-dev.md` |
| **Prod Env Template** | `.env.playwright.prod.example` (committed); `.env.playwright.prod` (gitignored) | `tasks-e2e-prod.md` |
| **Gitignored Artifacts** | `.env.playwright.dev`, `.env.playwright.prod`, `playwright-report/`, `test-results/`, `tests/e2e/.auth/` | `tasks-e2e-dev.md` |
| **Fixtures** | `tests/e2e/fixtures/{env.mjs,auth.fixture.mjs,prod-safety.fixture.mjs,a11y-theme.fixture.mjs}` (`prod-safety.fixture.mjs` scaffolded/composed here, hardened in `tasks-e2e-prod.md`) | Shared |
| **Page Objects** | `tests/e2e/pages/*.page.mjs` | `tasks-e2e-dev.md` |
| **Auth Setup** | `tests/e2e/setup/auth.dev.setup.mjs` (`auth.prod.setup.mjs` in `tasks-e2e-prod.md`) | Split |
| **Shared Read-Only Specs** | `tests/e2e/shared/{health-and-security,auth-session,navigation-smoke,theme-and-fouc,a11y-and-responsive,media-and-telemetry-ui}.spec.mjs` | `tasks-e2e-dev.md` (reused by Prod) |
| **Dev-Only Specs** | `tests/e2e/dev/*.dev.spec.mjs` | `tasks-e2e-dev.md` |
| **Prod-Only Specs** | `tests/e2e/prod/{prod-smoke,prod-canary}.prod.spec.mjs` | `tasks-e2e-prod.md` |
| **NPM Scripts** | `test:e2e:dev`, `test:e2e:dev:ui`, `test:e2e:dev:headed`, `test:e2e:prod`, `test:e2e:prod:canary`, `test:e2e:report` | Shared (`package.json`) |
| **CI Workflow** | `.github/workflows/e2e.yml` (Dev PR/push job here; Prod scheduled/`workflow_dispatch` job in `tasks-e2e-prod.md`) | Shared |

---

## 3. Task Overview & Progress Tracker

| Task ID | Phase | Priority | Summary | Status |
| :--- | :--- | :--- | :--- | :---: |
| **E2E-DEV-01** | Phase 1 | P0 | Install `@playwright/test` & `@axe-core/playwright`, Chromium setup, `.gitignore`, NPM scripts | 🔲 |
| **E2E-DEV-02** | Phase 1 | P0 | Author `playwright.base.config.mjs`, `playwright.dev.config.mjs`, `.env.playwright.dev.example` & `APP_ENV=testing` + `PlaywrightDevSeeder` harness | 🔲 |
| **E2E-DEV-03** | Phase 2 | P0 | Build shared fixtures (`env.mjs`, `prod-safety.fixture.mjs` base, `auth.fixture.mjs`, `a11y-theme.fixture.mjs`) & flakiness-safe utilities | 🔲 |
| **E2E-DEV-04** | Phase 2 | P0 | Implement multi-role `storageState` setup (`auth.dev.setup.mjs`) & Page Object Models (`tests/e2e/pages/`) | 🔲 |
| **E2E-DEV-05** | Phase 2 | P0 | Add minimal, contract-safe `data-testid` hooks across 16 top-level tabs, sub-hubs & modals | 🔲 |
| **E2E-DEV-06** | Phase 3 | P0 | Shared read-only specs: Health/CSP, Auth Session & 16-Tab Navigation Smoke | 🔲 |
| **E2E-DEV-07** | Phase 3 | P0 | Shared read-only specs: Theme/FOUC/SweetAlert2, A11y/Responsive & Signed Media (supersedes `theme_e2e_verify.mjs`) | 🔲 |
| **E2E-DEV-08** | Phase 4 | P1 | Dev CRUD: Devices (`FakeCameraGateway`), Sync Tasks, Personnel & Employee Directory (with Biometric Upload) | 🔲 |
| **E2E-DEV-09** | Phase 4 | P1 | Dev CRUD: Attendance, Schedules (Shifts/Assignments/Holidays), Leave Workflow & Self-Service Portal | 🔲 |
| **E2E-DEV-10** | Phase 4 | P1 | Dev CRUD: Visitor Check-In Wizard, Watchlist, `@media print` Badge, Settings/RBAC, Payroll & Report Exports | 🔲 |
| **E2E-DEV-11** | Phase 4 | P1 | Dev Real-Time Telemetry (Reverb WS + Polling Fallback), Alerts, Stranger Snaps & Negative Auth/429 UX | 🔲 |
| **E2E-DEV-12** | Phase 5 | P2 | GitHub Actions Dev E2E CI Job (`.github/workflows/e2e.yml`) & Full Regression Gate Verification | 🔲 |

---

## 4. Detailed Engineering Tasks

### Phase 1: Foundation, Tooling & Test-Safe Harness (P0)

- [ ] **E2E-DEV-01: Install Playwright Tooling, Chromium Runtime, `.gitignore` & NPM Scripts**
  - **Priority:** P0 (Blocker for all Dev & Prod E2E tasks)
  - **Target Files:**
    - `package.json`
    - `package-lock.json`
    - `.gitignore`
  - **Objective:** Establish official `@playwright/test` and `@axe-core/playwright` dependencies, verify local Chromium execution without hardcoded foreign paths, ignore transient E2E secrets/artifacts, and register the canonical NPM scripts shared with `tasks-e2e-prod.md`.
  - **Action Items:**
    1. Install dev dependencies: `npm install -D @playwright/test @axe-core/playwright dotenv`.
    2. Install/align the Playwright Chromium binary matching the installed `@playwright/test` version via `npx playwright install chromium` (note: `~/.cache/ms-playwright/chromium-1255` and `/usr/bin/google-chrome` already exist on this workstation, so `install chromium` will reuse or align the exact revision cleanly; never hardcode `/home/ubuntu/.hermes/...`).
    3. Update `.gitignore` to add:
       ```gitignore
       # Playwright E2E
       .env.playwright.dev
       .env.playwright.prod
       playwright-report/
       test-results/
       tests/e2e/.auth/
       ```
    4. Add all six canonical scripts to `package.json`:
       - `"test:e2e:dev": "E2E_TARGET=dev playwright test --config=playwright.dev.config.mjs"`
       - `"test:e2e:dev:ui": "E2E_TARGET=dev playwright test --config=playwright.dev.config.mjs --ui"`
       - `"test:e2e:dev:headed": "E2E_TARGET=dev playwright test --config=playwright.dev.config.mjs --headed"`
       - `"test:e2e:prod": "E2E_TARGET=prod E2E_PROD_CANARY=false playwright test --config=playwright.prod.config.mjs"`
       - `"test:e2e:prod:canary": "E2E_TARGET=prod E2E_PROD_CANARY=true playwright test --config=playwright.prod.config.mjs tests/e2e/prod/prod-canary.prod.spec.mjs"`
       - `"test:e2e:report": "playwright show-report"`
  - **Acceptance Criteria:**
    - `npx playwright --version` succeeds locally and launches headless Chromium cleanly.
    - All 6 `test:e2e:*` scripts exist in `package.json` matching the shared contract verbatim.
    - `git status` ignores `playwright-report/`, `test-results/`, `tests/e2e/.auth/`, `.env.playwright.dev`, and `.env.playwright.prod`.
  - **Verification:**
    ```bash
    npx playwright --version
    node -e "import('playwright').then(async ({chromium}) => { const b = await chromium.launch(); await b.close(); console.log('Chromium OK'); })"
    npm run build
    ```

- [ ] **E2E-DEV-02: Author Base & Dev Playwright Configs, Env Template & `APP_ENV=testing` Server Harness**
  - **Priority:** P0
  - **Target Files:**
    - `playwright.base.config.mjs`
    - `playwright.dev.config.mjs`
    - `.env.playwright.dev.example`
    - `database/seeders/PlaywrightDevSeeder.php`
    - `scripts/e2e-dev-server.sh` (or inline `webServer` bootstrap command)
  - **Objective:** Configure a reproducible, hardware-safe Development Playwright environment that auto-boots Laravel at `http://127.0.0.1:8000` under `APP_ENV=testing` (`FakeCameraGateway`) with deterministic seeded data and desktop + mobile Chromium projects.
  - **Action Items:**
    1. Create `playwright.base.config.mjs` (ESM, matching `"type": "module"` in `package.json`) defining:
       - Shared timeouts (`timeout: 45_000`, `expect.timeout: 10_000`, `navigationTimeout: 20_000`).
       - Artifacts: `trace: 'on-first-retry'`, `screenshot: 'only-on-failure'`, `video: 'retain-on-failure'`.
       - Reporters: `[['list'], ['html', { open: 'never' }], ['junit', { outputFile: 'test-results/junit.xml' }]]`.
       - Browser launch options: Chromium with `--use-fake-ui-for-media-stream` and `--use-fake-device-for-media-stream` (enables deterministic `useBiometricCapture.js` testing when needed).
       - Viewport presets: Desktop `1440×900` (`chromium-desktop`) and Mobile `390×844` (`chromium-mobile`).
    2. Create `playwright.dev.config.mjs` extending `playwright.base.config.mjs`:
       - Loads `.env.playwright.dev` (falling back to `.env.playwright.dev.example` defaults for local dev) and enforces `E2E_TARGET=dev` (fails fast if pointed at `https://camera-dev.8gategames.com` or any non-local host unless `E2E_ALLOW_REMOTE_DEV=true`).
       - Configures `baseURL: process.env.E2E_BASE_URL || 'http://127.0.0.1:8000'`, `workers: process.env.CI ? 2 : 3`, `retries: process.env.CI ? 2 : 0`, `outputDir: 'test-results/dev'`, HTML report in `playwright-report/dev`.
       - Configures `webServer`: runs `npm run build` (or verifies `public/build/manifest.json`), resets/seeds the dedicated test DB with `php artisan migrate:fresh --seed --seeder=PlaywrightDevSeeder --env=testing`, and starts `php artisan serve --host=127.0.0.1 --port=8000 --env=testing` (`reuseExistingServer: !process.env.CI`).
       - Defines projects:
         - `setup-dev` (`testMatch: /setup\/auth\.dev\.setup\.mjs/`)
         - `dev-chromium-desktop` (`dependencies: ['setup-dev']`, matches `tests/e2e/shared/**/*.spec.mjs` + `tests/e2e/dev/**/*.dev.spec.mjs`, viewport `1440×900`)
         - `dev-chromium-mobile` (`dependencies: ['setup-dev']`, matches `tests/e2e/shared/{navigation-smoke,theme-and-fouc,a11y-and-responsive}.spec.mjs`, viewport `390×844`)
         - `dev-unauthenticated` (no `storageState`, matches unauthenticated/negative auth specs).
    3. Create `.env.playwright.dev.example` documenting `E2E_TARGET=dev`, `E2E_BASE_URL=http://127.0.0.1:8000`, `E2E_ALLOW_MUTATIONS=true`, and seeded account credentials (`admin@camera.hub`, `hr@camera.hub`, `security@camera.hub`, `employee@camera.hub` — password `password` from `RolesAndPermissionsSeeder.php:188-246`).
    4. Create `database/seeders/PlaywrightDevSeeder.php` (guarded to only run when `app()->environment('testing', 'local')`):
       - Calls `DatabaseSeeder` (`RolesAndPermissionsSeeder`, `SettingsSeeder`, `PayrollStatutorySeeder`, `ShiftSeeder`, `OrganizationStructureSeeder`).
       - Links an active `Employee` + `Shift` + `LeaveBalance` record to `employee@camera.hub` (so `#selfservice` and Leave/Attendance flows work out of the box without empty states).
       - Seeds 1 deterministic test `Device` (`CAM-E2E-001`), 2 `Personnel`, 1 `AccessLog` (with a real small JPEG on the `biometrics` disk for signed media verification), 1 `StrangerSnap`, 1 `DeviceAlert`, and 1 `SyncTask`.
  - **Acceptance Criteria:**
    - Running `playwright.dev.config.mjs` automatically boots Laravel with `APP_ENV=testing` where `app(CameraGatewayInterface::class)` resolves to `FakeCameraGateway`.
    - Zero MQTT broker connections or physical camera HTTP calls are required to boot and run the Dev harness.
    - `playwright.dev.config.mjs` refuses to run if `E2E_BASE_URL` targets `camera-dev.8gategames.com`.
  - **Verification:**
    ```bash
    php artisan db:seed --class=PlaywrightDevSeeder --env=testing
    npx playwright test --config=playwright.dev.config.mjs --list
    php artisan test --filter=CameraGatewayAndFactoriesTest
    ```

---

### Phase 2: Shared Fixtures, Multi-Role Auth, POMs & Contract-Safe `data-testid` Hooks (P0)

- [ ] **E2E-DEV-03: Build Shared Fixtures & Flakiness-Safe Utilities**
  - **Priority:** P0
  - **Target Files:**
    - `tests/e2e/fixtures/env.mjs`
    - `tests/e2e/fixtures/prod-safety.fixture.mjs`
    - `tests/e2e/fixtures/auth.fixture.mjs`
    - `tests/e2e/fixtures/a11y-theme.fixture.mjs`
  - **Objective:** Centralize environment loading, automatic Prod safety-firewall composition, runtime error/CSP collectors, SweetAlert2 & debounce helpers, external camera route blocking (`*.philyra.cloud`), and theme/luminance/axe-core utilities reused by both Dev and Prod suites.
  - **Action Items:**
    1. **`env.mjs`:** Typed env loader reading `.env.playwright.dev` or `.env.playwright.prod` based on `E2E_TARGET`, validating URL scheme/origin, and exposing `isDev`, `isProd`, `baseURL`, `credentials`, and `e2ePrefix` (`E2E-`).
    2. **`prod-safety.fixture.mjs` (Base Interface & Automatic Composition):**
       - Scaffold `prod-safety.fixture.mjs` exporting a base `test` fixture with an automatic `prodNetworkFirewall` (`{ auto: true }`) that acts as a clean no-op when `E2E_TARGET !== 'prod'`, and provides the exact composition hook hardened by `E2E-PROD-03` in `tasks-e2e-prod.md`.
       - Compose `auth.fixture.mjs` and `a11y-theme.fixture.mjs` on top of `prod-safety.fixture.mjs` so **every shared spec in `tests/e2e/shared/*.spec.mjs` automatically inherits `prodNetworkFirewall`** whenever executed under `playwright.prod.config.mjs`.
    3. **`auth.fixture.mjs`:**
       - Extends the composed `prod-safety.fixture.mjs` `test` with role-scoped page/context fixtures (`adminPage`, `hrPage`, `securityPage`, `employeePage`) backed by cached `storageState` files in `tests/e2e/.auth/`.
       - Provides `apiRequestAs(role)` helper that extracts `auth_token` from the role's `storageState` `localStorage` (falling back to cookie auth if `SEC-31` migrates tokens to HttpOnly cookies) for fast test setup/teardown cleanup.
       - Automatically attaches a route block on `https://*.philyra.cloud/**`, `http://*.philyra.cloud/**`, `wss://*.philyra.cloud/**`, and Google Fonts in offline/CI runs so external camera hosts are never probed.
       - Attaches a global `pageerror` + `console.error` + `securitypolicyviolation` collector (explicitly filtering benign Reverb/Pusher disconnect logs ONLY when `E2E_REVERB_ACTIVE !== 'true'`, never swallowing app/CSP/Vue errors).
    4. **`a11y-theme.fixture.mjs`:**
       - Ports the `oklch`/`oklab`/`rgb` color parser and WCAG relative luminance/contrast helpers from `tests/theme_e2e_verify.mjs:80-170`.
       - Wraps `@axe-core/playwright` (`AxeBuilder`) configured for `['wcag2a', 'wcag2aa']` with clean failure formatting.
       - Exports flakiness-safe UI helpers directly mitigating `#6` traps:
         - `waitForSwal(page, { action: 'confirm' | 'cancel' | 'dismiss' })` — waits for `.swal2-popup` visibility, clicks `.swal2-confirm`/`.swal2-cancel`, and waits for `.swal2-container` detachment + `!document.body.classList.contains('swal2-shown')`.
         - `waitForSkeletonsHidden(page)` — waits for `[aria-busy="true"]` (e.g., `App.vue:305` KPI loading wrapper) and `.animate-pulse` skeleton placeholders / loading spinners to detach instead of using `networkidle` (forbidden due to Reverb WS & 1s/4s `setInterval` timers).
         - `fillAndWaitForSearch(page, locator, term, apiPathRegex)` — types into debounced search inputs (250–300ms) and awaits the matching `GET` API response via `page.waitForResponse`.
         - `stubWindowPrint(page)` — replaces `window.print` via `addInitScript` so print triggers never stall headless Chromium.
  - **Acceptance Criteria:**
    - Zero uses of `page.waitForLoadState('networkidle')` or arbitrary `waitForTimeout` in fixture helpers.
    - All shared specs importing from `auth.fixture.mjs` or `a11y-theme.fixture.mjs` automatically compose `prod-safety.fixture.mjs` (`prodNetworkFirewall`).
    - All fixtures support both `localStorage` Bearer tokens (current `authStore.js`) and cookie sessions (future `SEC-31`).
    - Any uncaught JS error or CSP violation fails the active test automatically.
  - **Verification:**
    ```bash
    node --check tests/e2e/fixtures/env.mjs tests/e2e/fixtures/prod-safety.fixture.mjs tests/e2e/fixtures/auth.fixture.mjs tests/e2e/fixtures/a11y-theme.fixture.mjs
    ```

- [ ] **E2E-DEV-04: Implement Multi-Role `storageState` Setup & Page Object Models**
  - **Priority:** P0
  - **Target Files:**
    - `tests/e2e/setup/auth.dev.setup.mjs`
    - `tests/e2e/pages/LoginPage.page.mjs`
    - `tests/e2e/pages/AppShell.page.mjs`
    - `tests/e2e/pages/DevicesPage.page.mjs`
    - `tests/e2e/pages/PersonnelPage.page.mjs`
    - `tests/e2e/pages/EmployeesPage.page.mjs`
    - `tests/e2e/pages/AttendanceHub.page.mjs`
    - `tests/e2e/pages/ScheduleHub.page.mjs`
    - `tests/e2e/pages/LeaveHub.page.mjs`
    - `tests/e2e/pages/VisitorHub.page.mjs`
    - `tests/e2e/pages/SettingsHub.page.mjs`
    - `tests/e2e/pages/ReportsPayroll.page.mjs`
  - **Objective:** Authenticate each RBAC role once before parallel workers start (preventing `10/min` login throttling and `5-failure` lockouts) and encapsulate locators/interactions in maintainable POMs.
  - **Action Items:**
    1. Implement `tests/e2e/setup/auth.dev.setup.mjs`:
       - Logs in via the real `LoginPage.vue` form (typing email + password from `.env.playwright.dev` — **never clicking quick-fill buttons**, ensuring resilience when `SEC-28` removes them) for 4 roles: `super-admin`, `hr-manager`, `security`, and `employee`.
       - Waits for `#sidebar-nav` to become visible and `localStorage.getItem('auth_token')` to be populated.
       - Saves `storageState` JSON to `tests/e2e/.auth/dev-{admin,hr,security,employee}.json` (4 total logins per run — well under the `10/min` throttle).
    2. Implement POM classes under `tests/e2e/pages/` targeting **only active `resources/js/views/*` and `resources/js/components/*`** (explicitly ignoring unused legacy `components/devices/DeviceManager.vue`, `components/personnel/PersonnelManager.vue`, `components/telemetry/LiveTelemetry.vue`):
       - `AppShell.page.mjs`: handles desktop sidebar & mobile drawer (`390×844`), switching all 16 tabs (`#live`, `#strangers`, `#alerts`, `#devices`, `#selfservice`, `#attendance`, `#leave`, `#employees`, `#schedules`, `#visitors`, `#personnel`, `#logs`, `#reports`, `#payroll`, `#sync`, `#settings`), KPI header cards, `ThemeSwitcher`, `NotificationBell`, and `UserProfileModal` / logout.
       - Domain POMs encapsulate modal open/submit, tablist sub-navigation (`role="tab"`), debounced search, pagination, and `E2E-` record cleanup helpers.
  - **Acceptance Criteria:**
    - `setup-dev` project completes in `< 15s` and emits all 4 valid `storageState` files containing `auth_token`, `auth_user`, `auth_roles`, and `auth_permissions`.
    - Subsequent test specs reuse `storageState` without hitting `/api/auth/login` again.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs --project=setup-dev
    ls -la tests/e2e/.auth/dev-*.json
    ```

- [ ] **E2E-DEV-05: Add Minimal, Contract-Safe `data-testid` Hooks Across 16 Tabs, Sub-Hubs & Modals**
  - **Priority:** P0
  - **Target Files:**
    - `resources/js/views/LoginPage.vue`
    - `resources/js/App.vue`
    - `resources/js/views/{LiveTelemetry,StrangerSnapsMonitor,DeviceAlertsCenter,DeviceManager,PersonnelManager,AccessLogsHistory,SyncTasksMonitor,SelfServicePortal}.vue`
    - `resources/js/components/{attendance/AttendanceHub,leave/LeaveHub,employees/EmployeeDirectory,employees/EmployeeFormModal,schedules/ScheduleHub,visitors/VisitorHub,visitors/VisitorCheckInWizard,visitors/VisitorBadge,reports/ReportsHub,payroll/PayrollHub,settings/SettingsHub,notifications/NotificationBell}.vue`
  - **Objective:** Close the critical `data-testid` gap (currently only `ThemeSwitcher.vue` has `data-testid`) with lightweight, semantic hooks so E2E selectors never break on copy/styling tweaks — while strictly preserving all PHPUnit regex contract tests and Dark/Light/System theme compliance.
  - **Action Items:**
    1. Add `data-testid` attributes to high-churn interactive anchors (preferring WAI-ARIA `getByRole`/`getByLabel` where already clean, and adding `data-testid` where ambiguous):
       - `LoginPage.vue`: `login-email`, `login-password`, `login-submit`, `login-error`, `forgot-password-trigger`.
       - `App.vue`: `nav-tab-${item.id}` on each of the 16 sidebar buttons, `mobile-menu-toggle`, `kpi-cards-grid`, `user-menu-trigger`, `logout-button`.
       - Primary views & modals: root view container (`view-${id}`), primary create/add CTA (`btn-add-device`, `btn-add-personnel`, `btn-add-employee`, `btn-checkin-visitor`, `btn-apply-leave`, `btn-add-shift`, `btn-add-holiday`, etc.), search inputs, modal submit buttons, and `#printable-badge` root.
    2. **CRITICAL CONTRACT SAFETY GUARD:** Do **NOT** alter existing `class="..."` attribute ordering, `v-if`/`v-else-if` syntax, or `role`/`aria-*` attributes asserted by `Milestone5LayoutAndA11yChallengeTest.php` (notably `AttendanceDashboard.vue`, `AttendanceHub.vue`, `ScheduleHub.vue`, `VisitorHub.vue`, `SettingsHub.vue`, `LeaveCalendarView.vue`, `App.vue`) or `ThemeSystemContractTest.php` (`welcome.blade.php`, `ThemeSwitcher.vue`, `LoginPage.vue`, `App.vue`).
    3. Verify all touched `.vue` files remain compliant with `AGENTS.md` Dark/Light/System theme rules and `motion-reduce:animate-none`.
  - **Acceptance Criteria:**
    - Every one of the 16 top-level navigation tabs, login controls, and primary CRUD modal triggers has a stable `data-testid` or unique accessible role/name.
    - Both PHPUnit frontend contract test suites and `npm run build` pass with zero warnings/errors.
  - **Verification:**
    ```bash
    npm run build
    php artisan test --filter=Milestone5LayoutAndA11yChallengeTest
    php artisan test --filter=ThemeSystemContractTest
    ```

---

### Phase 3: Shared Read-Only Suite (Runs on Both Dev & Prod) (P0)

> Every spec in `tests/e2e/shared/` MUST remain **100% read-only** (zero writes, zero camera-probing `GET` endpoints, zero login brute-force) so `playwright.prod.config.mjs` in [`tasks-e2e-prod.md`](./tasks-e2e-prod.md) can execute them safely against `https://camera-dev.8gategames.com/`.

- [ ] **E2E-DEV-06: Implement Shared Health/Security, Auth Session & 16-Tab Navigation Smoke Specs**
  - **Priority:** P0
  - **Target Files:**
    - `tests/e2e/shared/health-and-security.spec.mjs`
    - `tests/e2e/shared/auth-session.spec.mjs`
    - `tests/e2e/shared/navigation-smoke.spec.mjs`
  - **Objective:** Verify HTTP availability, defensive security headers/CSP, session hydration & RBAC menu visibility, and clean rendering of all 16 top-level tabs and their nested sub-hubs.
  - **Action Items:**
    1. **`health-and-security.spec.mjs`:**
       - `GET /` returns HTTP `200`, renders Blade shell with `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, and `Content-Security-Policy` (no bare `ws:`/`wss:` wildcards).
       - Unauthenticated visit renders `LoginPage.vue` (not `#sidebar-nav`); unauthenticated `GET /api/devices` returns HTTP `401` JSON (never 500 or redirect loop).
       - Zero `pageerror`, `console.error`, failed Vite asset requests (`404`/`5xx`), or CSP violations.
    2. **`auth-session.spec.mjs`:**
       - Authenticated `storageState` hydrates `/api/auth/user`, displays user identity & role badge in header, persists across full `page.reload()`, and opens `UserProfileModal` read-only.
       - On Dev (`isDev`), verifies RBAC sidebar scoping across `super-admin` (all 16 tabs), `hr-manager` (HR/Attendance/Payroll visible, System Admin hidden where restricted), `security` (Devices/Telemetry/Visitors visible), and `employee` (`#selfservice` visible, admin tabs hidden).
       - **Dev-only server-side logout sub-test (`if (isDev)`):** Using a fresh isolated login context (never touching the shared `storageState` token), clicks logout, confirms `POST /api/auth/logout` clears auth state, and verifies return to `LoginPage.vue`. **Skipped on Prod** (`!isDev`) because `AuthController::logout` revokes `currentAccessToken()` server-side and performing an extra login would violate `E2E-PROD-02`'s single-login guarantee — on Prod, `auth-session.spec.mjs` verifies session hydration, reload persistence, and read-only `UserProfileModal` only.
    3. **`navigation-smoke.spec.mjs`:**
       - Iterates through all **16 top-level tabs** (`#live`, `#strangers`, `#alerts`, `#devices`, `#selfservice`, `#attendance`, `#leave`, `#employees`, `#schedules`, `#visitors`, `#personnel`, `#logs`, `#reports`, `#payroll`, `#sync`, `#settings`) that are visible for the active user's role.
       - For each tab: waits for skeleton detachment, asserts non-empty `<main>` content, zero unexpected `.swal2-popup` error modals, zero `5xx` API responses, and hash/localStorage (`camera_hub_active_tab`) sync.
       - Traverses nested sub-hub tabs via `role="tab"`: `AttendanceHub` (`dashboard`, `roster`), `LeaveHub` (`requests`, `regularizations`, `types-balances`), `ScheduleHub` (`shifts`, `assignments`, `holidays`), `VisitorHub` (`dashboard`, `watchlist`), `PayrollHub` (`runs`, `summary`, `policy`, `compensation`, `payslips`), `SettingsHub` (`departments`, `access-groups`, `users`, `roles`, `system`, `channels`, `audit`), `SelfServicePortal` (`leaves`, `regularizations`, `overtime`, `payslips`).
  - **Acceptance Criteria:**
    - All 3 shared specs pass cleanly against local Dev (`1440×900` and `390×844` for navigation smoke) with zero mutating HTTP requests.
    - Server-side logout sub-test is gated behind `if (isDev)` using a fresh isolated login context so neither Dev parallel workers nor Prod's single-login `prod-user.json` token can be invalidated.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs tests/e2e/shared/health-and-security.spec.mjs tests/e2e/shared/auth-session.spec.mjs tests/e2e/shared/navigation-smoke.spec.mjs
    ```

- [ ] **E2E-DEV-07: Implement Shared Theme/FOUC/SweetAlert2, A11y/Responsive & Signed Media Specs (Supersedes `tests/theme_e2e_verify.mjs`)**
  - **Priority:** P0
  - **Target Files:**
    - `tests/e2e/shared/theme-and-fouc.spec.mjs`
    - `tests/e2e/shared/a11y-and-responsive.spec.mjs`
    - `tests/e2e/shared/media-and-telemetry-ui.spec.mjs`
    - `tests/theme_e2e_verify.mjs` (mark deprecated header or remove once superseded)
  - **Objective:** Deliver full real-browser verification of `AGENTS.md` Dark/Light/System theme compliance, WCAG AA accessibility, mobile responsiveness, and signed biometric media rendering — replacing the ad-hoc `tests/theme_e2e_verify.mjs`.
  - **Action Items:**
    1. **`theme-and-fouc.spec.mjs`:**
       - **Pre-paint FOUC check:** Sets `localStorage['camera_hub_theme'] = 'dark'`, delays `**/build/assets/*.js` by 400ms on reload (`waitUntil: 'commit'`), asserts `.dark`, `dataset.theme === 'dark'`, `colorScheme === 'dark'`, and dark computed `body` luminance (`< 0.15`) BEFORE `#app` mounts.
       - **LoginPage & AppShell ThemeSwitcher:** Toggles Light → Dark → System; verifies `pinnacle-logo-light.svg` ↔ `pinnacle-logo-dark.svg` swap; tests `ArrowRight`/`ArrowLeft` roving keyboard focus; verifies `emulateMedia({ colorScheme: 'dark' | 'light' })` live System updates and persistence across reload.
       - **SweetAlert2 dynamic theming:** Triggers a read-only SweetAlert2 modal (e.g., LoginPage "Forgot password?" info dialog or non-mutating info trigger) in both Light (`luminance > 0.85`) and Dark (`luminance < 0.15`) modes, asserting readable title contrast.
       - **Cross-tab Light & Dark audit:** Sweeps all 16 visible tabs in both Light and Dark modes verifying computed shell/sidebar/header/heading luminance and zero unstyled white islands in Dark mode.
    2. **`a11y-and-responsive.spec.mjs`:**
       - Runs `@axe-core/playwright` (`wcag2a`, `wcag2aa`) on `LoginPage` and key authenticated hubs in both Light and Dark modes (zero `critical` or `serious` violations).
       - Verifies `role="tablist"` / `role="tab"` / `role="tabpanel"` keyboard behavior across `AttendanceHub`, `ScheduleHub`, `VisitorHub`, and `SettingsHub`.
       - Tests `page.emulateMedia({ reducedMotion: 'reduce' })` verifying animations respect `motion-reduce:animate-none`.
       - Mobile viewport (`390×844`): verifies sidebar starts collapsed, hamburger opens drawer + backdrop closes it, and zero horizontal document overflow (`scrollWidth <= clientWidth + 2`) on key views.
    3. **`media-and-telemetry-ui.spec.mjs`:**
       - Opens `#logs`, `#strangers`, `#alerts`, `#personnel`, and `#sync` read-only.
       - Verifies rendered biometric/avatar `<img>` elements using `/api/media/...` signed URLs load with `complete === true && naturalWidth > 0` (HTTP `200`, never `401` or CSP-blocked).
       - Verifies table/empty-state rendering, filter controls, and pagination UI without mutating any records.
    4. Mark `tests/theme_e2e_verify.mjs` as deprecated (pointing to `npm run test:e2e:dev -- tests/e2e/shared/theme-and-fouc.spec.mjs`) or retire it cleanly once parity is verified.
  - **Acceptance Criteria:**
    - Every assertion previously in `tests/theme_e2e_verify.mjs` is covered by `theme-and-fouc.spec.mjs` against real Laravel APIs (no hardcoded `/api/**` mocking).
    - Zero `critical`/`serious` axe-core violations in Light and Dark modes.
    - Signed media images load cleanly under `SecurityHeaders` CSP.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs tests/e2e/shared/theme-and-fouc.spec.mjs tests/e2e/shared/a11y-and-responsive.spec.mjs tests/e2e/shared/media-and-telemetry-ui.spec.mjs
    ```

---

### Phase 4: Development Full-Stack CRUD, Real-Time & Negative Suites (P1)

> All specs in `tests/e2e/dev/*.dev.spec.mjs` MUST:
> - Prefix every created record with `E2E-<runId>-` (or unique numeric `customize_id` range `900000–999999`).
> - Execute deterministic cleanup in `afterEach` / `try...finally` via UI or `apiRequestAs('admin')` so retries and repeated local runs stay idempotent.
> - NEVER be matched by `playwright.prod.config.mjs`.

- [ ] **E2E-DEV-08: Dev CRUD — Devices (`FakeCameraGateway`), Sync Tasks, Personnel & Employee Directory**
  - **Priority:** P1
  - **Target Files:**
    - `tests/e2e/dev/devices-and-sync.dev.spec.mjs`
    - `tests/e2e/dev/personnel-and-employees.dev.spec.mjs`
    - `tests/e2e/fixtures/assets/sample-face.jpg` (tiny deterministic valid JPEG fixture for upload tests)
  - **Objective:** Verify end-to-end device lifecycle, hardware-safe `FakeCameraGateway` command & sync outbox UX, biometric face library enrollment, and employee CRUD with real file uploads.
  - **Action Items:**
    1. **`devices-and-sync.dev.spec.mjs`:**
       - Register a new `E2E-CAM-<id>` device via `DeviceManager.vue` modal (`http`, local dummy IP `192.0.2.10` RFC 5737 test-net), verify table persistence across reload, edit device name/role, trigger safe command actions (`test-connection`, `sync-time`) backed by `FakeCameraGateway`, verify SweetAlert2 toast feedback, and delete via SweetAlert2 confirm modal.
       - Verify `SyncTasksMonitor.vue` (`#sync`) displays generated `sync_tasks` rows, supports status filtering, and handles retry action cleanly via `FakeCameraGateway`.
       - Verify `DeviceAuditModal` and `BulkCampaignProgressModal` open/close cleanly with `role="dialog"` + `aria-modal="true"`.
    2. **`personnel-and-employees.dev.spec.mjs`:**
       - **Personnel (`#personnel`):** Enroll a new `E2E-Person-<id>` record with `sample-face.jpg` via `setInputFiles`, verify photo preview + signed `/api/media/` thumbnail rendering after save, search using `fillAndWaitForSearch`, update whitelist/blacklist type, and delete via SweetAlert2 confirmation.
       - **Employees (`#employees`):** Create `E2E-Emp-<id>` via `EmployeeFormModal.vue` (assigning department, designation, shift, and avatar upload), verify `EmployeeProfileModal.vue` displays full details, edit status/shift, verify automatic `Personnel` sync link, and delete cleanly in `finally`.
       - Confirm `.svg` upload rejection UX on **Personnel** (`#personnel`, enforced today by `SEC-15`): attempting to upload a `.svg` file triggers validation error feedback cleanly without crashing UI. *(Note: equivalent `.svg` upload rejection on Employee avatars in `EmployeeFormModal.vue` is tracked under open security task `SEC-26` in `tasks-security.md`; add the Employee `.svg` sub-assertion once `SEC-26` is resolved.)*
  - **Acceptance Criteria:**
    - Full create → read → search → update → delete lifecycle verified in browser for Devices, Personnel, and Employees.
    - Biometric JPEG uploads render via signed `/api/media/...` URLs; `FakeCameraGateway` handles all triggered sync jobs with zero real MQTT traffic.
    - Zero `E2E-` orphan rows remain after test completion.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs tests/e2e/dev/devices-and-sync.dev.spec.mjs tests/e2e/dev/personnel-and-employees.dev.spec.mjs
    ```

- [ ] **E2E-DEV-09: Dev CRUD — Attendance, Schedules, Leave Workflow & Self-Service Portal**
  - **Priority:** P1
  - **Target Files:**
    - `tests/e2e/dev/attendance-and-schedules.dev.spec.mjs`
    - `tests/e2e/dev/leave-and-selfservice.dev.spec.mjs`
  - **Objective:** Verify end-to-end workforce management flows across multiple RBAC roles (`employee` → `hr-manager` / `super-admin`), including shifts, holidays, manual attendance entry, leave application/approval, and self-service visibility.
  - **Action Items:**
    1. **`attendance-and-schedules.dev.spec.mjs`:**
       - **Schedules (`#schedules`):** Create a custom `E2E-Shift-<id>` in `ShiftManager.vue`, assign it in `ShiftAssignment.vue`, create and delete an `E2E-Holiday-<id>` in `HolidayCalendar.vue` (verifying date formatting and persistence).
       - **Attendance (`#attendance`):** Verify 6 KPI metric cards render without layout shift, switch to `DailyAttendanceRoster.vue`, submit a `ManualAttendanceEntry.vue` punch for the seeded test employee, verify roster row updates and `EmployeeAttendanceCalendar.vue` reflects the entry, then clean up.
    2. **`leave-and-selfservice.dev.spec.mjs`:**
       - **Multi-role workflow:** Using `employeePage` (`employee@camera.hub`), open `#selfservice` → `leaves`, inspect `LeaveBalanceWidget`, submit a new `LeaveRequestForm` with reason `E2E-Leave-<id>` for future dates, and verify it appears as `Pending`.
       - Switch to `hrPage` (`hr@camera.hub`), open `#leave` → `LeaveApprovalQueue.vue`, locate `E2E-Leave-<id>`, approve via SweetAlert2 confirmation, and verify status transitions to `Approved` and appears in `LeaveCalendarView.vue`.
       - Switch back to `employeePage`, verify updated status & deducted leave balance in `#selfservice`, and verify `regularizations` tab renders cleanly.
  - **Acceptance Criteria:**
    - Cross-role `employee` → `hr-manager` leave request & approval flow passes end-to-end using two isolated browser contexts (`employeePage` + `hrPage`).
    - All created shifts, holidays, manual punches, and leave requests are cleaned up in `finally`.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs tests/e2e/dev/attendance-and-schedules.dev.spec.mjs tests/e2e/dev/leave-and-selfservice.dev.spec.mjs
    ```

- [ ] **E2E-DEV-10: Dev CRUD — Visitor Check-In Wizard, Watchlist, `@media print` Badge, Settings/RBAC, Payroll & Reports**
  - **Priority:** P1
  - **Target Files:**
    - `tests/e2e/dev/visitors-and-badge.dev.spec.mjs`
    - `tests/e2e/dev/settings-rbac-payroll-reports.dev.spec.mjs`
  - **Objective:** Verify visitor check-in/out & printable badge contrast under Dark mode, organizational settings & RBAC user/role management, and payroll/report export downloads.
  - **Action Items:**
    1. **`visitors-and-badge.dev.spec.mjs`:**
       - Complete `VisitorCheckInWizard.vue` (`#visitors`) for `E2E-Visitor-<id>` with `sample-face.jpg`, host selection, and purpose; verify active visit appears in `VisitorDashboard.vue` (backed by `FakeCameraGateway` for `VisitorSyncService`).
       - Open `VisitorBadge.vue`, enable **Dark mode**, stub `window.print()`, switch Playwright to `page.emulateMedia({ media: 'print' })`, and assert `#printable-badge` renders crisp dark text on a white background regardless of UI Dark mode (`AGENTS.md` §1.1.4).
       - Check out the visitor via SweetAlert2 confirm and verify `WatchlistManager.vue` search/block/unblock flow + cleanup.
    2. **`settings-rbac-payroll-reports.dev.spec.mjs`:**
       - **Settings (`#settings`):** Create → edit → delete an `E2E-Dept-<id>` in `DepartmentManager.vue`; verify `AccessGroupManager.vue`, `SystemSettings.vue`, `RolesAndPermissionsManager.vue`, `UserManagement.vue`, and `AuditLogViewer.vue` (confirming the dept mutation recorded an audit log entry!).
       - **Reports (`#reports`) & Payroll (`#payroll`):** Load `AttendanceReports.vue` daily/monthly views, trigger CSV export and assert Playwright `download` event returns a non-empty valid file with expected headers (and no CSV formula injection); verify `PayrollHub.vue` tabs (`runs`, `summary`, `policy`, `compensation`, `payslips`) render without errors.
  - **Acceptance Criteria:**
    - `#printable-badge` passes print-media white-background/dark-ink assertion even when Dark theme is active.
    - Audit log records E2E settings mutations; report download produces a valid non-empty file.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs tests/e2e/dev/visitors-and-badge.dev.spec.mjs tests/e2e/dev/settings-rbac-payroll-reports.dev.spec.mjs
    ```

- [ ] **E2E-DEV-11: Dev Real-Time Telemetry (Reverb WS + Polling Fallback), Alerts, Stranger Snaps & Negative Auth/429 UX**
  - **Priority:** P1
  - **Target Files:**
    - `tests/e2e/dev/realtime-telemetry-and-alerts.dev.spec.mjs`
    - `tests/e2e/dev/auth-negative-and-ratelimit.dev.spec.mjs`
  - **Objective:** Validate live dashboard ingestion & UI updates (both Reverb WebSocket delivery and graceful 4s fallback polling), stranger enrollment & alert resolution UX, and negative authentication / HTTP 429 rate-limit feedback (strictly Dev-only).
  - **Action Items:**
    1. **`realtime-telemetry-and-alerts.dev.spec.mjs`:**
       - Open `#live` (`LiveTelemetry.vue`), POST a synthetic verification webhook payload to `/Subscribe/Verify` (or `/api/Subscribe/Verify` with local test auth), and verify the new scan row appears live in the UI (via Reverb WebSocket when running, or within the 4s fallback polling cycle without manual reload — never using `networkidle`).
       - Open `#strangers` (`StrangerSnapsMonitor.vue`), verify seeded stranger snap renders via signed URL, and test the "Enroll as Personnel" modal workflow (with cleanup).
       - Open `#alerts` (`DeviceAlertsCenter.vue`), acknowledge/resolve the seeded alert, verify badge count updates in `#sidebar-nav` and `NotificationBell.vue` opens cleanly.
    2. **`auth-negative-and-ratelimit.dev.spec.mjs` (Project: `dev-unauthenticated` ONLY):**
       - Invalid password displays inline `login-error` message (HTTP `401`) without crashing.
       - Deactivated user account receives HTTP `403` error notice.
       - Submitting >5 consecutive failed logins for a dedicated throwaway email (`e2e-ratelimit-test@example.com`) triggers HTTP `429` rate-limit feedback cleanly (NEVER uses `admin@camera.hub` so valid logins are never locked out; NEVER runs in Prod).
       - Expired/tampered `auth_token` in `localStorage` triggers `apiClient` `401` interceptor → clears `localStorage` → transitions back to `LoginPage.vue`.
  - **Acceptance Criteria:**
    - Live telemetry reflects newly ingested scans automatically without page reload.
    - Negative auth and 429 rate-limit UX pass cleanly without locking out any seeded role account.
  - **Verification:**
    ```bash
    npx playwright test --config=playwright.dev.config.mjs tests/e2e/dev/realtime-telemetry-and-alerts.dev.spec.mjs tests/e2e/dev/auth-negative-and-ratelimit.dev.spec.mjs
    ```

---

### Phase 5: CI/CD Integration & Full Regression Gate (P2)

- [ ] **E2E-DEV-12: Author GitHub Actions Dev E2E CI Job & Run Full Verification Gauntlet**
  - **Priority:** P2
  - **Target Files:**
    - `.github/workflows/e2e.yml` (Dev PR/push job; Prod scheduled/`workflow_dispatch` job added by `tasks-e2e-prod.md`)
    - `docs/testing/playwright-e2e.md` (concise developer quickstart linking Dev & Prod commands)
  - **Objective:** Automate the Development Playwright E2E suite on pull requests and pushes to main branches, uploading HTML reports, traces, and screenshots on failure, and verify full compatibility with all existing PHPUnit & Vite build gates.
  - **Action Items:**
    1. Create `.github/workflows/e2e.yml` with an `e2e-dev` job triggered on `pull_request` and `push` to `main`/`develop`:
       - Services: PostgreSQL 16 (`camera_hub_test`) + Redis 7 (matching `phpunit.pgsql.xml` / `.env.testing`), or SQLite fallback.
       - Steps: Checkout → Setup PHP 8.3 + Composer cache → Setup Node 22 + npm cache → `composer install --no-interaction` → `npm ci && npm run build` → `npx playwright install --with-deps chromium` (cached `~/.cache/ms-playwright`) → Copy `.env.testing` & `.env.playwright.dev.example` → `php artisan key:generate --env=testing` → `npm run test:e2e:dev`.
       - Upload `playwright-report/dev/` and `test-results/dev/` via `actions/upload-artifact@v4` with `if: always()` (retention 14 days).
       - Leave a clearly demarcated section/job slot for `e2e-prod` (authored in `tasks-e2e-prod.md`).
    2. Author `docs/testing/playwright-e2e.md` documenting local Dev run commands, debugging with `--ui` / `--headed` / `show-report`, `APP_ENV=testing` `FakeCameraGateway` safety, and pointer to `tasks-e2e-prod.md` for Production smoke runs.
    3. Execute the full verification gauntlet locally: Vite build, PHPUnit layout/theme contract tests, full PHPUnit suite, and full Playwright Dev suite.
  - **Acceptance Criteria:**
    - `.github/workflows/e2e.yml` passes YAML syntax validation and defines an isolated, reproducible `e2e-dev` pipeline.
    - Full local gauntlet (`npm run build`, `php artisan test`, `npm run test:e2e:dev`) passes 100% green with zero flaky retries required.
  - **Verification:**
    ```bash
    npm run build
    php artisan test --filter=Milestone5LayoutAndA11yChallengeTest
    php artisan test --filter=ThemeSystemContractTest
    php artisan test
    npm run test:e2e:dev
    ```

---

## 5. Dependency DAG & Recommended Execution Order

```text
E2E-DEV-01 (Tooling, Chromium, .gitignore, NPM Scripts)
    │
    ▼
E2E-DEV-02 (Base/Dev Configs, .env.playwright.dev.example, APP_ENV=testing + PlaywrightDevSeeder)
    │
    ├───────────────────────────────┐
    ▼                               ▼
E2E-DEV-03 (Shared Fixtures &    E2E-DEV-05 (Contract-Safe data-testid Hooks
 Flakiness Helpers)               + PHPUnit Contract Regression Gate)
    │                               │
    ▼                               │
E2E-DEV-04 (Multi-Role storageState │
 & Page Object Models)              │
    └──────────────┬────────────────┘
                   ▼
    ┌──────────────┴──────────────┐
    ▼                             ▼
E2E-DEV-06 (Shared Health,    E2E-DEV-07 (Shared Theme/FOUC/Swal,
 Auth & 16-Tab Nav Smoke)      A11y/Responsive & Signed Media)
    └──────────────┬──────────────┘
                   │  ◄── Unblocks tasks-e2e-prod.md (E2E-PROD-*)!
                   ▼
    ┌──────────────┼──────────────┬──────────────┐
    ▼              ▼              ▼              ▼
E2E-DEV-08     E2E-DEV-09     E2E-DEV-10     E2E-DEV-11
(Devices,      (Attendance,   (Visitors,     (Reverb/Polling,
 Personnel,     Schedules,     Print Badge,   Alerts, Strangers,
 Employees)     Leave/ESS)     Settings/Pay)  Negative/429 Auth)
    └──────────────┴──────────────┴──────────────┘
                   │
                   ▼
            E2E-DEV-12 (GitHub Actions Dev CI + Full Gauntlet)
```

### Mandatory Regression Checklist Before Closing Any Task in This Backlog
1. `npm run build` completes with zero errors.
2. `php artisan test --filter=Milestone5LayoutAndA11yChallengeTest` passes (100% intact WAI-ARIA & skeleton contracts).
3. `php artisan test --filter=ThemeSystemContractTest` passes (100% intact Dark/Light/System theme & pre-paint FOUC contracts).
4. Zero real MQTT packets or `*.philyra.cloud` hardware calls occur during `npm run test:e2e:dev`.
5. Zero `E2E-` test records or temporary files remain uncleaned after suite execution.
