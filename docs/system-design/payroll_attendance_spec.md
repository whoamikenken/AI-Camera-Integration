# System Design & Engineering Specification: Payroll & Attendance Module

> **System Name:** Intelligent AI Camera Hub — Payroll & Attendance Module  
> **Document Status:** Production-Ready Planning & Design Specification (Milestone M1)  
> **Deliverable Boundary (R3):** Planning & Design Specification ONLY — zero modifications to application source code, database migrations, seeders, routes, frontend components, or runtime configuration.  
> **Target Stack:** Laravel 13.30 (PHP 8.3+), PostgreSQL 16, Redis 7 + Laravel Horizon 5.48, Laravel Reverb 1.11, Vue 3.5 (Composition API, Pinia 4, Vite 8, Tailwind CSS v4)

---

## 1. Executive Summary & Codebase Grounding

### 1.1 Purpose & Architectural Scope
The **Payroll & Attendance Module** extends the **Intelligent AI Camera Hub** from a biometric telemetry and daily attendance tracker into a full-cycle, audit-safe timekeeping and payroll computation platform. It connects edge camera facial recognition events (`access_logs`), shift/holiday/leave schedules, and configurable pay cycles (`monthly` and `bi-monthly` with user-defined cut-off dates) into deterministic, immutable payroll runs and employee payslips.

The design strictly preserves the existing **Pure WAN MQTT + Webhook** ingestion architecture (`docs/system-design/system_design.md`), multi-organization tenancy (`organizations`), RBAC permission model (`roles` / `permissions`), and Dark/Light/System theme system (`AGENTS.md` §1).

### 1.2 Verified Technology Baseline
Grounded directly in `composer.json`, `package.json`, `config/`, and `routes/`:

| Layer | Verified Package / Version | Role in Payroll & Attendance |
| :--- | :--- | :--- |
| **Backend Framework** | PHP `^8.3`, `laravel/framework: ^13.30` | REST APIs, Eloquent ORM, FormRequest validation, job dispatch |
| **Authentication** | `laravel/sanctum: ^4.3` | Bearer token auth (`auth:sanctum`, `active`, `throttle:api`) |
| **Queue & Workers** | Redis 7 + `laravel/horizon: ^5.48` | Existing queues: `default`, `camera-telemetry`, `camera-sync`, `broadcasts`; New queue: `payroll-compute` |
| **Real-Time Transport** | `laravel/reverb: ^1.11` + `laravel-echo: ^2.4.0` | Private channel broadcasts (`private-attendance`, new `private-payroll`) |
| **Database** | PostgreSQL 16 (`TIMESTAMPTZ`, `NUMERIC`, `JSONB`) | ACID transactions, partial unique indexes, atomic compare-and-set state locks |
| **Frontend** | `vue: ^3.5.43`, `pinia: ^4.0.3`, `tailwindcss: ^4.3.3`, `sweetalert2: ^11.26.25` | `PayrollHub.vue`, `SelfServicePortal.vue`, `payrollStore.js`, Dark/Light/System theming |
| **API Docs** | `dedoc/scramble: ^0.13.47` | OpenAPI contract generation from FormRequests & Controllers |
| **Planned Additions** | `phpoffice/phpspreadsheet` (`^3.x`), `barryvdh/laravel-dompdf` (`^3.x`) | Native `.xlsx` payroll ledger export and server-side PDF payslip rendering |

> **Default Operational Timezone:** `config/app.php` sets `'timezone' => env('APP_TIMEZONE', 'Asia/Manila')`, `organizations.timezone` defaults to `'Asia/Manila'`, and `SettingsSeeder` sets `system.timezone = 'Asia/Manila'`.

### 1.3 Existing Codebase Inventory & Gap Analysis

| Domain | Existing Tables & Key Columns | Existing Code Artifacts | Concrete Gaps & Defects to Remediate |
| :--- | :--- | :--- | :--- |
| **Organizations & Settings** | `organizations` (`id`, `name`, `code`, `timezone`, `settings` JSON, `is_active`); `settings` (`id`, `organization_id`, `group`, `key`, `value`, `type`, `is_public`) | `Organization`, `Setting`, `SettingService::get/set/getAllGrouped`, `SettingController`, `SettingsSeeder`, `SystemSettings.vue` | No `payroll.*` keys or policy tables exist. **Critical Constraint:** `SettingService::getAllGrouped()` iterates only `organization_id IS NULL` rows, so all new `settings` keys (`payroll.*`, `attendance.min_similarity_threshold`, `attendance.min_turnaround_seconds`) **must** be seeded with `organization_id = NULL` in `SettingsSeeder`. |
| **Devices & Camera Telemetry** | `devices` (`device_id`, `organization_id`, `location_id`, `device_role` [`entry`, `exit`, `bidirectional`, `visitor_kiosk`], `department_ids`, `is_active`); `access_logs` (`device_id`, `visitor_id`, `visit_id`, `person_id`, `customize_id`, `person_uuid`, `person_name`, `verify_status`, `verify_type`, `person_type`, `similarity`, `captured_at`) | `Device`, `AccessLog`, `Personnel`, `MqttListenCommand`, `HttpWebhookController`, `ProcessTelemetryPacketJob`, `ProcessAttendancePunchJob`, `VisitorSyncService` (`VISITOR_CUSTOM_ID_OFFSET = 900000`) | 1. `ProcessAttendancePunchJob` checks only `verify_status === 1` and `customize_id`; it does not enforce `person_type === 0`, `min_similarity_threshold`, `device.is_active`, `device_role !== 'visitor_kiosk'`, visitor exclusion (`visitor_id`, `visit_id`, `customize_id >= 900000`), or org boundary.<br>2. `HttpWebhookController::handleVerify()` dispatches `ProcessAttendancePunchJob` without resolving `visitor_id`/`visit_id` (unlike `ProcessTelemetryPacketJob`) and casts absent `Similarity1`/`Similarity` to `0.0` instead of `NULL` (breaking `verify_type = 2` ID card swipes under `similarity IS NULL OR >= 75.00`).<br>3. `person_uuid`-only scans are dropped when `customize_id` is null. |
| **Employees** | `employees` (`id`, `personnel_id` unique FK, `user_id`, `organization_id`, `department_id`, `designation_id`, `location_id`, `reporting_manager_id`, `shift_id`, `employee_code`, `first_name`, `last_name`, `employment_type`, `employment_status` [`active`, `probation`, `suspended`, `terminated`, `resigned`], `date_of_joining`, `date_of_leaving`) | `Employee` (`currentShift()`, `isHoliday()`, `isRestDay()`), `EmployeeController`, `EmployeeFormModal.vue`, `DailyAttendanceFinalizerJob`, `PayrollExportController` | 1. No compensation fields (`pay_basis`, `base_rate`, `payroll_group_id`, `tax_status`, bank details).<br>2. `DailyAttendanceFinalizerJob` and `PayrollExportController` filter `employment_status = 'active'` only, erroneously excluding `'probation'` employees and employees separated mid-period (`date_of_leaving` inside period).<br>3. `EmployeeController::attendanceSummary()` only parses `?from=&to=` or `?month=`. |
| **Shifts & Holidays** | `shifts` (`organization_id`, `name`, `code`, `shift_start`, `shift_end`, `grace_period_minutes`, `early_out_threshold_minutes`, `half_day_threshold_hours`, `min_hours_full_day`, `is_overnight`, `break_duration_minutes`, `is_flexible`, `is_active`); `employee_shift_assignments` (`effective_from`, `effective_to`, `assigned_days` JSON); `holidays` (`organization_id`, `name`, `date`, `type`, `is_recurring`, `applies_to` JSON) | `Shift`, `EmployeeShiftAssignment`, `Holiday`, `ShiftController`, `HolidayController`, `ScheduleHub.vue`, `scheduleStore.js` | 1. `holidays.type` (`public`, `company`, `optional`) lacks payroll rate classification (`regular_holiday`, `special_non_working`, `special_working`, `company_holiday`) and `is_paid_if_unworked`.<br>2. `shifts` lacks `pairing_mode`, `paid_break`, `break_deduction_after_hours`, `pre_shift_window_minutes`, `post_shift_cutoff_minutes`, `overtime_threshold_minutes`, `overtime_eligible`, `night_diff_eligible`, `late_calculation_mode`. |
| **Attendance Processing** | `attendance_punches` (`employee_id`, `access_log_id`, `device_id`, `punch_time`, `direction`, `source`, `reason`); `attendance_records` (`employee_id`, `date` unique, `shift_id`, `first_clock_in`, `last_clock_out`, `total_work_hours`, `overtime_hours`, `status`, `is_late`, `late_minutes`, `is_early_out`, `early_out_minutes`, `source`, `remarks`) | `AttendancePunch`, `AttendanceRecord`, `AttendanceProcessingService`, `AttendanceController`, `AttendanceHub.vue`, `attendanceStore.js` | 1. Hardcoded `60s` debounce instead of `settings['attendance.punch_debounce_minutes']` (default `3m`).<br>2. Overnight shift bug in `calculateLateMinutes()` / `calculateEarlyOutMinutes()` anchoring shift time to `$in`/`$out` date instead of `$workDate`.<br>3. Missing-OUT single punch sets `total_work_hours = 0` silently with no `'incomplete'` status or anomaly flag.<br>4. `recalculateDailyAttendance()` ignores `LeaveRequest` and emits `'absent'` instead of `'rest_day'` when no punches exist on rest days.<br>5. Holiday double-counting bug: `overtime_hours = $totalHours` on holidays.<br>6. No `undertime_minutes`, `night_diff_minutes`, `work_day_type`, `approved_overtime_minutes`, or `locked_by_payroll_run_id`.<br>7. No partial unique index on `attendance_punches.access_log_id`. |
| **Leaves & Regularization** | `leave_types`, `leave_balances`, `leave_requests` (`start_date`, `end_date`, `total_days`, `status`); `regularization_requests` (`employee_id`, `date`, `requested_in`, `requested_out`, `status`) | `LeaveType`, `LeaveBalance`, `LeaveRequest`, `RegularizationRequest`, `LeaveService`, `RegularizationService`, `LeaveController`, `RegularizationController`, `SelfServicePortal.vue` | 1. `leave_requests` has no half-day portion (`full_day`, `first_half`, `second_half`).<br>2. `RegularizationController::approve()`, `LeaveController`, and `AttendanceController::override()` do not block edits on dates locked by a finalized payroll run. |
| **Payroll & Reports** | None (no payroll tables exist) | `PayrollExportController::export()`, `ReportController::monthlyAttendance()`, `PayrollHub.vue`, `PayrollExportModal.vue`, `reportStore.js` | Only fixed calendar-month attendance counts are exported (`csv`/`json`). No cycle selection, cut-off engine, pay computation, statutory/tax tables, payroll runs, or payslips. |
| **RBAC** | 7 system roles (`super-admin`, `admin`, `hr-manager`, `security`, `receptionist`, `manager`, `employee`); `permissions` includes `reports.payroll`, `attendance.*`, `settings.*`, `selfservice.view` | `User::hasRole`, `User::hasPermission`, `CheckPermission` middleware, `RolesAndPermissionsSeeder` | Needs granular permissions: `payroll.view`, `payroll.manage`, `payroll.approve`, `payroll.finalize`, `payslips.view_own` (retaining `reports.payroll` compatibility). |

---

## 2. R1 — Payroll Cycle Type & Cut-Off Date Selection Specification

### 2.1 Configuration Scope & Policy Model
Payroll cycle configuration is governed by a first-class **`payroll_policies`** table scoped by `organization_id` (every active organization has one `is_default = TRUE` policy), optionally refined by **`payroll_groups`** when an organization separates employee classes onto distinct schedules (e.g., `Salaried Monthly` vs `Operations Bi-Monthly`).

For backwards compatibility with `SettingController` and `SettingService::getAllGrouped()`, the organization's default policy cycle attributes are also synchronized with three global-seeded (`organization_id = NULL` in `SettingsSeeder`, overridable per tenant) keys:
- `payroll.cycle_type`: `'monthly'` | `'bi-monthly'` (default `'bi-monthly'`)
- `payroll.cutoff_1_end_day`: integer `1..27` (default `15`)
- `payroll.cutoff_2_end_day`: integer `2..31` (default `31`)

### 2.2 User Selection Mechanism & Validation Rules

#### Cycle Type Selection (`cycle_type`)
Users with `payroll.manage` or `settings.manage` select `cycle_type` in **Payroll Hub -> Cut-Off & Policy Configuration** (`PUT /api/payroll/policies/{id}` or `POST /api/payroll/policies`):
1. **`monthly`**:
   - Cut-off day inputs (`cutoff_1_end_day`, `cutoff_2_end_day`) are **disabled in the UI** and stored as `NULL` in `payroll_policies`.
   - Every period $P(Y, M, 0)$ is strictly the full Gregorian calendar month:
     $$\text{period\_start} = \text{Date}(Y, M, 1), \quad \text{period\_end} = \text{Date}(Y, M, L(Y, M))$$
     where $L(Y, M) \in \{28, 29, 30, 31\}$ is the exact last day of month $M$ in year $Y$ (leap year iff $(Y \bmod 4 = 0 \land Y \bmod 100 \ne 0) \lor (Y \bmod 400 = 0)$).
2. **`bi-monthly`**:
   - The user selects two monthly cut-off end-day anchors:
     - **`cutoff_1_end_day` ($D_1$)**: Required integer in $[1, 27]$ (default `15`).
     - **`cutoff_2_end_day` ($D_2$)**: Required integer in $[D_1 + 1, 31]$ (default `31`). The UI dropdown labels `31` explicitly as **`"31 — End of Month (auto-clamps to 28/29/30/31)"`** while still permitting explicit selections `28`, `29`, `30`, or any day $> D_1$.
   - Optional payout metadata: `pay_day_1` (integer `1..31` or `NULL` = `period_end + 5 days`) and `pay_day_2` (integer `1..31` or `NULL` = `period_end + 5 days`).

#### Strict HTTP `422 Unprocessable Entity` Validation Invariants
1. **$D_1 \in [1, 27]$:** If `cutoff_1_end_day > 27` or `< 1`, reject with HTTP `422` on `cutoff_1_end_day`:
   - `"First cut-off end day must be between 1 and 27 so the second cut-off remains non-empty in 28-day February."`
2. **$D_2 > D_1$ and $D_2 \le 31$:** If `cutoff_2_end_day <= cutoff_1_end_day` or `cutoff_2_end_day > 31`, reject with HTTP `422` on `cutoff_2_end_day`:
   - `"Second cut-off end day must be strictly greater than the first cut-off end day. For cross-month cycles such as 26th–10th and 11th–25th, enter Cut-Off 1 End = 10 and Cut-Off 2 End = 25."`
3. **Inline UI Guidance:** The Cut-Off Configuration form displays both helper hints inline and invokes `GET /api/payroll/cycles/preview` to render a live 12-month preview table (highlighting non-leap/leap February clamping) **before** the user saves.

