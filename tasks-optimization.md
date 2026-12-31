# Frontend UI/UX & Accessibility Optimization Roadmap (`tasks-optimization.md`)

This optimization roadmap documents all audit findings, UX friction points, accessibility (WCAG 2.1 AA) violations, responsive design defects, and missing interactive states identified across the **Intelligent AI Camera Hub** frontend application (`resources/js`).

---

## 📋 Optimization Backlog & Action Items

### 1. Global App Shell & Navigation
- [x] **APP-01 (a11y):** Add proper ARIA attributes to mobile drawer trigger and close buttons (`aria-expanded`, `aria-label="Open navigation menu"`, `aria-controls="sidebar-nav"`) in `resources/js/App.vue`.
- [x] **APP-02 (a11y):** Add accessible roles and keyboard navigation (`role="menu"`, `role="menuitem"`, `aria-expanded`, Escape key handler, click-outside dismissal) to User Profile Menu in `resources/js/App.vue`.
- [x] **APP-03 (Interaction):** Implement skeleton pulse cards for KPI Summary Metric cards while telemetry statistics are being fetched from the backend API in `resources/js/App.vue`.
- [x] **APP-04 (a11y):** Refactor `NotificationBell.vue` interactive dropdown button (`aria-haspopup="dialog"`, `aria-expanded`, dynamic `aria-label`) and convert notification items from raw clickable `<div>` elements into accessible `<button>` with keyboard trigger support (`Enter` / `Space`).
- [x] **APP-05 (Visual Polish):** Wrap `animate-bounce` on notification badge in `motion-reduce:animate-none` override to prevent vestibular motion sickness for sensitive users in `resources/js/components/notifications/NotificationBell.vue`.

### 2. Authentication & Sign-In (`LoginPage.vue`)
- [x] **AUTH-01 (a11y):** Add `role="alert"` and `aria-live="assertive"` to the login error banner in `resources/js/views/LoginPage.vue` so screen readers immediately announce authentication failures.
- [x] **AUTH-02 (a11y):** Add explicit `aria-label="Dismiss error"` and visible focus rings to error dismissal button in `resources/js/views/LoginPage.vue`.
- [x] **AUTH-03 (a11y):** Add explicit `aria-label` to the password visibility toggle button (`"Show password"` / `"Hide password"`) and update `aria-pressed` state in `resources/js/views/LoginPage.vue`.
- [x] **AUTH-04 (Interaction):** Add inline field validation feedback and preserve focus management on failed submissions in `resources/js/views/LoginPage.vue`.

### 3. Live Telemetry Stream (`LiveTelemetry.vue`)
- [x] **TEL-01 (a11y):** Replace custom clickable thumbnail `<div>` with semantic `<button>` with descriptive `aria-label` in `resources/js/views/LiveTelemetry.vue`.
- [x] **TEL-02 (a11y & Performance):** Replace single-spinner loading state with a responsive skeleton grid matching the card dimensions to eliminate Cumulative Layout Shift (CLS) in `resources/js/views/LiveTelemetry.vue`.
- [x] **TEL-03 (a11y):** Add accessible labels (`aria-label`) to stream filters, per-page dropdown, and icon-only refresh button in `resources/js/views/LiveTelemetry.vue`.
- [x] **TEL-04 (a11y):** Convert Image Inspection Modal into a WCAG-compliant dialog (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape key handling, and background inert/focus trap) in `resources/js/views/LiveTelemetry.vue`.
- [x] **TEL-05 (a11y):** Add `role="switch"` and `aria-checked` to the audio alert toggle button in `resources/js/views/LiveTelemetry.vue`.

### 4. Edge Device & Fleet Manager (`DeviceManager.vue`)
- [x] **DEV-01 (a11y):** Associate all `<label>` tags with input/select controls via explicit `for` and `id` attributes in `resources/js/views/DeviceManager.vue`.
- [x] **DEV-02 (a11y):** Add distinct `aria-label` tags to icon-only action buttons (Edit, Delete) incorporating the specific camera name in `resources/js/views/DeviceManager.vue`.
- [x] **DEV-03 (Responsive & UX):** Refactor secondary action buttons grid to a responsive flex-wrap layout to prevent text truncation and ensure minimum 44x44px touch targets in `resources/js/views/DeviceManager.vue`.
- [x] **DEV-04 (a11y):** Refactor modal tab navigation with ARIA tabs pattern (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`) in `resources/js/views/DeviceManager.vue`.
- [x] **DEV-05 (a11y):** Add modal dialog semantics (`role="dialog"`, `aria-modal="true"`, focus trap, Escape listener) and descriptive close button label to the camera configuration modal in `resources/js/views/DeviceManager.vue`.

### 5. Personnel & Face Library (`PersonnelManager.vue`)
- [x] **PERS-01 (a11y):** Add explicit `aria-label` or `<label>` tags to search input and filter dropdowns in `resources/js/views/PersonnelManager.vue`.
- [x] **PERS-02 (a11y):** Add `scope="col"` to all table header cells (`<th>`) and contextual accessible names to action buttons (Edit, Delete, Sync) in `resources/js/views/PersonnelManager.vue`.
- [x] **PERS-03 (Interaction & CLS):** Replace single loading cell with 5 animated skeleton table rows to eliminate jarring table layout shifts in `resources/js/views/PersonnelManager.vue`.
- [x] **PERS-04 (a11y):** Associate form labels with inputs (`for` / `id`) and add accessible label to the file input in `resources/js/views/PersonnelManager.vue`.
- [x] **PERS-05 (Interaction):** Add loading spinner to submit button during photo Base64 encoding and MQTT queue dispatch in `resources/js/views/PersonnelManager.vue`.

### 6. Workforce Directory & Profiles (`EmployeeDirectory.vue` & `EmployeeFormModal.vue`)
- [x] **EMP-01 (a11y):** Add `role="group"` and `aria-pressed` states to the Table vs Grid view mode toggle buttons in `resources/js/components/employees/EmployeeDirectory.vue`.
- [x] **EMP-02 (a11y):** Replace emoji-only action buttons (View Profile, Edit, Assign Shift) with accessible icon buttons featuring explicit `aria-label` in `resources/js/components/employees/EmployeeDirectory.vue`.
- [x] **EMP-03 (a11y & Forms):** Wrap all input fields in `resources/js/components/employees/EmployeeFormModal.vue` with properly mapped `id` and `for` associations and add `aria-required="true"`.
- [x] **EMP-04 (Interaction):** Convert modal wrapper into semantic `<form>` submission so pressing `Enter` submits the form cleanly rather than requiring an explicit mouse click in `resources/js/components/employees/EmployeeFormModal.vue`.
- [x] **EMP-05 (a11y):** Add dialog semantics (`role="dialog"`, `aria-modal="true"`, focus trapping, Escape listener) and accessible label to the webcam capture interface in `resources/js/components/employees/EmployeeFormModal.vue`.

### 7. Visitor Management & Kiosk Check-In (`VisitorCheckInWizard.vue`)
- [x] **VIS-01 (a11y):** Implement semantic step progress indicators (`aria-current="step"`, `role="progressbar"` or numbered breadcrumb list) and announce step transitions via `aria-live="polite"` in `resources/js/components/visitors/VisitorCheckInWizard.vue`.
- [x] **VIS-02 (Interaction):** Add step-by-step form validation to prevent advancing from Step 1 to Step 2/3 when required visitor fields (e.g. First Name) are empty in `resources/js/components/visitors/VisitorCheckInWizard.vue`.
- [x] **VIS-03 (a11y):** Bind all form labels with inputs via `for` and `id` across all three wizard steps in `resources/js/components/visitors/VisitorCheckInWizard.vue`.
- [x] **VIS-04 (Interaction):** Add an accessible SVG spinner and announce status via `aria-live` during async visitor camera provisioning in `resources/js/components/visitors/VisitorCheckInWizard.vue`.

### 8. Live Video Preview & WebRTC/WSS Player (`CameraLivePreviewModal.vue`)
- [x] **CAM-01 (Responsive):** Redesign modal header layout with responsive flex wrap or compact menu on mobile viewports (<640px) to prevent player controls overflow in `resources/js/components/CameraLivePreviewModal.vue`.
- [x] **CAM-02 (a11y):** Add explicit `aria-label` to fullscreen toggle and close buttons in `resources/js/components/CameraLivePreviewModal.vue`.
- [x] **CAM-03 (a11y):** Add `role="group"` and `aria-pressed` to 1080P Main / 720P Sub stream quality switcher buttons in `resources/js/components/CameraLivePreviewModal.vue`.
- [x] **CAM-04 (a11y):** Implement focus trap and Escape key listener on video preview dialog in `resources/js/components/CameraLivePreviewModal.vue`.

### 9. Attendance Stream & Manual Entry (`AttendanceDashboard.vue` & `ManualAttendanceEntry.vue`)
- [x] **ATT-01 (a11y):** Add `aria-live="polite"` and `aria-relevant="additions"` to the Live Attendance Clock-In Stream container so assistive technology announces incoming biometric clock-ins in `resources/js/components/attendance/AttendanceDashboard.vue`.
- [x] **ATT-02 (UX & a11y):** Replace native browser `window.confirm()` with an accessible confirmation dialog component for "Finalize Today's Attendance" in `resources/js/components/attendance/AttendanceDashboard.vue`.
- [x] **ATT-03 (a11y):** Bind all form labels to inputs with `for` / `id` and provide dialog accessibility in `resources/js/components/attendance/ManualAttendanceEntry.vue`.

### 10. Reports & Payroll Export (`PayrollExportModal.vue`)
- [x] **REP-01 (Interaction):** Add an asynchronous loading state with button disabling and spinner during CSV/JSON export generation in `resources/js/components/reports/PayrollExportModal.vue`.
- [x] **REP-02 (a11y):** Wrap export format radio buttons in a semantic `<fieldset>` with `<legend>` for screen reader group context in `resources/js/components/reports/PayrollExportModal.vue`.
- [x] **REP-03 (a11y):** Add `for` and `id` to Payroll Month and Year select inputs in `resources/js/components/reports/PayrollExportModal.vue`.

---

### 11. Stranger Snapshot Monitor (`StrangerSnapsMonitor.vue`)
- [x] **STR-01 (a11y):** Associate filter labels (`Camera Device`, `From Date`, `To Date`) with form controls using explicit `for` and `id` attributes in `resources/js/views/StrangerSnapsMonitor.vue:61-96`. `[ARCHIVED · Jules 11004211380295526672]`
- [x] **STR-02 (a11y & Semantics):** Replace interactive `<div>` containers in the live incoming stream carousel (`line 127`), card grid (`line 168`), and table rows (`line 252`) with semantic `<button>` elements, or equip them with `role="button"`, `tabindex="0"`, descriptive `aria-label`, and `@keydown.enter` handlers. `[ARCHIVED · Jules 11004211380295526672]`
- [x] **STR-03 (CLS & States):** Replace plain text loading placeholders (`"Loading stranger snapshots..."` lines 151, 243) with an 8-card skeleton grid and 5 animated skeleton table rows to prevent Cumulative Layout Shift (CLS). `[ARCHIVED · Jules 11004211380295526672]`
- [x] **STR-04 (a11y):** Upgrade Image Inspection Modal and Enroll Stranger Modal (`lines 320, 392`) to fully compliant dialogs (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`, `@keydown.escape`, and descriptive close button `aria-label="Close dialog"`). `[ARCHIVED · Jules 11004211380295526672]`
- [x] **STR-05 (Forms & a11y):** Bind all inputs in the stranger enrollment modal (`lines 448-520`) with associated `<label for="...">` and `<input id="...">` attributes and add `aria-required="true"`. `[ARCHIVED · Jules 11004211380295526672]`

### 12. AI Safety & Security Alerts Center (`DeviceAlertsCenter.vue`)
- [x] **ALT-01 (a11y):** Associate severity, status, and camera filter labels with select elements via explicit `for` and `id` attributes in `resources/js/views/DeviceAlertsCenter.vue:100-140`. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **ALT-02 (a11y):** Convert interactive incident card media containers (`line 178`) and table thumbnails/titles (`lines 292, 296`) to keyboard-accessible `<button>` triggers with descriptive `aria-label="Inspect incident for [Title]"`. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **ALT-03 (a11y):** Add `scope="col"` to all table header `<th>` cells in `resources/js/views/DeviceAlertsCenter.vue:265-271`. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **ALT-04 (CLS & States):** Replace single text row (`"Loading alerts..."` line 276) with 5 animated skeleton table rows matching the 7-column layout. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **ALT-05 (a11y):** Upgrade Incident Detail Modal (`line 369`) with `role="dialog"`, `aria-modal="true"`, `aria-labelledby="incident-modal-title"`, Escape key dismiss, and an accessible close button name. `[ARCHIVED · Jules 9134677463384687766]`

