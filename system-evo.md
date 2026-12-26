# Architecture & Feature Recommendation Report
**Domain / Module Evaluated:** `Intelligent AI Camera Hub — Full-Stack Platform (app/, routes/, database/, resources/js/)`

---

## Baseline Assessment

This codebase already includes Milestones M1–M6, asynchronous HTTP/MQTT telemetry ingestion (`ProcessTelemetryPacketJob`), a full **Payroll Run & Ledger Engine** (`PayrollPolicy`, `PayrollGroup`, `CompensationProfile`, `PayComponent`, `PayrollAdjustment`, `PayrollRun` lifecycle, PDF `Payslip`, `PayrollStatutorySeeder`), **Overtime Requests**, **External Notification Channels** (Discord, Telegram, Slack, Teams, Webhook), **Verified Admin Bots** (Telegram, Discord, Viber), **WAN Reverse Polling**, and scheduled `DailyAttendanceFinalizerJob` / `ReapExpiredDeviceCommandsJob`.

The proposals and tasks below target the highest-leverage **remaining** business, compliance, security, and DX gaps.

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
  - `DeviceController` and `PersonnelController` do not apply `ResolvesTenantOrganization`.
  - No `app/Policies/` directory exists; object-level ownership and manager-subordinate checks are duplicated inside controllers.
- **Recommended Evolution & Tasks:**
  - [ ] Pass `?int $organizationId` into `ExternalNotificationService::dispatchForNotification()` and filter channels to `organization_id = $orgId OR organization_id IS NULL`.
  - [ ] Add `ResolvesTenantOrganization` checks to `NotificationChannelController` (`update`, `destroy`, `test`), `DeviceController`, `PersonnelController`, `VisitorController`, and `AccessLogController`.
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
- **Area:** `app/Http/Controllers/DeviceController.php` (871 lines), `app/Http/Controllers/PayrollExportController.php` (471 lines), `app/Observers/EmployeeObserver.php`, `app/Providers/AppServiceProvider.php`
- **Current Friction:**
  - `DeviceController` (871 lines) mixes CRUD, downlink MQTT/SysParam commands, firmware upgrades, live stream credentials, face DB imports, audits, and bulk campaigns.
  - Production code branches on `app()->runningUnitTests()` / `app()->environment('testing')` in `DeviceController::importPersonnel()`, `EmployeeObserver::deleting()`, and `AppServiceProvider::register()`.
  - `AppServiceProvider::boot()` unconditionally grants `viewApiDocs` (`fn () => true`) publicly in production and hardcodes hostnames (`camera-dev`, `8gategames.com`) for Vite hot-file suppression.
- **Recommended Evolution & Tasks:**
  - [ ] Split `DeviceController` into `DeviceController` (CRUD), `DeviceCommandController` (downlink operations, params, firmware), and `DeviceImportController` (personnel import & audit).
  - [ ] Replace `runningUnitTests()` / hardcoded hostname checks with explicit config keys (`config('camera.gateway_driver')`, `config('app.disable_vite_hot')`, `config('scramble.public_docs')`), and restrict `viewApiDocs` to authenticated admins in production.

---

### 4. Scale Nightly Batch Jobs, Add Frontend Test/Lint DX & Demo Seeding
- **Area:** `routes/console.php`, `app/Jobs/DailyAttendanceFinalizerJob.php`, `package.json`, `database/seeders/DatabaseSeeder.php`
- **Current Friction:**
  - `DailyAttendanceFinalizerJob` processes all active employees in a single queued job at `23:55`, risking timeouts at multi-tenant enterprise headcounts.
  - `package.json` lacks frontend test or lint scripts (`vitest`, `@vue/test-utils`, `eslint`).
  - `DatabaseSeeder` seeds only reference/statutory data with no opt-in demo sandbox seeder for local development and QA.
- **Recommended Evolution & Tasks:**
  - [ ] Refactor `DailyAttendanceFinalizerJob` to fan out per-organization / 250-employee slices via `Bus::batch()`.
  - [ ] Add `vitest`, `@vue/test-utils`, and `eslint` to `package.json` with CI-ready `npm test` and `npm run lint` scripts.
  - [ ] Create an opt-in `DevelopmentDemoSeeder` (`php artisan db:seed --class=DevelopmentDemoSeeder`) populating realistic multi-tenant devices, employees, compensation profiles, finalized payroll runs, and telemetry logs.