#### Mathematical Non-Emptiness Invariant Proof
For every Gregorian year $Y$ and month $M \in \{1,\dots,12\}$, $L(Y, M) \ge 28$. Because validation enforces $1 \le D_1 \le 27$ and $D_1 + 1 \le D_2 \le 31$:
- $\text{clamp}(D_1, Y, M) = \min(D_1, L(Y, M)) = D_1 \le 27$.
- $\text{clamp}(D_2, Y, M) = \min(D_2, L(Y, M)) \ge \min(D_1 + 1, 28) = D_1 + 1 > \text{clamp}(D_1, Y, M)$.
Therefore, both **Period 1** and **Period 2** are guaranteed to contain $\ge 1$ calendar day in every month, including 28-day non-leap February.

### 2.3 Formal Date-Partitioning & End-of-Month Clamping Algorithm (`bi-monthly`)

Given target payroll year-month $(Y, M)$ and configured $(D_1, D_2)$:

1. Compute the immediately preceding calendar month $(Y_{\text{prev}}, M_{\text{prev}})$:
   $$(Y_{\text{prev}}, M_{\text{prev}}) = \begin{cases} (Y - 1, 12) & \text{if } M = 1 \\ (Y, M - 1) & \text{if } M > 1 \end{cases}$$
2. Define the end-of-month clamping function:
   $$\text{clamp}(d, y, m) = \min\big(d, L(y, m)\big)$$
3. Compute the previous month's Period 2 end date:
   $$\text{PrevEnd}_2 = \text{Date}\big(Y_{\text{prev}}, M_{\text{prev}}, \text{clamp}(D_2, Y_{\text{prev}}, M_{\text{prev}})\big)$$
4. Compute **Period 1 (`cutoff_sequence = 1`)** of $(Y, M)$:
   $$\text{period\_start}(Y, M, 1) = \text{PrevEnd}_2 + 1\text{ day}$$
   $$\text{period\_end}(Y, M, 1) = \text{Date}\big(Y, M, \text{clamp}(D_1, Y, M)\big)$$
5. Compute **Period 2 (`cutoff_sequence = 2`)** of $(Y, M)$:
   $$\text{period\_start}(Y, M, 2) = \text{Date}\big(Y, M, \text{clamp}(D_1, Y, M) + 1\big)$$
   $$\text{period\_end}(Y, M, 2) = \text{Date}\big(Y, M, \text{clamp}(D_2, Y, M)\big)$$

#### Zero-Gap & Zero-Overlap Proof
- **Within month $(Y, M)$:** $\text{period\_start}(Y, M, 2) = \text{Date}(Y, M, \text{clamp}(D_1, Y, M) + 1) = \text{period\_end}(Y, M, 1) + 1\text{ day}$. Thus P1 and P2 are strictly contiguous with zero gap and zero overlap.
- **Across month & year boundaries $(Y_{\text{prev}}, M_{\text{prev}}) \to (Y, M)$:** By definition, $\text{period\_start}(Y, M, 1) = \text{PrevEnd}_2 + 1\text{ day} = \text{period\_end}(Y_{\text{prev}}, M_{\text{prev}}, 2) + 1\text{ day}$. Even when $D_2 = 30$ in January (31 days), Jan `31` becomes $\text{PrevEnd}_2 + 1\text{ day}$ and automatically anchors Feb P1 (`Jan 31 – Feb 15`), while Feb P2 clamps `30` to `28` (`Feb 16 – Feb 28`) and Mar P1 starts on `Mar 1` (`Feb 28 + 1 day`).
- **Bijection:** Because consecutive intervals $[\text{start}_k, \text{end}_k]$ satisfy $\text{start}_{k+1} = \text{end}_k + 1\text{ day}$ and $\text{start}_k \le \text{end}_k$, every calendar date $t$ belongs to **exactly one** `(period_year, period_month, cutoff_sequence)` tuple.

### 2.4 Cycle-Transition Continuity Rules (Rule A & Rule B)
Policy edits **never** retroactively mutate `APPROVED`, `FINALIZED`, or `PAID` payroll runs; they apply forward from `effective_from`.

- **Rule A — Boundary-Aligned Switch (Recommended Default):**
  - The UI defaults `effective_from = last_finalized_period_end + 1 day` aligned to the next clean monthly/bi-monthly boundary. For example, if `bi-monthly (15, 31)` is finalized through `2026-01-31`, switching to `monthly` takes effect on `2026-02-01` with zero bridge needed.
- **Rule B — Mid-Cycle Switch with Explicit `transition` Bridge or Slot Skipping:**
  - **Invariant:** A `monthly` run MUST ALWAYS be strictly `YYYY-MM-01 .. YYYY-MM-L(Y, M)`, and no run may ever be emitted with `period_start > period_end`.
  - **Case 1 — Gap Created (e.g., `bi-monthly (10, 25)` finalized through `2026-01-25`, switching to `monthly` on `2026-02-01`):**
    - The uncovered remainder `2026-01-26 .. 2026-01-31` (6 days) is generated as an explicit **`cycle_type = 'transition'`** (`cutoff_sequence = 9`) bridge run so that February's `monthly` run remains strictly `2026-02-01 .. 2026-02-28`.
  - **Case 2 — Already-Covered Slot (e.g., `bi-monthly (15, 31)` finalized for `2026-02-01 .. 2026-02-15`, switching immediately to `bi-monthly (10, 25)`):**
    - Let `anchor_start = last_finalized_period_end + 1 day = 2026-02-16`.
    - Standard slot `2026-02 P1` (`2026-01-26 .. 2026-02-10`) has `slot_end (Feb 10) <= last_finalized_period_end (Feb 15)` -> **skipped** automatically.
    - Next slot `2026-02 P2` (`2026-02-11 .. 2026-02-25`) has `anchor_start (Feb 16) <= slot_end (Feb 25)` -> emitted as truncated **`2026-02-16 .. 2026-02-25`** (10 days), after which `2026-03 P1` resumes cleanly on `2026-02-26 .. 2026-03-10`.
    - More generally, any slot with `anchor_start > slot_end` is skipped until the first slot satisfying `anchor_start <= slot_end`.
  - **Overlap Rejection:** Any manual `POST /api/payroll/runs` whose `[period_start, period_end]` overlaps an existing non-voided/non-failed run for the same `(organization_id, payroll_group_id)` is rejected with HTTP `422 Unprocessable Entity`.

### 2.5 Worked Period-Calculation Tables (All 6 Required Scenarios)

#### Scenario 1: `monthly` Cycle (Fixed Calendar Month across 28-, 29-, 30-, 31-Day Months & Year Boundary)

| Target `(Y, M)` | Month Length $L(Y,M)$ | `cutoff_sequence` | `period_start` | `period_end` | Day Count | Notes |
| :--- | :---: | :---: | :--- | :--- | :---: | :--- |
| `2025-02` (Non-leap) | 28 | `0` | `2025-02-01` | `2025-02-28` | 28 | Standard non-leap February |
| `2024-02` (Leap) | 29 | `0` | `2024-02-01` | `2024-02-29` | 29 | Leap year ($2024 \bmod 4 = 0$) |
| `2028-02` (Leap) | 29 | `0` | `2028-02-01` | `2028-02-29` | 29 | Leap year ($2028 \bmod 4 = 0$) |
| `2026-01` | 31 | `0` | `2026-01-01` | `2026-01-31` | 31 | 31-day month |
| `2026-04` | 30 | `0` | `2026-04-01` | `2026-04-30` | 30 | 30-day month |
| `2026-12` | 31 | `0` | `2026-12-01` | `2026-12-31` | 31 | Year-end month |
| `2027-01` | 31 | `0` | `2027-01-01` | `2027-01-31` | 31 | Seamless Dec -> Jan boundary (`2026-12-31 + 1d`) |

#### Scenario 2: `bi-monthly` with `(D1 = 15, D2 = 31)` (15th & End-of-Month)

**Part A — Dec 2025 through Apr 2026 (Non-Leap 2026 + Year Boundary):**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2025-12` | `1` | `2025-11-30` | `2025-12-01` | `2025-12-15` | 15 | $\text{PrevEnd}_2$: Nov has 30d, clamped `31 -> 30` |
| `2025-12` | `2` | — | `2025-12-16` | `2025-12-31` | 16 | Exact `31` (`L(2025, 12) = 31`) |
| `2026-01` | `1` | `2025-12-31` | `2026-01-01` | `2026-01-15` | 15 | Seamless Dec 2025 -> Jan 2026 boundary |
| `2026-01` | `2` | — | `2026-01-16` | `2026-01-31` | 16 | Exact `31` |
| `2026-02` | `1` | `2026-01-31` | `2026-02-01` | `2026-02-15` | 15 | Unclamped (`15 <= 28`) |
| `2026-02` | `2` | — | `2026-02-16` | `2026-02-28` | 13 | **Clamped `31 -> 28`** (non-leap Feb) |
| `2026-03` | `1` | `2026-02-28` | `2026-03-01` | `2026-03-15` | 15 | Anchored from clamped `2026-02-28 + 1d` |
| `2026-03` | `2` | — | `2026-03-16` | `2026-03-31` | 16 | Exact `31` |
| `2026-04` | `1` | `2026-03-31` | `2026-04-01` | `2026-04-15` | 15 | Unclamped |
| `2026-04` | `2` | — | `2026-04-16` | `2026-04-30` | 15 | **Clamped `31 -> 30`** (30-day Apr) |

**Part B — Leap Year Jan–Mar 2024:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2024-01` | `1` | `2023-12-31` | `2024-01-01` | `2024-01-15` | 15 | Unclamped |
| `2024-01` | `2` | — | `2024-01-16` | `2024-01-31` | 16 | Exact `31` |
| `2024-02` | `1` | `2024-01-31` | `2024-02-01` | `2024-02-15` | 15 | Unclamped |
| `2024-02` | `2` | — | `2024-02-16` | `2024-02-29` | 14 | **Clamped `31 -> 29`** (leap Feb) |
| `2024-03` | `1` | `2024-02-29` | `2024-03-01` | `2024-03-15` | 15 | Anchored from clamped `2024-02-29 + 1d` |
| `2024-03` | `2` | — | `2024-03-16` | `2024-03-31` | 16 | Exact `31` |

#### Scenario 3: `bi-monthly` with `(D1 = 10, D2 = 25)` (Cross-Month Wrap)

**Part A — Dec 2025 through Mar 2026 (Non-Leap):**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping / Boundary Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2025-12` | `1` | `2025-11-25` | `2025-11-26` | `2025-12-10` | 15 | Wraps Nov -> Dec (`30 - 26 + 1 + 10 = 15d`) |
| `2025-12` | `2` | — | `2025-12-11` | `2025-12-25` | 15 | Intra-month |
| `2026-01` | `1` | `2025-12-25` | `2025-12-26` | `2026-01-10` | 16 | Year-boundary wrap (`6d Dec + 10d Jan`) |
| `2026-01` | `2` | — | `2026-01-11` | `2026-01-25` | 15 | Intra-month |
| `2026-02` | `1` | `2026-01-25` | `2026-01-26` | `2026-02-10` | 16 | Wraps Jan -> Feb (`6d Jan + 10d Feb`) |
| `2026-02` | `2` | — | `2026-02-11` | `2026-02-25` | 15 | Intra-month (`25 <= 28`) |
| `2026-03` | `1` | `2026-02-25` | `2026-02-26` | `2026-03-10` | 13 | Non-leap Feb wrap (`3d Feb [26..28] + 10d Mar`) |
| `2026-03` | `2` | — | `2026-03-11` | `2026-03-25` | 15 | Intra-month |

**Part B — Leap Year Jan–Mar 2024:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping / Boundary Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2024-01` | `1` | `2023-12-25` | `2023-12-26` | `2024-01-10` | 16 | Year-boundary wrap |
| `2024-01` | `2` | — | `2024-01-11` | `2024-01-25` | 15 | Intra-month |
| `2024-02` | `1` | `2024-01-25` | `2024-01-26` | `2024-02-10` | 16 | Wraps Jan -> Feb |
| `2024-02` | `2` | — | `2024-02-11` | `2024-02-25` | 15 | Intra-month |
| `2024-03` | `1` | `2024-02-25` | `2024-02-26` | `2024-03-10` | 14 | Leap Feb wrap (`4d Feb [26..29] + 10d Mar`) |
| `2024-03` | `2` | — | `2024-03-11` | `2024-03-25` | 15 | Intra-month |

#### Scenario 4: `bi-monthly` with `(D1 = 15, D2 = 30)` (31st Rollover + Feb Clamping)

**Part A — Non-Leap Jan–Mar 2026:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2026-01` | `1` | `2025-12-30` | `2025-12-31` | `2026-01-15` | 16 | Dec `31` rolls into Jan P1 (`1d Dec + 15d Jan`) |
| `2026-01` | `2` | — | `2026-01-16` | `2026-01-30` | 15 | Stops at `30`; `Jan 31` rolls to Feb P1 |
| `2026-02` | `1` | `2026-01-30` | `2026-01-31` | `2026-02-15` | 16 | Seamless `Jan 31` inclusion (`1d Jan + 15d Feb`) |
| `2026-02` | `2` | — | `2026-02-16` | `2026-02-28` | 13 | **Clamped `30 -> 28`** (non-leap Feb) |
| `2026-03` | `1` | `2026-02-28` | `2026-03-01` | `2026-03-15` | 15 | Anchored from clamped `2026-02-28 + 1d` |
| `2026-03` | `2` | — | `2026-03-16` | `2026-03-30` | 15 | Stops at `30`; `Mar 31` rolls to Apr P1 |

**Part B — Leap Year Jan–Mar 2024:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2024-01` | `1` | `2023-12-30` | `2023-12-31` | `2024-01-15` | 16 | Dec `31` rolls into Jan P1 |
| `2024-01` | `2` | — | `2024-01-16` | `2024-01-30` | 15 | Exact `30` |
| `2024-02` | `1` | `2024-01-30` | `2024-01-31` | `2024-02-15` | 16 | `Jan 31` rolls into Feb P1 |
| `2024-02` | `2` | — | `2024-02-16` | `2024-02-29` | 14 | **Clamped `30 -> 29`** (leap Feb) |
| `2024-03` | `1` | `2024-02-29` | `2024-03-01` | `2024-03-15` | 15 | Anchored from clamped `2024-02-29 + 1d` |
| `2024-03` | `2` | — | `2024-03-16` | `2024-03-30` | 15 | Exact `30` |

#### Scenario 5: `bi-monthly` with `(D1 = 14, D2 = 29)` (29-Day Clamping vs Leap Preservation)

