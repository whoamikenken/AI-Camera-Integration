# Security Remediation Plan & Task Tracking
**Project:** Intelligent AI Camera Hub (`AI-Camera-Integration` — `/home/wsk-devops2/pti/AI-Camera-Integration`)  
**Assessment Date:** 2026-12-27  
**Overall Risk Status:** CRITICAL (13 Open Findings: 3 Critical, 6 High, 3 Medium, 1 Low)

---

## Task Overview & Progress Tracker

### Current Active Findings (Audit Cycle: 2026-12-27)
- [ ] **SEC-20 (Critical):** Eliminate Plaintext Camera Admin Credential Disclosure & Cross-Tenant BOLA (`DeviceController::streamCredentials`)
- [ ] **SEC-21 (Critical):** Remediate Read-Response SSRF, Cross-Tenant BOLA & Cross-Org Alert Leakage in External Notification Channels (`NotificationChannelController`, `ExternalNotificationService`)
- [ ] **SEC-22 (Critical):** Replace Wildcard `trustProxies('*')` to Prevent IP Spoofing, Webhook/WAN Reverse-Poll Forgery & Rate-Limit Bypass (`bootstrap/app.php`, `HttpWebhookController`, `WanReversePollingController`)
- [ ] **SEC-23 (High):** Restrict `opcodesio/log-viewer` and Scramble OpenAPI Docs (`viewApiDocs`) in Production (`AppServiceProvider`, `config/log-viewer.php`)
- [ ] **SEC-24 (High):** Block Non-Super-Admin Privilege Escalation in `RoleController` & Revoke Sanctum Tokens on Admin Password Reset (`RoleController`, `UserController`)
- [ ] **SEC-25 (High):** Redact Biometric Facial Payloads (`picinfo`) & Government ID PII from Application Logs (`SyncDevicePersonnelJob`, `MqttListenCommand`)
- [ ] **SEC-26 (High):** Disallow SVG Uploads, Sanitize Raw `photo_base64`, Harden Local Path Reads/SSRF TOCTOU & Restrict `PushVideo` MIME Types (`StoreEmployeeRequest`, `UpdateEmployeeRequest`, `EmployeeController`, `ImageStorageService`, `HttpWebhookController`)
- [ ] **SEC-27 (High):** Enforce MQTT Broker Authentication, Gate `PushAck` Behind Enrollment Check & Stop Rogue Device Flooding (`MqttListenCommand`, `.env.example`)
- [ ] **SEC-28 (High):** Remove Production Quick-Fill Credentials from `LoginPage.vue` & Guard Default Seeder Accounts (`LoginPage.vue`, `RolesAndPermissionsSeeder`)
- [ ] **SEC-29 (Medium):** Fix Fail-Open Tenant Guard (`ResolvesTenantOrganization`) & Enforce Org/Manager Scoping Across Domain Controllers (`ResolvesTenantOrganization`, `DeviceController`, `VisitorController`, `PersonnelController`, `AccessGroupController`, `BulkCampaignController`, `PayrollAdjustmentController`, `OvertimeRequestController`, `LeaveController`, `RegularizationController`)
- [ ] **SEC-30 (Medium):** Remove Hardcoded Default Camera Credentials (`admin`/`admin`) & Migrate Away from Client-Side MD5 Stream Auth (`DeviceController`, `CameraLivePreviewModal.vue`, `cameraHqPlayer.js`)
- [ ] **SEC-31 (Medium):** Lock Down Reverb Allowed Origins, Publish Strict `config/cors.php`, Eliminate Host-Header CSP Injection & Migrate Auth Tokens Off `localStorage` (`config/reverb.php`, `SecurityHeaders`, `authStore.js`)
- [ ] **SEC-32 (Low):** Sanitize CSV Import Exception Responses, Use `hash_equals()` / Remove `?secret=` Query Auth & Add Signed URL Accessors to `DeviceAlert` (`EmployeeController`, `HttpWebhookController`, `WanReversePollingController`, `DeviceAlert`)

### Previously Resolved & Archived Tasks (Audit Cycle: 2026-10-07)
- [x] **SEC-11 (Critical):** Remediate BOLA/IDOR on Attendance Summary Endpoint (`EmployeeController::attendanceSummary`)
- [x] **SEC-12 (Critical):** Isolate Real-Time WebSocket Notification Broadcasting to Per-User Channels (`NotificationCreated`)
- [x] **SEC-13 (High):** Disable Unauthenticated WAN MQTT Tunnel & Prevent Rogue Device Ingestion (`MqttListenCommand`, `start-dev.sh`)
- [x] **SEC-14 (High):** Deprecate URL Query-String Token Auth in Favor of Signed Media Routes (`AuthenticateQueryToken`, `formatMediaUrl`)
- [x] **SEC-15 (Medium):** Restrict Biometric File Upload MIME Types to Disallow SVG / Prevent Stored XSS (`PersonnelController`, `ImageStorageService`)
- [x] **SEC-16 (Medium):** Enforce Consistent SSRF Protection on `photo_path` in `PersonnelController`
- [x] **SEC-17 (Medium):** Harden Content-Security-Policy Directives (`SecurityHeaders`)
- [x] **SEC-18 (Medium):** Update Vulnerable NPM and Composer Upstream Dependencies (`@vue/server-renderer`, `concurrently`, `laravel/framework`)
- [x] **SEC-19 (Low):** Prevent Reverse-Proxy Loopback IP Authentication Bypass in Webhooks (`HttpWebhookController`)

