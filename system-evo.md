# Architecture & Feature Recommendation Report
**Domain / Module Evaluated:** `Intelligent AI Camera Hub — Full-Stack Platform (app/, routes/, database/, resources/js/)`

---

## Baseline Assessment

This codebase already includes Milestones M1–M6, asynchronous HTTP/MQTT telemetry ingestion (`ProcessTelemetryPacketJob`), a full **Payroll Run & Ledger Engine** (`PayrollPolicy`, `PayrollGroup`, `CompensationProfile`, `PayComponent`, `PayrollAdjustment`, `PayrollRun` lifecycle, PDF `Payslip`, `PayrollStatutorySeeder`), **Overtime Requests**, **External Notification Channels** (Discord, Telegram, Slack, Teams, Webhook), **Verified Admin Bots** (Telegram, Discord, Viber), **WAN Reverse Polling**, and scheduled `DailyAttendanceFinalizerJob` / `ReapExpiredDeviceCommandsJob`.

The proposals and tasks below target the highest-leverage **remaining** business, compliance, security, and DX gaps.

> [!WARNING]
> **Deployment drift (verified Dec 26, 2026):** The Payroll R2 engine described above exists in code but is **not applied** on the `camera-dev` host. `php artisan migrate:status` shows 6 pending migrations (`2026_12_21_100001_add_wan_reverse_poll_to_device_commands_table`, `2026_12_22_000001_alter_tables_for_payroll_r2`, `2026_12_22_000002_create_payroll_r2_tables`, `2026_12_22_000003_add_pg_trgm_search_indexes`, `2026_12_26_000001_create_device_commands_task_id_seq`, `2026_12_26_000002_add_visitor_search_pg_trgm_indexes`). As a result, `/api/payslips`, `/api/payroll/runs`, and `/api/overtime-requests` return HTTP `500`, and the raw `SQLSTATE` text is shown to users (see `ui-ux-findings.md` P0 #1). Features 2 and 4 build on these tables, so **Priority 0 below must ship first**.

---

## Priority 0: Deployment Integrity & Release Gates (Prerequisite)

**Impact vs. Effort:** Critical Impact / Low Effort | **Complexity:** `S`

- **Current Friction (verified):**
  - 6 pending migrations on the dev host (see warning above), and no automated check that catches them.
  - `.env` on the shared dev host runs `APP_ENV=local`, `APP_DEBUG=true`, `DB_DATABASE=camera_hub_testing`, even though it is publicly reachable at `https://camera-dev.8gategames.com/`. `bootstrap/app.php` only calls `shouldRenderJsonWhen(...)`, so `QueryException` messages (including DB host, port, and schema) reach the browser.
  - There is no `.github/workflows/` directory, so tests, `npm run build`, and migration status are never run as a gate.
  - The login page always shows **Quick Fill Roles** with `pw: password` in production Vite builds (`LoginPage.vue` has no `import.meta.env` gate).
- **Tasks:**
  - [ ] Run `php artisan migrate --force` on `camera-dev`, and add `php artisan migrate --force` to the deploy script.
  - [ ] Set `APP_DEBUG=false` on any internet-facing host, and point it at a non-`_testing` database name.
  - [ ] In `bootstrap/app.php`, render `QueryException` / `PDOException` for `api/*` as a generic `ApiResponse::error('Service temporarily unavailable', 503)` with a correlation ID, and keep full details in the logs only.
  - [ ] Frontend: in `payrollStore.js` (lines 216 and 480) and similar stores, stop passing `err.response.data.message` from `5xx` responses into blocking `notify.error()` modals. Show an inline section error state with a Retry button instead.
  - [ ] Add a CI workflow (`.github/workflows/ci.yml`) that runs `composer install`, `php artisan migrate:status` against a fresh PostgreSQL service, `php artisan test`, and `npm ci && npm run build`.
  - [ ] Gate the Quick Fill Roles panel behind `import.meta.env.VITE_ENABLE_DEMO_LOGIN === 'true'`.

---

## High-Leverage Feature Proposals

| Rank | Feature Proposal | Business Impact | Engineering Effort | Impact vs. Effort Matrix | Complexity |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **1** | **Automated Employee Offboarding & Biometric Revocation Workflow** | High | Low | **High Impact / Low Effort** | `S` |
| **2** | **Payroll Disbursement Exports & Automated Batch Payslip Distribution** | High | Low–Medium | **High Impact / Low Effort** | `M` |
| **3** | **Real-Time Emergency Muster Roster & Facility Lockdown** | High | Low | **High Impact / Low Effort** | `S` |
| **4** | **Overtime Request Cancellation & Self-Service Lifecycle Parity** | Medium–High | Low | **High Impact / Low Effort** | `S` |
| **5** | **Hardened Outbound Webhook Engine (HMAC, Delivery Ledger, Replay & Tenant Isolation)** | High | Medium | **High Impact / Medium Effort** | `M` |
| **6** | **Biometric Data Retention, Scheduled Pruning & Consent Compliance Engine** | High | Medium | **High Impact / Medium Effort** | `M` |
| **7** | **Time-Windowed Access Schedules (Activating `schedule_rule_id`)** | Medium–High | Medium | **Medium Impact / Medium Effort** | `M` |

> [!NOTE]
> **Ranking revision:** Consider moving **Feature 6 (Biometric Retention & Consent)** ahead of Feature 5. `routes/console.php` confirms only `sanctum:prune-expired` prunes data, and the dev host already holds 273 stranger face snapshots with no retention policy. For a biometric system, unbounded retention of faces is a bigger legal exposure (BIPA / GDPR / PH Data Privacy Act) than unsigned webhooks.

---

### Feature 1: Automated Employee Offboarding & Biometric Revocation Workflow
**Impact vs. Effort:** High Impact / Low Effort | **Complexity:** `S`

- **Value Proposition:**
  Transitioning an employee's `employment_status` to `terminated`, `resigned`, or `suspended` (or passing `date_of_leaving`) currently does **not** revoke their facial template from edge cameras, deactivate their `User` account, or revoke Sanctum tokens. `EmployeeObserver::saved()` only clears the `emp_custom_id` cache, while biometric removal only fires on `deleting()`—which also destructively wipes `attendance_punches` and `attendance_records`, breaking payroll/audit history. Furthermore, `Personnel` does not use the `Auditable` trait, leaving biometric photo and whitelist/blacklist changes unlogged.
- **Domain Fit:**
  `Employee` already links `personnel_id`, `user_id`, `employment_status`, and `date_of_leaving`, and `AccessControlService` / `SyncPersonnelJob` already support targeted device deletions.
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Add migration for `revoked_at` (nullable timestamp) and `revocation_reason` (nullable string) on `personnel`.
  - [ ] **Auditability:** Add `use Auditable;` to `app/Models/Personnel.php` (excluding `photo_base64` from audit diffs).
  - [ ] **Service:** Create `App\Services\EmployeeOffboardingService` to atomically update `Employee` status, set `users.is_active = false`, revoke Sanctum tokens, detach `AccessGroup` memberships, dispatch `SyncPersonnelJob::dispatch($personnel, 'DELETE')`, and preserve `attendance_punches`, `attendance_records`, `payroll_items`, and `access_logs`.
  - [ ] **Observer Fix:** Remove destructive `attendance_punches` / `attendance_records` deletion from `app/Observers/EmployeeObserver.php` (`deleting()`).
  - [ ] **Scheduled Job:** Create `App\Jobs\ProcessScheduledOffboardingsJob` and register it daily at `00:05` in `routes/console.php` for employees reaching `date_of_leaving`.
  - [ ] **API & UI:** Add `POST /api/employees/{id}/offboard` and `POST /api/employees/{id}/rehire`; add Offboarding modal with revocation checklist (tokens revoked, edge camera deletion `SyncTask` status) in Employee Directory.

---

### Feature 2: Payroll Disbursement Exports & Automated Batch Payslip Distribution
**Impact vs. Effort:** High Impact / Low Effort | **Complexity:** `M`

- **Value Proposition:**
  `PayrollRunController` drives runs through `draft -> computed -> reviewed -> approved -> finalized -> paid`, and `PayslipController` renders individual PDFs via `barryvdh/laravel-dompdf`. However, employees must manually log in to download payslips, and HR lacks bank credit upload files and monthly government statutory remittance reports.
- **Domain Fit:**
  Directly builds on `PayrollRun`, `PayrollItem`, `PayslipPdfService`, `phpoffice/phpspreadsheet`, `PayrollStatutorySeeder`, and the existing `BotController` / Mail infrastructure.
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Add migration for `bank_name`, `bank_account_number` (encrypted cast), `bank_account_name`, and statutory IDs on `employee_compensation_profiles` (or `employees`); add `distributed_at` and `distribution_channel` to `payslips`.
  - [ ] **Batch Distribution Job:** Create `App\Jobs\DistributePayrollPayslipsJob` to fan out queued email / Telegram / Viber payslip deliveries with optional PDF password protection and record `payslips.distributed_at`.
  - [ ] **Disbursement & Statutory Exports:** Create `App\Services\PayrollDisbursementExportService` to generate bank disbursement CSV/XLSX files (`generic`, `bdo`, `bpi`) and monthly statutory remittance schedules (SSS, PhilHealth, Pag-IBIG, withholding tax) from finalized `PayrollRun` items.
  - [ ] **API & UI:** Add `POST /api/payroll/runs/{id}/distribute-payslips`, `GET /api/payroll/runs/{id}/export/bank-disbursement`, and `GET /api/payroll/reports/statutory-remittance`; expose actions on the finalized `PayrollRun` detail view.

---

### Feature 3: Real-Time Emergency Muster Roster & Facility Lockdown
**Impact vs. Effort:** High Impact / Low Effort | **Complexity:** `S`

- **Value Proposition:**
  During fires, earthquakes, or security incidents, safety marshals need a live, site-scoped headcount of all employees and visitors currently inside a facility, emergency door release/lockdown commands, and instant alert broadcast to security teams.
- **Domain Fit:**
  Aggregates existing directional `AttendancePunch` records (`direction = 'in' | 'out'`), active `Visit` records (`status = 'checked_in'`), `Location` hierarchy, `BulkDeviceCampaignJob`, and the existing Verified Admin Bots (Telegram/Discord/Viber).
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Add migrations for `emergency_events` (`id`, `organization_id`, `location_id`, `triggered_by`, `type`, `status`, `triggered_at`, `resolved_at`, `timestamps`) and `muster_checkins` (`id`, `emergency_event_id`, `subject_type`, `subject_id`, `status`, `accounted_by`, `accounted_at`).
  - [ ] **Service & Events:** Create `App\Services\MusterRosterService` (live on-premises headcount per `location_id` + PDF/CSV export via `barryvdh/laravel-dompdf`), `App\Events\EmergencyAlertBroadcasted` (Reverb), and high-priority dispatch to verified Telegram/Discord/Viber admin bots.
  - [ ] **API & UI:** Add `GET /api/emergency/muster-roster`, `GET /api/emergency/muster-roster/export`, `POST /api/emergency/events`, `PUT /api/emergency/events/{id}/resolve`, and `PATCH /api/emergency/events/{id}/muster/{subjectId}`; build mobile-first `MusterRosterView.vue` with tap-to-account check-off.

---

### Feature 4: Overtime Request Cancellation & Self-Service Lifecycle Parity
**Impact vs. Effort:** High Impact / Low Effort | **Complexity:** `S`

- **Value Proposition:**
  `OvertimeRequestController` only supports `store`, `approve`, and `reject`. Unlike `LeaveRequest` and `RegularizationRequest`, employees and HR cannot cancel a pending or approved overtime request.
- **Domain Fit:**
  Directly extends `app/Http/Controllers/OvertimeRequestController.php` and reuses `AttendanceProcessingService::assertDateNotLockedForEmployee()` and `recalculateDailyAttendance()`.
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Add migration allowing `cancelled` status on `overtime_requests` plus `cancelled_by`, `cancelled_at`, and `cancellation_reason` columns.
  - [ ] **Controller & Guard:** Implement `OvertimeRequestController::cancel()` with tenant/ownership checks, `assertDateNotLockedForEmployee()` payroll-lock guard, and `recalculateDailyAttendance()` recalculation when cancelling an approved request.
  - [ ] **API & UI:** Register `POST|PUT /api/overtime-requests/{id}/cancel` in `routes/api.php` and add "Cancel" action in Self-Service Portal & Manager Overtime Queue.

---

### Feature 5: Hardened Outbound Webhook Engine (HMAC Signing, Delivery Ledger, Replay & Tenant Isolation)
**Impact vs. Effort:** High Impact / Medium Effort | **Complexity:** `M`

- **Value Proposition:**
  `ExternalNotificationService::sendGenericWebhook()` sends unsigned JSON payloads without SSRF URL validation, lacks a delivery history table or replay mechanism, and has no circuit breaker for dead endpoints.
- **Domain Fit:**
  Hardens the existing `NotificationChannel` and `SendExternalNotificationJob` infrastructure without introducing a parallel system.
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Add `signing_secret` (encrypted cast) and `consecutive_failures` to `notification_channels`; create `notification_channel_deliveries` table (`id`, `notification_channel_id`, `idempotency_key`, `event_category`, `payload`, `status_code`, `response_excerpt`, `duration_ms`, `status`, `created_at`).
  - [ ] **Security & Reliability:** Sign outbound webhook payloads with `X-CameraHub-Signature-256` and `X-CameraHub-Delivery-Id`; enforce SSRF URL validation on save and dispatch; implement circuit-breaker auto-pause after 10 consecutive failures.
  - [ ] **API & UI:** Add `GET /api/notification-channels/{id}/deliveries` and `POST /api/notification-channels/{id}/deliveries/{deliveryId}/replay`; add delivery history drawer & secret rotation UI in `SettingsHub`.

---

### Feature 6: Biometric Data Retention, Scheduled Pruning & Consent Compliance Engine
**Impact vs. Effort:** High Impact / Medium Effort | **Complexity:** `M`

- **Value Proposition:**
  Only `sanctum:prune-expired` is currently scheduled in `routes/console.php`. `access_logs`, `stranger_snaps`, `device_alerts`, `sync_tasks`, `device_commands`, and stored JPEG snapshots grow indefinitely—creating GDPR/BIPA/PDPA compliance exposure and unbounded storage growth.
- **Domain Fit:**
  Extends `SettingService` and `ImageStorageService` with policy-driven retention and right-to-erasure workflows.
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Seed retention policy settings (`retention.stranger_snaps_days`, `retention.access_logs_days`, `retention.device_commands_days`, `retention.sync_tasks_days`); add `biometric_consent_at` and `biometric_consent_version` to `personnel` and `visitors`.
  - [ ] **Pruning & Erasure:** Implement `MassPrunable` on `StrangerSnap`, `DeviceCommand`, `SyncTask`, and `AccessLog` (with batch media cleanup), schedule `model:prune` daily in `routes/console.php`, and build `App\Services\DataErasureService` (PII anonymization + photo purge + edge camera `DELETE`).
  - [ ] **API & UI:** Add `POST /api/personnel/{id}/erase-biometrics` and `POST /api/visitors/{id}/erase-biometrics`; add "Data Retention & Privacy" panel in `SettingsHub`.

---

### Feature 7: Time-Windowed Access Schedules (Activating `schedule_rule_id`)
**Impact vs. Effort:** Medium Impact / Medium Effort | **Complexity:** `M`

- **Value Proposition:**
  `access_group_personnel.schedule_rule_id` is currently an unbacked column with no model, enforcement, or UI for time-bounded physical access.
- **Domain Fit:**
  Completes `AccessControlService` and maps directly to camera hardware `tempValid` / `validBegin` / `validEnd` MQTT parameters.
- **System Blueprint & Tasks:**
  - [ ] **Data Layer:** Create `access_schedule_rules` table (`id`, `organization_id`, `name`, `days_of_week`, `start_time`, `end_time`, `timezone`, `is_active`, `timestamps`) and add FK constraint on `access_group_personnel.schedule_rule_id`.
  - [ ] **Evaluator & Alerts:** Create `App\Services\AccessScheduleEvaluator` to push computed `validBegin`/`validEnd` windows in `SyncDevicePersonnelJob` and emit `DeviceAlert` (`UNAUTHORIZED_HOURS`) on out-of-window verifications.
  - [ ] **API & UI:** Register `apiResource('access-schedule-rules', AccessScheduleRuleController::class)` and add schedule rule selector to Access Group assignment UI.

---

## Architectural Refactoring & DX Upgrades

### 1. Close Multi-Tenant Isolation Gaps & Introduce Laravel Policies
- **Area:** `app/Services/ExternalNotificationService.php`, `app/Http/Controllers/NotificationChannelController.php`, `app/Http/Controllers/DeviceController.php`, `app/Http/Controllers/PersonnelController.php`, `app/Policies/`
- **Current Friction:**
  - `ExternalNotificationService::dispatchForNotification()` queries `NotificationChannel::where('is_active', true)->get()` globally without `organization_id`, leaking alerts across tenants.
  - `NotificationChannelController::update()`, `destroy()`, and `test()` call `NotificationChannel::findOrFail($id)` without verifying `canAccessTenantOrg()` (IDOR).
  - `DeviceController`, `PersonnelController`, `VisitorController`, and `AccessLogController` do not apply `ResolvesTenantOrganization` (verified: the trait is used by 18 controllers, none of these four).
  - `access_logs` and `stranger_snaps` have **no `organization_id` column**; only `devices` does (`2026_09_30_000010_add_organization_and_role_to_devices_table`). Tenant scoping for telemetry must therefore join through `devices.organization_id`, or a denormalized `organization_id` column must be added and backfilled.
  - No `app/Policies/` directory exists; object-level ownership and manager-subordinate checks are duplicated inside controllers.
- **Recommended Evolution & Tasks:**
  - [ ] Pass `?int $organizationId` into `ExternalNotificationService::dispatchForNotification()` and filter channels to `organization_id = $orgId OR organization_id IS NULL`.
  - [ ] Add `ResolvesTenantOrganization` checks to `NotificationChannelController` (`update`, `destroy`, `test`), `DeviceController`, `PersonnelController`, `VisitorController`, and `AccessLogController`.
  - [ ] Add an indexed, backfilled `organization_id` to `access_logs` and `stranger_snaps` (set at ingest from `devices.organization_id` in `ProcessTelemetryPacketJob`) so tenant filters don't need a join on high-volume tables.
  - [ ] Introduce `app/Policies/` (`PayrollRunPolicy`, `PayslipPolicy`, `OvertimeRequestPolicy`, `DevicePolicy`, `NotificationChannelPolicy`) and replace inline authorization logic in controllers.

---

### 2. Modularize `routes/api.php`, Standardize `ApiResponse` & Add `/api/v1` Versioning
- **Area:** `routes/api.php` (532 lines), `app/Http/Responses/ApiResponse.php`, `PayrollRunController.php`, `OvertimeRequestController.php`, `NotificationChannelController.php`
- **Current Friction:**
  - `routes/api.php` is a 532-line unversioned monolith.
  - Controllers bypass `ApiResponse` with raw `response()->json(...)` returning inconsistent shapes.
  - Newly added controllers still use inline `$request->validate()` instead of Form Request classes, degrading Scramble OpenAPI schema generation.
- **Recommended Evolution & Tasks:**
  - [ ] Split `routes/api.php` into domain route files (`routes/api/v1/devices.php`, `payroll.php`, `attendance.php`, `bots.php`, `visitors.php`) mounted under `/api/v1` with backwards-compatible `/api` aliases.
  - [ ] Extract remaining inline `$request->validate()` calls into dedicated Form Requests (`StorePayrollRunRequest`, `StoreOvertimeRequest`, `StoreNotificationChannelRequest`, `OverrideAttendanceRequest`).
  - [ ] Standardize controller responses on `ApiResponse::success()` / `ApiResponse::error()`.

---

### 3. Decompose Monolithic Controllers & Remove Production Test/Host Conditionals
- **Area:** `app/Http/Controllers/DeviceController.php` (808 lines), `app/Http/Controllers/PayrollExportController.php` (514 lines), `app/Observers/EmployeeObserver.php`, `app/Providers/AppServiceProvider.php`
- **Current Friction:**
  - `DeviceController` (808 lines) mixes CRUD, downlink MQTT/SysParam commands, firmware upgrades, live stream credentials, face DB imports, audits, and bulk campaigns.
  - Production code branches on `app()->runningUnitTests()` / `app()->environment('testing')` in `DeviceController::importPersonnel()`, `EmployeeObserver::deleting()`, and `AppServiceProvider::register()`.
  - `AppServiceProvider::boot()` unconditionally grants `viewApiDocs` (`fn () => true`) publicly in production and hardcodes hostnames (`camera-dev`, `8gategames.com`) for Vite hot-file suppression.
- **Recommended Evolution & Tasks:**
  - [ ] Split `DeviceController` into `DeviceController` (CRUD), `DeviceCommandController` (downlink operations, params, firmware), and `DeviceImportController` (personnel import & audit).
  - [ ] Replace `runningUnitTests()` / hardcoded hostname checks with explicit config keys (`config('camera.gateway_driver')`, `config('app.disable_vite_hot')`, `config('scramble.public_docs')`), and restrict `viewApiDocs` to authenticated admins in production.

---

### 4. Scale Nightly Batch Jobs, Add Frontend Test/Lint DX & Consolidate Demo Seeding
- **Area:** `routes/console.php`, `app/Jobs/DailyAttendanceFinalizerJob.php`, `package.json`, `database/seeders/`
- **Current Friction (corrected):**
  - `DailyAttendanceFinalizerJob` already batches with `chunkById(250)` and pre-loads payroll locks, but all chunks still run **sequentially inside one queued job** at `23:55`. One slow tenant or a single failure blocks or aborts the whole night's run, and there is no per-chunk retry.
  - `package.json` has no frontend test or lint scripts (`vitest`, `@vue/test-utils`, `eslint`). Frontend checks today are a standalone `node tests/empirical_composables_challenge.mjs` script.
  - Demo seeders **already exist** (`CompleteSystemDemoSeeder`, `DummyDataSeeder`, `EmployeeWithPictureDemoSeeder`, plus `dummydata.php`), but they overlap, are undocumented, and are not guarded against running in production.
- **Recommended Evolution & Tasks:**
  - [ ] Keep the existing pre-load logic, but dispatch each 250-employee chunk as its own `FinalizeAttendanceChunkJob` inside `Bus::batch()` (per organization), with `allowFailures()` and a `finally()` summary notification.
  - [ ] Add `vitest`, `@vue/test-utils`, and `eslint` to `package.json` with CI-ready `npm test` and `npm run lint` scripts, and migrate `tests/empirical_composables_challenge.mjs` into Vitest specs.
  - [ ] Consolidate the three demo seeders into one documented `DevelopmentDemoSeeder` entry point, and make it refuse to run when `app()->isProduction()`.

---

### 5. Audit Trail Signal-to-Noise: Stop Auditing Device Heartbeats
- **Area:** `app/Models/Device.php`, `app/Services/CameraHttpService.php`, `app/Traits/Auditable.php`
- **Current Friction (verified):**
  - `Device` uses `Auditable`, which records every Eloquent `updated` event. It defines no `$auditExclude`, so `last_heartbeat_at` changes are audited.
  - `CameraHttpService.php:201` calls `$device->update(['last_heartbeat_at' => now()])` on every successful HTTP call, which writes a `System / Auto` `UPDATE` row to the Audit Trail roughly every minute (observed live: `3:06:10`, `3:05:10`, `3:05:00`, `3:04:10` AM...). Human admin actions get buried.
  - `MqttListenCommand` already uses query-builder `Device::where(...)->update(...)`, which skips model events, so the two heartbeat paths behave differently.
  - `Auditable::bootAuditable()` records an `update` even when every changed attribute is excluded.
- **Recommended Evolution & Tasks:**
  - [ ] Add `protected array $auditExclude = ['last_heartbeat_at', 'last_seen_ip'];` to `Device`.
  - [ ] In `Auditable`, skip `AuditService::record()` when `array_diff(array_keys($model->getChanges()), $model->getAuditExclude())` is empty.
  - [ ] Make `CameraHttpService` use `Device::whereKey($device->id)->update([...])` (or `updateQuietly`) for heartbeats, matching `MqttListenCommand`.
  - [ ] Add a scheduled prune of old audit rows to the Feature 6 retention settings (`retention.audit_logs_days`).

---

### 6. Request Filter Hygiene (`has()` vs `filled()`)
- **Area:** `app/Http/Controllers/AccessLogController.php` (lines 20, 24), `app/Http/Controllers/PersonnelController.php` (line 46)
- **Current Friction (verified):** Laravel's `ConvertEmptyStringsToNull` middleware turns `?verify_status=` into `null`. The check `$request->has('verify_status') && $request->input('verify_status') !== ''` then passes (`null !== ''`), and `(int) null` produces `WHERE verify_status = 0`. This is why **Access Audit Logs shows 0 of 65 records** on the live site (`ui-ux-findings.md` P0 #2). `PersonnelController` uses the same pattern for `person_type`; it hasn't broken visibly only because `person_type = 0` (whitelist) is the most common value, so blacklisted people would be silently hidden.
- **Recommended Evolution & Tasks:**
  - [ ] Replace these checks with `$request->filled('verify_status')` / `$request->filled('person_type')`.
  - [ ] Grep for the same `has(...) && ... !== ''` pattern across all controllers and add a feature test that sends empty filter params and asserts the unfiltered count.
  - [ ] Longer term, move list filters into Form Requests with `nullable|integer` rules (ties into Refactor #2).

---

### 7. Frontend Shell & Design-System Consolidation
- **Area:** `resources/js/App.vue`, `resources/js/utils/notify.js`, hub components (`SettingsHub.vue`, `ScheduleHub.vue`, payroll/leave hubs)
- **Current Friction:** The live UI audit in `ui-ux-findings.md` found structural issues that are cheaper to fix once in shared components than per view:
  - The desktop sidebar is not height-locked (`lg:static` without `lg:h-screen`), so it grows to 1010px on a 900px screen and hides the sign-out footer.
  - The 6-card camera KPI strip renders on all 16 modules, including Payroll, Leave, and Settings.
  - There are 4 different tab-bar patterns across hubs.
  - Emoji icons are used in buttons even though `lucide-vue-next` is already installed (e.g., a near-invisible purple `➕` on indigo buttons, double camera icons).
  - `notify.js` always styles `denyButton` as destructive red, so neutral actions like "Have a reset token?" look dangerous.
- **Recommended Evolution & Tasks:**
  - [ ] Change the shell to `h-screen overflow-hidden` with `lg:h-screen` on `<aside>`.
  - [ ] Scope the KPI strip to telemetry routes (`live`, `strangers`, `alerts`, `devices`, `sync`) via route metadata.
  - [ ] Extract a shared `<ModuleTabs>` component and adopt it in every hub.
  - [ ] Replace emoji icons in buttons/nav with Lucide components.
  - [ ] Add a `variant: 'neutral' | 'destructive'` option for `denyButton` in `notify.js` and use `actions: 'gap-2'` for button spacing.
  - [ ] Extend `tests/Feature/ThemeSystemContractTest.php` with a light-mode contrast rule (no `text-slate-400` on white for body text).