**Part A — Non-Leap Jan–Mar 2026:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2026-01` | `1` | `2025-12-29` | `2025-12-30` | `2026-01-14` | 16 | `Dec 30–31` roll into Jan P1 (`2d Dec + 14d Jan`) |
| `2026-01` | `2` | — | `2026-01-15` | `2026-01-29` | 15 | Exact `29` |
| `2026-02` | `1` | `2026-01-29` | `2026-01-30` | `2026-02-14` | 16 | `Jan 30–31` roll into Feb P1 (`2d Jan + 14d Feb`) |
| `2026-02` | `2` | — | `2026-02-15` | `2026-02-28` | 14 | **Clamped `29 -> 28`** (non-leap Feb) |
| `2026-03` | `1` | `2026-02-28` | `2026-03-01` | `2026-03-14` | 14 | Anchored from clamped `2026-02-28 + 1d` |
| `2026-03` | `2` | — | `2026-03-15` | `2026-03-29` | 15 | Exact `29` |

**Part B — Leap Year Jan–Mar 2024:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Clamping Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2024-01` | `1` | `2023-12-29` | `2023-12-30` | `2024-01-14` | 16 | `Dec 30–31` roll into Jan P1 |
| `2024-01` | `2` | — | `2024-01-15` | `2024-01-29` | 15 | Exact `29` |
| `2024-02` | `1` | `2024-01-29` | `2024-01-30` | `2024-02-14` | 16 | `Jan 30–31` roll into Feb P1 |
| `2024-02` | `2` | — | `2024-02-15` | `2024-02-29` | 15 | **Unclamped (`29 <= 29`)** — leap Feb preserves `29` |
| `2024-03` | `1` | `2024-02-29` | `2024-03-01` | `2024-03-14` | 14 | Seamless `Feb 29 + 1d` |
| `2024-03` | `2` | — | `2024-03-15` | `2024-03-29` | 15 | Exact `29` |

#### Scenario 6: `bi-monthly` with `(D1 = 15, D2 = 28)` (Exact 28th Cut-Off + Leap-Day Rollover)

**Part A — Non-Leap Jan–Mar 2026:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Boundary Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2026-01` | `1` | `2025-12-28` | `2025-12-29` | `2026-01-15` | 18 | `Dec 29–31` roll into Jan P1 (`3d Dec + 15d Jan`) |
| `2026-01` | `2` | — | `2026-01-16` | `2026-01-28` | 13 | Exact `28` |
| `2026-02` | `1` | `2026-01-28` | `2026-01-29` | `2026-02-15` | 18 | `Jan 29–31` roll into Feb P1 (`3d Jan + 15d Feb`) |
| `2026-02` | `2` | — | `2026-02-16` | `2026-02-28` | 13 | Exact `28` |
| `2026-03` | `1` | `2026-02-28` | `2026-03-01` | `2026-03-15` | 15 | Standard `Mar 1–15` |
| `2026-03` | `2` | — | `2026-03-16` | `2026-03-28` | 13 | Exact `28` |

**Part B — Leap Year Jan–Mar 2024:**

| Target `(Y, M)` | Seq | $\text{PrevEnd}_2$ | `period_start` | `period_end` | Days | Boundary Annotation |
| :--- | :---: | :--- | :--- | :--- | :---: | :--- |
| `2024-01` | `1` | `2023-12-28` | `2023-12-29` | `2024-01-15` | 18 | `Dec 29–31` roll into Jan P1 |
| `2024-01` | `2` | — | `2024-01-16` | `2024-01-28` | 13 | Exact `28` |
| `2024-02` | `1` | `2024-01-28` | `2024-01-29` | `2024-02-15` | 18 | `Jan 29–31` roll into Feb P1 |
| `2024-02` | `2` | — | `2024-02-16` | `2024-02-28` | 13 | Ends on `28` even in leap year (`D2 = 28 <= 29`) |
| `2024-03` | `1` | `2024-02-28` | `2024-02-29` | `2024-03-15` | 16 | **Leap day `Feb 29` rolls into Mar P1** (`1d Feb + 15d Mar`) |
| `2024-03` | `2` | — | `2024-03-16` | `2024-03-28` | 13 | Exact `28` |

---

## 3. R2 — Camera Telemetry to Attendance Pipeline & Edge-Case Engine

### 3.1 End-to-End Ingestion & Processing Pipeline

```mermaid
flowchart TD
    Cam["Edge AI Camera (X40Y)"] -->|MQTT: mqtt/face/ID/Rec| Mqtt["MqttListenCommand -> ProcessTelemetryPacketJob"]
    Cam -->|HTTP POST /Subscribe/Verify| Hook["HttpWebhookController::handleVerify()"]
    Mqtt --> LogDB[("access_logs (TIMESTAMPTZ)")]
    Hook --> LogDB
    LogDB -->|verify_status = 1| Job["ProcessAttendancePunchJob"]
    Backfill["Historical Backfill / Reprocess Command"] --> Job

    Job --> Gate{"Eligibility Predicate:\n1. verify_status = 1, person_type = 0\n2. Non-visitor (visitor_id/visit_id NULL & customize_id < 900000)\n3. Active non-kiosk device in org\n4. similarity NULL or >= min_similarity_threshold"}
    Gate -->|Fail| Skip["Retain in access_logs only (No punch)"]
    Gate -->|Pass| EmpLink{"Identity Linkage & Tenure Guard:\ncustomize_id -> person_uuid -> employee\nstatus active/probation or <= date_of_leaving"}
    EmpLink -->|Suspended / Post-Separation| SecAlert["Exclude + Dispatch Security Anomaly Alert"]
    EmpLink -->|Eligible| LockCheck{"work_date locked by\nFINALIZED/PAID payroll_run?"}
    LockCheck -->|Yes| AdjNote["Reject punch mutation + Flag HR PayrollAdjustment"]
    LockCheck -->|No| Svc["AttendanceProcessingService::processPunch()"]

    Svc --> TZ["Normalize captured_at -> org timezone"]
    TZ --> Debounce{"Within debounce_seconds\nor < min_turnaround_seconds?"}
    Debounce -->|Yes| DropBounce["Suppress bounce (log retained)"]
    Debounce -->|No| WorkDate["resolveWorkDate() + Overnight Rotation Check"]
    WorkDate --> PunchDB[("attendance_punches\n(uq on access_log_id)")]
    PunchDB --> Recalc["recalculateDailyAttendance()\n(Pairing, Break, Late, UT, OT, ND, Leave/Holiday/Rest)"]
    Recalc --> RecDB[("attendance_records")]
    RecDB --> Reverb["Broadcast AttendancePunchReceived\non private-attendance"]
```

### 3.2 `access_logs` Eligibility Filter Predicate & Defense-in-Depth

Every real-time verification event (`ProcessAttendancePunchJob`) and historical backfill (`BackfillAttendanceCommand`) MUST evaluate the complete eligibility predicate below. Crucially, because `HttpWebhookController::handleVerify()` dispatches `ProcessAttendancePunchJob` without pre-resolving `visitor_id` or `visit_id` (unlike `ProcessTelemetryPacketJob`), `ProcessAttendancePunchJob` MUST perform visitor resolution defensively:

1. **Verification Status & List Type:**
   - `access_logs.verify_status = 1` (`1 = Allowed`; reject `2 = Rejected` and `3 = Not Registered`).
   - `access_logs.person_type = 0` (`0 = Whitelist`; reject `1 = Blacklist`).
2. **Visitor Exclusion (NULL-Safe):**
   - `access_logs.visitor_id IS NULL AND access_logs.visit_id IS NULL`
   - `AND (access_logs.customize_id IS NULL OR access_logs.customize_id < 900000)` (`VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET = 900000`; using `IS NULL OR < 900000` ensures `person_uuid`-only employee scans are not dropped by SQL three-valued NULL logic).
   - **Webhook Defense-in-Depth:** Inside `ProcessAttendancePunchJob`, if `visitor_id` and `visit_id` are `NULL` on the `AccessLog`, verify against `visitors.camera_person_sn = (string) customize_id` and `visits` (via `personnel_id` or `customize_id >= 900000`); if matched, backfill `visitor_id`/`visit_id` on `access_logs` and abort punch creation.
3. **Device Trust, Role & Tenant Boundary:**
   - `devices.is_active = TRUE`
   - `devices.device_role <> 'visitor_kiosk'` (valid roles for attendance: `'entry'`, `'exit'`, `'bidirectional'`).
   - `devices.organization_id = employee.organization_id` (when both are non-null, preventing cross-tenant punch leakage).
4. **Biometric Confidence Threshold:**
   - `access_logs.similarity IS NULL OR access_logs.similarity >= COALESCE(SettingService::get('attendance.min_similarity_threshold', 75.00, $orgId), 75.00)`
   - (`verify_type = 2` ID card swipes may emit `similarity = NULL` and are permitted when `verify_status = 1`. Note: `HttpWebhookController::handleVerify()` currently casts absent `Similarity1`/`Similarity` to `0.0` at line 253 unlike `ProcessTelemetryPacketJob.php:134`; Phase 3 updates `HttpWebhookController::handleVerify()` to store `NULL` when absent so card swipes are not falsely rejected.)

Canonical SQL equivalence for backfill queries:
```sql
SELECT al.*
FROM access_logs al
JOIN devices d ON d.device_id = al.device_id
JOIN personnel p ON (
    (al.customize_id IS NOT NULL AND p.customize_id = al.customize_id)
    OR (al.customize_id IS NULL AND al.person_uuid IS NOT NULL AND p.person_uuid = al.person_uuid)
)
JOIN employees e ON e.personnel_id = p.id AND e.deleted_at IS NULL
WHERE al.verify_status = 1
  AND al.person_type = 0
  AND al.visitor_id IS NULL
  AND al.visit_id IS NULL
  AND (al.customize_id IS NULL OR al.customize_id < 900000)
  AND d.is_active = TRUE
  AND d.device_role <> 'visitor_kiosk'
  AND (d.organization_id IS NULL OR e.organization_id IS NULL OR d.organization_id = e.organization_id)
  AND (al.similarity IS NULL OR al.similarity >= :min_similarity_threshold);
