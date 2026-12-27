# Playwright E2E Testing Task Backlog — Production Environment (`tasks-e2e-prod.md`)

> **Project:** Intelligent AI Camera Hub (`AI-Camera-Integration`)  
> **Target Environment:** Production (`https://camera-dev.8gategames.com/`)  
> **Browser & Viewports:** Chromium — Desktop (`1440×900`) & Mobile (`390×844`)  
> **Mutation Policy:** **Read-only by default** · Optional opt-in canary CRUD (`E2E_PROD_CANARY=true`) restricted strictly to `Holiday`  
> **Companion Backlog:** [`tasks-e2e-dev.md`](./tasks-e2e-dev.md) (shared Playwright foundation, fixtures, Page Object Models, shared read-only specs, and full-stack Dev CRUD suite)  
> **Status Legend:** 🔲 To Do · 🔄 In Progress · ✅ Completed

---

## Prerequisites & Cross-Backlog Dependencies

This backlog builds directly on the shared Playwright foundation authored in **`tasks-e2e-dev.md`**. Before executing Phase 1–4 below, verify the following shared components exist (or coordinate implementation in order):

1. **Tooling & Base Config (`tasks-e2e-dev.md`)**: `@playwright/test` + `@axe-core/playwright` installed in `package.json`, Chromium binary available, and `playwright.base.config.mjs` created.
2. **Shared Fixtures & Page Objects (`tasks-e2e-dev.md`)**: `tests/e2e/fixtures/{env,auth.fixture,a11y-theme.fixture}.mjs` and `tests/e2e/pages/*` implemented.
3. **Shared Read-Only Specs (`tasks-e2e-dev.md`)**: All 6 read-only specs under `tests/e2e/shared/` (`health-and-security`, `auth-session`, `navigation-smoke`, `theme-and-fouc`, `a11y-and-responsive`, `media-and-telemetry-ui`).

> **Canonical Production URL Note:** The repository standardizes on **`https://camera-dev.8gategames.com`** (with the dot before `8gategames.com`), as verified across `start-dev.sh:103`, `vite.config.js:8`, `app/Providers/AppServiceProvider.php:96-98`, and `app/Http/Middleware/SecurityHeaders.php:42,56,64,129-130`. Production tests MUST fail fast if configured with a malformed or non-allowlisted URL.

---

## Task Overview & Progress Tracker

| ID | Phase | Priority | Task Summary | Target Files | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **E2E-PROD-01** | Phase 1 | P0 | Production Playwright config, `.env.playwright.prod.example`, `.gitignore`, and npm scripts | `playwright.prod.config.mjs`, `.env.playwright.prod.example`, `package.json`, `.gitignore` | ✅ Completed |
| **E2E-PROD-02** | Phase 1 | P0 | Dedicated Prod QA account provisioning, secret handling, trace redaction & `auth.prod.setup.mjs` | `tests/e2e/setup/auth.prod.setup.mjs`, `tests/e2e/fixtures/auth.fixture.mjs`, `.env.playwright.prod.example` | ✅ Completed |
| **E2E-PROD-03** | Phase 1 | P0 | 3-Layer Production Safety Firewall (`prod-safety.fixture.mjs`) & hardware-probe blocker | `tests/e2e/fixtures/prod-safety.fixture.mjs`, `tests/e2e/fixtures/env.mjs` | ✅ Completed |
| **E2E-PROD-04** | Phase 2 | P0 | Production smoke suite: TLS/HSTS, CSP headers, Vite manifest, API latency & passive Reverb | `tests/e2e/prod/prod-smoke.prod.spec.mjs` | ✅ Completed |
| **E2E-PROD-05** | Phase 2 | P1 | Execute & validate all 6 shared read-only specs against `https://camera-dev.8gategames.com/` | `tests/e2e/shared/*.spec.mjs`, `playwright.prod.config.mjs` | ✅ Completed |
| **E2E-PROD-06** | Phase 3 | P1 | Opt-in non-camera Canary CRUD suite (`Holiday`, `2099-12-31`) with orphan sweep & `finally` hard-delete | `tests/e2e/prod/prod-canary.prod.spec.mjs` | ✅ Completed |
| **E2E-PROD-07** | Phase 3 | P0 | Negative safety-guard self-test proving blocked writes, hardware GETs & `*.philyra.cloud` calls abort | `tests/e2e/prod/prod-smoke.prod.spec.mjs`, `tests/e2e/fixtures/prod-safety.fixture.mjs` | ✅ Completed |
| **E2E-PROD-08** | Phase 4 | P1 | Production GitHub Actions CI job (scheduled + `workflow_dispatch` w/ `run_canary`), reports & runbook | `.github/workflows/e2e.yml` | ✅ Completed |

### Checklist View
- [x] **E2E-PROD-01 (P0):** Production Playwright Config, Env Template, `.gitignore` & NPM Scripts
- [x] **E2E-PROD-02 (P0):** Dedicated Prod QA Account Provisioning, Secret Redaction & Single-Login `storageState`
- [x] **E2E-PROD-03 (P0):** 3-Layer Production Safety Firewall & Hardware-Probing Endpoint Blocker
- [x] **E2E-PROD-04 (P0):** Production Smoke Suite (TLS, `SecurityHeaders`/CSP, Vite Manifest, Latency, Passive Reverb)
- [x] **E2E-PROD-05 (P1):** Shared Read-Only Suite Validation Across All Permitted Tabs, Theme/FOUC, A11y & Signed Media
- [x] **E2E-PROD-06 (P1):** Opt-In Non-Camera Canary CRUD Suite (`Holiday` Entity — Hard-Delete Verified)
- [x] **E2E-PROD-07 (P0):** Negative Safety-Guard Self-Test (Verify Network Firewall & Fixture Guard Abort Violations)
- [x] **E2E-PROD-08 (P1):** Production CI Job (`.github/workflows/e2e.yml`), Redacted Artifact Reporting & Runbook Verification

---

## Shared File & Script Contract (Synced Verbatim with `tasks-e2e-dev.md`)

Both backlogs share the exact directory structure, file names, and npm script contract:

