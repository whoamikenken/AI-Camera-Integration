<template>
    <section
        id="payroll-panel-summary"
        role="tabpanel"
        aria-labelledby="payroll-tab-summary"
        tabindex="0"
        class="space-y-6 focus:outline-hidden"
    >
        <!-- Filters Bar -->
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-wrap items-end gap-4">
            <div>
                <label for="payroll_filter_cycle" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">Cycle Type</label>
                <select
                    id="payroll_filter_cycle"
                    :value="cycleType"
                    @change="onCycleChange($event.target.value)"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
                >
                    <option value="bi-monthly">Bi-Monthly (2 Cut-Offs)</option>
                    <option value="monthly">Monthly (Calendar Month)</option>
                </select>
            </div>

            <div>
                <label for="payroll_filter_month" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">Month</label>
                <select
                    id="payroll_filter_month"
                    :value="month"
                    @change="onMonthChange(Number($event.target.value))"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
                >
                    <option v-for="m in 12" :key="m" :value="m">
                        {{ new Date(2026, m - 1).toLocaleString('en-US', { month: 'long' }) }}
                    </option>
                </select>
            </div>

            <div>
                <label for="payroll_filter_year" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">Year</label>
                <select
                    id="payroll_filter_year"
                    :value="year"
                    @change="onYearChange(Number($event.target.value))"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
                >
                    <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                </select>
            </div>

            <div v-if="cycleType === 'bi-monthly'">
                <label for="payroll_filter_cutoff" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">Cut-Off Period</label>
                <select
                    id="payroll_filter_cutoff"
                    :value="cutoffSequence"
                    @change="onCutoffChange(Number($event.target.value))"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
                >
                    <option :value="1">1st Cut-Off (ends day {{ policyD1 }})</option>
                    <option :value="2">2nd Cut-Off (ends day {{ policyD2 === 31 ? 'EOM' : policyD2 }})</option>
                </select>
            </div>

            <div class="flex-1 min-w-[200px]">
                <label for="payroll_search" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">Search Employee / Department</label>
                <input
                    id="payroll_search"
                    v-model="searchQuery"
                    type="text"
                    placeholder="Filter by name, code, or department..."
                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                />
            </div>

            <button
                type="button"
                @click="$emit('reload')"
                :disabled="isLoading"
                class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
            >
                ↻ Refresh
            </button>
        </div>

        <!-- Resolved Period Banner -->
        <div
            v-if="resolvedPeriodRange"
            class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 rounded-xl border bg-slate-50/80 dark:bg-slate-800/50 border-slate-200/80 dark:border-slate-800 text-xs"
        >
            <div class="flex flex-wrap items-center gap-2 text-slate-700 dark:text-slate-300">
                <span class="font-semibold text-slate-900 dark:text-slate-100">Resolved Cut-Off Window:</span>
                <span class="font-mono px-2 py-0.5 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-indigo-700 dark:text-indigo-300">
                    {{ resolvedPeriodRange }}
                </span>
                <span class="text-slate-500 dark:text-slate-400">({{ summaryPayload?.total_days || 0 }} calendar days)</span>
            </div>
            <span
                v-if="summaryPayload?.clamped && summaryPayload?.clamped_note"
                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30"
            >
                ⚠️ {{ summaryPayload.clamped_note }}
            </span>
        </div>

        <!-- Summary KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Eligible Employees</div>
                <div class="mt-1.5 text-2xl font-bold text-slate-900 dark:text-slate-100 font-mono">{{ filteredRows.length }}</div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ periodLabel }}</div>
            </div>
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Payable Days</div>
                <div class="mt-1.5 text-2xl font-bold text-emerald-600 dark:text-emerald-400 font-mono">{{ summary.payableDays.toFixed(1) }}</div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Present + 0.5×Half + Leave + Hol</div>
            </div>
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Work Hours</div>
                <div class="mt-1.5 text-2xl font-bold text-indigo-600 dark:text-indigo-400 font-mono">{{ summary.workHours.toFixed(1) }}h</div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Logged biometric hours</div>
            </div>
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Overtime</div>
                <div class="mt-1.5 text-2xl font-bold text-amber-600 dark:text-amber-400 font-mono">{{ summary.overtimeHours.toFixed(1) }}h</div>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Approved &amp; tracked OT</div>
            </div>
        </div>

        <!-- Payroll Breakdown Table -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">
                    {{ cycleType === 'bi-monthly' ? 'Bi-Monthly Cut-Off Attendance Sheet' : 'Monthly Payroll Attendance Sheet' }}
                </h2>
                <span class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ periodLabel }}</span>
            </div>

            <!-- Skeleton Loading Rows (Matches 12-Column Geometry) -->
            <div v-if="isLoading" class="overflow-x-auto" aria-hidden="true">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Employee</th>
                            <th scope="col" class="px-4 py-3 text-left">Department</th>
                            <th scope="col" class="px-3 py-3 text-right">Present</th>
                            <th scope="col" class="px-3 py-3 text-right">Half Day</th>
                            <th scope="col" class="px-3 py-3 text-right">Leave</th>
                            <th scope="col" class="px-3 py-3 text-right">Absent</th>
                            <th scope="col" class="px-3 py-3 text-right">Late (m)</th>
                            <th scope="col" class="px-3 py-3 text-right">UT (m)</th>
                            <th scope="col" class="px-3 py-3 text-right">Payable Days</th>
                            <th scope="col" class="px-3 py-3 text-right">Work Hours</th>
                            <th scope="col" class="px-3 py-3 text-right">OT</th>
                            <th scope="col" class="px-4 py-3 text-right">ND</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="i in 5" :key="`sum-skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                            <td class="px-4 py-3 space-y-1.5">
                                <div class="h-3.5 w-32 rounded bg-slate-200 dark:bg-slate-700"></div>
                                <div class="h-2.5 w-24 rounded bg-slate-100 dark:bg-slate-800"></div>
                            </td>
                            <td class="px-4 py-3"><div class="h-3.5 w-24 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td v-for="c in 10" :key="`sum-skel-c-${c}`" class="px-3 py-3">
                                <div class="h-3.5 w-10 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else-if="payrollStore.summaryError" role="alert" class="p-8 text-center">
                <div class="inline-flex flex-col items-center gap-3 max-w-md mx-auto p-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Attendance Summary</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-300">{{ payrollStore.summaryError }}</p>
                    </div>
                    <button
                        type="button"
                        @click="$emit('reload')"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    >
                        <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Retry</span>
                    </button>
                </div>
            </div>
            <div v-else-if="filteredRows.length === 0" class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">
                No payroll records found for the selected period.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Employee</th>
                            <th scope="col" class="px-4 py-3 text-left">Department</th>
                            <th scope="col" class="px-3 py-3 text-right">Present</th>
                            <th scope="col" class="px-3 py-3 text-right">Half Day</th>
                            <th scope="col" class="px-3 py-3 text-right">Leave</th>
                            <th scope="col" class="px-3 py-3 text-right">Absent</th>
                            <th scope="col" class="px-3 py-3 text-right">Late (m)</th>
                            <th scope="col" class="px-3 py-3 text-right">UT (m)</th>
                            <th scope="col" class="px-3 py-3 text-right">Payable Days</th>
                            <th scope="col" class="px-3 py-3 text-right">Work Hours</th>
                            <th scope="col" class="px-3 py-3 text-right">OT</th>
                            <th scope="col" class="px-4 py-3 text-right">ND</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="row in filteredRows" :key="row.employee_id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-slate-100">{{ row.employee_name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">{{ row.employee_code }} &bull; {{ row.designation }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ row.department }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ row.present_days }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ row.half_days }}</td>
                            <td class="px-3 py-3 text-right font-mono text-indigo-600 dark:text-indigo-400">{{ row.leave_days }}</td>
                            <td class="px-3 py-3 text-right font-mono" :class="row.absent_days > 0 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500 dark:text-slate-400'">
                                {{ row.absent_days }}
                            </td>
                            <td class="px-3 py-3 text-right font-mono" :class="Number(row.late_minutes || 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400'">
                                {{ row.late_minutes || 0 }}
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-slate-600 dark:text-slate-400">{{ row.undertime_minutes || 0 }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-emerald-700 dark:text-emerald-400">{{ row.payable_days }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-800 dark:text-slate-200">{{ Number(row.total_work_hours || 0).toFixed(2) }}h</td>
                            <td class="px-3 py-3 text-right font-mono" :class="Number(row.overtime_hours) > 0 ? 'text-amber-700 dark:text-amber-400 font-semibold' : 'text-slate-500 dark:text-slate-400'">
                                {{ Number(row.overtime_hours || 0).toFixed(2) }}h
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-indigo-600 dark:text-indigo-400">
                                {{ Number(row.night_diff_hours || 0).toFixed(2) }}h
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { AlertTriangle, RefreshCw } from 'lucide-vue-next';
import { useReportStore } from '../../stores/reportStore';
import { usePayrollStore } from '../../stores/payrollStore';

const props = defineProps({
    month: { type: Number, required: true },
    year: { type: Number, required: true },
    cycleType: { type: String, required: true },
    cutoffSequence: { type: Number, required: true },
    yearOptions: { type: Array, required: true },
    policyD1: { type: Number, required: true },
    policyD2: { type: Number, required: true },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits([
    'update:month',
    'update:year',
    'update:cycleType',
    'update:cutoffSequence',
    'reload',
]);

const reportStore = useReportStore();
const payrollStore = usePayrollStore();
const searchQuery = ref('');

const isLoading = computed(() => props.loading || payrollStore.loadingSummary);
const summaryPayload = computed(() => payrollStore.attendanceSummary || reportStore.payrollData);
const rows = computed(() => summaryPayload.value?.data || []);

const resolvedPeriodRange = computed(() => {
    const p = summaryPayload.value;
    if (p?.period_start && p?.period_end) return `${p.period_start} to ${p.period_end}`;
    return '';
});

const periodLabel = computed(() => {
    if (summaryPayload.value?.period) return summaryPayload.value.period;
    return new Date(props.year, props.month - 1).toLocaleString('en-US', { month: 'long', year: 'numeric' });
});

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return rows.value;
    return rows.value.filter((r) =>
        (r.employee_name || '').toLowerCase().includes(q) ||
        (r.employee_code || '').toLowerCase().includes(q) ||
        (r.department || '').toLowerCase().includes(q) ||
        (r.designation || '').toLowerCase().includes(q)
    );
});

const summary = computed(() => {
    return filteredRows.value.reduce(
        (acc, r) => {
            acc.payableDays += Number(r.payable_days || 0);
            acc.workHours += Number(r.total_work_hours || 0);
            acc.overtimeHours += Number(r.overtime_hours || 0);
            return acc;
        },
        { payableDays: 0, workHours: 0, overtimeHours: 0 }
    );
});

const onCycleChange = (val) => {
    emit('update:cycleType', val);
    emit('reload');
};

const onMonthChange = (val) => {
    emit('update:month', val);
    emit('reload');
};

const onYearChange = (val) => {
    emit('update:year', val);
    emit('reload');
};

const onCutoffChange = (val) => {
    emit('update:cutoffSequence', val);
    emit('reload');
};

onMounted(() => {
    emit('reload');
});
</script>