### Previously Resolved & Archived Tasks (Prior Cycle)
- [x] **SEC-01 (High):** Remove Hardcoded Backdoor Secret & Enforce Mandatory Authentication in Camera Webhooks `[ARCHIVED · Jules 10878193843185705609]`
- [x] **SEC-02 (High):** Add Permission Middleware to Telemetry Endpoints (`access-logs`, `stranger-snaps`, `sync-tasks`) `[ARCHIVED · Jules 9638457024983864081]`
- [x] **SEC-03 (High):** Enforce Tenant/User Scoping on Leave and Regularization Listing (BOLA/IDOR) `[ARCHIVED · Jules 14557360042084046356]`
- [x] **SEC-04 (High):** Migrate Biometric Image Ingestion from Public Disk to Private Biometrics Storage `[ARCHIVED · Jules 9808187318662239942]`
- [x] **SEC-05 (Medium):** Remove Mock Entity Auto-Creation from `VisitorController::block` `[ARCHIVED · Jules 17649228985988439228]`
- [x] **SEC-06 (Medium):** Revoke Active Bearer Tokens on User Password Change `[ARCHIVED · Jules 17649228985988439228]`
- [x] **SEC-07 (Medium):** Constrain Media Route Path Traversal and Directory Scope in `/api/media/{path}` `[ARCHIVED · Jules 9808187318662239942]`
- [x] **SEC-08 (Medium):** Remove Unauthenticated Mock Endpoint `/action/{operator}` from Production Web Routes `[ARCHIVED · Jules 17649228985988439228]`
- [x] **SEC-09 (Medium):** Patch High & Moderate Vulnerabilities in NPM and Composer Dependencies (`axios`, `league/commonmark`) `[ARCHIVED · Jules 9441031566168839526]`
- [x] **SEC-10 (Low):** Apply Rate Limiting to Unrestricted Public Endpoints (`/api/settings/public`) `[ARCHIVED · Jules 9638457024983864081]`

---

## Detailed Remediation Tasks (Active Cycle: 2026-12-27)

### SEC-20: Eliminate Plaintext Camera Admin Credential Disclosure & Cross-Tenant BOLA (Critical)
- **Target Files:**
  - `app/Http/Controllers/DeviceController.php`
  - `routes/api.php`
  - `resources/js/components/CameraLivePreviewModal.vue`
- **OWASP Category:** A01:2021-Broken Access Control / A02:2021-Cryptographic Failures
- **Objective:** Stop exposing decrypted camera administrative passwords to browser clients and enforce strict organization ownership on device endpoints.
- **Root Cause:**
  `routes/api.php:174` exposes `GET /api/devices/{device}/stream-credentials` to any user with `devices.view` or `devices.manage`. `DeviceController::streamCredentials()` (`DeviceController.php:176-193`) decrypts and returns plaintext `username` and `password` (`$device->password ?: 'admin'`) in JSON with zero tenant (`organization_id`) check. Because `HttpWebhookController` and `WanReversePollingController` also accept `$device->username`/`$device->password`, any low-privilege or cross-tenant viewer can harvest credentials to take over physical cameras and forge webhook/WAN telemetry.
- **Action Items:**
  1. Replace direct browser-to-camera credential delivery with a server-side authenticated media/WebSocket proxy or short-lived per-stream signed proxy token so camera admin passwords never leave the backend.
  2. Until proxied streaming is deployed, restrict the endpoint strictly to `devices.manage` (removing `devices.view`), enforce tenant `organization_id` ownership, remove `'admin'` password fallbacks, and log every access in `AuditService`.
  3. Separate camera live-stream credentials from camera administrative and webhook authentication credentials.

---

### SEC-21: Remediate Read-Response SSRF, Cross-Tenant BOLA & Cross-Org Alert Leakage in External Notification Channels (Critical)
- **Target Files:**
  - `app/Http/Controllers/NotificationChannelController.php`
  - `app/Services/ExternalNotificationService.php`
- **OWASP Category:** A10:2021-Server-Side Request Forgery (SSRF) / A01:2021-Broken Access Control
- **Objective:** Prevent outbound SSRF with response reflection, enforce tenant isolation on channel mutations/tests, and isolate dispatched alerts per organization.
- **Root Cause:**
  1. `NotificationChannelController::validateChannel()` (`NotificationChannelController.php:145`) validates `config.webhook_url` only with `['nullable', 'url', 'max:1000']`, permitting private/loopback/link-local/cloud-metadata (`169.254.169.254`) targets and `http://` URLs. `ExternalNotificationService` (`lines 151, 237, 264, 284`) calls `Http::timeout(10)->post($url, ...)` with redirects enabled and returns up to 300 characters of `$response->body()` directly in `POST /api/notification-channels/{id}/test` (`NotificationChannelController.php:123`).
  2. `update()`, `destroy()`, and `test()` (`lines 57, 94, 104`) call `NotificationChannel::findOrFail($id)` with no `canAccessTenantOrg()` check (cross-tenant BOLA).
  3. `ExternalNotificationService::dispatchForNotification()` (`line 43`) queries `NotificationChannel::where('is_active', true)->get()` with no `organization_id` filter, leaking Organization A's alerts to Organization B's Slack/Discord/Telegram/Webhook channels.
