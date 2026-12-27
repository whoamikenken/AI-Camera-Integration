<template>
    <div
        v-if="message"
        role="alert"
        aria-live="polite"
        class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 py-3 rounded-2xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-xs shadow-2xs"
    >
        <div class="flex items-start sm:items-center gap-2.5 text-amber-800 dark:text-amber-200">
            <AlertTriangle
                class="w-4 h-4 shrink-0 mt-0.5 sm:mt-0 text-amber-600 dark:text-amber-400"
                aria-hidden="true"
            />
            <span>{{ message }}</span>
        </div>
        <button
            v-if="showRetry"
            type="button"
            :disabled="retrying"
            @click="$emit('retry')"
            class="px-3 py-1.5 bg-white dark:bg-slate-800 hover:bg-amber-100/60 dark:hover:bg-slate-700 text-amber-800 dark:text-amber-200 border border-amber-300 dark:border-amber-500/40 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer shrink-0 transition-colors disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500"
        >
            <RefreshCw
                class="w-3.5 h-3.5 shrink-0"
                :class="retrying ? 'animate-spin motion-reduce:animate-none' : ''"
                aria-hidden="true"
            />
            <span>{{ retrying ? 'Retrying...' : retryLabel }}</span>
        </button>
    </div>
</template>

<script setup>
import { AlertTriangle, RefreshCw } from 'lucide-vue-next';

defineProps({
    message: {
        type: String,
        default: '',
    },
    retrying: {
        type: Boolean,
        default: false,
    },
    showRetry: {
        type: Boolean,
        default: true,
    },
    retryLabel: {
        type: String,
        default: 'Retry',
    },
});

defineEmits(['retry']);
</script>
