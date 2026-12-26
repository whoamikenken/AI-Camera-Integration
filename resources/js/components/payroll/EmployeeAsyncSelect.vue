<template>
    <div ref="containerRef" class="relative">
        <div class="relative flex items-center">
            <input
                :id="id"
                ref="inputRef"
                v-model="searchText"
                type="text"
                role="combobox"
                autocomplete="off"
                :aria-expanded="isOpen ? 'true' : 'false'"
                :aria-controls="listboxId"
                aria-autocomplete="list"
                :aria-label="ariaLabel || undefined"
                :aria-required="required ? 'true' : undefined"
                :aria-activedescendant="activeOptionId"
                :placeholder="placeholder"
                @focus="openDropdown"
                @input="onSearchInput"
                @keydown="handleKeydown"
                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 pr-8 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
            <button
                v-if="modelValue || searchText"
                type="button"
                @click="clearSelection"
                aria-label="Clear selected employee"
                class="absolute right-2 text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-xs font-bold p-0.5 rounded cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                &times;
            </button>
        </div>

        <!-- Hidden native validation proxy when required -->
        <input
            v-if="required"
            type="text"
            tabindex="-1"
            aria-hidden="true"
            required
            :value="modelValue ? String(modelValue) : ''"
            class="sr-only pointer-events-none"
            @invalid.prevent="focusSearchInput"
        />

        <!-- Dropdown Listbox -->
        <div
            v-if="isOpen"
            :id="listboxId"
            role="listbox"
            :aria-label="ariaLabel || 'Employees'"
            class="absolute left-0 right-0 mt-1 z-40 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl shadow-lg max-h-60 overflow-y-auto scrollbar-thin"
        >
            <div v-if="loading && options.length === 0" class="p-3 space-y-2" aria-hidden="true">
                <div v-for="i in 3" :key="i" class="h-6 rounded bg-slate-200 dark:bg-slate-700 animate-pulse motion-reduce:animate-none"></div>
            </div>

            <div v-else-if="options.length === 0" class="p-3 text-center text-xs text-slate-500 dark:text-slate-400">
                {{ errorMessage || 'No matching employees found.' }}
            </div>

            <template v-else>
                <button
                    v-for="(emp, index) in options"
                    :key="emp.id"
                    :id="`${listboxId}-opt-${emp.id}`"
                    type="button"
                    role="option"
                    :aria-selected="String(modelValue) === String(emp.id) ? 'true' : 'false'"
                    @mousedown.prevent="selectEmployee(emp)"
                    @mouseenter="highlightedIndex = index"
                    class="w-full text-left px-3 py-2 text-xs transition-colors flex items-center justify-between gap-2 cursor-pointer"
                    :class="
                        highlightedIndex === index
                            ? 'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-900 dark:text-indigo-100'
                            : String(modelValue) === String(emp.id)
                                ? 'bg-slate-50 dark:bg-slate-800/80 text-slate-900 dark:text-slate-100 font-semibold'
                                : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/80'
                    "
                >
                    <span class="truncate">
                        <span class="font-mono font-semibold text-indigo-600 dark:text-indigo-400">{{ emp.employee_code }}</span>
                        <span class="mx-1 text-slate-400 dark:text-slate-500">&mdash;</span>
                        <span>{{ emp.first_name }} {{ emp.last_name || '' }}</span>
                    </span>
                    <span v-if="emp.department?.name" class="text-[10px] text-slate-500 dark:text-slate-400 shrink-0">
                        {{ emp.department.name }}
                    </span>
                </button>

                <div
                    v-if="currentPage < lastPage"
                    class="p-2 border-t border-slate-100 dark:border-slate-800 text-center"
                >
                    <button
                        type="button"
                        @mousedown.prevent="loadMore"
                        :disabled="loading"
                        class="w-full py-1.5 px-2.5 rounded-lg text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 cursor-pointer disabled:opacity-50 transition-colors"
                    >
                        {{ loading ? 'Loading more...' : `Load more (${options.length} of ${total})` }}
                    </button>
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import apiClient from '../../api/client';

