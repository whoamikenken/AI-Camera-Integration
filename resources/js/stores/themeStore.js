import { defineStore } from 'pinia';

export const THEME_STORAGE_KEY = 'camera_hub_theme';
export const VALID_THEMES = ['light', 'dark', 'system'];

function readStoredTheme() {
    if (typeof window === 'undefined') {
        return 'system';
    }
    try {
        const stored = window.localStorage?.getItem(THEME_STORAGE_KEY);
        return VALID_THEMES.includes(stored) ? stored : 'system';
    } catch {
        return 'system';
    }
}

function writeStoredTheme(mode) {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.localStorage?.setItem(THEME_STORAGE_KEY, mode);
    } catch {
        // Ignore storage write errors (e.g., private browsing quota)
    }
}

function querySystemPrefersDark() {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
        return false;
    }
    try {
        return Boolean(window.matchMedia('(prefers-color-scheme: dark)').matches);
    } catch {
        return false;
    }
}

let mediaQueryList = null;
let mediaChangeHandler = null;
let storageEventHandler = null;

export const useThemeStore = defineStore('theme', {
    state: () => ({
        mode: readStoredTheme(),
        systemPrefersDark: querySystemPrefersDark(),
        initialized: false,
    }),

    getters: {
        resolvedTheme(state) {
            if (state.mode === 'system') {
                return state.systemPrefersDark ? 'dark' : 'light';
            }
            return state.mode;
        },

        isDark() {
            return this.resolvedTheme === 'dark';
        },
    },

    actions: {
        init() {
            if (this.initialized) {
                return;
            }

            this.mode = readStoredTheme();
            this.systemPrefersDark = querySystemPrefersDark();

            if (typeof window !== 'undefined') {
                if (typeof window.matchMedia === 'function') {
                    try {
                        mediaQueryList = window.matchMedia('(prefers-color-scheme: dark)');
                        mediaChangeHandler = (event) => {
                            this.systemPrefersDark = Boolean(event.matches);
                            this.applyTheme();
                        };
                        if (typeof mediaQueryList.addEventListener === 'function') {
                            mediaQueryList.addEventListener('change', mediaChangeHandler);
                        } else if (typeof mediaQueryList.addListener === 'function') {
                            mediaQueryList.addListener(mediaChangeHandler);
                        }
                    } catch {
                        mediaQueryList = null;
                        mediaChangeHandler = null;
                    }
                }

                storageEventHandler = (event) => {
                    if (event.key !== THEME_STORAGE_KEY) {
                        return;
                    }
                    const nextMode = VALID_THEMES.includes(event.newValue) ? event.newValue : 'system';
                    this.mode = nextMode;
                    this.applyTheme();
                };
                window.addEventListener('storage', storageEventHandler);
            }

            this.applyTheme();
            this.initialized = true;
        },

        setTheme(nextMode) {
            if (!VALID_THEMES.includes(nextMode)) {
                return;
            }
            this.mode = nextMode;
            writeStoredTheme(nextMode);
            this.applyTheme();
        },

        cycleTheme() {
            const order = ['system', 'light', 'dark'];
            const currentIndex = order.indexOf(this.mode);
            const nextMode = order[(currentIndex + 1) % order.length];
            this.setTheme(nextMode);
        },

        applyTheme() {
            if (typeof document !== 'undefined' && document.documentElement) {
                const resolved = this.resolvedTheme;
                const root = document.documentElement;
                root.classList.toggle('dark', resolved === 'dark');
                root.dataset.theme = resolved;
                root.dataset.themeMode = this.mode;
                root.style.colorScheme = resolved;
            }
        },

        cleanup() {
            if (mediaQueryList && mediaChangeHandler) {
                try {
                    if (typeof mediaQueryList.removeEventListener === 'function') {
                        mediaQueryList.removeEventListener('change', mediaChangeHandler);
                    } else if (typeof mediaQueryList.removeListener === 'function') {
                        mediaQueryList.removeListener(mediaChangeHandler);
                    }
                } catch {
                    // Ignore cleanup errors
                }
            }
            mediaQueryList = null;
            mediaChangeHandler = null;

            if (typeof window !== 'undefined' && storageEventHandler) {
                window.removeEventListener('storage', storageEventHandler);
            }
            storageEventHandler = null;

            this.initialized = false;
        },
    },
});