```

### 3.3 Identity Linkage, Employment Status & Tenure Guard

1. **Identity Linkage Order:**
   - **Primary:** `access_logs.customize_id` -> `personnel.customize_id` -> `employees.personnel_id` (where `employees.deleted_at IS NULL`).
   - **Secondary Fallback:** `access_logs.person_uuid` -> `personnel.person_uuid` -> `employees.personnel_id` (used when `customize_id` is `NULL` on firmware sending UUID-only payloads).
   - **Legacy Compatibility:** If `personnel` is missing, retain `Employee::where('employee_code', (string) $customizeId)->first()` only if `customize_id < 900000` and no `Visitor` matches.
2. **Strict `AND` Employment Status & Tenure Guard:**
   Aligned with `EmployeeFormModal.vue` (`active`, `probation`, `suspended`, `terminated`, `resigned`) and evaluated against normalized `work_date`:
   ```text
   is_eligible =
     (
       employee.employment_status IN ('active', 'probation')
       OR (
         employee.employment_status IN ('terminated', 'resigned')
         AND employee.date_of_leaving IS NOT NULL
         AND work_date <= employee.date_of_leaving
       )
     )
     AND (employee.date_of_joining IS NULL OR work_date >= employee.date_of_joining)
     AND (employee.date_of_leaving IS NULL OR work_date <= employee.date_of_leaving)
   ```
   - Scans by **`suspended`** employees or post-`date_of_leaving` scans by **`terminated`/`resigned`** employees are excluded from `attendance_punches` and trigger a throttled security/HR anomaly alert (`NotificationService::notifyRolesThrottled`).
   - Both `DailyAttendanceFinalizerJob` and `PayrollExportController` MUST replace `where('employment_status', 'active')` with the inclusive cohort query (`employment_status IN ('active', 'probation') OR (employment_status IN ('terminated', 'resigned') AND date_of_leaving BETWEEN :period_start AND :period_end)`).

### 3.4 Timezone Normalization, Debounce & Direction Resolution

1. **Timezone Normalization:**
   - Every `access_logs.captured_at` (`TIMESTAMPTZ`) is converted to the employee's organization timezone:
     `tz = employee.organization?->timezone ?? SettingService::get('system.timezone', 'Asia/Manila', $orgId)`.
   - All work-date boundaries, shift start/end anchors, late/undertime diffs, and `22:00–06:00` night-differential intervals operate in `tz`.
2. **Configurable Debounce (Bounce Suppression):**
   - Replace the hardcoded 60-second check in `AttendanceProcessingService::processPunch()` with:
     - `debounce_seconds = (int) SettingService::get('attendance.punch_debounce_minutes', 3, $orgId) * 60` (default `180s`).
     - `min_turnaround_seconds = (int) SettingService::get('attendance.min_turnaround_seconds', 30, $orgId)` (default `30s`).
   - Look up the employee's most recent accepted `attendance_punches` row within `[punch_time - debounce_seconds, punch_time]`:
     - If `device_role = 'bidirectional'` OR `resolved_direction == prior_punch.direction`: suppress duplicate (`access_logs` retained; no new `attendance_punches` row).
     - If distinct explicit physical readers (`entry` followed by `exit` or vice versa): allow if elapsed seconds $\ge \text{min\_turnaround\_seconds}$; otherwise suppress as camera bounce.
3. **Direction Resolution:**
   - `device.device_role === 'entry'` -> `'in'`
   - `device.device_role === 'exit'` -> `'out'`
   - `device.device_role === 'bidirectional'` -> toggle relative to the last punch **inside the same resolved work-date shift window** (`'out'` if last punch was `'in'`, else `'in'`). (Fixes the bug where toggling used `startOfDay..endOfDay`, which broke overnight `22:00 -> 07:00` checkout!)

### 3.5 Overnight Shift Attribution, Rotation Disambiguation & Payroll Period Locking

1. **Work-Date Attribution (`resolveWorkDate`) & Rotation Disambiguation:**
   - Let $D = \text{local\_date}(\text{punch\_time})$, $\text{shift}_{\text{prev}} = \text{resolveEffectiveShift}(D - 1)$, and $\text{shift}_{\text{curr}} = \text{resolveEffectiveShift}(D)$.
   - **Standard Day Shift (`shift_prev` is NOT overnight):**
     - Default `work_date = D`.
     - **Post-Midnight Day-Shift Overtime Exception:** If `punch_time` falls in $[D\ 00:00:00,\ \min(D\ 00:00:00 + \text{post\_shift\_cutoff\_minutes},\ \text{curr\_start} - \text{pre\_shift\_window\_minutes}))$ (after midnight on `D` but before `shift_curr`'s pre-shift entry window), attribute to `work_date = D - 1` **only if** `D - 1` already has an open `'in'` punch without a closing `'out'` punch (or `device.device_role === 'exit'`). Otherwise attribute to `work_date = D`.
   - **Overnight Shift (`shift_prev.is_overnight = TRUE` or `shift_end <= shift_start`):**
     - Define $\text{prev\_shift\_end} = \text{Date}(D, \text{shift\_prev.shift\_end})$ and $\text{cutoff}_{\text{prev}} = \text{prev\_shift\_end} + \text{post\_shift\_cutoff\_minutes}$ (default `360` min = 6h).
     - If `punch_time` lies in $[D\ 00:00:00,\ \text{cutoff}_{\text{prev}}]$:
       - When `shift_curr` is non-overnight (`curr_start` .. `curr_end` on `D`), check whether `punch_time` falls in `[curr_start - pre_shift_window_minutes, curr_end]` (default `pre_shift_window_minutes = 240`).
       - **Disambiguation Rule:** Attribute to `work_date = D` if:
         - (`D - 1` already has a closing `'out'` punch AND `punch_time >= curr_start - pre_shift_window_minutes`), **OR**
         - (`device.device_role === 'entry'` AND `punch_time` is inside `[curr_start - pre_shift_window_minutes, curr_end]`).
       - Extending the `D` check through `curr_end` (rather than stopping at `curr_start + grace_period_minutes`) guarantees that a late morning arrival (e.g., `09:30` on a `09:00–18:00` shift) after an overnight rotation is never misattributed to `D - 1`.
       - Otherwise attribute to `work_date = D - 1`.
   - **Shift-Window Punch Query (Single-Attribution Invariant):** Persist resolved `work_date` on `attendance_punches` (or filter by `resolveWorkDate(punch_time) == W`) when recalculating `work_date = W` across:
     - Day shift: `[W 00:00:00, W+1 00:00:00 + post_shift_cutoff_minutes]` (filtered strictly to punches resolving to `work_date = W`).
     - Overnight shift: `[W_shift_start - pre_shift_window_minutes, (W + 1)_shift_end + post_shift_cutoff_minutes]` (filtered strictly to punches resolving to `work_date = W`).
     This guarantees a post-midnight punch is **never** double-picked by both `D - 1` and `D`.
2. **Payroll Period Attribution:**
   - `payroll_runs` aggregate attendance strictly by **`attendance_records.date BETWEEN period_start AND period_end`** (`work_date`).
   - Example: An overnight shift starting `2026-02-15 22:00` and ending `2026-02-16 07:00` has `work_date = 2026-02-15`, so 100% of its regular hours, OT, and night differential belong to the `Feb 1–15` cut-off.
3. **Finalized-Period Lock & Retroactive Adjustments:**
   - Whenever `attendance_records.locked_by_payroll_run_id IS NOT NULL` (or a `FINALIZED` / `PAID` `payroll_runs` row covers `work_date` for that employee's organization/group):
     - `AttendanceController::override()`, `AttendanceController::manualEntry()`, `RegularizationController::approve()`, and `LeaveController::approveRequest()/cancelRequest()` MUST reject direct mutation with HTTP `422` (`PeriodLockedException`: `"Attendance date {date} is locked by finalized payroll run {run_code}. Submit a retroactive payroll adjustment instead."`).
     - Incoming late telemetry (`ProcessAttendancePunchJob`) or HR post-cutoff corrections create/flag a pending **`payroll_adjustments`** entry for the next open payroll run rather than mutating the finalized snapshot.

### 3.6 Pairing Modes, Missing Punches & Precedence Rules

1. **Pairing Modes (`shifts.pairing_mode`):**
   - **Mode A — `first_in_last_out` (Default):**
     - `first_clock_in` = earliest `'in'` punch in the shift window (or earliest punch if none labeled `'in'`).
     - `last_clock_out` = latest `'out'` punch after `first_clock_in` (or latest punch if total distinct punches $\ge 2$).
     - `gross_minutes = floor((last_clock_out - first_clock_in) / 60)`.
     - **Thresholded Break Deduction:** Unpaid break (`shift.break_duration_minutes`, default `60`) is deducted **only if** `shift.paid_break = FALSE` AND `gross_minutes >= round(shift.break_deduction_after_hours * 60)` (default `5.00h = 300m`), preventing a 2-hour half-day from being unfairly penalized by a full 60-minute lunch deduction.
   - **Mode B — `multi_segment_pairs`:**
     - Pairs chronological `(in_i, out_i)` segments within the shift window (supporting employees punching out/in for lunch or split shifts).
     - `gross_minutes = SUM(floor((out_i - in_i) / 60))` across valid closed pairs.
     - `actual_break_minutes = SUM(gap_between_pairs)`. If `shift.paid_break = FALSE` and total worked time $\ge$ `break_deduction_after_hours * 60`, deduct only the **unpaid break shortfall**: `max(0, shift.break_duration_minutes - actual_break_minutes)`. Any dangling trailing `'in'` without a closing `'out'` triggers `is_anomaly = TRUE`, `anomaly_type = 'ODD_PUNCH_COUNT'`.
2. **Missing IN / Missing OUT Anomaly Handling:**
   - If a work window contains only one punch (`first_clock_in != NULL && last_clock_out == NULL`, or vice versa):
     - Set `is_anomaly = TRUE`, `anomaly_type = 'MISSING_OUT'` (or `'MISSING_IN'`), `status = 'incomplete'`, `worked_minutes = 0`, `total_work_hours = 0.00`, `overtime_minutes = 0`, `overtime_hours = 0.00`.
     - Dispatch in-app notification to both the employee (`#selfservice`) and their reporting manager/HR (`#attendance`) prompting `RegularizationRequest` submission.
     - **Payroll Run Policy (`payroll_policies.incomplete_punch_policy`):**
       - `'block_run'` (default): `ComputePayrollRunJob` flags `blocking_anomalies_count > 0` and blocks `FINALIZE` transition until HR resolves via `RegularizationController::approve()` or `AttendanceController::override()`.
       - `'treat_as_absent'`: Counts `incomplete` record as `absent` (`0` worked hours, absence deduction applies).
       - `'treat_as_half_day'`: Credits `0.5 * min_hours_full_day` (`payable_day_fraction = 0.5`).
3. **Employment Tenure, Holiday, Leave & Rest-Day Precedence:**
   - **Pre-Hire / Post-Separation Guard (Highest Precedence):** If `work_date < employee.date_of_joining` OR (`employee.date_of_leaving IS NOT NULL AND work_date > employee.date_of_leaving`), classify as `status = 'not_employed'`, `payable_day_fraction = 0.0`, excluded from `scheduled_days` and `absent_days` (eliminating double-deduction during mid-period proration).
   - **Day Classification (`work_day_type`) — Computed Independently of Punches:**
     - `is_rest_day` from `Employee::isRestDay($workDate)` (`assigned_days` or `settings['attendance.weekend_days']` `[0, 6]`).
     - `holiday` from `Holiday` matching `organization_id`, `date`/`is_recurring`, and `applies_to` (`departments`, `locations`).
     - `work_day_type` combines both cleanly:
       - `regular_holiday` vs `rest_day_regular_holiday`
       - `special_non_working` vs `rest_day_special_non_working`
       - `special_working` | `company_holiday` | `rest_day` | `regular`
   - **Approved Leave (`leave_requests` with `status = 'approved'` covering `work_date`):**
     - Supports `day_portion`: `'full_day'` (`1.0`), `'first_half'` (`0.5`), `'second_half'` (`0.5`).
     - When `punches->isEmpty()`:
       1. Paid Holiday (`holiday.is_paid_if_unworked = TRUE`) -> `status = 'holiday'`.
       2. Approved Full-Day Leave -> `status = 'on_leave'` (paid/unpaid tracked via `leave_types.is_paid`).
       3. Approved Half-Day Leave (no punches for the other half) -> `status = 'half_day'` with `0.5` leave + `0.5` absent.
       4. Rest Day -> `status = 'rest_day'` (replacing `'absent'` bug).
       5. Regular Workday -> `status = 'absent'`.
     - When punches **are** present on a Holiday or Rest Day: `attendance_records` stores full `worked_minutes`, `overtime_minutes`, `night_diff_minutes`, and preserves `work_day_type` so payroll applies the exact holiday/rest-day multiplier without misclassifying regular hours as OT.

### 3.7 Exact Attendance Metric Formulas & Rounding

Let `scheduled_start` be `work_date` + `shift.shift_start` in organization timezone, and `scheduled_end` = `scheduled_start + shift.durationMinutes(false)` (automatically landing on `work_date + 1` for overnight shifts, fixing the existing `AttendanceProcessingService` bug).

| Metric | Formula & Edge-Case Conditions | Rounding / Precision |
| :--- | :--- | :--- |
| **`late_minutes`** | `0` if `shift.is_flexible = TRUE` OR `first_clock_in IS NULL` OR `work_day_type IN ('rest_day', 'regular_holiday', 'special_non_working', 'rest_day_regular_holiday', 'rest_day_special_non_working')` OR `leave.day_portion = 'first_half'`.<br>Otherwise, `grace_cutoff = scheduled_start + shift.grace_period_minutes`:<br>- If `first_clock_in <= grace_cutoff`: `0`.<br>- Else if `shift.late_calculation_mode = 'from_shift_start'` (default, matching existing codebase): `ceil((first_clock_in - scheduled_start) / 60)`.<br>- Else (`'after_grace'`): `ceil((first_clock_in - grace_cutoff) / 60)`. | Integer minutes (`ceil`) |
| **`undertime_minutes`** | Exact payroll deduction minutes.<br>- Fixed shift on regular workday: `0` if `last_clock_out >= scheduled_end` or `leave.day_portion = 'second_half'`; else `ceil((scheduled_end - last_clock_out) / 60)`.<br>- Flexible shift on regular workday: `max(0, round(shift.min_hours_full_day * 60) - net_worked_minutes)`. | Integer minutes (`ceil`) |
| **`early_out_minutes`** | Roster warning flag.<br>`0` if `last_clock_out >= scheduled_end - shift.early_out_threshold_minutes`; else `ceil((scheduled_end - last_clock_out) / 60)`. | Integer minutes (`ceil`) |
| **`net_worked_minutes`** & **`total_work_hours`** | `gross_minutes = floor((last_clock_out - first_clock_in) / 60)` (or sum of paired segments in `multi_segment_pairs`).<br>`break_deduction_minutes = (!shift.paid_break && gross_minutes >= round(shift.break_deduction_after_hours * 60)) ? shift.break_duration_minutes : 0` (shortfall only in `multi_segment_pairs`).<br>`net_worked_minutes = max(0, gross_minutes - break_deduction_minutes)`.<br>`total_work_hours = round(net_worked_minutes / 60, 2, PHP_ROUND_HALF_UP)`. | `net_worked_minutes`: INT<br>`total_work_hours`: `NUMERIC(5,2)` `ROUND_HALF_UP` |
| **`overtime_minutes`** & **`approved_overtime_minutes`** | If `!shift.overtime_eligible`: `0`.<br>Otherwise, for **both** regular workdays and holiday/rest-day work (fixing the holiday double-counting bug):<br>`raw_ot = max(0, net_worked_minutes - round(shift.min_hours_full_day * 60))`.<br>If `raw_ot < shift.overtime_threshold_minutes` (default `30`): `overtime_minutes = 0`; else `overtime_minutes = raw_ot`.<br>`overtime_hours = round(overtime_minutes / 60, 2, PHP_ROUND_HALF_UP)`.<br>**Approval Gate:** If `payroll_policies.overtime_approval_mode = 'pre_approved_only'`, `approved_overtime_minutes = min(overtime_minutes, SUM(approved overtime_requests.approved_minutes))`; if `'auto'`, `approved_overtime_minutes = overtime_minutes`. | `INT` minutes / `NUMERIC(5,2)` hours `ROUND_HALF_UP` |
| **`night_diff_minutes`** | If `!shift.night_diff_eligible`: `0`.<br>In `multi_segment_pairs` mode, sum minute overlaps between each closed `[in_i, out_i]` segment and the organization ND window `[night_diff_start, night_diff_end]` (default `22:00` to `06:00` next day across `work_date` and `work_date + 1`), deducting any break shortfall from non-ND minutes first.<br>In `first_in_last_out` mode, let `raw_nd_overlap` = overlap of `[first_clock_in, last_clock_out]` with `[night_diff_start, night_diff_end]`, and `non_nd_gross_minutes = max(0, gross_minutes - raw_nd_overlap)`. Deduct `break_deduction_minutes` from non-ND worked minutes first, and only deduct any remaining break minutes from raw ND overlap:<br>`night_diff_minutes = max(0, raw_nd_overlap - max(0, break_deduction_minutes - non_nd_gross_minutes))`.<br>This guarantees `night_diff_minutes <= net_worked_minutes` and `worked_nd + worked_non_nd == net_worked_minutes`. | Integer minutes (`floor` per overlapping segment) |

---

## 4. R2 — Shift, Work Schedule & Payroll Database Schema (PostgreSQL 16 DDL)

### 4.1 Entity-Relationship Diagram

```mermaid
erDiagram
    organizations ||--o{ payroll_policies : configures
    organizations ||--o{ payroll_groups : segments
    organizations ||--o{ pay_components : defines
    organizations ||--o{ payroll_runs : executes
    payroll_policies ||--o{ payroll_groups : governs
    payroll_policies ||--o{ payroll_runs : snapshots

    employees ||--o{ employee_shift_assignments : scheduled_on
    shifts ||--o{ employee_shift_assignments : assigned_via
    employees ||--o{ attendance_records : logs_daily
    employees ||--o{ overtime_requests : submits
    employees ||--o{ employee_compensation_profiles : compensated_by
    payroll_groups ||--o{ employee_compensation_profiles : groups
    employees ||--o{ employee_pay_components : assigned
    pay_components ||--o{ employee_pay_components : instantiates

    payroll_runs ||--o{ payroll_items : computes
    employees ||--o{ payroll_items : earns
    payroll_items ||--o{ payroll_item_lines : itemizes
    payroll_runs ||--o{ attendance_records : locks
    employees ||--o{ payroll_adjustments : adjusts
    payroll_runs ||--o{ payroll_adjustments : applies_in
    payroll_items ||--|| payslips : issues
```

### 4.2 Extensions to Existing Tables (PostgreSQL 16 `ALTER TABLE`)

