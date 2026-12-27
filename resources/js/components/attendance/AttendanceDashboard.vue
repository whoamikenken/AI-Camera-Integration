<template>
    <div class="space-y-6">
        <!-- KPI Metrics Grid -->
        <div data-theme-kpi-grid>
            <div v-if="attendanceStore.loading" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4" aria-hidden="true">
                <div v-for="i in 6" :key="`skel-kpi-${i}`" class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs animate-pulse motion-reduce:animate-none space-y-2">
                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-20"></div>
                    <div class="h-8 bg-slate-200 dark:bg-slate-700 rounded w-16"></div>
                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-24"></div>
                </div>
            </div>
            <div v-else class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 uppercase font-bold tracking-wider">Total Scheduled</div>
                    <div class="text-2xl font-bold text-slate-900 dark:text-slate-100 mt-1 font-mono">{{ attendanceStore.stats.total_employees }}</div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Total Headcount</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                    <div class="text-[11px] text-emerald-700 dark:text-emerald-400 uppercase font-bold tracking-wider">Present Today</div>
                    <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1 font-mono">{{ attendanceStore.stats.present }}</div>
                    <div class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium mt-1">{{ attendanceStore.stats.attendance_rate }}% Rate</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                    <div class="text-[11px] text-rose-700 dark:text-rose-400 uppercase font-bold tracking-wider">Absent</div>
                    <div class="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1 font-mono">{{ attendanceStore.stats.absent }}</div>
                    <div class="text-[10px] text-rose-500 dark:text-rose-400 font-medium mt-1">Unexcused / Missing</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                    <div class="text-[11px] text-amber-700 dark:text-amber-400 uppercase font-bold tracking-wider">Late Arrivals</div>
                    <div class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1 font-mono">{{ attendanceStore.stats.late }}</div>
                    <div class="text-[10px] text-amber-600 dark:text-amber-400 font-medium mt-1">Past Grace Period</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                    <div class="text-[11px] text-indigo-700 dark:text-indigo-400 uppercase font-bold tracking-wider">On Leave</div>
                    <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 font-mono">{{ attendanceStore.stats.on_leave }}</div>
                    <div class="text-[10px] text-indigo-600 dark:text-indigo-400 font-medium mt-1">Approved Leaves</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                    <div class="text-[11px] text-sky-700 dark:text-sky-400 uppercase font-bold tracking-wider">Early Out</div>
                    <div class="text-2xl font-bold text-sky-600 dark:text-sky-400 mt-1 font-mono">{{ attendanceStore.stats.early_out }}</div>
                    <div class="text-[10px] text-sky-600 dark:text-sky-400 font-medium mt-1">Left Before End</div>
                </div>
            </div>
        </div>

        <!-- Live Real-Time Ticker & Quick Who's In Panel -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left: Who's Currently In / Recent Arrivals -->
            <div class="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 space-y-4 shadow-xs">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center space-x-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse motion-reduce:animate-none"></span>
                        <h3 class="font-bold text-slate-900 dark:text-slate-100 text-base">Live Attendance Clock-In Stream</h3>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">Real-Time Feed</span>
                </div>

                <div
                    v-if="attendanceStore.recentLivePunches.length === 0"
                    role="status"
                    aria-live="polite"
                    class="rounded-xl border border-dashed border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 px-6 py-10 text-center space-y-4"
                >
                    <div class="relative mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-indigo-600 dark:text-indigo-300">
                        <span class="absolute -top-1 -right-1 flex h-3 w-3" aria-hidden="true">
                            <span class="animate-ping motion-reduce:animate-none absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                        </span>
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" />
                        </svg>
                    </div>

                    <div class="space-y-1 max-w-md mx-auto">
                        <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">Awaiting Live Attendance Clock-Ins</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                            No facial recognition clock-in events have been recorded in this session yet. Verified employee scans from edge cameras will stream here automatically in real time.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-2 text-[11px]">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30 font-medium">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse motion-reduce:animate-none" aria-hidden="true"></span>
                            Listening for MQTT Scans
                        </span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 font-medium">
                            Auto Shift &amp; Grace Matching
                        </span>
                    </div>

                    <div class="pt-1">
                        <button
                            type="button"
                            @click="showManualModal = true"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 shadow-2xs transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <span aria-hidden="true">✍️</span>
                            <span>Record Manual Clock Punch</span>
                        </button>
                    </div>
                </div>
                <div 
                    v-else 
                    role="log"
                    aria-live="polite" 
                    aria-relevant="additions text" 
                    class="space-y-2 max-h-80 overflow-y-auto pr-1"
                >
                    <div v-for="punch in attendanceStore.recentLivePunches" :key="punch.id"
                        class="flex items-center justify-between p-3.5 bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 rounded-xl hover:bg-slate-100/70 dark:hover:bg-slate-800 transition-colors">
                        <div class="flex items-center space-x-3">
                            <div :class="punch.direction === 'in' ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30' : 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30'"
                                class="w-8 h-8 rounded-lg border flex items-center justify-center font-bold text-xs uppercase shadow-2xs">
                                {{ punch.direction }}
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ punch.employee_name }}</div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">{{ punch.employee_code }} • {{ punch.department_name || 'General' }}</div>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ formatTime(punch.punch_time) }}</div>
                            <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">{{ punch.device_id || punch.source }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Daily Roster Summary / Quick Actions -->
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 space-y-4 flex flex-col justify-between shadow-xs">
                <div class="space-y-4">
                    <h3 class="font-bold text-slate-900 dark:text-slate-100 text-base">Quick Attendance Actions</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Biometric camera events automatically calculate clock-ins, late arrivals, and total work hours. Use the buttons below for manual interventions.
                    </p>

                    <div class="space-y-2.5 pt-2">
                        <button @click="showManualModal = true" class="w-full py-2.5 px-4 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl transition-colors flex items-center justify-center gap-2 shadow-xs cursor-pointer">
                            <span>✍️</span> Record Manual Clock Punch
                        </button>
                        <button @click="triggerFinalize" class="w-full py-2.5 px-4 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-semibold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer">
                            <span>⚙️</span> Finalize Today's Attendance
                        </button>
                    </div>
                </div>

                <div class="p-4 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700/80 rounded-xl text-xs text-slate-600 dark:text-slate-300 space-y-1">
                    <div class="font-semibold text-slate-800 dark:text-slate-200">💡 Biometric Telemetry Tip</div>
                    <div class="text-slate-500 dark:text-slate-400 leading-relaxed">Cameras on <strong class="text-indigo-600 dark:text-indigo-400">entry</strong> channels automatically register first clock-in. Overtime &amp; breaks are calculated against assigned shifts.</div>
                </div>
            </div>
        </div>

        <!-- Modals -->
        <ManualAttendanceEntry :isOpen="showManualModal" @close="showManualModal = false" @saved="attendanceStore.fetchDailyAttendance" />
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useAttendanceStore } from '../../stores/attendanceStore';
import ManualAttendanceEntry from './ManualAttendanceEntry.vue';
import notify from '../../utils/notify';

const attendanceStore = useAttendanceStore();
const showManualModal = ref(false);

onMounted(() => {
    if (!attendanceStore.dailyRoster.length && !attendanceStore.loading) {
        attendanceStore.fetchDailyAttendance();
    }
});

const triggerFinalize = async () => {
    const confirmed = await notify.confirm(
        'Finalize Today\'s Attendance',
        'Finalize today attendance records for all active employees? This will mark unexcused absences and calculate overtime.',
        'Yes, Finalize Today'
    );
    if (confirmed) {
        await attendanceStore.triggerDailyFinalizer();
    }
};

const formatTime = (ts) => {
    if (!ts) return '';
    try {
        const d = new Date(ts);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    } catch {
        return ts;
    }
};
</script>