### 13. Access Telemetry & Audit Logs History (`AccessLogsHistory.vue`)
- [x] **LOG-01 (a11y):** Add explicit `aria-label` or `<label>` tags to search, status, camera, and minimum match percentage filter inputs in `resources/js/views/AccessLogsHistory.vue:21-50`. `[ARCHIVED · Jules 11004211380295526672]`
- [x] **LOG-02 (a11y):** Add `scope="col"` to all table header `<th>` elements in `resources/js/views/AccessLogsHistory.vue:58-64`. `[ARCHIVED · Jules 11004211380295526672]`
- [x] **LOG-03 (CLS & States):** Replace single cell loading text (`line 69`) with 6 animated skeleton rows matching table geometry. `[ARCHIVED · Jules 11004211380295526672]`
- [x] **LOG-04 (a11y):** Convert thumbnail preview `<div>` (`line 76`) to a semantic `<button>` with descriptive `aria-label` and keyboard interaction. `[ARCHIVED · Jules 11004211380295526672]`
- [x] **LOG-05 (a11y):** Upgrade Snapshot Inspection Modal (`line 121`) with `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape listener, and accessible close button. `[ARCHIVED · Jules 11004211380295526672]`

### 14. Edge Device Sync Outbox Queue (`SyncTasksMonitor.vue`)
- [x] **SYN-01 (a11y):** Add explicit `aria-label="Filter sync tasks by status"` or visible `<label>` to status dropdown in `resources/js/views/SyncTasksMonitor.vue:15`. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **SYN-02 (a11y):** Add `scope="col"` to all table header `<th>` elements in `resources/js/views/SyncTasksMonitor.vue:30-37`. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **SYN-03 (CLS & States):** Replace plain text loader (`line 42`) with animated skeleton table rows. `[ARCHIVED · Jules 9134677463384687766]`
- [x] **SYN-04 (Interaction & a11y):** Add contextual `aria-label="Retry sync task #[ID] for [Name]"` and disabled/loading spinner state (`retryingId === task.id`) to task retry buttons in `resources/js/views/SyncTasksMonitor.vue:68-72`. `[ARCHIVED · Jules 9134677463384687766]`

### 15. Hardware Diagnostics & Historical Backfill Modals (`HistoricalBackfillModal.vue` & `DeviceAuditModal.vue`)
- [x] **AUD-01 (a11y):** Convert `HistoricalBackfillModal.vue:2` and `DeviceAuditModal.vue:2` outer containers into semantic dialogs (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`, `@keydown.escape`, and close button `aria-label`). `[ARCHIVED · Jules 13893614969077389184]`
- [x] **AUD-02 (a11y):** Bind all form labels in `HistoricalBackfillModal.vue:29-138` with target controls using `for` and `id` attributes. `[ARCHIVED · Jules 13893614969077389184]`
- [x] **AUD-03 (a11y):** Implement `role="radiogroup"` and `role="radio"` with `aria-checked` on the log type segmented buttons in `HistoricalBackfillModal.vue:44-69`. `[ARCHIVED · Jules 13893614969077389184]`
- [x] **AUD-04 (a11y):** Implement ARIA tabs pattern (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`) for sub-tabs in `DeviceAuditModal.vue:29-51`. `[ARCHIVED · Jules 13893614969077389184]`
- [x] **AUD-05 (a11y):** Add `scope="col"` to roster table header cells in `DeviceAuditModal.vue:136-140` and provide explicit `aria-label`s on search and status filters. `[ARCHIVED · Jules 13893614969077389184]`

### 16. Workforce Leave & Quota Management (`LeaveHub.vue`, `LeaveRequestForm.vue`, `LeaveApprovalQueue.vue`, `LeaveBalanceWidget.vue`)
- [x] **LVE-01 (a11y & Forms):** Wrap `LeaveRequestForm.vue:2-10` in accessible dialog attributes (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape key handling) and bind all form inputs with explicit `<label for="...">` and `<input id="...">` attributes. `[ARCHIVED · Jules 10038488321736153251]`
- [x] **LVE-02 (Interaction):** Replace emoji spinner `⏳` with an accessible SVG spinner during active submission in `LeaveRequestForm.vue:52`. `[ARCHIVED · Jules 10038488321736153251]`
- [x] **LVE-03 (a11y):** Add `aria-label` to filter dropdowns and `scope="col"` to table header cells in `LeaveApprovalQueue.vue:5-17, 30-36`. `[ARCHIVED · Jules 10038488321736153251]`
- [x] **LVE-04 (Interaction & a11y):** Add contextual `aria-label`s and loading/disabled states to Approve and Reject buttons during async API mutations in `LeaveApprovalQueue.vue:72-77`. `[ARCHIVED · Jules 10038488321736153251]`
- [x] **LVE-05 (a11y & CLS):** Add `role="progressbar"`, `aria-valuenow`, `aria-valuemin="0"`, `aria-valuemax`, and accessible name to the visual quota meter in `LeaveBalanceWidget.vue:21-23`, and provide skeleton cards during async balance queries. `[ARCHIVED · Jules 10038488321736153251]`

### 17. Shift & Schedule Management (`ShiftManager.vue`, `ShiftAssignment.vue`, `HolidayCalendar.vue`)
- [x] **SCH-01 (Zero-State & a11y):** Add an empty-state illustration/card when `store.shifts` has no records, and add contextual `aria-label`s to shift Edit/Delete buttons in `resources/js/components/schedules/ShiftManager.vue`. `[JULES: AWAITING FEEDBACK · 3874137239943605297]`
- [x] **SCH-02 (a11y & Forms):** Wrap Shift modal (`ShiftManager.vue:109`) in dialog semantics, associate all labels with inputs via `for` and `id`, and enclose in semantic `<form @submit.prevent>`. `[JULES: AWAITING FEEDBACK · 3874137239943605297]`
- [x] **SCH-03 (a11y):** Replace clickable `<div>` shift selection cards in `ShiftAssignment.vue:26-41` with accessible radio group elements (`role="radiogroup"`, `role="radio"`, `aria-checked`, keyboard arrow navigation). `[JULES: AWAITING FEEDBACK · 3874137239943605297]`
- [x] **SCH-04 (a11y):** Add `role="group"` and `aria-pressed="form.assigned_days.includes(day.id)"` to assigned working days toggle buttons in `ShiftAssignment.vue:153-163`. `[JULES: AWAITING FEEDBACK · 3874137239943605297]`
- [x] **SCH-05 (a11y):** Add accessible labels (`aria-label="Previous month"`, `aria-label="Next month"`) to month navigation buttons, and convert clickable holiday chips (`HolidayCalendar.vue:121-131`) into accessible `<button>` triggers. `[JULES: AWAITING FEEDBACK · 3874137239943605297]`

### 18. Visitor & Watchlist Management (`VisitorDashboard.vue`, `VisitorBadge.vue`, `WatchlistManager.vue`)
- [x] **VIS-05 (a11y & UX):** Replace native browser `window.confirm()` in `VisitorDashboard.vue:130` and `WatchlistManager.vue:64` with accessible confirmation modal dialogs. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **VIS-06 (a11y):** Add `aria-label` to visit filter select and refresh button, and add `scope="col"` to table header cells in `VisitorDashboard.vue:37-60`. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **VIS-07 (a11y):** Add contextual `aria-label`s to "Pass", "Check Out", and "Check In" action buttons in `VisitorDashboard.vue:87-95`. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **VIS-08 (a11y):** Upgrade `VisitorBadge.vue:2-7` modal with `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape listener, and accessible close button name. `[ARCHIVED · Jules 13610617331227140394]`

### 19. Organization & System Settings (`DepartmentManager.vue`, `SystemSettings.vue`, `AuditLogViewer.vue`)
- [x] **SET-01 (a11y):** Implement ARIA tabs pattern (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`) on navigation bars in `DepartmentManager.vue:38-51`. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **SET-02 (a11y & Forms):** Ensure all Department, Designation, and Location modals in `DepartmentManager.vue` include `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape listeners, and explicit `for` / `id` label mappings. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **SET-03 (a11y):** Add `role="switch"`, `aria-checked`, and explicit `aria-label`s to custom toggle switches in `resources/js/components/settings/SystemSettings.vue:45-56, 128-136`. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **SET-04 (a11y):** Associate number inputs in `SystemSettings.vue:60-91` with `<label for="...">` and `<input id="...">` attributes. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **SET-05 (a11y):** Add explicit `aria-label` or `<label>` tags to search and filter dropdowns in `AuditLogViewer.vue:6-34`. `[ARCHIVED · Jules 13610617331227140394]`
- [x] **SET-06 (a11y):** Upgrade Change Diff modal (`AuditLogViewer.vue:121-129`) with dialog semantics, Escape key listener, and accessible close button name. `[ARCHIVED · Jules 13610617331227140394]`

### 20. Attendance Reports & Analytics (`AttendanceReports.vue`)
- [x] **REP-04 (a11y & Forms):** Associate all filter labels (`Report Period`, `Date`, `Month`, `Year`, `Department`) with select/input elements using explicit `for` and `id` attributes in `resources/js/components/reports/AttendanceReports.vue:7-41`.
- [x] **REP-05 (CLS & States):** Replace plain text loading placeholder (`line 61`) with an 8-column animated skeleton table, and replace raw emoji `⚡` with an accessible SVG spinner during async report generation in `resources/js/components/reports/AttendanceReports.vue:45-66`.
- [x] **REP-06 (Interaction):** Add disabled and loading state feedback to the "Export CSV" button to prevent duplicate triggers during file generation in `resources/js/components/reports/AttendanceReports.vue:48-50`.

### 21. Daily Attendance Roster & Overrides (`DailyAttendanceRoster.vue`)
- [x] **ROST-01 (a11y & UX):** Replace native browser `window.confirm()` in `DailyAttendanceRoster.vue:184` with accessible confirmation modal dialog (`notify.confirm()`).
- [x] **ROST-02 (a11y):** Add explicit `aria-label`s to date input, department filter, status filter, search box, and refresh button in `resources/js/components/attendance/DailyAttendanceRoster.vue:6-42`.
- [x] **ROST-03 (a11y):** Add `scope="col"` to all table header `<th>` cells in `resources/js/components/attendance/DailyAttendanceRoster.vue:52-60`.
- [x] **ROST-04 (CLS & States):** Replace single-cell text loader (`line 64`) with 5 animated skeleton table rows matching table column dimensions in `resources/js/components/attendance/DailyAttendanceRoster.vue:63-65`.
- [x] **ROST-05 (a11y & Forms):** Upgrade Status Override Modal (`lines 121-149`) to a compliant dialog (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape key handling, and `<label for="...">` mappings).

### 22. Employee Attendance Calendar (`EmployeeAttendanceCalendar.vue`)
- [x] **CAL-01 (a11y):** Convert modal wrapper (`lines 2-14`) into a semantic dialog (`role="dialog"`, `aria-modal="true"`, `aria-labelledby="calendar-modal-title"`, `@keydown.escape="close"`, and close button `aria-label="Close dialog"`).
- [x] **CAL-02 (a11y):** Add descriptive `aria-label="Previous month"` and `aria-label="Next month"` to calendar navigation buttons in `resources/js/components/attendance/EmployeeAttendanceCalendar.vue:18-20`.
- [x] **CAL-03 (a11y & CLS):** Implement accessible calendar grid announcements (`role="grid"`, descriptive `aria-label` with date and status for day cells) and skeleton loading state during async month queries in `resources/js/components/attendance/EmployeeAttendanceCalendar.vue:47-62`.

### 23. Workforce Directory & Shift Modals (`EmployeeDirectory.vue`)
- [x] **EMP-06 (a11y & UX):** Replace native `window.confirm()` on employee deletion in `EmployeeDirectory.vue:606` with accessible confirmation modal (`notify.confirm()`).
- [x] **EMP-07 (CLS & States):** Replace single spinning emoji `⏳` loader (`lines 166-169`) with mode-specific skeleton loaders (skeleton table for table mode, skeleton cards for grid mode) in `resources/js/components/employees/EmployeeDirectory.vue`.
- [x] **EMP-08 (a11y & Forms):** Upgrade Assign Shift Modal (`lines 434-490`) and CSV Bulk Import Modal (`lines 493-525`) to compliant dialogs with `role="dialog"`, `aria-modal="true"`, Escape listeners, and explicit label associations.

### 24. Attendance Dashboard & Sub-Hub Navigation (`AttendanceDashboard.vue` & Sub-Hubs)
- [x] **DASH-01 (Interaction & CLS):** Add skeleton pulse loader to KPI metric cards in `AttendanceDashboard.vue:4-35` during async summary query to eliminate layout shifts.
- [x] **DASH-02 (Visual Polish & a11y):** Add `motion-reduce:animate-none` override to the live attendance stream pulsating indicator in `AttendanceDashboard.vue:43` and alert ping in `App.vue:391`.
- [x] **HUB-01 (a11y & Responsive):** Implement ARIA tabs pattern (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`, `role="tabpanel"`) and responsive flex wrapping on sub-hub navigation bars across `AttendanceHub.vue`, `ScheduleHub.vue`, `VisitorHub.vue`, and `SettingsHub.vue`.
- [x] **LVE-06 (Interaction):** Add loading skeleton state to `LeaveCalendarView.vue:10` during `leaveStore.loading` to prevent premature "No approved leaves" flash.

### 25. Employee Self-Service Portal (`SelfServicePortal.vue`)
- [x] **SSP-01 (a11y):** Implement ARIA tabs pattern (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`, `role="tabpanel"`, `aria-labelledby`) on My Leave Requests vs Attendance Regularizations navigation bar in `resources/js/views/SelfServicePortal.vue:48-64`.
- [x] **SSP-02 (CLS & States):** Replace single-cell text loader (`line 81`) with 6-column animated skeleton table rows, and implement dedicated skeleton rows for the Regularizations tab (`line 144`) to eliminate layout shifts and premature empty-state flashing during async requests in `resources/js/views/SelfServicePortal.vue`.
- [x] **SSP-03 (a11y & Modals):** Upgrade Cancel Leave and Cancel Regularization modals (`lines 190, 218`) with `aria-labelledby`, `@keydown.escape` handlers, accessible close button `aria-label="Close dialog"`, and explicitly associated `<label for="...">` and `<textarea id="...">` bindings in `resources/js/views/SelfServicePortal.vue`.
- [x] **SSP-04 (Interaction & Zero-State):** Implement structured empty-state cards with contextual illustrations and quick-action trigger buttons when leave requests or attendance regularizations are empty in `resources/js/views/SelfServicePortal.vue`.
- [x] **SSP-05 (Interaction):** Add disabled states, loading spinners, and status announcements to modal cancellation buttons during active network requests in `resources/js/views/SelfServicePortal.vue:209, 236`.

### 26. Access Control Groups & Security Zones (`AccessGroupManager.vue`)
- [x] **ZON-01 (a11y):** Add contextual `aria-label` attributes to table action buttons ("Sync Zone", "Edit", "Delete") including the specific zone name (e.g. `:aria-label="'Edit access group ' + group.name"`) in `resources/js/components/settings/AccessGroupManager.vue:142-165`.
- [x] **ZON-02 (a11y & Forms):** Replace invalid `<label>` tags on hardware, department, and personnel multi-select container headers (`lines 247, 274, 301`) with semantic `<fieldset>` and `<legend>` elements in `resources/js/components/settings/AccessGroupManager.vue`.
- [x] **ZON-03 (Interaction & a11y):** Enclose create/edit modal inputs inside a semantic `<form @submit.prevent="saveGroup">` element, add `aria-required="true"` to mandatory fields, and add visual inline validation feedback in `resources/js/components/settings/AccessGroupManager.vue:182-342`.
- [x] **ZON-04 (CLS & States):** Implement animated skeleton cards for camera, department, and personnel option selection lists during initial `fetchOptions` loading in `resources/js/components/settings/AccessGroupManager.vue`.

### 27. Holiday Calendar & Scheduling (`HolidayCalendar.vue`)
- [x] **HOL-01 (Responsive & UX):** Make the 7-column month grid responsive (`overflow-x-auto min-w-[600px]`) and expose the category color legend on mobile screens (`flex flex-wrap text-[10px]` instead of `hidden sm:flex`) in `resources/js/components/schedules/HolidayCalendar.vue:74, 88-138`.
- [x] **HOL-02 (a11y):** Add `scope="col"` to list view table headers (`lines 146-150`) and provide contextual accessible names (`aria-label`) to icon-only edit and delete buttons (`lines 173-185`) in `resources/js/components/schedules/HolidayCalendar.vue`.
- [x] **HOL-03 (a11y & Forms):** Upgrade Holiday creation/edit modal (`line 193`) with dialog semantics (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape listener), explicit `for`/`id` label associations, `aria-required="true"`, and `<form @submit.prevent>` wrapper in `resources/js/components/schedules/HolidayCalendar.vue`.
- [x] **HOL-04 (Zero-State & a11y):** Add structured empty-state row in list view table when no holidays exist for the active year in `resources/js/components/schedules/HolidayCalendar.vue:153`.

### 28. Shift Roster & Effective Periods (`ShiftAssignment.vue`)
- [x] **SFT-01 (a11y & Forms):** Associate "Effective From" and "Effective To" date inputs with `<label for="...">` and `<input id="...">` attributes and add `aria-required="true"` in `resources/js/components/schedules/ShiftAssignment.vue:125-142`.
- [x] **SFT-02 (Interaction & a11y):** Add accessible SVG spinner and live status announcement (`role="status"`, `aria-live="polite"`) to "Apply Shift Assignment" submission button during active store saving in `resources/js/components/schedules/ShiftAssignment.vue:178-185`.
- [x] **SFT-03 (a11y & Semantics):** Replace invalid `<label>` section headers over department and employee multi-select containers (`lines 77, 98`) with semantic heading elements in `resources/js/components/schedules/ShiftAssignment.vue`.
- [x] **SFT-04 (Interaction):** Enclose configuration controls inside semantic `<form @submit.prevent="submitAssignment">` with keyboard enter submission support in `resources/js/components/schedules/ShiftAssignment.vue`.

### 29. Employee Profile & Biometrics Details (`EmployeeProfileModal.vue`)
- [x] **PRF-01 (a11y):** Replace generic alternative text (`alt="Employee Profile"`, `alt="Enrolled Facial Template"`) with dynamic, contextual employee names in `resources/js/components/employees/EmployeeProfileModal.vue:28, 212`.
- [x] **PRF-02 (Responsive & Layout):** Refactor fixed two-column and three-column grids into mobile-first responsive grids (`grid grid-cols-1 sm:grid-cols-2`, `grid grid-cols-1 sm:grid-cols-3`) to prevent text squeezing on small viewports in `resources/js/components/employees/EmployeeProfileModal.vue:90, 127, 183`.
- [x] **PRF-03 (Responsive & Layout):** Make Camera Face Biometrics card container responsive (`flex flex-col sm:flex-row items-center sm:items-start`) to prevent button and text overflow on screens <640px in `resources/js/components/employees/EmployeeProfileModal.vue:207`.
- [x] **PRF-04 (a11y):** Implement focus trap and restore focus upon modal dismissal in `resources/js/components/employees/EmployeeProfileModal.vue`.

### 30. Organization Hierarchy & Department Manager (`DepartmentManager.vue`)
- [x] **ORG-01 (a11y):** Add `scope="col"` to all table header `<th>` cells across Departments, Designations, and Locations tabs in `resources/js/components/settings/DepartmentManager.vue:64-69, 112-115, 150-155`.
- [x] **ORG-02 (CLS & States):** Replace single-cell plain text loaders with 5-row animated skeleton loaders matching table geometry across all three tabs in `resources/js/components/settings/DepartmentManager.vue:73, 119, 159`.
- [x] **ORG-03 (a11y):** Add contextual `aria-label` attributes to Edit and Delete action buttons incorporating the entity name in `resources/js/components/settings/DepartmentManager.vue:91-96`.
- [x] **ORG-04 (Responsive & Layout):** Add `overflow-x-auto` and `flex-wrap sm:flex-nowrap` to the top sub-tab navigation bar to prevent horizontal overflow on viewports <640px in `resources/js/components/settings/DepartmentManager.vue:37`.

### 31. Security Watchlist & Blocked Records (`WatchlistManager.vue`)
- [x] **WCH-01 (a11y):** Add `scope="col"` to all table headers in `resources/js/components/visitors/WatchlistManager.vue:18-21`.
- [x] **WCH-02 (a11y):** Add contextual `aria-label` to the "Unblock" button incorporating the visitor's full name in `resources/js/components/visitors/WatchlistManager.vue:36`.
- [x] **WCH-03 (CLS & States):** Add `loading` state with animated skeleton rows during initial `fetchVisitors()` to prevent premature "watchlist is clean" empty-state flash in `resources/js/components/visitors/WatchlistManager.vue:25-27`.
- [x] **WCH-04 (Interaction):** Add loading spinner, disabled state, and status feedback to confirmation modal button during `executeUnblock` execution in `resources/js/components/visitors/WatchlistManager.vue:52`.

### 32. Camera Log Historical Backfill (`HistoricalBackfillModal.vue`)
- [x] **BAK-01 (Visual Polish & a11y):** Replace animated spinning emoji `⏳` with an accessible SVG spinner with `aria-hidden="true"` and an `sr-only` live status announcement in `resources/js/components/HistoricalBackfillModal.vue:179`.
- [x] **BAK-02 (Responsive & Layout):** Refactor Quick Date Presets grid to a responsive mobile-first layout (`grid grid-cols-2 sm:grid-cols-4`) to eliminate button label wrapping on viewports <640px in `resources/js/components/HistoricalBackfillModal.vue:90`.
- [x] **BAK-03 (a11y & Semantics):** Wrap the "Log Type to Backfill" radio group in a semantic `<fieldset>` with `<legend>` instead of an unassociated `<label>` in `resources/js/components/HistoricalBackfillModal.vue:49`.
- [x] **BAK-04 (a11y):** Add `tabindex="-1"` and focus trapping to the modal dialog wrapper in `resources/js/components/HistoricalBackfillModal.vue:2`.

### 33. Global System Parameters & Polices (`SystemSettings.vue`)
- [x] **POL-01 (a11y & Forms):** Wrap "Standard Weekend / Rest Days" checkbox group in `<fieldset>` and `<legend>` instead of an unassociated `<label>`, and apply `flex-wrap` to prevent small screen overflow in `resources/js/components/settings/SystemSettings.vue:102-114`.
- [x] **POL-02 (a11y):** Update informal `aria-label="attendance auto process"` on real-time telemetry toggle to descriptive `aria-label="Toggle automatic processing of real-time camera telemetry"` in `resources/js/components/settings/SystemSettings.vue:49`.
- [x] **POL-03 (Responsive & Layout):** Make top header bar responsive (`flex-col sm:flex-row items-start sm:items-center gap-3`) to prevent button and heading collision on mobile screens in `resources/js/components/settings/SystemSettings.vue:4`.

### 34. Audit Trail & Change Diff Viewer (`AuditLogViewer.vue`)
- [x] **AUD-06 (a11y):** Add `scope="col"` to all audit log table headers in `resources/js/components/settings/AuditLogViewer.vue:52-57`.
- [x] **AUD-07 (a11y):** Add explicit `aria-label="Refresh audit logs"` to the refresh button and contextual `aria-label` to "Inspect Diff" buttons in `resources/js/components/settings/AuditLogViewer.vue:37, 87`.
- [x] **AUD-08 (CLS & States):** Replace single-cell text loader with 5-row animated skeleton loader matching table columns in `resources/js/components/settings/AuditLogViewer.vue:61-63`.
- [x] **AUD-09 (a11y):** Add focus trapping and keyboard focus restoration to the Change Diff dialog in `resources/js/components/settings/AuditLogViewer.vue:122`.

### 35. Workforce Leave Request Dialog (`LeaveRequestForm.vue`)
- [x] **LVE-07 (a11y):** Modal close button lacks descriptive `aria-label="Close leave request dialog"` and `type="button"`, causing assistive technologies to announce non-descriptive symbol or multiplication sign in `resources/js/components/leave/LeaveRequestForm.vue:9`.

### 36. Shift Scheduling Scope Selector (`ShiftAssignment.vue`)
- [x] **SCH-06 (Interaction & a11y):** Scope selector buttons lack `role="tab"` and `aria-selected` states to indicate whether department or individual employee assignment scope is active in `resources/js/components/schedules/ShiftAssignment.vue:56-72`.

### 37. Real-Time Stranger Snapshot Feed (`StrangerSnapsMonitor.vue`)
- [x] **STR-06 (a11y):** Custom `role="button"` div elements in live incoming carousel fail to handle Spacebar keypress (`@keydown.space.prevent`), causing page scrolling instead of modal opening in `resources/js/views/StrangerSnapsMonitor.vue:126-135`.

### 38. Camera Fleet Secondary Actions Grid (`DeviceManager.vue`)
- [x] **DEV-06 (Responsive & Touch Targets):** 5-column secondary action buttons grid in fleet cards squeezes controls below 44x44px minimum touch targets and truncates button text on mobile viewports in `resources/js/views/DeviceManager.vue:219-262`.

### 39. Global Policy Switches (`SystemSettings.vue`)
- [x] **POL-04 (a11y):** Custom toggle switches lack explicitly linked `aria-labelledby` attributes matching section label headings or rely on informal lowercase aria-labels in `resources/js/components/settings/SystemSettings.vue:134-184`.

### 40. Live Verification Telemetry Feed (`LiveTelemetry.vue`)
- [x] **TEL-06 (Visual Polish & CLS):** Facial crop thumbnails lack explicit `width` and `height` attributes on `<img>` tags, triggering layout shifts as real-time WebSocket events load in `resources/js/views/LiveTelemetry.vue:118-124`.

### 41. Leave Request Date Grid & Mobile Squeezing (`LeaveRequestForm.vue`)
- [x] **LVE-08 (Responsive & Layout):** "Start Date" and "End Date" inputs use rigid `grid-cols-2` without mobile wrap, causing input clipping and date-picker button overflow on viewports <400px in `resources/js/components/leave/LeaveRequestForm.vue:33-42`.

### 42. Live Attendance Clock-In Zero-State Feedback (`AttendanceDashboard.vue`)
- [x] **DASH-03 (Interaction & Zero-State):** Live attendance stream lacks structured empty-state visual guidance when no clock-in events have occurred during the active session in `resources/js/components/attendance/AttendanceDashboard.vue:140-155`.

### 43. Payroll & Attendance Hub (`PayrollHub.vue`)
- [x] **PAY-01 (a11y & Keyboard):** Replace raw clickable `<tr @click="selectRun(run)">` rows with keyboard-accessible row activation (`<button>` trigger or `tabindex="0"` + Enter/Space) and add `scope="col"` to all `<th>` elements across all 6 tables in `resources/js/components/payroll/PayrollHub.vue:108-128, 273-284, 449-462, 636-642, 803-809, 894-901`.
- [x] **PAY-02 (a11y & Forms):** Add explicit `<label for>` or `aria-label` associations to all placeholder-only inputs/selects in Payroll Groups (`lines 672-674`), Pay Components (`lines 828-839`), Retroactive Adjustments (`lines 855-865`), and the Void Run reason `<textarea>` (`line 976`) in `resources/js/components/payroll/PayrollHub.vue`.
- [x] **PAY-03 (a11y & Modals):** Add `@keydown.escape`, `@click.self`, `tabindex="-1"`, and focus restoration to Create Run, Void Run, and Payslip Preview modals (`lines 920, 972, 987`), add a header close button to Void Run modal, and add `role="progressbar"` + `aria-valuenow`/`valuemin`/`valuemax` to the live compute progress bar (`line 253`) in `resources/js/components/payroll/PayrollHub.vue`.
- [x] **PAY-04 (CLS & States):** Replace plain-text loading banners (`lines 263, 439, 628, 886`) with animated skeleton rows (`motion-reduce:animate-none`) matching table geometry in `resources/js/components/payroll/PayrollHub.vue`.
- [x] **PAY-05 (Responsive & Layout):** Refactor rigid `grid-cols-2` layouts inside Compensation Profile, Pay Components, Retroactive Adjustments, Create Run modal, and Payslip Preview (`Earnings`/`Deductions`) to `grid-cols-1 sm:grid-cols-2` in `resources/js/components/payroll/PayrollHub.vue:763, 782, 827, 854, 928, 945, 1002`.

### 44. Global App Shell, Account Profile & Registration (`App.vue`, `UserProfileModal.vue`, `NotificationBell.vue`, `LoginPage.vue`)
- [x] **APP-06 (a11y):** Add `:aria-current="currentTab === item.id ? 'page' : undefined"` to active sidebar nav buttons and explicit `aria-label="Sign out"` + `aria-hidden="true"` on the door emoji in the sidebar Sign Out button in `resources/js/App.vue:77-87, 169-175`.
- [x] **APP-07 (a11y & Contrast):** Upgrade low-contrast `text-slate-400` captions/group headings on light surfaces to `text-slate-500`/`text-slate-600`, and add Escape key dismissal + focus management to the mobile `#sidebar-nav` drawer in `resources/js/App.vue:20-74, 189-197`.
- [x] **PROF-01 (a11y & Interaction):** Add WAI-ARIA `ArrowLeft`/`ArrowRight` keyboard navigation to profile tabs, `aria-required="true"` to required inputs, and inline password-mismatch validation (`aria-invalid`, `aria-describedby`) in `resources/js/components/common/UserProfileModal.vue:29-55, 198-206`.
- [x] **NOTIF-01 (a11y & Responsive):** Add `role="group"`, `aria-label="Filter notifications"`, and `:aria-pressed` to All/Unread filter buttons, and constrain dropdown width on narrow screens (`w-[calc(100vw-2rem)] sm:w-[400px]`) in `resources/js/components/notifications/NotificationBell.vue:28, 56-73`.
- [x] **AUTH-05 (Responsive & a11y):** Change fixed `grid-cols-2` on Password / Confirm fields in the Self-Registration Modal to `grid-cols-1 sm:grid-cols-2`, add inline password mismatch feedback, and ensure focus moves into the modal on open so Escape works reliably in `resources/js/views/LoginPage.vue:179-215`.

### 45. Self-Service Portal Extensions (`SelfServicePortal.vue`)
- [x] **SSP-06 (CLS & States):** Replace single-cell plain-text loaders (`lines 325-327, 369-371`) in the Overtime and Payslips tabs with 5-row skeleton loaders matching the Leave and Regularization tabs, and add structured zero-state CTAs in `resources/js/views/SelfServicePortal.vue`.
- [x] **SSP-07 (Responsive & a11y):** Change rigid `grid-cols-2` to `grid-cols-1 sm:grid-cols-2` in the Request Regularization time inputs (`line 595`) and Payslip Preview (`line 720`), and add `@keydown.escape`, `@click.self`, and `tabindex="-1"` to the Payslip Preview modal (`line 703`) in `resources/js/views/SelfServicePortal.vue`.
- [x] **SSP-08 (a11y & Interaction):** Add contextual `aria-label`s incorporating `ps.payslip_number` to Payslip `View` / `PDF` buttons (`lines 381-382`) and an accessible SVG loading spinner + `aria-busy` state to the Overtime modal submit button (`line 695`) in `resources/js/views/SelfServicePortal.vue`.

### 46. Visitor Biometrics, History & Pre-Registration (`VisitorDashboard.vue`, `VisitorCheckInWizard.vue`)
- [x] **VIS-09 (CLS & a11y):** Replace plain-text `"Loading visitors..."` row (`lines 118-120`) with 7-column skeleton rows; add `aria-labelledby`, `tabindex="-1"`, loading skeletons, and `scope="col"` on Visit History table headers in the Visitor Profile & Movement History modal (`lines 315-360`) in `resources/js/components/visitors/VisitorDashboard.vue`.
- [x] **VIS-10 (a11y & Responsive):** Add `aria-labelledby` and `tabindex="-1"` to Cancel Visit modal (`line 415`), add `role="group"` + `aria-pressed` to Pre-Register mode buttons (`lines 456-463`), refactor Direct Check-In `grid-cols-2` (`line 571`) to `grid-cols-1 sm:grid-cols-2`, and add `focus-visible:ring-2` to the NDA toggle switch (`line 594`) in `resources/js/components/visitors/VisitorDashboard.vue`.
- [x] **VIS-11 (a11y — Keyboard Access):** Replace `class="hidden"` (`display: none`) on the visitor photo `<input id="vis_photo_upload" type="file">` with `sr-only` plus `focus-within:ring-2` on its `<label>` so keyboard users can tab to Upload Photo in `resources/js/components/visitors/VisitorCheckInWizard.vue:333-336`.
- [x] **VIS-12 (Responsive & Layout):** Refactor rigid `grid-cols-2` grids in Steps 1–2 (`lines 179, 203, 223, 258`) to `grid-cols-1 sm:grid-cols-2` and the Stranger Snaps picker grid (`line 378`) from `grid-cols-4` to `grid-cols-2 sm:grid-cols-4` in `resources/js/components/visitors/VisitorCheckInWizard.vue`.

### 47. User Accounts, RBAC Roles & Alert Channels (`UserManagement.vue`, `RolesAndPermissionsManager.vue`, `NotificationChannelsManager.vue`, `AdminBotsManager.vue`)
- [x] **USR-01 (a11y & Responsive):** Add contextual `aria-label`s incorporating `u.name` to table `Edit` and `Delete` buttons (`lines 129-145`) and change the Assigned Roles checkbox grid (`line 256`) from `grid-cols-2` to `grid-cols-1 sm:grid-cols-2` in `resources/js/components/settings/UserManagement.vue`.
- [x] **RBAC-01 (a11y & Semantics):** Add contextual `aria-label`s incorporating `role.name` to `Edit Permissions` and `Delete` buttons (`lines 63-79`) and group-scoped labels to `Select All` / `Clear` buttons (`line 148`), and keep `<legend>` as the direct first child of `<fieldset>` in `resources/js/components/settings/RolesAndPermissionsManager.vue`.
- [x] **CHN-01 (CLS, Forms & a11y):** Replace plain-text `"Loading notification channels..."` (`lines 24-26`) with skeleton cards, add contextual `aria-label`s to `Test`/`Edit`/`Delete` buttons (`lines 108-129`), wrap Add/Edit Channel modal inputs in `<form @submit.prevent="saveChannel">` with `tabindex="-1"`, and wrap Notification Categories in `<fieldset>`/`<legend>` (`lines 141-314`) in `resources/js/components/settings/NotificationChannelsManager.vue`.
- [x] **BOT-01 (a11y & Responsive):** Add contextual `aria-label`s to `Test DM` / `Edit Filters` / `Revoke` buttons (`lines 578-602`), change platform radio group (`line 650`) to `grid-cols-1 sm:grid-cols-3` with arrow-key support, and wrap Edit Subscriber Filters modal (`lines 829-852`) in `<form @submit.prevent>` with `<fieldset>`/`<legend>` in `resources/js/components/settings/AdminBotsManager.vue`.

### 48. Stranger Snapshot Table & Enrollment Accessibility (`StrangerSnapsMonitor.vue`)
- [ ] **STR-07 (a11y & Semantics):** Add `scope="col"` to all 5 `<th>` table header cells (`lines 287-291`) and remove the non-semantic clickable `<tr @click="openImageModal(...)">` (`line 305`) in favor of keyboard-accessible row action buttons (preserving the existing thumbnail `<button>` and adding an explicit "Inspect" trigger) in `resources/js/views/StrangerSnapsMonitor.vue`.
- [ ] **STR-08 (a11y & Forms):** Add an explicit `<label for="enroll-face-photo">` (or `aria-label="Upload replacement face photo"`) to the unlabeled `<input type="file" accept="image/*">` (`line 519`) inside the Enroll Stranger modal, and add explicit `width`/`height` + `loading="lazy"`/`decoding="async"` to snapshot thumbnails (`lines 139, 187, 313`) in `resources/js/views/StrangerSnapsMonitor.vue`.

### 49. Organization & Department Form Accessibility (`DepartmentManager.vue`)
- [ ] **ORG-05 (a11y & Forms):** Associate all 4 Organization Profile `<label>` elements with their `<input>`/`<textarea>`/`<select>` controls via `for`/`id` (`lines 273-292`) and wrap them in a semantic `<form @submit.prevent="saveOrganization">` with `aria-required="true"` in `resources/js/components/settings/DepartmentManager.vue`.
- [ ] **ORG-06 (a11y & Interaction):** Bind the remaining unlabeled modal inputs (`deptForm.head_id` `line 360`, `desigForm.level` `line 383`, `desigForm.description` `line 393`) via explicit `for`/`id`, wrap all 4 modals (`showOrgModal`, `showDeptModal`, `showDesigModal`, `showLocModal`) in `<form @submit.prevent>`, add `@click.self` backdrop dismissal + header close buttons, and add `:disabled="savingDesig"` + loading state to the Designation save button (`line 398`) in `resources/js/components/settings/DepartmentManager.vue`.

### 50. Leave Queue Skeletons, Contrast & Responsive Modals (`LeaveApprovalQueue.vue`, `LeaveHub.vue`)
- [ ] **LVE-09 (CLS, Contrast & Zero-State):** Replace the single-cell plain-text loader (`line 42`) with 5 animated 7-column skeleton rows (`motion-reduce:animate-none`), add a structured empty-state card with a quick-action "Apply Leave" CTA (`line 45`), and upgrade low-contrast `text-slate-400` metadata/status text (`lines 50, 96, 99`) to `text-slate-600 dark:text-slate-400` for WCAG 2.1 AA 4.5:1 contrast in `resources/js/components/leave/LeaveApprovalQueue.vue`.
- [ ] **LVE-10 (Responsive & Forms):** Refactor rigid `grid-cols-2` form rows (`lines 301, 365, 376`) to `grid-cols-1 sm:grid-cols-2` and add `aria-required="true"` to required inputs (`alloc-type`, `alloc-year`, `alloc-days`, `lt-name`, `lt-code`) in `resources/js/components/leave/LeaveHub.vue`.

### 51. Attendance, Shift & Bulk Campaign Dialogs (`EmployeeAttendanceCalendar.vue`, `ManualAttendanceEntry.vue`, `ShiftManager.vue`, `BulkCampaignProgressModal.vue`)
- [ ] **ATT-04 (Responsive & Layout):** Change the rigid 4-column summary stat grid (`line 63`) to `grid-cols-2 sm:grid-cols-4` and wrap the 7-column calendar grid (`line 87`) in an `overflow-x-auto` container with `min-w-[540px]` so day cells and timestamps remain readable on `<640px` mobile viewports in `resources/js/components/attendance/EmployeeAttendanceCalendar.vue`.
- [ ] **ATT-05 (Responsive & a11y):** Refactor rigid `grid-cols-2` rows (`lines 42, 67`) to `grid-cols-1 sm:grid-cols-2` and add `tabindex="-1"` with programmatic focus-on-open/focus-restore to the dialog root (`line 2`) so Escape dismissal works immediately in `resources/js/components/attendance/ManualAttendanceEntry.vue`.
- [ ] **SCH-07 (Responsive & a11y):** Refactor rigid `grid-cols-2` (`lines 135, 160`) and `grid-cols-3` (`line 185`) modal input rows to `grid-cols-1 sm:grid-cols-2` and `grid-cols-1 sm:grid-cols-3`, and add `tabindex="-1"`, `@click.self="showModal = false"`, and focus management to the Shift modal (`line 125`) in `resources/js/components/schedules/ShiftManager.vue`.
- [ ] **CMP-01 (a11y & Responsive):** Add `type="button"` to the close (`line 22`) and dismiss (`line 95`) buttons, add `@click.self="handleClose"` and programmatic focus on open (`line 2`) so Escape works reliably, and make the 3-column counter grid (`line 75`) responsive (`grid-cols-1 sm:grid-cols-3`) in `resources/js/components/BulkCampaignProgressModal.vue`.

### 52. Split Payroll Tabs, Password Reset, Audit Modals & Media CLS (`PayrollPayslipsTab.vue`, `PayrollRunsTab.vue`, `LoginPage.vue`, `DeviceAuditModal.vue`, `AccessLogsHistory.vue`, `DeviceAlertsCenter.vue`, `VisitorCheckInWizard.vue`)
- [ ] **PAY-06 (a11y & Interaction):** Add contextual `aria-label`s incorporating `ps.payslip_number` to `Preview` and `PDF` buttons (`lines 83-84`) and disable Refresh buttons (`:disabled="payrollStore.loadingPayslips"` / `:disabled="payrollStore.loadingRuns"`) during active requests in `resources/js/components/payroll/PayrollPayslipsTab.vue` and `resources/js/components/payroll/PayrollRunsTab.vue`.
- [ ] **AUTH-06 (a11y & Forms):** Add explicit `for="swal-reset-..."` attributes to all 4 `<label>` elements (`lines 370-377`) in the SweetAlert2 password reset dialog and refactor the Quick Fill Roles `grid-cols-2` (`line 154`) to `grid-cols-1 sm:grid-cols-2` in `resources/js/views/LoginPage.vue`.
- [ ] **AUD-10 (a11y & Focus):** Add `tabindex="-1"` and programmatic focus-on-open/focus-restore to the modal dialogs in `resources/js/components/DeviceAuditModal.vue:4`, `resources/js/views/AccessLogsHistory.vue:132`, and `resources/js/views/DeviceAlertsCenter.vue:407`, and add WAI-ARIA `ArrowLeft`/`ArrowRight` roving tabindex support to the audit sub-tabs (`DeviceAuditModal.vue:34-45`).
- [ ] **CLS-01 (Performance & Visual Polish):** Add explicit HTML `width`, `height`, `loading="lazy"`, and `decoding="async"` attributes to biometric/avatar `<img>` elements across `App.vue:33`, `LoginPage.vue:12`, `DailyAttendanceRoster.vue:112`, `EmployeeDirectory.vue:333,480`, `PersonnelManager.vue:196`, `VisitorDashboard.vue:183`, and `AccessLogsHistory.vue:87`, and replace the plain-text `"Loading recent stranger snapshots..."` state (`VisitorCheckInWizard.vue:378`) with a 4-card animated skeleton grid (`motion-reduce:animate-none`).


---

## 📅 Phased Execution Milestones

| Phase | Focus Area | Deliverables | Target Timeline |
| :--- | :--- | :--- | :--- |
| **Phase 1** | **WCAG 2.1 AA Compliance & Non-Semantic Elements** | Fix non-semantic clickable `<div>` tags, missing `aria-label`s on icon-only buttons, modal focus traps, and Escape key dismissal across all views (Live Telemetry, Strangers, Alerts, Schedules). | Sprint 1 (Completed) |
| **Phase 2** | **Form Labeling & Validation Recovery** | Associate all `<label>` tags with input `id`s, add `aria-required`, inline validation states, custom toggle `role="switch"`, and wizard step constraints. | Sprint 1 (Completed) |
| **Phase 3** | **Interactive States, Skeletons & CLS Prevention** | Replace plain text/single-spinner loaders with structured skeleton loaders across tables, grids, and live streams to eliminate Cumulative Layout Shift (CLS). | Sprint 2 (Completed) |
| **Phase 4** | **Responsive Layouts & Touch Target Polishing** | Refactor dense button grids, mobile navigation overlays, and video preview controls to satisfy WCAG 2.5.5 / 2.5.8 touch target standards (>=44x44px). | Sprint 2 (Completed) |
| **Phase 5** | **Native Dialogs & Confirmation Replacements** | Replace native `window.confirm()` calls with accessible custom confirmation dialogs for destructive or critical actions (Visitor Checkout, Attendance Finalization, Watchlist removal). | Sprint 2 (Completed) |
| **Phase 6** | **New Modules Audit Remediation (Sections 43–47)** | Remediate accessibility, CLS, form semantics, and responsive grid defects across PayrollHub, UserManagement, RBAC Roles, NotificationChannels/AdminBots, UserProfileModal, SelfServicePortal extensions, and Visitor Biometrics/History. | Sprint 3 (Completed) |
| **Phase 7** | **Residual a11y, Responsive Grids & Media CLS Remediation (Sections 48–52)** | Resolve remaining table semantics, unlabeled organization/enrollment/reset inputs, LeaveApprovalQueue skeleton & contrast gaps, mobile grid overflow in Attendance/Shift/Leave/Campaign modals, split Payroll tab ARIA labels, modal focus management, and image CLS across all views. | Sprint 4 (Pending) |

---

# Automated UI/UX & Accessibility Audit
**Target Component / View:** `resources/js (Core Views, Hubs & Modal Components)`

## Usability & Accessibility Deficiencies

- **Component / File:** `resources/js/views/SelfServicePortal.vue:48`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** The sub-navigation tabs between "My Leave Requests" and "Attendance Regularizations" use unstyled buttons inside a plain `<div>` without ARIA tab pattern semantics (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`), and the content containers at lines 66 and 129 lack `role="tabpanel"`, `id`, and `aria-labelledby`.
  - **User Impact:** Screen reader users navigating the portal cannot determine that they are interacting with a tabbed interface, cannot tell which tab is active, and cannot associate the active panel with its controlling tab.
  - **Refactored Implementation:**
    ```vue
    <!-- Navigation Tabs with ARIA Pattern -->
    <div role="tablist" aria-label="Self-service request categories" class="flex items-center gap-2 border-b border-slate-200">
        <button
            type="button"
            role="tab"
            id="tab-leaves"
            :aria-selected="activeTab === 'leaves'"
            aria-controls="panel-leaves"
            @click="activeTab = 'leaves'"
            class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            :class="activeTab === 'leaves' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'"
        >
            🏖️ My Leave Requests ({{ leaveStore.leaveRequests.length }})
        </button>
        <button
            type="button"
            role="tab"
            id="tab-regularizations"
            :aria-selected="activeTab === 'regularizations'"
            aria-controls="panel-regularizations"
            @click="activeTab = 'regularizations'"
            class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            :class="activeTab === 'regularizations' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'"
        >
            ⏱️ Attendance Regularizations ({{ leaveStore.regularizationRequests.length }})
        </button>
    </div>

    <!-- Tab 1 Panel -->
    <div
        v-if="activeTab === 'leaves'"
        role="tabpanel"
        id="panel-leaves"
        aria-labelledby="tab-leaves"
        tabindex="0"
        class="space-y-4 focus:outline-none"
    >
        <!-- Table Content -->
    </div>
    ```

- **Component / File:** `resources/js/views/SelfServicePortal.vue:81`
  - **Category:** `Interaction Design`
  - **Problem Statement:** During async data queries, the leave requests table displays a single centered table cell with plain text (`"Loading leave requests..."` line 81), and the regularizations tab lacks a loading state entirely (line 144 immediately flashes `"No regularization requests found."` before API resolution), causing jarring Cumulative Layout Shift (CLS).
  - **User Impact:** Sighted users experience layout shifts as content pops in, while assistive technology users are misled by a premature empty state announcement that regularizations do not exist.
  - **Refactored Implementation:**
    ```vue
    <tbody class="divide-y divide-slate-100">
        <!-- 5-Row Skeleton Loader for Leave Requests -->
        <template v-if="leaveStore.loading">
            <tr v-for="i in 5" :key="`skel-leave-${i}`" class="animate-pulse motion-reduce:animate-none">
                <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-24"></div></td>
                <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-36"></div></td>
                <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-16"></div></td>
                <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-48"></div></td>
                <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-20"></div></td>
                <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 rounded w-24 ml-auto"></div></td>
            </tr>
        </template>
        <tr v-else-if="leaveStore.leaveRequests.length === 0" class="text-center">
            <td colspan="6" class="py-12 text-slate-500">
                <div class="flex flex-col items-center justify-center gap-2">
                    <span class="text-2xl" aria-hidden="true">🏖️</span>
                    <span class="font-medium text-slate-700 text-xs">No leave requests found</span>
                    <button @click="showLeaveForm = true" class="mt-1 px-3 py-1.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-lg text-xs font-semibold">
                        Apply for Leave
                    </button>
                </div>
            </td>
        </tr>
    </tbody>
    ```

- **Component / File:** `resources/js/views/SelfServicePortal.vue:190`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** The "Cancel Leave Request" and "Cancel Regularization Request" modal dialogs (lines 190-245) lack `aria-labelledby` attributes pointing to their modal headings, the close buttons (`&times;`) lack `aria-label="Close dialog"`, the dialog overlays lack `@keydown.escape` handlers, and form `<label>` elements lack `for` attributes while `<textarea>` elements lack matching `id` attributes.
  - **User Impact:** Screen reader users do not receive dialog title announcements upon opening, cannot associate form instruction labels with input controls, and keyboard users cannot dismiss modals via the Escape key.
  - **Refactored Implementation:**
    ```vue
    <!-- Accessible Cancel Leave Modal -->
    <div
        v-if="showCancelLeaveModal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cancel-leave-title"
        tabindex="-1"
        @keydown.escape="showCancelLeaveModal = false"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between">
                <h3 id="cancel-leave-title" class="text-base font-bold text-slate-900">Cancel Leave Request</h3>
                <button
                    type="button"
                    @click="showCancelLeaveModal = false"
                    aria-label="Close cancel leave dialog"
                    class="text-slate-400 hover:text-slate-600 text-lg leading-none cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded"
                >
                    &times;
                </button>
            </div>
            <p class="text-xs text-slate-500">
                Are you sure you want to cancel your leave request for
                <span class="font-semibold text-slate-700">{{ leaveToCancel?.start_date }} → {{ leaveToCancel?.end_date }}</span>?
            </p>
            <div>
                <label for="cancel-leave-reason" class="block text-xs font-medium text-slate-700 mb-1">Reason for Cancellation</label>
                <textarea
                    id="cancel-leave-reason"
                    v-model="leaveCancelReason"
                    rows="3"
                    placeholder="Enter reason for cancelling your leave..."
                    class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                ></textarea>
            </div>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" @click="showCancelLeaveModal = false" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                    Dismiss
                </button>
                <button
                    type="button"
                    :disabled="cancelling"
                    @click="confirmCancelLeave"
                    class="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer flex items-center gap-1.5"
                >
                    <span v-if="cancelling" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin" aria-hidden="true"></span>
                    <span>{{ cancelling ? 'Cancelling...' : 'Confirm Cancel' }}</span>
                </button>
            </div>
        </div>
    </div>
    ```

- **Component / File:** `resources/js/components/settings/AccessGroupManager.vue:142`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Action buttons in the access groups table ("Sync Zone", "Edit", "Delete" at lines 142-164) use static, duplicate `aria-label` attributes (`aria-label="Edit access group"`, `aria-label="Delete access group"`). When navigating via screen reader rotor or virtual focus, all rows vocalize identical uninformative strings without identifying the zone name.
  - **User Impact:** Visually impaired users cannot determine which specific access group will be altered or deleted, increasing the risk of accidental zone deletion.
  - **Refactored Implementation:**
    ```vue
    <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
        <button
            type="button"
            @click="syncZone(group)"
            :disabled="syncingId === group.id"
            class="px-2.5 py-1 text-[11px] bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold border border-indigo-200 rounded transition-colors shadow-xs cursor-pointer disabled:opacity-50"
            :aria-label="`Synchronize personnel roster for zone ${group.name} (${group.code})`"
        >
            <span v-if="syncingId === group.id">Syncing...</span>
            <span v-else>🔄 Sync Zone</span>
        </button>
        <button
            type="button"
            @click="openModal(group)"
            class="px-2.5 py-1 text-[11px] bg-white hover:bg-slate-50 text-slate-700 font-medium border border-slate-200 rounded transition-colors shadow-xs cursor-pointer"
            :aria-label="`Edit access group ${group.name} (${group.code})`"
        >
            Edit
        </button>
        <button
            type="button"
            @click="deleteGroup(group)"
            class="px-2.5 py-1 text-[11px] bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold border border-rose-200 rounded transition-colors shadow-xs cursor-pointer"
            :aria-label="`Delete access group ${group.name} (${group.code})`"
        >
            Delete
        </button>
    </td>
    ```

- **Component / File:** `resources/js/components/settings/AccessGroupManager.vue:247`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Section titles inside the creation modal ("Attached Hardware Cameras", "Authorized Departments", and "Direct Individual Personnel" at lines 247, 274, 301) are authored as `<label class="block text-xs font-semibold...">` tags without `for` attributes or associated interactive inputs, violating WCAG 1.3.1 Info and Relationships.
  - **User Impact:** Assistive technologies announce invalid or orphaned labels, breaking standard form parsing in screen readers.
  - **Refactored Implementation:**
    ```vue
    <!-- Section: Camera Hardware Assignment -->
    <fieldset class="space-y-1.5 pt-2 border-t border-slate-100">
        <legend class="block text-xs font-semibold text-slate-700 w-full">
            <div class="flex items-center justify-between">
                <span>Attached Hardware Cameras ({{ form.device_ids.length }} selected)</span>
                <span class="text-[11px] text-slate-400 font-normal">Check cameras in this zone</span>
            </div>
        </legend>
        <div class="max-h-32 overflow-y-auto border border-slate-200 rounded-lg p-2 space-y-1 bg-slate-50" role="group" aria-label="Available camera hardware">
            <label
                v-for="device in availableDevices"
                :key="device.id"
                class="flex items-center gap-2 p-1 rounded hover:bg-white text-xs cursor-pointer"
            >
                <input
                    type="checkbox"
                    :value="device.id"
                    v-model="form.device_ids"
                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                />
                <span class="font-medium text-slate-800">{{ device.name }}</span>
                <span class="font-mono text-[10px] text-slate-500">({{ device.device_id }})</span>
            </label>
        </div>
    </fieldset>
    ```

- **Component / File:** `resources/js/components/settings/AccessGroupManager.vue:182`
  - **Category:** `Interaction & a11y`
  - **Problem Statement:** The access control group creation/editing dialog at lines 182-342 lacked a semantic `<form>` element, leaving keyboard navigation without standard Enter-key submission and breaking assistive technology form mode recognition. Additionally, mandatory fields (Group Name and Zone Code) lacked `aria-required="true"` and had no inline validation feedback to visibly flag empty or erroneous inputs.
  - **User Impact:** Keyboard users had to tab all the way to the submit button to save, screen readers could not communicate required fields to visually impaired users, and invalid inputs did not visibly highlight the offending fields.
  - **Refactored Implementation:**
    ```vue
    <form @submit.prevent="saveGroup" class="space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label for="group-name" class="block text-xs font-semibold text-slate-700">Group / Zone Name <span class="text-rose-500">*</span></label>
          <input
            id="group-name"
            v-model="form.name"
            type="text"
            required
            aria-required="true"
            :aria-invalid="errors.name ? 'true' : 'false'"
            :aria-describedby="errors.name ? 'group-name-error' : undefined"
            placeholder="e.g. Data Center Secure Zone"
            class="w-full mt-1 bg-white border rounded-lg px-3 py-2 text-xs text-slate-900 focus:outline-none focus:ring-2"
            :class="errors.name ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' : 'border-slate-200 focus:border-indigo-500 focus:ring-indigo-500/20'"
            @input="errors.name = ''"
          />
          <p v-if="errors.name" id="group-name-error" class="text-[11px] text-rose-600 mt-1 flex items-center gap-1 font-medium" role="alert">
            <span aria-hidden="true">⚠️</span>
            <span>{{ errors.name }}</span>
          </p>
        </div>

        <div>
          <label for="group-code" class="block text-xs font-semibold text-slate-700">Zone Code <span class="text-rose-500">*</span></label>
          <input
            id="group-code"
            v-model="form.code"
            type="text"
            required
            aria-required="true"
            :aria-invalid="errors.code ? 'true' : 'false'"
            :aria-describedby="errors.code ? 'group-code-error' : undefined"
            placeholder="e.g. ZONE-DC-01"
            class="w-full mt-1 bg-white border rounded-lg px-3 py-2 text-xs text-slate-900 font-mono focus:outline-none focus:ring-2"
            :class="errors.code ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' : 'border-slate-200 focus:border-indigo-500 focus:ring-indigo-500/20'"
            @input="errors.code = ''"
          />
          <p v-if="errors.code" id="group-code-error" class="text-[11px] text-rose-600 mt-1 flex items-center gap-1 font-medium" role="alert">
            <span aria-hidden="true">⚠️</span>
            <span>{{ errors.code }}</span>
          </p>
        </div>
      </div>
      ...
      <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
        <button type="button" @click="showModal = false" class="...">Cancel</button>
        <button type="submit" :disabled="saving" class="...">Save</button>
      </div>
    </form>
    ```

- **Component / File:** `resources/js/components/schedules/HolidayCalendar.vue:88`
  - **Category:** `Responsive / Layout`
  - **Problem Statement:** The month view enforces a rigid 7-column layout (`grid grid-cols-7 min-h-[480px]`) without horizontal scroll handling on mobile viewports (<640px). Furthermore, the category color legend at line 74 is hidden on mobile screens (`hidden sm:flex`), completely removing visual category context for mobile users.
  - **User Impact:** Mobile viewports experience crushed calendar cells, clipped date badges, and no accessible explanation of holiday types (Public vs Company vs Floater).
  - **Refactored Implementation:**
    ```vue
    <!-- Responsive Month Grid Wrapper -->
    <div v-if="store.calendarViewMode === 'month'" class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Responsive Mobile Legend -->
        <div class="p-3 border-b border-slate-100 sm:hidden flex flex-wrap gap-2 text-[10px]">
            <span class="flex items-center gap-1 text-rose-700 font-medium">
                <span class="w-2 h-2 rounded-full bg-rose-500" aria-hidden="true"></span> Public Holiday
            </span>
            <span class="flex items-center gap-1 text-indigo-700 font-medium">
                <span class="w-2 h-2 rounded-full bg-indigo-500" aria-hidden="true"></span> Company Observance
            </span>
            <span class="flex items-center gap-1 text-amber-700 font-medium">
                <span class="w-2 h-2 rounded-full bg-amber-500" aria-hidden="true"></span> Optional Floater
            </span>
        </div>

        <div class="overflow-x-auto">
            <div class="min-w-[580px]">
                <div role="row" class="grid grid-cols-7 border-b border-slate-200 bg-slate-50/80 text-center py-2.5 text-xs font-bold text-slate-600">
                    <div role="columnheader" aria-label="Sunday">Sun</div>
                    <div role="columnheader" aria-label="Monday">Mon</div>
                    <div role="columnheader" aria-label="Tuesday">Tue</div>
                    <div role="columnheader" aria-label="Wednesday">Wed</div>
                    <div role="columnheader" aria-label="Thursday">Thu</div>
                    <div role="columnheader" aria-label="Friday">Fri</div>
                    <div role="columnheader" aria-label="Saturday">Sat</div>
                </div>
                <!-- 7-Column Grid Cells -->
            </div>
        </div>
    </div>
    ```

- **Component / File:** `resources/js/components/schedules/HolidayCalendar.vue:146`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** In list view mode, table header cells (`<th>` lines 146-150) lack `scope="col"` attributes. The edit and delete action buttons (lines 173-185) contain bare emoji characters (`✏️`, `🗑️`) with zero accessible names (`aria-label`) or text content.
  - **User Impact:** Screen readers announce unlabeled button triggers or emoji unicode descriptions ("pencil", "wastebasket") without informing the user which holiday record is targeted.
  - **Refactored Implementation:**
    ```vue
    <thead class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
        <tr>
            <th scope="col" class="px-5 py-3.5">Holiday Name</th>
            <th scope="col" class="px-4 py-3.5">Date</th>
            <th scope="col" class="px-4 py-3.5">Category</th>
            <th scope="col" class="px-4 py-3.5">Recurrence</th>
            <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
        </tr>
    </thead>
    <!-- Action Buttons with Contextual Accessible Names -->
    <td class="px-5 py-3.5 text-right space-x-1">
        <button
            type="button"
            @click="editHoliday(h)"
            :aria-label="`Edit holiday ${h.name} (${h.date})`"
            class="p-1.5 text-indigo-600 hover:bg-indigo-50 rounded-lg cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
            <span aria-hidden="true">✏️</span>
        </button>
        <button
            type="button"
            @click="deleteHoliday(h)"
            :aria-label="`Delete holiday ${h.name} (${h.date})`"
            class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
        >
            <span aria-hidden="true">🗑️</span>
        </button>
    </td>
    ```

- **Component / File:** `resources/js/components/employees/EmployeeProfileModal.vue:28`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** The employee profile header image (line 28) and facial template preview (line 212) use generic, uninformative alternative text (`alt="Employee Profile"` and `alt="Enrolled Facial Template"`).
  - **User Impact:** Assistive technology users cannot verify which employee's biometric record or profile photo is being displayed.
  - **Refactored Implementation:**
    ```vue
    <!-- Profile Avatar with Contextual Alt Text -->
    <img
        v-if="employee.avatar || employee.personnel?.photo_base64"
        :src="employee.avatar || employee.personnel?.photo_base64"
        :alt="`Profile photo of ${employee.first_name} ${employee.last_name}`"
        class="w-full h-full object-cover"
    />
    <!-- Biometric Template Photo -->
    <img
        v-if="employee.personnel?.photo_base64 || employee.avatar"
        :src="employee.personnel?.photo_base64 || employee.avatar"
        :alt="`Facial biometric enrollment template for ${employee.first_name} ${employee.last_name}`"
        class="w-full h-full object-cover"
    />
    ```

- **Component / File:** `resources/js/components/employees/EmployeeProfileModal.vue:90`
  - **Category:** `Responsive / Layout`
  - **Problem Statement:** The Personal and Employment detail tabs (lines 90 and 127) use rigid two-column grids (`grid grid-cols-2 gap-4`), and the Shift Schedule metrics card (line 183) uses a rigid three-column grid (`grid grid-cols-3 gap-3`). On mobile screens (<640px), numbers, phone formats, and long email strings are squashed or truncated.
  - **User Impact:** Mobile users experience overlapping layout elements and clipped text in personal data fields.
  - **Refactored Implementation:**
    ```vue
    <!-- Mobile-First Responsive Grids -->
    <div
        v-if="activeTab === 'personal'"
        role="tabpanel"
        id="profile-panel-personal"
        aria-labelledby="profile-tab-personal"
        class="grid grid-cols-1 sm:grid-cols-2 gap-3"
    >
        <!-- Form field cards -->
    </div>

    <!-- Responsive Shift Metrics -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
        <!-- Metric cards -->
    </div>
    ```

- **Component / File:** `resources/js/components/schedules/ShiftAssignment.vue:125`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Date inputs for "Effective From" and "Effective To" (lines 125-142) have plain `<label>` elements without `for` attributes and `<input>` elements without `id` attributes. Additionally, the mandatory "Effective From" input lacks `aria-required="true"`.
  - **User Impact:** Screen readers focusing on date inputs do not announce the field's purpose, preventing blind users from knowing which date parameter they are configuring.
  - **Refactored Implementation:**
    ```vue
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="shift_effective_from" class="block font-semibold text-slate-700 mb-1">
                Effective From <span class="text-rose-500">*</span>
            </label>
            <input
                id="shift_effective_from"
                v-model="form.effective_from"
                type="date"
                required
                aria-required="true"
                class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
        </div>
        <div>
            <label for="shift_effective_to" class="block font-semibold text-slate-700 mb-1">
                Effective To (Leave empty for indefinite)
            </label>
            <input
                id="shift_effective_to"
                v-model="form.effective_to"
                type="date"
                placeholder="Indefinite"
                class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
        </div>
    </div>
    ```

- **Component / File:** `resources/js/components/schedules/ShiftAssignment.vue:180`
  - **Category:** `Interaction & a11y`
  - **Problem Statement:** The "Apply Shift Assignment" submission button lacked visual spinner feedback during active asynchronous store saving, and lacked live screen reader status announcements (`role="status"`, `aria-live="polite"`).
  - **User Impact:** Users on slower network connections were unsure if their shift assignment request was processing, and visually impaired users were not notified when schedule saving began.
  - **Refactored Implementation:**
    ```vue
    <button
        type="submit"
        :disabled="scheduleStore.saving"
        class="px-6 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-xl shadow-xs transition-colors cursor-pointer flex items-center gap-2"
    >
        <svg v-if="scheduleStore.saving" class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
        </svg>
        <span v-if="scheduleStore.saving" class="sr-only" role="status" aria-live="polite">Assigning shift schedules...</span>
        <span v-if="scheduleStore.saving">Assigning Schedules...</span>
        <span v-else>Apply Shift Assignment</span>
    </button>
    ```

- **Component / File:** `resources/js/components/settings/DepartmentManager.vue:64`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Table header cells (`<th>`) across the Departments, Designations, and Locations tabs (lines 64-69, 112-115, 150-155) lack the WCAG-mandated `scope="col"` attribute, and table action buttons have non-contextual text labels.
  - **User Impact:** Assistive screen reading software cannot determine whether a header belongs to a column or a row, compromising table navigation.
  - **Refactored Implementation:**
    ```vue
    <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] font-semibold border-b border-slate-200">
        <tr>
            <th scope="col" class="py-3 px-4">Code</th>
            <th scope="col" class="py-3 px-4">Department Name</th>
            <th scope="col" class="py-3 px-4">Parent Department</th>
            <th scope="col" class="py-3 px-4">Department Head</th>
            <th scope="col" class="py-3 px-4 text-center">Sub-Depts</th>
            <th scope="col" class="py-3 px-4 text-right">Actions</th>
        </tr>
    </thead>
    ```

- **Component / File:** `resources/js/components/visitors/WatchlistManager.vue:25`
  - **Category:** `Interaction Design`
  - **Problem Statement:** During component mount, `allVisitors` is asynchronously fetched, but before the network response resolves, `blockedVisitors.length === 0` evaluates to true, causing a premature flash of the empty state (`"Security watchlist is clean. No individuals currently blocked."`).
  - **User Impact:** Users experience a misleading false state where security watchlist data appears clean before abruptly popping into view when the API request completes.
  - **Refactored Implementation:**
    ```vue
    <tbody class="divide-y divide-slate-100">
        <!-- Loading Skeleton Rows -->
        <template v-if="loading">
            <tr v-for="i in 3" :key="`skel-watch-${i}`" class="animate-pulse motion-reduce:animate-none">
                <td class="px-4 py-3"><div class="h-4 bg-slate-200 rounded w-36"></div></td>
                <td class="px-4 py-3"><div class="h-4 bg-slate-200 rounded w-24"></div></td>
                <td class="px-4 py-3"><div class="h-4 bg-slate-200 rounded w-48"></div></td>
                <td class="px-4 py-3 text-right"><div class="h-4 bg-slate-200 rounded w-16 ml-auto"></div></td>
            </tr>
        </template>
        <!-- Empty State Only When Resolved -->
        <tr v-else-if="blockedVisitors.length === 0" class="text-center">
            <td colspan="4" class="py-8 text-slate-500 text-xs">Security watchlist is clean. No individuals currently blocked.</td>
        </tr>
        <!-- Data Rows -->
    </tbody>
    ```

- **Component / File:** `resources/js/components/HistoricalBackfillModal.vue:179`
  - **Category:** `Visual Polish`
  - **Problem Statement:** The submission button uses an animated spinning emoji (`<span v-if="loading" class="animate-spin text-sm">⏳</span>`) as a loading state indicator. Rotating emojis render inconsistently across operating systems and vocalize unexpectedly on assistive technologies.
  - **User Impact:** Users see an unpolished visual artifact that stutters during rotation, while screen readers vocalize "hourglass" repeatedly.
  - **Refactored Implementation:**
    ```vue
    <button
        type="button"
        @click="submitBackfill"
        :disabled="loading"
        class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm disabled:opacity-50 transition-all flex items-center gap-2 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
    >
        <svg v-if="loading" class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
        </svg>
        <span>{{ loading ? 'Requesting Backfill...' : '🚀 Start Historical Backfill' }}</span>
        <span v-if="loading" class="sr-only" role="status" aria-live="polite">Requesting historical backfill from edge camera...</span>
    </button>
    ```

- **Component / File:** `resources/js/components/settings/SystemSettings.vue:102`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Line 102 uses an unassociated `<label class="block font-semibold text-slate-700 mb-1.5">Standard Weekend / Rest Days</label>` tag above a group of checkboxes. In addition, the 7 checkbox controls are placed in a horizontal `flex items-center gap-3` row without `flex-wrap`, which overflows the container on viewports under 640px.
  - **User Impact:** Assistive technologies fail to associate the group instruction with individual checkboxes, and mobile users experience horizontal layout breaks.
  - **Refactored Implementation:**
    ```vue
    <!-- Semantic Fieldset & Responsive Checkbox Wrap -->
    <fieldset class="pt-3">
        <legend class="block text-xs font-semibold text-slate-700 mb-1.5">Standard Weekend / Rest Days</legend>
        <div class="flex flex-wrap items-center gap-3 text-xs" role="group" aria-label="Rest days of the week">
            <label v-for="day in daysOfWeek" :key="day.val" class="flex items-center gap-1.5 text-slate-700 cursor-pointer">
                <input
                    type="checkbox"
                    :value="day.val"
                    v-model="weekendDays"
                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5 cursor-pointer"
                />
                <span>{{ day.name }}</span>
            </label>
        </div>
    </fieldset>
    ```

- **Component / File:** `resources/js/components/leave/LeaveRequestForm.vue:9`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Line 9 renders `<button @click="close" class="text-slate-400 hover:text-slate-700 font-bold p-1 cursor-pointer">✕</button>` without an explicit `type="button"` and without an accessible name (`aria-label="Close leave request dialog"`). Under WCAG 2.1 Criteria 4.1.2 (Name, Role, Value) and 1.1.1 (Non-text Content), screen readers vocalize the raw Unicode symbol "multiplication sign" or a generic unlabeled button. Furthermore, during form submission (line 51), while a spinner appears, assistive technologies receive no live status announcement (`role="status"`, `aria-live="polite"`).
  - **User Impact:** Screen reader users are unable to discern the dismissive action of the close button, hearing only "multiplication sign button". Users with visual impairments also receive no verbal confirmation that their leave submission has been transmitted and is currently being processed by the server.
  - **Refactored Implementation:**
    ```vue
    <!-- Accessible Modal Header Close Button -->
    <button
        type="button"
        @click="close"
        aria-label="Close leave request dialog"
        class="text-slate-400 hover:text-slate-700 font-bold p-1 cursor-pointer rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500"
    >
        <span aria-hidden="true">✕</span>
    </button>
    ```

- **Component / File:** `resources/js/components/schedules/ShiftAssignment.vue:56`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** In lines 56-72, the "2. Assignment Scope" control uses generic `<button>` elements in a `flex gap-2` container to toggle between `scopeMode = 'department'` and `scopeMode = 'employee'`. It lacks ARIA tab or radio group semantics (`role="tablist"` / `role="tab"` with `aria-selected`, or `role="group"` with `aria-pressed`), and the subsequent selection containers (lines 76 and 97) lack corresponding `role="tabpanel"` associations and programmatic relationships.
  - **User Impact:** Screen reader users are unable to determine which scope option is currently selected or that toggling the button alters the form fields presented below. Keyboard navigation also lacks standard tab or arrow-key conventions.
  - **Refactored Implementation:**
    ```vue
    <!-- Accessible Scope Selector with Tablist Pattern -->
    <div role="tablist" aria-label="Assignment scope selector" class="flex gap-2">
        <button
            type="button"
            role="tab"
            id="tab-scope-department"
            :aria-selected="scopeMode === 'department'"
            aria-controls="panel-scope-department"
            @click="scopeMode = 'department'"
            class="flex-1 py-2 text-xs font-semibold rounded-xl border transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            :class="scopeMode === 'department' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
        >
            <span aria-hidden="true">🏢</span> By Department
        </button>
        <button
            type="button"
            role="tab"
            id="tab-scope-employee"
            :aria-selected="scopeMode === 'employee'"
            aria-controls="panel-scope-employee"
            @click="scopeMode = 'employee'"
            class="flex-1 py-2 text-xs font-semibold rounded-xl border transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            :class="scopeMode === 'employee' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
        >
            <span aria-hidden="true">👤</span> Individual Staff
        </button>
    </div>
    ```

- **Component / File:** `resources/js/views/StrangerSnapsMonitor.vue:126`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** The live incoming stream carousel (lines 126-135) uses non-semantic `<div>` tags decorated with `role="button"` and `tabindex="0"`, but only handles `@keydown.enter`. Under WAI-ARIA Authoring Practices (WAPG 2.1), interactive button elements must support both `Enter` and `Space` (`@keydown.space.prevent`). When keyboard-only users press the Spacebar to trigger inspection on a focused snap, the browser scrolls the page downward instead of opening the inspection modal. Additionally, lines 170 and 179 feature nested clickable elements.
  - **User Impact:** Keyboard navigation is broken for users relying on the standard Spacebar activation convention. Pressing Space scrolls the viewport, disorienting the user and failing to open the modal.
  - **Refactored Implementation:**
    ```vue
    <!-- Semantic Carousel Item with Native Button Semantics -->
    <button
        v-for="snap in store.strangerSnaps.slice(0, 10)"
        :key="'live-' + (snap.id || snap.captured_at)"
        type="button"
        :aria-label="`Inspect stranger face snapshot captured by camera ${snap.device_id} at ${formatTime(snap.captured_at)}`"
        class="shrink-0 w-36 bg-white border border-amber-300 rounded-xl p-2 cursor-pointer hover:border-amber-500 text-left transition-all group shadow-xs hover:shadow-md focus:outline-none focus:ring-2 focus:ring-amber-500"
        @click="openImageModal(snap.snap_pic_url, snap.scene_pic_url, snap.device_id, snap.captured_at, snap.alarm_action)"
    >
        <div class="w-full h-24 rounded-lg bg-slate-100 overflow-hidden relative border border-slate-200">
            <img v-if="snap.snap_pic_url" :src="formatMediaUrl(snap.snap_pic_url)" alt="" class="w-full h-full object-cover group-hover:scale-105 transition-transform" />
            <div v-else class="w-full h-full flex items-center justify-center text-[10px] text-slate-400 font-mono">NO PIC</div>
            <div v-if="snap.is_no_mask === 1" class="absolute bottom-0 right-0 bg-amber-500 text-black text-[8px] px-1 font-bold rounded-tl">NO MASK</div>
        </div>
        <div class="mt-1.5">
            <div class="text-[11px] font-bold text-amber-900 truncate">Cam: {{ snap.device_id }}</div>
            <div class="text-[10px] text-slate-500 font-mono">{{ formatTime(snap.captured_at) }}</div>
        </div>
    </button>
    ```

- **Component / File:** `resources/js/views/DeviceManager.vue:219`
  - **Category:** `Responsive / Layout`
  - **Problem Statement:** In device fleet cards (line 219), the secondary action controls are constrained by `sm:grid sm:grid-cols-5 gap-1.5`. On small-to-medium viewports (640px to 800px) when two card columns are displayed side-by-side, each column in the 5-column button grid is compressed to less than 36px wide. This causes text truncation ("Check", "Import", "Audit", "Backfill", "Config") and violates WCAG 2.5.5 / 2.5.8 Target Size guidelines (minimum 44x44px or 24x24px with sufficient spacing).
  - **User Impact:** Touch screen users on mobile and tablet devices suffer frequent mis-taps due to compressed hit areas, and button labels overlap or truncate illegibly.
  - **Refactored Implementation:**
    ```vue
    <!-- Responsive Multi-Row Action Buttons Grid -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 pt-2 border-t border-slate-100">
        <button 
            type="button"
            @click="testConnection(device)" 
            :disabled="testingId === device.id"
            :aria-label="`Check status for ${device.name}`"
            class="min-h-[44px] py-2 px-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200 transition-colors disabled:opacity-50 cursor-pointer flex items-center justify-center gap-1.5 shadow-xs focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
            <span aria-hidden="true">🔍</span>
            <span>{{ testingId === device.id ? 'Checking...' : 'Check' }}</span>
        </button>
        <button 
            type="button"
            @click="importPersonnelFromCamera(device)"
            :disabled="importingId === device.id"
            :aria-label="`Import personnel library from ${device.name}`"
            class="min-h-[44px] py-2 px-2.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold rounded-lg border border-emerald-200 transition-colors disabled:opacity-50 cursor-pointer flex items-center justify-center gap-1.5 shadow-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"
        >
            <span aria-hidden="true">📥</span>
            <span>{{ importingId === device.id ? 'Importing...' : 'Import' }}</span>
        </button>
        <button 
            type="button"
            @click="auditCameraFaces(device)"
            :aria-label="`Audit face synchronization for ${device.name}`"
            class="min-h-[44px] py-2 px-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200 transition-colors cursor-pointer flex items-center justify-center gap-1.5 shadow-xs focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
            <span aria-hidden="true">👥</span>
            <span>Audit</span>
        </button>
        <button 
            type="button"
            @click="openBackfillModal(device)"
            :aria-label="`Backfill historical logs for ${device.name}`"
            class="min-h-[44px] py-2 px-2.5 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-semibold rounded-lg border border-amber-200 transition-colors cursor-pointer flex items-center justify-center gap-1.5 shadow-xs focus:outline-none focus:ring-2 focus:ring-amber-500"
        >
            <span aria-hidden="true">📥</span>
            <span>Backfill</span>
        </button>
        <button 
            type="button"
            @click="openEditModal(device)"
            :aria-label="`Configure settings for ${device.name}`"
            class="col-span-2 sm:col-span-1 min-h-[44px] py-2 px-2.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-semibold rounded-lg border border-indigo-200 transition-colors cursor-pointer flex items-center justify-center gap-1.5 shadow-xs focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
            <span aria-hidden="true">⚙️</span>
            <span>Config</span>
        </button>
    </div>
    ```

- **Component / File:** `resources/js/components/settings/SystemSettings.vue:134`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Lines 134-184 contain three custom toggle switches (`visitor.require_photo`, `visitor.require_nda`, `visitor.enroll_face_to_camera`) implementing `role="switch"` and `:aria-checked`. However, their accessible names are set to raw developer keys (`aria-label="visitor require photo"`, `aria-label="visitor require nda"`, `aria-label="visitor enroll face to camera"`), violating WCAG 2.1 Criteria 4.1.2. Additionally, none of the switches provide visible focus ring classes (`focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2`).
  - **User Impact:** Assistive technology users hear awkward developer jargon without semantic context, and keyboard users navigating the settings interface lose visual track of focus when tabbing over the policy toggles.
  - **Refactored Implementation:**
    ```vue
    <!-- Accessible Switch with Explicit Label Association & Visible Focus -->
    <div class="flex items-center justify-between py-2 border-b border-slate-100">
        <div id="switch-lbl-photo">
            <div class="text-xs font-bold text-slate-800">Mandatory Webcam Face Photo on Check-In</div>
            <div class="text-[11px] text-slate-500">Enforce capturing visitor photo before issuing visitor badge</div>
        </div>
        <button
            type="button"
            role="switch"
            :aria-checked="Boolean(settings['visitor.require_photo'])"
            aria-labelledby="switch-lbl-photo"
            @click="settings['visitor.require_photo'] = !settings['visitor.require_photo']"
            class="relative inline-flex h-5 w-10 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
            :class="settings['visitor.require_photo'] ? 'bg-indigo-600' : 'bg-slate-300'"
        >
            <span
                class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                :class="settings['visitor.require_photo'] ? 'translate-x-5' : 'translate-x-0'"
            />
        </button>
    </div>
    ```

- **Component / File:** `resources/js/views/LiveTelemetry.vue:118`
  - **Category:** `Visual Polish`
  - **Problem Statement:** Facial crop and snapshot images (line 120: `<img v-if="log.snap_pic_url" :src="formatMediaUrl(log.snap_pic_url)" ...>`) lack explicit HTML `width="64"` and `height="64"` attributes and omit `loading="lazy"` / `decoding="async"`. In a high-throughput biometric streaming environment where hundreds of WebSocket verification events arrive in rapid succession, the browser reflows each card upon asynchronous image decode, causing severe Cumulative Layout Shift (CLS).
  - **User Impact:** Users viewing the live verification feed experience continuous jumping and jarring vertical page shifts as verification events stream in, leading to visual disorientation and accidental mis-clicks.
  - **Refactored Implementation:**
    ```vue
    <!-- CLS-Resistant Image Thumbnail with Explicit Dimensions & Decoding -->
    <button 
        type="button"
        @click="openImageModal(log.snap_pic_url, log.scene_pic_url, log.person_name)"
        :aria-label="`Inspect snapshot for ${log.person_name || 'Unregistered Person'}`"
        class="relative w-16 h-16 rounded-lg bg-slate-100 border border-slate-200 overflow-hidden shrink-0 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 aspect-square"
    >
        <img 
            v-if="log.snap_pic_url" 
            :src="formatMediaUrl(log.snap_pic_url)" 
            :alt="`Snapshot of ${log.person_name || 'person'}`" 
            width="64"
            height="64"
            loading="lazy"
            decoding="async"
            class="w-full h-full object-cover hover:scale-105 transition-transform" 
        />
        <div v-else class="w-full h-full flex items-center justify-center text-xs text-slate-400 font-mono" aria-hidden="true">NO PIC</div>
        <div v-if="log.is_no_mask === 1" class="absolute bottom-0 right-0 bg-amber-500 text-black text-[9px] px-1 font-bold rounded-tl">NO MASK</div>
    </button>
    ```

- **Component / File:** `resources/js/components/leave/LeaveRequestForm.vue:33`
  - **Category:** `Responsive / Layout`
  - **Problem Statement:** Lines 33-42 arrange the "Start Date" and "End Date" date pickers inside a rigid `<div class="grid grid-cols-2 gap-4">` without a mobile-first column definition (`grid-cols-1 sm:grid-cols-2`). On small smartphone viewports (<400px), native browser date inputs (especially on WebKit/iOS) exceed the available column width, overflowing the modal boundary or truncating the day/month/year spin buttons.
  - **User Impact:** Mobile users on phones cannot properly tap or read the date values when applying for leave, causing input errors and layout distortion.
  - **Refactored Implementation:**
    ```vue
    <!-- Mobile-First Responsive Date Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="start_date" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Start Date <span class="text-rose-500" aria-hidden="true">*</span></label>
            <input 
                id="start_date" 
                v-model="form.start_date" 
                type="date" 
                required 
                aria-required="true" 
                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer" 
            />
        </div>
        <div>
            <label for="end_date" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">End Date <span class="text-rose-500" aria-hidden="true">*</span></label>
            <input 
                id="end_date" 
                v-model="form.end_date" 
                type="date" 
                required 
                aria-required="true" 
                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-900 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer" 
            />
        </div>
    </div>
    ```

- **Component / File:** `resources/js/components/attendance/AttendanceDashboard.vue:140`
  - **Category:** `Interaction Design`
  - **Problem Statement:** In `AttendanceDashboard.vue`, when the Live Attendance Clock-In Stream receives empty data or during initial mount before WebSocket subscription connects, the stream container renders without an explicit zero-state guide or visual feedback explaining that incoming live events will appear when cameras detect verified personnel.
  - **User Impact:** Operators logging in during low-activity periods or off-hours see an empty void without reassurance that real-time MQTT/WebSocket event listeners are active.
  - **Refactored Implementation:**
    ```vue
    <!-- Zero-State Live Stream Empty Container -->
    <div v-if="clockInStream.length === 0" class="py-12 flex flex-col items-center justify-center text-center p-6 bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
        <div class="w-10 h-10 rounded-full bg-indigo-50 flex items-center justify-center text-indigo-600 mb-2">
            <svg class="w-5 h-5 animate-pulse motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </div>
        <p class="text-xs font-semibold text-slate-700">Waiting for live biometric verification events...</p>
        <p class="text-[11px] text-slate-400 mt-1 max-w-xs">Edge cameras stream clock-in telemetry instantly via MQTT and WebSockets when staff authenticate.</p>
    </div>
    ```

---

### Phase 7 Audit Findings (Sections 48–52)

- **Component / File:** `resources/js/views/StrangerSnapsMonitor.vue:287-305, 519`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** In Table Mode, all five `<th>` elements (`lines 287-291`) omit `scope="col"`, and line 305 binds `@click="openImageModal(...)"` directly to a non-semantic `<tr>` without keyboard focus or keydown activation (duplicating the nested thumbnail `<button>`). Additionally, line 519 renders an `<input type="file" accept="image/*">` inside the Enroll Stranger modal without an associated `<label>` or `aria-label`.
  - **User Impact:** Screen reader users cannot reliably navigate column headers, keyboard-only users cannot activate the row click handler, and assistive technology announces the file input generically without describing its purpose.
  - **Refactored Implementation:**
    ```vue
    <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
      <tr>
        <th scope="col" class="py-3 px-4">Face Crop</th>
        <th scope="col" class="py-3 px-4">Timestamp</th>
        <th scope="col" class="py-3 px-4">Camera</th>
        <th scope="col" class="py-3 px-4">Alarm / Flags</th>
        <th scope="col" class="py-3 px-4 text-right">Actions</th>
      </tr>
    </thead>
    <!-- Remove @click from <tr>; keep explicit <button> triggers inside cells -->
    <label for="enroll-face-photo" class="sr-only">Upload replacement biometric face photo</label>
    <input
      id="enroll-face-photo"
      type="file"
      accept="image/*"
      @change="onEnrollFileSelected"
      class="text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer"
    />
    ```

- **Component / File:** `resources/js/components/settings/DepartmentManager.vue:273-298, 359-399`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** The Organization Profile form (`lines 273-292`) has four `<label>` tags missing `for` attributes and inputs missing `id` attributes, and is not wrapped in a `<form @submit.prevent>`. Inside the Department and Designation modals (`lines 359-360, 382-394`), `Head of Department`, `Hierarchy Level`, and `Description` lack `for`/`id` associations, the modals lack `<form @submit.prevent>`, `@click.self` backdrop dismissal, and close buttons, and the Designation save button (`line 398`) has no `:disabled` or loading state during submission.
  - **User Impact:** Screen readers cannot announce field labels on focus, keyboard users cannot submit forms with Enter, and repeated clicks on "Save Title" during slow network requests can trigger duplicate API mutations.
  - **Refactored Implementation:**
    ```vue
    <form @submit.prevent="saveOrganization" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 shadow-xs max-w-3xl space-y-6">
      <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-3">Organization Identity &amp; Information</h4>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label for="org-profile-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Company / Organization Name *</label>
          <input id="org-profile-name" v-model="orgForm.name" type="text" required aria-required="true" class="w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500" />
        </div>
        <div>
          <label for="org-profile-code" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Organization Code *</label>
          <input id="org-profile-code" v-model="orgForm.code" type="text" required aria-required="true" class="w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500" />
        </div>
      </div>
      <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex justify-end">
        <button type="submit" :disabled="savingOrg" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-sm transition-all cursor-pointer disabled:opacity-50">
          {{ savingOrg ? 'Saving...' : 'Save Organization Profile' }}
        </button>
      </div>
    </form>
    ```

- **Component / File:** `resources/js/components/leave/LeaveApprovalQueue.vue:41-50, 96-99`
  - **Category:** `Interaction Design`
  - **Problem Statement:** Async loading (`line 42`) renders a single plain-text row (`Loading leave requests...`) instead of 7-column skeleton rows, causing vertical layout shift when data arrives. The empty state (`line 45`) provides no visual guidance or quick-action CTA. Secondary employee metadata (`line 50`) and resolved/cancelled text (`lines 96, 99`) use `text-slate-400` on white surfaces (~2.54:1 contrast, failing WCAG 2.1 AA 4.5:1).
  - **User Impact:** Low-vision users struggle to read employee codes and statuses in Light mode, while all users experience table jumping during loading and lack a clear next action when the queue is empty.
  - **Refactored Implementation:**
    ```vue
    <tr v-if="leaveStore.loading" v-for="i in 5" :key="`leave-skel-${i}`" class="animate-pulse motion-reduce:animate-none" aria-hidden="true">
      <td class="px-4 py-3"><div class="h-4 w-32 bg-slate-200 dark:bg-slate-700 rounded"></div><div class="h-3 w-24 mt-1 bg-slate-100 dark:bg-slate-800 rounded"></div></td>
      <td class="px-4 py-3"><div class="h-5 w-20 bg-slate-200 dark:bg-slate-700 rounded-full"></div></td>
      <td class="px-4 py-3"><div class="h-4 w-36 bg-slate-200 dark:bg-slate-700 rounded"></div></td>
      <td class="px-4 py-3"><div class="h-4 w-12 bg-slate-200 dark:bg-slate-700 rounded"></div></td>
      <td class="px-4 py-3"><div class="h-4 w-40 bg-slate-200 dark:bg-slate-700 rounded"></div></td>
      <td class="px-4 py-3"><div class="h-5 w-16 bg-slate-200 dark:bg-slate-700 rounded-full"></div></td>
      <td class="px-4 py-3 text-right"><div class="h-6 w-28 ml-auto bg-slate-200 dark:bg-slate-700 rounded-lg"></div></td>
    </tr>
    <tr v-else-if="leaveStore.leaveRequests.length === 0">
      <td colspan="7" class="py-12 px-4 text-center">
        <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">No leave requests match the current filters.</p>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Adjust your status or leave type filters, or submit a new request.</p>
        <button type="button" @click="showRequestModal = true" class="mt-3 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg cursor-pointer">
          Apply Leave
        </button>
      </td>
    </tr>
    ```

- **Component / File:** `resources/js/components/attendance/EmployeeAttendanceCalendar.vue:63, 87-130`
  - **Category:** `Responsive / Layout`
  - **Problem Statement:** The monthly KPI strip (`line 63`) uses a rigid `grid-cols-4` without a mobile breakpoint, and the 7-column `role="grid"` calendar (`line 87`) lacks a horizontal scroll wrapper (`overflow-x-auto`), causing severe text wrapping and badge clipping on viewports `<640px`.
  - **User Impact:** Mobile HR administrators cannot read attendance KPIs or daily punch badges without content colliding or overflowing the modal container.
  - **Refactored Implementation:**
    ```vue
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center text-xs">
      <!-- Present, Absent, Late, Leave cards -->
    </div>
    <div class="overflow-x-auto -mx-2 px-2">
      <div
        role="grid"
        :aria-label="`Attendance calendar for ${currentMonthName} ${currentYear}`"
        :aria-busy="loading"
        class="space-y-1 min-w-[540px]"
      >
        <!-- 7-column calendar rows -->
      </div>
    </div>
    ```

- **Component / File:** `resources/js/components/schedules/ShiftManager.vue:125, 135, 160, 185` (and `ManualAttendanceEntry.vue:2, 42, 67`, `LeaveHub.vue:301, 365, 376`, `BulkCampaignProgressModal.vue:2, 75`)
  - **Category:** `Responsive / Layout`
  - **Problem Statement:** Multiple modal forms use fixed multi-column grids (`grid-cols-2` / `grid-cols-3`) without `grid-cols-1 sm:...` fallbacks, squeezing time/date/number inputs on narrow screens. Several modal backdrops (`ShiftManager.vue:125`, `ManualAttendanceEntry.vue:2`, `BulkCampaignProgressModal.vue:2`, `DeviceAuditModal.vue:4`, `AccessLogsHistory.vue:132`, `DeviceAlertsCenter.vue:407`) omit `tabindex="-1"`, `@click.self`, or programmatic focus-on-open, so `@keydown.escape` does not fire until the user manually focuses an element inside the dialog.
  - **User Impact:** Mobile users encounter clipped native date/time pickers, and keyboard users pressing Escape immediately after opening a modal cannot dismiss it.
  - **Refactored Implementation:**
    ```vue
    <div
      v-if="showModal"
      ref="modalRef"
      role="dialog"
      aria-modal="true"
      aria-labelledby="shift-modal-title"
      tabindex="-1"
      @click.self="closeModal"
      @keydown.escape="closeModal"
      class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
    >
      <!-- ... -->
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <!-- Grace Period, Early Out, Break Time -->
      </div>
    </div>
    ```

- **Component / File:** `resources/js/components/payroll/PayrollPayslipsTab.vue:15, 83-84` (and `PayrollRunsTab.vue:16-22`)
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** Row action buttons (`Preview` and `PDF`, `lines 83-84`) lack contextual `aria-label` attributes referencing `ps.payslip_number` or employee name, and the top-right `Refresh` buttons (`PayrollPayslipsTab.vue:15`, `PayrollRunsTab.vue:16`) do not bind `:disabled` to their loading flags.
  - **User Impact:** Screen reader users tabbing through the payslips table hear repeated ambiguous "Preview" and "PDF" buttons without row context, and users can double-trigger concurrent refresh requests.
  - **Refactored Implementation:**
    ```vue
    <button
      type="button"
      :disabled="payrollStore.loadingPayslips"
      @click="payrollStore.fetchPayslips()"
      class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer"
    >
      {{ payrollStore.loadingPayslips ? 'Refreshing...' : '↻ Refresh' }}
    </button>
    <!-- Row actions -->
    <button
      type="button"
      @click="openPreviewModal(ps)"
      :aria-label="`Preview payslip ${ps.payslip_number}`"
      class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
    >
      Preview
    </button>
    <button
      type="button"
      @click="payrollStore.downloadPayslip(ps)"
      :aria-label="`Download PDF for payslip ${ps.payslip_number}`"
      class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
    >
      PDF
    </button>
    ```

- **Component / File:** `resources/js/views/LoginPage.vue:154, 370-377`
  - **Category:** `Accessibility (a11y)`
  - **Problem Statement:** In `openResetTokenFlow()`, all four `<label>` elements (`lines 370-377`) omit `for="swal-reset-..."` attributes linking them to `#swal-reset-email`, `#swal-reset-token`, `#swal-reset-password`, and `#swal-reset-password-confirm`. Additionally, the Quick Fill Roles container (`line 154`) uses a rigid `grid-cols-2` without a mobile fallback.
  - **User Impact:** Assistive technology users resetting their password hear unlabeled input fields, and narrow mobile viewports squeeze the quick-fill role buttons.
  - **Refactored Implementation:**
    ```html
    <label for="swal-reset-email" style="font-size:11px;font-weight:600;">Email Address</label>
    <input id="swal-reset-email" type="email" required ... />
    <label for="swal-reset-token" style="font-size:11px;font-weight:600;">Reset Token</label>
    <input id="swal-reset-token" type="text" required ... />
    <label for="swal-reset-password" style="font-size:11px;font-weight:600;">New Password</label>
    <input id="swal-reset-password" type="password" required ... />
    <label for="swal-reset-password-confirm" style="font-size:11px;font-weight:600;">Confirm New Password</label>
    <input id="swal-reset-password-confirm" type="password" required ... />
    ```

- **Component / File:** `resources/js/components/visitors/VisitorCheckInWizard.vue:378` (and `App.vue:33`, `EmployeeDirectory.vue:333`, `PersonnelManager.vue:196`, `AccessLogsHistory.vue:87`, `DailyAttendanceRoster.vue:112`)
  - **Category:** `Visual Polish`
  - **Problem Statement:** `VisitorCheckInWizard.vue:378` renders a plain-text loading message (`Loading recent stranger snapshots...`) instead of skeleton cards matching the thumbnail picker grid. Across core views, avatar and biometric `<img>` elements omit explicit `width`, `height`, `loading="lazy"`, and `decoding="async"` attributes, contributing to Cumulative Layout Shift (CLS) as media decodes.
  - **User Impact:** Users see jarring layout reflows while avatars and snapshots load over WAN connections, and kiosk operators experience visual flicker when switching to the stranger snapshot picker.
  - **Refactored Implementation:**
    ```vue
    <!-- Skeleton grid in VisitorCheckInWizard.vue -->
    <div v-if="loadingSnaps" class="grid grid-cols-2 sm:grid-cols-4 gap-2 py-2" aria-hidden="true">
      <div v-for="i in 4" :key="`snap-skel-${i}`" class="aspect-square rounded-lg bg-slate-200 dark:bg-slate-700 animate-pulse motion-reduce:animate-none"></div>
    </div>
    <!-- CLS-safe avatar/snapshot image pattern -->
    <img
      :src="formatMediaUrl(person.photo_path)"
      :alt="`${person.name} profile photo`"
      width="40"
      height="40"
      loading="lazy"
      decoding="async"
      class="w-10 h-10 rounded-full object-cover"
    />
    ```