```sql
-- 1. Extend shifts with pairing, break threshold, windowing, OT, ND, and late mode controls
ALTER TABLE shifts
    ADD COLUMN pairing_mode VARCHAR(24) NOT NULL DEFAULT 'first_in_last_out'
        CHECK (pairing_mode IN ('first_in_last_out', 'multi_segment_pairs')),
    ADD COLUMN paid_break BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN break_deduction_after_hours NUMERIC(4,2) NOT NULL DEFAULT 5.00
        CHECK (break_deduction_after_hours >= 0),
    ADD COLUMN pre_shift_window_minutes INT NOT NULL DEFAULT 240
        CHECK (pre_shift_window_minutes >= 0),
    ADD COLUMN post_shift_cutoff_minutes INT NOT NULL DEFAULT 360
        CHECK (post_shift_cutoff_minutes >= 0),
    ADD COLUMN overtime_threshold_minutes INT NOT NULL DEFAULT 30
        CHECK (overtime_threshold_minutes >= 0),
    ADD COLUMN overtime_eligible BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN night_diff_eligible BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN late_calculation_mode VARCHAR(24) NOT NULL DEFAULT 'from_shift_start'
        CHECK (late_calculation_mode IN ('from_shift_start', 'after_grace'));

-- 2. Extend holidays with explicit payroll classification & unworked pay entitlement
ALTER TABLE holidays
    ADD COLUMN payroll_type VARCHAR(32) NOT NULL DEFAULT 'regular_holiday'
        CHECK (payroll_type IN ('regular_holiday', 'special_non_working', 'special_working', 'company_holiday')),
    ADD COLUMN is_paid_if_unworked BOOLEAN NOT NULL DEFAULT TRUE;

-- 3. Extend leave_requests with half-day portion support
ALTER TABLE leave_requests
    ADD COLUMN day_portion VARCHAR(16) NOT NULL DEFAULT 'full_day'
        CHECK (day_portion IN ('full_day', 'first_half', 'second_half'));

-- 4. Idempotency partial unique index on attendance_punches for retries & historical backfills
CREATE UNIQUE INDEX uq_attendance_punches_access_log_id
    ON attendance_punches (access_log_id)
    WHERE access_log_id IS NOT NULL;

-- 5. Extend attendance_records with exact minute metrics, day classification, anomalies & payroll lock
ALTER TABLE attendance_records
    ADD COLUMN work_day_type VARCHAR(32) NOT NULL DEFAULT 'regular'
        CHECK (work_day_type IN (
            'regular', 'rest_day', 'regular_holiday', 'special_non_working',
            'rest_day_regular_holiday', 'rest_day_special_non_working',
            'special_working', 'company_holiday'
        )),
    ADD COLUMN worked_minutes INT NOT NULL DEFAULT 0 CHECK (worked_minutes >= 0),
    ADD COLUMN undertime_minutes INT NOT NULL DEFAULT 0 CHECK (undertime_minutes >= 0),
    ADD COLUMN overtime_minutes INT NOT NULL DEFAULT 0 CHECK (overtime_minutes >= 0),
    ADD COLUMN approved_overtime_minutes INT NOT NULL DEFAULT 0 CHECK (approved_overtime_minutes >= 0),
    ADD COLUMN night_diff_minutes INT NOT NULL DEFAULT 0 CHECK (night_diff_minutes >= 0),
    ADD COLUMN is_anomaly BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN anomaly_type VARCHAR(32),
    ADD COLUMN locked_by_payroll_run_id BIGINT;
```

### 4.3 New Payroll & Timekeeping Tables (PostgreSQL 16 `CREATE TABLE`)

```sql
-- 1. Overtime Pre-Approval / Post-Filing Requests
CREATE TABLE overtime_requests (
    id BIGSERIAL PRIMARY KEY,
    employee_id BIGINT NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    work_date DATE NOT NULL,
    shift_id BIGINT REFERENCES shifts(id) ON DELETE SET NULL,
    requested_minutes INT NOT NULL CHECK (requested_minutes > 0),
    approved_minutes INT CHECK (approved_minutes IS NULL OR approved_minutes >= 0),
    reason TEXT NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled')),
    approved_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    approved_at TIMESTAMPTZ,
    rejection_reason TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_overtime_requests_emp_date_status ON overtime_requests (employee_id, work_date, status);

-- 2. Payroll Policies (Cycle Type, Cut-Off Dates, Divisor & Multipliers)
CREATE TABLE payroll_policies (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    name VARCHAR(128) NOT NULL,
    cycle_type VARCHAR(24) NOT NULL DEFAULT 'bi-monthly'
        CHECK (cycle_type IN ('monthly', 'bi-monthly')),
    cutoff_1_end_day SMALLINT
        CHECK (cutoff_1_end_day IS NULL OR (cutoff_1_end_day BETWEEN 1 AND 27)),
    cutoff_2_end_day SMALLINT
        CHECK (cutoff_2_end_day IS NULL OR (cutoff_2_end_day BETWEEN 2 AND 31)),
    pay_day_1 SMALLINT CHECK (pay_day_1 IS NULL OR (pay_day_1 BETWEEN 1 AND 31)),
    pay_day_2 SMALLINT CHECK (pay_day_2 IS NULL OR (pay_day_2 BETWEEN 1 AND 31)),
    working_days_per_year SMALLINT NOT NULL DEFAULT 261 CHECK (working_days_per_year BETWEEN 1 AND 366),
    rate_divisor_mode VARCHAR(32) NOT NULL DEFAULT 'working_days_per_year'
        CHECK (rate_divisor_mode IN ('working_days_per_year', 'actual_period_days')),
    high_absence_fallback_threshold NUMERIC(4,2) NOT NULL DEFAULT 0.50
        CHECK (high_absence_fallback_threshold BETWEEN 0.00 AND 1.00),
    standard_hours_per_day NUMERIC(4,2) NOT NULL DEFAULT 8.00 CHECK (standard_hours_per_day > 0),
    night_diff_start TIME NOT NULL DEFAULT '22:00:00',
    night_diff_end TIME NOT NULL DEFAULT '06:00:00',
    night_diff_rate NUMERIC(5,4) NOT NULL DEFAULT 0.1000 CHECK (night_diff_rate >= 0),
    min_net_pay_floor NUMERIC(12,2) NOT NULL DEFAULT 0.00 CHECK (min_net_pay_floor >= 0),
    tax_regime VARCHAR(64) NOT NULL DEFAULT 'PH_TRAIN_2023',
    incomplete_punch_policy VARCHAR(24) NOT NULL DEFAULT 'block_run'
        CHECK (incomplete_punch_policy IN ('block_run', 'treat_as_absent', 'treat_as_half_day')),
    overtime_approval_mode VARCHAR(24) NOT NULL DEFAULT 'pre_approved_only'
        CHECK (overtime_approval_mode IN ('auto', 'pre_approved_only')),
    rest_day_is_paid_if_unworked BOOLEAN NOT NULL DEFAULT FALSE,
    special_non_working_paid_unworked BOOLEAN NOT NULL DEFAULT FALSE,
    ot_multipliers JSONB NOT NULL DEFAULT '{
        "regular": {"work": 1.00, "ot": 1.25, "nd": 0.10},
        "rest_day": {"work": 1.30, "ot": 1.69, "nd": 0.10},
        "special_non_working": {"work": 1.30, "ot": 1.69, "nd": 0.10},
        "rest_day_special_non_working": {"work": 1.50, "ot": 1.95, "nd": 0.10},
        "regular_holiday": {"work": 2.00, "ot": 2.60, "nd": 0.10},
        "rest_day_regular_holiday": {"work": 2.60, "ot": 3.38, "nd": 0.10},
        "special_working": {"work": 1.00, "ot": 1.25, "nd": 0.10},
        "company_holiday": {"work": 1.00, "ot": 1.25, "nd": 0.10}
    }'::jsonb,
    effective_from DATE NOT NULL DEFAULT CURRENT_DATE,
    is_default BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_bimonthly_cutoffs CHECK (
        (cycle_type = 'monthly' AND cutoff_1_end_day IS NULL AND cutoff_2_end_day IS NULL)
        OR (cycle_type = 'bi-monthly' AND cutoff_1_end_day IS NOT NULL AND cutoff_2_end_day IS NOT NULL AND cutoff_2_end_day > cutoff_1_end_day)
    )
);
CREATE UNIQUE INDEX uq_payroll_policies_org_default
    ON payroll_policies (organization_id)
    WHERE is_default = TRUE;

-- 3. Payroll Groups (Optional Sub-Group Overrides per Employee Class/Department)
CREATE TABLE payroll_groups (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    payroll_policy_id BIGINT NOT NULL REFERENCES payroll_policies(id) ON DELETE RESTRICT,
    name VARCHAR(128) NOT NULL,
    code VARCHAR(64) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (organization_id, code)
);

-- 4. Effective-Dated Employee Compensation Profiles
CREATE TABLE employee_compensation_profiles (
    id BIGSERIAL PRIMARY KEY,
    employee_id BIGINT NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    payroll_group_id BIGINT REFERENCES payroll_groups(id) ON DELETE SET NULL,
    pay_basis VARCHAR(16) NOT NULL DEFAULT 'monthly'
        CHECK (pay_basis IN ('monthly', 'daily', 'hourly')),
    base_rate NUMERIC(12,2) NOT NULL CHECK (base_rate >= 0),
    currency CHAR(3) NOT NULL DEFAULT 'PHP',
    hourly_rate_override NUMERIC(12,4) CHECK (hourly_rate_override IS NULL OR hourly_rate_override >= 0),
    daily_rate_override NUMERIC(12,4) CHECK (daily_rate_override IS NULL OR daily_rate_override >= 0),
    tax_status VARCHAR(24) NOT NULL DEFAULT 'standard'
        CHECK (tax_status IN ('standard', 'exempt', 'fixed_rate')),
    fixed_tax_rate NUMERIC(6,4) CHECK (fixed_tax_rate IS NULL OR (fixed_tax_rate >= 0 AND fixed_tax_rate <= 1)),
    statutory_profile JSONB NOT NULL DEFAULT '{"sss": true, "philhealth": true, "pagibig": true}'::jsonb,
    payment_method VARCHAR(24) NOT NULL DEFAULT 'bank_transfer'
        CHECK (payment_method IN ('bank_transfer', 'cash', 'check')),
    bank_name VARCHAR(128),
    bank_account_last4 VARCHAR(8),
    effective_from DATE NOT NULL,
    effective_to DATE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_comp_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)
);
CREATE INDEX idx_comp_profiles_emp_effective ON employee_compensation_profiles (employee_id, is_active, effective_from, effective_to);

-- 5. Pay Components Catalog (Allowances, Bonuses, Loans, Custom Deductions)
CREATE TABLE pay_components (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    code VARCHAR(64) NOT NULL,
    name VARCHAR(128) NOT NULL,
    category VARCHAR(32) NOT NULL
        CHECK (category IN ('earning_allowance', 'earning_bonus', 'deduction_statutory', 'deduction_loan', 'deduction_other')),
    calculation_type VARCHAR(32) NOT NULL DEFAULT 'fixed'
        CHECK (calculation_type IN ('fixed', 'percentage_of_basic', 'per_worked_day', 'per_worked_hour')),
    default_amount NUMERIC(12,2) NOT NULL DEFAULT 0.00 CHECK (default_amount >= 0),
    is_taxable BOOLEAN NOT NULL DEFAULT TRUE,
    bimonthly_split_rule VARCHAR(24) NOT NULL DEFAULT 'split_50_50'
        CHECK (bimonthly_split_rule IN ('split_50_50', 'cutoff_1_only', 'cutoff_2_only', 'full_each_cutoff')),
    prorate_on_absence BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (organization_id, code)
);

-- 6. Employee-Specific Pay Component Assignments & Loan Balances
CREATE TABLE employee_pay_components (
    id BIGSERIAL PRIMARY KEY,
    employee_id BIGINT NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    pay_component_id BIGINT NOT NULL REFERENCES pay_components(id) ON DELETE CASCADE,
    amount_or_rate NUMERIC(12,4) NOT NULL CHECK (amount_or_rate >= 0),
    remaining_balance NUMERIC(12,2) CHECK (remaining_balance IS NULL OR remaining_balance >= 0),
    priority INT NOT NULL DEFAULT 100,
    effective_from DATE NOT NULL,
    effective_to DATE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_emp_pay_comp_active ON employee_pay_components (employee_id, is_active, effective_from, effective_to);

-- 7. Statutory Contribution Tables (Effective-Dated SSS, PhilHealth, Pag-IBIG, Custom)
CREATE TABLE statutory_contribution_tables (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT REFERENCES organizations(id) ON DELETE CASCADE,
    scheme_code VARCHAR(32) NOT NULL,
    name VARCHAR(128) NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE,
    basis_type VARCHAR(32) NOT NULL DEFAULT 'basic_salary'
        CHECK (basis_type IN ('basic_salary', 'gross_pay', 'capped_monthly_credit')),
    min_salary NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    max_salary NUMERIC(12,2),
    salary_credit NUMERIC(12,2),
    employee_rate NUMERIC(7,6) NOT NULL DEFAULT 0.000000,
    employee_fixed NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    employer_rate NUMERIC(7,6) NOT NULL DEFAULT 0.000000,
    employer_fixed NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    floor_amount NUMERIC(12,2),
    cap_amount NUMERIC(12,2),
    bimonthly_split_rule VARCHAR(24) NOT NULL DEFAULT 'split_50_50'
        CHECK (bimonthly_split_rule IN ('split_50_50', 'cutoff_1_only', 'cutoff_2_only', 'full_each_cutoff')),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_stat_contrib_lookup ON statutory_contribution_tables (scheme_code, is_active, effective_from, effective_to);

-- 8. Progressive Withholding Tax Brackets
CREATE TABLE tax_brackets (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT REFERENCES organizations(id) ON DELETE CASCADE,
    tax_regime VARCHAR(64) NOT NULL,
    period_frequency VARCHAR(24) NOT NULL CHECK (period_frequency IN ('monthly', 'bi-monthly')),
    effective_from DATE NOT NULL,
    effective_to DATE,
    bracket_order INT NOT NULL,
    min_taxable_income NUMERIC(12,2) NOT NULL,
    max_taxable_income NUMERIC(12,2),
    base_tax NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    excess_rate NUMERIC(7,6) NOT NULL DEFAULT 0.000000,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_tax_brackets_lookup ON tax_brackets (tax_regime, period_frequency, is_active, effective_from, bracket_order);

-- 9. Payroll Runs (Period Execution Header & State Machine)
CREATE TABLE payroll_runs (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    payroll_policy_id BIGINT NOT NULL REFERENCES payroll_policies(id) ON DELETE RESTRICT,
    payroll_group_id BIGINT REFERENCES payroll_groups(id) ON DELETE SET NULL,
    run_code VARCHAR(64) NOT NULL UNIQUE,
    cycle_type VARCHAR(24) NOT NULL CHECK (cycle_type IN ('monthly', 'bi-monthly', 'transition')),
    period_year SMALLINT NOT NULL,
    period_month SMALLINT NOT NULL CHECK (period_month BETWEEN 1 AND 12),
    cutoff_sequence SMALLINT NOT NULL CHECK (cutoff_sequence IN (0, 1, 2, 9)),
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    pay_date DATE,
    status VARCHAR(24) NOT NULL DEFAULT 'DRAFT'
        CHECK (status IN ('DRAFT', 'CALCULATING', 'COMPUTED', 'REVIEWED', 'APPROVED', 'FINALIZED', 'PAID', 'VOIDED', 'FAILED')),
    total_employees INT NOT NULL DEFAULT 0,
    total_gross_pay NUMERIC(14,2) NOT NULL DEFAULT 0.00,
    total_deductions NUMERIC(14,2) NOT NULL DEFAULT 0.00,
    total_net_pay NUMERIC(14,2) NOT NULL DEFAULT 0.00,
    blocking_anomalies_count INT NOT NULL DEFAULT 0,
    policy_snapshot JSONB NOT NULL DEFAULT '{}'::jsonb,
    computed_at TIMESTAMPTZ,
    reviewed_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at TIMESTAMPTZ,
    approved_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    approved_at TIMESTAMPTZ,
    finalized_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    finalized_at TIMESTAMPTZ,
    paid_at TIMESTAMPTZ,
    voided_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    voided_at TIMESTAMPTZ,
    void_reason TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_run_dates CHECK (period_end >= period_start)
);
CREATE UNIQUE INDEX uq_payroll_runs_active_period
    ON payroll_runs (organization_id, COALESCE(payroll_group_id, 0), period_start, period_end)
    WHERE status NOT IN ('VOIDED', 'FAILED');
CREATE INDEX idx_payroll_runs_status_period ON payroll_runs (organization_id, status, period_start, period_end);

ALTER TABLE attendance_records
    ADD CONSTRAINT fk_attendance_records_locked_run
    FOREIGN KEY (locked_by_payroll_run_id) REFERENCES payroll_runs(id) ON DELETE SET NULL;
CREATE INDEX idx_attendance_records_locked_run ON attendance_records (locked_by_payroll_run_id) WHERE locked_by_payroll_run_id IS NOT NULL;

-- 10. Payroll Items (Per-Employee Computed Run Summary)
CREATE TABLE payroll_items (
    id BIGSERIAL PRIMARY KEY,
    payroll_run_id BIGINT NOT NULL REFERENCES payroll_runs(id) ON DELETE CASCADE,
    employee_id BIGINT NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    compensation_profile_id BIGINT REFERENCES employee_compensation_profiles(id) ON DELETE SET NULL,
    pay_basis VARCHAR(16) NOT NULL,
    base_rate NUMERIC(12,2) NOT NULL,
    daily_rate NUMERIC(12,4) NOT NULL,
    hourly_rate NUMERIC(12,4) NOT NULL,
    scheduled_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    present_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    half_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    paid_leave_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    unpaid_leave_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    absent_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    rest_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    holiday_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    payable_days NUMERIC(5,2) NOT NULL DEFAULT 0.00,
    regular_worked_minutes INT NOT NULL DEFAULT 0,
    late_minutes INT NOT NULL DEFAULT 0,
    undertime_minutes INT NOT NULL DEFAULT 0,
    overtime_minutes INT NOT NULL DEFAULT 0,
    night_diff_minutes INT NOT NULL DEFAULT 0,
    basic_pay NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    overtime_pay NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    holiday_rest_pay NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    night_diff_pay NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    allowances_total NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    adjustments_net NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    gross_pay NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    late_deduction NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    undertime_deduction NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    absence_deduction NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    statutory_deductions NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    tax_deduction NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    other_deductions NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    total_deductions NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    net_pay NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    arrears_carried_over NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    attendance_snapshot JSONB NOT NULL DEFAULT '{}'::jsonb,
    anomaly_flags JSONB NOT NULL DEFAULT '[]'::jsonb,
    status VARCHAR(16) NOT NULL DEFAULT 'PENDING'
        CHECK (status IN ('PENDING', 'COMPUTED', 'ERROR', 'LOCKED')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (payroll_run_id, employee_id)
);

-- 11. Payroll Item Lines (Granular Audit Lines per Payroll Item)
CREATE TABLE payroll_item_lines (
    id BIGSERIAL PRIMARY KEY,
    payroll_item_id BIGINT NOT NULL REFERENCES payroll_items(id) ON DELETE CASCADE,
    pay_component_id BIGINT REFERENCES pay_components(id) ON DELETE SET NULL,
    employee_pay_component_id BIGINT REFERENCES employee_pay_components(id) ON DELETE SET NULL,
    line_type VARCHAR(16) NOT NULL CHECK (line_type IN ('EARNING', 'DEDUCTION')),
    code VARCHAR(64) NOT NULL,
    description VARCHAR(255) NOT NULL,
    quantity NUMERIC(10,4) NOT NULL DEFAULT 1.0000,
    rate NUMERIC(12,4) NOT NULL DEFAULT 0.0000,
    multiplier NUMERIC(6,4) NOT NULL DEFAULT 1.0000,
    amount NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    is_taxable BOOLEAN NOT NULL DEFAULT TRUE,
    sort_order INT NOT NULL DEFAULT 100,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_payroll_item_lines_item ON payroll_item_lines (payroll_item_id, sort_order);
CREATE INDEX idx_payroll_item_lines_emp_comp ON payroll_item_lines (employee_pay_component_id) WHERE employee_pay_component_id IS NOT NULL;

-- 12. Payroll Adjustments (Post-Finalization Retroactive Earnings/Deductions)
CREATE TABLE payroll_adjustments (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    employee_id BIGINT NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    source_payroll_run_id BIGINT REFERENCES payroll_runs(id) ON DELETE SET NULL,
    target_payroll_run_id BIGINT REFERENCES payroll_runs(id) ON DELETE SET NULL,
    adjustment_type VARCHAR(16) NOT NULL CHECK (adjustment_type IN ('earning', 'deduction')),
    code VARCHAR(64) NOT NULL,
    description VARCHAR(255) NOT NULL,
    amount NUMERIC(12,2) NOT NULL CHECK (amount > 0),
    is_taxable BOOLEAN NOT NULL DEFAULT TRUE,
    reference_date DATE,
    status VARCHAR(16) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'applied', 'voided')),
    created_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_payroll_adjustments_emp_status ON payroll_adjustments (employee_id, status);

-- 13. Immutable Issued Payslips
CREATE TABLE payslips (
    id BIGSERIAL PRIMARY KEY,
    payroll_run_id BIGINT NOT NULL REFERENCES payroll_runs(id) ON DELETE RESTRICT,
    payroll_item_id BIGINT NOT NULL UNIQUE REFERENCES payroll_items(id) ON DELETE RESTRICT,
    employee_id BIGINT NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    payslip_number VARCHAR(64) NOT NULL UNIQUE,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    pay_date DATE,
    snapshot_payload JSONB NOT NULL,
    pdf_storage_path VARCHAR(255),
    published_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    viewed_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_payslips_emp_period ON payslips (employee_id, period_end DESC);
```

