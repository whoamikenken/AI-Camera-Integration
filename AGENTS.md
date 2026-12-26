# Agent & Developer Guidelines — Intelligent AI Camera Hub

This document provides repository conventions, verification commands, and mandatory frontend standards for all developers and AI coding agents working in `/home/ubuntu/AI-Camera-Integration`.

See `GEMINI.md` for the full system architecture (Laravel 13, Vue 3.5 Composition API, Pinia 4, Tailwind CSS v4, PostgreSQL 16, Redis, Reverb, and WAN MQTT telemetry/sync).

---

## 1. Mandatory Frontend Rule: Dark, Light, and System Theme Adherence

**ALL succeeding frontend work (new views, components, modals, forms, tables, charts, notifications, and refactors) MUST abide by the implemented Dark, Light, and System theme system.** Do not ship light-only or dark-only surfaces, hardcoded hex backgrounds/text colors that ignore the active theme, or unstyled native controls.

### 1.1 Theme Architecture & Contracts
1. **State Management (`resources/js/stores/themeStore.js`)**:
   - `useThemeStore` manages `mode` (`'light' | 'dark' | 'system'`), persisted under `localStorage` key `'camera_hub_theme'` (defaulting to `'system'`).
   - When `'system'` is active, `resolvedTheme` and `isDark` dynamically track `window.matchMedia('(prefers-color-scheme: dark)')` and update on live OS/browser changes as well as cross-tab `storage` events.
   - `applyTheme()` synchronizes `<html class="dark">`, `data-theme`, `data-theme-mode`, and `document.documentElement.style.colorScheme`.
   - Always guard browser/DOM APIs (`typeof window !== 'undefined'`, `typeof document !== 'undefined'`) so modules remain SSR/Node-safe.
   - Use `themeStore.isDark` for programmatic theme-dependent assets (such as `pinnacle-logo-light.svg` vs `pinnacle-logo-dark.svg`).

2. **User Theme Switcher (`resources/js/components/common/ThemeSwitcher.vue`)**:
   - Exposes a WAI-ARIA `role="radiogroup"` (`data-testid="theme-switcher"`) with `Light`, `Dark`, and `System` options (`theme-option-light`, `theme-option-dark`, `theme-option-system`) and keyboard arrow navigation.
   - Keep `ThemeSwitcher` accessible in both authenticated (`resources/js/App.vue` header) and unauthenticated (`resources/js/views/LoginPage.vue`) shells.

3. **Pre-Paint FOUC Prevention (`resources/views/welcome.blade.php`)**:
   - Keep the inline `<head>` pre-paint script before `@vite(...)` intact so `camera_hub_theme` and `prefers-color-scheme` apply `.dark`, `data-theme`, and `colorScheme` prior to first paint without violating `App\Http\Middleware\SecurityHeaders` CSP rules.
   - Keep `<body>` paired with `bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100`.

4. **Tailwind v4 Class-Based Variant & Semantic Tokens (`resources/css/app.css`)**:
   - Tailwind CSS v4 uses `@custom-variant dark (&:where(.dark, .dark *));` so `dark:` utilities strictly follow `.dark` on `<html>` (supporting manual Light on Dark OS and manual Dark on Light OS, as well as System mode).
   - Semantic CSS custom properties (`--surface-canvas`, `--surface-card`, `--surface-subtle`, `--border-subtle`, `--text-primary`, `--text-secondary`, `--text-muted`, scrollbar tokens) and `color-scheme: light` / `color-scheme: dark` are defined on `:root` and `:root.dark`. Use these tokens for custom CSS, scrollbars, and native form popup styling.
   - Preserve `@media print` overrides (such as `#printable-badge` in `VisitorBadge.vue`) so printable artifacts render crisp dark ink on white paper regardless of the active UI theme.

5. **SweetAlert2 Dialogs & Toasts (`resources/js/utils/notify.js`)**:
   - Never call native `window.confirm()` or hardcode light-only SweetAlert2 colors.
   - Always use `notify` (`resources/js/utils/notify.js`), which resolves light/dark dialog and toast styling dynamically at invocation time via `getSwalThemeConfig()` and `buttonsStyling: false`.

