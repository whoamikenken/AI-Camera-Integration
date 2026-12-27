# Pending Tasks — Consolidated Roadmap

> Consolidated task backlog joined from:
> - [`system-evo.md`](./system-evo.md) — Deployment Integrity, Feature Proposals (1–7), and Architectural/DX Refactors (1–7)
> - [`docs/plans/tasks-ui-ux.md`](./docs/plans/tasks-ui-ux.md) — UI/UX Improvement Plan (Phases 1–4, Technical Debt, and Verification Checklist)

---

## Summary

| Section | Source | Completed | Remaining (Host / Manual QA) |
| :--- | :--- | :---: | :---: |
| **Part 1: Priority 0 — Deployment Integrity & Release Gates** | `system-evo.md` | 4 | 2 |
| **Part 2: High-Leverage Feature Proposals (Features 1–7)** | `system-evo.md` | 25 | 0 |
| **Part 3: Architectural Refactoring & DX Upgrades (Refactors 1–7)** | `system-evo.md` | 25 | 0 |
| **Part 4: UI/UX Improvement Roadmap (Phases 1–4, Debt & QA)** | `docs/plans/tasks-ui-ux.md` | 18 | 6 |
| **Total** | | **72** | **8** |

> [!NOTE]
> **Overlap & Baseline Notes:**
> - **Dark Mode (`4.1.2` in `tasks-ui-ux.md`):** Already implemented via `themeStore.js`, `ThemeSwitcher.vue`, and Tailwind v4 `.dark` tokens (see `AGENTS.md`).
> - **Remaining 8 items:** 2 host/environment ops tasks (`camera-dev` live migration + production `.env` `APP_DEBUG=false` / DB name) and 6 manual cross-browser/device QA, visual regression, and bundle audit items.

---

## Part 1: Priority 0 — Deployment Integrity & Release Gates (Prerequisite)
*Source: `system-evo.md` | Impact: Critical / Effort: Low (`S`)*

- [ ] Run `php artisan migrate --force` on `camera-dev`, and add `php artisan migrate --force` to the deploy script *(deploy scripts `start-dev.sh`, `.jules/setup.sh`, and `composer.json` already run `migrate --force`; remote `camera-dev` host execution remains an ops step)*.
- [ ] Set `APP_DEBUG=false` on any internet-facing host, and point it at a non-`_testing` database name *(host `.env` ops step)*.
- [x] In `bootstrap/app.php`, render `QueryException` / `PDOException` for `api/*` as a generic `ApiResponse::error('Service temporarily unavailable', 503)` with a correlation ID, and keep full details in the logs only.
- [x] Frontend: in `payrollStore.js` (lines 216 and 480) and similar stores, stop passing `err.response.data.message` from `5xx` responses into blocking `notify.error()` modals. Show an inline section error state with a Retry button instead.
- [x] Add a CI workflow (`.github/workflows/ci.yml`) that runs `composer install`, `php artisan migrate:status` against a fresh PostgreSQL service, `php artisan test`, and `npm ci && npm run build`.
- [x] Gate the Quick Fill Roles panel in `LoginPage.vue` behind `import.meta.env.VITE_ENABLE_DEMO_LOGIN === 'true'`.

---

## Part 2: High-Leverage Feature Proposals
*Source: `system-evo.md`*

### Feature 1: Automated Employee Offboarding & Biometric Revocation Workflow (`S`)
- [x] **Data Layer:** Add migration for `revoked_at` (nullable timestamp) and `revocation_reason` (nullable string) on `personnel`.
- [x] **Auditability:** Add `use Auditable;` to `app/Models/Personnel.php` (excluding `photo_base64` from audit diffs).
- [x] **Service:** Create `App\Services\EmployeeOffboardingService` to atomically update `Employee` status, set `users.is_active = false`, revoke Sanctum tokens, detach `AccessGroup` memberships, dispatch `SyncPersonnelJob::dispatch($personnel, 'DELETE')`, and preserve `attendance_punches`, `attendance_records`, `payroll_items`, and `access_logs`.
- [x] **Observer Fix:** Remove destructive `attendance_punches` / `attendance_records` deletion from `app/Observers/EmployeeObserver.php` (`deleting()`).
- [x] **Scheduled Job:** Create `App\Jobs\ProcessScheduledOffboardingsJob` and register it daily at `00:05` in `routes/console.php` for employees reaching `date_of_leaving`.
- [x] **API & UI:** Add `POST /api/employees/{id}/offboard` and `POST /api/employees/{id}/rehire`; add Offboarding modal with revocation checklist (tokens revoked, edge camera deletion `SyncTask` status) in Employee Directory.

