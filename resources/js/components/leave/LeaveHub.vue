<template>
    <div class="space-y-5">
        <div class="bg-white dark:bg-slate-900 px-5 py-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
            <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <span aria-hidden="true">🏖️</span> Leave Management &amp; Quotas
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Manage employee leave applications, approvals, regularizations, leave policies, and balance allocations.</p>
        </div>

        <!-- Inline Non-Blocking Error Banner -->
        <SectionErrorBanner
            :message="leaveStore.error || ''"
            :retrying="leaveStore.loading"
            @retry="leaveStore.fetchLeaveRequests(leaveStore.pagination.current_page)"
        />

        <!-- Unified Module Tab Bar -->
        <ModuleTabs
            v-model="activeTab"
            :tabs="visibleTabs"
            id-prefix="leave"
            aria-label="Leave management tabs"
        />

        <!-- TAB 1: Leave Balances, Requests & Calendar -->
        <div
            v-if="activeTab === 'requests'"
            id="leave-panel-requests"
            role="tabpanel"
            aria-labelledby="leave-tab-requests"
            tabindex="0"
            class="space-y-6 focus:outline-none"
        >
            <LeaveBalanceWidget @manage-allocations="handleManageAllocations" />

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2">
                    <LeaveApprovalQueue />
                </div>
                <div>
                    <LeaveCalendarView />
                </div>
            </div>
        </div>

        <!-- TAB 2: Regularization Approval Queue -->
        <div
            v-else-if="activeTab === 'regularizations'"
            id="leave-panel-regularizations"
            role="tabpanel"
            aria-labelledby="leave-tab-regularizations"
            tabindex="0"
            class="space-y-4 focus:outline-none"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Attendance Regularization Approval Queue</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Review missed punch or time correction requests and recalculate daily attendance upon approval.</p>
                </div>
                <div class="flex items-center gap-2">
                    <select
                        aria-label="Filter regularizations by status"
                        v-model="regStatusFilter"
                        @change="loadRegularizations"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs"
                    >
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <button
                        type="button"
                        @click="loadRegularizations"
                        :disabled="loadingRegs"
                        class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer disabled:opacity-50"
                    >
                        Refresh
                    </button>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="px-4 py-3">Employee</th>
                                <th scope="col" class="px-4 py-3">Date</th>
                                <th scope="col" class="px-4 py-3">Requested Time</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template v-if="loadingRegs">
                                <tr v-for="i in 4" :key="`skel-reg-${i}`" class="animate-pulse motion-reduce:animate-none">
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-32"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-36"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-40"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                                    <td class="px-4 py-3 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28 ml-auto"></div></td>
                                </tr>
                            </template>
                            <tr v-else-if="filteredRegularizations.length === 0">
                                <td colspan="6" class="py-12 text-center text-slate-500 dark:text-slate-400 text-xs">
                                    No regularization requests found for the selected filter.
                                </td>
                            </tr>
                            <tr v-else v-for="reg in filteredRegularizations" :key="reg.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-slate-100">
                                        {{ reg.employee?.first_name }} {{ reg.employee?.last_name || '' }}
                                    </div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">
                                        {{ reg.employee?.employee_code }} • {{ reg.employee?.department?.name || 'General' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-300">
                                    {{ String(reg.date || '').slice(0, 10) }}
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-300">
                                    <div>In: {{ formatTimeValue(reg.requested_in) }}</div>
                                    <div>Out: {{ formatTimeValue(reg.requested_out) }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-400 max-w-xs truncate" :title="reg.reason">
                                    {{ reg.reason }}
                                    <div v-if="reg.rejection_reason" class="text-[11px] text-rose-600 dark:text-rose-400 mt-0.5">
                                        Note: {{ reg.rejection_reason }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="getStatusBadgeClass(reg.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider">
                                        {{ reg.status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <template v-if="reg.status === 'pending' && canApproveRegularizations">
                                        <button
                                            type="button"
                                            :disabled="processingRegId === reg.id"
                                            @click="handleApproveReg(reg)"
                                            class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 dark:hover:bg-emerald-500 disabled:opacity-50 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs"
                                        >
                                            ✓ Approve
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="processingRegId === reg.id"
                                            @click="handleRejectReg(reg)"
                                            class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 dark:hover:bg-rose-500 disabled:opacity-50 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs"
                                        >
                                            ✕ Reject
                                        </button>
                                    </template>
                                    <span v-else class="text-xs text-slate-400 dark:text-slate-500 font-medium">
                                        {{ reg.status === 'pending' ? 'Awaiting Reviewer' : 'Resolved' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: Overtime Approval Queue -->
        <div
            v-else-if="activeTab === 'overtime'"
            id="leave-panel-overtime"
            role="tabpanel"
            aria-labelledby="leave-tab-overtime"
            tabindex="0"
            class="space-y-4 focus:outline-none"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Overtime Approval Queue</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Approve, reject, or cancel employee overtime requests. Cancelling an approved request recalculates daily attendance.</p>
                </div>
                <div class="flex items-center gap-2">
                    <select
                        aria-label="Filter overtime requests by status"
                        v-model="otStatusFilter"
                        @change="loadOvertimeRequests"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs"
                    >
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <button
                        type="button"
                        @click="loadOvertimeRequests"
                        :disabled="payrollStore.loadingOvertime"
                        class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer disabled:opacity-50"
                    >
                        Refresh
                    </button>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="px-4 py-3">Employee</th>
                                <th scope="col" class="px-4 py-3">Work Date</th>
                                <th scope="col" class="px-4 py-3">Requested / Approved</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template v-if="payrollStore.loadingOvertime">
                                <tr v-for="i in 4" :key="`skel-ot-queue-${i}`" class="animate-pulse motion-reduce:animate-none" aria-hidden="true">
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-32"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-40"></div></td>
                                    <td class="px-4 py-3"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                                    <td class="px-4 py-3 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-32 ml-auto"></div></td>
                                </tr>
                            </template>
                            <tr v-else-if="payrollStore.overtimeError">
                                <td colspan="6" class="py-10 px-4 text-center">
                                    <div role="alert" class="inline-flex flex-col items-center gap-2 px-5 py-4 rounded-xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-xs text-amber-800 dark:text-amber-200">
                                        <span>{{ payrollStore.overtimeError }}</span>
                                        <button
                                            type="button"
                                            @click="loadOvertimeRequests"
                                            class="px-3 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold cursor-pointer"
                                        >
                                            Retry
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-else-if="filteredOvertimeRequests.length === 0">
                                <td colspan="6" class="py-12 text-center text-slate-500 dark:text-slate-400 text-xs">
                                    No overtime requests found for the selected filter.
                                </td>
                            </tr>
                            <tr v-else v-for="ot in filteredOvertimeRequests" :key="ot.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-slate-100">
                                        {{ ot.employee?.first_name }} {{ ot.employee?.last_name || '' }}
                                    </div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">
                                        {{ ot.employee?.employee_code }} • {{ ot.employee?.department?.name || 'General' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-300">
                                    {{ String(ot.work_date || '').slice(0, 10) }}
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-300">
                                    <div>Req: {{ ot.requested_minutes }}m</div>
                                    <div v-if="ot.approved_minutes !== null && ot.approved_minutes !== undefined" class="text-emerald-700 dark:text-emerald-300">
                                        Appr: {{ ot.approved_minutes }}m
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-400 max-w-xs truncate" :title="ot.reason">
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
                                <td class="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                                    <template v-if="ot.status === 'pending' && canApproveRegularizations">
                                        <button
                                            type="button"
                                            :disabled="processingOtId === ot.id"
                                            :aria-label="`Approve overtime request for ${ot.employee?.first_name || 'Employee'}`"
                                            @click="handleApproveOt(ot)"
                                            class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 dark:hover:bg-emerald-500 disabled:opacity-50 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs"
                                        >
                                            ✓ Approve
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="processingOtId === ot.id"
                                            :aria-label="`Reject overtime request for ${ot.employee?.first_name || 'Employee'}`"
                                            @click="handleRejectOt(ot)"
                                            class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 dark:hover:bg-rose-500 disabled:opacity-50 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs"
                                        >
                                            ✕ Reject
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="processingOtId === ot.id"
                                            :aria-label="`Cancel overtime request for ${ot.employee?.first_name || 'Employee'}`"
                                            @click="handleCancelOt(ot)"
                                            class="px-2.5 py-1 bg-slate-600 hover:bg-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600 disabled:opacity-50 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs"
                                        >
                                            Cancel
                                        </button>
                                    </template>
                                    <template v-else-if="ot.status === 'approved' && canApproveRegularizations">
                                        <button
                                            type="button"
                                            :disabled="processingOtId === ot.id"
                                            :aria-label="`Cancel approved overtime for ${ot.employee?.first_name || 'Employee'}`"
                                            @click="handleCancelOt(ot)"
                                            class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 dark:hover:bg-amber-500 disabled:opacity-50 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer shadow-xs"
                                        >
                                            Cancel OT
                                        </button>
                                    </template>
                                    <span v-else-if="ot.status === 'cancelled'" class="text-xs text-slate-500 dark:text-slate-400 italic">
                                        Cancelled
                                    </span>
                                    <span v-else class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                                        {{ ot.status === 'pending' ? 'Awaiting Reviewer' : 'Resolved' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 4: Leave Types & Balance Allocation (leaves.manage) -->
        <div
            v-else-if="activeTab === 'types-balances' && canManageLeaves"
            id="leave-panel-types-balances"
            role="tabpanel"
            aria-labelledby="leave-tab-types-balances"
            tabindex="0"
            class="space-y-6 focus:outline-none"
        >
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                <!-- Leave Types CRUD -->
                <div class="xl:col-span-2 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Leave Types &amp; Entitlement Policies</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Configure paid/unpaid leave categories, annual caps, and carry-forward rules.</p>
                        </div>
                        <button
                            type="button"
                            @click="openLeaveTypeModal(null)"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors cursor-pointer"
                        >
                            <Plus class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span>New Leave Type</span>
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                            <thead class="bg-slate-50 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                                <tr>
                                    <th scope="col" class="px-3 py-2.5">Code</th>
                                    <th scope="col" class="px-3 py-2.5">Name</th>
                                    <th scope="col" class="px-3 py-2.5">Max Days/Yr</th>
                                    <th scope="col" class="px-3 py-2.5">Paid / Carry</th>
                                    <th scope="col" class="px-3 py-2.5">Status</th>
                                    <th scope="col" class="px-3 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-if="leaveStore.leaveTypes.length === 0">
                                    <td colspan="6" class="py-10 text-center text-slate-500 dark:text-slate-400">
                                        No leave types configured yet.
                                    </td>
                                </tr>
                                <tr v-for="lt in leaveStore.leaveTypes" :key="lt.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
                                    <td class="px-3 py-2.5 font-mono font-semibold text-slate-900 dark:text-slate-100">{{ lt.code }}</td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-semibold text-slate-900 dark:text-slate-100">{{ lt.name }}</div>
                                        <div v-if="lt.description" class="text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-xs">{{ lt.description }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono font-bold text-slate-800 dark:text-slate-200">{{ lt.max_days_per_year ?? 0 }}d</td>
                                    <td class="px-3 py-2.5 space-x-1">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                            :class="lt.is_paid !== false
                                                ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
                                        >
                                            {{ lt.is_paid !== false ? 'Paid' : 'Unpaid' }}
                                        </span>
                                        <span
                                            v-if="lt.is_carry_forward"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30"
                                        >
                                            Carry {{ lt.max_carry_forward_days || 0 }}d
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                            :class="lt.is_active !== false
                                                ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                                                : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30'"
                                        >
                                            {{ lt.is_active !== false ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right space-x-1.5 whitespace-nowrap">
                                        <button
                                            type="button"
                                            @click="openLeaveTypeModal(lt)"
                                            class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium border border-slate-200 dark:border-slate-700 rounded cursor-pointer"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            @click="handleDeleteLeaveType(lt)"
                                            class="px-2.5 py-1 text-[11px] bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 font-semibold border border-rose-200 dark:border-rose-500/30 rounded cursor-pointer"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Allocate Employee Leave Balance Form -->
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800 pb-3">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Allocate Leave Balance</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Assign or adjust annual leave quota for an employee.</p>
                    </div>

                    <form @submit.prevent="handleAllocateBalance" class="space-y-3">
                        <div>
                            <label for="alloc-emp" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Employee *</label>
                            <select
                                id="alloc-emp"
                                v-model="allocForm.employee_id"
                                required
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            >
                                <option value="">Select Employee...</option>
                                <option v-for="emp in allEmployees" :key="emp.id" :value="emp.id">
                                    {{ emp.first_name }} {{ emp.last_name || '' }} ({{ emp.employee_code }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="alloc-type" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Leave Type *</label>
                            <select
                                id="alloc-type"
                                v-model="allocForm.leave_type_id"
                                required
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            >
                                <option value="">Select Leave Type...</option>
                                <option v-for="lt in leaveStore.leaveTypes" :key="lt.id" :value="lt.id">
                                    {{ lt.name }} ({{ lt.code }})
                                </option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="alloc-year" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Year *</label>
                                <input
                                    id="alloc-year"
                                    v-model.number="allocForm.year"
                                    type="number"
                                    min="2000"
                                    max="2100"
                                    required
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                />
                            </div>
                            <div>
                                <label for="alloc-days" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Allocated Days *</label>
                                <input
                                    id="alloc-days"
                                    v-model.number="allocForm.allocated"
                                    type="number"
                                    step="0.5"
                                    min="0"
                                    required
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="leaveStore.saving"
                            class="w-full py-2 px-4 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors cursor-pointer"
                        >
                            {{ leaveStore.saving ? 'Allocating...' : 'Allocate Leave Quota' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Leave Type Create/Edit Modal -->
        <div
            v-if="showLeaveTypeModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="leave-type-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs p-4"
            @keydown.escape="showLeaveTypeModal = false"
            @click.self="showLeaveTypeModal = false"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 id="leave-type-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                        {{ editingLeaveTypeId ? 'Edit Leave Type' : 'Create Leave Type' }}
                    </h3>
                    <button
                        type="button"
                        @click="showLeaveTypeModal = false"
                        aria-label="Close leave type modal"
                        class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer"
                    >&times;</button>
                </div>

                <form @submit.prevent="saveLeaveType" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="lt-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Name *</label>
                            <input id="lt-name" v-model="leaveTypeForm.name" type="text" required placeholder="e.g. Vacation Leave" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                        </div>
                        <div>
                            <label for="lt-code" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Code *</label>
                            <input id="lt-code" v-model="leaveTypeForm.code" type="text" required placeholder="e.g. VL" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="lt-max" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Max Days / Year</label>
                            <input id="lt-max" v-model.number="leaveTypeForm.max_days_per_year" type="number" step="0.5" min="0" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="lt-carry-days" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Max Carry-Forward</label>
                            <input id="lt-carry-days" v-model.number="leaveTypeForm.max_carry_forward_days" type="number" step="0.5" min="0" :disabled="!leaveTypeForm.is_carry_forward" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 disabled:opacity-50" />
                        </div>
                    </div>

                    <div>
                        <label for="lt-desc" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Description</label>
                        <textarea id="lt-desc" v-model="leaveTypeForm.description" rows="2" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100"></textarea>
                    </div>

                    <div class="flex flex-wrap items-center gap-4 pt-1 text-xs">
                        <label class="flex items-center gap-2 text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" v-model="leaveTypeForm.is_paid" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5" />
                            <span>Paid Leave</span>
                        </label>
                        <label class="flex items-center gap-2 text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" v-model="leaveTypeForm.is_carry_forward" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5" />
                            <span>Allow Carry-Forward</span>
                        </label>
                        <label class="flex items-center gap-2 text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" v-model="leaveTypeForm.is_active" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5" />
                            <span>Active</span>
                        </label>
                    </div>

                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                        <button type="button" @click="showLeaveTypeModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" :disabled="leaveStore.saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer disabled:opacity-50">
                            {{ leaveStore.saving ? 'Saving...' : 'Save Leave Type' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Plus } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import apiClient from '../../api/client';
import { useLeaveStore } from '../../stores/leaveStore';
import { useAuthStore } from '../../stores/authStore';
import { usePayrollStore } from '../../stores/payrollStore';
import notify, { getSwalThemeConfig } from '../../utils/notify';
import ModuleTabs from '../common/ModuleTabs.vue';
import SectionErrorBanner from '../common/SectionErrorBanner.vue';
import LeaveBalanceWidget from './LeaveBalanceWidget.vue';
import LeaveApprovalQueue from './LeaveApprovalQueue.vue';
import LeaveCalendarView from './LeaveCalendarView.vue';

const leaveStore = useLeaveStore();
const authStore = useAuthStore();
const payrollStore = usePayrollStore();

const activeTab = ref('requests');
const loadingRegs = ref(false);
const regStatusFilter = ref('');
const processingRegId = ref(null);
const otStatusFilter = ref('');
const processingOtId = ref(null);
const allEmployees = ref([]);

const canManageLeaves = computed(() => authStore.hasPermission('leaves.manage'));
const canApproveRegularizations = computed(() =>
    authStore.hasPermission('attendance.approve') || authStore.hasPermission('attendance.manage')
);

const handleManageAllocations = () => {
    if (canManageLeaves.value) {
        activeTab.value = 'types-balances';
    }
};

const pendingOvertimeCount = computed(() =>
    payrollStore.overtimeRequests.filter(r => r.status === 'pending').length
);

const visibleTabs = computed(() => {
    const tabs = [
        { id: 'requests', label: 'Balances & Leave Requests', icon: '💳', badge: leaveStore.pendingRequestsCount },
        { id: 'regularizations', label: 'Regularization Queue', icon: '🕒', badge: leaveStore.pendingRegularizationsCount },
        { id: 'overtime', label: 'Overtime Queue', icon: '⏱️', badge: pendingOvertimeCount.value },
    ];
    if (canManageLeaves.value) {
        tabs.push({ id: 'types-balances', label: 'Leave Types & Allocations', icon: '⚙️', badge: 0 });
    }
    return tabs;
});

const filteredOvertimeRequests = computed(() => {
    if (!otStatusFilter.value) return payrollStore.overtimeRequests;
    return payrollStore.overtimeRequests.filter(r => r.status === otStatusFilter.value);
});

const filteredRegularizations = computed(() => {
    if (!regStatusFilter.value) return leaveStore.regularizationRequests;
    return leaveStore.regularizationRequests.filter(r => r.status === regStatusFilter.value);
});

// Leave Type Modal State
const showLeaveTypeModal = ref(false);
const editingLeaveTypeId = ref(null);
const leaveTypeForm = ref({
    name: '',
    code: '',
    max_days_per_year: 15,
    is_paid: true,
    is_carry_forward: false,
    max_carry_forward_days: 0,
    description: '',
    is_active: true,
});

// Balance Allocation Form
const allocForm = ref({
    employee_id: '',
    leave_type_id: '',
    year: new Date().getFullYear(),
    allocated: 15,
});

const loadRegularizations = async () => {
    loadingRegs.value = true;
    try {
        await leaveStore.fetchRegularizations(1, regStatusFilter.value ? { status: regStatusFilter.value } : {});
    } finally {
        loadingRegs.value = false;
    }
};

const loadOvertimeRequests = async () => {
    await payrollStore.fetchOvertimeRequests(otStatusFilter.value ? { status: otStatusFilter.value } : {});
};

const handleApproveOt = async (ot) => {
    const empName = `${ot.employee?.first_name || ''} ${ot.employee?.last_name || ''}`.trim() || 'this employee';
    const ok = await notify.confirm(
        'Approve Overtime Request',
        `Approve ${ot.requested_minutes}m overtime for ${empName} on ${String(ot.work_date || '').slice(0, 10)}?`,
        'Approve',
        'Cancel'
    );
    if (!ok) return;

    processingOtId.value = ot.id;
    try {
        await payrollStore.approveOvertimeRequest(ot.id);
    } finally {
        processingOtId.value = null;
    }
};

const handleRejectOt = async (ot) => {
    const { modal } = getSwalThemeConfig({ isDestructive: true });
    const isDark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');
    const result = await Swal.mixin(modal).fire({
        title: 'Reject Overtime Request',
        text: 'Optionally provide remarks explaining why this overtime request was rejected.',
        input: 'textarea',
        inputPlaceholder: 'Enter rejection remarks...',
        inputAttributes: {
            'aria-label': 'Rejection remarks',
            style: isDark
                ? 'background:#1e293b;color:#f1f5f9;border:1px solid #334155;border-radius:0.5rem;font-size:0.75rem;'
                : 'background:#ffffff;color:#0f172a;border:1px solid #cbd5e1;border-radius:0.5rem;font-size:0.75rem;',
        },
        showCancelButton: true,
        confirmButtonText: 'Reject Request',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
    });

    if (!result.isConfirmed) return;

    processingOtId.value = ot.id;
    try {
        await payrollStore.rejectOvertimeRequest(ot.id, result.value || '');
    } finally {
        processingOtId.value = null;
    }
};

const handleCancelOt = async (ot) => {
    const empName = `${ot.employee?.first_name || ''} ${ot.employee?.last_name || ''}`.trim() || 'this employee';
    const { modal } = getSwalThemeConfig({ isDestructive: true });
    const isDark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');
    const detailText = ot.status === 'approved'
        ? `Cancel approved overtime (${ot.approved_minutes ?? ot.requested_minutes}m) for ${empName} on ${String(ot.work_date || '').slice(0, 10)}? Daily attendance overtime will be recalculated.`
        : `Cancel pending overtime request (${ot.requested_minutes}m) for ${empName} on ${String(ot.work_date || '').slice(0, 10)}?`;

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

    processingOtId.value = ot.id;
    try {
        await payrollStore.cancelOvertimeRequest(ot.id, result.value || '');
    } finally {
        processingOtId.value = null;
    }
};

const loadAllEmployees = async () => {
    if (!canManageLeaves.value) return;
    try {
        const res = await apiClient.get('/employees', { params: { all: true } });
        allEmployees.value = res.data?.data || res.data || [];
    } catch (err) {
        console.warn('Could not load employees for balance allocation:', err);
    }
};

const formatTimeValue = (val) => {
    if (!val) return '--';
    return String(val).replace('T', ' ').slice(0, 16);
};

const getStatusBadgeClass = (status) => {
    switch (status) {
        case 'approved':
            return 'bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300';
        case 'rejected':
            return 'bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300';
        case 'pending':
            return 'bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300';
        case 'cancelled':
            return 'bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-400 line-through';
        default:
            return 'bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300';
    }
};

const handleApproveReg = async (reg) => {
    const empName = `${reg.employee?.first_name || ''} ${reg.employee?.last_name || ''}`.trim() || 'this employee';
    const ok = await notify.confirm(
        'Approve Regularization',
        `Approve attendance correction for ${empName} on ${String(reg.date || '').slice(0, 10)}?`,
        'Approve',
        'Cancel'
    );
    if (!ok) return;

    processingRegId.value = reg.id;
    try {
        await leaveStore.approveRegularization(reg.id);
    } finally {
        processingRegId.value = null;
    }
};

const handleRejectReg = async (reg) => {
    const { modal } = getSwalThemeConfig({ isDestructive: true });
    const isDark = document.documentElement.classList.contains('dark');
    const result = await Swal.mixin(modal).fire({
        title: 'Reject Regularization Request',
        text: 'Optionally provide remarks explaining why this request was rejected.',
        input: 'textarea',
        inputPlaceholder: 'Enter rejection remarks...',
        inputAttributes: {
            'aria-label': 'Rejection remarks',
            style: isDark
                ? 'background:#1e293b;color:#f1f5f9;border:1px solid #334155;border-radius:0.5rem;font-size:0.75rem;'
                : 'background:#ffffff;color:#0f172a;border:1px solid #cbd5e1;border-radius:0.5rem;font-size:0.75rem;',
        },
        showCancelButton: true,
        confirmButtonText: 'Reject Request',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
    });

    if (!result.isConfirmed) return;

    processingRegId.value = reg.id;
    try {
        await leaveStore.rejectRegularization(reg.id, result.value || '');
    } finally {
        processingRegId.value = null;
    }
};

const openLeaveTypeModal = (lt) => {
    if (lt) {
        editingLeaveTypeId.value = lt.id;
        leaveTypeForm.value = {
            name: lt.name,
            code: lt.code,
            max_days_per_year: lt.max_days_per_year ?? 15,
            is_paid: lt.is_paid !== false,
            is_carry_forward: Boolean(lt.is_carry_forward),
            max_carry_forward_days: lt.max_carry_forward_days ?? 0,
            description: lt.description || '',
            is_active: lt.is_active !== false,
        };
    } else {
        editingLeaveTypeId.value = null;
        leaveTypeForm.value = {
            name: '',
            code: '',
            max_days_per_year: 15,
            is_paid: true,
            is_carry_forward: false,
            max_carry_forward_days: 0,
            description: '',
            is_active: true,
        };
    }
    showLeaveTypeModal.value = true;
};

const saveLeaveType = async () => {
    const payload = { ...leaveTypeForm.value };
    if (!payload.is_carry_forward) {
        payload.max_carry_forward_days = 0;
    }
    if (editingLeaveTypeId.value) {
        await leaveStore.updateLeaveType(editingLeaveTypeId.value, payload);
    } else {
        await leaveStore.createLeaveType(payload);
    }
    showLeaveTypeModal.value = false;
};

const handleDeleteLeaveType = async (lt) => {
    const confirmed = await notify.confirm(
        'Delete Leave Type',
        `Are you sure you want to delete "${lt.name}" (${lt.code})?`,
        'Delete',
        'Cancel',
        true
    );
    if (!confirmed) return;
    await leaveStore.deleteLeaveType(lt.id);
};

const handleAllocateBalance = async () => {
    if (!allocForm.value.employee_id || !allocForm.value.leave_type_id) return;
    await leaveStore.allocateLeaveBalance({
        employee_id: Number(allocForm.value.employee_id),
        leave_type_id: Number(allocForm.value.leave_type_id),
        year: Number(allocForm.value.year),
        allocated: Number(allocForm.value.allocated),
    });
};

watch(activeTab, (tab) => {
    if (tab === 'regularizations') {
        loadRegularizations();
    } else if (tab === 'overtime') {
        loadOvertimeRequests();
    } else if (tab === 'types-balances' && allEmployees.value.length === 0) {
        loadAllEmployees();
    }
});

onMounted(() => {
    loadRegularizations();
    loadOvertimeRequests();
    if (canManageLeaves.value) {
        loadAllEmployees();
    }
});
</script>
