<?php

namespace Tests\Feature;

use Tests\TestCase;

class ThemeSystemContractTest extends TestCase
{
    public bool $disableAutoAuth = true;

    private string $jsBasePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jsBasePath = resource_path('js');
    }

    /**
     * Pre-paint FOUC prevention script and dark body classes in welcome.blade.php.
     */
    public function test_welcome_blade_contains_pre_paint_fouc_script_and_dark_body_classes(): void
    {
        $filePath = resource_path('views/welcome.blade.php');
        $this->assertFileExists($filePath);
        $content = file_get_contents($filePath);

        // Must be inside <head> and BEFORE @vite(...)
        $headEndPos = stripos($content, '</head>');
        $vitePos = strpos($content, '@vite(');
        $scriptPos = strpos($content, 'camera_hub_theme');

        $this->assertNotFalse($headEndPos, 'welcome.blade.php must contain </head>');
        $this->assertNotFalse($vitePos, 'welcome.blade.php must contain @vite(...)');
        $this->assertNotFalse($scriptPos, 'welcome.blade.php must define camera_hub_theme pre-paint script');
        $this->assertLessThan($headEndPos, $scriptPos, 'Pre-paint theme script must appear inside <head>');
        $this->assertLessThan($vitePos, $scriptPos, 'Pre-paint theme script must execute before @vite assets');

        // Pre-paint script contract: reads localStorage, checks prefers-color-scheme, updates root classList, dataset, colorScheme
        $this->assertStringContainsString('localStorage.getItem', $content);
        $this->assertStringContainsString('prefers-color-scheme: dark', $content);
        $this->assertMatchesRegularExpression('/classList\.toggle\(\s*[\'"]dark[\'"]/', $content);
        $this->assertStringContainsString('dataset.theme', $content);
        $this->assertStringContainsString('dataset.themeMode', $content);
        $this->assertStringContainsString('colorScheme', $content);

        // <body> must include light and dark canvas/text classes (order-independent)
        $this->assertMatchesRegularExpression('/<body[^>]*class="([^"]*)"/', $content, '<body> must have a class attribute');
        preg_match('/<body[^>]*class="([^"]*)"/', $content, $bodyMatch);
        $bodyClasses = $bodyMatch[1] ?? '';
        foreach (['bg-slate-50', 'text-slate-900', 'dark:bg-slate-950', 'dark:text-slate-100'] as $cls) {
            $this->assertStringContainsString($cls, $bodyClasses, "<body> missing class {$cls}");
        }

        // Rendered HTTP response at / also preserves pre-paint script before built stylesheet/module
        $response = $this->get('/');
        $response->assertStatus(200);
        $html = $response->getContent();
        $renderedScriptPos = strpos($html, 'camera_hub_theme');
        $this->assertNotFalse($renderedScriptPos, 'Rendered / HTML must include pre-paint theme script');
    }

    /**
     * Tailwind v4 class-based dark variant, :root / :root.dark color-scheme, tokens, and KPI grid rules.
     */
    public function test_app_css_defines_class_based_dark_variant_and_design_tokens(): void
    {
        $filePath = resource_path('css/app.css');
        $this->assertFileExists($filePath);
        $content = file_get_contents($filePath);

        $this->assertMatchesRegularExpression(
            '/@import\s+[\'"]tailwindcss[\'"]\s*;/',
            $content,
            'app.css must import tailwindcss'
        );

        $this->assertStringContainsString(
            '@custom-variant dark (&:where(.dark, .dark *));',
            $content,
            'app.css must override Tailwind v4 dark variant to class-based .dark selector'
        );

        // :root light & :root.dark color-scheme
        $this->assertMatchesRegularExpression('/:root\s*\{[^}]*color-scheme:\s*light\s*;/s', $content);
        $this->assertMatchesRegularExpression('/:root\.dark\s*\{[^}]*color-scheme:\s*dark\s*;/s', $content);

        // Semantic CSS custom properties defined in both :root and :root.dark
        $requiredTokens = [
            '--surface-canvas',
            '--surface-card',
            '--surface-subtle',
            '--border-subtle',
            '--text-primary',
            '--text-secondary',
            '--text-muted',
            '--scrollbar-track',
            '--scrollbar-thumb',
            '--scrollbar-thumb-hover',
        ];

        preg_match('/:root\s*\{([^}]*)\}/s', $content, $rootMatch);
        preg_match('/:root\.dark\s*\{([^}]*)\}/s', $content, $darkMatch);
        $this->assertNotEmpty($rootMatch[1] ?? '', ':root token block must exist');
        $this->assertNotEmpty($darkMatch[1] ?? '', ':root.dark token block must exist');

        foreach ($requiredTokens as $token) {
            $this->assertStringContainsString($token, $rootMatch[1], ":root missing CSS token {$token}");
            $this->assertStringContainsString($token, $darkMatch[1], ":root.dark missing CSS token {$token}");
        }

        // Scrollbar, print badge guard, and AttendanceDashboard KPI grid dark override
        $this->assertStringContainsString('.scrollbar-thin', $content);
        $this->assertStringContainsString('@media print', $content);
        $this->assertStringContainsString('#printable-badge', $content);
        $this->assertStringContainsString('[data-theme-kpi-grid]', $content);
    }

    /**
     * Pinia themeStore.js contract: modes, invalid-value no-op, listeners, cleanup, and SSR guards.
     */
    public function test_theme_store_contract_modes_listeners_cleanup_and_ssr_guards(): void
    {
        $filePath = $this->jsBasePath . '/stores/themeStore.js';
        $this->assertFileExists($filePath);
        $content = file_get_contents($filePath);

        $this->assertStringContainsString("defineStore('theme'", str_replace('"', "'", $content));
        $this->assertStringContainsString('useThemeStore', $content);
        $this->assertStringContainsString('camera_hub_theme', $content);

        // Supported modes & validation
        foreach (['light', 'dark', 'system'] as $mode) {
            $this->assertMatchesRegularExpression('/[\'"]' . $mode . '[\'"]/', $content);
        }

        // State & Getters
        foreach (['mode', 'systemPrefersDark', 'initialized', 'resolvedTheme', 'isDark'] as $member) {
            $this->assertStringContainsString($member, $content, "themeStore.js missing {$member}");
        }

        // Actions
        foreach (['init', 'setTheme', 'cycleTheme', 'applyTheme', 'cleanup'] as $action) {
            $this->assertStringContainsString($action, $content, "themeStore.js missing action {$action}");
        }

        // Strict no-op validation in setTheme (checks VALID_THEMES / valid set before mutating)
        $this->assertMatchesRegularExpression(
            '/setTheme\s*\([^)]*\)\s*\{[^}]*!.*includes\(/s',
            $content,
            'setTheme must validate mode and return early as a no-op on invalid values'
        );

        // DOM application contract
        $this->assertMatchesRegularExpression('/classList\.toggle\(\s*[\'"]dark[\'"]/', $content);
        $this->assertStringContainsString('dataset.theme', $content);
        $this->assertStringContainsString('dataset.themeMode', $content);
        $this->assertStringContainsString('colorScheme', $content);

        // Listeners (matchMedia modern + legacy fallback, storage cross-tab sync, cleanup)
        $this->assertStringContainsString('prefers-color-scheme: dark', $content);
        $this->assertStringContainsString('addEventListener', $content);
        $this->assertStringContainsString('removeEventListener', $content);
        $this->assertStringContainsString('addListener', $content);
        $this->assertStringContainsString('removeListener', $content);
        $this->assertMatchesRegularExpression('/[\'"]storage[\'"]/', $content);

        // SSR guards & storage try/catch safety
        $this->assertMatchesRegularExpression('/typeof\s+window\s*!==\s*[\'"]undefined[\'"]/', $content);
        $this->assertMatchesRegularExpression('/typeof\s+document\s*!==\s*[\'"]undefined[\'"]/', $content);
        $this->assertStringContainsString('try {', $content);
    }

    /**
     * ThemeSwitcher.vue WAI-ARIA radiogroup/radio, data-testid, keyboard navigation, and onMounted init().
     */
    public function test_theme_switcher_component_wai_aria_and_keyboard_contract(): void
    {
        $filePath = $this->jsBasePath . '/components/common/ThemeSwitcher.vue';
        $this->assertFileExists($filePath);
        $content = file_get_contents($filePath);

        // Radiogroup & data-testid
        $this->assertStringContainsString('role="radiogroup"', $content);
        $this->assertStringContainsString('aria-label="Theme mode"', $content);
        $this->assertStringContainsString('data-testid="theme-switcher"', $content);

        // Radio buttons & attributes
        $this->assertStringContainsString('role="radio"', $content);
        $this->assertStringContainsString(':aria-checked=', $content);
        $this->assertStringContainsString(':aria-label=', $content);
        $this->assertStringContainsString(':tabindex=', $content);
        $this->assertStringContainsString('theme-option-', $content);
        $this->assertStringContainsString('data-theme-option', $content);

        // Three options: light, dark, system
        foreach (['light', 'dark', 'system'] as $opt) {
            $this->assertMatchesRegularExpression('/[\'"]' . $opt . '[\'"]/', $content);
        }

        // Keyboard arrow navigation
        foreach (['ArrowRight', 'ArrowDown', 'ArrowLeft', 'ArrowUp'] as $key) {
            $this->assertStringContainsString($key, $content, "ThemeSwitcher.vue must handle {$key} keyboard navigation");
        }

        // Props & lifecycle init
        $this->assertStringContainsString('compact', $content);
        $this->assertStringContainsString('onMounted', $content);
        $this->assertStringContainsString('useThemeStore', $content);
        $this->assertMatchesRegularExpression('/onMounted\s*\([^)]*=>\s*\{?[^}]*\.init\(\)/s', $content);
    }

    /**
     * app.js store initialization and notify.js dynamic SweetAlert2 theming.
     */
    public function test_app_js_and_notify_js_theme_integration(): void
    {
        $appJs = file_get_contents($this->jsBasePath . '/app.js');
        $this->assertStringContainsString('useThemeStore', $appJs);
        $this->assertMatchesRegularExpression('/useThemeStore\s*\(\s*pinia\s*\)\s*\.init\s*\(\s*\)/', $appJs);

        $notifyJs = file_get_contents($this->jsBasePath . '/utils/notify.js');
        $this->assertStringContainsString("classList.contains('dark')", str_replace('"', "'", $notifyJs));
        $this->assertStringContainsString('buttonsStyling: false', $notifyJs);
        $this->assertStringContainsString('#0f172a', $notifyJs);
        $this->assertStringContainsString('#ffffff', $notifyJs);
    }

    /**
     * App.vue and LoginPage.vue integrate ThemeSwitcher and switch logoLight / logoDark dynamically.
     */
    public function test_app_vue_and_login_page_integrate_theme_switcher_and_dynamic_logos(): void
    {
        foreach (['App.vue', 'views/LoginPage.vue'] as $relativePath) {
            $filePath = $this->jsBasePath . '/' . $relativePath;
            $this->assertFileExists($filePath);
            $content = file_get_contents($filePath);

            $this->assertStringContainsString('ThemeSwitcher', $content, "{$relativePath} must import and use ThemeSwitcher");
            $this->assertMatchesRegularExpression('/<ThemeSwitcher\b/', $content, "{$relativePath} must render <ThemeSwitcher />");
            $this->assertStringContainsString('pinnacle-logo-light.svg', $content, "{$relativePath} must import light logo");
            $this->assertStringContainsString('pinnacle-logo-dark.svg', $content, "{$relativePath} must import dark logo");
            $this->assertStringContainsString('useThemeStore', $content, "{$relativePath} must use useThemeStore");
            $this->assertMatchesRegularExpression(
                '/(themeStore\.(isDark|resolvedTheme\s*===\s*[\'"]dark[\'"])\s*\?\s*logoDark\s*:\s*logoLight|!themeStore\.isDark\s*\?\s*logoLight\s*:\s*logoDark)/',
                $content,
                "{$relativePath} must dynamically switch logoLight/logoDark based on themeStore"
            );
            $this->assertStringContainsString('dark:', $content, "{$relativePath} must apply dark: utility classes");
        }
    }

    /**
     * Repository AGENTS.md exists and mandates Dark, Light, and System theme adherence for all succeeding frontend work.
     */
    public function test_agents_md_exists_with_explicit_theme_adherence_rule(): void
    {
        $agentsPath = base_path('AGENTS.md');
        $this->assertFileExists($agentsPath, 'AGENTS.md must exist at the repository root');

        $content = file_get_contents($agentsPath);
        $lower = strtolower($content);

        $this->assertStringContainsString('dark', $lower);
        $this->assertStringContainsString('light', $lower);
        $this->assertStringContainsString('system', $lower);
        $this->assertMatchesRegularExpression(
            '/(all\s+(succeeding|future|new)\s+frontend|must\s+abide|comply|adhere)/i',
            $content,
            'AGENTS.md must include an explicit rule requiring all succeeding frontend work to abide by the Dark, Light, and System theme'
        );
        $this->assertStringContainsString('themeStore', $content);
        $this->assertStringContainsString('ThemeSwitcher', $content);
        $this->assertStringContainsString('@custom-variant dark', $content);
    }

    /**
     * Light-mode WCAG contrast contract: body text containers (<p>, <label>, <td>, <th>, <li>, <div>)
     * on light surfaces must not use low-contrast `text-slate-400` (use `text-slate-500` or darker in light mode).
     */
    public function test_light_mode_body_text_avoids_low_contrast_slate_400_across_vue_templates(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->jsBasePath)
        );

        $violations = [];
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'vue') {
                continue;
            }

            $content = file_get_contents($file->getPathname());
            if (preg_match_all('/<(p|label|td|th|li|div)\b[^>]*\bclass="[^"]*(?<![:\-])\btext-slate-400\b[^"]*"[^>]*>/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $match) {
                    $tag = $match[0];
                    // Exclude intentionally dark-surface overlays or decorative aria-hidden elements
                    if (preg_match('/\b(bg-slate-900|bg-slate-950|bg-slate-800|bg-black|aria-hidden)/', $tag)) {
                        continue;
                    }
                    $line = substr_count(substr($content, 0, $match[1]), "\n") + 1;
                    $relPath = str_replace(base_path() . '/', '', $file->getPathname());
                    $violations[] = "{$relPath}:{$line}";
                }
            }
        }

        $this->assertEmpty(
            $violations,
            'Found low-contrast light-mode text-slate-400 on body text elements (use text-slate-500 dark:text-slate-400): ' . implode(', ', $violations)
        );
    }

    /**
     * P0 & Frontend Shell / Design-System Consolidation contracts:
     * - LoginPage gates Quick Fill Roles behind VITE_ENABLE_DEMO_LOGIN
     * - App.vue shell uses h-screen overflow-hidden, lg:h-screen, telemetry-scoped KPI strip, Lucide icons, and Breadcrumb/Back affordance
     * - notify.js supports neutral/destructive denyButton variant and actions gap-2
     * - ModuleTabs is adopted across SettingsHub, ScheduleHub, PayrollHub, LeaveHub, AttendanceHub, and VisitorHub
     */
    public function test_p0_and_shell_consolidation_contracts(): void
    {
        $loginVue = file_get_contents($this->jsBasePath . '/views/LoginPage.vue');
        $this->assertStringContainsString("import.meta.env.VITE_ENABLE_DEMO_LOGIN === 'true'", $loginVue);
        $this->assertStringContainsString('v-if="enableDemoLogin"', $loginVue);

        $appVue = file_get_contents($this->jsBasePath . '/App.vue');
        $this->assertStringContainsString('h-screen overflow-hidden', $appVue);
        $this->assertStringContainsString('lg:h-screen', $appVue);
        $this->assertStringContainsString('TELEMETRY_KPI_TABS', $appVue);
        $this->assertStringContainsString('aria-label="Breadcrumb"', $appVue);
        $this->assertStringContainsString('Back to Dashboard', $appVue);
        $this->assertStringContainsString('lucide-vue-next', $appVue);

        $notifyJs = file_get_contents($this->jsBasePath . '/utils/notify.js');
        $this->assertStringContainsString("actions: 'gap-2'", $notifyJs);
        $this->assertStringContainsString("variant", $notifyJs);
        $this->assertStringContainsString("'neutral'", $notifyJs);
        $this->assertStringContainsString("'destructive'", $notifyJs);

        $hubPaths = [
            'components/settings/SettingsHub.vue',
            'components/schedules/ScheduleHub.vue',
            'components/payroll/PayrollHub.vue',
            'components/leave/LeaveHub.vue',
            'components/attendance/AttendanceHub.vue',
            'components/visitors/VisitorHub.vue',
        ];
        foreach ($hubPaths as $hub) {
            $hubContent = file_get_contents($this->jsBasePath . '/' . $hub);
            $this->assertStringContainsString('ModuleTabs', $hubContent, "{$hub} must adopt shared ModuleTabs component");
        }
    }
}