- **Configs:** `playwright.base.config.mjs`, `playwright.dev.config.mjs`, `playwright.prod.config.mjs`
- **Env Templates:** `.env.playwright.dev.example`, `.env.playwright.prod.example` (gitignored: `.env.playwright.dev`, `.env.playwright.prod`, `playwright-report/`, `test-results/`, `tests/e2e/.auth/`)
- **Directory Layout:** `tests/e2e/{fixtures,pages,setup,shared,dev,prod}/`
  - **Fixtures:** `env.mjs`, `auth.fixture.mjs`, `prod-safety.fixture.mjs`, `a11y-theme.fixture.mjs`
  - **Setup:** `auth.prod.setup.mjs` (writes `tests/e2e/.auth/prod-user.json`; companion `auth.dev.setup.mjs` in Dev backlog)
  - **Shared Read-Only Specs:** `tests/e2e/shared/{health-and-security,auth-session,navigation-smoke,theme-and-fouc,a11y-and-responsive,media-and-telemetry-ui}.spec.mjs`
  - **Prod-Only Specs:** `tests/e2e/prod/prod-smoke.prod.spec.mjs`, `tests/e2e/prod/prod-canary.prod.spec.mjs`
- **NPM Scripts:** `test:e2e:dev`, `test:e2e:dev:ui`, `test:e2e:dev:headed`, `test:e2e:prod`, `test:e2e:prod:canary`, `test:e2e:report`
- **CI Workflow:** `.github/workflows/e2e.yml` (Prod scheduled + `workflow_dispatch` job owned here; Dev PR/push job owned in `tasks-e2e-dev.md`)

---

## 3-Layer Production Safety Architecture & Verified Canary Entity

Because `https://camera-dev.8gategames.com/` runs outside `APP_ENV=testing`, `app/Providers/AppServiceProvider.php:19-24` binds **`MqttCameraGateway`** (not `FakeCameraGateway`). Any mutation touching `Personnel`, `Employee`, `Visitor`, `Device`, `AccessGroup`, or `SyncTask` — or any hardware-probing `GET /api/devices/{id}/*` — can emit real WAN MQTT commands or direct HTTP/WebSocket traffic to edge cameras (`*.philyra.cloud`).

### Mandatory 3-Layer Defense-in-Depth
1. **Layer 1 — Config Isolation (`playwright.prod.config.mjs`)**:
   - Hard-requires `E2E_TARGET === 'prod'` and validates `E2E_BASE_URL` against the strict HTTPS allowlist (`https://camera-dev.8gategames.com`).
   - Sets `webServer: undefined`, `workers: 1`, `retries: 1` (staying safely under `throttle:api` = 120 req/min and `POST /api/auth/login` = 10 req/min + 5-failure 60s lockout).
   - `testIgnore` permanently excludes `tests/e2e/dev/**` and excludes `tests/e2e/prod/prod-canary.prod.spec.mjs` unless `E2E_PROD_CANARY === 'true'`.
2. **Layer 2 — Fixture Guard & Wrapped API Client (`tests/e2e/fixtures/prod-safety.fixture.mjs`)**:
   - Any mutating helper throws an immediate fatal error when `E2E_TARGET === 'prod'` unless `E2E_PROD_CANARY === 'true'` AND the operation targets the single verified canary entity (`Holiday`) with an `E2E-CANARY-` name prefix and far-future non-recurring date (`2099-12-31`).
   - Exposes a wrapped `prodSafeApiRequest` fixture/helper for Node-side Playwright `APIRequestContext` calls (`request.get/post/put/patch/delete`), enforcing the **exact same** allowlist, canary-payload validation, hardware-probe block, and `*.philyra.cloud` block (closing the gap where browser `page.route` does not intercept Node-side `APIRequestContext`).
