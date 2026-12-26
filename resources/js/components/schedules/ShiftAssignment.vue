<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
      <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 tracking-tight">Shift Scheduling &amp; Roster Assignments</h3>
      <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
        Batch assign shifts to entire departments or individual staff members with custom effective dates and working days.
      </p>
    </div>

    <!-- Assignment Form Card -->
    <form @submit.prevent="submitAssignment" class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs space-y-6">
      <div class="border-b border-slate-100 dark:border-slate-800 pb-4">
        <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">Configure Shift Assignment</h4>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Select assignment scope, target shift, and schedule parameters.</p>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
        <!-- Target Shift -->
        <div>
          <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">1. Select Shift <span class="text-rose-500">*</span></label>
          <div class="space-y-2" role="radiogroup" aria-label="Select Shift">
            <div
              v-for="s in scheduleStore.activeShifts"
              :key="s.id"
              role="radio"
              :aria-checked="form.shift_id === s.id"
              tabindex="0"
              :aria-label="`Shift ${s.name}, from ${s.shift_start?.slice(0, 5)} to ${s.shift_end?.slice(0, 5)}`"
              @click="form.shift_id = s.id"
              @keydown.enter.prevent="form.shift_id = s.id"
              @keydown.space.prevent="form.shift_id = s.id"
              class="p-3 rounded-xl border transition-all cursor-pointer flex items-center justify-between"
              :class="form.shift_id === s.id ? 'border-indigo-600 dark:border-indigo-500 bg-indigo-50/50 dark:bg-indigo-500/15 shadow-xs' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600 bg-white dark:bg-slate-800/70'"
            >
              <div class="flex items-center gap-3">
                <span class="w-3 h-3 rounded-full" :style="{ backgroundColor: s.color || '#3B82F6' }"></span>
                <div>
                  <div class="font-bold text-slate-900 dark:text-slate-100">{{ s.name }}</div>
                  <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">
                    {{ s.shift_start?.slice(0, 5) }} - {{ s.shift_end?.slice(0, 5) }}
                    <span v-if="s.is_overnight" class="text-purple-600 dark:text-purple-400 font-semibold">(Overnight)</span>
                  </div>
                </div>
              </div>
              <input type="radio" :value="s.id" v-model="form.shift_id" :aria-label="`Select ${s.name}`" class="text-indigo-600" />
            </div>
          </div>
        </div>

        <!-- Target Scope (Departments or Employees) -->
        <div class="space-y-4">
          <div>
            <span id="assignment-scope-label" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">2. Assignment Scope <span class="text-rose-500">*</span></span>
            <div role="tablist" aria-labelledby="assignment-scope-label" class="flex gap-2">
              <button
                id="scope-tab-department"
                type="button"
                role="tab"
                :aria-selected="scopeMode === 'department' ? 'true' : 'false'"
                aria-controls="scope-panel-department"
                :tabindex="scopeMode === 'department' ? 0 : -1"
                @click="scopeMode = 'department'"
                @keydown="onScopeTabKeydown"
                class="flex-1 py-2 text-xs font-semibold rounded-xl border transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                :class="scopeMode === 'department' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700'"
              >
                <span aria-hidden="true">🏢</span> By Department
              </button>
              <button
                id="scope-tab-employee"
                type="button"
                role="tab"
                :aria-selected="scopeMode === 'employee' ? 'true' : 'false'"
                aria-controls="scope-panel-employee"
                :tabindex="scopeMode === 'employee' ? 0 : -1"
                @click="scopeMode = 'employee'"
                @keydown="onScopeTabKeydown"
                class="flex-1 py-2 text-xs font-semibold rounded-xl border transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                :class="scopeMode === 'employee' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700'"
              >
                <span aria-hidden="true">👤</span> Individual Staff
              </button>
            </div>
          </div>

          <!-- Department Multi-select -->
          <div
            v-if="scopeMode === 'department'"
            id="scope-panel-department"
            role="tabpanel"
            aria-labelledby="scope-tab-department"
            tabindex="0"
          >
            <h5 class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Select Department(s)</h5>
            <div class="max-h-48 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-xl p-2 space-y-1 bg-white dark:bg-slate-800/70">
              <label
                v-for="dept in employeeStore.departments"
                :key="dept.id"
                class="flex items-center gap-2 p-1.5 hover:bg-slate-50 dark:hover:bg-slate-800 rounded-lg cursor-pointer text-xs"
              >
                <input
                  type="checkbox"
                  :value="dept.id"
                  v-model="form.department_ids"
                  class="rounded text-indigo-600"
                />
                <span class="text-slate-800 dark:text-slate-200 font-medium">{{ dept.name }}</span>
                <span class="text-slate-400 dark:text-slate-500 font-mono text-[10px]">({{ dept.code }})</span>
              </label>
            </div>
          </div>

          <!-- Employee Multi-select -->
          <div
            v-else
            id="scope-panel-employee"
            role="tabpanel"
            aria-labelledby="scope-tab-employee"
            tabindex="0"
          >
            <h5 class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Select Employee(s)</h5>
            <div class="max-h-48 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-xl p-2 space-y-1 bg-white dark:bg-slate-800/70">
              <label
                v-for="emp in employees"
                :key="emp.id"
                class="flex items-center gap-2 p-1.5 hover:bg-slate-50 dark:hover:bg-slate-800 rounded-lg cursor-pointer text-xs"
              >
                <input
                  type="checkbox"
                  :value="emp.id"
                  v-model="form.employee_ids"
                  class="rounded text-indigo-600"
                />
                <span class="text-slate-800 dark:text-slate-200 font-medium">{{ emp.first_name }} {{ emp.last_name }}</span>
                <span class="text-slate-400 dark:text-slate-500 font-mono text-[10px]">({{ emp.employee_code }})</span>
              </label>
            </div>
          </div>
        </div>
      </div>

      <!-- Schedule Parameters: Dates & Assigned Days -->
      <div class="border-t border-slate-100 dark:border-slate-800 pt-5 space-y-4 text-xs">
        <h4 class="font-bold text-slate-900 dark:text-slate-100">3. Effective Period &amp; Working Days</h4>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label for="shift_effective_from" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Effective From <span class="text-rose-500">*</span></label>
            <input
              id="shift_effective_from"
              v-model="form.effective_from"
              type="date"
              class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
              required
              aria-required="true"
            />
          </div>

          <div>
            <label for="shift_effective_to" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Effective To (Leave empty for indefinite)</label>
            <input
              id="shift_effective_to"
              v-model="form.effective_to"
              type="date"
              placeholder="Indefinite"
              class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
          </div>
        </div>

        <!-- Assigned Days of the Week Toggle -->
        <div>
          <div class="flex items-center justify-between mb-2">
            <label class="font-semibold text-slate-700 dark:text-slate-300">Assigned Working Days:</label>
            <div class="flex gap-1.5 text-[11px]">
              <button type="button" @click="setWeekdayPreset('standard')" class="text-indigo-600 dark:text-indigo-400 hover:underline">Mon-Fri</button>
              <span class="text-slate-300 dark:text-slate-600">&bull;</span>
              <button type="button" @click="setWeekdayPreset('sixday')" class="text-indigo-600 dark:text-indigo-400 hover:underline">Mon-Sat</button>
              <span class="text-slate-300 dark:text-slate-600">&bull;</span>
              <button type="button" @click="setWeekdayPreset('all')" class="text-indigo-600 dark:text-indigo-400 hover:underline">All 7 Days</button>
            </div>
          </div>

          <div class="flex flex-wrap gap-2" role="group" aria-label="Assigned working days">
            <button
              v-for="day in weekDays"
              :key="day.id"
              type="button"
              :aria-pressed="form.assigned_days.includes(day.id)"
              :aria-label="`Toggle ${day.name || day.label}`"
              @click="toggleDay(day.id)"
              class="px-3 py-2 rounded-xl border text-xs font-bold transition-all cursor-pointer"
              :class="form.assigned_days.includes(day.id) ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700'"
            >
              {{ day.label }}
            </button>
          </div>
        </div>
      </div>

      <!-- Submit Row -->
      <div class="border-t border-slate-100 dark:border-slate-800 pt-4 flex items-center justify-end gap-3">
        <button
          type="submit"
          :disabled="scheduleStore.saving"
          class="px-6 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-xl shadow-xs transition-colors cursor-pointer flex items-center gap-2"
        >
          <svg v-if="scheduleStore.saving" class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          <span v-if="scheduleStore.saving" class="sr-only" role="status" aria-live="polite">Assigning shift schedules...</span>
          <span v-if="scheduleStore.saving">Assigning Schedules...</span>
          <span v-else>Apply Shift Assignment</span>
        </button>
      </div>
    </form>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import apiClient from '../../api/client';
