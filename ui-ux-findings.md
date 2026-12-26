# UI & UX Assessment Findings — Intelligent AI Camera Hub

**Environment Audited:** `https://camera-dev.8gategames.com/` (Live build `app-B4SHHvoH-v7.js`, `Intelligent AI Camera Hub v1.0.2`)  
**Audit Date:** December 26, 2026  
**Methodology:** Live authenticated browser exploration (Playwright Chromium `161.0.8219.4`) across all 16 sidebar modules, login & password-reset flows, modals, notifications/profile popovers, Light & Dark themes, Desktop (`1440×900`) and Mobile (`375×812`) viewports, plus automated DOM accessibility, contrast, network, and console telemetry checks.

---

## Executive Summary

| Area | Status | Key Takeaways |
| :--- | :--- | :--- |
| **Real-Time WebSocket (Reverb)** | Pass | `Reverb Connected` on load; all `/broadcasting/auth` calls return `200`; `0` JS runtime errors. |
| **Dark & Light Theme Coverage** | Strong (Dark) / Needs Polish (Light) | `0` dark-mode white-island leaks detected across all 16 modules; Light mode has measurable WCAG AA contrast failures (`2.63:1`) on `text-slate-400` labels. |
| **Functional / API Stability** | **Critical Gaps (P0)** | 3 endpoints return HTTP `500` with **raw PostgreSQL SQL/connection errors dumped directly in blocking modals**; **Access Audit Logs** silently returns `0` rows due to an empty-query-string filter bug. |
| **Layout & Navigation Chrome** | **High Friction (P1)** | Desktop sidebar overflows viewport (`1010px` on `900px` height) cutting off bottom nav & sign-out; global 6-card camera KPI strip repeats on all 16 modules (including HR/Payroll/Self-Service) and eats >50% of mobile height. |
| **Mobile Responsiveness (`375×812`)** | **High Friction (P1)** | Top header title collides with Theme Switcher; mobile drawer `V4.2` badge overlaps `✕` close button; Live Telemetry cards truncate names to 3 characters (`Mar...`). |
| **Visual Consistency & A11y** | **Medium Gaps (P2)** | 4 inconsistent tab-bar patterns; heavy OS emoji usage (including low-contrast purple `➕` on purple buttons & `🙈` on enterprise login); missing `alt` attributes, `aria-current`, and `aria-label` on sidebar logout. |

---

## P0 — Critical Bugs (Broken Flows & Raw Infrastructure Exposure)