### Feature 2: Payroll Disbursement Exports & Automated Batch Payslip Distribution (`M`)
- [x] **Data Layer:** Add migration for `bank_name`, `bank_account_number` (encrypted cast), `bank_account_name`, and statutory IDs on `employee_compensation_profiles` (or `employees`); add `distributed_at` and `distribution_channel` to `payslips`.
- [x] **Batch Distribution Job:** Create `App\Jobs\DistributePayrollPayslipsJob` to fan out queued email / Telegram / Viber payslip deliveries with optional PDF password protection and record `payslips.distributed_at`.
- [x] **Disbursement & Statutory Exports:** Create `App\Services\PayrollDisbursementExportService` to generate bank disbursement CSV/XLSX files (`generic`, `bdo`, `bpi`) and monthly statutory remittance schedules (SSS, PhilHealth, Pag-IBIG, withholding tax) from finalized `PayrollRun` items.
- [x] **API & UI:** Add `POST /api/payroll/runs/{id}/distribute-payslips`, `GET /api/payroll/runs/{id}/export/bank-disbursement`, and `GET /api/payroll/reports/statutory-remittance`; expose actions on the finalized `PayrollRun` detail view.

### Feature 3: Real-Time Emergency Muster Roster & Facility Lockdown (`S`)
- [x] **Data Layer:** Add migrations for `emergency_events` (`id`, `organization_id`, `location_id`, `triggered_by`, `type`, `status`, `triggered_at`, `resolved_at`, `timestamps`) and `muster_checkins` (`id`, `emergency_event_id`, `subject_type`, `subject_id`, `status`, `accounted_by`, `accounted_at`).
- [x] **Service & Events:** Create `App\Services\MusterRosterService` (live on-premises headcount per `location_id` + PDF/CSV export via `barryvdh/laravel-dompdf`), `App\Events\EmergencyAlertBroadcasted` (Reverb), and high-priority dispatch to verified Telegram/Discord/Viber admin bots.
- [x] **API & UI:** Add `GET /api/emergency/muster-roster`, `GET /api/emergency/muster-roster/export`, `POST /api/emergency/events`, `PUT /api/emergency/events/{id}/resolve`, and `PATCH /api/emergency/events/{id}/muster/{subjectId}`; build mobile-first `MusterRosterView.vue` with tap-to-account check-off.

### Feature 4: Overtime Request Cancellation & Self-Service Lifecycle Parity (`S`)
- [x] **Data Layer:** Add migration allowing `cancelled` status on `overtime_requests` plus `cancelled_by`, `cancelled_at`, and `cancellation_reason` columns.
- [x] **Controller & Guard:** Implement `OvertimeRequestController::cancel()` with tenant/ownership checks, `assertDateNotLockedForEmployee()` payroll-lock guard, and `recalculateDailyAttendance()` recalculation when cancelling an approved request.
- [x] **API & UI:** Register `POST|PUT /api/overtime-requests/{id}/cancel` in `routes/api.php` and add "Cancel" action in Self-Service Portal & Manager Overtime Queue.

### Feature 5: Hardened Outbound Webhook Engine (`M`)
- [x] **Data Layer:** Add `signing_secret` (encrypted cast) and `consecutive_failures` to `notification_channels`; create `notification_channel_deliveries` table (`id`, `notification_channel_id`, `idempotency_key`, `event_category`, `payload`, `status_code`, `response_excerpt`, `duration_ms`, `status`, `created_at`).
- [x] **Security & Reliability:** Sign outbound webhook payloads with `X-CameraHub-Signature-256` and `X-CameraHub-Delivery-Id`; enforce SSRF URL validation on save and dispatch; implement circuit-breaker auto-pause after 10 consecutive failures.
- [x] **API & UI:** Add `GET /api/notification-channels/{id}/deliveries` and `POST /api/notification-channels/{id}/deliveries/{deliveryId}/replay`; add delivery history drawer & secret rotation UI in `SettingsHub`.