import { useScheduleStore } from '../../stores/scheduleStore';
import { useEmployeeStore } from '../../stores/employeeStore';
import notify from '../../utils/notify';

const scheduleStore = useScheduleStore();
const employeeStore = useEmployeeStore();

const scopeMode = ref('department');
const employees = ref([]);

const weekDays = [
  { id: 1, label: 'Mon' },
  { id: 2, label: 'Tue' },
  { id: 3, label: 'Wed' },
  { id: 4, label: 'Thu' },
  { id: 5, label: 'Fri' },
  { id: 6, label: 'Sat' },
  { id: 7, label: 'Sun' },
];

const form = reactive({
  shift_id: '',
  department_ids: [],
  employee_ids: [],
  effective_from: new Date().toISOString().slice(0, 10),
  effective_to: '',
  assigned_days: [1, 2, 3, 4, 5],
});

onMounted(async () => {
  await scheduleStore.fetchShifts();
  await employeeStore.fetchMetadata();
  try {
    const res = await apiClient.get('/employees', { params: { all: true, per_page: 1000 } });
    employees.value = res.data?.data || res.data || [];
  } catch {
    employees.value = employeeStore.employees;
  }
  if (scheduleStore.shifts[0]) {
    form.shift_id = scheduleStore.shifts[0].id;
  }
});

