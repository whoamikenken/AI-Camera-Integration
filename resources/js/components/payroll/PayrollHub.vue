<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                    <Wallet class="w-5 h-5 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
                    <span>Payroll &amp; Attendance Hub</span>
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Execute payroll runs, configure monthly or bi-monthly cut-offs, manage compensation, and issue employee payslips.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span
                    v-if="payrollStore.defaultPolicy"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-semibold border bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30"
                >
                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 dark:bg-indigo-400"></span>
                    Active Policy: {{ activePolicyBadge }}
                </span>
                <button
                    v-if="activeTab === 'summary'"
                    type="button"
                    @click="handleDirectExport('csv')"
                    :disabled="exporting || loadingSummary"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer transition-colors"
                >
                    <Download class="w-3.5 h-3.5 shrink-0" aria-hidden="true" /> Export CSV
                </button>
                <button
                    v-if="activeTab === 'summary'"
                    type="button"
                    @click="handleDirectExport('json')"
                    :disabled="exporting || loadingSummary"
                    class="px-4 py-2 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer transition-colors"
                >
                    <FileJson class="w-3.5 h-3.5 shrink-0" aria-hidden="true" /> Export JSON
                </button>
                <button
                    v-if="activeTab === 'runs' && canManagePayroll"
                    type="button"
                    @click="showNewRunModal = true"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 shadow-xs cursor-pointer transition-colors"
                >
                    <Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Create Payroll Run
                </button>
            </div>
        </div>

        <!-- Inline Non-Blocking Policy Error Banner -->
        <SectionErrorBanner
            :message="payrollStore.policiesError || ''"
            :retrying="payrollStore.loadingPolicies"
            @retry="payrollStore.fetchPolicies()"
        />

        <!-- Tabs Navigation (Unified ModuleTabs — WAI-ARIA 5 Tabs) -->
        <ModuleTabs
            v-model="activeTab"
            :tabs="tabs"
            id-prefix="payroll"
            aria-label="Payroll Hub sections"
        />

        <!-- Lazy-Loaded Per-Tab Async Panels (Mounted only when active via v-if) -->
        <PayrollRunsTab
            v-if="activeTab === 'runs'"
            v-model:createModalOpen="showNewRunModal"
            :year-options="yearOptions"
        />
        <PayrollSummaryTab
            v-else-if="activeTab === 'summary'"
            v-model:month="month"
            v-model:year="year"
            v-model:cycleType="filterCycleType"
            v-model:cutoffSequence="cutoffSequence"
            :year-options="yearOptions"
            :policy-d1="policyD1"
            :policy-d2="policyD2"
            :loading="loadingSummary"
            @reload="loadPayroll"
        />
        <PayrollPolicyTab
            v-else-if="activeTab === 'policy'"
            @policy-saved="onPolicySaved"
        />
        <PayrollCompensationTab
            v-else-if="activeTab === 'compensation'"
        />
        <PayrollPayslipsTab
            v-else-if="activeTab === 'payslips'"
        />
    </div>
</template>

<script setup>
import { ref, computed, defineAsyncComponent, onMounted, onUnmounted } from 'vue';
import {
    BarChart3,
    Briefcase,
    CreditCard,
    Download,
    FileJson,
    Plus,
    Receipt,
    Settings,
    Wallet,
} from 'lucide-vue-next';
import { useReportStore } from '../../stores/reportStore';
import { usePayrollStore } from '../../stores/payrollStore';
import { useAuthStore } from '../../stores/authStore';
import ModuleTabs from '../common/ModuleTabs.vue';
import SectionErrorBanner from '../common/SectionErrorBanner.vue';

const PayrollRunsTab = defineAsyncComponent(() => import('./PayrollRunsTab.vue'));
const PayrollSummaryTab = defineAsyncComponent(() => import('./PayrollSummaryTab.vue'));
const PayrollPolicyTab = defineAsyncComponent(() => import('./PayrollPolicyTab.vue'));
const PayrollCompensationTab = defineAsyncComponent(() => import('./PayrollCompensationTab.vue'));
const PayrollPayslipsTab = defineAsyncComponent(() => import('./PayrollPayslipsTab.vue'));

const reportStore = useReportStore();
const payrollStore = usePayrollStore();
const authStore = useAuthStore();

const tabs = [
    { id: 'runs', label: 'Payroll Runs & Ledger', icon: Briefcase },
    { id: 'summary', label: 'Attendance Summary by Cut-Off', icon: BarChart3 },
    { id: 'policy', label: 'Cut-Off & Policy Configuration', icon: Settings },
    { id: 'compensation', label: 'Compensation & Components', icon: CreditCard },
    { id: 'payslips', label: 'Payslips', icon: Receipt },
];

const activeTab = ref('runs');
const showNewRunModal = ref(false);

const month = ref(new Date().getMonth() + 1);
const year = ref(new Date().getFullYear());
const filterCycleType = ref('bi-monthly');
const cutoffSequence = ref(1);
const loadingSummary = ref(false);
const exporting = ref(false);

const canManagePayroll = computed(() => authStore.hasPermission('payroll.manage'));

const yearOptions = computed(() => {
    const curr = new Date().getFullYear();
    return [curr + 1, curr, curr - 1, curr - 2];
});

const policyD1 = computed(() => payrollStore.defaultPolicy?.cutoff_1_end_day ?? 15);
const policyD2 = computed(() => payrollStore.defaultPolicy?.cutoff_2_end_day ?? 31);

const activePolicyBadge = computed(() => {
    const p = payrollStore.defaultPolicy;
    if (!p) return '';
    if (p.cycle_type === 'monthly') return 'Monthly (Calendar Month)';
    const d2Label = p.cutoff_2_end_day === 31 ? 'End of Month' : `Day ${p.cutoff_2_end_day}`;
    return `Bi-Monthly (Day ${p.cutoff_1_end_day} & ${d2Label})`;
});

const buildCycleParams = () => {
    const params = {
        month: month.value,
        year: year.value,
        cycle_type: filterCycleType.value,
    };
    if (filterCycleType.value === 'bi-monthly') {
        params.cutoff_sequence = cutoffSequence.value;
        params.cutoff_1_end_day = policyD1.value;
        params.cutoff_2_end_day = policyD2.value;
    }
    return params;
};

const loadPayroll = async () => {
    loadingSummary.value = true;
    try {
        await payrollStore.fetchAttendanceSummary(buildCycleParams());
    } finally {
        loadingSummary.value = false;
    }
};

const onPolicySaved = async (cycleType) => {
    if (cycleType) {
        filterCycleType.value = cycleType;
    }
    await loadPayroll();
};

const handleDirectExport = async (format) => {
    exporting.value = true;
    try {
        const extra = { cycle_type: filterCycleType.value };
        if (filterCycleType.value === 'bi-monthly') {
            extra.cutoff_sequence = cutoffSequence.value;
            extra.cutoff_1_end_day = policyD1.value;
            extra.cutoff_2_end_day = policyD2.value;
        }
        await reportStore.exportPayroll(month.value, year.value, format, extra);
    } finally {
        exporting.value = false;
    }
};

onMounted(async () => {
    payrollStore.subscribePayrollChannel();
    await payrollStore.fetchPolicies();
    if (payrollStore.defaultPolicy?.cycle_type) {
        filterCycleType.value = payrollStore.defaultPolicy.cycle_type;
    }
});

onUnmounted(() => {
    payrollStore.unsubscribePayrollChannel();
});
</script>