### 1. Raw PostgreSQL SQL & Connection Details Exposed in Blocking Error Modals
- **Where:** `Self-Service Portal` (`#selfservice`) and `Payroll` (`#payroll`)  
- **Source:** [payrollStore.js](file:///home/ubuntu/AI-Camera-Integration/resources/js/stores/payrollStore.js#L216), [payrollStore.js](file:///home/ubuntu/AI-Camera-Integration/resources/js/stores/payrollStore.js#L480)  
- **Observed:** Navigating to **Self-Service Portal** triggers `GET /api/overtime-requests` (`500`) and `GET /api/payslips` (`500`), immediately interrupting the user with a blocking SweetAlert2 modal containing raw SQL and database connection metadata:
  > **Payslips Error**  
  > `SQLSTATE[42P01]: Undefined table: 7 ERROR: relation "payslips" does not exist ... (Connection: pgsql, Host: 127.0.0.1, Port: 5432, Database: camera_hub_testing, SQL: select count(*) as "aggregate" from "payslips")`
  
  Navigating to **Payroll** produces the same blocking modal for `GET /api/payroll/runs` (`500`, missing table `payroll_runs`).
- **Impact:** Severe security information disclosure (DB engine, host, port, DB name, schema) and terrible UX — a background prefetch blocks the entire screen even on the default "My Leave Requests" tab which loaded successfully.
- **Recommendation:**
  1. Run pending migrations on the target database so `payslips`, `payroll_runs`, and `overtime_requests` exist.
  2. Disable raw exception message leakage in API responses (`APP_DEBUG=false` in deployed environments and sanitize 5xx error responses in the global exception handler).
  3. On the frontend, never dump raw `err.response?.data?.message` for `5xx` errors into blocking modals — display inline, non-blocking section error states with a Retry button for background tab prefetches.

### 2. Access Audit Logs Always Renders Empty (`0` Results) by Default
- **Where:** `Access Audit Logs` (`#logs`)  
- **Source:** [AccessLogsHistory.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/AccessLogsHistory.vue#L183-L191), [AccessLogController.php](file:///home/ubuntu/AI-Camera-Integration/app/Http/Controllers/AccessLogController.php#L20-L22)  
- **Observed:** Although the system has **65 verification records** (visible on Live Telemetry), **Access Audit Logs** displays `"No access logs matching filter criteria."` with all filters cleared.
- **Root Cause:** `AccessLogsHistory.vue` sends empty string parameters (`?search=&verify_status=&device_id=&min_similarity=`). Laravel's `ConvertEmptyStringsToNull` middleware converts `verify_status=""` into `null`. In `AccessLogController::index()`:
  ```php
  if ($request->has('verify_status') && $request->input('verify_status') !== '') {
      $query->where('verify_status', (int) $request->input('verify_status'));
  }
  ```
  Because `null !== ''` evaluates to `true`, `(int) null` becomes `0`, executing `WHERE verify_status = 0` and filtering out every valid record (`1`, `2`, `3`).
- **Recommendation:** Replace `$request->has(...) && ... !== ''` with `$request->filled('verify_status')` (and `$request->filled('person_type')`) in `AccessLogController.php`, and omit empty filter params in `AccessLogsHistory.vue`.

---

## P1 — High-Impact UX & Layout Issues

### 3. Desktop Sidebar Overflows Viewport, Cuts Off Bottom Nav & Logout, and Creates Double Scrolling
- **Where:** Global authenticated shell (`1440×900` desktop)  
- **Source:** [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L9), [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L19-L24), [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L179)  
- **Observed:** The outer wrapper uses `min-h-screen`, the main workspace column uses `h-screen overflow-y-auto`, while `<aside>` uses `lg:static` **without** `lg:h-screen`. As a result, `<aside>` stretches to `1010px` tall on a `900px` viewport, disabling `<nav>`'s internal `overflow-y-auto` (`scrollHeight === clientHeight`), slicing `"Settings & Org"` at the bottom edge, hiding the user identity/logout footer completely below the fold, and producing dual scrollbars.
- **Recommendation:** Change the outer shell wrapper to `h-screen overflow-hidden` and add `lg:h-screen` on `<aside>` so the sidebar header and user footer stay pinned while `<nav>` scrolls smoothly between them.

### 4. Cramped Sidebar Brand Header (3-Line Title Wrap on Desktop & Badge/Close Collision on Mobile)
- **Where:** Sidebar top lockup (Desktop & Mobile Drawer)  
- **Source:** [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L26-L59)  
- **Observed:**
  - Placing the wide horizontal `Pinnacle Technologies` wordmark (`h-9 w-auto`) next to `"AI Camera Hub"` + `v4.2` badge inside a `288px` sidebar squeezes `"AI / Camera / Hub"` onto **3 vertical lines**.
  - On Mobile (`375×812`), the `v4.2` badge **physically overlaps** the `✕` close button.
  - Additionally, the sidebar badge displays **`v4.2`** while [app.js](file:///home/ubuntu/AI-Camera-Integration/resources/js/app.js#L7) logs **`v1.0.2`**.
- **Recommendation:** Use the compact Pinnacle icon mark (`pinnacle-icon.svg`) beside the single-line `"AI Camera Hub"` title (or stack the wordmark above the subtitle), add `shrink-0` and proper spacing for the mobile close button, and source the version number from a single constant.

### 5. Global 6-Card Camera KPI Strip Repeats Across All 16 Modules (Severe Vertical Bloat & Context Mismatch)
- **Where:** Above `<main>` on every view (`Live Telemetry`, `Self-Service Portal`, `Attendance`, `Leave`, `Payroll`, `Settings`, etc.)  
- **Source:** [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L311-L440)  
- **Observed:**
  - Users working in **Payroll**, **Leave & Quotas**, **Work Schedules**, **Employee Self-Service**, or **Settings** always see 6 camera hardware KPI cards (`SCANS TODAY`, `STRANGERS TODAY`, `AI ALERTS`, `ACTIVE CAMERAS`, `FACE LIBRARY`, `SYNC OUTBOX`) consuming ~135px on desktop and **~400px (>50% of viewport)** on mobile.
  - Modules with their own KPIs (**Attendance Engine**, **AI Alerts**, **Visitor Management**) end up stacking **10 to 12 KPI cards** above the primary workspace.
  - **Confusing `SYNC OUTBOX` metric:** Displays a large red **`0`** (pending count) with tiny `2 failed tasks` below it — making `0` look like an error while burying the actual failure count.
- **Recommendation:** Restrict the camera telemetry KPI bar to telemetry/device views (`live`, `strangers`, `alerts`, `devices`, `sync`) or make it collapsible; on `SYNC OUTBOX`, highlight the `2` failed tasks as the primary red metric when `pending === 0 && failed > 0`.

### 6. Password Reset Modal Styles "Have a reset token?" as a Destructive Red Danger Button
- **Where:** Login page → `Forgot password?` dialog  
- **Source:** [LoginPage.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/LoginPage.vue#L376), [notify.js](file:///home/ubuntu/AI-Camera-Integration/resources/js/utils/notify.js#L24), [notify.js](file:///home/ubuntu/AI-Camera-Integration/resources/js/utils/notify.js#L56)  
- **Observed:** `"Have a reset token?"` is wired to SweetAlert2's `denyButton`, which `notify.js` unconditionally styles in bright danger crimson (`bg-rose-600`) with **no right margin**, leaving it visually glued to the indigo `"Send Reset Request"` button.
- **Recommendation:** Add a neutral secondary button style option in `notify.js` (e.g., `bg-slate-200 dark:bg-slate-700`) and apply consistent `gap-2` on `.swal2-actions` (`actions: 'gap-2'`) instead of one-sided `mr-2` on `cancelButton` only.

### 7. Audit Trail Flooded Every 60 Seconds by Automated Device Heartbeats
- **Where:** `Settings & Org` → `Audit Trail`  
- **Source:** [AuditLogViewer.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/components/settings/AuditLogViewer.vue) (and backend `Device` model audit observer)  
- **Observed:** Every single `System / Auto` `UPDATE` on `Device ID: #8` (`last_heartbeat_at`) from `127.0.0.1` writes a row every 60 seconds (`3:06:10 AM`, `3:05:10 AM`, `3:05:00 AM`, `3:04:10 AM`...), completely burying real human admin/security audit events.
- **Recommendation:** Exclude `last_heartbeat_at` updates from the security Audit Trail (or default-filter out `System / Auto` heartbeat updates with an optional toggle).

### 8. Mobile Header Collision, Broken Card Truncation & Undersized Touch Targets (`375×812`)
- **Where:** Mobile top header ([App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L181-L240)), Live Telemetry cards ([LiveTelemetry.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/LiveTelemetry.vue))  
- **Observed:**
  - On `375px` width, `"Live Telemetry"` wraps onto 2 lines and touches the Theme Switcher border.
  - Theme Switcher buttons measure **`31×24px`** on mobile; mobile close button measures **`25×36px`**; pagination/filter buttons measure **`27–30px`** tall (below WCAG 2.2 / mobile 44×44px target guidelines).
  - In `LiveTelemetry.vue`, verification cards truncate `"Marnellie PTI"` to **`"Mar..."`** while `"Captured: Dec 26, / 2026, 08:13:57 / PM"` wraps across 3 jagged lines and the `Reverb Connected` pill wraps onto 2 lines.
- **Recommendation:** Move Theme Switcher into the mobile drawer or profile menu below `sm:` (or collapse it into a single 36×36px cycling icon button on `<640px`), add `truncate min-w-0` on the mobile header title, and stack the `ALLOWED` status badge cleanly above/below the person name on mobile cards.

### 9. Production Login Exposes One-Click Admin "Quick Fill Roles" & Hardcoded Password
- **Where:** Login screen (`https://camera-dev.8gategames.com/`)  
- **Source:** [LoginPage.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/LoginPage.vue#L139-L176)  
- **Observed:** The `QUICK FILL ROLES` panel (`pw: password` + Super Admin / HR Manager / Security / Receptionist buttons) renders unconditionally in production Vite builds (`MODE: production`).
- **Recommendation:** Gate the Quick Fill panel behind an explicit opt-in build flag (e.g., `import.meta.env.VITE_ENABLE_DEMO_LOGIN === 'true'`) so it never ships to real production deployments unintentionally.

---

## P2 — Module-Specific UX, Layout & Consistency Issues

### 10. Hard-Clipped Category Filter Strip on AI Alerts (`Fall...`)
- **Where:** `AI Alerts & Alarms` (`#alerts`)  
- **Source:** [DeviceAlertsCenter.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/DeviceAlertsCenter.vue#L567)  
- **Observed:** At `1440px`, the horizontal category filter row clips **`Falling Objects`** mid-word (`Fall...`) at the right container edge with no gradient fade mask, scrollbar hint, or wrap behavior. Users cannot tell additional filters exist off-screen.
- **Recommendation:** Either wrap category pills cleanly (`flex-wrap`) or add subtle horizontal scroll chevron buttons / right-edge fade indicators.

### 11. Duplicate & Ambiguous Column Headers + Stale Copy on Sync Outbox Queue
- **Where:** `Sync Outbox Queue` (`#sync`)  
- **Source:** [SyncTasksMonitor.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/SyncTasksMonitor.vue#L6), [SyncTasksMonitor.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/SyncTasksMonitor.vue#L34-L38)  
- **Observed:**
  - Both column 4 (`ADD`/`EDIT`/`DELETE`) and column 8 (`Retry` button) share the exact same header label **`ACTION`**.
  - Subtitle references **`"LAN edge cameras"`**, contradicting the Pure WAN MQTT architecture.
  - Failed rows show raw device error strings (`Camera error 464: get pic feature fail`) without operator guidance (e.g., *"Face image quality too low — upload a clearer front-facing photo before retrying"*) and lack a **"Retry All Failed"** bulk action.
- **Recommendation:** Rename column 4 to `OPERATION` and column 8 to `ACTIONS`, update copy to `WAN MQTT edge cameras`, map common hardware error codes to human-readable remediation tips, and add a `Retry All Failed` button.

### 12. Camera Devices Card Crowding, Double Icon & Modal Hygiene
- **Where:** `Camera Devices` (`#devices`)  
- **Source:** [DeviceManager.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/DeviceManager.vue#L38), [DeviceManager.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/DeviceManager.vue#L215)  
- **Observed:**
  - `Live Camera Preview` button renders **two camera icons side by side** (SVG video icon + `🎥` emoji).
  - `Stream Endpoint` truncates the port (`192.168.2.216:...`) inside the narrow 1/3 card.
  - Grammatical bug: `Select All (1 Cameras)` for singular device counts.
  - 5-button action bar (`Check`, `Import`, `Audit`, `Backfill`, `Config`) uses cryptic 1-word labels without explanatory tooltips.
  - `Register AI Camera Device` modal prefills hardcoded `ai-camera.philyra.cloud` and `admin`/`admin`, lacks `autocomplete` on the password input (triggering Chromium DOM console warning), and does not move keyboard focus inside the dialog when opened.
- **Recommendation:** Remove the duplicate `🎥` emoji, show full stream endpoint on a dedicated line, pluralize `Camera`/`Cameras`, add descriptive tooltips (or a clean dropdown for secondary actions), clear hardcoded defaults in Register Camera, add `autocomplete="off"` / `new-password`, and focus the first input on modal open.

### 13. Visitor Management Crams Primary CTAs Inside a 1/5th KPI Card
- **Where:** `Visitor Management` (`#visitors`)  
- **Source:** [VisitorDashboard.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/components/visitors/VisitorDashboard.vue#L53)  
- **Observed:** The primary actions (`Check-In` and `Pre-Reg`) are squeezed into the 5th column (`EXPRESS DESK`) of the KPI row, forcing `Check- / In` to wrap across two lines.
- **Recommendation:** Move `Check In Visitor` and `Pre-Register` into the module header bar (consistent with `Camera Devices` and `Employee Directory`) and let the 4 KPI cards span evenly (`grid-cols-4`).

### 14. Inconsistent Tab Bars, Awkward Wrapping & 4-Level Navigation Depth
- **Where:** `Work Schedules` ([ScheduleHub.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/components/schedules/ScheduleHub.vue#L76)), `Settings & Org` ([SettingsHub.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/components/settings/SettingsHub.vue#L114)), `System Parameters` ([SystemSettings.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/components/settings/SystemSettings.vue#L2)), `Employee Directory`, `Payroll`, `Leave & Quotas`  
- **Observed:**
  - **4 incompatible tab bar styles** exist across modules: underline tabs (`Self-Service`, `Leave`), pill tabs embedded in header (`Attendance`, `Work Schedules`, `Settings`), standalone floating pill bar (`Payroll`), and indigo segmented toggles (`Stranger Snaps`, `AI Alerts`).
  - `Work Schedules` wraps just 3 tabs (`Shift Definitions`, `Roster Assignments`, `Holiday Calendar`) into an uneven 2-row pill box even at `1440px`.
  - `Settings & Org` stacks **4 navigation/header layers** (top banner → 6 global KPIs → 2-row wrapped 7-tab bar → sub-header → 4 secondary tabs), and `SystemSettings.vue` constrains its width to `max-w-5xl`, leaving a mismatched right gutter compared to the full-width card above it.
  - On `Employee Directory`, `Enroll Employee` wraps awkwardly onto a left-aligned second line beneath `Table/Grid`, `Export CSV`, `Import`, and active `Table` is dark-on-dark with minimal visual distinction.
- **Recommendation:** Standardize on one shared `<ModuleTabs>` component across all hubs, remove `max-w-5xl` width mismatch in `SystemSettings.vue`, and avoid embedding >3 tabs inside a flex-between header card (place full-width tab bars directly below the header).

### 15. Cross-Module Inconsistencies & UX Polish
- **Inconsistent `NO MASK` Badge & Face Occlusion:** On `Live Telemetry`, `NO MASK` is a bright yellow pill covering the person's chin/mouth; on `Stranger Snaps`, `NO MASK` is a crimson red pill in the top-left corner. Move the mask indicator into the metadata row so faces are unobstructed and unify its color token.
- **Duplicate Camera Info & Copy Mismatch on Stranger Snaps:** Cards repeat `Camera 1026230` and `ID: 1026230` side by side; header promises `"1-click biometric personnel enrollment"`, while cards only expose `Inspect` and `Check In as Visitor`.
- **Mental Model Gap (`Employee Directory: 0` vs `Personnel & Faces: 31`):** New admins see 31 enrolled people in `Personnel & Faces` but `0` in `Employee Directory` without guidance explaining how biometric personnel link to HR employee records (and `Personnel & Faces` repeats an `Add as Employee` button on every single row instead of offering a clean bulk action).
- **Developer Jargon in HR Views:** `Attendance Engine` displays `Channel: attendance` in monospace on the Live Clock-In card ([AttendanceDashboard.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/components/attendance/AttendanceDashboard.vue#L55)).
- **Low-Contrast Purple `➕` Emoji on Purple Primary Buttons:** Across `Self-Service Portal`, `Camera Devices`, `Leave & Quotas`, `Employee Directory`, `Work Schedules`, `Personnel & Faces`, `Payroll`, and `Settings`, the `➕` emoji renders as a dark purple/indigo glyph on `bg-indigo-600`, making the icon nearly invisible. Replace emojis with white Lucide icons (`Plus` from `lucide-vue-next`, already installed in `package.json`).
- **Date Format Inconsistency:** `Live Telemetry` & `Sync Outbox` format dates as `Dec 26, 2026, 08:13:57 PM`, whereas `Audit Trail` uses `12/27/2026, 3:06:10 AM`.
- **Duplicate Boot Network Requests:** Immediately after login, `GET /api/notifications` fires **twice** and `GET /api/access-logs` fires **twice** (`per_page=25` and `page=1&per_page=10`).
- **Dead-End Empty States:** `Leave Balances & Entitlements` says `"No leave balance quotas assigned yet."` with no button/link to jump to the `Leave Types & Allocations` tab.

---

## Accessibility (WCAG 2.1 AA) Audit Findings

| Severity | Finding | Location | Measured / Details |
| :--- | :--- | :--- | :--- |
| **High** | **Light-mode contrast failure (`2.63:1 < 4.5:1`)** | [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L46-L70) | All 4 sidebar section headings (`Real-Time Telemetry`, `Workforce & Attendance`, etc.) and subtitle use `text-slate-400` on white (`10px`). Switch to `text-slate-500` (`4.76:1`) or `text-slate-600`. |
| **High** | **Light-mode KPI sub-label contrast (`3.65:1 < 4.5:1`)** | [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L350) | `0 allowed passes` uses `text-emerald-600` (`10px`) on white. Switch to `text-emerald-700`. |
| **High** | **Unlabeled icon-only Sign Out button** | [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L168-L174) | Sidebar `🚪` logout button has `title="Sign Out"` only (no `aria-label`, no `aria-hidden="true"` on emoji). Screen readers read `"door button"`. |
| **High** | **Missing `alt` attributes on images** | [PersonnelManager.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/PersonnelManager.vue), [AccessLogsHistory.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/AccessLogsHistory.vue#L82) | 15 personnel table avatars and access log snapshot thumbnails have no `alt` attribute. |
| **Medium** | **Missing `<main>` landmark & `<h1>` on Login** | [LoginPage.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/LoginPage.vue#L1-L15) | Unauthenticated login page lacks a `<main>` landmark and starts heading hierarchy at `<h2>`. |
| **Medium** | **Missing `aria-current="page"` on active sidebar nav** | [App.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/App.vue#L74-L85) | Active navigation buttons rely solely on visual indigo background color without `aria-current="page"`. |
| **Medium** | **Modal focus not moved on open** | [DeviceManager.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/DeviceManager.vue) | Opening `Register AI Camera Device` leaves keyboard focus on the trigger button behind the modal backdrop. |
| **Low** | **Small input font (`12px`) on Login** | [LoginPage.vue](file:///home/ubuntu/AI-Camera-Integration/resources/js/views/LoginPage.vue#L54-L74) | `text-xs` (`12px`) inputs trigger automatic viewport zoom on iOS Safari; use `text-sm` (`14px`) or `text-base` (`16px` on mobile). |

---

## Prioritized Remediation Roadmap

1. **Immediate (P0 — Stability & Security):**
   - Run missing migrations (`payslips`, `payroll_runs`, `overtime_requests`), disable raw SQL error exposure in JSON responses, and sanitize 5xx error handling in `payrollStore.js`.
   - Fix `$request->filled('verify_status')` in `AccessLogController.php` so Access Audit Logs display records immediately.
2. **Short-Term (P1 — Core Shell, Mobile & Trust):**
   - Pin desktop sidebar height (`h-screen overflow-hidden` shell + `lg:h-screen` `<aside>`) and redesign the sidebar brand lockup (`pinnacle-icon.svg` + single-line title + version alignment).
   - Scope the 6-card global KPI bar to telemetry views and surface failed sync count prominently.
   - Fix `notify.js` `denyButton` color/spacing (so `"Have a reset token?"` isn't red) and gate `LoginPage.vue` Quick Fill Roles behind an env flag.
   - Filter automated 60-second device heartbeats out of `Audit Trail`.
   - Fix mobile header spacing, tap target sizes (`≥36–44px`), and Live Telemetry mobile card layout.
3. **Medium-Term (P2 — Design System & Accessibility):**
   - Replace OS emojis across buttons/nav with `lucide-vue-next` icons (eliminating invisible purple `➕`, double `🎥 🎥`, and informal `🙈`).
   - Unify tab bars across hubs into one reusable component; fix clipped `AI Alerts` pill strip, `Work Schedules` wrapping, `Visitor` Express Desk placement, and `SystemSettings` width.
   - Resolve all Light-mode WCAG AA contrast issues (`text-slate-400` → `text-slate-500/600`, `text-emerald-600` → `text-emerald-700`), add missing `alt`, `aria-label`, `aria-current="page"`, and Login `<main>`/`<h1>`.