### 1.2 Standard Light → Dark Class Pairings
Every new or modified `.vue` template must pair light utilities with their production dark counterparts:

| Element / Surface | Light Classes | Required Dark Classes |
| :--- | :--- | :--- |
| Page / App Canvas | `bg-slate-50` | `dark:bg-slate-950` |
| Card / Panel / Modal / Sidebar | `bg-white` | `dark:bg-slate-900` |
| Sticky / Translucent Header | `bg-white/90` | `dark:bg-slate-900/90` |
| Inset / Table Header / Muted Box | `bg-slate-50` / `bg-slate-100` | `dark:bg-slate-800/70` / `dark:bg-slate-800` |
| Hover Row / Subtle Button Hover | `hover:bg-slate-50` / `hover:bg-slate-100` | `dark:hover:bg-slate-800/80` / `dark:hover:bg-slate-700` |
| Borders & Dividers | `border-slate-200` / `border-slate-100` / `divide-slate-100` | `dark:border-slate-800` / `dark:border-slate-700` / `dark:divide-slate-800` |
| Primary Text | `text-slate-900` / `text-slate-800` | `dark:text-slate-100` / `dark:text-slate-200` |
| Secondary Body / Table Text | `text-slate-700` / `text-slate-600` | `dark:text-slate-300` |
| Muted / Caption / Label Text | `text-slate-500` / `text-slate-400` | `dark:text-slate-400` / `dark:text-slate-500` |
| Inputs / `<select>` / `<textarea>` | `bg-white border-slate-200 text-slate-900 placeholder-slate-400` | `dark:bg-slate-800 dark:border-slate-700 dark:text-slate-100 dark:placeholder-slate-500` |
| Skeleton Placeholders | `bg-slate-200` / `bg-slate-100` | `dark:bg-slate-700` / `dark:bg-slate-800` |
| Modal Backdrop | `bg-slate-900/60` | `dark:bg-slate-950/80` |
| Semantic Badges (`indigo`, `emerald`, `rose`, `amber`, `sky`) | `bg-*-50 text-*-700 border-*-200` | `dark:bg-*-500/15 dark:text-*-300 dark:border-*-500/30` |
| Solid Dark Buttons (`bg-slate-900 text-white`) | `bg-slate-900 hover:bg-slate-800 text-white` | `dark:bg-indigo-600 dark:hover:bg-indigo-500` or `dark:bg-slate-700 dark:hover:bg-slate-600` |

### 1.3 Mandatory Verification Checklist for Frontend Changes
Before completing any frontend task, verify:
1. Both **Light** and **Dark** modes (including **System** mode tracking `prefers-color-scheme`) render with accessible contrast (no dark-on-dark text, no light-on-light controls, no unstyled white islands in dark mode).
2. All interactive states (`hover`, `focus-visible`, `disabled`, switches `role="switch"`, checkboxes, `<select>` options, date/time pickers, modals, and skeletons) are legible and include `motion-reduce:animate-none` on animations.
3. All layout and WAI-ARIA contracts in `tests/Feature/Milestone5LayoutAndA11yChallengeTest.php` and `tests/Feature/ThemeSystemContractTest.php` remain passing.
4. `npm run build` succeeds with zero errors.

---

## 2. Repository Conventions & Verification Commands

- **Frontend Build**: `npm run build`
- **Layout & Accessibility Contract Tests**: `php artisan test --filter=Milestone5LayoutAndA11yChallengeTest`
- **Theme System Contract Tests**: `php artisan test --filter=ThemeSystemContractTest`
- **Full Backend Test Suite**: `php artisan test`
- **Accessibility & Reduced Motion**:
  - Use semantic landmarks (`role="tablist"`, `role="tab"`, `role="tabpanel"`, `role="dialog"`, `aria-modal="true"`, `aria-live`).
  - Always pair `animate-pulse` / `animate-ping` / `animate-spin` with `motion-reduce:animate-none`.
  - Never introduce `window.confirm()`, `window.alert()`, or `window.prompt()` — use `resources/js/utils/notify.js`.
