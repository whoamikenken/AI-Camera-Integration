<template>
    <div
        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl transition-colors"
        :class="[
            elevated ? 'shadow-md' : 'shadow-xs',
            interactive ? 'hover:border-indigo-300 dark:hover:border-indigo-500/40' : '',
            overflowHidden ? 'overflow-hidden' : '',
        ]"
    >
        <div
            v-if="title || subtitle || $slots.header || $slots['header-actions']"
            class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3"
        >
            <slot name="header">
                <div class="min-w-0">
                    <h3 v-if="title" class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">
                        {{ title }}
                    </h3>
                    <p v-if="subtitle" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        {{ subtitle }}
                    </p>
                </div>
            </slot>
            <div v-if="$slots['header-actions']" class="flex items-center gap-2 shrink-0">
                <slot name="header-actions" />
            </div>
        </div>

        <div :class="paddingClasses">
            <slot />
        </div>

        <div
            v-if="$slots.footer"
            class="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40"
        >
            <slot name="footer" />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
    padding: {
        type: String,
        default: 'md',
        validator: (v) => ['none', 'sm', 'md', 'lg'].includes(v),
    },
    elevated: {
        type: Boolean,
        default: false,
    },
    interactive: {
        type: Boolean,
        default: false,
    },
    overflowHidden: {
        type: Boolean,
        default: false,
    },
});

const paddingClasses = computed(() => {
    switch (props.padding) {
        case 'none':
            return '';
        case 'sm':
            return 'p-3';
        case 'lg':
            return 'p-6';
        default:
            return 'p-4 sm:p-5';
    }
});
</script>