function onScopeTabKeydown(event) {
  const modes = ['department', 'employee'];
  const currentIdx = modes.indexOf(scopeMode.value);
  let nextMode = null;

  if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
    nextMode = modes[(currentIdx + 1) % modes.length];
  } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
    nextMode = modes[(currentIdx - 1 + modes.length) % modes.length];
  } else if (event.key === 'Home') {
    nextMode = modes[0];
  } else if (event.key === 'End') {
    nextMode = modes[modes.length - 1];
  }

  if (nextMode) {
    event.preventDefault();
    scopeMode.value = nextMode;
    if (typeof document !== 'undefined') {
      document.getElementById(`scope-tab-${nextMode}`)?.focus();
    }
  }
}

function toggleDay(dayId) {
  const idx = form.assigned_days.indexOf(dayId);
  if (idx > -1) {
    form.assigned_days.splice(idx, 1);
  } else {
    form.assigned_days.push(dayId);
    form.assigned_days.sort();
  }
}

function setWeekdayPreset(preset) {
  if (preset === 'standard') {
    form.assigned_days = [1, 2, 3, 4, 5];
  } else if (preset === 'sixday') {
    form.assigned_days = [1, 2, 3, 4, 5, 6];
  } else if (preset === 'all') {
    form.assigned_days = [1, 2, 3, 4, 5, 6, 7];
  }
}

async function submitAssignment() {
  if (!form.shift_id) {
    notify.warning('Validation Required', 'Please select a shift.');
    return;
  }
  if (scopeMode.value === 'department' && form.department_ids.length === 0) {
    notify.warning('Validation Required', 'Please select at least one department.');
    return;
  }
  if (scopeMode.value === 'employee' && form.employee_ids.length === 0) {
    notify.warning('Validation Required', 'Please select at least one employee.');
    return;
  }

  const payload = {
    shift_id: form.shift_id,
    effective_from: form.effective_from,
    effective_to: form.effective_to || null,
    assigned_days: form.assigned_days,
  };

  if (scopeMode.value === 'department') {
    payload.department_ids = form.department_ids;
  } else {
    payload.employee_ids = form.employee_ids;
  }

  await scheduleStore.bulkAssignShift(payload);

  // Clear selections
  form.department_ids = [];
  form.employee_ids = [];
}
</script>
