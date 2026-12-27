<template>
    <div class="p-6 space-y-6">
        <!-- Header -->
        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                    <span>👤</span> Employee Self-Service Portal
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Manage your leave applications, attendance regularizations, and view quotas.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button @click="showLeaveForm = true" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition-colors flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Apply Leave
                </button>
                <button @click="openRegularizationModal" class="px-4 py-2 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg border border-slate-200 dark:border-slate-700 transition-colors flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <span>⏱️</span> Request Regularization
                </button>
                <button @click="openOvertimeModal" class="px-4 py-2 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg border border-slate-200 dark:border-slate-700 transition-colors flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <span>🕒</span> Request Overtime
                </button>
            </div>
        </div>

        <!-- Quick Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 uppercase font-bold tracking-wider">Leave Balances</div>
                <div class="text-2xl font-bold text-slate-900 dark:text-slate-100 mt-1 font-mono">
                    {{ totalRemainingDays }} <span class="text-xs font-normal text-slate-400 dark:text-slate-500">days left</span>
                </div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Across active leave categories</div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-amber-700 dark:text-amber-400 uppercase font-bold tracking-wider">Pending Leaves</div>
                <div class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1 font-mono">
                    {{ pendingLeavesCount }}
                </div>
                <div class="text-[10px] text-amber-600 dark:text-amber-400 mt-1">Awaiting manager approval</div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-indigo-700 dark:text-indigo-400 uppercase font-bold tracking-wider">Pending Regularizations</div>
                <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 font-mono">
                    {{ pendingRegsCount }}
                </div>
                <div class="text-[10px] text-indigo-600 dark:text-indigo-400 mt-1">Punch adjustments submitted</div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div role="tablist" aria-label="Self-service request categories" class="flex flex-wrap items-center gap-1.5 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-1.5 rounded-2xl shadow-xs">
            <button
                type="button"
                role="tab"
                id="tab-leaves"
                :aria-selected="activeTab === 'leaves' ? 'true' : 'false'"
                aria-controls="panel-leaves"
                @click="activeTab = 'leaves'"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                :class="activeTab === 'leaves' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'"
            >
                🏖️ My Leave Requests ({{ leaveStore.leaveRequests.length }})
            </button>
            <button
                type="button"
                role="tab"
                id="tab-regularizations"
                :aria-selected="activeTab === 'regularizations' ? 'true' : 'false'"
                aria-controls="panel-regularizations"
                @click="activeTab = 'regularizations'"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                :class="activeTab === 'regularizations' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'"
            >
                ⏱️ Attendance Regularizations ({{ leaveStore.regularizationRequests.length }})
            </button>
            <button
                type="button"
                role="tab"
                id="tab-overtime"
                :aria-selected="activeTab === 'overtime' ? 'true' : 'false'"
                aria-controls="panel-overtime"
                @click="activeTab = 'overtime'"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                :class="activeTab === 'overtime' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'"
            >
                🕒 My Overtime ({{ payrollStore.overtimeRequests.length }})
            </button>
            <button
                v-if="canViewOwnPayslips"
                type="button"
                role="tab"
                id="tab-payslips"
                :aria-selected="activeTab === 'payslips' ? 'true' : 'false'"
                aria-controls="panel-payslips"
                @click="activeTab = 'payslips'"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                :class="activeTab === 'payslips' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'"
            >
                🧾 My Payslips ({{ payrollStore.payslips.length }})
            </button>
        </div>

        <!-- Tab 1: Leave Requests -->
        <div
            v-if="activeTab === 'leaves'"
            role="tabpanel"
            id="panel-leaves"
            aria-labelledby="tab-leaves"
            tabindex="0"
            class="space-y-4 focus:outline-none"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="px-4 py-3">Leave Type</th>
                                <th scope="col" class="px-4 py-3">Dates</th>
                                <th scope="col" class="px-4 py-3">Days</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <!-- 5-Row Skeleton Loader for Leave Requests -->
                            <template v-if="leaveStore.loading">
                                <tr v-for="i in 5" :key="`skel-leave-${i}`" class="animate-pulse motion-reduce:animate-none">
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-36"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-48"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24 ml-auto"></div></td>
                                </tr>
                            </template>
                            <!-- Structured Empty-State Card for Leave Requests -->
                            <tr v-else-if="leaveStore.leaveRequests.length === 0" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto text-center space-y-3 py-4">
                                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-100 dark:border-indigo-500/30 flex items-center justify-center text-3xl shadow-xs" aria-hidden="true">
                                            🏖️
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">No Leave Requests Found</h3>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                                                You haven't submitted any leave applications yet. Plan your scheduled time off or sick leave by requesting leave.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="showLeaveForm = true"
                                            class="mt-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900"
                                        >
                                            <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>Apply for Leave</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-for="req in leaveStore.leaveRequests" :key="req.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                                        {{ req.leave_type?.name || 'General Leave' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-600 dark:text-slate-300">
                                    {{ req.start_date }} → {{ req.end_date }}
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-900 dark:text-slate-100 text-xs">
                                    {{ req.total_days }} day(s)
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400 max-w-xs truncate">
                                    {{ req.reason }}
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="getStatusBadgeClass(req.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider">
                                        {{ req.status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button
                                        v-if="req.status === 'pending' || req.status === 'approved'"
                                        :aria-label="`Cancel leave request #${req.id}`"
                                        @click="openCancelLeaveModal(req)"
                                        class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs inline-flex items-center"
                                    >
                                        Cancel Request
                                    </button>
                                    <span v-else-if="req.status === 'cancelled'" class="text-xs text-slate-400 dark:text-slate-500 italic">
                                        Cancelled: {{ req.cancellation_reason || 'Self-service' }}
                                    </span>
                                    <span v-else class="text-xs text-slate-400 dark:text-slate-500 font-medium">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 2: Attendance Regularizations -->
        <div
            v-else-if="activeTab === 'regularizations'"
            role="tabpanel"
            id="panel-regularizations"
            aria-labelledby="tab-regularizations"
            tabindex="0"
            class="space-y-4 focus:outline-none"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="px-4 py-3">Work Date</th>
                                <th scope="col" class="px-4 py-3">Requested In</th>
                                <th scope="col" class="px-4 py-3">Requested Out</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <!-- 5-Row Skeleton Loader for Regularizations -->
                            <template v-if="leaveStore.loading">
                                <tr v-for="i in 5" :key="`skel-reg-${i}`" class="animate-pulse motion-reduce:animate-none">
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-48"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24 ml-auto"></div></td>
                                </tr>
                            </template>
                            <!-- Structured Empty-State Card for Regularizations -->
                            <tr v-else-if="leaveStore.regularizationRequests.length === 0" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto text-center space-y-3 py-4">
                                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-100 dark:border-indigo-500/30 flex items-center justify-center text-3xl shadow-xs" aria-hidden="true">
                                            ⏱️
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">No Regularization Requests Found</h3>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                                                All attendance punches are up to date. You can request a clock-in or clock-out adjustment if you missed a punch.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="openRegularizationModal"
                                            class="mt-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900"
                                        >
                                            <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>Request Regularization</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-for="reg in leaveStore.regularizationRequests" :key="reg.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3 font-semibold text-slate-900 dark:text-slate-100 text-xs font-mono">
                                    {{ reg.date }}
                                </td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-600 dark:text-slate-300">
                                    {{ formatDateTime(reg.requested_clock_in || reg.requested_in) }}
                                </td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-600 dark:text-slate-300">
                                    {{ formatDateTime(reg.requested_clock_out || reg.requested_out) }}
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400 max-w-xs truncate">
                                    {{ reg.reason }}
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="getStatusBadgeClass(reg.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider">
                                        {{ reg.status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button
                                        v-if="reg.status === 'pending'"
                                        :aria-label="`Cancel regularization request #${reg.id}`"
                                        @click="openCancelRegModal(reg)"
                                        class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs inline-flex items-center"
                                    >
                                        Cancel Request
                                    </button>
                                    <span v-else-if="reg.status === 'cancelled'" class="text-xs text-slate-400 dark:text-slate-500 italic">
                                        Cancelled: {{ reg.cancellation_reason || 'Self-service' }}
                                    </span>
                                    <span v-else class="text-xs text-slate-400 dark:text-slate-500 font-medium">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 3: My Overtime -->
        <div
            v-else-if="activeTab === 'overtime'"
            role="tabpanel"
            id="panel-overtime"
            aria-labelledby="tab-overtime"
            tabindex="0"
            class="space-y-4 focus:outline-none"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="px-4 py-3">Work Date</th>
                                <th scope="col" class="px-4 py-3">Requested</th>
                                <th scope="col" class="px-4 py-3">Approved</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <!-- 5-Row Skeleton Loader for Overtime -->
                            <template v-if="payrollStore.loadingOvertime">
                                <tr v-for="i in 5" :key="`skel-ot-${i}`" class="animate-pulse motion-reduce:animate-none" aria-hidden="true">
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-48"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16 ml-auto"></div></td>
                                </tr>
                            </template>
                            <!-- Inline Non-Blocking Error State for Overtime -->
                            <tr v-else-if="payrollStore.overtimeError" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div role="alert" class="flex flex-col items-center justify-center max-w-md mx-auto text-center space-y-3 py-4 px-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                                        <div class="w-11 h-11 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                                            <AlertTriangle class="w-5 h-5" />
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Overtime Requests</h3>
                                            <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 leading-relaxed">
                                                {{ payrollStore.overtimeError }}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="payrollStore.fetchOvertimeRequests()"
                                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                        >
                                            <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                            <span>Retry</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <!-- Structured Empty-State Card for Overtime -->
                            <tr v-else-if="payrollStore.overtimeRequests.length === 0" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto text-center space-y-3 py-4">
                                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-100 dark:border-indigo-500/30 flex items-center justify-center text-3xl shadow-xs" aria-hidden="true">
                                            🕒
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">No Overtime Requests Found</h3>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                                                You haven't submitted any overtime requests yet. Log extra hours worked so your manager can review and approve them for payroll.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="openOvertimeModal"
                                            class="mt-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900"
                                        >
                                            <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>Request Overtime</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <template v-else>
                                <tr v-for="ot in payrollStore.overtimeRequests" :key="ot.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80">
                                    <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900 dark:text-slate-100">{{ ot.work_date }}</td>
                                    <td class="px-4 py-3 font-mono text-xs">{{ ot.requested_minutes }}m</td>
                                    <td class="px-4 py-3 font-mono text-xs">{{ ot.approved_minutes !== null ? `${ot.approved_minutes}m` : '—' }}</td>
                                    <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400 max-w-xs truncate" :title="ot.reason">
                                        {{ ot.reason }}
                                        <div v-if="ot.rejection_reason" class="text-[11px] text-rose-600 dark:text-rose-400 mt-0.5 truncate">
                                            Rejected: {{ ot.rejection_reason }}
                                        </div>
                                        <div v-else-if="ot.cancellation_reason" class="text-[11px] text-slate-500 dark:text-slate-400 italic mt-0.5 truncate">
                                            Cancelled: {{ ot.cancellation_reason }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span :class="getStatusBadgeClass(ot.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider">
                                            {{ ot.status }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <button
                                            v-if="canCancelOvertime(ot)"
                                            type="button"
                                            :disabled="cancellingOvertimeId === ot.id"
                                            :aria-label="`Cancel overtime request for ${ot.work_date}`"
                                            @click="handleCancelOvertime(ot)"
                                            class="px-2.5 py-1 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg text-xs font-semibold transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                        >
                                            {{ cancellingOvertimeId === ot.id ? 'Cancelling...' : 'Cancel' }}
                                        </button>
                                        <span v-else-if="ot.status === 'cancelled'" class="text-xs text-slate-500 dark:text-slate-400 italic">
                                            Cancelled
                                        </span>
                                        <span v-else class="text-xs text-slate-500 dark:text-slate-400">—</span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 4: My Payslips -->
        <div
            v-else-if="activeTab === 'payslips' && canViewOwnPayslips"
            role="tabpanel"
            id="panel-payslips"
            aria-labelledby="tab-payslips"
            tabindex="0"
            class="space-y-4 focus:outline-none"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="px-4 py-3">Payslip #</th>
                                <th scope="col" class="px-4 py-3">Period</th>
                                <th scope="col" class="px-4 py-3 text-right">Gross Pay</th>
                                <th scope="col" class="px-4 py-3 text-right">Deductions</th>
                                <th scope="col" class="px-4 py-3 text-right">Net Pay</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <!-- 5-Row Skeleton Loader for Payslips -->
                            <template v-if="payrollStore.loadingPayslips">
                                <tr v-for="i in 5" :key="`skel-ps-${i}`" class="animate-pulse motion-reduce:animate-none" aria-hidden="true">
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-36"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20 ml-auto"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20 ml-auto"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20 ml-auto"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24 ml-auto"></div></td>
                                </tr>
                            </template>
                            <!-- Inline Non-Blocking Error State for Payslips -->
                            <tr v-else-if="payrollStore.payslipsError" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div role="alert" class="flex flex-col items-center justify-center max-w-md mx-auto text-center space-y-3 py-4 px-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                                        <div class="w-11 h-11 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                                            <AlertTriangle class="w-5 h-5" />
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Payslips</h3>
                                            <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 leading-relaxed">
                                                {{ payrollStore.payslipsError }}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="payrollStore.fetchPayslips()"
                                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                        >
                                            <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                            <span>Retry</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <!-- Structured Empty-State Card for Payslips -->
                            <tr v-else-if="payrollStore.payslips.length === 0" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto text-center space-y-3 py-4">
                                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-100 dark:border-indigo-500/30 flex items-center justify-center text-3xl shadow-xs" aria-hidden="true">
                                            🧾
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">No Published Payslips Yet</h3>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                                                Published payslips will appear here once payroll cycles are finalized. Check back after your next payday.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="payrollStore.fetchPayslips()"
                                            class="mt-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900"
                                        >
                                            <span aria-hidden="true">🔄</span>
                                            <span>Refresh Payslips</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <template v-else>
                                <tr v-for="ps in payrollStore.payslips" :key="ps.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80">
                                    <td class="px-4 py-3 font-mono text-xs font-bold text-indigo-600 dark:text-indigo-400">{{ ps.payslip_number }}</td>
                                    <td class="px-4 py-3 font-mono text-xs">{{ ps.period_start }} → {{ ps.period_end }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-xs">{{ formatMoney(ps.snapshot_payload?.totals?.gross_pay) }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-xs text-rose-600 dark:text-rose-400">{{ formatMoney(ps.snapshot_payload?.totals?.total_deductions) }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400">{{ formatMoney(ps.snapshot_payload?.totals?.net_pay) }}</td>
                                    <td class="px-4 py-3 text-right space-x-2">
                                        <button type="button" :aria-label="`View payslip ${ps.payslip_number}`" @click="previewPayslip = ps" class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer">View</button>
                                        <button type="button" :aria-label="`Download PDF for payslip ${ps.payslip_number}`" @click="payrollStore.downloadPayslip(ps)" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer">PDF</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modals -->
        <LeaveRequestForm :isOpen="showLeaveForm" @close="showLeaveForm = false" @saved="refreshAll" />

        <!-- Cancel Leave Modal -->
        <div
            v-if="showCancelLeaveModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cancel-leave-title"
            tabindex="-1"
            @keydown.escape="!cancelling && (showCancelLeaveModal = false)"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 id="cancel-leave-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Cancel Leave Request</h3>
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelLeaveModal = false"
                        aria-label="Close dialog"
                        class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 disabled:opacity-50 disabled:cursor-not-allowed text-lg leading-none cursor-pointer"
                    >&times;</button>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Are you sure you want to cancel your leave request for
                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ leaveToCancel?.start_date }} → {{ leaveToCancel?.end_date }}</span>?
                    Allocated quota will be immediately restored.
                </p>
                <div>
                    <label for="cancel-leave-reason" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Reason for Cancellation</label>
                    <textarea
                        id="cancel-leave-reason"
                        v-model="leaveCancelReason"
                        :disabled="cancelling"
                        rows="3"
                        placeholder="Enter reason for cancelling your leave..."
                        class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed"
                    ></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelLeaveModal = false"
                        class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 dark:text-slate-200 text-xs font-medium rounded-lg cursor-pointer"
                    >
                        Dismiss
                    </button>
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="confirmCancelLeave"
                        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer inline-flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-rose-500"
                    >
                        <svg
                            v-if="cancelling"
                            class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>{{ cancelling ? 'Cancelling...' : 'Confirm Cancel' }}</span>
                        <span v-if="cancelling" class="sr-only" role="status" aria-live="polite">Cancelling leave request...</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Cancel Regularization Modal -->
        <div
            v-if="showCancelRegModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cancel-regularization-title"
            tabindex="-1"
            @keydown.escape="!cancelling && (showCancelRegModal = false)"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 id="cancel-regularization-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Cancel Regularization Request</h3>
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelRegModal = false"
                        aria-label="Close dialog"
                        class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 disabled:opacity-50 disabled:cursor-not-allowed text-lg leading-none cursor-pointer"
                    >&times;</button>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Are you sure you want to cancel your attendance regularization request for
                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ regToCancel?.date }}</span>?
                </p>
                <div>
                    <label for="cancel-regularization-reason" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Reason for Cancellation</label>
                    <textarea
                        id="cancel-regularization-reason"
                        v-model="regCancelReason"
                        :disabled="cancelling"
                        rows="3"
                        placeholder="Enter reason for cancelling request..."
                        class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed"
                    ></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelRegModal = false"
                        class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 dark:text-slate-200 text-xs font-medium rounded-lg cursor-pointer"
                    >
                        Dismiss
                    </button>
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="confirmCancelReg"
                        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer inline-flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-rose-500"
                    >
                        <svg
                            v-if="cancelling"
                            class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>{{ cancelling ? 'Cancelling...' : 'Confirm Cancel' }}</span>
                        <span v-if="cancelling" class="sr-only" role="status" aria-live="polite">Cancelling regularization request...</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Request Attendance Regularization Modal -->
        <div
            v-if="showRegularizationModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="regularization-modal-title"
            tabindex="-1"
            @keydown.escape="!submittingReg && (showRegularizationModal = false)"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 max-w-lg w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xl" aria-hidden="true">⏱️</span>
                        <h3 id="regularization-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Request Attendance Regularization</h3>
                    </div>
                    <button
                        type="button"
                        :disabled="submittingReg"
                        @click="showRegularizationModal = false"
                        aria-label="Close dialog"
                        class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 disabled:opacity-50 disabled:cursor-not-allowed text-lg leading-none cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded p-1"
                    >&times;</button>
                </div>

                <form @submit.prevent="submitRegularization" class="space-y-4">
                    <div v-if="employeeList.length > 1">
                        <label for="reg-employee-id" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Employee *</label>
                        <select
                            id="reg-employee-id"
                            v-model="regForm.employee_id"
                            required
                            aria-required="true"
                            :disabled="submittingReg"
                            class="w-full text-xs border border-slate-200 dark:border-slate-700 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <option value="" disabled>Select Employee</option>
                            <option v-for="emp in employeeList" :key="emp.id" :value="emp.id">
                                {{ emp.employee_code }} - {{ emp.first_name }} {{ emp.last_name || '' }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label for="reg-date" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Work Date *</label>
                        <input
                            id="reg-date"
                            v-model="regForm.date"
                            type="date"
                            :max="todayDate"
                            required
                            aria-required="true"
                            :disabled="submittingReg"
                            class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="reg-in-time" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Requested Clock-In</label>
                            <input
                                id="reg-in-time"
                                v-model="regForm.requested_in_time"
                                type="time"
                                :disabled="submittingReg"
                                class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label for="reg-out-time" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Requested Clock-Out</label>
                            <input
                                id="reg-out-time"
                                v-model="regForm.requested_out_time"
                                type="time"
                                :disabled="submittingReg"
                                class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed"
                            />
                        </div>
                    </div>

                    <div>
                        <label for="reg-reason" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Reason for Adjustment *</label>
                        <textarea
                            id="reg-reason"
                            v-model="regForm.reason"
                            rows="3"
                            required
                            aria-required="true"
                            :disabled="submittingReg"
                            placeholder="Explain why the punch was missed or needs adjustment..."
                            class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 dark:disabled:bg-slate-800/50 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            :disabled="submittingReg"
                            @click="showRegularizationModal = false"
                            class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 dark:text-slate-200 text-xs font-medium rounded-lg cursor-pointer"
                        >
                            Dismiss
                        </button>
                        <button
                            type="submit"
                            :disabled="submittingReg"
                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <svg
                                v-if="submittingReg"
                                class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>{{ submittingReg ? 'Submitting...' : 'Submit Request' }}</span>
                            <span v-if="submittingReg" class="sr-only" role="status" aria-live="polite">Submitting regularization request...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Request Overtime Modal -->
        <div
            v-if="showOvertimeModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="overtime-modal-title"
            tabindex="-1"
            @keydown.escape="!payrollStore.saving && (showOvertimeModal = false)"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="overtime-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Request Overtime</h3>
                    <button type="button" @click="showOvertimeModal = false" aria-label="Close dialog" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer">&times;</button>
                </div>
                <form @submit.prevent="submitOvertime" class="space-y-3">
                    <div>
                        <label for="ot-work-date" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Work Date *</label>
                        <input id="ot-work-date" v-model="otForm.work_date" type="date" required class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-lg p-2.5" />
                    </div>
                    <div>
                        <label for="ot-minutes" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Requested Minutes *</label>
                        <input id="ot-minutes" v-model.number="otForm.requested_minutes" type="number" min="15" max="1440" required class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-lg p-2.5" />
                    </div>
                    <div>
                        <label for="ot-reason" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Reason *</label>
                        <textarea id="ot-reason" v-model="otForm.reason" rows="3" required placeholder="Describe overtime tasks..." class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-lg p-2.5"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" :disabled="payrollStore.saving" @click="showOvertimeModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 dark:text-slate-200 text-xs font-medium rounded-lg cursor-pointer">Cancel</button>
                        <button
                            type="submit"
                            :disabled="payrollStore.saving"
                            :aria-busy="payrollStore.saving ? 'true' : 'false'"
                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer inline-flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <svg
                                v-if="payrollStore.saving"
                                class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>{{ payrollStore.saving ? 'Submitting...' : 'Submit Overtime' }}</span>
                            <span v-if="payrollStore.saving" class="sr-only" role="status" aria-live="polite">Submitting overtime request...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Self-Service Payslip Preview Modal -->
        <div
            v-if="previewPayslip"
            role="dialog"
            aria-modal="true"
            aria-labelledby="self-payslip-title"
            tabindex="-1"
            @keydown.escape="previewPayslip = null"
            @click.self="previewPayslip = null"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="self-payslip-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Payslip {{ previewPayslip.payslip_number }}</h3>
                    <button type="button" @click="previewPayslip = null" aria-label="Close dialog" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer">&times;</button>
                </div>
                <div id="printable-payslip" class="bg-white text-slate-900 border border-slate-200 rounded-xl p-5 space-y-3 text-xs">
                    <div class="flex justify-between border-b border-slate-200 pb-2">
                        <span class="font-bold">{{ previewPayslip.snapshot_payload?.company?.name }}</span>
                        <span class="font-mono">{{ previewPayslip.period_start }} → {{ previewPayslip.period_end }}</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <div class="font-bold uppercase text-[11px] mb-1">Earnings</div>
                            <div v-for="(e, idx) in (previewPayslip.snapshot_payload?.earnings || [])" :key="idx" class="flex justify-between py-0.5">
                                <span>{{ e.description }}</span>
                                <span class="font-mono">{{ formatMoney(e.amount) }}</span>
                            </div>
                        </div>
                        <div>
                            <div class="font-bold uppercase text-[11px] mb-1">Deductions</div>
                            <div v-for="(d, idx) in (previewPayslip.snapshot_payload?.deductions || [])" :key="idx" class="flex justify-between py-0.5">
                                <span>{{ d.description }}</span>
                                <span class="font-mono">{{ formatMoney(d.amount) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex justify-between items-center pt-2 border-t-2 border-slate-900 font-bold text-sm">
                        <span>Net Pay</span>
                        <span class="font-mono text-emerald-700">{{ formatMoney(previewPayslip.snapshot_payload?.totals?.net_pay) }}</span>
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
import { Plus, AlertTriangle, RefreshCw } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import apiClient from '../api/client';
import { getSwalThemeConfig } from '../utils/notify';
import { useLeaveStore } from '../stores/leaveStore';
import { useEmployeeStore } from '../stores/employeeStore';
import { useAuthStore } from '../stores/authStore';
import { usePayrollStore } from '../stores/payrollStore';
import LeaveRequestForm from '../components/leave/LeaveRequestForm.vue';

const leaveStore = useLeaveStore();
const employeeStore = useEmployeeStore();
const authStore = useAuthStore();
const payrollStore = usePayrollStore();
const activeTab = ref('leaves');
const showLeaveForm = ref(false);
const showOvertimeModal = ref(false);
const previewPayslip = ref(null);
const canViewOwnPayslips = computed(() => authStore.hasPermission('payslips.view_own') || authStore.hasPermission('payroll.view'));

const otForm = reactive({
    work_date: new Date().toISOString().slice(0, 10),
    requested_minutes: 120,
    reason: '',
});

const showRegularizationModal = ref(false);
const submittingReg = ref(false);
const employeeList = ref([]);
const regForm = reactive({
    employee_id: '',
    date: new Date().toISOString().slice(0, 10),
    requested_in_time: '09:00',
    requested_out_time: '18:00',
    reason: '',
});
const todayDate = computed(() => new Date().toISOString().slice(0, 10));

const showCancelLeaveModal = ref(false);
const leaveToCancel = ref(null);
const leaveCancelReason = ref('');

const showCancelRegModal = ref(false);
const regToCancel = ref(null);
const regCancelReason = ref('');

const cancelling = ref(false);
const cancellingOvertimeId = ref(null);
const canManageOvertime = computed(() => authStore.hasPermission('attendance.manage'));

const canCancelOvertime = (ot) => {
    if (!ot) return false;
    if (ot.status === 'pending') return true;
    if (ot.status === 'approved' && canManageOvertime.value) return true;
    return false;
};

const handleCancelOvertime = async (ot) => {
    if (!ot || cancellingOvertimeId.value) return;
    const { modal } = getSwalThemeConfig({ isDestructive: true });
    const isDark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');
    const detailText = ot.status === 'approved'
        ? `Cancel approved overtime request for ${ot.work_date}? Daily attendance overtime will be recalculated.`
        : `Cancel pending overtime request for ${ot.work_date} (${ot.requested_minutes}m)?`;

    const result = await Swal.mixin(modal).fire({
        title: 'Cancel Overtime Request',
        text: detailText,
        icon: 'warning',
        iconColor: '#f43f5e',
        input: 'textarea',
        inputPlaceholder: 'Optional cancellation reason...',
        inputAttributes: {
            'aria-label': 'Cancellation reason',
            style: isDark
                ? 'background:#1e293b;color:#f1f5f9;border:1px solid #334155;border-radius:0.5rem;font-size:0.75rem;'
                : 'background:#ffffff;color:#0f172a;border:1px solid #cbd5e1;border-radius:0.5rem;font-size:0.75rem;',
        },
        showCancelButton: true,
        confirmButtonText: 'Confirm Cancel',
        cancelButtonText: 'Keep Request',
        reverseButtons: true,
    });

    if (!result.isConfirmed) return;

    cancellingOvertimeId.value = ot.id;
    try {
        await payrollStore.cancelOvertimeRequest(ot.id, result.value || '');
    } finally {
        cancellingOvertimeId.value = null;
    }
};

const handleKeyDown = (e) => {
    if (e.key === 'Escape') {
        if (cancelling.value || submittingReg.value || payrollStore.saving) return;
        if (showCancelLeaveModal.value) showCancelLeaveModal.value = false;
        if (showCancelRegModal.value) showCancelRegModal.value = false;
        if (showRegularizationModal.value) showRegularizationModal.value = false;
        if (showOvertimeModal.value) showOvertimeModal.value = false;
        if (previewPayslip.value) previewPayslip.value = null;
    }
};

const openRegularizationModal = async () => {
    if (authStore.hasPermission('employees.view')) {
        try {
            const res = await apiClient.get('/employees', { params: { all: true, per_page: 1000 } });
            employeeList.value = res.data?.data || res.data || [];
        } catch {
            employeeList.value = employeeStore.employees.length > 0
                ? employeeStore.employees
                : (authStore.user?.employee ? [authStore.user.employee] : []);
        }
    } else {
        employeeList.value = authStore.user?.employee ? [authStore.user.employee] : [];
    }
    const currentEmpId = authStore.user?.employee?.id || authStore.user?.employee_id;
    if (currentEmpId) {
        regForm.employee_id = currentEmpId;
    } else if (employeeList.value.length > 0) {
        regForm.employee_id = employeeList.value[0].id;
    }
    regForm.date = new Date().toISOString().slice(0, 10);
    regForm.requested_in_time = '09:00';
    regForm.requested_out_time = '18:00';
    regForm.reason = '';
    showRegularizationModal.value = true;
};

const openOvertimeModal = () => {
    otForm.work_date = new Date().toISOString().slice(0, 10);
    otForm.requested_minutes = 120;
    otForm.reason = '';
    showOvertimeModal.value = true;
};

const submitOvertime = async () => {
    const payload = {
        work_date: otForm.work_date,
        requested_minutes: otForm.requested_minutes,
        reason: otForm.reason,
    };
    const currentEmpId = authStore.user?.employee?.id || authStore.user?.employee_id;
    if (currentEmpId) payload.employee_id = currentEmpId;
    await payrollStore.createOvertimeRequest(payload);
    showOvertimeModal.value = false;
};

const submitRegularization = async () => {
    if (!regForm.employee_id || !regForm.date || !regForm.reason) return;
    submittingReg.value = true;
    try {
        let requestedOut = null;
        if (regForm.requested_out_time) {
            let outDate = regForm.date;
            if (regForm.requested_in_time && regForm.requested_out_time <= regForm.requested_in_time) {
                const d = new Date(`${regForm.date}T00:00:00`);
                d.setDate(d.getDate() + 1);
                const yyyy = d.getFullYear();
                const mm = String(d.getMonth() + 1).padStart(2, '0');
                const dd = String(d.getDate()).padStart(2, '0');
                outDate = `${yyyy}-${mm}-${dd}`;
            }
            requestedOut = `${outDate} ${regForm.requested_out_time}:00`;
        }
        const payload = {
            employee_id: regForm.employee_id,
            date: regForm.date,
            requested_in: regForm.requested_in_time ? `${regForm.date} ${regForm.requested_in_time}:00` : null,
            requested_out: requestedOut,
            reason: regForm.reason,
        };
        await leaveStore.createRegularization(payload);
        showRegularizationModal.value = false;
        refreshAll();
    } catch {
        // notification already handled in store
    } finally {
        submittingReg.value = false;
    }
};

onMounted(() => {
    refreshAll();
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeyDown);
});

const refreshAll = () => {
    leaveStore.fetchLeaveTypes();
    leaveStore.fetchLeaveBalances();
    leaveStore.fetchLeaveRequests(1);
    leaveStore.fetchRegularizations(1);
    payrollStore.fetchOvertimeRequests();
    if (canViewOwnPayslips.value) {
        payrollStore.fetchPayslips();
    }
};

const formatMoney = (val) => Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const totalRemainingDays = computed(() => {
    return leaveStore.leaveBalances.reduce((sum, b) => sum + (Number(b.remaining_days) || 0), 0);
});

const pendingLeavesCount = computed(() => {
    return leaveStore.leaveRequests.filter(r => r.status === 'pending').length;
});

const pendingRegsCount = computed(() => {
    return leaveStore.regularizationRequests.filter(r => r.status === 'pending').length;
});

const getStatusBadgeClass = (status) => {
    switch (status) {
        case 'approved': return 'bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300';
        case 'rejected': return 'bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300';
        case 'pending': return 'bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300';
        case 'cancelled': return 'bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-400 line-through';
        default: return 'bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300';
    }
};

const formatDateTime = (ts) => {
    if (!ts) return '—';
    try {
        const d = new Date(ts);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {
        return ts;
    }
};

const openCancelLeaveModal = (req) => {
    leaveToCancel.value = req;
    leaveCancelReason.value = '';
    showCancelLeaveModal.value = true;
};

const confirmCancelLeave = async () => {
    if (!leaveToCancel.value || cancelling.value) return;
    cancelling.value = true;
    try {
        await leaveStore.cancelLeaveRequest(leaveToCancel.value.id, leaveCancelReason.value);
        showCancelLeaveModal.value = false;
        leaveToCancel.value = null;
        leaveCancelReason.value = '';
        leaveStore.fetchLeaveBalances();
    } finally {
        cancelling.value = false;
    }
};

const openCancelRegModal = (reg) => {
    regToCancel.value = reg;
    regCancelReason.value = '';
    showCancelRegModal.value = true;
};

const confirmCancelReg = async () => {
    if (!regToCancel.value || cancelling.value) return;
    cancelling.value = true;
    try {
        await leaveStore.cancelRegularization(regToCancel.value.id, regCancelReason.value);
        showCancelRegModal.value = false;
        regToCancel.value = null;
        regCancelReason.value = '';
    } finally {
        cancelling.value = false;
    }
};
</script>
