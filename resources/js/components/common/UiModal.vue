<template>
    <Teleport to="body">
        <div
            v-if="isOpen"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            @click.self="closeOnBackdrop && $emit('close')"
            @keydown.escape="$emit('close')"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs overflow-y-auto"
        >
            <div
                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-t-2xl sm:rounded-2xl shadow-2xl w-full max-h-[85vh] overflow-y-auto flex flex-col"
                :class="sizeClasses"
            >
                <!-- Mobile drag handle affordance -->
                <div class="sm:hidden flex justify-center pt-2.5 pb-1 shrink-0" aria-hidden="true">
                    <span class="w-10 h-1 rounded-full bg-slate-300 dark:bg-slate-700"></span>
                </div>

                <!-- Header -->
                <div
                    v-if="title || subtitle || $slots.header || showClose"
                    class="sticky top-0 z-10 px-5 py-4 border-b border-slate-100 dark:border-slate-800 bg-white/95 dark:bg-slate-900/95 backdrop-blur-xs flex items-start justify-between gap-3 shrink-0"
                >
                    <slot name="header">
                        <div class="min-w-0">
                            <h3
                                :id="titleId"
                                class="text-base font-bold text-slate-900 dark:text-slate-100 leading-snug"
                            >
                                {{ title }}
                            </h3>
                            <p
                                v-if="subtitle"
                                class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"
                            >
                                {{ subtitle }}
                            </p>
                        </div>
                    </slot>

                    <button
                        v-if="showClose"
                        type="button"
                        @click="$emit('close')"
                        aria-label="Close modal"
                        class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] -mr-1.5 -mt-1.5 rounded-xl text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <X class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>

                <!-- Body -->
                <div class="px-5 py-4 flex-1">
                    <slot />
                </div>

                <!-- Footer -->
                <div
                    v-if="$slots.footer"
                    class="sticky bottom-0 z-10 px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/95 dark:bg-slate-900/95 backdrop-blur-xs flex items-center justify-end gap-2 shrink-0"
                >
                    <slot name="footer" />
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    isOpen: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'md',
        validator: (v) => ['sm', 'md', 'lg', 'xl'].includes(v),
    },
    closeOnBackdrop: {
        type: Boolean,
        default: true,
    },
    showClose: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close']);

const titleId = `ui-modal-title-${Math.random().toString(36).slice(2, 9)}`;

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'sm:max-w-md';
        case 'lg':
            return 'sm:max-w-2xl';
        case 'xl':
            return 'sm:max-w-4xl';
        default:
            return 'sm:max-w-lg';
    }
});

const handleEscape = (event) => {
    if (event.key === 'Escape' && props.isOpen) {
        emit('close');
    }
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', handleEscape);
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleEscape);
    }
});
</script>