const props = defineProps({
    modelValue: {
        type: [Number, String],
        default: '',
    },
    id: {
        type: String,
        required: true,
    },
    placeholder: {
        type: String,
        default: 'Search employee by name or code...',
    },
    required: {
        type: Boolean,
        default: false,
    },
    ariaLabel: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue']);

const containerRef = ref(null);
const inputRef = ref(null);
const searchText = ref('');
const isOpen = ref(false);
const loading = ref(false);
const errorMessage = ref('');
const options = ref([]);
const currentPage = ref(1);
const lastPage = ref(1);
const total = ref(0);
const highlightedIndex = ref(-1);
const hasLoadedOnce = ref(false);

let debounceTimer = null;

const listboxId = computed(() => `${props.id}-listbox`);

const activeOptionId = computed(() => {
    if (!isOpen.value || highlightedIndex.value < 0 || highlightedIndex.value >= options.value.length) {
        return undefined;
    }
    return `${listboxId.value}-opt-${options.value[highlightedIndex.value].id}`;
});

const formatEmployeeLabel = (emp) => {
    if (!emp) return '';
    return `${emp.employee_code} - ${emp.first_name} ${emp.last_name || ''}`.trim();
};

const fetchEmployeesPage = async (page = 1, append = false) => {
    loading.value = true;
    errorMessage.value = '';
    try {
        const params = { page, per_page: 15 };
        const q = searchText.value.trim();
        if (q) {
            params.search = q;
        }
        const res = await apiClient.get('/employees', { params });
        const payload = res.data || {};
        const items = Array.isArray(payload.data) ? payload.data : (Array.isArray(payload) ? payload : []);
        if (append) {
            const seen = new Set(options.value.map((e) => e.id));
            options.value = [...options.value, ...items.filter((e) => !seen.has(e.id))];
        } else {
            options.value = items;
            highlightedIndex.value = items.length > 0 ? 0 : -1;
        }
        currentPage.value = payload.current_page || page;
        lastPage.value = payload.last_page || 1;
        total.value = payload.total ?? options.value.length;
        hasLoadedOnce.value = true;
    } catch {
        if (!append) options.value = [];
        errorMessage.value = 'Unable to load employees.';
    } finally {
        loading.value = false;
    }
};

const openDropdown = () => {
    isOpen.value = true;
    if (!hasLoadedOnce.value) {
        fetchEmployeesPage(1, false);
    }
};

const onSearchInput = () => {
    if (props.modelValue !== '') {
        emit('update:modelValue', '');
    }
    isOpen.value = true;
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        fetchEmployeesPage(1, false);
    }, 250);
};

const loadMore = () => {
    if (loading.value || currentPage.value >= lastPage.value) return;
    fetchEmployeesPage(currentPage.value + 1, true);
};

const selectEmployee = (emp) => {
    emit('update:modelValue', emp.id);
    searchText.value = formatEmployeeLabel(emp);
    isOpen.value = false;
    highlightedIndex.value = -1;
};

const clearSelection = () => {
    emit('update:modelValue', '');
    searchText.value = '';
    highlightedIndex.value = -1;
    isOpen.value = true;
    fetchEmployeesPage(1, false);
    inputRef.value?.focus();
};

const focusSearchInput = () => {
    inputRef.value?.focus();
    openDropdown();
};

const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        if (isOpen.value) {
            event.preventDefault();
            isOpen.value = false;
        }
        return;
    }
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (!isOpen.value) {
            openDropdown();
            return;
        }
        if (options.value.length > 0) {
            highlightedIndex.value = (highlightedIndex.value + 1) % options.value.length;
        }
        return;
    }
    if (event.key === 'ArrowUp') {
        event.preventDefault();
        if (!isOpen.value || options.value.length === 0) return;
        highlightedIndex.value =
            (highlightedIndex.value - 1 + options.value.length) % options.value.length;
        return;
    }
    if (event.key === 'Enter' && isOpen.value && highlightedIndex.value >= 0) {
        event.preventDefault();
        const emp = options.value[highlightedIndex.value];
        if (emp) selectEmployee(emp);
    }
};

const handleOutsideClick = (event) => {
    if (isOpen.value && containerRef.value && !containerRef.value.contains(event.target)) {
        isOpen.value = false;
    }
};

watch(
    () => props.modelValue,
    (val) => {
        if (!val) {
            if (!isOpen.value) searchText.value = '';
            return;
        }
        const matched = options.value.find((e) => String(e.id) === String(val));
        if (matched) {
            searchText.value = formatEmployeeLabel(matched);
        }
    }
);

onMounted(() => {
    if (typeof document !== 'undefined') {
        document.addEventListener('click', handleOutsideClick);
    }
});

onBeforeUnmount(() => {
    if (debounceTimer) clearTimeout(debounceTimer);
    if (typeof document !== 'undefined') {
        document.removeEventListener('click', handleOutsideClick);
    }
});
</script>
