<template>
    <section
        id="payroll-panel-payslips"
        role="tabpanel"
        aria-labelledby="payroll-tab-payslips"
        tabindex="0"
        class="space-y-6 focus:outline-hidden"
    >
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Issued Payslips Directory</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Immutable snapshots generated when payroll runs are finalized.</p>
                </div>
                <button type="button" @click="payrollStore.fetchPayslips()" class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">↻ Refresh</button>
            </div>

            <!-- Skeleton Loading Table (Matches 6-Column Geometry) -->
            <div v-if="payrollStore.loadingPayslips" class="overflow-x-auto" aria-hidden="true">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Payslip #</th>
                            <th scope="col" class="px-4 py-3 text-left">Employee</th>
                            <th scope="col" class="px-3 py-3 text-left">Period</th>
                            <th scope="col" class="px-3 py-3 text-right">Gross Pay</th>
                            <th scope="col" class="px-3 py-3 text-right">Net Pay</th>
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="i in 5" :key="`ps-skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                            <td class="px-4 py-3"><div class="h-3.5 w-28 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-4 py-3"><div class="h-3.5 w-36 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-3.5 w-32 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-3.5 w-16 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-3.5 w-16 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-4 py-3"><div class="h-6 w-24 ml-auto rounded-lg bg-slate-200 dark:bg-slate-700"></div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else-if="payrollStore.payslipsError" role="alert" class="p-8 text-center">
                <div class="inline-flex flex-col items-center gap-3 max-w-md mx-auto p-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Payslips</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-300">{{ payrollStore.payslipsError }}</p>
                    </div>
                    <button
                        type="button"
                        @click="payrollStore.fetchPayslips()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    >
                        <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Retry</span>
                    </button>
                </div>
            </div>
            <div v-else-if="payrollStore.payslips.length === 0" class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">No payslips have been issued yet. Finalize an approved payroll run to generate payslips.</div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Payslip #</th>
                            <th scope="col" class="px-4 py-3 text-left">Employee</th>
                            <th scope="col" class="px-3 py-3 text-left">Period</th>
                            <th scope="col" class="px-3 py-3 text-right">Gross Pay</th>
                            <th scope="col" class="px-3 py-3 text-right">Net Pay</th>
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="ps in payrollStore.payslips" :key="ps.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors">
                            <td class="px-4 py-3 font-mono font-bold text-indigo-600 dark:text-indigo-400">{{ ps.payslip_number }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-slate-100">{{ ps.employee?.first_name }} {{ ps.employee?.last_name }} <span class="text-slate-500 dark:text-slate-400 font-mono">({{ ps.employee?.employee_code }})</span></td>
                            <td class="px-3 py-3 font-mono text-slate-600 dark:text-slate-300">{{ ps.period_start }} → {{ ps.period_end }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(ps.snapshot_payload?.totals?.gross_pay) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ formatMoney(ps.snapshot_payload?.totals?.net_pay) }}</td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button type="button" @click="openPreviewModal(ps)" class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Preview</button>
                                <button type="button" @click="payrollStore.downloadPayslip(ps)" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">PDF</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Printable Payslip Preview Modal -->
        <div
            v-if="previewPayslip"
            ref="previewModalRef"
            role="dialog"
            aria-modal="true"
            aria-labelledby="payslip-preview-title"
            tabindex="-1"
            @keydown.escape="closePreviewModal"
            @click.self="closePreviewModal"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="payslip-preview-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Payslip {{ previewPayslip.payslip_number }}</h3>
                    <button type="button" @click="closePreviewModal" aria-label="Close payslip preview dialog" class="text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
                </div>
                <div id="printable-payslip" class="bg-white text-slate-900 border border-slate-200 rounded-xl p-5 space-y-4 text-xs">
                    <div class="flex flex-wrap justify-between gap-2 border-b border-slate-200 pb-3">
                        <div>
                            <div class="font-bold text-sm">{{ previewPayslip.snapshot_payload?.company?.name }}</div>
                            <div>{{ previewPayslip.snapshot_payload?.employee?.full_name }} ({{ previewPayslip.snapshot_payload?.employee?.employee_code }})</div>
                        </div>
                        <div class="text-right font-mono">
                            <div>{{ previewPayslip.payslip_number }}</div>
                            <div>{{ previewPayslip.period_start }} → {{ previewPayslip.period_end }}</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <div class="font-bold uppercase text-[11px] mb-1">Earnings</div>
                            <div v-for="(e, idx) in (previewPayslip.snapshot_payload?.earnings || [])" :key="idx" class="flex justify-between py-0.5 border-b border-slate-100">
                                <span>{{ e.description }}</span>
                                <span class="font-mono">{{ formatMoney(e.amount) }}</span>
                            </div>
                        </div>
                        <div>
                            <div class="font-bold uppercase text-[11px] mb-1">Deductions</div>
                            <div v-for="(d, idx) in (previewPayslip.snapshot_payload?.deductions || [])" :key="idx" class="flex justify-between py-0.5 border-b border-slate-100">
                                <span>{{ d.description }}</span>
                                <span class="font-mono">{{ formatMoney(d.amount) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex justify-between items-center pt-2 border-t-2 border-slate-900 font-bold text-sm">
                        <span>Net Pay</span>
                        <span class="font-mono text-emerald-700">{{ previewPayslip.snapshot_payload?.employee?.currency || 'PHP' }} {{ formatMoney(previewPayslip.snapshot_payload?.totals?.net_pay) }}</span>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="closePreviewModal" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Close</button>
                    <button type="button" @click="payrollStore.downloadPayslip(previewPayslip)" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">Download PDF</button>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { ref, nextTick, onMounted } from 'vue';
import { AlertTriangle, RefreshCw } from 'lucide-vue-next';
import { usePayrollStore } from '../../stores/payrollStore';

const payrollStore = usePayrollStore();
const previewPayslip = ref(null);
const previewModalRef = ref(null);
let previewTriggerEl = null;

const formatMoney = (val) => Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const openPreviewModal = (ps) => {
    if (typeof document !== 'undefined') {
        previewTriggerEl = document.activeElement;
    }
    previewPayslip.value = ps;
    nextTick(() => {
        previewModalRef.value?.focus();
    });
};

const closePreviewModal = () => {
    previewPayslip.value = null;
    if (previewTriggerEl && typeof previewTriggerEl.focus === 'function') {
        const el = previewTriggerEl;
        previewTriggerEl = null;
        nextTick(() => el.focus());
    }
};

onMounted(() => {
    payrollStore.fetchPayslips();
});
</script>