### Feature 6: Biometric Data Retention, Scheduled Pruning & Consent Compliance Engine (`M`)
- [x] **Data Layer:** Seed retention policy settings (`retention.stranger_snaps_days`, `retention.access_logs_days`, `retention.device_commands_days`, `retention.sync_tasks_days`); add `biometric_consent_at` and `biometric_consent_version` to `personnel` and `visitors`.
- [x] **Pruning & Erasure:** Implement `MassPrunable` on `StrangerSnap`, `DeviceCommand`, `SyncTask`, and `AccessLog` (with batch media cleanup), schedule `model:prune` daily in `routes/console.php`, and build `App\Services\DataErasureService` (PII anonymization + photo purge + edge camera `DELETE`).
- [x] **API & UI:** Add `POST /api/personnel/{id}/erase-biometrics` and `POST /api/visitors/{id}/erase-biometrics`; add "Data Retention & Privacy" panel in `SettingsHub`.

### Feature 7: Time-Windowed Access Schedules (`schedule_rule_id`) (`M`)
- [x] **Data Layer:** Create `access_schedule_rules` table (`id`, `organization_id`, `name`, `days_of_week`, `start_time`, `end_time`, `timezone`, `is_active`, `timestamps`) and add FK constraint on `access_group_personnel.schedule_rule_id`.
- [x] **Evaluator & Alerts:** Create `App\Services\AccessScheduleEvaluator` to push computed `validBegin`/`validEnd` windows in `SyncDevicePersonnelJob` and emit `DeviceAlert` (`UNAUTHORIZED_HOURS`) on out-of-window verifications.
- [x] **API & UI:** Register `apiResource('access-schedule-rules', AccessScheduleRuleController::class)` and add schedule rule selector to Access Group assignment UI.

---

## Part 3: Architectural Refactoring & DX Upgrades
*Source: `system-evo.md`*

### 1. Close Multi-Tenant Isolation Gaps & Introduce Laravel Policies
- [x] Pass `?int $organizationId` into `ExternalNotificationService::dispatchForNotification()` and filter channels to `organization_id = $orgId OR organization_id IS NULL`.
- [x] Add `ResolvesTenantOrganization` checks to `NotificationChannelController` (`update`, `destroy`, `test`), `DeviceController`, `PersonnelController`, `VisitorController`, and `AccessLogController`.
- [x] Add an indexed, backfilled `organization_id` to `access_logs` and `stranger_snaps` (set at ingest from `devices.organization_id` in `ProcessTelemetryPacketJob`) so tenant filters don't need a join on high-volume tables.
- [x] Introduce `app/Policies/` (`PayrollRunPolicy`, `PayslipPolicy`, `OvertimeRequestPolicy`, `DevicePolicy`, `NotificationChannelPolicy`) and replace inline authorization logic in controllers.

### 2. Modularize `routes/api.php`, Standardize `ApiResponse` & Add `/api/v1` Versioning
- [x] Split `routes/api.php` into domain route files (`routes/api/v1/devices.php`, `payroll.php`, `attendance.php`, `bots.php`, `visitors.php`, `admin.php`, `telemetry.php`) mounted under `/api/v1` with backwards-compatible `/api` aliases.
- [x] Extract remaining inline `$request->validate()` calls into dedicated Form Requests (`StorePayrollRunRequest`, `StoreOvertimeRequest`, `StoreNotificationChannelRequest`, `OverrideAttendanceRequest`).
- [x] Standardize controller responses on `ApiResponse::success()` / `ApiResponse::error()`.

