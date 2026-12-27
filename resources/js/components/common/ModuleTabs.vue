<template>
    <div class="w-full">
        <slot
            v-if="$slots.default"
            :tablist-class="tablistClass"
            :get-tab-class="getTabClass"
            :handle-keydown="handleKeydown"
        />
        <div
            v-else
            role="tablist"
            :aria-label="ariaLabel"
            class="flex flex-wrap items-center gap-1.5"
            :class="tablistClass"
            @keydown="handleKeydown"
        >
            <button
                v-for="tab in tabs"
                :key="tab.id"
                :id="`${idPrefix}-tab-${tab.id}`"
                type="button"
                role="tab"
                :aria-selected="modelValue === tab.id ? 'true' : 'false'"
                :aria-controls="`${idPrefix}-panel-${tab.id}`"
                :tabindex="modelValue === tab.id ? 0 : -1"
                @click="selectTab(tab.id)"
                :class="getTabClass(modelValue === tab.id)"
            >
                <component
                    v-if="tab.icon && (typeof tab.icon === 'object' || typeof tab.icon === 'function')"
                    :is="tab.icon"
                    class="w-3.5 h-3.5 shrink-0"
                    aria-hidden="true"
                />
                <span v-else-if="tab.icon" aria-hidden="true">{{ tab.icon }}</span>
                <span>{{ tab.label }}</span>
                <span
                    v-if="tab.badge > 0"
                    class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                    :class="
                        modelValue === tab.id
                            ? 'bg-white/20 text-white'
                            : 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30'
                    "
                >
                    {{ tab.badge }}
                </span>
            </button>
        </div>
    </div>
</template>

<script setup>
import { nextTick } from 'vue';

defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    tabs: {
        type: Array,
        default: () => [],
    },
    ariaLabel: {
        type: String,
        default: 'Module navigation tabs',
    },
    idPrefix: {
        type: String,
        default: 'module',
    },
});

const emit = defineEmits(['update:modelValue']);

const tablistClass =
    'bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-1.5 rounded-2xl shadow-xs';

const getTabClass = (isActive) => [
    'px-3.5 py-2 min-h-[36px] rounded-xl text-xs transition-all whitespace-nowrap cursor-pointer inline-flex items-center gap-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
    isActive
        ? 'bg-indigo-600 text-white shadow-xs font-bold'
        : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-800 font-semibold',
];

const selectTab = (id) => {
    emit('update:modelValue', id);
};

const handleKeydown = async (event) => {
    const tablist = event.currentTarget;
    if (!tablist || typeof document === 'undefined') return;

    const tabButtons = Array.from(
        tablist.querySelectorAll('[role="tab"]:not([disabled])'),
    );
    if (tabButtons.length === 0) return;

    const currentIndex = tabButtons.indexOf(document.activeElement);
    if (currentIndex === -1) return;

    let nextIndex = null;
    if (event.key === 'ArrowRight') {
        nextIndex = (currentIndex + 1) % tabButtons.length;
    } else if (event.key === 'ArrowLeft') {
        nextIndex = (currentIndex - 1 + tabButtons.length) % tabButtons.length;
    } else if (event.key === 'Home') {
        nextIndex = 0;
    } else if (event.key === 'End') {
        nextIndex = tabButtons.length - 1;
    } else {
        return;
    }

    event.preventDefault();
    const targetBtn = tabButtons[nextIndex];
    if (targetBtn) {
        targetBtn.click();
        await nextTick();
        targetBtn.focus();
    }
};
</script>
