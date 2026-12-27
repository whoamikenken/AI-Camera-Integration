<template>
    <div class="space-y-5">
        <!-- Hub Header -->
        <div class="bg-white dark:bg-slate-900 px-5 py-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
            <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <span aria-hidden="true">📊</span> Biometric Attendance Engine
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Real-time biometric clock logs, shift reconciliation, and daily roster.</p>
        </div>

        <!-- Inline Non-Blocking Error Banner -->
        <SectionErrorBanner
            :message="attendanceStore.error || ''"
            :retrying="attendanceStore.loading"
            @retry="attendanceStore.fetchDailyAttendance()"
        />

        <!-- Unified Module Tab Bar -->
        <ModuleTabs v-slot="{ tablistClass, getTabClass, handleKeydown }">
            <div role="tablist" aria-label="Attendance navigation tabs" class="flex flex-wrap items-center gap-1.5" :class="tablistClass" @keydown="handleKeydown">
                <button
                    type="button"
                    role="tab"
                    id="attendance-tab-dashboard"
                    :aria-selected="activeSubTab === 'dashboard' ? 'true' : 'false'"
                    aria-controls="attendance-panel-dashboard"
                    :tabindex="activeSubTab === 'dashboard' ? 0 : -1"
                    @click="activeSubTab = 'dashboard'"
                    :class="getTabClass(activeSubTab === 'dashboard')"
                >
                    <span aria-hidden="true">📈</span> Overview Dashboard
                </button>
                <button
                    type="button"
                    role="tab"
                    id="attendance-tab-roster"
                    :aria-selected="activeSubTab === 'roster' ? 'true' : 'false'"
                    aria-controls="attendance-panel-roster"
                    :tabindex="activeSubTab === 'roster' ? 0 : -1"
                    @click="activeSubTab = 'roster'"
                    :class="getTabClass(activeSubTab === 'roster')"
                >
                    <span aria-hidden="true">📋</span> Daily Roster &amp; Records
                </button>
            </div>
        </ModuleTabs>

        <!-- Sub Tabs Content -->
        <div
            v-if="activeSubTab === 'dashboard'"
            id="attendance-panel-dashboard"
            role="tabpanel"
            aria-labelledby="attendance-tab-dashboard"
            tabindex="0"
            class="focus:outline-none"
        >
            <AttendanceDashboard />
        </div>
        <div
            v-else-if="activeSubTab === 'roster'"
            id="attendance-panel-roster"
            role="tabpanel"
            aria-labelledby="attendance-tab-roster"
            tabindex="0"
            class="focus:outline-none"
        >
            <DailyAttendanceRoster />
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { useAttendanceStore } from '../../stores/attendanceStore';
import ModuleTabs from '../common/ModuleTabs.vue';
import SectionErrorBanner from '../common/SectionErrorBanner.vue';
import AttendanceDashboard from './AttendanceDashboard.vue';
import DailyAttendanceRoster from './DailyAttendanceRoster.vue';

const attendanceStore = useAttendanceStore();
const activeSubTab = ref('dashboard');
</script>
