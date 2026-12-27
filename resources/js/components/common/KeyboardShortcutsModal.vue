<template>
    <UiModal
        :is-open="isOpen"
        title="Keyboard Shortcuts"
        subtitle="Quickly navigate views and control dialogs from your keyboard."
        size="md"
        @close="$emit('close')"
    >
        <div class="space-y-5">
            <section
                v-for="group in shortcutGroups"
                :key="group.title"
                class="space-y-2"
            >
                <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    {{ group.title }}
                </h4>
                <div class="divide-y divide-slate-100 dark:divide-slate-800 rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40">
                    <div
                        v-for="item in group.items"
                        :key="item.label"
                        class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-xs"
                    >
                        <span class="text-slate-700 dark:text-slate-200 font-medium">
                            {{ item.label }}
                        </span>
                        <div class="flex items-center gap-1 shrink-0">
                            <kbd
                                v-for="key in item.keys"
                                :key="key"
                                class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 shadow-2xs"
                            >
                                {{ key }}
                            </kbd>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <template #footer>
            <button
                type="button"
                @click="$emit('close')"
                class="px-4 py-2 min-h-[44px] sm:min-h-[36px] text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 rounded-xl shadow-xs transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                Got it
            </button>
        </template>
    </UiModal>
</template>

<script setup>
import UiModal from './UiModal.vue';

defineProps({
    isOpen: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['close']);

const shortcutGroups = [
    {
        title: 'Global & Dialogs',
        items: [
            { label: 'Open keyboard shortcuts guide', keys: ['?'] },
            { label: 'Close active modal, drawer, or menu', keys: ['Esc'] },
        ],
    },
    {
        title: 'Quick Navigation',
        items: [
            { label: 'Jump to Live Telemetry', keys: ['Ctrl', 'L'] },
            { label: 'Jump to Attendance Engine', keys: ['Alt', 'A'] },
            { label: 'Jump to Employee Directory', keys: ['Alt', 'E'] },
            { label: 'Jump to Access Audit Logs', keys: ['Alt', 'G'] },
            { label: 'Jump to Camera Devices', keys: ['Alt', 'D'] },
        ],
    },
];
</script>