---

## 5. R2 — Payroll Computation Engine, Multipliers, Deductions, State Machine & Payslips

### 5.1 Precision & Rounding Policy
- All intermediate rate derivations (`daily_rate`, `hourly_rate`, `minute_rate`, `quantity * rate * multiplier`) MUST retain **4 decimal places** (`NUMERIC(14,4)` / `bcmath` or scaled integers) to prevent cumulative centavo drift.
- Every monetary `payroll_item_lines.amount`, `payroll_items.*` summary column, and `payroll_runs.*` total MUST be rounded to **2 decimal places** using **`ROUND_HALF_UP`** (`round($val, 2, PHP_ROUND_HALF_UP)`).

### 5.2 Rate Conversions, Proration & High-Absence Distortion Guard

Let $H_{\text{std}} = \text{policy.standard\_hours\_per\_day}$ (default `8.00`) and $W_{\text{yr}} = \text{policy.working\_days\_per\_year}$ (default `261` for 5-day Mon–Fri week, `313` for 6-day, `365` for 7-day).

1. **Derived Rates (respecting `daily_rate_override` / `hourly_rate_override` if set):**
   - `monthly`:
     - If `rate_divisor_mode = 'working_days_per_year'`: $\text{daily\_rate} = \text{round4}\big(\frac{\text{base\_rate} \times 12}{W_{\text{yr}}}\big)$.
     - If `rate_divisor_mode = 'actual_period_days'`: $\text{daily\_rate} = \text{round4}\big(\frac{\text{period\_basic\_pay}}{\max(1, \text{period\_scheduled\_days})}\big)$.
     - $\text{hourly\_rate} = \text{round4}(\text{daily\_rate} / H_{\text{std}})$; $\text{minute\_rate} = \text{hourly\_rate} / 60$.
   - `daily`: $\text{daily\_rate} = \text{base\_rate}$; $\text{hourly\_rate} = \text{round4}(\text{daily\_rate} / H_{\text{std}})$.
   - `hourly`: $\text{hourly\_rate} = \text{base\_rate}$; $\text{daily\_rate} = \text{round4}(\text{hourly\_rate} \times H_{\text{std}})$.

2. **Period Basic Pay & Mid-Period Hire / Separation Proration (`monthly`):**
   - Full-period `basic_pay`:
     - `monthly` cycle: `base_rate`
     - `bi-monthly` cycle: `round(base_rate / 2, 2)`
     - `transition` cycle: `round((total_period_days / L(period_year, period_month)) * base_rate, 2)`
   - **Mid-Period Hire/Separation:** Count `active_calendar_days` in `[max(period_start, date_of_joining), min(period_end, date_of_leaving)]`. If `active_calendar_days < total_period_days`, set `prorated_basic = round(full_period_basic * (active_calendar_days / total_period_days), 2)`. Calendar days outside tenure are marked `'not_employed'` and never counted in `absent_days`.

3. **High-Absence Distortion Guard (`monthly` under `working_days_per_year = 261`):**
   - In a 16-day cut-off with 12 scheduled workdays, `monthly / 2` equals ~`10.875` days (`261 / 24`). Subtracting 11 absent days at `daily_rate` would wipe out 1 worked day (`10.875 - 11 < 0`).
   - **Guard Rule:** Let `unpaid_absence_days = absent_days + unpaid_leave_days + (0.5 * half_day_unpaid_count)`. If `rate_divisor_mode = 'working_days_per_year'` AND `unpaid_absence_days > scheduled_days * policy.high_absence_fallback_threshold` (default `0.50`), switch to **earned-days basis**:
     $$\text{payable\_regular\_days} = \text{present\_regular\_days} + 0.5 \times \text{half\_days} + \text{paid\_leave\_days} + \text{paid\_unworked\_holiday\_days}$$
     $$\text{net\_basic\_pay} = \min\big(\text{basic\_pay},\ \text{round}(\text{payable\_regular\_days} \times \text{daily\_rate}, 2)\big)$$
     $$\text{absence\_deduction} = \max\big(0.00,\ \text{basic\_pay} - \text{net\_basic\_pay}\big)$$
   - Otherwise (low absence, or `actual_period_days` mode):
     $$\text{absence\_deduction} = \min\big(\text{basic\_pay},\ \text{round}(\text{unpaid\_absence\_days} \times \text{daily\_rate}, 2)\big)$$

4. **`daily` & `hourly` Basic Pay & Tardiness Deductions:**
   - `daily`: `basic_pay = round((present_regular_days + 0.5 * half_days + paid_leave_days + paid_unworked_holiday_days) * daily_rate, 2)`; `absence_deduction = 0.00`.
   - `hourly`: `basic_pay = round(((regular_worked_minutes / 60) + paid_leave_hours + paid_unworked_holiday_hours) * hourly_rate, 2)`; `absence_deduction = 0.00`, `late_deduction = 0.00`, `undertime_deduction = 0.00` (already reflected in fewer worked hours).
   - For `monthly` and `daily`:
     - `late_deduction = round(late_minutes * minute_rate, 2)`
     - `undertime_deduction = round(undertime_minutes * minute_rate, 2)`

### 5.3 Overtime, Holiday, Rest-Day & Night-Differential Multipliers

Under `working_days_per_year = 261`, Mon–Fri Regular Holidays are already included at `1.00x` inside `monthly` `basic_pay`, whereas Saturday/Sunday **Rest Days** are *not* included in `basic_pay` (`rest_day_is_paid_if_unworked = FALSE`). Under `313`-day or `365`-day divisors (`rest_day_is_paid_if_unworked = TRUE`), Rest Days are already included unworked in `basic_pay`, so worked Rest Day adds only the incremental premium (`work - 1.00`).

| `work_day_type` | `ot_multipliers` Work | Incremental on `monthly` (261d) | Full on `daily` / `hourly` | `ot_multipliers` OT | Night Diff (`+0.10` additive) |
| :--- | :---: | :---: | :---: | :---: | :--- |
| `regular` | `1.00` | `0.00` (in `basic_pay`) | `1.00` (in `basic_pay`) | `1.25` | `hourly_rate * 1.00 * 0.10 * nd_hrs` |
| `rest_day` | `1.30` | `1.30` (full; `0.30` if 313/365d) | `1.30` | `1.69` | `hourly_rate * 1.30 * 0.10 * nd_hrs` |
| `special_non_working` | `1.30` | `1.30` (`0.30` if `special_non_working_paid_unworked`) | `1.30` | `1.69` | `hourly_rate * 1.30 * 0.10 * nd_hrs` |
| `rest_day_special_non_working` | `1.50` | `1.50` (full; `0.50` if 313/365d) | `1.50` | `1.95` | `hourly_rate * 1.50 * 0.10 * nd_hrs` |
| `regular_holiday` | `2.00` | `+1.00` (on top of `basic_pay`) | `2.00` (`1.00` unworked if eligible) | `2.60` | `hourly_rate * 2.00 * 0.10 * nd_hrs` |
| `rest_day_regular_holiday` | `2.60` | `2.60` (full; `1.60` if 313/365d) | `2.60` | `3.38` | `hourly_rate * 2.60 * 0.10 * nd_hrs` |
| `special_working` / `company_holiday` | `1.00` | `0.00` (in `basic_pay`) | `1.00` | `1.25` | `hourly_rate * 1.00 * 0.10 * nd_hrs` |

### 5.4 Allowances, Statutory Contributions, Withholding Tax & Net Pay Floor

1. **`bimonthly_split_rule` & Odd-Centavo Reconciliation:**
   - Applies to `pay_components`, `employee_pay_components`, and `statutory_contribution_tables`:
     - `split_50_50`:
       - Cut-Off `1`: `round(monthly_amount / 2, 2)`.
       - Cut-Off `2`: `monthly_amount - cutoff_1_amount` (reconciles odd centavos, e.g., `₱525.25` -> `₱262.63` on P1 + `₱262.62` on P2).
     - `cutoff_1_only`: `100%` on `cutoff_sequence = 1`, `0.00` on `2`.
     - `cutoff_2_only`: `0.00` on `1`, `100%` on `cutoff_sequence = 2`.
     - `full_each_cutoff`: `100%` on both `1` and `2`.
     - `monthly` / `transition` runs: `100%` (prorated by `period_days / nominal_month_days` on `transition`).
2. **Statutory Contributions (`statutory_deductions`):**
   - Evaluated for each scheme (`SSS`, `PHILHEALTH`, `PAGIBIG`, or custom) where `employee_compensation_profiles.statutory_profile[scheme] = true` against `statutory_contribution_tables` active on `period_end`:
     - Determine `basis_amount` (`monthly_basic_salary`, `gross_pay`, or `capped_monthly_credit`).
     - Match row where `min_salary <= basis_amount <= COALESCE(max_salary, Infinity)`.
     - Resolve `effective_credit = COALESCE(row.salary_credit, basis_amount)`.
     - Compute `monthly_ee = clamp(employee_fixed + (effective_credit * employee_rate), floor_amount, cap_amount)`, then apply `bimonthly_split_rule`.