### 3. Decompose Monolithic Controllers & Remove Production Test/Host Conditionals
- [x] Split `DeviceController` into `DeviceController` (CRUD), `DeviceCommandController` (downlink operations, params, firmware), and `DeviceImportController` (personnel import & audit).
- [x] Replace `runningUnitTests()` / hardcoded hostname checks with explicit config keys (`config('camera.gateway_driver')`, `config('app.disable_vite_hot')`, `config('scramble.public_docs')`), and restrict `viewApiDocs` to authenticated admins in production.

### 4. Scale Nightly Batch Jobs, Add Frontend Test/Lint DX & Consolidate Demo Seeding
- [x] Keep the existing pre-load logic in `DailyAttendanceFinalizerJob`, but dispatch each 250-employee chunk as its own `FinalizeAttendanceChunkJob` inside `Bus::batch()` (per organization), with `allowFailures()` and a `finally()` summary notification.
- [x] Add `vitest`, `@vue/test-utils`, and `eslint` to `package.json` with CI-ready `npm test` and `npm run lint` scripts, and migrate `tests/empirical_composables_challenge.mjs` into Vitest specs.
- [x] Consolidate the three demo seeders (`CompleteSystemDemoSeeder`, `DummyDataSeeder`, `EmployeeWithPictureDemoSeeder`) into one documented `DevelopmentDemoSeeder` entry point, and make it refuse to run when `app()->isProduction()`.

### 5. Audit Trail Signal-to-Noise: Stop Auditing Device Heartbeats
- [x] Add `protected array $auditExclude = ['last_heartbeat_at', 'last_seen_ip'];` to `Device`.
- [x] In `Auditable`, skip `AuditService::record()` when `array_diff(array_keys($model->getChanges()), $model->getAuditExclude())` is empty.
- [x] Make `CameraHttpService` use `Device::whereKey($device->id)->update([...])` (or `updateQuietly`) for heartbeats, matching `MqttListenCommand`.
- [x] Add a scheduled prune of old audit rows to the Feature 6 retention settings (`retention.audit_logs_days`).