- **Action Items:**
  1. Enforce strict HTTPS-only URL validation plus host allowlists per driver (Discord/Slack/Teams domains) and resolved-IP SSRF checks (blocking RFC1918, loopback, link-local, metadata, and IPv6 ULA/loopback) both at validation time and at request-dispatch time using `Http::withoutRedirecting()` and IP pinning (`CURLOPT_RESOLVE`).
  2. Do not reflect raw upstream `$response->body()` to callers in `test()`; return generic status codes and log details server-side.
  3. Enforce `canAccessTenantOrg()` on `update()`, `destroy()`, and `test()`, and scope `dispatchForNotification()` strictly to the originating `organization_id`.

---

### SEC-22: Replace Wildcard `trustProxies('*')` to Prevent IP Spoofing, Webhook/WAN Reverse-Poll Forgery & Rate-Limit Bypass (Critical)
- **Target Files:**
  - `bootstrap/app.php`
  - `app/Http/Controllers/HttpWebhookController.php`
  - `app/Http/Controllers/WanReversePollingController.php`
  - `routes/api.php`
- **OWASP Category:** A07:2021-Identification and Authentication Failures / A05:2021-Security Misconfiguration
- **Objective:** Prevent external attackers from forging `$request->ip()` and `$request->getHost()` via `X-Forwarded-For` / `X-Forwarded-Host` headers.
- **Root Cause:**
  `bootstrap/app.php:18` sets `$middleware->trustProxies(at: '*')`. Because `HttpWebhookController::authenticateWebhook()` (`lines 78-84`) and `WanReversePollingController::authenticate()` (`lines 80-86`) fall back to checking `$request->ip() === $device->ip_address` (or loopback in `local`/`testing`) whenever `CAMERA_WEBHOOK_SECRET` is unset, any unauthenticated external caller can spoof `X-Forwarded-For` to match an enrolled device IP—stealing queued biometric sync batches (`AddPersons`/`EditPersonsNew`) from `POST /crane/heartbeat/{deviceId}` or injecting forged punches/alerts/videos. IP-based rate limits on `/api/auth/login`, `/register`, `/forgot-password`, and `/reset-password` are similarly bypassable.
- **Action Items:**
  1. Configure `$middleware->trustProxies(at: ...)` strictly from an explicit `TRUSTED_PROXIES` environment allowlist (specific reverse-proxy CIDRs/IPs, never `'*'`).
  2. Require cryptographic authentication (`CAMERA_WEBHOOK_SECRET` or per-device HMAC/Bearer token) in production and remove IP-address fallback authentication for both `HttpWebhookController` and `WanReversePollingController`.
  3. Key login/password-reset throttles on normalized account identifier (`email`) in addition to the trusted client IP.

---

### SEC-23: Restrict `opcodesio/log-viewer` and Scramble OpenAPI Docs in Production (High)
- **Target Files:**
  - `app/Providers/AppServiceProvider.php`
  - `composer.json`
  - `config/log-viewer.php` (publish & harden)
- **OWASP Category:** A01:2021-Broken Access Control / A05:2021-Security Misconfiguration
- **Objective:** Prevent unauthenticated disclosure of application logs and full API schemas.
- **Root Cause:**
  1. `composer.json:19` ships `opcodesio/log-viewer` in `require` (not `require-dev`) with no published `config/log-viewer.php` and no `viewLogViewer` Gate. In non-production environments (or any staging/tunnel deployment), `/log-viewer` and `/log-viewer/api/*` expose log viewing, downloading, and deletion without authentication.
  2. `AppServiceProvider.php:82-84` unconditionally defines `Gate::define('viewApiDocs', fn ($user = null) => true)`, exposing `/docs/api` and `/docs/api.json` publicly even in production.
- **Action Items:**
  1. Publish `config/log-viewer.php`, set `'middleware' => ['web', 'auth']`, and register `LogViewer::auth(fn ($request) => $request->user()?->hasRole('super-admin'))` (or move the package to `require-dev` if unneeded in production).
  2. Restrict `viewApiDocs` in `AppServiceProvider.php` to authenticated `super-admin`/`admin` users or non-production environments only.

---

### SEC-24: Block Non-Super-Admin Privilege Escalation in `RoleController` & Revoke Sanctum Tokens on Admin Password Reset (High)
- **Target Files:**
  - `app/Http/Controllers/RoleController.php`
  - `app/Http/Controllers/UserController.php`
  - `database/seeders/RolesAndPermissionsSeeder.php`
- **OWASP Category:** A01:2021-Broken Access Control / A07:2021-Identification and Authentication Failures
- **Objective:** Prevent horizontal/vertical RBAC privilege escalation and ensure compromised sessions terminate immediately on admin password resets.
- **Root Cause:**
  1. `RolesAndPermissionsSeeder.php:123` grants `roles.manage` to the non-super-admin `admin` role. Unlike `UserController`, `RoleController::store()` (`lines 29-55`) and `RoleController::update()` (`lines 75-105`) do not block non-super-admins from modifying `super-admin`/system roles or granting permissions they do not hold, and `RoleController::destroy()` only checks `is_system`.
  2. `UserController::update()` (`lines 275-308`) only revokes `$user->tokens()->delete()` when `! $user->is_active`; resetting a compromised user's password leaves existing Sanctum Bearer tokens valid indefinitely.
