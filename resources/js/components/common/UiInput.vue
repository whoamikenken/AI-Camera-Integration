<template>
    <div class="space-y-1">
        <div v-if="label" class="flex items-center justify-between gap-2">
            <label
                :for="inputId"
                class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
            >
                {{ label }}
                <span
                    v-if="required"
                    class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30"
                >
                    Required
                </span>
            </label>
            <slot name="label-extra" />
        </div>

        <input
            :id="inputId"
            :type="type"
            :value="modelValue"
            :placeholder="placeholder"
            :required="required"
            :aria-required="required ? 'true' : undefined"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="describedById"
            :disabled="disabled"
            :autocomplete="autocomplete"
            @input="$emit('update:modelValue', $event.target.value)"
            @blur="$emit('blur', $event)"
            @focus="$emit('focus', $event)"
            class="w-full px-3 py-2 text-xs rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 disabled:bg-slate-100 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 border transition-colors focus:outline-none focus:ring-2"
            :class="
                error
                    ? 'border-rose-400 dark:border-rose-500 focus:ring-rose-500/20 focus:border-rose-500'
                    : 'border-slate-200 dark:border-slate-700 focus:ring-indigo-500/20 focus:border-indigo-500'
            "
        />

        <p
            v-if="error"
            :id="`${inputId}-error`"
            role="alert"
            class="text-[11px] font-medium text-rose-700 dark:text-rose-400"
        >
            {{ error }}
        </p>
        <p
            v-else-if="hint"
            :id="`${inputId}-hint`"
            class="text-[11px] text-slate-500 dark:text-slate-400"
        >
            {{ hint }}
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: '',
    },
    id: {
        type: String,
        default: '',
    },
    label: {
        type: String,
        default: '',
    },
    type: {
        type: String,
        default: 'text',
    },
    placeholder: {
        type: String,
        default: '',
    },
    required: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    hint: {
        type: String,
        default: '',
    },
    autocomplete: {
        type: String,
        default: undefined,
    },
});

defineEmits(['update:modelValue', 'blur', 'focus']);

const fallbackId = `ui-input-${Math.random().toString(36).slice(2, 9)}`;
const inputId = computed(() => props.id || fallbackId);

const describedById = computed(() => {
    if (props.error) return `${inputId.value}-error`;
    if (props.hint) return `${inputId.value}-hint`;
    return undefined;
});
</script>
