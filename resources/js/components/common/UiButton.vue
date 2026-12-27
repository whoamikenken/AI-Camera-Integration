<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        class="inline-flex items-center justify-center gap-1.5 font-semibold rounded-xl transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-slate-900"
        :class="[
            variantClasses,
            sizeClasses,
            block ? 'w-full' : '',
        ]"
    >
        <span
            v-if="loading"
            class="inline-block w-3.5 h-3.5 border-2 border-current border-t-transparent rounded-full animate-spin motion-reduce:animate-none shrink-0"
            aria-hidden="true"
        ></span>
        <slot />
    </button>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'primary',
        validator: (v) => ['primary', 'secondary', 'ghost', 'danger', 'success'].includes(v),
    },
    size: {
        type: String,
        default: 'md',
        validator: (v) => ['sm', 'md', 'lg'].includes(v),
    },
    type: {
        type: String,
        default: 'button',
    },
    loading: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    block: {
        type: Boolean,
        default: false,
    },
});

const variantClasses = computed(() => {
    switch (props.variant) {
        case 'secondary':
            return 'bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 shadow-xs focus-visible:ring-indigo-500';
        case 'ghost':
            return 'bg-transparent hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 focus-visible:ring-indigo-500';
        case 'danger':
            return 'bg-rose-600 hover:bg-rose-700 dark:hover:bg-rose-500 text-white shadow-xs focus-visible:ring-rose-500';
        case 'success':
            return 'bg-emerald-600 hover:bg-emerald-700 dark:hover:bg-emerald-500 text-white shadow-xs focus-visible:ring-emerald-500';
        default:
            return 'bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white shadow-xs focus-visible:ring-indigo-500';
    }
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'px-3 py-1.5 text-xs min-h-[36px] sm:min-h-0';
        case 'lg':
            return 'px-5 py-2.5 text-sm min-h-[44px]';
        default:
            return 'px-4 py-2 text-xs min-h-[44px] sm:min-h-[36px]';
    }
});
</script>