- **Action Items:**
  1. In `RoleController::update()` and `destroy()`, forbid non-super-admins from modifying the `super-admin` role (and system roles) and verify that the acting user holds every permission being assigned (no privilege escalation).
  2. In `UserController::update()`, call `$user->tokens()->delete()` whenever `! empty($validated['password'])` or when a user's roles are changed/downgraded.

---

### SEC-25: Redact Biometric Facial Payloads (`picinfo`) & Government ID PII from Application Logs (High)
- **Target Files:**
  - `app/Jobs/SyncDevicePersonnelJob.php`
  - `app/Console/Commands/MqttListenCommand.php`
- **OWASP Category:** A09:2021-Security Logging and Monitoring Failures / A02:2021-Cryptographic Failures
- **Objective:** Prevent persistent logging of raw facial biometric images and personal identity records to disk/log aggregators.
- **Root Cause:**
  `SyncDevicePersonnelJob.php:130-143` masks only `$loggablePayload['info']['pic']`, while `CameraService::buildPersonnelInfo()` also populates `info.picinfo` (full Base64 biometric photo), `idCard`, `telnum1`, `address`, and `birthday`, which are written verbatim to `laravel.log`. `MqttListenCommand.php:246` similarly logs the full raw `$data` MQTT payload on unhandled operators.
- **Action Items:**
  1. Redact `pic`, `picinfo`, `picURI`, `idCard`, `telnum1`, `address`, and `birthday` before logging in `SyncDevicePersonnelJob` (prefer logging only metadata: `sync_task_id`, `device_id`, `personnel_id`, `action`, and payload byte length).
  2. Strip biometric image and PII keys from `$data` before `Log::debug()` in `MqttListenCommand.php:246`.

---

### SEC-26: Disallow SVG Uploads, Sanitize Raw `photo_base64`, Harden Local Path Reads/SSRF TOCTOU & Restrict `PushVideo` MIME Types (High)
- **Target Files:**
  - `app/Http/Requests/StoreEmployeeRequest.php`
  - `app/Http/Requests/UpdateEmployeeRequest.php`
  - `app/Http/Controllers/EmployeeController.php`
  - `app/Services/ImageStorageService.php`
  - `app/Http/Controllers/HttpWebhookController.php`
- **OWASP Category:** A03:2021-Injection (Stored XSS) / A01:2021-Broken Access Control
- **Objective:** Close biometric file upload XSS regressions, arbitrary local disk reads, DNS-rebinding SSRF, and arbitrary binary uploads.
- **Root Cause:**
  1. `StoreEmployeeRequest.php:36` and `UpdateEmployeeRequest.php:41` use `'photo' => 'nullable|image|max:5120'`, which permits `image/svg+xml` (regressing SEC-15).
  2. `EmployeeController.php:105-128` (and `update()`) accepts unbounded raw `photo_base64` (`nullable|string`) and never overwrites `$storedBase64` with `$stored['base64']` after `storeFromBase64()`, nor validates `photo_path`/`avatar` against SSRF or allowed prefixes.
  3. `ImageStorageService::storeFromUrlOrPath()` (`lines 160-189`) checks `Storage::disk($disk)->exists($relativePath)` and `public` without rejecting `..` or constraining `$relativePath` to an allowed directory prefix; its `isSafeUrl()` check resolves DNS separately from `Http::get()`, leaving a DNS-rebinding TOCTOU window.
  4. `HttpWebhookController::handlePushVideo()` (`line 492`) accepts `mimetypes:video/mp4,application/octet-stream,video/quicktime|max:51200`, allowing arbitrary binary payloads via `application/octet-stream`.
- **Action Items:**
  1. Replace `image` with `file|mimes:jpeg,jpg,png,webp|max:5120` in `StoreEmployeeRequest` and `UpdateEmployeeRequest`; add max-length and decoded MIME checks on `photo_base64` across Employee/Personnel/Visitor requests.
  2. In `EmployeeController::store()` and `update()`, set `$storedBase64 = $stored['base64']` (or stop storing duplicate raw `photo_base64` once persisted to private disk) and reject raw untrusted `photo_path`/`avatar` values.
  3. Restrict `ImageStorageService::storeFromUrlOrPath()` local disk reads to whitelisted subdirectories with normalized traversal rejection, and pin the validated IP during outbound HTTP fetches.
  4. Remove `application/octet-stream` from `HttpWebhookController::handlePushVideo()` or verify MP4/MOV magic bytes (`ftyp`) before storing.

---

### SEC-27: Enforce MQTT Broker Authentication, Gate `PushAck` Behind Enrollment Check & Stop Rogue Device Flooding (High)
- **Target Files:**
  - `app/Console/Commands/MqttListenCommand.php`
  - `.env.example`
- **OWASP Category:** A07:2021-Identification and Authentication Failures
- **Objective:** Prevent unauthenticated MQTT clients from flooding the `devices` table or eliciting pre-auth ACKs.
- **Root Cause:**
  `.env.example:52` still defaults to `MQTT_AUTH=false`. In `MqttListenCommand.php`, `sendPushAck()` is invoked *before* `isDeviceRegisteredAndActive($deviceId)` in telemetry handlers, and `handleHeartbeat()` (`lines 398-420`) still calls `Device::firstOrCreate()` for any arbitrary `device_id`, allowing database table flooding and cache pollution.
- **Action Items:**
  1. Default `MQTT_AUTH=true` with strong broker credentials and TLS (`8883`) in `.env.example` and production deployment configs.
  2. Move `isDeviceRegisteredAndActive($deviceId)` *before* `sendPushAck()` in all MQTT handlers.
  3. Stop auto-inserting unknown `device_id` records in `handleHeartbeat()`; log and rate-limit unknown device IDs instead.