3. **Layer 3 — Network-Layer Firewall (`page.route` auto-fixture on every Prod `page` & `context`)**:
   - **Aborts ALL non-`GET`/`HEAD`/`OPTIONS` (`POST`, `PUT`, `PATCH`, `DELETE`) requests matching `**/*` on the Prod origin** (blocking both `/api/*` mutations AND unauthenticated root POST webhooks in `routes/web.php:41-52` such as `/Subscribe/{heartbeat,Verify,Snap,Alert,PushVideo}` and `/crane/heartbeat/{deviceId}`) EXCEPT:
     - `/api/auth/login` (used once in `auth.prod.setup.mjs`), `/broadcasting/auth`
     - **ONLY** when `E2E_PROD_CANARY === 'true'`: `POST /api/holidays`, `PUT /api/holidays/:id`, `DELETE /api/holidays/:id`, AND (for `POST`/`PUT`) JSON body MUST satisfy `name.startsWith('E2E-CANARY-')`, `date === '2099-12-31'`, and `is_recurring === false`. (`POST /api/holidays/sync-public` is **ALWAYS BLOCKED** because it calls external `date.nager.at` and bulk-writes holidays, and `/api/auth/logout` is **BLOCKED** on Prod so no spec can revoke `prod-user.json`'s shared Sanctum token mid-run.)
   - **Aborts ALL hardware-probing `GET` endpoints** (`routes/api.php:162-186`):
     - `/api/devices/*/sys-param`
     - `/api/devices/*/mqtt-param`
     - `/api/devices/*/search-camera-list`
     - `/api/devices/*/subscribe`
     - `/api/devices/*/device-info`
     - `/api/devices/*/search-person-num`
     - `/api/devices/*/handshake-data`
     - `/api/devices/*/flow-count`
     - `/api/devices/*/audit`
     - `/api/devices/*/stream-credentials`
   - **Aborts ALL outbound camera edge requests** matching `*://*.philyra.cloud/**` (`http`, `https`, `ws`, `wss`).

### Backend-Verified Safe Canary Entity: `Holiday`
Audited against the live codebase to guarantee **zero hardware/MQTT/webhook/cascading side effects**:
- **Model (`app/Models/Holiday.php:1-88`)**: Uses `Auditable` and `HasFactory` ONLY — **does NOT use `SoftDeletes`**, meaning `DELETE /api/holidays/{id}` performs a true SQL hard delete leaving zero soft-deleted orphan rows (unlike `Department` and `Designation`, which both use `SoftDeletes` and leave soft-deleted rows behind, and `Department` also participates in `access_group_department`).
- **Observers (`app/Providers/AppServiceProvider.php:76-80`)**: Only `Employee`, `Personnel`, `SyncTask`, `Device`, and `User` register Eloquent observers. `Holiday` has **zero observers**.
- **Controller (`app/Http/Controllers/HolidayController.php:19-159, 288-298`)**:
  - `store`, `update`, and `destroy` enforce tenant scoping via `ResolvesTenantOrganization::canAccessTenantOrg()` and only call `forgetHolidayCache($year, $isRecurring)` (`Cache::forget("holidays_{$year}")` / `Cache::forget("holiday_ids_{$year}")`).
  - Using `date: '2099-12-31'`, `is_recurring: false`, `type: 'optional'` guarantees **zero impact** on current-year holiday caches (`holidays_2026`) and **zero impact** on `DailyAttendanceFinalizerJob` (`app/Jobs/DailyAttendanceFinalizerJob.php:142`).
  - Zero `SyncPersonnelJob` / `SyncDevicePersonnelJob` / `CameraMqttService` dispatches; zero outbound notification/bot webhooks.
- **Audit Trail (`app/Traits/Auditable.php`, `app/Services/AuditService.php:16-66`)**: Writes strictly to the local `audit_logs` table (no external I/O, no broadcast events, no queues).
- **Routes & Permissions (`routes/api.php:279-291`)**: Read requires `schedules.view` (or `schedules.manage`/`shifts.view`/`shifts.manage`); Create/Update/Delete require `schedules.manage` or `shifts.manage`.

---

## Phase 1: Production Environment Configuration, Account Provisioning & Safety Guardrails (P0)

### E2E-PROD-01: Production Playwright Config, Env Template, `.gitignore` & NPM Scripts
- **Priority:** P0 (Blocker for all Prod tests)
- **Target Files:**
  - `playwright.prod.config.mjs`
  - `.env.playwright.prod.example`
  - `package.json`
  - `.gitignore`
- **Objective:** Establish an isolated, fail-fast Playwright configuration exclusively for `https://camera-dev.8gategames.com/` with strict concurrency limits, dual viewport projects, and clean artifact separation from Dev.
- **Action Items:**
  1. Create `playwright.prod.config.mjs` extending `playwright.base.config.mjs`:
     - Load `.env.playwright.prod` (when present) and enforce `E2E_TARGET='prod'`.
     - Validate `E2E_BASE_URL` via `tests/e2e/fixtures/env.mjs`: require `https:` protocol and match allowlisted host (`camera-dev.8gategames.com`, overridable only via explicit `E2E_PROD_ALLOWED_HOSTS` env var); throw immediately on `http://`, `localhost`, `127.0.0.1`, or malformed hostnames (e.g., missing dot `camera-dev8gategames.com`).
     - Set `webServer: undefined`, `fullyParallel: false`, `workers: 1`, `retries: 1`, `timeout: 45_000`, `expect: { timeout: 10_000 }`.
     - Configure `testDir: './tests/e2e'`, `testIgnore: ['**/dev/**']`, and dynamically ignore `**/prod/prod-canary.prod.spec.mjs` unless `process.env.E2E_PROD_CANARY === 'true'`.
     - Define projects:
       - `prod-setup` (`testMatch: /setup\/auth\.prod\.setup\.mjs/`)
       - `prod-chromium-desktop` (Chromium `1440×900`, `reducedMotion: 'reduce'`, `storageState: 'tests/e2e/.auth/prod-user.json'`, `dependencies: ['prod-setup']`)
       - `prod-chromium-mobile` (Chromium `390×844`, `isMobile: true`, `hasTouch: true`, `reducedMotion: 'reduce'`, `storageState: 'tests/e2e/.auth/prod-user.json'`, `dependencies: ['prod-setup']`, running responsive/a11y/smoke subset)
     - Output HTML report to `playwright-report/prod` and JUnit XML to `test-results/prod/junit.xml`.
  2. Create `.env.playwright.prod.example` documenting all required and optional variables without secrets:
     - `E2E_TARGET=prod`
     - `E2E_BASE_URL=https://camera-dev.8gategames.com`
     - `E2E_PROD_EMAIL=` (dedicated read-only QA account)
     - `E2E_PROD_PASSWORD=`
     - `E2E_PROD_CANARY=false`
     - `E2E_PROD_CANARY_EMAIL=` (optional separate credential with `schedules.manage` used ONLY when `E2E_PROD_CANARY=true`)
     - `E2E_PROD_CANARY_PASSWORD=`
     - `E2E_PROD_API_LATENCY_BUDGET_MS=1500`
  3. Ensure `package.json` includes the exact shared script entries (coordinated with `tasks-e2e-dev.md`):
     - `"test:e2e:prod": "E2E_TARGET=prod E2E_PROD_CANARY=false playwright test --config=playwright.prod.config.mjs"`
     - `"test:e2e:prod:canary": "E2E_TARGET=prod E2E_PROD_CANARY=true playwright test --config=playwright.prod.config.mjs tests/e2e/prod/prod-canary.prod.spec.mjs"`
     - `"test:e2e:report": "playwright show-report"`
  4. Ensure `.gitignore` ignores `.env.playwright.dev`, `.env.playwright.prod`, `playwright-report/`, `test-results/`, and `tests/e2e/.auth/`.
- **Acceptance Criteria:**
  - Running `playwright.prod.config.mjs` with `E2E_BASE_URL=http://127.0.0.1:8000` or `https://camera-dev8gategames.com` throws a descriptive configuration error before launching any browser.
  - `npx playwright test --config=playwright.prod.config.mjs --list` lists ONLY `auth.prod.setup.mjs`, `tests/e2e/shared/*.spec.mjs`, and `tests/e2e/prod/prod-smoke.prod.spec.mjs` (zero `dev` specs, zero `prod-canary` specs when `E2E_PROD_CANARY` is unset/false).
  - With `E2E_PROD_CANARY=true`, `prod-canary.prod.spec.mjs` appears in `--list`.
- **Verification:**
  ```bash
  E2E_TARGET=prod E2E_BASE_URL=https://camera-dev.8gategames.com npx playwright test --config=playwright.prod.config.mjs --list
  E2E_TARGET=prod E2E_BASE_URL=https://camera-dev.8gategames.com E2E_PROD_CANARY=true npx playwright test --config=playwright.prod.config.mjs --list
  ```

---

### E2E-PROD-02: Dedicated Prod QA Account Provisioning, Secret Redaction & Single-Login `storageState`
- **Priority:** P0 (Security & Rate-Limit Safety)
- **Target Files:**
  - `tests/e2e/setup/auth.prod.setup.mjs`
  - `tests/e2e/fixtures/auth.fixture.mjs`
  - `.env.playwright.prod.example`
- **Objective:** Authenticate cleanly against `https://camera-dev.8gategames.com/` exactly once per run using dedicated QA credentials stored outside git, avoiding `POST /api/auth/login` throttling (`10/min`) and 5-failure 60s lockouts, while preventing Bearer tokens or PII from leaking into CI traces/artifacts.
- **Action Items:**
  1. Document the least-privilege QA user role requirements in `.env.playwright.prod.example` and `auth.prod.setup.mjs`:
     - **Default Read-Only Prod QA User (`E2E_PROD_EMAIL`)**: Dedicated non-personal account (e.g., `qa-e2e-readonly@<domain>`) assigned view-only permissions across permitted modules (`*.view`, `selfservice.view`) and **NO** `devices.manage`, `personnel.create/edit/delete`, `employees.create/edit/delete`, `visitors.manage`, `settings.manage`, `roles.manage`, or `schedules.manage`.
     - **Opt-In Canary User (`E2E_PROD_CANARY_EMAIL`, optional)**: Separate account holding `schedules.manage` (for `Holiday` CRUD only) used exclusively by `prod-canary.prod.spec.mjs` when `E2E_PROD_CANARY=true`, falling back to `E2E_PROD_EMAIL` only if explicitly authorized.
     - **Never** rely on `LoginPage.vue` quick-fill buttons (scheduled for removal in `SEC-28` of `tasks-security.md`) and **never** commit credentials in markdown, fixtures, or configs.
  2. Implement `tests/e2e/setup/auth.prod.setup.mjs`:
     - Perform a single real UI login via `LoginPage.vue` (verifying the login form, CSRF/Sanctum flow, and redirect to the authenticated `#sidebar-nav` shell).
     - Wait for `localStorage['auth_token']` (or Sanctum session cookie, forward-compatible with `SEC-31`) and `GET /api/auth/(user|me|profile)` (`authStore.js:158` calls `GET /api/auth/user`, aliased to `/api/auth/me` & `/api/auth/profile`) to resolve `200 OK`.
     - Persist browser state to gitignored `tests/e2e/.auth/prod-user.json` (and `tests/e2e/.auth/prod-canary-user.json` when canary credentials are supplied).
     - Abort immediately on HTTP `429` or `401` with an actionable error message so Playwright retries do NOT hammer the login endpoint and trigger the 5-failure 60s lockout.
  3. Enforce artifact & trace redaction in `auth.fixture.mjs` and `playwright.prod.config.mjs`:
     - Set `trace: 'retain-on-failure'`, `screenshot: 'only-on-failure'`, `video: 'off'` on Prod (avoiding unnecessary recordings of live biometric thumbnails).
     - Never print `E2E_PROD_PASSWORD`, `auth_token`, or raw `/api/employees` / `/api/personnel` PII payloads to stdout or custom error messages.
     - Add a post-run teardown step (or cleanup helper) ensuring `tests/e2e/.auth/prod-*.json` is never uploaded in CI artifact bundles.
- **Acceptance Criteria:**
  - A full `npm run test:e2e:prod` run invokes `POST /api/auth/login` at most **once** (via `auth.prod.setup.mjs`), with all downstream specs reusing `storageState`.
  - Missing `E2E_PROD_EMAIL` or `E2E_PROD_PASSWORD` fails fast in setup without issuing invalid login requests.
  - Zero credentials or Sanctum Bearer tokens appear in console output, JUnit XML, or uploaded CI artifacts.
- **Verification:**
  ```bash
  E2E_TARGET=prod npx playwright test --config=playwright.prod.config.mjs --project=prod-setup
  test -f tests/e2e/.auth/prod-user.json
  ```

---

### E2E-PROD-03: 3-Layer Production Safety Firewall & Hardware-Probing Endpoint Blocker
- **Priority:** P0 (Critical Safety Control)
- **Target Files:**
  - `tests/e2e/fixtures/prod-safety.fixture.mjs`
  - `tests/e2e/fixtures/env.mjs`
- **Objective:** Guarantee at both the Playwright fixture/API-request layer and browser network layer that Prod test runs can **never** mutate live data (via `/api/*` or root `routes/web.php` webhooks) or trigger edge camera MQTT/HTTP/WebSocket operations.
- **Action Items:**
  1. Harden the shared `tests/e2e/fixtures/prod-safety.fixture.mjs` (created as a Dev no-op shell and composed into the shared `test` chain in `E2E-DEV-03`) with Layer 2 controls:
     - `assertProdSafeOperation(operation)` throws `ProdSafetyViolationError` if `E2E_TARGET === 'prod'` and a spec attempts any mutation helper unless `E2E_PROD_CANARY === 'true'` AND `operation.entity === 'holiday'` AND `operation.name.startsWith('E2E-CANARY-')` AND `operation.date === '2099-12-31'` AND `operation.is_recurring === false`.
     - `prodSafeApiRequest` wraps Playwright's Node-side `APIRequestContext` (`get`, `post`, `put`, `patch`, `delete`, `fetch`) and enforces the **exact same** method allowlist, root-webhook block, canary-payload validation, hardware-probing GET block, and `*.philyra.cloud` block — closing the `page.route` blind spot for all Node-side API calls in `E2E-PROD-04`, `E2E-PROD-06`, and `E2E-PROD-07`.
  2. Implement an auto-attached `prodNetworkFirewall` fixture (`{ auto: true }`) wrapping `page` and `context` whenever `E2E_TARGET === 'prod'` (Layer 3):
     - Intercept `**/*` on the Prod origin (covering `/api/**`, `/broadcasting/auth`, AND root webhooks in `routes/web.php:41-52` such as `/Subscribe/{heartbeat,Verify,Snap,Alert,PushVideo}` and `/crane/heartbeat/{deviceId}`):
       - **Block all non-`GET`/`HEAD`/`OPTIONS` methods (`POST`, `PUT`, `PATCH`, `DELETE`)** unless the pathname matches:
         - `/api/auth/login` or `/broadcasting/auth` (`/api/auth/logout` is **blocked** on Prod so no spec can revoke `prod-user.json`'s shared Sanctum token mid-run)
         - OR (`E2E_PROD_CANARY === 'true'` AND matches `^/api/holidays(/\d+)?$` — **strictly excluding** `/api/holidays/sync-public` — AND for `POST`/`PUT` the JSON payload parses with `name.startsWith('E2E-CANARY-')`, `date === '2099-12-31'`, and `is_recurring === false`).
       - **Block hardware-probing `GET` endpoints** (`routes/api.php:162-186`):
         - `^/api/devices/[^/]+/(sys-param|mqtt-param|search-camera-list|subscribe|device-info|search-person-num|handshake-data|flow-count|audit|stream-credentials)$`
     - Intercept `*://*.philyra.cloud/**`: unconditionally abort all HTTP/HTTPS/WS/WSS requests to external edge camera domains.
     - On any blocked request: record `{ method, url, reason }` into a per-test `blockedRequests` array, call `route.abort('blockedbyclient')`, and fail the test in `afterEach` / fixture teardown unless the test explicitly opts into `allowExpectedFirewallBlocks: true` (used exclusively by `E2E-PROD-07` negative self-tests).
  3. Confirm composition with the shared `test` fixture chain (`E2E-DEV-03`: `prod-safety.fixture.mjs` -> `auth.fixture.mjs` -> `a11y-theme.fixture.mjs`) so **all 6 shared specs** and all Prod specs automatically inherit `prodNetworkFirewall` and `prodSafeApiRequest` when run under `playwright.prod.config.mjs`.
- **Acceptance Criteria:**
  - Every `page` and `prodSafeApiRequest` created in `playwright.prod.config.mjs` enforces the firewall automatically before `page.goto()` or any API request.
  - Blocked API writes, root POST webhooks (`/Subscribe/*`, `/crane/heartbeat/*`), `/api/auth/logout`, hardware-probing `GET`s, and `*.philyra.cloud` requests are aborted before leaving Chromium/Node and cause an immediate test failure with full method/URL diagnostics.
  - `POST /api/holidays/sync-public` remains blocked even when `E2E_PROD_CANARY=true`.
- **Verification:**
  ```bash
  # Verified empirically via E2E-PROD-07 negative self-tests
  npm run test:e2e:prod -- --grep "@safety-firewall"
  ```

---

## Phase 2: Production Smoke, Integrity & Shared Read-Only Verification (P0/P1)

### E2E-PROD-04: Production Smoke Suite (TLS/CSP, Vite Manifest, API Latency & Passive Reverb)
- **Priority:** P0 (Post-Deploy Gate)
- **Target Files:**
  - `tests/e2e/prod/prod-smoke.prod.spec.mjs`
- **Objective:** Validate production-specific deployment health, HTTP security headers, built Vite asset delivery, API responsiveness, and passive real-time client stability on `https://camera-dev.8gategames.com/`.
- **Action Items:**
  1. **HTTPS & `SecurityHeaders` Verification (`app/Http/Middleware/SecurityHeaders.php`)**:
     - Fetch `/` over HTTPS and assert HTTP `200`, `Strict-Transport-Security` header present, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Permissions-Policy` contains `camera=(self)`.
     - Parse `Content-Security-Policy`: assert `default-src 'self'`, `frame-ancestors 'none'`, zero bare `ws:` or `wss:` wildcards, and valid `connect-src` entries for `camera-dev.8gategames.com`.
  2. **Production Vite Manifest Integrity (`app/Providers/AppServiceProvider.php:94-101`, `vite.config.js:20-35`)**:
     - Inspect rendered HTML of `/`: assert zero references to `:5173`, `/@vite/client`, or `vite.hot` dev server URLs.
     - Verify built module/stylesheet assets (`/build/assets/*.js`, `/build/assets/*.css`) return HTTP `200` with non-empty bodies and expected cacheable chunk names (`vendor-vue`, `vendor-realtime`).
  3. **API Read Latency Budget (Read-Only GETs)**:
     - Measure response time and HTTP `200` status on core read-only endpoints (`GET /api/settings/public`, `GET /api/stats`, `GET /api/devices`, `GET /api/access-logs?per_page=10`, `GET /api/holidays?year=2099`) using `prodSafeApiRequest` (with the authenticated `storageState` context).
     - Assert each response completes within `E2E_PROD_API_LATENCY_BUDGET_MS` (default `1500ms`) and returns valid JSON without stack traces or `APP_DEBUG` HTML leak.
  4. **Passive Reverb & Console/PageError Health**:
     - Load authenticated `#live` dashboard without triggering any camera or broadcast mutation.
     - Assert zero uncaught `pageerror` events, zero fatal `console.error` messages (explicitly ignoring benign WebSocket reconnect warnings only if Reverb is intentionally disabled, while flagging any CSP violation or 5xx API error as a hard failure).
     - Assert `window.Echo` is initialized cleanly and does not crash when switching tabs and tearing down listeners (`App.vue` lifecycle).
  5. **Login Quick-Fill Security Check (`SEC-28` readiness)**:
     - Log non-blocking warning (or enforce assertion once `SEC-28` lands) if the unauthenticated `LoginPage.vue` exposes demo quick-fill credentials on the live URL.
- **Acceptance Criteria:**
  - All TLS, `SecurityHeaders`, CSP, Vite manifest, latency budget, and zero-`pageerror` assertions pass against `https://camera-dev.8gategames.com/`.
  - Zero mutating or hardware-probing requests are emitted during the entire run.
- **Verification:**
  ```bash
  npm run test:e2e:prod -- tests/e2e/prod/prod-smoke.prod.spec.mjs
  ```

---

### E2E-PROD-05: Shared Read-Only Suite Execution & Validation on Production
- **Priority:** P1 (Core Functional & Visual/A11y Regression Coverage)
- **Target Files:**
  - `tests/e2e/shared/health-and-security.spec.mjs`
  - `tests/e2e/shared/auth-session.spec.mjs`
  - `tests/e2e/shared/navigation-smoke.spec.mjs`
  - `tests/e2e/shared/theme-and-fouc.spec.mjs`
  - `tests/e2e/shared/a11y-and-responsive.spec.mjs`
  - `tests/e2e/shared/media-and-telemetry-ui.spec.mjs`
  - `playwright.prod.config.mjs`
- **Objective:** Ensure all 6 shared read-only specs (inheriting `prodNetworkFirewall` & `prodSafeApiRequest` via the shared `test` fixture chain from `E2E-DEV-03` + `E2E-PROD-03`) run cleanly and deterministically against `https://camera-dev.8gategames.com/`, covering auth session integrity, all permitted top-level tabs, Theme/FOUC, WCAG 2.1 AA a11y, responsive layouts, and signed media rendering.
- **Action Items:**
  1. **Auth Session Read-Only Mode (`auth-session.spec.mjs`)**:
     - Verify session hydration (`GET /api/auth/user`), reload persistence, and read-only `UserProfileModal` inspection; confirm the server-side `POST /api/auth/logout` sub-test is skipped when `E2E_TARGET === 'prod'` (gated behind `if (isDev)` in `E2E-DEV-06`) so `prod-user.json`'s shared Sanctum token is never revoked mid-run.
  2. **Permitted 16-Tab + Sub-Hub Read-Only Sweep (`navigation-smoke.spec.mjs`)**:
     - Discover permitted sidebar links for the authenticated Prod QA role (gracefully skipping tabs hidden by RBAC rather than failing on least-privilege roles) across all 16 top-level hash routes (`#live`, `#strangers`, `#alerts`, `#devices`, `#selfservice`, `#attendance`, `#leave`, `#employees`, `#schedules`, `#visitors`, `#personnel`, `#logs`, `#reports`, `#payroll`, `#sync`, `#settings`) and their sub-hub tabs (`AttendanceHub`, `LeaveHub`, `ScheduleHub`, `VisitorHub`, `PayrollHub`, `SettingsHub`).
     - Wait for async route chunks (`defineAsyncComponent`) and `animate-pulse` skeletons to detach — **never** use `waitUntil: 'networkidle'` (Reverb WS + 4s/10s polling timers prevent `networkidle` from settling).
     - Assert non-empty rendered content, zero unexpected `.swal2-popup` error dialogs, and zero 5xx API responses.
  3. **Light / Dark / System Theme, Pre-Paint FOUC & SweetAlert2 (`theme-and-fouc.spec.mjs`)**:
     - Verify `welcome.blade.php` pre-paint FOUC prevention on `https://camera-dev.8gategames.com/` using the delayed `/build/assets/*.js` technique from `tests/theme_e2e_verify.mjs:873-918`.
     - Verify `ThemeSwitcher.vue` (`data-testid="theme-switcher"`, `theme-option-light|dark|system`, keyboard `ArrowRight` navigation), `localStorage['camera_hub_theme']` persistence, `page.emulateMedia({ colorScheme: 'dark' | 'light' })`, Pinnacle logo SVG swap, computed luminance/contrast via `oklch`/`oklab` parser, and SweetAlert2 `.swal2-popup` theming in both Light and Dark modes (without submitting any destructive action).
  4. **WCAG 2.1 AA Accessibility & Responsive Viewports (`a11y-and-responsive.spec.mjs`)**:
     - Run `@axe-core/playwright` (`wcag2a`, `wcag2aa`) on `LoginPage.vue` and key authenticated views at both desktop (`1440×900`) and mobile (`390×844`) viewports, asserting zero `critical`/`serious` violations and zero horizontal document overflow (`scrollWidth <= clientWidth`).
     - Verify mobile sidebar drawer toggle (`aria-expanded`, `aria-controls="sidebar-nav"`), `Escape` dismissal, and `motion-reduce:animate-none` behavior under `reducedMotion: 'reduce'`.
  5. **Signed Media & Read-Only Telemetry UI (`media-and-telemetry-ui.spec.mjs`)**:
     - Verify rendered `/api/media/*` thumbnails (when live telemetry rows exist) load with HTTP `200` and `naturalWidth > 0` under production CSP without leaking query-string tokens.
     - Verify search/filter inputs debounce cleanly (waiting on specific `GET /api/*` response promises, never fixed `waitForTimeout`) and **never** click live camera preview, reboot, sync, or audit actions on Prod.
- **Acceptance Criteria:**
  - All 6 shared specs pass on both `prod-chromium-desktop` and `prod-chromium-mobile` against `https://camera-dev.8gategames.com/` with `workers: 1` and zero firewall violations.
  - Total run stays comfortably under `throttle:api` (120 req/min) and completes without HTTP `429`.
- **Verification:**
  ```bash
  npm run test:e2e:prod
  ```

---

## Phase 3: Opt-In Canary CRUD & Negative Safety-Guard Self-Test (P0/P1)

### E2E-PROD-06: Opt-In Non-Camera Canary CRUD Suite (`Holiday` Entity)
- **Priority:** P1 (Opt-In Write-Path Verification)
- **Target Files:**
  - `tests/e2e/prod/prod-canary.prod.spec.mjs`
  - `tests/e2e/fixtures/prod-safety.fixture.mjs`
- **Objective:** Provide an explicitly opt-in end-to-end write/read/update/delete canary against `https://camera-dev.8gategames.com/` using the backend-verified safe **`Holiday`** entity (`app/Models/Holiday.php`, `app/Http/Controllers/HolidayController.php`, `routes/api.php:279-291`) with guaranteed pre-run orphan cleanup and `try/finally` hard deletion.
- **Action Items:**
  1. **Double Opt-In Gate**:
     - Skip/abort immediately unless BOTH `E2E_TARGET === 'prod'` AND `E2E_PROD_CANARY === 'true'`.
     - Authenticate using `E2E_PROD_CANARY_EMAIL` / `E2E_PROD_CANARY_PASSWORD` (or fallback `E2E_PROD_EMAIL` if it holds `schedules.manage`), verifying permission before mutating.
  2. **Deterministic Canary Payload**:
     - `const canaryName = \`E2E-CANARY-${Date.now()}\`;`
     - `const updatedName = \`${canaryName}-UPDATED\`;`
     - Fixed non-disruptive metadata: `date: '2099-12-31'`, `type: 'optional'`, `is_recurring: false` (never touches current-year `holidays_2026` cache or `DailyAttendanceFinalizerJob`).
  3. **Pre-Run Stale Orphan Sweep (via `prodSafeApiRequest`)**:
     - Before creating a new record, query `GET /api/holidays?search=E2E-CANARY-` via `prodSafeApiRequest` and `DELETE /api/holidays/{id}` for any leftover `E2E-CANARY-*` records from a previously crashed run (asserting every deleted item's name starts with `E2E-CANARY-` and `date` starts with `2099-`).
  4. **Full CRUD Lifecycle Inside `try / finally`**:
     - **Create:** Navigate to `#schedules` -> `Holidays` tab (`HolidayCalendar.vue`) -> open **Add Holiday** modal (or submit via validated UI form + capture `POST /api/holidays` `201 Created` response ID immediately into `createdHolidayId`).
     - **Read:** Verify `canaryName` renders in the Holidays list view (switching to `📋 List` view or querying `GET /api/holidays?year=2099&search=${canaryName}` via `prodSafeApiRequest`) and persists across `page.reload()`.
     - **Update:** Edit the canary holiday to `updatedName`, assert `PUT /api/holidays/${createdHolidayId}` returns `200 OK`, and confirm updated title renders in DOM.
     - **`finally` Guaranteed Hard Delete:** Unconditionally call `prodSafeApiRequest.delete(\`/api/holidays/${createdHolidayId}\`)` (using the guarded Node-side API context so cleanup succeeds even if the browser page crashed or modal failed), assert `200 OK` or `404` (already deleted).
     - **Post-Delete Verification:** Query `GET /api/holidays?search=E2E-CANARY-` via `prodSafeApiRequest` and assert response array length is strictly `0` (confirming true hard delete on `holidays` table with zero orphans left behind).
  5. **Strict Hardware Silence Assertion**:
     - Assert `prodNetworkFirewall` recorded zero blocked requests (confirming creating/updating/deleting a `Holiday` triggered zero device/sync/camera calls from the frontend).
- **Acceptance Criteria:**
  - `npm run test:e2e:prod` does **NOT** execute `prod-canary.prod.spec.mjs`.
  - `npm run test:e2e:prod:canary` creates, verifies, updates, and hard-deletes exactly one `E2E-CANARY-*` holiday on `2099-12-31` and exits with `0` `E2E-CANARY-` records remaining in `GET /api/holidays?search=E2E-CANARY-`.
  - Simulated mid-test failure still triggers `finally` deletion and leaves zero canary rows behind.
- **Verification:**
  ```bash
  # Confirm skipped by default
  npm run test:e2e:prod -- --list | grep -v "prod-canary"
  # Explicit opt-in canary execution
  npm run test:e2e:prod:canary
  ```

---

### E2E-PROD-07: Negative Safety-Guard Self-Test (`@safety-firewall`)
- **Priority:** P0 (Proves Safety Guardrails Cannot Silently Regress)
- **Target Files:**
  - `tests/e2e/prod/prod-smoke.prod.spec.mjs`
  - `tests/e2e/fixtures/prod-safety.fixture.mjs`
- **Objective:** Empirically prove inside the production test runner that Layer 1 (config), Layer 2 (fixture guard), and Layer 3 (network firewall) actively intercept and abort forbidden mutations, hardware probes, and camera edge requests before any packet reaches `https://camera-dev.8gategames.com/` or `*.philyra.cloud`.
- **Action Items:**
  1. Add a `@safety-firewall` `test.describe` block in `tests/e2e/prod/prod-smoke.prod.spec.mjs` (opting into `allowExpectedFirewallBlocks: true` strictly for these self-test assertions):
     - **Blocked API Write & Logout Test:** Trigger `fetch('/api/personnel', { method: 'POST', ... })`, `fetch('/api/holidays/sync-public', { method: 'POST' })`, and `fetch('/api/auth/logout', { method: 'POST' })` inside `page.evaluate`; assert browser fetch rejects with aborted/network error AND `blockedRequests` captures all three entries with zero HTTP status returned from server.
     - **Blocked Root Webhook POST Test (`routes/web.php:41-52`):** Trigger `fetch('/Subscribe/Verify', { method: 'POST', body: '{}' })` and `fetch('/crane/heartbeat/1299517', { method: 'POST', body: '{}' })` inside `page.evaluate`; assert both are **aborted** by the `**/*` Prod-origin firewall before leaving Chromium.
     - **Unprefixed Canary Write Test:** Trigger `fetch('/api/holidays', { method: 'POST', body: JSON.stringify({ name: 'Real Holiday', date: '2026-12-25', is_recurring: true }) })`; assert it is **aborted** even when `E2E_PROD_CANARY=true`.
     - **Blocked Hardware-Probing GET Test:** Trigger `fetch('/api/devices/1/sys-param')` and `fetch('/api/devices/1/stream-credentials')`; assert both are **aborted** client-side before leaving Chromium.
     - **Blocked Edge Camera Domain Test:** Trigger `fetch('https://ai-camera.philyra.cloud/')`; assert it is **aborted** by the `*.philyra.cloud` rule.
     - **Layer 2 Fixture & `prodSafeApiRequest` Guard Test:** Invoke `assertProdSafeOperation({ entity: 'personnel', action: 'create' })`, `prodSafeApiRequest.post('/api/personnel', ...)`, `prodSafeApiRequest.post('/Subscribe/Verify', ...)`, and `prodSafeApiRequest.get('/api/devices/1/sys-param')`; assert each synchronously throws `ProdSafetyViolationError` without sending any network request.
  2. Verify that when `allowExpectedFirewallBlocks` is NOT set (default for all normal tests), any single intercepted request fails the test loudly in teardown.
- **Acceptance Criteria:**
  - All 6 negative guardrail self-tests pass in <5 seconds without sending a single blocked HTTP request over the network (browser OR Node `APIRequestContext`).
  - Attempting any unapproved write or hardware-probing GET in a regular Prod spec deterministically fails the test with `ProdSafetyViolationError` / firewall violation report.
- **Verification:**
  ```bash
  npm run test:e2e:prod -- --grep "@safety-firewall"
  ```

---

## Phase 4: Production CI Pipeline, Artifact Reporting & Operational Runbook (P1)

### E2E-PROD-08: Production GitHub Actions CI Job, Redacted Artifacts & Runbook Verification
- **Priority:** P1 (Automated Continuous Production Monitoring)
- **Target Files:**
  - `.github/workflows/e2e.yml` (Prod job appended alongside Dev job defined in `tasks-e2e-dev.md`)
- **Objective:** Automate scheduled read-only production health checks and manual post-deploy verification (with explicit opt-in canary toggle) in GitHub Actions while safeguarding secrets and PII.
- **Action Items:**
  1. Add the `e2e-prod` job to `.github/workflows/e2e.yml`:
     - **Triggers:**
       - `schedule`: daily off-peak cron (e.g., `0 22 * * *` UTC / `06:00 Asia/Manila`) — always runs **read-only** (`E2E_PROD_CANARY=false`).
       - `workflow_dispatch`: exposes boolean input `run_canary` (`default: false`, description: `"Run opt-in Holiday canary CRUD (2099-12-31) with hard-delete cleanup"`).
     - **Concurrency:** `group: e2e-prod-camera-dev`, `cancel-in-progress: false` (prevents overlapping runs from tripping `10/min` login throttle or `120/min` API rate limit).
     - **Environment & Secrets:** Bound to GitHub Environment `production-e2e` supplying `E2E_PROD_EMAIL`, `E2E_PROD_PASSWORD`, and optional `E2E_PROD_CANARY_EMAIL` / `E2E_PROD_CANARY_PASSWORD`; hardcodes `E2E_TARGET: prod` and `E2E_BASE_URL: https://camera-dev.8gategames.com`.
     - **Steps:**
       1. `actions/checkout@v4` + `actions/setup-node@v4` (Node 22 + npm cache).
       2. `npm ci` + `npx playwright install --with-deps chromium`.
       3. Run read-only suite: `npm run test:e2e:prod`.
       4. Conditional canary step (`if: github.event_name == 'workflow_dispatch' && inputs.run_canary == true`): `npm run test:e2e:prod:canary`.
       5. Scrub `tests/e2e/.auth/` (`rm -rf tests/e2e/.auth`) in an `if: always()` step **before** artifact upload so `storageState` tokens can never be uploaded.
       6. Upload `playwright-report/prod/` and `test-results/prod/junit.xml` via `actions/upload-artifact@v4` (`if: always()`, `retention-days: 14`).
  2. Validate workflow YAML syntax and ensure `tasks-e2e-dev.md` + `tasks-e2e-prod.md` jobs coexist cleanly in `.github/workflows/e2e.yml` without conflicting triggers (Dev runs on `pull_request`/`push`; Prod runs only on `schedule`/`workflow_dispatch`).
  3. Confirm zero regressions to existing repository verification gates (`npm run build`, `ThemeSystemContractTest`, `Milestone5LayoutAndA11yChallengeTest`).
- **Acceptance Criteria:**
  - `.github/workflows/e2e.yml` passes YAML lint/schema validation.
  - Scheduled runs can **never** trigger `prod-canary.prod.spec.mjs`; only manual `workflow_dispatch` with `run_canary: true` runs it.
  - `tests/e2e/.auth/` is deleted before `upload-artifact` runs, even on failure.
- **Verification:**
  ```bash
  # Validate YAML syntax locally
  node -e "import('node:fs').then(fs => console.log('Workflow bytes:', fs.statSync('.github/workflows/e2e.yml').size))"
  # Repo regression gates (AGENTS.md §2)
  npm run build
  php artisan test --filter=ThemeSystemContractTest
  php artisan test --filter=Milestone5LayoutAndA11yChallengeTest
  ```

---

## Implementation Dependency DAG & Execution Order

```text
[tasks-e2e-dev.md: Shared Foundation, Base Config, Fixtures & Shared Read-Only Specs]
        │
        ▼
  E2E-PROD-01 (playwright.prod.config.mjs, .env.playwright.prod.example, scripts, .gitignore)
        │
        ├──────────────────────────────┐
        ▼                              ▼
  E2E-PROD-02                    E2E-PROD-03
  (Prod QA Account, Redaction &  (3-Layer Safety Firewall &
   auth.prod.setup.mjs)           Hardware-Probe Blocker)
        │                              │
        └──────────────┬───────────────┘
                       ▼
                 E2E-PROD-07
                 (Negative Safety-Guard Self-Test — MUST PASS BEFORE LIVE RUNS)
                       │
        ┌──────────────┼──────────────┐
        ▼              ▼              ▼
  E2E-PROD-04    E2E-PROD-05    E2E-PROD-06
  (Prod Smoke,   (Shared 6      (Opt-In Holiday Canary
   TLS/CSP/Vite   Read-Only      CRUD w/ Orphan Sweep
   & Latency)     Specs on Prod) & Hard-Delete Cleanup)
        │              │              │
        └──────────────┴──────────────┘
                       ▼
                 E2E-PROD-08
                 (GitHub Actions Prod CI Job, Redacted Artifacts & Runbook)
```

---

## Operational Runbook & Emergency Rollback / Orphan Recovery

### 1. Local Manual Execution Against Production
```bash
# 1. Copy env template once (gitignored) and populate dedicated QA credentials
cp .env.playwright.prod.example .env.playwright.prod

# 2. Run default read-only production suite (safe anytime; zero writes, zero camera probes)
npm run test:e2e:prod

# 3. Optional: Run Holiday canary CRUD (requires schedules.manage on canary credential)
npm run test:e2e:prod:canary

# 4. Inspect HTML report locally
npx playwright show-report playwright-report/prod
```

### 2. Emergency Canary Orphan Recovery (If Process Killed Mid-Run with `SIGKILL`)
Normally `prod-canary.prod.spec.mjs` sweeps stale `E2E-CANARY-` rows both before creation and inside `finally`. If a runner is hard-killed mid-flight and immediate cleanup is required:
```bash
# Option A: Re-run the canary pre-sweep/cleanup or delete via authenticated API
curl -sS -H "Authorization: Bearer ${TOKEN}" \
  "https://camera-dev.8gategames.com/api/holidays?search=E2E-CANARY-"
# Delete any returned ID where name starts with "E2E-CANARY-" and date is "2099-12-31":
curl -sS -X DELETE -H "Authorization: Bearer ${TOKEN}" \
  "https://camera-dev.8gategames.com/api/holidays/<ID>"

# Option B: On the host via Artisan Tinker (hard-deletes matching canary rows only)
php artisan tinker --execute="\App\Models\Holiday::where('name', 'like', 'E2E-CANARY-%')->whereDate('date', '2099-12-31')->delete();"
```

### 3. Incident Response & Rate-Limit / Credential Handling
- **HTTP `429 Too Many Requests` on `/api/auth/login` or `/api/*`**: Wait 60 seconds (login lockout window) and confirm no parallel CI workflow is running (`concurrency.group: e2e-prod-camera-dev`) and `workers: 1` is intact in `playwright.prod.config.mjs`.
- **Cloudflare Tunnel (`cloudflared.service`) or Origin 502/503**: Confirm `https://camera-dev.8gategames.com/` origin is reachable (`start-dev.sh` manages `cloudflared.service` + `php artisan dev --inline` on port `8000`) before re-running.
- **Suspected QA Credential Exposure**: Immediately rotate the password for the Prod QA account (which revokes active Sanctum tokens per `SEC-06`/`SEC-24`), update GitHub Environment `production-e2e` secrets, and delete local `tests/e2e/.auth/prod-*.json`.
- **Firewall Violation Alert in CI**: Treat any `ProdSafetyViolationError` or blocked-request failure as a **test-code regression** — never relax `prod-safety.fixture.mjs` allowlists to silence a failure without re-auditing the target endpoint for MQTT/hardware/PII side effects.
