<template>
    <div
        role="radiogroup"
        aria-label="Theme mode"
        data-testid="theme-switcher"
        class="inline-flex items-center gap-0.5 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-0.5 sm:p-1 shadow-2xs shrink-0"
    >
        <button
            v-for="(opt, idx) in options"
            :key="opt.value"
            :ref="(el) => setButtonRef(opt.value, el)"
            type="button"
            role="radio"
            :aria-checked="themeStore.mode === opt.value ? 'true' : 'false'"
            :aria-label="`${opt.label} theme`"
            :title="`${opt.label} theme`"
            :data-theme-option="opt.value"
            :data-testid="`theme-option-${opt.value}`"
            :tabindex="themeStore.mode === opt.value ? 0 : -1"
            @click="selectTheme(opt.value)"
            @keydown="handleKeydown($event, idx)"
            class="inline-flex items-center justify-center gap-1.5 rounded-lg text-xs font-semibold transition-all cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            :class="[
                compact
                    ? 'min-h-[34px] min-w-[34px] sm:min-h-[32px] sm:min-w-0 sm:px-2.5 sm:py-1.5'
                    : 'min-h-[36px] px-2.5 py-1.5',
                themeStore.mode === opt.value
                    ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs'
                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-200/60 dark:hover:bg-slate-700/60',
            ]"
        >
            <component :is="opt.icon" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span :class="compact ? 'hidden sm:inline' : 'inline'">{{ opt.label }}</span>
        </button>
    </div>
</template>

<script setup>
import { nextTick, onMounted } from 'vue';
import { Sun, Moon, Monitor } from 'lucide-vue-next';
import { useThemeStore } from '../../stores/themeStore';

defineProps({
    compact: {
        type: Boolean,
        default: false,
    },
});

const themeStore = useThemeStore();

const options = [
    { value: 'light', label: 'Light', icon: Sun },
    { value: 'dark', label: 'Dark', icon: Moon },
    { value: 'system', label: 'System', icon: Monitor },
];

const buttonRefs = {};

const setButtonRef = (value, el) => {
    if (el) {
        buttonRefs[value] = el;
    } else {
        delete buttonRefs[value];
    }
};

const selectTheme = (mode) => {
    themeStore.setTheme(mode);
};

const handleKeydown = async (event, currentIndex) => {
    let nextIndex = null;

    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
        nextIndex = (currentIndex + 1) % options.length;
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
        nextIndex = (currentIndex - 1 + options.length) % options.length;
    } else {
        return;
    }

    event.preventDefault();
    const targetOption = options[nextIndex];
    themeStore.setTheme(targetOption.value);
    await nextTick();
    buttonRefs[targetOption.value]?.focus();
};

onMounted(_ => {
    themeStore.init();
});
</script>