3. **Taxable Income & Withholding Tax (`tax_deduction`):**
   - `net_basic_earnings = max(0.00, basic_pay - absence_deduction - late_deduction - undertime_deduction)`
   - `taxable_earnings = net_basic_earnings + overtime_pay + holiday_rest_pay + night_diff_pay + SUM(taxable_allowances) + SUM(taxable_adjustments)`
   - `taxable_income = max(0.00, taxable_earnings - statutory_deductions)`
   - Resolve `tax_period_frequency`:
     `tax_period_frequency = (run.cycle_type === 'transition') ? (total_period_days <= 16 ? 'bi-monthly' : 'monthly') : run.cycle_type`
     (ensuring Rule B `transition` bridge runs always match valid `'monthly'` or `'bi-monthly'` rows in `tax_brackets`).
   - By `compensation_profile.tax_status`:
     - `'exempt'`: `tax_deduction = 0.00`.
     - `'fixed_rate'`: `tax_deduction = round(taxable_income * fixed_tax_rate, 2)`.
     - `'standard'`: Lookup `tax_brackets` for `(tax_regime, period_frequency = tax_period_frequency)` active on `period_end` where `min_taxable_income <= taxable_income <= COALESCE(max_taxable_income, Infinity)`:
       $$\text{tax\_deduction} = \text{round}\big(\text{base\_tax} + ((\text{taxable\_income} - \text{min\_taxable\_income}) \times \text{excess\_rate}),\ 2\big)$$
4. **Gross Pay, Mandatory Deduction Floor & Voluntary Deduction Deferral:**
   - `gross_pay = basic_pay + overtime_pay + holiday_rest_pay + night_diff_pay + allowances_total + positive_adjustments`
   - `payroll_items.adjustments_net = positive_adjustments - negative_adjustments` (summary reconciliation metadata only; `positive_adjustments` is included in `gross_pay` and `negative_adjustments` rolls into `payroll_items.other_deductions` alongside voluntary/loan deductions so neither is double-counted).
   - Compute available earnings after time/attendance deductions:
     `net_earnings_before_statutory = gross_pay - (late_deduction + undertime_deduction + absence_deduction)`
   - **Mandatory Statutory + Tax Floor Guard (guarantees `net_pay >= policy.min_net_pay_floor` in ALL cases):**
     - If `net_earnings_before_statutory <= policy.min_net_pay_floor` (e.g., `0`-worked-days daily employee or full-period unpaid absence): set `statutory_deductions = 0.00` and `tax_deduction = 0.00` in the current run, and carry the uncollected statutory obligations into `arrears_carried_over` (and optionally create a pending `statutory_arrears` `payroll_adjustments` entry for the next run).
     - Else if `net_earnings_before_statutory - policy.min_net_pay_floor < statutory_deductions + tax_deduction`: cap total statutory + tax deductions at `collectible = net_earnings_before_statutory - policy.min_net_pay_floor`, collecting statutory contributions in deterministic scheme order (`SSS`, `PHILHEALTH`, `PAGIBIG`, custom) before withholding tax, and add the uncollected shortfall to `arrears_carried_over`.
   - **Voluntary / Loan / Negative Adjustment Deductions:** Remaining voluntary/loan deductions (`employee_pay_components` ordered ascending by `priority`) and `negative_adjustments` are deducted against `remaining_headroom = max(0.00, net_earnings_before_statutory - collected_statutory - collected_tax - policy.min_net_pay_floor)` and summed into `payroll_items.other_deductions`. Any excess voluntary/loan/adjustment amount exceeding `remaining_headroom` is deferred into `arrears_carried_over` (and `employee_pay_components.remaining_balance` is only decremented by the amount actually collected on `FINALIZE`).
   - Finally, `total_deductions = late_deduction + undertime_deduction + absence_deduction + statutory_deductions + tax_deduction + other_deductions`, and `net_pay = gross_pay - total_deductions >= policy.min_net_pay_floor`.

### 5.5 Worked End-to-End Pay Calculation Example (`bi-monthly (15, 31)`)

**Employee:** `EMP-0104` (Monthly `base_rate = ₱26,100.00`, `261` working days/yr, `8.00` hrs/day, `bi-monthly` Cut-Off `2`: `2026-02-16 .. 2026-02-28`, `tax_status = 'standard'`, `PH_TRAIN_2023` bi-monthly table).

1. **Derived Rates:**
   - `daily_rate = (26,100.00 * 12) / 261 = 1,200.0000`
   - `hourly_rate = 1,200.0000 / 8 = 150.0000`; `minute_rate = 150.0000 / 60 = 2.5000`
2. **Attendance Summary (`2026-02-16 .. 2026-02-28`, 10 Mon–Fri days including 1 Regular Holiday on Feb 25 where employee worked 10h, plus 30m late on Feb 18, and 2h night differential on Feb 25):**
   - `basic_pay = round(26,100.00 / 2, 2) = ₱13,050.00`
   - `late_deduction = round(30 * 2.5000, 2) = ₱75.00`
   - `regular_holiday` worked 8 regular hrs (`+1.00` incremental): `8 * 150.0000 * 1.00 = ₱1,200.00` (`holiday_rest_pay`)
   - `regular_holiday` OT 2 hrs (`2.60` multiplier): `2 * 150.0000 * 2.60 = ₱780.00` (`overtime_pay`)
   - `night_diff_pay` (2 hrs on `regular_holiday` `2.00 * 0.10`): `2 * 150.0000 * 2.00 * 0.10 = ₱60.00`
   - Non-taxable Rice Allowance (`₱2,000.00/mo`, `split_50_50`): `₱1,000.00` (`allowances_total`)
   - **`gross_pay`** = `13,050.00 + 780.00 + 1,200.00 + 60.00 + 1,000.00` = **`₱16,090.00`**
3. **Deductions & Tax:**
   - Statutory EE (`split_50_50` Cut-Off 2): SSS `₱585.00` + PhilHealth `₱326.25` + Pag-IBIG `₱100.00` = **`₱1,011.25`**
   - `taxable_earnings` = `(13,050.00 - 75.00) + 780.00 + 1,200.00 + 60.00` = `₱15,015.00` (rice allowance is non-taxable)
   - `taxable_income` = `15,015.00 - 1,011.25` = `₱14,003.75`
   - PH TRAIN Bi-Monthly Bracket (`10,417 .. 16,666.99`: `base_tax = 0.00`, `excess_rate = 0.15`):
     `tax_deduction = round((14,003.75 - 10,417.00) * 0.15, 2) = round(538.0125, 2) = ₱538.01`
   - **`total_deductions`** = `75.00 + 1,011.25 + 538.01` = **`₱1,624.26`**
4. **Net Pay:**
   - **`net_pay`** = `16,090.00 - 1,624.26` = **`₱14,465.74`**

### 5.6 Payroll Run State Machine, Concurrency & Payslip Snapshot

```mermaid
stateDiagram-v2
    [*] --> DRAFT: Create Run (POST /api/payroll/runs)
    DRAFT --> CALCULATING: Dispatch ComputePayrollRunJob
    CALCULATING --> COMPUTED: All items computed
    CALCULATING --> FAILED: Unhandled job error
    FAILED --> CALCULATING: Retry Compute
    COMPUTED --> CALCULATING: Re-compute
    COMPUTED --> REVIEWED: HR Review (POST /review)
    REVIEWED --> CALCULATING: Re-compute
    REVIEWED --> APPROVED: Finance/Admin Approve (POST /approve)
    APPROVED --> COMPUTED: Re-open (POST /reopen)
    APPROVED --> FINALIZED: Finalize & Issue Payslips (POST /finalize)
    FINALIZED --> PAID: Mark Disbursed (POST /mark-paid)

    DRAFT --> VOIDED: Void
    COMPUTED --> VOIDED: Void
    REVIEWED --> VOIDED: Void
    APPROVED --> VOIDED: Void
    FINALIZED --> VOIDED: Void with Audit Reason
    PAID --> VOIDED: Void with Audit Reason
```

- **Concurrency & Idempotency (`ComputePayrollRunJob`):**
  1. Acquires Redis distributed lock `Cache::lock("payroll_run:{$runId}", 300)`. If unavailable, exits cleanly (prevents double-processing).
  2. Executes atomic SQL compare-and-set:
     `UPDATE payroll_runs SET status = 'CALCULATING', updated_at = NOW() WHERE id = ? AND status IN ('DRAFT', 'COMPUTED', 'REVIEWED', 'FAILED')`
     If `affected_rows === 0`, releases lock and aborts.
  3. Streams `PayrollRunProgressUpdated` (`processed`, `total`, `percentage`, `status`) on Reverb `private-payroll` channel.
- **Finalization (`POST /api/payroll/runs/{id}/finalize`):**
  - Requires `blocking_anomalies_count === 0` (when `incomplete_punch_policy = 'block_run'`), else returns HTTP `422`.
  - Inside a single PostgreSQL transaction:
    1. Sets `attendance_records.locked_by_payroll_run_id = run.id` for `[period_start, period_end]` of processed employees.
    2. Marks applied `payroll_adjustments.status = 'applied'` (`target_payroll_run_id = run.id`).
    3. Decrements `employee_pay_components.remaining_balance` (via `payroll_item_lines.employee_pay_component_id`) for loan deductions actually collected.
    4. Creates immutable `payslips` rows (`payslip_number = "PS-{YYYYMM}-{seq}-{emp_code}"`, full `snapshot_payload` JSONB, `pdf_storage_path`) and dispatches `PayslipIssued` notifications.
- **Voiding (`POST /api/payroll/runs/{id}/void`):**
  - Requires `void_reason` (min 10 chars). Inside a DB transaction: sets `status = 'VOIDED'`, clears `attendance_records.locked_by_payroll_run_id` where `= run.id`, reverts `payroll_adjustments` (`target_payroll_run_id = run.id`) back to `'pending'`, and restores decremented `employee_pay_components.remaining_balance` by summing `payroll_item_lines.amount` grouped by `employee_pay_component_id` for the voided run.
- **Payslip `snapshot_payload` JSON Schema:** Includes `company` (name, address, logo), `run` (`run_code`, `cycle_type`, `period_start`, `period_end`, `pay_date`), `employee` (`employee_code`, `full_name`, `department`, `designation`, `pay_basis`, `tax_status`, `bank_name`, `bank_account_last4`), `attendance` (`scheduled_days`, `present_days`, `half_days`, `paid_leave_days`, `absent_days`, `late_minutes`, `undertime_minutes`, `overtime_minutes`, `night_diff_minutes`), itemized `earnings[]`, itemized `deductions[]`, `totals` (`gross_pay`, `total_deductions`, `net_pay`, `arrears_carried_over`), and `ytd_summary` (`ytd_gross`, `ytd_tax`, `ytd_net`).

---

## 6. R2 — REST API Contracts, RBAC, Horizon Queues, Reverb Events & Vue 3 UI Design

### 6.1 Complete REST API Endpoint Catalog

All endpoints reside under `/api` with middleware `['auth:sanctum', 'active', 'throttle:api']`.

