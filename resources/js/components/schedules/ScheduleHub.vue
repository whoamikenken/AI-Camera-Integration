<template>
  <div class="space-y-5">
    <!-- Hub Header -->
    <div class="bg-white dark:bg-slate-900 px-5 py-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
      <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
        <span aria-hidden="true">🕐</span> Work Schedules &amp; Rosters
      </h2>
      <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
        Configure shift policies, assign working hours to employees &amp; departments, and manage holiday calendars.
      </p>
    </div>

    <!-- Unified Full-Width Module Tab Bar (single row at desktop) -->
    <ModuleTabs v-slot="{ tablistClass, getTabClass, handleKeydown }">
      <div role="tablist" aria-label="Schedule navigation tabs" class="flex flex-wrap items-center gap-1.5" :class="tablistClass" @keydown="handleKeydown">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          type="button"
          role="tab"
          :id="'schedule-tab-' + tab.id"
          :aria-selected="activeTab === tab.id ? 'true' : 'false'"
          :aria-controls="'schedule-panel-' + tab.id"
          :tabindex="activeTab === tab.id ? 0 : -1"
          @click="activeTab = tab.id"
          :class="getTabClass(activeTab === tab.id)"
        >
          <span aria-hidden="true">{{ tab.icon }}</span>
          <span>{{ tab.label }}</span>
        </button>
      </div>
    </ModuleTabs>

    <!-- Active Sub-View -->
    <div>
      <div
        v-if="activeTab === 'shifts'"
        id="schedule-panel-shifts"
        role="tabpanel"
        aria-labelledby="schedule-tab-shifts"
        tabindex="0"
        class="focus:outline-none"
      >
        <ShiftManager />
      </div>
      <div
        v-else-if="activeTab === 'assignments'"
        id="schedule-panel-assignments"
        role="tabpanel"
        aria-labelledby="schedule-tab-assignments"
        tabindex="0"
        class="focus:outline-none"
      >
        <ShiftAssignment />
      </div>
      <div
        v-else-if="activeTab === 'holidays'"
        id="schedule-panel-holidays"
        role="tabpanel"
        aria-labelledby="schedule-tab-holidays"
        tabindex="0"
        class="focus:outline-none"
      >
        <HolidayCalendar />
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import ModuleTabs from '../common/ModuleTabs.vue';
import ShiftManager from './ShiftManager.vue';
import ShiftAssignment from './ShiftAssignment.vue';
import HolidayCalendar from './HolidayCalendar.vue';

const activeTab = ref('shifts');

const tabs = [
  { id: 'shifts', label: 'Shift Definitions', icon: '⏱️' },
  { id: 'assignments', label: 'Roster Assignments', icon: '📋' },
  { id: 'holidays', label: 'Holiday Calendar', icon: '🗓️' },
];
</script>