---

### SEC-28: Remove Production Quick-Fill Credentials from `LoginPage.vue` & Guard Default Seeder Accounts (High)
- **Target Files:**
  - `resources/js/views/LoginPage.vue`
  - `database/seeders/RolesAndPermissionsSeeder.php`
- **OWASP Category:** A07:2021-Identification and Authentication Failures / A05:2021-Security Misconfiguration
- **Objective:** Eliminate hardcoded demo credentials and one-click admin autofill buttons from production bundles and seeders.
- **Root Cause:**
  `resources/js/views/LoginPage.vue:146-184` unconditionally renders a "Quick Fill Roles" panel with `pw: password` and one-click buttons for `admin@camera.hub`, `hr@camera.hub`, `security@camera.hub`, and `reception@camera.hub` in production builds. `RolesAndPermissionsSeeder.php:174-243` seeds 10 accounts (including two `super-admin` accounts) with `Hash::make('password')` with no environment guard.
- **Action Items:**
  1. Gate the Quick-Fill panel behind `import.meta.env.DEV && import.meta.env.VITE_ENABLE_DEMO_LOGIN === 'true'` so Vite tree-shakes it from production bundles.
  2. Guard default user creation in `RolesAndPermissionsSeeder.php` so demo passwords (`password`) are never seeded in production; require an environment-supplied initial admin password or interactive artisan command.

---

### SEC-29: Fix Fail-Open Tenant Guard & Enforce Org/Manager Scoping Across Domain Controllers (Medium)
- **Target Files:**
  - `app/Traits/ResolvesTenantOrganization.php`
  - `app/Http/Controllers/DeviceController.php`
  - `app/Http/Controllers/VisitorController.php`
  - `app/Http/Controllers/PersonnelController.php`
  - `app/Http/Controllers/AccessGroupController.php`
  - `app/Http/Controllers/BulkCampaignController.php`
  - `app/Http/Controllers/DeviceAlertController.php`
  - `app/Http/Controllers/PayrollAdjustmentController.php`
  - `app/Http/Controllers/OvertimeRequestController.php`
  - `app/Http/Controllers/LeaveController.php`
  - `app/Http/Controllers/RegularizationController.php`
  - `routes/api.php`
- **OWASP Category:** A01:2021-Broken Access Control
- **Objective:** Enforce fail-closed multi-tenant isolation and reporting-manager approval boundaries consistently across all domain controllers.
- **Root Cause:**
  1. `ResolvesTenantOrganization::canAccessTenantOrg()` (`lines 76-90`) returns `true` whenever `! $user` or `! $user->organization_id` (fail-open for unassigned non-super-admin users).
  2. `DeviceController`, `VisitorController`, `PersonnelController`, `AccessGroupController`, `BulkCampaignController`, and `DeviceAlertController` do not apply `ResolvesTenantOrganization`, allowing cross-organization access/mutations.
  3. `PayrollAdjustmentController.php:42-43` validates `source_payroll_run_id`/`target_payroll_run_id` with unscoped `exists:payroll_runs,id`.
  4. `OvertimeRequestController`, `LeaveController`, and `RegularizationController` scope `index()` for managers (`reporting_manager_id`) but do not enforce that check on `approve()`/`reject()`.
  5. `routes/api.php:209` guards `personnel/{personnel}/convert-to-employee` with OR middleware `permission:personnel.edit,employees.create`, allowing a user without `employees.create` to create employees.
- **Action Items:**
  1. Make `canAccessTenantOrg()` fail-closed (`return false` when `! $user`, and for non-super-admins with `organization_id === null`, allow only `allowGlobalNull` or deny).
  2. Apply `ResolvesTenantOrganization` scoping across `DeviceController`, `VisitorController`, `PersonnelController`, `AccessGroupController`, `BulkCampaignController`, and `DeviceAlertController`.
  3. Scope `PayrollAdjustmentController` run IDs to `$employee->organization_id`, enforce `reporting_manager_id` on `approve()`/`reject()` for non-HR managers, and require `employees.create` on `convert-to-employee`.

---

### SEC-30: Remove Hardcoded Default Camera Credentials (`admin`/`admin`) & Migrate Away from Client-Side MD5 Stream Auth (Medium)
- **Target Files:**
  - `app/Http/Controllers/DeviceController.php`
  - `resources/js/components/CameraLivePreviewModal.vue`
  - `resources/js/utils/cameraHqPlayer.js`
- **OWASP Category:** A02:2021-Cryptographic Failures / A07:2021-Identification and Authentication Failures
- **Objective:** Eliminate default `admin`/`admin` camera credentials and weak client-side MD5 authentication.
- **Root Cause:**
  `DeviceController::store()` (`lines 83-85`) defaults new devices to `'username' => 'admin', 'password' => 'admin'`. `CameraLivePreviewModal.vue:286-288` and `cameraHqPlayer.js:230-231` repeat the `'admin'` fallback, and `cameraHqPlayer.js:362` computes `md5(this.username + this.password + this.key)` in browser JS.
- **Action Items:**
  1. Require explicit per-device credentials during device provisioning (no `'admin'` defaults in backend or frontend).
  2. Move camera handshake/stream termination behind a server-side proxy so camera credentials and MD5 handshakes remain on an isolated management VLAN.