### 6. Request Filter Hygiene (`has()` vs `filled()`)
- [x] Replace `$request->has(...) && $request->input(...) !== ''` checks in `AccessLogController` and `PersonnelController` with `$request->filled('verify_status')` / `$request->filled('person_type')`.
- [x] Grep for the same `has(...) && ... !== ''` pattern across all controllers and add a feature test that sends empty filter params and asserts the unfiltered count.
- [x] Move list filters into Form Requests with `nullable|integer` rules (ties into Refactor #2).

### 7. Frontend Shell & Design-System Consolidation
- [x] Change the shell in `resources/js/App.vue` to `h-screen overflow-hidden` with `lg:h-screen` on `<aside>` so the sign-out footer stays visible.
- [x] Scope the 6-card camera KPI strip to telemetry routes (`live`, `strangers`, `alerts`, `devices`, `sync`) via route metadata.
- [x] Extract a shared `<ModuleTabs>` component and adopt it in every hub (`SettingsHub.vue`, `ScheduleHub.vue`, payroll/leave hubs).
- [x] Replace emoji icons in buttons/nav with `lucide-vue-next` components *(also tracked in UI/UX Phase 2 `1.1.1`)*.
- [x] Add a `variant: 'neutral' | 'destructive'` option for `denyButton` in `resources/js/utils/notify.js` and use `actions: 'gap-2'` for button spacing.
- [x] Extend `tests/Feature/ThemeSystemContractTest.php` with a light-mode contrast rule (no `text-slate-400` on white for body text).

---

## Part 4: UI/UX Improvement Roadmap
*Source: `docs/plans/tasks-ui-ux.md`*

### Phase 1: Critical (High Impact / Low Effort)
- [x] **[2.2.1 / 3.1.1] Inline Field Validation & Required Badges:** Add inline field-level validation error messages and clearer required-field badges across forms (`EmployeeFormModal.vue`, `VisitorCheckInWizard.vue`, etc.).
- [x] **[3.1.1 / 3.1.2] Content-Aware Loading Skeletons:** Create reusable content-aware skeleton components matching actual table/card dimensions (with `motion-reduce:animate-none` and dark/light pairings).
- [x] **[5.1.1] Comprehensive ARIA Labels & Non-Color Status Indicators:** Add missing `aria-label` attributes on icon-only buttons and pair color-only status dots/badges with `sr-only` or visible text labels.
- [x] **[4.1.1] Design Tokens & Badge Contrast:** Establish consistent spacing/typography/semantic color tokens in `resources/css/app.css` and improve low-contrast badge pairings.
- [x] **[6.1.3] Touch-Friendly Targets:** Ensure interactive controls meet the minimum `44x44px` (`min-h-[44px] min-w-[44px]`) touch target size on mobile.

### Phase 2: High Priority
- [x] **[1.1.1] Replace Emoji with Lucide Icons:** Replace sidebar/button emoji characters with `lucide-vue-next` icons *(aligned with Part 3 Refactor #7)*.
- [x] **[2.1.1 / 2.1.2 / 2.1.3] Data Table Enhancements:** Add sortable column headers with direction indicators, row selection checkboxes for bulk operations, and visual pagination progress indicators.
- [x] **[3.2.1 / 3.2.2] Contextual Empty States & Retry Error States:** Replace generic "No data found" text with contextual empty states + primary CTA buttons, and add inline error banners with Retry actions *(aligned with Part 1 Priority 0)*.
- [x] **[5.2.1 / 5.2.2] Keyboard Shortcuts Help Modal:** Add a `?` shortcut trigger and accessible keyboard shortcuts modal documenting global/modal shortcuts (`Esc`, `Ctrl+L`, `Ctrl+S`, etc.).
- [x] **[6.1.1 / 6.1.2] Mobile Tables & Bottom-Sheet Modals:** Wrap tables in `overflow-x-auto` with sticky headers and make modals mobile-friendly (bottom-sheet / constrained `max-h-[80vh] overflow-y-auto`).

### Phase 3: Medium Priority
- [x] **[1.2.1 / 1.2.2] Breadcrumb Navigation & Back Affordance:** Add dynamic `<nav aria-label="Breadcrumb">` trail and "← Back to Dashboard" affordance on non-home tabs.
- [x] **[2.2.3] Drag-and-Drop Photo Upload:** Add drag-and-drop file upload zone with size/type hints for personnel/employee/visitor photos.
- [x] **[4.2.1 / 4.2.2] Icon Sizing & Library Consistency:** Standardize icon usage on `lucide-vue-next` with consistent size variants across headers and row actions.
- [x] **[5.1.2 / 1.1.3] Focus-Visible Indicators:** Ensure consistent `focus-visible` ring styling across desktop and mobile navigation/custom controls.

### Phase 4: Nice-to-Have
- [x] **[1.1.2] Keyboard Shortcut Hints in Sidebar:** Display subtle shortcut badges (e.g., `Ctrl+L`) on sidebar navigation items.
- [x] **[3.1.2] Staggered List/Skeleton Animations:** Add subtle staggered entrance transitions for list items (respecting `prefers-reduced-motion`).

### Technical Debt (from `tasks-ui-ux.md`)
- [x] Create reusable base UI primitives (`Card`, `Button`, `Input`, `Modal`) with consistent prop interfaces and full Light/Dark theme support.
- [ ] Add visual regression and mobile viewport test coverage *(covered by `tasks-e2e-dev.md` Playwright backlog)*.
- [ ] Evaluate build optimizations (`vite-plugin-svg-icons` if custom SVGs are added, CSS bundle audit).

### UI/UX Verification Checklist
- [ ] All changes tested on Chrome, Firefox, Safari, and Edge.
- [ ] Mobile responsiveness verified on iPhone (Safari) and Android (Chrome).
- [ ] Accessibility checked with axe DevTools *(automated `Milestone5LayoutAndA11yChallengeTest` and `ThemeSystemContractTest` pass; manual axe DevTools browser check remains)*.
- [x] No regression in existing functionality (`php artisan test`, `npm test`, `npm run lint`, and `npm run build` pass).
- [ ] Performance impact `< 100ms` on page load *(requires browser Lighthouse/profiling against live server)*.
