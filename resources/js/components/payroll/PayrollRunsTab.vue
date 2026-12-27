<template>
    <section
        id="payroll-panel-runs"
        role="tabpanel"
        aria-labelledby="payroll-tab-runs"
        tabindex="0"
        class="space-y-6 focus:outline-hidden"
    >
        <!-- Runs List -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Payroll Runs</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Select a run to inspect the computed ledger, review anomalies, and transition approvals.</p>
                </div>
                <button
                    type="button"
                    @click="payrollStore.fetchRuns()"
                    class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer"
                >
                    ↻ Refresh Runs
                </button>
            </div>

            <!-- Skeleton Loading Table (Matches 8-Column Geometry) -->
            <div v-if="payrollStore.loadingRuns" class="overflow-x-auto" aria-hidden="true">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Run Code</th>
                            <th scope="col" class="px-4 py-3 text-left">Period</th>
                            <th scope="col" class="px-3 py-3 text-left">Cycle / Group</th>
                            <th scope="col" class="px-3 py-3 text-left">Status</th>
                            <th scope="col" class="px-3 py-3 text-right">Employees</th>
                            <th scope="col" class="px-3 py-3 text-right">Gross Pay</th>
                            <th scope="col" class="px-3 py-3 text-right">Net Pay</th>
                            <th scope="col" class="px-4 py-3 text-right">Anomalies</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="i in 3" :key="`run-skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                            <td class="px-4 py-3"><div class="h-4 w-28 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-4 py-3"><div class="h-4 w-36 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-4 w-20 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-5 w-20 rounded-full bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-4 w-10 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-4 w-20 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-3 py-3"><div class="h-4 w-20 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            <td class="px-4 py-3"><div class="h-4 w-12 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else-if="payrollStore.runsError" role="alert" class="p-8 text-center">
                <div class="inline-flex flex-col items-center gap-3 max-w-md mx-auto p-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Payroll Runs</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-300">{{ payrollStore.runsError }}</p>
                    </div>
                    <button
                        type="button"
                        @click="payrollStore.fetchRuns()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    >
                        <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Retry</span>
                    </button>
                </div>
            </div>
            <div v-else-if="payrollStore.runs.length === 0" class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">
                No payroll runs created yet. Click <strong>Create Payroll Run</strong> to start a new pay period.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Run Code</th>
                            <th scope="col" class="px-4 py-3 text-left">Period</th>
                            <th scope="col" class="px-3 py-3 text-left">Cycle / Group</th>
                            <th scope="col" class="px-3 py-3 text-left">Status</th>
                            <th scope="col" class="px-3 py-3 text-right">Employees</th>
                            <th scope="col" class="px-3 py-3 text-right">Gross Pay</th>
                            <th scope="col" class="px-3 py-3 text-right">Net Pay</th>
                            <th scope="col" class="px-4 py-3 text-right">Anomalies</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr
                            v-for="run in payrollStore.runs"
                            :key="run.id"
                            @click="selectRun(run)"
                            class="cursor-pointer transition-colors"
                            :class="payrollStore.activeRun?.id === run.id
                                ? 'bg-indigo-50/60 dark:bg-indigo-500/10'
                                : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/80'"
                        >
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    @click.stop="selectRun(run)"
                                    :aria-pressed="payrollStore.activeRun?.id === run.id ? 'true' : 'false'"
                                    :aria-label="`Select payroll run ${run.run_code}`"
                                    class="font-mono font-bold text-slate-900 dark:text-slate-100 hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline text-left cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                >
                                    {{ run.run_code }}
                                </button>
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">{{ run.period_start }} → {{ run.period_end }}</td>
                            <td class="px-3 py-3 text-slate-600 dark:text-slate-300">
                                {{ run.cycle_type }} <span v-if="run.group" class="text-[11px] text-slate-500 dark:text-slate-400">({{ run.group.name }})</span>
                            </td>
                            <td class="px-3 py-3">
                                <span :class="runStatusBadge(run.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border">
                                    {{ run.status }}
                                </span>
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ run.total_employees }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(run.total_gross_pay) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ formatMoney(run.total_net_pay) }}</td>
                            <td class="px-4 py-3 text-right font-mono">
                                <span v-if="run.blocking_anomalies_count > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30">
                                    {{ run.blocking_anomalies_count }} blocking
                                </span>
                                <span v-else class="text-slate-500 dark:text-slate-400">0</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Active Run Action Bar & Ledger -->
        <div v-if="payrollStore.activeRun" class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden space-y-4 p-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-100 dark:border-slate-800 pb-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 font-mono">{{ payrollStore.activeRun.run_code }}</h3>
                        <span :class="runStatusBadge(payrollStore.activeRun.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border">
                            {{ payrollStore.activeRun.status }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Period: {{ payrollStore.activeRun.period_start }} to {{ payrollStore.activeRun.period_end }}
                        <span v-if="payrollStore.activeRun.pay_date"> &bull; Pay Date: {{ payrollStore.activeRun.pay_date }}</span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="canManagePayroll && ['DRAFT', 'COMPUTED', 'REVIEWED', 'FAILED'].includes(payrollStore.activeRun.status)"
                        type="button"
                        @click="handleComputeRun"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        ⚡ Compute Payroll
                    </button>
                    <button
                        v-if="canManagePayroll && payrollStore.activeRun.status === 'COMPUTED'"
                        type="button"
                        @click="handleTransition('review', 'Mark Run Reviewed?', 'Confirm HR review of computed totals before approval.')"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        🔍 Mark Reviewed
                    </button>
                    <button
                        v-if="canApprovePayroll && payrollStore.activeRun.status === 'REVIEWED'"
                        type="button"
                        @click="handleTransition('approve', 'Approve Payroll Run?', 'Confirm finance/admin approval for this payroll run.')"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        ✅ Approve Run
                    </button>
                    <button
                        v-if="(canManagePayroll || canApprovePayroll) && ['REVIEWED', 'APPROVED'].includes(payrollStore.activeRun.status)"
                        type="button"
                        @click="handleTransition('reopen', 'Reopen Payroll Run?', 'This will return the run to COMPUTED for recomputation.')"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        ↩ Reopen
                    </button>
                    <button
                        v-if="canFinalizePayroll && payrollStore.activeRun.status === 'APPROVED'"
                        type="button"
                        @click="handleTransition('finalize', 'Finalize Payroll Run & Issue Payslips?', 'This locks attendance records for the period and publishes employee payslips.')"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-purple-600 hover:bg-purple-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        🔒 Finalize &amp; Issue Payslips
                    </button>
                    <button
                        v-if="canFinalizePayroll && payrollStore.activeRun.status === 'FINALIZED'"
                        type="button"
                        @click="handleTransition('mark-paid', 'Mark Payroll Run Disbursed?', 'Mark all finalized items in this run as paid.')"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        💸 Mark Paid
                    </button>
                    <button
                        v-if="canFinalizePayroll && payrollStore.activeRun.status !== 'VOIDED'"
                        type="button"
                        @click="openVoidModal"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        ✖ Void Run
                    </button>
                    <button
                        type="button"
                        @click="payrollStore.exportRun(payrollStore.activeRun.id, payrollStore.activeRun.run_code, 'xlsx')"
                        class="px-3 py-2 bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30 rounded-xl text-xs font-semibold cursor-pointer"
                    >
                        📊 XLSX
                    </button>
                    <button
                        type="button"
                        @click="payrollStore.exportRun(payrollStore.activeRun.id, payrollStore.activeRun.run_code, 'csv')"
                        class="px-3 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer"
                    >
                        📥 CSV
                    </button>
                </div>
            </div>

            <!-- Finalized / Paid Disbursement & Compliance Actions -->
            <div
                v-if="['FINALIZED', 'PAID'].includes(payrollStore.activeRun.status)"
                class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 flex flex-col xl:flex-row xl:items-center justify-between gap-3"
            >
                <div class="space-y-0.5">
                    <h4 class="text-xs font-bold text-slate-900 dark:text-slate-100">Disbursement &amp; Statutory Compliance</h4>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Export bank credit files, monthly remittance schedules, or batch-distribute payslips.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Bank Disbursement Export -->
                    <div class="inline-flex items-center gap-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-1">
                        <label for="bank-disbursement-format" class="sr-only">Bank disbursement template</label>
                        <select
                            id="bank-disbursement-format"
                            v-model="bankDisbursementFormat"
                            class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-1 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <option value="generic">Generic Bank</option>
                            <option value="bdo">BDO Payroll</option>
                            <option value="bpi">BPI ExpressLink</option>
                        </select>
                        <label for="bank-disbursement-file-format" class="sr-only">Bank disbursement file format</label>
                        <select
                            id="bank-disbursement-file-format"
                            v-model="bankDisbursementFileFormat"
                            class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-1 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <option value="csv">CSV</option>
                            <option value="xlsx">XLSX</option>
                        </select>
                        <button
                            type="button"
                            @click="handleExportBankDisbursement"
                            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            🏦 Export Bank Disbursement
                        </button>
                    </div>

                    <!-- Statutory Remittance Export -->
                    <div class="inline-flex items-center gap-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-1">
                        <label for="statutory-agency-select" class="sr-only">Statutory remittance agency</label>
                        <select
                            id="statutory-agency-select"
                            v-model="statutoryAgency"
                            class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-1 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <option value="all">All Statutory</option>
                            <option value="sss">SSS</option>
                            <option value="philhealth">PhilHealth</option>
                            <option value="pagibig">Pag-IBIG</option>
                            <option value="withholding_tax">Withholding Tax</option>
                        </select>
                        <button
                            type="button"
                            @click="handleExportStatutoryRemittance"
                            class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                        >
                            📑 Export Statutory Remittance
                        </button>
                    </div>

                    <!-- Distribute Payslips -->
                    <button
                        v-if="canFinalizePayroll || canManagePayroll"
                        type="button"
                        @click="openDistributeModal"
                        :disabled="payrollStore.saving"
                        class="px-3.5 py-2 bg-purple-600 hover:bg-purple-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-purple-500"
                    >
                        ✉ Distribute Payslips
                    </button>
                </div>
            </div>

            <!-- Live Compute / Finalize Progress Bar -->
            <div v-if="['CALCULATING', 'FINALIZING'].includes(payrollStore.activeRun.status)" class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 border border-indigo-200 dark:border-indigo-500/30 space-y-2">
                <div class="flex items-center justify-between text-xs text-indigo-700 dark:text-indigo-300 font-semibold">
                    <span>{{ payrollStore.activeRun.status === 'FINALIZING' ? 'Finalizing payroll run & issuing payslips...' : 'Computing payroll items...' }}</span>
                    <span>{{ computePercentage }}%</span>
                </div>
                <div
                    role="progressbar"
                    aria-label="Payroll run computation progress"
                    :aria-valuenow="computePercentage"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    class="w-full h-2 rounded-full bg-indigo-100 dark:bg-slate-800 overflow-hidden"
                >
                    <div
                        class="h-full bg-indigo-600 dark:bg-indigo-400 transition-all animate-pulse motion-reduce:animate-none"
                        :style="{ width: `${payrollStore.runProgress?.percentage ?? 25}%` }"
                    ></div>
                </div>
            </div>

            <!-- Blocking Anomalies Alert -->
            <div
                v-if="payrollStore.activeRun.blocking_anomalies_count > 0"
                role="alert"
                class="p-3 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-xs text-rose-700 dark:text-rose-300"
            >
                <strong>{{ payrollStore.activeRun.blocking_anomalies_count }} blocking attendance anomaly(ies)</strong> detected (missing IN/OUT punches). Resolve via Attendance Override or Regularization and recompute before finalizing.
            </div>

            <!-- Run Items Table (with Skeleton Rows matching 10-column geometry) -->
            <div v-if="payrollStore.loadingRunItems" class="overflow-x-auto" aria-hidden="true">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Employee</th>
                            <th scope="col" class="px-3 py-3 text-right">Basic</th>
                            <th scope="col" class="px-3 py-3 text-right">OT + Hol + ND</th>
                            <th scope="col" class="px-3 py-3 text-right">Allowances</th>
                            <th scope="col" class="px-3 py-3 text-right">Gross</th>
                            <th scope="col" class="px-3 py-3 text-right">Time Ded.</th>
                            <th scope="col" class="px-3 py-3 text-right">Statutory</th>
                            <th scope="col" class="px-3 py-3 text-right">Tax</th>
                            <th scope="col" class="px-3 py-3 text-right">Other</th>
                            <th scope="col" class="px-4 py-3 text-right">Net Pay</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="i in 5" :key="`item-skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                            <td class="px-4 py-3 space-y-1.5">
                                <div class="h-3.5 w-32 rounded bg-slate-200 dark:bg-slate-700"></div>
                                <div class="h-2.5 w-24 rounded bg-slate-100 dark:bg-slate-800"></div>
                            </td>
                            <td v-for="c in 9" :key="`item-skel-c-${c}`" class="px-3 py-3">
                                <div class="h-3.5 w-14 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else-if="payrollStore.runItemsError" role="alert" class="p-8 text-center">
                <div class="inline-flex flex-col items-center gap-3 max-w-md mx-auto p-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div class="space-y-1">
                        <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Ledger Items</h4>
                        <p class="text-xs text-slate-600 dark:text-slate-300">{{ payrollStore.runItemsError }}</p>
                    </div>
                    <button
                        type="button"
                        @click="payrollStore.fetchRunItems(payrollStore.activeRun.id)"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    >
                        <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>Retry</span>
                    </button>
                </div>
            </div>
            <div v-else-if="payrollStore.runItems.length === 0" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                No computed items yet. Click <strong>Compute Payroll</strong> to calculate employee earnings, deductions, and net pay.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left">Employee</th>
                            <th scope="col" class="px-3 py-3 text-right">Basic</th>
                            <th scope="col" class="px-3 py-3 text-right">OT + Hol + ND</th>
                            <th scope="col" class="px-3 py-3 text-right">Allowances</th>
                            <th scope="col" class="px-3 py-3 text-right">Gross</th>
                            <th scope="col" class="px-3 py-3 text-right">Time Ded.</th>
                            <th scope="col" class="px-3 py-3 text-right">Statutory</th>
                            <th scope="col" class="px-3 py-3 text-right">Tax</th>
                            <th scope="col" class="px-3 py-3 text-right">Other</th>
                            <th scope="col" class="px-4 py-3 text-right">Net Pay</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                        <tr v-for="item in payrollStore.runItems" :key="item.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-slate-100">{{ item.employee?.first_name }} {{ item.employee?.last_name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">
                                    {{ item.employee?.employee_code }} &bull; {{ item.pay_basis }} &bull; {{ item.payable_days }}d
                                </div>
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(item.basic_pay) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-indigo-600 dark:text-indigo-400">
                                {{ formatMoney(Number(item.overtime_pay) + Number(item.holiday_rest_pay) + Number(item.night_diff_pay)) }}
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(item.allowances_total) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-semibold text-slate-900 dark:text-slate-100">{{ formatMoney(item.gross_pay) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-rose-600 dark:text-rose-400">
                                {{ formatMoney(Number(item.late_deduction) + Number(item.undertime_deduction) + Number(item.absence_deduction)) }}
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(item.statutory_deductions) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(item.tax_deduction) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(item.other_deductions) }}</td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ formatMoney(item.net_pay) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Create Run Modal -->
        <div
            v-if="createModalOpen"
            ref="newRunModalRef"
            role="dialog"
            aria-modal="true"
            aria-labelledby="new-run-title"
            tabindex="-1"
            @keydown.escape="closeNewRunModal"
            @click.self="closeNewRunModal"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="new-run-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Create Payroll Run</h3>
                    <button type="button" @click="closeNewRunModal" aria-label="Close create payroll run dialog" class="text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
                </div>
                <form @submit.prevent="submitNewRun" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="new_run_year" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Year</label>
                            <select id="new_run_year" v-model.number="newRunForm.period_year" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="new_run_month" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Month</label>
                            <select id="new_run_month" v-model.number="newRunForm.period_month" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option v-for="m in 12" :key="m" :value="m">{{ new Date(2026, m - 1).toLocaleString('en-US', { month: 'long' }) }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="new_run_cycle" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Cycle Type</label>
                            <select id="new_run_cycle" v-model="newRunForm.cycle_type" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option value="bi-monthly">Bi-Monthly</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </div>
                        <div v-if="newRunForm.cycle_type === 'bi-monthly'">
                            <label for="new_run_seq" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Cut-Off</label>
                            <select id="new_run_seq" v-model.number="newRunForm.cutoff_sequence" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option :value="1">1st Cut-Off</option>
                                <option :value="2">2nd Cut-Off</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="closeNewRunModal" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Cancel</button>
                        <button type="submit" :disabled="payrollStore.saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold cursor-pointer">Create Draft Run</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Void Run Modal -->
        <div
            v-if="showVoidModal"
            ref="voidModalRef"
            role="dialog"
            aria-modal="true"
            aria-labelledby="void-run-title"
            tabindex="-1"
            @keydown.escape="closeVoidModal"
            @click.self="closeVoidModal"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="void-run-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Void Payroll Run</h3>
                    <button type="button" @click="closeVoidModal" aria-label="Close void payroll run dialog" class="text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">Provide an audit reason (minimum 10 characters). Finalized runs will unlock attendance records and restore loan balances.</p>
                <div>
                    <label for="void-run-reason" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Void Audit Reason *</label>
                    <textarea
                        id="void-run-reason"
                        ref="voidReasonRef"
                        v-model="voidReason"
                        rows="3"
                        required
                        aria-required="true"
                        placeholder="Enter reason for voiding this payroll run..."
                        class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-2.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="closeVoidModal" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Cancel</button>
                    <button type="button" @click="confirmVoidRun" :disabled="voidReason.trim().length < 10 || payrollStore.saving" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold cursor-pointer">Confirm Void</button>
                </div>
            </div>
        </div>
        <!-- Distribute Payslips Modal -->
        <div
            v-if="showDistributeModal"
            ref="distributeModalRef"
            role="dialog"
            aria-modal="true"
            aria-labelledby="distribute-payslips-title"
            tabindex="-1"
            @keydown.escape="closeDistributeModal"
            @click.self="closeDistributeModal"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="distribute-payslips-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Distribute Payslips</h3>
                    <button type="button" @click="closeDistributeModal" aria-label="Close distribute payslips dialog" class="text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Queue batch payslip delivery for <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">{{ payrollStore.activeRun?.run_code }}</span>.
                </p>
                <fieldset class="space-y-2">
                    <legend class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Delivery Channels</legend>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" value="email" v-model="distributeForm.channels" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500" />
                        <span>Email (with PDF attachment)</span>
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" value="telegram" v-model="distributeForm.channels" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500" />
                        <span>Telegram Bot (linked accounts)</span>
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" value="viber" v-model="distributeForm.channels" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500" />
                        <span>Viber Bot (linked accounts)</span>
                    </label>
                </fieldset>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800">
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" v-model="distributeForm.password_protect" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500" />
                        <span>Password-protect PDF attachments (uses Employee Code)</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="closeDistributeModal" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Cancel</button>
                    <button type="button" @click="confirmDistributePayslips" :disabled="distributeForm.channels.length === 0 || payrollStore.saving" class="px-4 py-2 bg-purple-600 hover:bg-purple-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold cursor-pointer">Queue Distribution</button>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { ref, reactive, computed, nextTick, watch, onMounted } from 'vue';
import { AlertTriangle, RefreshCw } from 'lucide-vue-next';
import { usePayrollStore } from '../../stores/payrollStore';
import { useAuthStore } from '../../stores/authStore';
import notify from '../../utils/notify';

const props = defineProps({
    createModalOpen: {
        type: Boolean,
        default: false,
    },
    yearOptions: {
        type: Array,
        required: true,
    },
});

const emit = defineEmits(['update:createModalOpen']);

const payrollStore = usePayrollStore();
const authStore = useAuthStore();

const showVoidModal = ref(false);
const voidReason = ref('');
const newRunModalRef = ref(null);
const voidModalRef = ref(null);
const voidReasonRef = ref(null);
const showDistributeModal = ref(false);
const distributeModalRef = ref(null);
const bankDisbursementFormat = ref('generic');
const bankDisbursementFileFormat = ref('csv');
const statutoryAgency = ref('all');
const distributeForm = reactive({
    channels: ['email'],
    password_protect: false,
});
let newRunTriggerEl = null;
let voidTriggerEl = null;
let distributeTriggerEl = null;

const canManagePayroll = computed(() => authStore.hasPermission('payroll.manage'));
const canApprovePayroll = computed(() => authStore.hasPermission('payroll.approve'));
const canFinalizePayroll = computed(() => authStore.hasPermission('payroll.finalize'));

const computePercentage = computed(() => {
    const raw = Number(payrollStore.runProgress?.percentage ?? 0);
    return Math.min(100, Math.max(0, Number.isFinite(raw) ? raw : 0));
});

const newRunForm = reactive({
    period_year: new Date().getFullYear(),
    period_month: new Date().getMonth() + 1,
    cycle_type: 'bi-monthly',
    cutoff_sequence: 1,
});

const formatMoney = (val) => Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const runStatusBadge = (status) => {
    switch (status) {
        case 'FINALIZED':
        case 'PAID':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30';
        case 'APPROVED':
            return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30';
        case 'REVIEWED':
        case 'COMPUTED':
            return 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30';
        case 'CALCULATING':
        case 'FINALIZING':
            return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30';
        case 'VOIDED':
        case 'FAILED':
            return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
    }
};

const selectRun = async (run) => {
    payrollStore.activeRun = run;
    await payrollStore.fetchRunItems(run.id);
};

watch(
    () => props.createModalOpen,
    (open) => {
        if (open) {
            if (typeof document !== 'undefined') {
                newRunTriggerEl = document.activeElement;
            }
            newRunForm.cycle_type = payrollStore.defaultPolicy?.cycle_type || 'bi-monthly';
            nextTick(() => {
                newRunModalRef.value?.focus();
            });
        } else if (newRunTriggerEl && typeof newRunTriggerEl.focus === 'function') {
            const el = newRunTriggerEl;
            newRunTriggerEl = null;
            nextTick(() => el.focus());
        }
    }
);

const closeNewRunModal = () => {
    emit('update:createModalOpen', false);
};

const submitNewRun = async () => {
    const payload = {
        period_year: newRunForm.period_year,
        period_month: newRunForm.period_month,
        cycle_type: newRunForm.cycle_type,
        cutoff_sequence: newRunForm.cycle_type === 'monthly' ? 0 : newRunForm.cutoff_sequence,
    };
    await payrollStore.createRun(payload);
    closeNewRunModal();
};

const handleComputeRun = async () => {
    if (!payrollStore.activeRun) return;
    await payrollStore.computeRun(payrollStore.activeRun.id);
};

const handleTransition = async (action, title, text) => {
    if (!payrollStore.activeRun) return;
    const confirmed = await notify.confirm(title, text, 'Confirm', 'Cancel', false);
    if (!confirmed) return;
    await payrollStore.transitionRun(payrollStore.activeRun.id, action);
};

const openVoidModal = () => {
    if (typeof document !== 'undefined') {
        voidTriggerEl = document.activeElement;
    }
    voidReason.value = '';
    showVoidModal.value = true;
    nextTick(() => {
        if (voidReasonRef.value) {
            voidReasonRef.value.focus();
        } else {
            voidModalRef.value?.focus();
        }
    });
};

const closeVoidModal = () => {
    showVoidModal.value = false;
    if (voidTriggerEl && typeof voidTriggerEl.focus === 'function') {
        const el = voidTriggerEl;
        voidTriggerEl = null;
        nextTick(() => el.focus());
    }
};

const confirmVoidRun = async () => {
    if (!payrollStore.activeRun || voidReason.value.trim().length < 10) return;
    await payrollStore.transitionRun(payrollStore.activeRun.id, 'void', { void_reason: voidReason.value.trim() });
    closeVoidModal();
};

const openDistributeModal = () => {
    if (typeof document !== 'undefined') {
        distributeTriggerEl = document.activeElement;
    }
    distributeForm.channels = ['email'];
    distributeForm.password_protect = false;
    showDistributeModal.value = true;
    nextTick(() => {
        distributeModalRef.value?.focus();
    });
};

const closeDistributeModal = () => {
    showDistributeModal.value = false;
    if (distributeTriggerEl && typeof distributeTriggerEl.focus === 'function') {
        const el = distributeTriggerEl;
        distributeTriggerEl = null;
        nextTick(() => el.focus());
    }
};

const confirmDistributePayslips = async () => {
    if (!payrollStore.activeRun || distributeForm.channels.length === 0) return;
    await payrollStore.distributePayslips(payrollStore.activeRun.id, {
        channels: [...distributeForm.channels],
        password_protect: distributeForm.password_protect,
    });
    closeDistributeModal();
};

const handleExportBankDisbursement = async () => {
    if (!payrollStore.activeRun) return;
    await payrollStore.exportBankDisbursement(
        payrollStore.activeRun.id,
        payrollStore.activeRun.run_code,
        bankDisbursementFormat.value,
        bankDisbursementFileFormat.value
    );
};

const handleExportStatutoryRemittance = async () => {
    if (!payrollStore.activeRun) return;
    await payrollStore.exportStatutoryRemittance({
        year: payrollStore.activeRun.period_year,
        month: payrollStore.activeRun.period_month,
        agency: statutoryAgency.value,
        format: 'xlsx',
    });
};

onMounted(async () => {
    await payrollStore.fetchRuns();
    if (payrollStore.activeRun) {
        await payrollStore.fetchRunItems(payrollStore.activeRun.id);
    }
});
</script>