---

### SEC-31: Lock Down Reverb Allowed Origins, Publish Strict `config/cors.php`, Eliminate Host-Header CSP Injection & Migrate Auth Tokens Off `localStorage` (Medium)
- **Target Files:**
  - `config/reverb.php`
  - `config/cors.php` (publish & configure)
  - `app/Http/Middleware/SecurityHeaders.php`
  - `resources/js/stores/authStore.js`
- **OWASP Category:** A05:2021-Security Misconfiguration
- **Objective:** Harden cross-origin boundaries, CSP directives, and SPA session token storage.
- **Root Cause:**
  1. `config/reverb.php:85` sets `'allowed_origins' => ['*']`, and `config/cors.php` is absent (falling back to Laravel's default `'allowed_origins' => ['*']`).
  2. `SecurityHeaders.php:34, 81-105` keeps `'unsafe-inline'` in `script-src`, hardcodes cleartext `ws://*.philyra.cloud` / `http://*.philyra.cloud` in `connect-src`, and injects `$request->getHost()` into `connect-src` (even in production) and `script-src`/`style-src` (non-prod)—which is attacker-controllable via `X-Forwarded-Host` while `trustProxies('*')` is active.
  3. `resources/js/stores/authStore.js` stores long-lived Sanctum Bearer tokens in `localStorage`, making any XSS an immediate full session takeover.
- **Action Items:**
  1. Restrict `config/reverb.php` `allowed_origins` to explicit `APP_URL` / frontend origins from environment config, and publish a locked-down `config/cors.php`.
  2. In `SecurityHeaders.php`, derive allowed CSP hosts strictly from `config('app.url')` and configured Reverb host (never `$request->getHost()`), remove cleartext `http://`/`ws://` wildcards in production, and adopt Vite CSP nonces to remove `'unsafe-inline'`.
  3. Migrate first-party SPA authentication to Sanctum `HttpOnly`, `Secure`, `SameSite=Lax` cookie-based sessions instead of `localStorage` Bearer tokens.

---

### SEC-32: Sanitize CSV Import Exception Responses, Use `hash_equals()` / Remove `?secret=` Query Auth & Add Signed URL Accessors to `DeviceAlert` (Low)
- **Target Files:**
  - `app/Http/Controllers/EmployeeController.php`
  - `app/Http/Controllers/HttpWebhookController.php`
  - `app/Http/Controllers/WanReversePollingController.php`
  - `app/Models/DeviceAlert.php`
- **OWASP Category:** A05:2021-Security Misconfiguration / A02:2021-Cryptographic Failures
- **Objective:** Eliminate internal error leakage, harden webhook secret comparisons, and unify private media signing.
- **Root Cause:**
  1. `EmployeeController::import()` (`line 670`) returns `'Import failed: ' . $e->getMessage()` directly in HTTP 422 responses, leaking SQL/database schema details.
  2. `HttpWebhookController.php:50-54` and `WanReversePollingController.php:68-72` compare `CAMERA_WEBHOOK_SECRET` using non-constant-time `===` and accept `?secret=` via URL query string (CWE-598).
  3. `DeviceAlert` does not convert stored `snap_pic_url`/`scene_pic_url`/`video_url` into temporary signed URLs like `AccessLog` and `Personnel`.
- **Action Items:**
  1. Log the full exception in `EmployeeController::import()` and return a generic error message to the client.
  2. Replace `===` with `hash_equals()` and deprecate/remove `?secret=` query parameter authentication in both webhook controllers.
  3. Add temporary signed URL accessors for `DeviceAlert` media paths on private disks.

---

## Previously Remediated Tasks (Audit Cycle: 2026-10-07 — Reference)

### SEC-11: Remediate BOLA/IDOR on Attendance Summary Endpoint (Critical)
- **Target Files:**
  - `routes/api.php`
  - `app/Http/Controllers/EmployeeController.php`
- **OWASP Category:** A01:2021-Broken Access Control
- **Objective:** Prevent non-manager employees from querying attendance summaries and biometric punch logs of other employees.
- **Root Cause:**
  `routes/api.php` lists `selfservice.view` alongside `employees.view` in the `permission` middleware (which uses OR logic). In `EmployeeController::attendanceSummary`, there is no validation verifying that an employee with only `selfservice.view` is restricted to their own ID (`$request->user()->employee?->id === $id`).
- **Action Items:**
  1. In `EmployeeController::attendanceSummary`, inspect `$user->hasPermission(['employees.view', 'attendance.view', 'employees.manage'])` or managerial roles.
  2. If the user does not possess managerial privileges, enforce `$user->employee?->id === (int) $id`. If mismatched or user has no employee profile, return `403 Forbidden`.
  3. Add adversarial unit/feature test verifying that employee A receives HTTP 403 when requesting employee B's attendance summary.

---

### SEC-12: Isolate Real-Time WebSocket Notification Broadcasting to Per-User Channels (Critical)
- **Target Files:**
  - `app/Events/NotificationCreated.php`
  - `routes/channels.php`
  - `resources/js/App.vue`
- **OWASP Category:** A01:2021-Broken Access Control
- **Objective:** Prevent cross-user data leakage of confidential in-app notifications over Laravel Reverb WebSockets.
- **Root Cause:**
  `NotificationCreated` broadcasts to `new PrivateChannel('notifications')`. `routes/channels.php` authorizes any authenticated user (`$user !== null`) to subscribe to `private-notifications`. Consequently, all private notifications (leave requests, reprimands, security notices) are broadcast to all connected users.
- **Action Items:**
  1. Update `NotificationCreated::broadcastOn()` to broadcast strictly to `new PrivateChannel('notifications.' . $this->notification->user_id)`.
  2. Deprecate or remove the permissive global `Broadcast::channel('notifications', ...)` in `routes/channels.php`.
  3. Update `resources/js/App.vue` to join the user-scoped channel: `echo.private(`notifications.${authStore.user.id}`)`.

---

### SEC-13: Disable Insecure WAN MQTT Tunnel & Reject Rogue Device Ingestion (High)
- **Target Files:**
  - `start-dev.sh`
  - `.env.example`
  - `.env`
  - `app/Console/Commands/MqttListenCommand.php`
- **OWASP Category:** A05:2021-Security Misconfiguration / A07:2021-Identification and Authentication Failures
- **Objective:** Protect edge MQTT broker from anonymous WAN access and stop automatic creation of active rogue devices.
- **Root Cause:**
  `start-dev.sh` launches a public `bore` TCP tunnel (`bore.pub:35803`) exposing the unauthenticated local broker (`MQTT_AUTH=false`). `MqttListenCommand` calls `Device::firstOrCreate(..., ['is_active' => true])` upon receiving messages, permitting any attacker on the internet to inject fake punches and active devices.
- **Action Items:**
  1. Set `ENABLE_INSECURE_MQTT_TUNNEL=false` by default in `start-dev.sh` and configuration files.
  2. In `MqttListenCommand`, verify if device exists in `devices` table. If un-enrolled, drop telemetry or create in inactive status (`is_active = false`), matching `HttpWebhookController`.
  3. Enforce `MQTT_AUTH=true` with mandatory authentication credentials in all environments.

---

### SEC-14: Deprecate Query-String Token Auth in Favor of Signed Media Routes (High)
- **Target Files:**
  - `app/Http/Middleware/AuthenticateQueryToken.php`
  - `bootstrap/app.php`
  - `routes/api.php`
  - `resources/js/utils/media.js`
- **OWASP Category:** A07:2021-Identification and Authentication Failures / CWE-598
- **Objective:** Eliminate Sanctum API Bearer token exposure in URL query strings, server access logs, and HTTP Referer headers.
- **Root Cause:**
  `AuthenticateQueryToken` is prepended to the global `api` middleware group. `formatMediaUrl` appends `?token=` to all biometric media URLs in `<img>` tags, leaking long-lived bearer tokens into browser history and log files.
- **Action Items:**
  1. Remove `AuthenticateQueryToken` from the global `api` middleware stack in `bootstrap/app.php`.
  2. Implement temporary signed route helper (`URL::temporarySignedRoute`) for streaming private biometric media via `/api/media/{path}`.
  3. Update `resources/js/utils/media.js` and frontend components to use signed media URLs or standard authenticated axios blob streams rather than URL query tokens.

---

### SEC-15: Restrict Biometric File Upload MIME Types to Disallow SVG / Stored XSS (Medium)
- **Target Files:**
  - `app/Http/Controllers/PersonnelController.php`
  - `app/Services/ImageStorageService.php`
  - `routes/api.php`
- **OWASP Category:** A03:2021-Injection (Stored XSS)
- **Objective:** Prevent upload of executable SVG XML files as personnel photos and block script execution in `/api/media/{path}`.
- **Root Cause:**
  The `image` validation rule in Laravel permits `image/svg+xml`. When served via `/api/media/{path}`, SVG documents can execute inline scripts in the browser. Edge AI face recognition cameras only support raster images.
- **Action Items:**
  1. Replace `'photo' => 'nullable|image|max:10240'` with `'photo' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:10240'` in `PersonnelController.php`.
  2. In `ImageStorageService::getMedia()`, ensure SVG files are disallowed or forced to `Content-Disposition: attachment` with sandboxing headers.

---

### SEC-16: Enforce Consistent SSRF Protection on `photo_path` in Personnel Controller (Medium)
- **Target Files:**
  - `app/Http/Controllers/PersonnelController.php`
- **OWASP Category:** A10:2021-Server-Side Request Forgery (SSRF)
- **Objective:** Prevent bypass of anti-SSRF address filters when external URLs are provided in `photo_path`.
- **Root Cause:**
  `PersonnelController::store` and `update` check `isSafeUrl` only if `!empty($validated['photo_url'])`. If an attacker supplies a URL in `photo_path` and leaves `photo_url` empty, the validation exception is skipped and the parsed path is stored into the database.
- **Action Items:**
  1. Apply `filter_var($source, FILTER_VALIDATE_URL)` and `isSafeUrl($source)` validation consistently to both `photo_url` and `photo_path`.
  2. Throw `ValidationException` immediately if an unsafe address (private IP, loopback, cloud metadata `169.254.169.254`) is provided in either field.

---

### SEC-17: Harden Content-Security-Policy Directives (Medium)
- **Target Files:**
  - `app/Http/Middleware/SecurityHeaders.php`
- **OWASP Category:** A05:2021-Security Misconfiguration
- **Objective:** Restrict unsafe script evaluation and wildcard network connections in CSP headers.
- **Root Cause:**
  `SecurityHeaders` includes `'unsafe-inline'`, `'unsafe-eval'`, and wildcard `https:` in `connect-src` and `img-src`, allowing attackers to exfiltrate captured tokens to arbitrary remote servers.
- **Action Items:**
  1. Restrict `connect-src` to `'self'`, configured Reverb WebSocket origins, and Cloudflare insights.
  2. Restrict `img-src` to `'self'`, `data:`, `blob:`, and configured cloud storage endpoints.
  3. Work towards removing `'unsafe-eval'` from production script policy.

---

### SEC-18: Update Vulnerable NPM and Composer Upstream Dependencies (Medium)
- **Target Files:**
  - `package.json`
  - `package-lock.json`
  - `composer.json`
  - `composer.lock`
- **OWASP Category:** A06:2021-Vulnerable and Outdated Components
- **Objective:** Resolve reported CVEs and security advisories in application dependencies.
- **Action Items:**
  1. Run `npm update @vue/server-renderer` (GHSA-g2v6-rqmx-r4w6) and update `source-map-js` (GHSA-68fv-2mgg-jv7q).
  2. Resolve transitive `shell-quote` advisory in `concurrently` (GHSA-pqg4-j6r4-53mv).
  3. Update `laravel/framework` to `>=12.69.0` (CVE-2026-102279), `league/commonmark` (GHSA-3q6v-r5mr-hxv8), and `league/flysystem` (CVE-2026-102601).

---

### SEC-19: Prevent Reverse-Proxy Loopback IP Authentication Bypass in Webhooks (Low)
- **Target Files:**
  - `app/Http/Controllers/HttpWebhookController.php`
  - `bootstrap/app.php`
- **OWASP Category:** A07:2021-Identification and Authentication Failures
- **Objective:** Prevent spoofed webhook authentication when the application runs behind reverse proxies.
- **Root Cause:**
  `HttpWebhookController::authenticateWebhook` automatically accepts requests from `127.0.0.1` and `::1`. If trusted proxies are not configured in `bootstrap/app.php`, `$request->ip()` can evaluate to `127.0.0.1` for external client requests routed through a reverse proxy.
- **Action Items:**
  1. Restrict the loopback bypass to non-production environments (`app()->environment('local', 'testing')`).
  2. Configure `$middleware->trustProxies(...)` in `bootstrap/app.php` to ensure real client IPs are resolved.

---

## Previously Archived Tasks (Reference)

### SEC-01: Remove Hardcoded Secret & Enforce Webhook Authentication (High) `[ARCHIVED]`
- **Target Files:** `app/Http/Controllers/HttpWebhookController.php`
- **OWASP Category:** A07:2021-Identification and Authentication Failures
- **Status:** Resolved in Jules session 10878193843185705609.

### SEC-02: Protect Vision Telemetry and Sync REST Endpoints (High) `[ARCHIVED]`
- **Target Files:** `routes/api.php`, `app/Http/Controllers/AccessLogController.php`, `app/Http/Controllers/StrangerSnapController.php`
- **OWASP Category:** A01:2021-Broken Access Control
- **Status:** Resolved in Jules session 9638457024983864081.

### SEC-03: Remediate BOLA/IDOR on Self-Service Requests (High) `[ARCHIVED]`
- **Target Files:** `app/Http/Controllers/LeaveController.php`, `app/Http/Controllers/RegularizationController.php`
- **OWASP Category:** A01:2021-Broken Access Control
- **Status:** Resolved in Jules session 14557360042084046356.

### SEC-04: Enforce Private Disk Storage for Facial Biometrics (High) `[ARCHIVED]`
- **Target Files:** `app/Services/ImageStorageService.php`, `config/filesystems.php`
- **OWASP Category:** A04:2021-Insecure Design
- **Status:** Resolved in Jules session 9808187318662239942.

### SEC-05: Eliminate Mock ID Creation in `VisitorController::block` (Medium) `[ARCHIVED]`
- **Target Files:** `app/Http/Controllers/VisitorController.php`
- **OWASP Category:** A01:2021-Broken Access Control
- **Status:** Resolved in Jules session 17649228985988439228.

### SEC-06: Revoke Bearer Tokens on User Password Change (Medium) `[ARCHIVED]`
- **Target Files:** `app/Http/Controllers/AuthController.php`
- **OWASP Category:** A07:2021-Identification and Authentication Failures
- **Status:** Resolved in Jules session 17649228985988439228.

### SEC-07: Constrain Media Streaming Route Path Traversal (Medium) `[ARCHIVED]`
- **Target Files:** `routes/api.php`, `app/Services/ImageStorageService.php`
- **OWASP Category:** A01:2021-Broken Access Control
- **Status:** Resolved in Jules session 9808187318662239942.

### SEC-08: Decommission Development Mock Route in Production (Medium) `[ARCHIVED]`
- **Target Files:** `routes/web.php`, `bootstrap/app.php`
- **OWASP Category:** A05:2021-Security Misconfiguration
- **Status:** Resolved in Jules session 17649228985988439228.

### SEC-09: Remediate High-Severity Upstream Dependencies (Medium) `[ARCHIVED]`
- **Target Files:** `package.json`, `composer.json`
- **OWASP Category:** A06:2021-Vulnerable and Outdated Components
- **Status:** Resolved in Jules session 9441031566168839526.

### SEC-10: Rate Limit Public Settings Endpoint (Low) `[ARCHIVED]`
- **Target Files:** `routes/api.php`
- **OWASP Category:** A04:2021-Insecure Design
- **Status:** Resolved in Jules session 9638457024983864081.