| Group | Method & Path | Permission Middleware | Purpose & Key Behavior |
| :--- | :--- | :--- | :--- |
| **Policies & Cut-Offs** | `GET /api/payroll/policies` | `payroll.view,settings.view` | List org `payroll_policies` + `payroll_groups` |
| | `POST /api/payroll/policies` | `payroll.manage,settings.manage` | Create policy; validates `D1 in 1..27`, `D2 > D1` (`422`) |
| | `PUT /api/payroll/policies/{id}` | `payroll.manage,settings.manage` | Update policy forward from `effective_from`; syncs global default mirror if `is_default` |
| | `GET /api/payroll/cycles/preview` | `payroll.view,settings.view` | Live 12-month preview for `?cycle_type=&year=&month=&cutoff_1_end_day=&cutoff_2_end_day=` |
| **Compensation & Components** | `GET /api/payroll/compensation-profiles` | `payroll.view` | Paginated employee compensation profiles |
| | `POST /api/payroll/compensation-profiles` | `payroll.manage` | Create effective-dated profile; auto-closes prior open profile |
| | `PUT /api/payroll/compensation-profiles/{id}` | `payroll.manage` | Update profile |
| | `apiResource /api/payroll/pay-components` | `payroll.view` / `payroll.manage` | CRUD for org `pay_components` + employee assignments |
| **Overtime Requests** | `GET /api/overtime-requests` | `selfservice.view,attendance.view` | Own OT requests for employees; all/dept for HR/managers |
| | `POST /api/overtime-requests` | `selfservice.view,attendance.manage` | Submit OT filing |
| | `PUT /api/overtime-requests/{id}/approve` | `attendance.approve,attendance.manage` | Approve OT (`approved_minutes`); blocks self-approval (`403`) & locked periods (`422`) |
| | `PUT /api/overtime-requests/{id}/reject` | `attendance.approve,attendance.manage` | Reject OT with reason |
| **Payroll Runs** | `GET /api/payroll/runs` | `payroll.view` | List runs with status, totals, anomalies |
| | `POST /api/payroll/runs` | `payroll.manage` | Create `DRAFT` run (`422` on period overlap) |
| | `GET /api/payroll/runs/{id}` | `payroll.view` | Run details + policy snapshot |
| | `POST /api/payroll/runs/{id}/compute` | `payroll.manage` | Dispatches `ComputePayrollRunJob` -> `202 Accepted` |
| | `POST /api/payroll/runs/{id}/review` | `payroll.manage` | `COMPUTED -> REVIEWED` |
| | `POST /api/payroll/runs/{id}/approve` | `payroll.approve` | `REVIEWED -> APPROVED` |
| | `POST /api/payroll/runs/{id}/finalize` | `payroll.finalize` | `APPROVED -> FINALIZED` (locks attendance, issues payslips; `422` if blocking anomalies) |
| | `POST /api/payroll/runs/{id}/mark-paid` | `payroll.finalize` | `FINALIZED -> PAID` |
| | `POST /api/payroll/runs/{id}/void` | `payroll.finalize` | Transitions to `VOIDED` (`void_reason` required); unlocks attendance & restores balances |
| | `GET /api/payroll/runs/{id}/items` | `payroll.view` | Paginated `payroll_items` with itemized `lines` |
| | `GET /api/payroll/runs/{id}/export` | `payroll.view,reports.payroll` | `?format=csv|json|xlsx` (native `.xlsx` via `phpoffice/phpspreadsheet`) |
| **Attendance Summary & Backwards Compat** | `GET /api/payroll/attendance-summary` | `payroll.view,reports.payroll` | Accepts `payroll_policy_id` or `cycle_type`+`year`+`month`+`cutoff_sequence` or `from_date`+`to_date` |
| | `GET /api/payroll/export` | `reports.payroll,reports.view` | **Extended backwards-compatibly:** optional `cycle_type`, `cutoff_sequence`, `from_date`, `to_date` (defaults to full calendar month when omitted) |
| | `GET /api/employees/{id}/attendance-summary` | `employees.view,attendance.view,selfservice.view` | **Extended:** optional `cutoff_sequence`, `from`, `to` |
| | `GET /api/reports/attendance/monthly` | `reports.view` | **Extended:** optional `cutoff_sequence`, `from_date`, `to_date` |
| **Payslips** | `GET /api/payslips` | `payroll.view,payslips.view_own` | HR sees all; `employee` sees only `employee_id = user.employee.id` |
| | `GET /api/payslips/{id}` | `payroll.view,payslips.view_own` | Returns `snapshot_payload` JSON (`403` if another employee's payslip) |
| | `GET /api/payslips/{id}/download` | `payroll.view,payslips.view_own` | Streams PDF via `barryvdh/laravel-dompdf` (with printable Blade HTML fallback) |

#### Sample Request & Validation Error Payloads
- **Valid `PUT /api/payroll/policies/1` (`bi-monthly (10, 25)`):**
  ```json
  {
    "cycle_type": "bi-monthly",
    "cutoff_1_end_day": 10,
    "cutoff_2_end_day": 25,
    "incomplete_punch_policy": "block_run",
    "overtime_approval_mode": "pre_approved_only"
  }
  ```
- **Invalid `PUT /api/payroll/policies/1` (`D1 = 28` or `D1 >= D2`):** HTTP `422`:
  ```json
  {
    "message": "The given data was invalid.",
    "errors": {
      "cutoff_1_end_day": [
        "First cut-off end day must be between 1 and 27 so the second cut-off remains non-empty in 28-day February."
      ],
      "cutoff_2_end_day": [
        "Second cut-off end day must be strictly greater than the first cut-off end day. For cross-month cycles such as 26th–10th and 11th–25th, enter Cut-Off 1 End = 10 and Cut-Off 2 End = 25."
      ]
    }
  }
  ```
- **Response `GET /api/payroll/cycles/preview?cycle_type=bi-monthly&year=2026&cutoff_1_end_day=15&cutoff_2_end_day=30`:**
  ```json
  {
    "cycle_type": "bi-monthly",
    "cutoff_1_end_day": 15,
    "cutoff_2_end_day": 30,
    "periods": [
      {"period_year": 2026, "period_month": 2, "cutoff_sequence": 1, "period_start": "2026-01-31", "period_end": "2026-02-15", "day_count": 16, "clamped": false},
      {"period_year": 2026, "period_month": 2, "cutoff_sequence": 2, "period_start": "2026-02-16", "period_end": "2026-02-28", "day_count": 13, "clamped": true}
    ]
  }
  ```

### 6.2 RBAC Permissions & Role Matrix

New permissions added to `RolesAndPermissionsSeeder` (`group = 'payroll'`):

| Permission Slug | `super-admin` | `admin` | `hr-manager` | `manager` | `employee` | `security` / `receptionist` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| `payroll.view` | Yes | Yes | Yes | No | No | No |
| `payroll.manage` | Yes | Yes | Yes | No | No | No |
| `payroll.approve` | Yes | Yes | No (separation of duties) | No | No | No |
| `payroll.finalize` | Yes | Yes | Yes | No | No | No |
| `payslips.view_own` | Yes | Yes | Yes | Yes | Yes | Yes (`receptionist`) |
| `reports.payroll` *(existing)* | Yes | Yes | Yes | No | No | No |

### 6.3 Horizon Queues & Reverb Real-Time Events
- **Horizon (`config/horizon.php`):** Add `'payroll-compute'` queue supervisor (`tries = 2`, `timeout = 300`, `memory = 256`, `waits['redis:payroll-compute'] = 60`) so heavy payroll computation runs asynchronously without stalling `camera-telemetry` or `camera-sync`.
- **Reverb (`routes/channels.php`):** Register `Broadcast::channel('payroll', fn ($user) => $user->hasPermission(['payroll.view', 'payroll.manage', 'payroll.finalize']), ['guards' => ['web', 'sanctum']])` (client subscribes to `private-payroll`).
- **Broadcast Event:** `App\Events\PayrollRunProgressUpdated` (`run_id`, `status`, `processed_employees`, `total_employees`, `percentage`, `blocking_anomalies_count`).

### 6.4 Vue 3 + Pinia UI Architecture & Mandatory Theme Compliance

1. **Pinia Store (`resources/js/stores/payrollStore.js`):**
   - Manages `policies`, `previewPeriods`, `runs`, `activeRun`, `runItems`, `attendanceSummary`, `compensationProfiles`, `payComponents`, `payslips`, and Echo subscription to `private-payroll`.
   - Keeps `resources/js/stores/reportStore.js` intact and backwards-compatible for existing `PayrollExportModal.vue` callers.
2. **Enhanced `PayrollHub.vue` (`resources/js/components/payroll/PayrollHub.vue`):**
   - Implements a WAI-ARIA `role="tablist"` with 5 tabs (`role="tab"`, `aria-selected`, `aria-controls`, `role="tabpanel"`):
     1. **Payroll Runs & Ledger:** Create run by resolved cycle/cut-off, trigger async Compute (`202` progress bar with `motion-reduce:animate-none`), inspect `blocking_anomalies_count` drawer, transition Review -> Approve -> Finalize -> Mark Paid / Void, and export CSV/JSON/XLSX.
     2. **Attendance Summary by Cut-Off:** Select `cycle_type` (`monthly` | `bi-monthly`), Year, Month, and Cut-Off (`1` | `2`) displaying exact resolved `period_start – period_end`, plus `present`, `half_day`, `leave`, `absent`, `late_minutes`, `undertime_minutes`, `overtime_hours`, `night_diff_hours`, and `payable_days`.
     3. **Cut-Off & Policy Configuration:** Radio/toggle between `monthly` and `bi-monthly`, numeric/dropdown selectors for `cutoff_1_end_day` (`1..27`) and `cutoff_2_end_day` (`D1+1..31`, with `31` labeled `End of Month`), live 12-month preview table highlighting Feb `28`/`29` clamping, `incomplete_punch_policy`, `overtime_approval_mode`, and `ot_multipliers` editor.
     4. **Compensation & Components:** Manage `pay_basis`, `base_rate`, `tax_status`, statutory opt-ins, and recurring allowances/loans.
     5. **Payslips:** HR payslip directory with modal breakdown preview and PDF download.
3. **Self-Service Extension (`resources/js/views/SelfServicePortal.vue`):**
   - Adds a **`My Payslips`** tab (`role="tab"`, gated by `payslips.view_own` / `selfservice.view`) showing published payslips and PDF download buttons, plus a **`My Overtime`** tab for `overtime_requests`.
4. **Mandatory `AGENTS.md` §1 Compliance:**
   - Every new component/modal MUST implement Light + Dark + System class pairings (`bg-white dark:bg-slate-900`, `bg-slate-50 dark:bg-slate-800/70`, `border-slate-200 dark:border-slate-800`, `text-slate-900 dark:text-slate-100`, `dark:bg-slate-800 dark:border-slate-700` on inputs/selects).
   - Use `notify` (`resources/js/utils/notify.js`) for all confirmations (Approve, Finalize, Void) — **never** `window.confirm()`.
   - Pair all loading skeletons/spinners with `motion-reduce:animate-none`.
   - Maintain a `@media print` stylesheet on printable payslip previews (dark ink on white paper) matching `VisitorBadge.vue`.

---

## 7. Implementation Roadmap, Acceptance Scenarios & Verification Matrix

### 7.1 Phased Implementation Roadmap (Future Implementation Milestones)

1. **Phase 1 — Dependencies & Seeding Foundations:**
   - Add `phpoffice/phpspreadsheet` and `barryvdh/laravel-dompdf` to `composer.json`.
   - Seed global (`organization_id = NULL`) `payroll.*` and `attendance.min_similarity_threshold` / `attendance.min_turnaround_seconds` keys in `SettingsSeeder`.
   - Seed `payroll.*` and `payslips.view_own` permissions in `RolesAndPermissionsSeeder`.
2. **Phase 2 — Database Migrations & Models:**
   - Ship `ALTER TABLE` migrations (`shifts`, `holidays`, `leave_requests`, `attendance_punches` partial unique index, `attendance_records`) and `CREATE TABLE` migrations for all 13 new tables.
   - Add Eloquent models, casts, and `PayrollPolicy` / `PayrollCycleService` with exact date-clamping logic.
3. **Phase 3 — Telemetry & Attendance Engine Remediation:**
   - Harden `ProcessAttendancePunchJob` with the full `access_logs` eligibility predicate (including `HttpWebhookController` visitor defense-in-depth) and strict tenure guard, and fix `HttpWebhookController::handleVerify()` (`line 253`) to store `similarity = NULL` when `Similarity1`/`Similarity` is absent (matching `ProcessTelemetryPacketJob.php:134`) so `verify_type = 2` card swipes pass the confidence check.
   - Refactor `AttendanceProcessingService` (configurable debounce, overnight `work_date` disambiguation, `multi_segment_pairs`, thresholded breaks, `'incomplete'` anomaly workflow, holiday/leave/rest-day precedence, holiday OT non-double-counting, `night_diff_minutes`, finalized-period lock check).
   - Update `DailyAttendanceFinalizerJob` and `PayrollExportController` to include `'probation'` and mid-period separated employees, plus `cycle_type`/`cutoff_sequence` filters while preserving default calendar-month compatibility.
4. **Phase 4 — Payroll Computation Engine, Horizon Queue & API Controllers:**
   - Implement `PayrollComputationService`, `ComputePayrollRunJob` (`payroll-compute` queue, Redis lock + SQL CAS), `PayslipPdfService`, `PayrollRunController`, `PayrollPolicyController`, `PayslipController`, and `OvertimeRequestController`.
5. **Phase 5 — Vue 3 UI & Theme-Compliant Portals:**
   - Build `payrollStore.js`, 5-tab `PayrollHub.vue`, extended `PayrollExportModal.vue`, and `SelfServicePortal.vue` `My Payslips` / `My Overtime` tabs adhering to `AGENTS.md` §1.
6. **Phase 6 — Automated Verification Suite:**
   - PHPUnit feature/unit tests for all 6 cycle scenarios, `access_logs` filtering, overnight disambiguation, payroll formulas, concurrency CAS, RBAC, and `ThemeSystemContractTest` / `Milestone5LayoutAndA11yChallengeTest` + `npm run build`.

### 7.2 Concrete Acceptance Scenarios & Verification Matrix

| ID | Req | Scenario / Test Case | Expected Verified Outcome |
| :--- | :---: | :--- | :--- |
| **AC-01** | R1 | Select `cycle_type = 'monthly'` for non-leap `2025-02`, leap `2024-02` & `2028-02`, `2026-04`, and `2026-12 -> 2027-01`. | Cut-off inputs disabled/NULL; periods are `Feb 1–28` (28d), `Feb 1–29` (29d), `Apr 1–30` (30d), `Dec 1–31` (31d) -> `Jan 1–31` (31d). |
| **AC-02** | R1 | Configure `bi-monthly` with invalid `D1 = 28` or `D1 = 25, D2 = 10` or `D1 = 15, D2 = 15`. | API returns HTTP `422` with clear validation message on `cutoff_1_end_day` / `cutoff_2_end_day`; UI displays inline guidance. |
| **AC-03** | R1 | Preview & generate `bi-monthly (15, 31)` across `2025-12 -> 2026-04` and leap `2024-01 -> 2024-03`. | `2026-02 P2` clamps to `Feb 16–28` (13d); `2024-02 P2` clamps to `Feb 16–29` (14d); `2026-04 P2` clamps to `Apr 16–30` (15d); zero gaps/overlaps. |
| **AC-04** | R1 | Preview & generate `bi-monthly` for `(10, 25)`, `(15, 30)`, `(14, 29)`, and `(15, 28)` across `2026` (non-leap) and `2024` (leap). | Every consecutive pair satisfies `next.period_start = prev.period_end + 1d`; `(15,30)` rolls Jan 31 into Feb P1; `(14,29)` clamps 29->28 in 2026 only; `(15,28)` rolls leap Feb 29 into Mar P1. |
| **AC-05** | R1 | Switch mid-cycle from `bi-monthly (10, 25)` finalized through `2026-01-25` to `monthly` starting `2026-02-01` (Rule B). | System creates explicit `cycle_type = 'transition'` (`2026-01-26 .. 2026-01-31`, 6d) and keeps `2026-02` strictly `Feb 1–28`. |
| **AC-06** | R2 | Camera sends `VerifyPush` via `/Subscribe/Verify` for (a) Visitor (`customize_id = 900012`), (b) `verify_status = 2`, (c) `similarity = 62.0 < 75.0`, (d) `visitor_kiosk` device, (e) `suspended` employee. | All 5 are retained in `access_logs` but **excluded** from `attendance_punches`; `suspended` employee scan dispatches security anomaly alert. |
| **AC-07** | R2 | Employee scans twice at `08:58:10` and `08:59:45` on a `bidirectional` camera (`punch_debounce_minutes = 3`); `probation` employee scans `person_uuid`-only on `entry` camera. | Second bounce at `08:59:45` is suppressed; `probation` employee's `person_uuid`-only scan creates an `'in'` punch. |
| **AC-08** | R2 | Employee works overnight `22:00–07:00` on `2026-02-15` (cut-off end), punching out at `2026-02-16 07:05`; single punch without OUT on `2026-02-17`. | `07:05` attributes to `work_date = 2026-02-15` (`total_work_hours = 8.00`, zero false early-out); `2026-02-17` sets `status = 'incomplete'`, `is_anomaly = true` and blocks run finalization under `block_run`. |
| **AC-09** | R2 | Employee works `10h` (`2h` ND) on `regular_holiday` `2026-02-25`; another employee misses 11 of 12 days in 16d cut-off (`261d` divisor). | Holiday yields `8h` regular holiday incremental (`+1.00x`) + `2h` OT (`2.60x`) + `2h` ND (`0.20x`) with zero double-counting; high-absence guard pays `1 * daily_rate` instead of negative/zero. |
| **AC-10** | R2 | HR finalizes `payroll_run`, then attempts `PUT /api/attendance/{id}/override` or `PUT /api/regularization-requests/{id}/approve` on a locked date, then voids run. | Locked edit returns HTTP `422 PeriodLockedException`; voiding with `void_reason` unlocks `attendance_records`, reverts `payroll_adjustments` to `pending`, and restores loan balances. |
| **AC-11** | R2 | Existing caller calls `GET /api/payroll/export?month=2&year=2026&format=csv` without cycle params; Employee downloads own payslip PDF and checks Dark/Light/System UI. | Legacy export returns calendar-month CSV/JSON cleanly; Employee cannot view another employee's payslip (`403`); UI passes `ThemeSystemContractTest`, `Milestone5LayoutAndA11yChallengeTest`, and `npm run build`. |
| **AC-12** | R3 | Run `git status --short` and placeholder scan on `docs/system-design/payroll_attendance_spec.md`. | Zero existing application source files, migrations, or configs modified; only `docs/system-design/payroll_attendance_spec.md` created; zero unresolved placeholders. |
