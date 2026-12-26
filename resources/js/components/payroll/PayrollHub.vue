<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                    <span aria-hidden="true">💰</span> Payroll &amp; Attendance Hub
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
                    :disabled="exporting || loading"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer transition-colors"
                >
                    <span aria-hidden="true">📥</span> Export CSV
                </button>
                <button
                    v-if="activeTab === 'summary'"
                    type="button"
                    @click="handleDirectExport('json')"
                    :disabled="exporting || loading"
                    class="px-4 py-2 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer transition-colors"
                >
                    <span aria-hidden="true">🧾</span> Export JSON
                </button>
                <button
                    v-if="activeTab === 'runs' && canManagePayroll"
                    type="button"
                    @click="openNewRunModal"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer transition-colors"
                >
                    <span aria-hidden="true">➕</span> Create Payroll Run
                </button>
            </div>
        </div>

        <!-- Tabs Navigation (WAI-ARIA 5 Tabs) -->
        <div
            role="tablist"
            aria-label="Payroll Hub sections"
            class="flex flex-wrap items-center gap-1 p-1 bg-slate-100 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-xl w-fit max-w-full"
        >
            <button
                v-for="tab in tabs"
                :key="tab.id"
                :id="`payroll-tab-${tab.id}`"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.id ? 'true' : 'false'"
                :aria-controls="`payroll-panel-${tab.id}`"
                @click="selectTab(tab.id)"
                class="px-3.5 py-2 rounded-lg text-xs font-semibold transition-all cursor-pointer focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-500"
                :class="activeTab === tab.id
                    ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 shadow-xs'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200'"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- TAB 1: Payroll Runs & Ledger -->
        <section
            v-show="activeTab === 'runs'"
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

                <div v-if="payrollStore.loadingRuns" class="p-6 space-y-2" aria-hidden="true">
                    <div v-for="i in 3" :key="`run-skel-${i}`" class="h-10 rounded-lg bg-slate-200 dark:bg-slate-800 animate-pulse motion-reduce:animate-none"></div>
                </div>
                <div v-else-if="payrollStore.runs.length === 0" class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">
                    No payroll runs created yet. Click <strong>Create Payroll Run</strong> to start a new pay period.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Run Code</th>
                                <th class="px-4 py-3 text-left">Period</th>
                                <th class="px-3 py-3 text-left">Cycle / Group</th>
                                <th class="px-3 py-3 text-left">Status</th>
                                <th class="px-3 py-3 text-right">Employees</th>
                                <th class="px-3 py-3 text-right">Gross Pay</th>
                                <th class="px-3 py-3 text-right">Net Pay</th>
                                <th class="px-4 py-3 text-right">Anomalies</th>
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
                                <td class="px-4 py-3 font-mono font-bold text-slate-900 dark:text-slate-100">{{ run.run_code }}</td>
                                <td class="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">{{ run.period_start }} → {{ run.period_end }}</td>
                                <td class="px-3 py-3 text-slate-600 dark:text-slate-300">
                                    {{ run.cycle_type }} <span v-if="run.group" class="text-[11px] text-slate-400">({{ run.group.name }})</span>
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
                                    <span v-else class="text-slate-400 dark:text-slate-500">0</span>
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

                <!-- Live Compute Progress Bar -->
                <div v-if="payrollStore.activeRun.status === 'CALCULATING'" class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 border border-indigo-200 dark:border-indigo-500/30 space-y-2">
                    <div class="flex items-center justify-between text-xs text-indigo-700 dark:text-indigo-300 font-semibold">
                        <span>Computing payroll items...</span>
                        <span>{{ payrollStore.runProgress?.percentage ?? 0 }}%</span>
                    </div>
                    <div class="w-full h-2 rounded-full bg-indigo-100 dark:bg-slate-800 overflow-hidden">
                        <div
                            class="h-full bg-indigo-600 dark:bg-indigo-400 transition-all animate-pulse motion-reduce:animate-none"
                            :style="{ width: `${payrollStore.runProgress?.percentage ?? 25}%` }"
                        ></div>
                    </div>
                </div>

                <!-- Blocking Anomalies Alert -->
                <div v-if="payrollStore.activeRun.blocking_anomalies_count > 0" class="p-3 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-xs text-rose-700 dark:text-rose-300">
                    <strong>{{ payrollStore.activeRun.blocking_anomalies_count }} blocking attendance anomaly(ies)</strong> detected (missing IN/OUT punches). Resolve via Attendance Override or Regularization and recompute before finalizing.
                </div>

                <!-- Run Items Table -->
                <div v-if="payrollStore.loadingRunItems" class="p-6 text-center text-xs text-slate-500 dark:text-slate-400">
                    Loading computed payroll ledger...
                </div>
                <div v-else-if="payrollStore.runItems.length === 0" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                    No computed items yet. Click <strong>Compute Payroll</strong> to calculate employee earnings, deductions, and net pay.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Employee</th>
                                <th class="px-3 py-3 text-right">Basic</th>
                                <th class="px-3 py-3 text-right">OT + Hol + ND</th>
                                <th class="px-3 py-3 text-right">Allowances</th>
                                <th class="px-3 py-3 text-right">Gross</th>
                                <th class="px-3 py-3 text-right">Time Ded.</th>
                                <th class="px-3 py-3 text-right">Statutory</th>
                                <th class="px-3 py-3 text-right">Tax</th>
                                <th class="px-3 py-3 text-right">Other</th>
                                <th class="px-4 py-3 text-right">Net Pay</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="item in payrollStore.runItems" :key="item.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-slate-100">{{ item.employee?.first_name }} {{ item.employee?.last_name }}</div>
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono">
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
        </section>

        <!-- TAB 2: Attendance Summary by Cut-Off -->
        <section
            v-show="activeTab === 'summary'"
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
                        v-model="filterCycleType"
                        @change="loadPayroll"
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
                        v-model="month"
                        @change="loadPayroll"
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
                        v-model="year"
                        @change="loadPayroll"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
                    >
                        <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                    </select>
                </div>

                <div v-if="filterCycleType === 'bi-monthly'">
                    <label for="payroll_filter_cutoff" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">Cut-Off Period</label>
                    <select
                        id="payroll_filter_cutoff"
                        v-model="cutoffSequence"
                        @change="loadPayroll"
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
                    @click="loadPayroll"
                    :disabled="loading"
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
                    <div class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">{{ periodLabel }}</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                    <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Payable Days</div>
                    <div class="mt-1.5 text-2xl font-bold text-emerald-600 dark:text-emerald-400 font-mono">{{ summary.payableDays.toFixed(1) }}</div>
                    <div class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">Present + 0.5×Half + Leave + Hol</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                    <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Work Hours</div>
                    <div class="mt-1.5 text-2xl font-bold text-indigo-600 dark:text-indigo-400 font-mono">{{ summary.workHours.toFixed(1) }}h</div>
                    <div class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">Logged biometric hours</div>
                </div>
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                    <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Overtime</div>
                    <div class="mt-1.5 text-2xl font-bold text-amber-600 dark:text-amber-400 font-mono">{{ summary.overtimeHours.toFixed(1) }}h</div>
                    <div class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">Approved &amp; tracked OT</div>
                </div>
            </div>

            <!-- Payroll Breakdown Table -->
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">
                        {{ filterCycleType === 'bi-monthly' ? 'Bi-Monthly Cut-Off Attendance Sheet' : 'Monthly Payroll Attendance Sheet' }}
                    </h2>
                    <span class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ periodLabel }}</span>
                </div>

                <div v-if="loading" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                    Loading payroll attendance records...
                </div>
                <div v-else-if="filteredRows.length === 0" class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">
                    No payroll records found for the selected period.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Employee</th>
                                <th class="px-4 py-3 text-left">Department</th>
                                <th class="px-3 py-3 text-right">Present</th>
                                <th class="px-3 py-3 text-right">Half Day</th>
                                <th class="px-3 py-3 text-right">Leave</th>
                                <th class="px-3 py-3 text-right">Absent</th>
                                <th class="px-3 py-3 text-right">Late (m)</th>
                                <th class="px-3 py-3 text-right">UT (m)</th>
                                <th class="px-3 py-3 text-right">Payable Days</th>
                                <th class="px-3 py-3 text-right">Work Hours</th>
                                <th class="px-3 py-3 text-right">OT</th>
                                <th class="px-4 py-3 text-right">ND</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="row in filteredRows" :key="row.employee_id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-slate-100">{{ row.employee_name }}</div>
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono">{{ row.employee_code }} &bull; {{ row.designation }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ row.department }}</td>
                                <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ row.present_days }}</td>
                                <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ row.half_days }}</td>
                                <td class="px-3 py-3 text-right font-mono text-indigo-600 dark:text-indigo-400">{{ row.leave_days }}</td>
                                <td class="px-3 py-3 text-right font-mono" :class="row.absent_days > 0 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-400 dark:text-slate-500'">
                                    {{ row.absent_days }}
                                </td>
                                <td class="px-3 py-3 text-right font-mono" :class="Number(row.late_minutes || 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500'">
                                    {{ row.late_minutes || 0 }}
                                </td>
                                <td class="px-3 py-3 text-right font-mono text-slate-600 dark:text-slate-400">{{ row.undertime_minutes || 0 }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-emerald-700 dark:text-emerald-400">{{ row.payable_days }}</td>
                                <td class="px-3 py-3 text-right font-mono text-slate-800 dark:text-slate-200">{{ Number(row.total_work_hours || 0).toFixed(2) }}h</td>
                                <td class="px-3 py-3 text-right font-mono" :class="Number(row.overtime_hours) > 0 ? 'text-amber-700 dark:text-amber-400 font-semibold' : 'text-slate-400 dark:text-slate-500'">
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

        <!-- TAB 3: Cut-Off & Policy Configuration + Payroll Groups -->
        <section
            v-show="activeTab === 'policy'"
            id="payroll-panel-policy"
            role="tabpanel"
            aria-labelledby="payroll-tab-policy"
            tabindex="0"
            class="space-y-6 focus:outline-hidden"
        >
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left: Configuration Form -->
                <div class="lg:col-span-5 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-6 shadow-xs space-y-5">
                    <div class="border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Payroll Cycle &amp; Policy Settings</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Configure cycle type, cut-off anchors, rate divisor, night differential, and computation rules.
                        </p>
                    </div>

                    <!-- Cycle Type Selection -->
                    <fieldset class="space-y-2 border-0 p-0 m-0">
                        <legend class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Payroll Cycle Type</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label
                                class="flex items-start gap-2.5 p-3.5 rounded-xl border cursor-pointer transition-colors"
                                :class="policyForm.cycle_type === 'monthly'
                                    ? 'bg-indigo-50/50 dark:bg-indigo-500/15 border-indigo-500 dark:border-indigo-400 ring-2 ring-indigo-500/20'
                                    : 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700 hover:bg-slate-100/70 dark:hover:bg-slate-800'"
                            >
                                <input type="radio" v-model="policyForm.cycle_type" value="monthly" @change="refreshPreview" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                                <div>
                                    <div class="text-xs font-bold text-slate-900 dark:text-slate-100">Monthly</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Fixed calendar month (1st to 28/29/30/31)</div>
                                </div>
                            </label>

                            <label
                                class="flex items-start gap-2.5 p-3.5 rounded-xl border cursor-pointer transition-colors"
                                :class="policyForm.cycle_type === 'bi-monthly'
                                    ? 'bg-indigo-50/50 dark:bg-indigo-500/15 border-indigo-500 dark:border-indigo-400 ring-2 ring-indigo-500/20'
                                    : 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700 hover:bg-slate-100/70 dark:hover:bg-slate-800'"
                            >
                                <input type="radio" v-model="policyForm.cycle_type" value="bi-monthly" @change="refreshPreview" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                                <div>
                                    <div class="text-xs font-bold text-slate-900 dark:text-slate-100">Bi-Monthly</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Two configurable cut-offs per month</div>
                                </div>
                            </label>
                        </div>
                    </fieldset>

                    <!-- Bi-Monthly Cut-Off Selectors -->
                    <div class="space-y-4">
                        <div v-if="policyForm.cycle_type === 'bi-monthly'" class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mr-1">Presets:</span>
                            <button type="button" @click="applyPreset(15, 31)" class="px-2.5 py-1 rounded-lg text-[11px] font-medium border bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-700 cursor-pointer">1st–15th &amp; 16th–EOM</button>
                            <button type="button" @click="applyPreset(10, 25)" class="px-2.5 py-1 rounded-lg text-[11px] font-medium border bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-700 cursor-pointer">26th–10th &amp; 11th–25th</button>
                            <button type="button" @click="applyPreset(15, 30)" class="px-2.5 py-1 rounded-lg text-[11px] font-medium border bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-700 cursor-pointer">15th &amp; 30th</button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="cutoff_1_end_day" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Cut-Off 1 End Day</label>
                                <select id="cutoff_1_end_day" v-model.number="policyForm.cutoff_1_end_day" :disabled="policyForm.cycle_type === 'monthly'" @change="onCutoff1Changed" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer">
                                    <option v-for="d in 27" :key="d" :value="d">Day {{ d }}</option>
                                </select>
                                <p v-if="formErrors.cutoff_1_end_day" class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ formErrors.cutoff_1_end_day[0] }}</p>
                            </div>

                            <div>
                                <label for="cutoff_2_end_day" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Cut-Off 2 End Day</label>
                                <select id="cutoff_2_end_day" v-model.number="policyForm.cutoff_2_end_day" :disabled="policyForm.cycle_type === 'monthly'" @change="refreshPreview" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer">
                                    <option v-for="d in cutoff2Options" :key="d" :value="d">{{ d === 31 ? '31 — End of Month (auto-clamps to 28/29/30/31)' : `Day ${d}` }}</option>
                                </select>
                                <p v-if="formErrors.cutoff_2_end_day" class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ formErrors.cutoff_2_end_day[0] }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- R2 Computation Policy Fields -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div>
                            <label for="incomplete_punch_policy" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Missing Punch Handling</label>
                            <select id="incomplete_punch_policy" v-model="policyForm.incomplete_punch_policy" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                                <option value="block_run">Block Run Until Resolved</option>
                                <option value="treat_as_absent">Treat as Absent</option>
                                <option value="treat_as_half_day">Treat as Half Day</option>
                            </select>
                        </div>
                        <div>
                            <label for="overtime_approval_mode" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Overtime Approval</label>
                            <select id="overtime_approval_mode" v-model="policyForm.overtime_approval_mode" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                                <option value="pre_approved_only">Pre-Approved Only</option>
                                <option value="auto">Automatic from Biometrics</option>
                            </select>
                        </div>
                        <div>
                            <label for="working_days_per_year" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Working Days / Year</label>
                            <input id="working_days_per_year" v-model.number="policyForm.working_days_per_year" type="number" min="1" max="366" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="rate_divisor_mode" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Rate Divisor Mode</label>
                            <select id="rate_divisor_mode" v-model="policyForm.rate_divisor_mode" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                                <option value="working_days_per_year">Working Days / Year</option>
                                <option value="actual_period_days">Actual Period Days</option>
                            </select>
                        </div>
                        <div>
                            <label for="standard_hours_per_day" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Std Hours / Day</label>
                            <input id="standard_hours_per_day" v-model.number="policyForm.standard_hours_per_day" type="number" step="0.5" min="1" max="24" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="min_net_pay_floor" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Min Net Pay Floor</label>
                            <input id="min_net_pay_floor" v-model.number="policyForm.min_net_pay_floor" type="number" step="0.01" min="0" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="night_diff_start" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Night Diff Start</label>
                            <input id="night_diff_start" v-model="policyForm.night_diff_start" type="time" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="night_diff_end" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Night Diff End</label>
                            <input id="night_diff_end" v-model="policyForm.night_diff_end" type="time" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 text-xs text-slate-700 dark:text-slate-300">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" v-model="policyForm.rest_day_is_paid_if_unworked" class="rounded text-indigo-600 focus:ring-indigo-500" />
                            <span>Rest Day Paid Unworked (313/365d)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" v-model="policyForm.special_non_working_paid_unworked" class="rounded text-indigo-600 focus:ring-indigo-500" />
                            <span>Special Non-Working Paid Unworked</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="resetPolicyForm" :disabled="payrollStore.savingPolicy" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer">Reset</button>
                        <button type="button" @click="savePolicy" :disabled="payrollStore.savingPolicy || !payrollStore.defaultPolicy" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer">
                            <svg v-if="payrollStore.savingPolicy" class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>{{ payrollStore.savingPolicy ? 'Saving...' : 'Save Payroll Policy' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Right: Live 12-Month Cut-Off Schedule Preview -->
                <div class="lg:col-span-7 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden flex flex-col">
                    <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Live 12-Month Cut-Off Preview</h2>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Verify exact start/end boundaries and February clamping before saving.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="preview_year" class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Preview Year</label>
                            <select id="preview_year" v-model.number="previewYear" @change="refreshPreview" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer">
                                <option :value="2024">2024 (Leap)</option>
                                <option :value="2025">2025</option>
                                <option :value="2026">2026</option>
                                <option :value="2027">2027</option>
                                <option :value="2028">2028 (Leap)</option>
                            </select>
                        </div>
                    </div>

                    <div v-if="payrollStore.previewError" class="p-6 text-xs text-rose-600 dark:text-rose-400">{{ payrollStore.previewError }}</div>
                    <div v-else-if="payrollStore.loadingPreview" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">Calculating 12-month cut-off schedule...</div>
                    <div v-else class="overflow-x-auto max-h-[520px] overflow-y-auto scrollbar-thin">
                        <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                            <thead class="bg-slate-50/90 dark:bg-slate-800/90 sticky top-0 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                                <tr>
                                    <th class="px-4 py-2.5 text-left">Period</th>
                                    <th class="px-3 py-2.5 text-left">Start Date</th>
                                    <th class="px-3 py-2.5 text-left">End Date</th>
                                    <th class="px-3 py-2.5 text-right">Days</th>
                                    <th class="px-4 py-2.5 text-left">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                                <tr v-for="p in payrollStore.previewPeriods" :key="`${p.year}-${p.month}-${p.cutoff_sequence}`" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors" :class="p.clamped ? 'bg-amber-50/40 dark:bg-amber-500/5' : ''">
                                    <td class="px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100">{{ p.label }}</td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 dark:text-slate-300">{{ p.period_start }}</td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 dark:text-slate-300">{{ p.period_end }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold text-indigo-600 dark:text-indigo-400">{{ p.total_days }}d</td>
                                    <td class="px-4 py-2.5">
                                        <span v-if="p.clamped" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30">{{ p.clamped_note || 'Clamped to month end' }}</span>
                                        <span v-else-if="p.clamped_note" class="text-[11px] text-slate-500 dark:text-slate-400">{{ p.clamped_note }}</span>
                                        <span v-else class="text-[11px] text-slate-400 dark:text-slate-500">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Payroll Groups CRUD -->
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-6 shadow-xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Payroll Groups</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Segment employee classes (e.g., Salaried Monthly vs Operations Bi-Monthly).</p>
                    </div>
                    <form @submit.prevent="createPayrollGroup" class="flex flex-wrap items-center gap-2">
                        <input v-model="groupForm.code" type="text" required placeholder="Code (e.g. EXEC)" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <input v-model="groupForm.name" type="text" required placeholder="Group Name" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <button type="submit" :disabled="payrollStore.saving" class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">+ Add Group</button>
                    </form>
                </div>

                <div v-if="payrollStore.groups.length === 0" class="text-xs text-slate-500 dark:text-slate-400">No payroll groups configured.</div>
                <div v-else class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div v-for="grp in payrollStore.groups" :key="grp.id" class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ grp.name }} <span class="font-mono text-[11px] text-indigo-600 dark:text-indigo-400">({{ grp.code }})</span></div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">Policy: {{ grp.policy?.name || 'Default' }}</div>
                        </div>
                        <button type="button" @click="deletePayrollGroup(grp)" class="px-2.5 py-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 rounded-lg cursor-pointer">Delete</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 4: Compensation & Components -->
        <section
            v-show="activeTab === 'compensation'"
            id="payroll-panel-compensation"
            role="tabpanel"
            aria-labelledby="payroll-tab-compensation"
            tabindex="0"
            class="space-y-6 focus:outline-hidden"
        >
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left: Add Compensation Profile Form -->
                <div class="lg:col-span-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-2">Assign Compensation Profile</h2>
                    <form @submit.prevent="submitCompensationProfile" class="space-y-3">
                        <div>
                            <label for="comp_emp" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Employee *</label>
                            <select id="comp_emp" v-model="compForm.employee_id" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option value="" disabled>Select employee</option>
                                <option v-for="emp in allEmployees" :key="emp.id" :value="emp.id">{{ emp.employee_code }} - {{ emp.first_name }} {{ emp.last_name }}</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="comp_basis" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Pay Basis *</label>
                                <select id="comp_basis" v-model="compForm.pay_basis" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                    <option value="monthly">Monthly</option>
                                    <option value="daily">Daily</option>
                                    <option value="hourly">Hourly</option>
                                </select>
                            </div>
                            <div>
                                <label for="comp_rate" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Base Rate *</label>
                                <input id="comp_rate" v-model.number="compForm.base_rate" type="number" step="0.01" min="0" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="comp_tax" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Tax Status</label>
                                <select id="comp_tax" v-model="compForm.tax_status" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                    <option value="standard">Standard (TRAIN)</option>
                                    <option value="exempt">Tax Exempt</option>
                                    <option value="fixed_rate">Fixed Rate</option>
                                </select>
                            </div>
                            <div>
                                <label for="comp_eff" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Effective From *</label>
                                <input id="comp_eff" v-model="compForm.effective_from" type="date" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                            </div>
                        </div>
                        <button type="submit" :disabled="payrollStore.saving" class="w-full px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold cursor-pointer">Save Compensation Profile</button>
                    </form>
                </div>

                <!-- Right: Profiles List -->
                <div class="lg:col-span-8 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Employee Compensation Profiles</h2>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ payrollStore.compensationProfiles.length }} profile(s)</span>
                    </div>
                    <div v-if="payrollStore.compensationProfiles.length === 0" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">No compensation profiles configured yet.</div>
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                            <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                                <tr>
                                    <th class="px-4 py-2.5 text-left">Employee</th>
                                    <th class="px-3 py-2.5 text-left">Basis</th>
                                    <th class="px-3 py-2.5 text-right">Base Rate</th>
                                    <th class="px-3 py-2.5 text-left">Tax</th>
                                    <th class="px-4 py-2.5 text-left">Effective</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-for="cp in payrollStore.compensationProfiles" :key="cp.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80">
                                    <td class="px-4 py-2.5 font-semibold text-slate-900 dark:text-slate-100">{{ cp.employee?.first_name }} {{ cp.employee?.last_name }} <span class="text-slate-400 font-mono">({{ cp.employee?.employee_code }})</span></td>
                                    <td class="px-3 py-2.5 uppercase text-slate-600 dark:text-slate-300">{{ cp.pay_basis }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold text-emerald-600 dark:text-emerald-400">{{ cp.currency }} {{ formatMoney(cp.base_rate) }}</td>
                                    <td class="px-3 py-2.5 text-slate-600 dark:text-slate-300">{{ cp.tax_status }}</td>
                                    <td class="px-4 py-2.5 font-mono text-slate-500 dark:text-slate-400">{{ cp.effective_from }} → {{ cp.effective_to || 'Open' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Pay Components Catalog & Assignments -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-2">Pay Components Catalog</h3>
                    <form @submit.prevent="submitPayComponent" class="grid grid-cols-2 gap-2">
                        <input v-model="componentForm.code" type="text" required placeholder="Code (e.g. RICE)" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <input v-model="componentForm.name" type="text" required placeholder="Component Name" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <select v-model="componentForm.category" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                            <option value="earning_allowance">Earning: Allowance</option>
                            <option value="earning_bonus">Earning: Bonus</option>
                            <option value="deduction_loan">Deduction: Loan</option>
                            <option value="deduction_other">Deduction: Other</option>
                        </select>
                        <select v-model="componentForm.bimonthly_split_rule" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                            <option value="split_50_50">Split 50/50</option>
                            <option value="cutoff_1_only">Cut-Off 1 Only</option>
                            <option value="cutoff_2_only">Cut-Off 2 Only</option>
                            <option value="full_each_cutoff">Full Each Cut-Off</option>
                        </select>
                        <input v-model.number="componentForm.default_amount" type="number" step="0.01" min="0" placeholder="Default Amount" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <button type="submit" :disabled="payrollStore.saving" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">+ Add Component</button>
                    </form>
                    <div class="space-y-2 max-h-60 overflow-y-auto scrollbar-thin">
                        <div v-for="c in payrollStore.payComponents" :key="c.id" class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs">
                            <div>
                                <span class="font-mono font-bold text-slate-900 dark:text-slate-100">{{ c.code }}</span> — {{ c.name }}
                                <span class="text-[11px] text-slate-500 dark:text-slate-400">({{ c.category }} &bull; {{ c.bimonthly_split_rule }})</span>
                            </div>
                            <button type="button" @click="payrollStore.deletePayComponent(c.id)" class="text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Delete</button>
                        </div>
                    </div>
                </div>

                <!-- Retroactive Adjustments -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-2">Retroactive Payroll Adjustments</h3>
                    <form @submit.prevent="submitAdjustment" class="grid grid-cols-2 gap-2">
                        <select v-model="adjForm.employee_id" required class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                            <option value="" disabled>Employee</option>
                            <option v-for="emp in allEmployees" :key="emp.id" :value="emp.id">{{ emp.employee_code }} - {{ emp.first_name }} {{ emp.last_name }}</option>
                        </select>
                        <select v-model="adjForm.adjustment_type" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                            <option value="earning">Earning (+)</option>
                            <option value="deduction">Deduction (-)</option>
                        </select>
                        <input v-model="adjForm.code" type="text" required placeholder="Code (e.g. RETRO_OT)" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <input v-model.number="adjForm.amount" type="number" step="0.01" min="0.01" required placeholder="Amount" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <input v-model="adjForm.description" type="text" required placeholder="Description" class="col-span-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100" />
                        <button type="submit" :disabled="payrollStore.saving" class="col-span-2 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">+ Queue Adjustment</button>
                    </form>
                    <div class="space-y-2 max-h-60 overflow-y-auto scrollbar-thin">
                        <div v-for="adj in payrollStore.adjustments" :key="adj.id" class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs">
                            <div>
                                <div class="font-semibold text-slate-900 dark:text-slate-100">{{ adj.employee?.first_name }} {{ adj.employee?.last_name }} &bull; {{ adj.code }} ({{ adj.adjustment_type }})</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ adj.description }} &bull; {{ formatMoney(adj.amount) }} &bull; <span class="uppercase">{{ adj.status }}</span></div>
                            </div>
                            <button v-if="adj.status === 'pending'" type="button" @click="payrollStore.voidAdjustment(adj.id)" class="text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Void</button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 5: Payslips -->
        <section
            v-show="activeTab === 'payslips'"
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

                <div v-if="payrollStore.loadingPayslips" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">Loading payslips...</div>
                <div v-else-if="payrollStore.payslips.length === 0" class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">No payslips have been issued yet. Finalize an approved payroll run to generate payslips.</div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th class="px-4 py-3 text-left">Payslip #</th>
                                <th class="px-4 py-3 text-left">Employee</th>
                                <th class="px-3 py-3 text-left">Period</th>
                                <th class="px-3 py-3 text-right">Gross Pay</th>
                                <th class="px-3 py-3 text-right">Net Pay</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="ps in payrollStore.payslips" :key="ps.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3 font-mono font-bold text-indigo-600 dark:text-indigo-400">{{ ps.payslip_number }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900 dark:text-slate-100">{{ ps.employee?.first_name }} {{ ps.employee?.last_name }} <span class="text-slate-400 font-mono">({{ ps.employee?.employee_code }})</span></td>
                                <td class="px-3 py-3 font-mono text-slate-600 dark:text-slate-300">{{ ps.period_start }} → {{ ps.period_end }}</td>
                                <td class="px-3 py-3 text-right font-mono text-slate-700 dark:text-slate-300">{{ formatMoney(ps.snapshot_payload?.totals?.gross_pay) }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ formatMoney(ps.snapshot_payload?.totals?.net_pay) }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" @click="previewPayslip = ps" class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Preview</button>
                                    <button type="button" @click="payrollStore.downloadPayslip(ps)" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">PDF</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- Create Run Modal -->
        <div v-if="showNewRunModal" role="dialog" aria-modal="true" aria-labelledby="new-run-title" class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="new-run-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Create Payroll Run</h3>
                    <button type="button" @click="showNewRunModal = false" aria-label="Close dialog" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer">&times;</button>
                </div>
                <form @submit.prevent="submitNewRun" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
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
                    <div class="grid grid-cols-2 gap-3">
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
                        <button type="button" @click="showNewRunModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-semibold cursor-pointer">Cancel</button>
                        <button type="submit" :disabled="payrollStore.saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">Create Draft Run</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Void Run Modal -->
        <div v-if="showVoidModal" role="dialog" aria-modal="true" aria-labelledby="void-run-title" class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <h3 id="void-run-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Void Payroll Run</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Provide an audit reason (minimum 10 characters). Finalized runs will unlock attendance records and restore loan balances.</p>
                <textarea v-model="voidReason" rows="3" placeholder="Enter reason for voiding this payroll run..." class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-2.5 text-xs text-slate-900 dark:text-slate-100"></textarea>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showVoidModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-semibold cursor-pointer">Cancel</button>
                    <button type="button" @click="confirmVoidRun" :disabled="voidReason.trim().length < 10 || payrollStore.saving" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold cursor-pointer">Confirm Void</button>
                </div>
            </div>
        </div>

        <!-- Printable Payslip Preview Modal -->
        <div v-if="previewPayslip" role="dialog" aria-modal="true" aria-labelledby="payslip-preview-title" class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="payslip-preview-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Payslip {{ previewPayslip.payslip_number }}</h3>
                    <button type="button" @click="previewPayslip = null" aria-label="Close dialog" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer">&times;</button>
                </div>
                <div id="printable-payslip" class="bg-white text-slate-900 border border-slate-200 rounded-xl p-5 space-y-4 text-xs">
                    <div class="flex justify-between border-b border-slate-200 pb-3">
                        <div>
                            <div class="font-bold text-sm">{{ previewPayslip.snapshot_payload?.company?.name }}</div>
                            <div>{{ previewPayslip.snapshot_payload?.employee?.full_name }} ({{ previewPayslip.snapshot_payload?.employee?.employee_code }})</div>
                        </div>
                        <div class="text-right font-mono">
                            <div>{{ previewPayslip.payslip_number }}</div>
                            <div>{{ previewPayslip.period_start }} → {{ previewPayslip.period_end }}</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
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
                    <button type="button" @click="previewPayslip = null" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-semibold cursor-pointer">Close</button>
                    <button type="button" @click="payrollStore.downloadPayslip(previewPayslip)" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">Download PDF</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import apiClient from '../../api/client';
import { useReportStore } from '../../stores/reportStore';
import { usePayrollStore } from '../../stores/payrollStore';
import { useEmployeeStore } from '../../stores/employeeStore';
import { useAuthStore } from '../../stores/authStore';
import notify from '../../utils/notify';

const reportStore = useReportStore();
const payrollStore = usePayrollStore();
const employeeStore = useEmployeeStore();
const authStore = useAuthStore();

const tabs = [
    { id: 'runs', label: '💼 Payroll Runs & Ledger' },
    { id: 'summary', label: '📊 Attendance Summary by Cut-Off' },
    { id: 'policy', label: '⚙️ Cut-Off & Policy Configuration' },
    { id: 'compensation', label: '💳 Compensation & Components' },
    { id: 'payslips', label: '🧾 Payslips' },
];

const activeTab = ref('runs');
const month = ref(new Date().getMonth() + 1);
const year = ref(new Date().getFullYear());
const filterCycleType = ref('bi-monthly');
const cutoffSequence = ref(1);
const searchQuery = ref('');
const loading = ref(false);
const exporting = ref(false);
const previewYear = ref(new Date().getFullYear());
const formErrors = ref({});
const allEmployees = ref([]);

const showNewRunModal = ref(false);
const showVoidModal = ref(false);
const voidReason = ref('');
const previewPayslip = ref(null);

const canManagePayroll = computed(() => authStore.hasPermission('payroll.manage'));
const canApprovePayroll = computed(() => authStore.hasPermission('payroll.approve'));
const canFinalizePayroll = computed(() => authStore.hasPermission('payroll.finalize'));

const yearOptions = computed(() => {
    const curr = new Date().getFullYear();
    return [curr + 1, curr, curr - 1, curr - 2];
});

const policyForm = reactive({
    cycle_type: 'bi-monthly',
    cutoff_1_end_day: 15,
    cutoff_2_end_day: 31,
    incomplete_punch_policy: 'block_run',
    overtime_approval_mode: 'pre_approved_only',
    working_days_per_year: 261,
    rate_divisor_mode: 'working_days_per_year',
    standard_hours_per_day: 8.0,
    night_diff_start: '22:00',
    night_diff_end: '06:00',
    min_net_pay_floor: 0.0,
    rest_day_is_paid_if_unworked: false,
    special_non_working_paid_unworked: false,
});

const groupForm = reactive({ code: '', name: '' });
const newRunForm = reactive({
    period_year: new Date().getFullYear(),
    period_month: new Date().getMonth() + 1,
    cycle_type: 'bi-monthly',
    cutoff_sequence: 1,
});
const compForm = reactive({
    employee_id: '',
    pay_basis: 'monthly',
    base_rate: 25000,
    tax_status: 'standard',
    effective_from: new Date().toISOString().slice(0, 10),
});
const componentForm = reactive({
    code: '',
    name: '',
    category: 'earning_allowance',
    bimonthly_split_rule: 'split_50_50',
    default_amount: 0,
});
const adjForm = reactive({
    employee_id: '',
    adjustment_type: 'earning',
    code: '',
    amount: 0,
    description: '',
});

const policyD1 = computed(() => payrollStore.defaultPolicy?.cutoff_1_end_day ?? policyForm.cutoff_1_end_day ?? 15);
const policyD2 = computed(() => payrollStore.defaultPolicy?.cutoff_2_end_day ?? policyForm.cutoff_2_end_day ?? 31);

const activePolicyBadge = computed(() => {
    const p = payrollStore.defaultPolicy;
    if (!p) return '';
    if (p.cycle_type === 'monthly') return 'Monthly (Calendar Month)';
    const d2Label = p.cutoff_2_end_day === 31 ? 'End of Month' : `Day ${p.cutoff_2_end_day}`;
    return `Bi-Monthly (Day ${p.cutoff_1_end_day} & ${d2Label})`;
});

const cutoff2Options = computed(() => {
    const start = Math.min(31, Number(policyForm.cutoff_1_end_day || 1) + 1);
    const opts = [];
    for (let d = start; d <= 31; d++) opts.push(d);
    return opts;
});

const summaryPayload = computed(() => payrollStore.attendanceSummary || reportStore.payrollData);
const rows = computed(() => summaryPayload.value?.data || []);

const resolvedPeriodRange = computed(() => {
    const p = summaryPayload.value;
    if (p?.period_start && p?.period_end) return `${p.period_start} to ${p.period_end}`;
    return '';
});

const periodLabel = computed(() => {
    if (summaryPayload.value?.period) return summaryPayload.value.period;
    return new Date(year.value, month.value - 1).toLocaleString('en-US', { month: 'long', year: 'numeric' });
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
            return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30';
        case 'VOIDED':
        case 'FAILED':
            return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
    }
};

const fetchAllEmployees = async () => {
    try {
        const res = await apiClient.get('/employees', { params: { all: true, per_page: 1000 } });
        allEmployees.value = res.data?.data || res.data || [];
    } catch {
        allEmployees.value = employeeStore.employees;
    }
};

const selectTab = (tabId) => {
    activeTab.value = tabId;
    if (tabId === 'policy') refreshPreview();
    if (tabId === 'summary') loadPayroll();
    if (tabId === 'compensation') {
        if (authStore.hasPermission('employees.view')) fetchAllEmployees();
        payrollStore.fetchCompensationProfiles();
        payrollStore.fetchPayComponents();
        payrollStore.fetchAdjustments();
    }
    if (tabId === 'payslips') payrollStore.fetchPayslips();
};

const selectRun = async (run) => {
    payrollStore.activeRun = run;
    await payrollStore.fetchRunItems(run.id);
};

const openNewRunModal = () => {
    newRunForm.cycle_type = payrollStore.defaultPolicy?.cycle_type || 'bi-monthly';
    showNewRunModal.value = true;
};

const submitNewRun = async () => {
    const payload = {
        period_year: newRunForm.period_year,
        period_month: newRunForm.period_month,
        cycle_type: newRunForm.cycle_type,
        cutoff_sequence: newRunForm.cycle_type === 'monthly' ? 0 : newRunForm.cutoff_sequence,
    };
    await payrollStore.createRun(payload);
    showNewRunModal.value = false;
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
    voidReason.value = '';
    showVoidModal.value = true;
};

const confirmVoidRun = async () => {
    if (!payrollStore.activeRun || voidReason.value.trim().length < 10) return;
    await payrollStore.transitionRun(payrollStore.activeRun.id, 'void', { void_reason: voidReason.value.trim() });
    showVoidModal.value = false;
};

const syncFormFromDefaultPolicy = () => {
    const p = payrollStore.defaultPolicy;
    if (!p) return;
    policyForm.cycle_type = p.cycle_type || 'bi-monthly';
    policyForm.cutoff_1_end_day = p.cutoff_1_end_day ?? 15;
    policyForm.cutoff_2_end_day = p.cutoff_2_end_day ?? 31;
    policyForm.incomplete_punch_policy = p.incomplete_punch_policy || 'block_run';
    policyForm.overtime_approval_mode = p.overtime_approval_mode || 'pre_approved_only';
    policyForm.working_days_per_year = p.working_days_per_year ?? 261;
    policyForm.rate_divisor_mode = p.rate_divisor_mode || 'working_days_per_year';
    policyForm.standard_hours_per_day = p.standard_hours_per_day ?? 8.0;
    policyForm.night_diff_start = (p.night_diff_start || '22:00:00').slice(0, 5);
    policyForm.night_diff_end = (p.night_diff_end || '06:00:00').slice(0, 5);
    policyForm.min_net_pay_floor = p.min_net_pay_floor ?? 0.0;
    policyForm.rest_day_is_paid_if_unworked = Boolean(p.rest_day_is_paid_if_unworked);
    policyForm.special_non_working_paid_unworked = Boolean(p.special_non_working_paid_unworked);
    filterCycleType.value = p.cycle_type || 'bi-monthly';
};

const onCutoff1Changed = () => {
    if (policyForm.cutoff_2_end_day <= policyForm.cutoff_1_end_day) {
        policyForm.cutoff_2_end_day = Math.min(31, policyForm.cutoff_1_end_day + 1);
    }
    refreshPreview();
};

const applyPreset = (d1, d2) => {
    policyForm.cycle_type = 'bi-monthly';
    policyForm.cutoff_1_end_day = d1;
    policyForm.cutoff_2_end_day = d2;
    refreshPreview();
};

const resetPolicyForm = () => {
    formErrors.value = {};
    syncFormFromDefaultPolicy();
    refreshPreview();
};

const refreshPreview = async () => {
    await payrollStore.fetchCyclePreview({
        cycle_type: policyForm.cycle_type,
        year: previewYear.value,
        cutoff_1_end_day: policyForm.cutoff_1_end_day,
        cutoff_2_end_day: policyForm.cutoff_2_end_day,
    });
};

const savePolicy = async () => {
    if (!payrollStore.defaultPolicy) return;
    formErrors.value = {};
    const payload = {
        cycle_type: policyForm.cycle_type,
        cutoff_1_end_day: policyForm.cycle_type === 'monthly' ? null : policyForm.cutoff_1_end_day,
        cutoff_2_end_day: policyForm.cycle_type === 'monthly' ? null : policyForm.cutoff_2_end_day,
        incomplete_punch_policy: policyForm.incomplete_punch_policy,
        overtime_approval_mode: policyForm.overtime_approval_mode,
        working_days_per_year: policyForm.working_days_per_year,
        rate_divisor_mode: policyForm.rate_divisor_mode,
        standard_hours_per_day: policyForm.standard_hours_per_day,
        night_diff_start: policyForm.night_diff_start,
        night_diff_end: policyForm.night_diff_end,
        min_net_pay_floor: policyForm.min_net_pay_floor,
        rest_day_is_paid_if_unworked: policyForm.rest_day_is_paid_if_unworked,
        special_non_working_paid_unworked: policyForm.special_non_working_paid_unworked,
        is_default: true,
    };

    const result = await payrollStore.updatePolicy(payrollStore.defaultPolicy.id, payload);
    if (!result.ok) {
        formErrors.value = result.errors || {};
        return;
    }

    filterCycleType.value = result.data?.cycle_type || policyForm.cycle_type;
    await loadPayroll();
};

const createPayrollGroup = async () => {
    if (!payrollStore.defaultPolicy) return;
    await payrollStore.createGroup({
        code: groupForm.code,
        name: groupForm.name,
        payroll_policy_id: payrollStore.defaultPolicy.id,
    });
    groupForm.code = '';
    groupForm.name = '';
};

const deletePayrollGroup = async (grp) => {
    const ok = await notify.confirm('Delete Payroll Group?', `Remove "${grp.name}"?`, 'Delete', 'Cancel', true);
    if (!ok) return;
    await payrollStore.deleteGroup(grp.id);
};

const submitCompensationProfile = async () => {
    await payrollStore.saveCompensationProfile(compForm);
};

const submitPayComponent = async () => {
    await payrollStore.createPayComponent(componentForm);
    componentForm.code = '';
    componentForm.name = '';
    componentForm.default_amount = 0;
};

const submitAdjustment = async () => {
    await payrollStore.createAdjustment(adjForm);
    adjForm.code = '';
    adjForm.amount = 0;
    adjForm.description = '';
};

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
    loading.value = true;
    try {
        await payrollStore.fetchAttendanceSummary(buildCycleParams());
    } finally {
        loading.value = false;
    }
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
    syncFormFromDefaultPolicy();
    await payrollStore.fetchRuns();
    if (payrollStore.activeRun) {
        await payrollStore.fetchRunItems(payrollStore.activeRun.id);
    }
});

onUnmounted(() => {
    payrollStore.unsubscribePayrollChannel();
});
</script>
