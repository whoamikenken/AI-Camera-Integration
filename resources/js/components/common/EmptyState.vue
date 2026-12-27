<template>
    <div
        class="flex flex-col items-center justify-center text-center"
        :class="compact ? 'py-8 px-4' : 'py-12 px-6'"
    >
        <div
            class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 border border-slate-200/80 dark:border-slate-700 flex items-center justify-center text-slate-500 dark:text-slate-400 mb-3"
            aria-hidden="true"
        >
            <component :is="icon" class="w-6 h-6" />
        </div>

        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">
            {{ title }}
        </h3>

        <p
            v-if="description"
            class="mt-1 text-xs text-slate-500 dark:text-slate-400 max-w-sm leading-relaxed"
        >
            {{ description }}
        </p>

        <div
            v-if="actionLabel || secondaryActionLabel || $slots.actions"
            class="mt-4 flex flex-wrap items-center justify-center gap-2"
        >
            <slot name="actions">
                <button
                    v-if="actionLabel"
                    type="button"
                    @click="$emit('action')"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 min-h-[44px] sm:min-h-[36px] text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 rounded-xl shadow-xs transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    {{ actionLabel }}
                </button>
                <button
                    v-if="secondaryActionLabel"
                    type="button"
                    @click="$emit('secondary-action')"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 min-h-[44px] sm:min-h-[36px] text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xs transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    {{ secondaryActionLabel }}
                </button>
            </slot>
        </div>
    </div>
</template>

<script setup>
import { Inbox } from 'lucide-vue-next';

defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: '',
    },
    icon: {
        type: [Object, Function],
        default: () => Inbox,
    },
    actionLabel: {
        type: String,
        default: '',
    },
    secondaryActionLabel: {
        type: String,
        default: '',
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['action', 'secondary-action']);
</script>
