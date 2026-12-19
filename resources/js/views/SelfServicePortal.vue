<template>
    <div class="p-6 space-y-6">
        <!-- Header -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
                    <span>👤</span> Employee Self-Service Portal
                </h1>
                <p class="text-xs text-slate-500 mt-1">
                    Manage your leave applications, attendance regularizations, and view quotas.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button @click="showLeaveForm = true" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition-colors flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <span>➕</span> Apply Leave
                </button>
                <button @click="openRegularizationModal" class="px-4 py-2 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200 transition-colors flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <span>⏱️</span> Request Regularization
                </button>
            </div>
        </div>

        <!-- Quick Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white border border-slate-200/80 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-slate-500 uppercase font-bold tracking-wider">Leave Balances</div>
                <div class="text-2xl font-bold text-slate-900 mt-1 font-mono">
                    {{ totalRemainingDays }} <span class="text-xs font-normal text-slate-400">days left</span>
                </div>
                <div class="text-[10px] text-slate-500 mt-1">Across active leave categories</div>
            </div>

            <div class="bg-white border border-slate-200/80 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-amber-700 uppercase font-bold tracking-wider">Pending Leaves</div>
                <div class="text-2xl font-bold text-amber-600 mt-1 font-mono">
                    {{ pendingLeavesCount }}
                </div>
                <div class="text-[10px] text-amber-600 mt-1">Awaiting manager approval</div>
            </div>

            <div class="bg-white border border-slate-200/80 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-indigo-700 uppercase font-bold tracking-wider">Pending Regularizations</div>
                <div class="text-2xl font-bold text-indigo-600 mt-1 font-mono">
                    {{ pendingRegsCount }}
                </div>
                <div class="text-[10px] text-indigo-600 mt-1">Punch adjustments submitted</div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div role="tablist" aria-label="Self-service request categories" class="flex items-center gap-2 border-b border-slate-200">
            <button
                type="button"
                role="tab"
                id="tab-leaves"
                :aria-selected="activeTab === 'leaves'"
                aria-controls="panel-leaves"
                @click="activeTab = 'leaves'"
                class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                :class="activeTab === 'leaves' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'"
            >
                🏖️ My Leave Requests ({{ leaveStore.leaveRequests.length }})
            </button>
            <button
                type="button"
                role="tab"
                id="tab-regularizations"
                :aria-selected="activeTab === 'regularizations'"
                aria-controls="panel-regularizations"
                @click="activeTab = 'regularizations'"
                class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                :class="activeTab === 'regularizations' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:text-slate-800'"
            >
                ⏱️ Attendance Regularizations ({{ leaveStore.regularizationRequests.length }})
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
            <div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500 font-semibold border-b border-slate-200">
                            <tr>
                                <th scope="col" class="px-4 py-3">Leave Type</th>
                                <th scope="col" class="px-4 py-3">Dates</th>
                                <th scope="col" class="px-4 py-3">Days</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <!-- 5-Row Skeleton Loader for Leave Requests -->
                            <template v-if="leaveStore.loading">
                                <tr v-for="i in 5" :key="`skel-leave-${i}`" class="animate-pulse motion-reduce:animate-none">
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-24"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-36"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-16"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-48"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-20"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 rounded w-24 ml-auto"></div></td>
                                </tr>
                            </template>
                            <!-- Structured Empty-State Card for Leave Requests -->
                            <tr v-else-if="leaveStore.leaveRequests.length === 0" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto text-center space-y-3 py-4">
                                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-3xl shadow-xs" aria-hidden="true">
                                            🏖️
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-800">No Leave Requests Found</h3>
                                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                                You haven't submitted any leave applications yet. Plan your scheduled time off or sick leave by requesting leave.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="showLeaveForm = true"
                                            class="mt-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                                        >
                                            <span aria-hidden="true">➕</span>
                                            <span>Apply for Leave</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-for="req in leaveStore.leaveRequests" :key="req.id" class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-4 py-3">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 border border-slate-200 text-slate-700">
                                        {{ req.leave_type?.name || 'General Leave' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-600">
                                    {{ req.start_date }} → {{ req.end_date }}
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-900 text-xs">
                                    {{ req.total_days }} day(s)
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-500 max-w-xs truncate">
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
                                    <span v-else-if="req.status === 'cancelled'" class="text-xs text-slate-400 italic">
                                        Cancelled: {{ req.cancellation_reason || 'Self-service' }}
                                    </span>
                                    <span v-else class="text-xs text-slate-400 font-medium">—</span>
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
            <div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500 font-semibold border-b border-slate-200">
                            <tr>
                                <th scope="col" class="px-4 py-3">Work Date</th>
                                <th scope="col" class="px-4 py-3">Requested In</th>
                                <th scope="col" class="px-4 py-3">Requested Out</th>
                                <th scope="col" class="px-4 py-3">Reason</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <!-- 5-Row Skeleton Loader for Regularizations -->
                            <template v-if="leaveStore.loading">
                                <tr v-for="i in 5" :key="`skel-reg-${i}`" class="animate-pulse motion-reduce:animate-none">
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-24"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-28"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-28"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-48"></div></td>
                                    <td class="px-4 py-3.5"><div class="h-4 bg-slate-200 rounded w-20"></div></td>
                                    <td class="px-4 py-3.5 text-right"><div class="h-4 bg-slate-200 rounded w-24 ml-auto"></div></td>
                                </tr>
                            </template>
                            <!-- Structured Empty-State Card for Regularizations -->
                            <tr v-else-if="leaveStore.regularizationRequests.length === 0" class="text-center">
                                <td colspan="6" class="py-12 px-4 text-center">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto text-center space-y-3 py-4">
                                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-3xl shadow-xs" aria-hidden="true">
                                            ⏱️
                                        </div>
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-800">No Regularization Requests Found</h3>
                                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                                All attendance punches are up to date. You can request a clock-in or clock-out adjustment if you missed a punch.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="openRegularizationModal"
                                            class="mt-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                                        >
                                            <span aria-hidden="true">➕</span>
                                            <span>Request Regularization</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-for="reg in leaveStore.regularizationRequests" :key="reg.id" class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-4 py-3 font-semibold text-slate-900 text-xs font-mono">
                                    {{ reg.date }}
                                </td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-600">
                                    {{ formatDateTime(reg.requested_clock_in || reg.requested_in) }}
                                </td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-600">
                                    {{ formatDateTime(reg.requested_clock_out || reg.requested_out) }}
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-500 max-w-xs truncate">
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
                                    <span v-else-if="reg.status === 'cancelled'" class="text-xs text-slate-400 italic">
                                        Cancelled: {{ reg.cancellation_reason || 'Self-service' }}
                                    </span>
                                    <span v-else class="text-xs text-slate-400 font-medium">—</span>
                                </td>
                            </tr>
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
            class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 id="cancel-leave-title" class="text-base font-bold text-slate-900">Cancel Leave Request</h3>
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelLeaveModal = false"
                        aria-label="Close dialog"
                        class="text-slate-400 hover:text-slate-600 disabled:opacity-50 disabled:cursor-not-allowed text-lg leading-none cursor-pointer"
                    >&times;</button>
                </div>
                <p class="text-xs text-slate-500">
                    Are you sure you want to cancel your leave request for
                    <span class="font-semibold text-slate-700">{{ leaveToCancel?.start_date }} → {{ leaveToCancel?.end_date }}</span>?
                    Allocated quota will be immediately restored.
                </p>
                <div>
                    <label for="cancel-leave-reason" class="block text-xs font-medium text-slate-700 mb-1">Reason for Cancellation</label>
                    <textarea
                        id="cancel-leave-reason"
                        v-model="leaveCancelReason"
                        :disabled="cancelling"
                        rows="3"
                        placeholder="Enter reason for cancelling your leave..."
                        class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed"
                    ></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelLeaveModal = false"
                        class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 text-xs font-medium rounded-lg cursor-pointer"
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
            class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 id="cancel-regularization-title" class="text-base font-bold text-slate-900">Cancel Regularization Request</h3>
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelRegModal = false"
                        aria-label="Close dialog"
                        class="text-slate-400 hover:text-slate-600 disabled:opacity-50 disabled:cursor-not-allowed text-lg leading-none cursor-pointer"
                    >&times;</button>
                </div>
                <p class="text-xs text-slate-500">
                    Are you sure you want to cancel your attendance regularization request for
                    <span class="font-semibold text-slate-700">{{ regToCancel?.date }}</span>?
                </p>
                <div>
                    <label for="cancel-regularization-reason" class="block text-xs font-medium text-slate-700 mb-1">Reason for Cancellation</label>
                    <textarea
                        id="cancel-regularization-reason"
                        v-model="regCancelReason"
                        :disabled="cancelling"
                        rows="3"
                        placeholder="Enter reason for cancelling request..."
                        class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed"
                    ></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        :disabled="cancelling"
                        @click="showCancelRegModal = false"
                        class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 text-xs font-medium rounded-lg cursor-pointer"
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
            class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xl" aria-hidden="true">⏱️</span>
                        <h3 id="regularization-modal-title" class="text-base font-bold text-slate-900">Request Attendance Regularization</h3>
                    </div>
                    <button
                        type="button"
                        :disabled="submittingReg"
                        @click="showRegularizationModal = false"
                        aria-label="Close dialog"
                        class="text-slate-400 hover:text-slate-600 disabled:opacity-50 disabled:cursor-not-allowed text-lg leading-none cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded p-1"
                    >&times;</button>
                </div>

                <form @submit.prevent="submitRegularization" class="space-y-4">
                    <div v-if="employeeList.length > 1">
                        <label for="reg-employee-id" class="block text-xs font-medium text-slate-700 mb-1">Employee *</label>
                        <select
                            id="reg-employee-id"
                            v-model="regForm.employee_id"
                            required
                            aria-required="true"
                            :disabled="submittingReg"
                            class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <option value="" disabled>Select Employee</option>
                            <option v-for="emp in employeeList" :key="emp.id" :value="emp.id">
                                {{ emp.employee_code }} - {{ emp.first_name }} {{ emp.last_name || '' }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label for="reg-date" class="block text-xs font-medium text-slate-700 mb-1">Work Date *</label>
                        <input
                            id="reg-date"
                            v-model="regForm.date"
                            type="date"
                            :max="todayDate"
                            required
                            aria-required="true"
                            :disabled="submittingReg"
                            class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="reg-in-time" class="block text-xs font-medium text-slate-700 mb-1">Requested Clock-In</label>
                            <input
                                id="reg-in-time"
                                v-model="regForm.requested_in_time"
                                type="time"
                                :disabled="submittingReg"
                                class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label for="reg-out-time" class="block text-xs font-medium text-slate-700 mb-1">Requested Clock-Out</label>
                            <input
                                id="reg-out-time"
                                v-model="regForm.requested_out_time"
                                type="time"
                                :disabled="submittingReg"
                                class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed"
                            />
                        </div>
                    </div>

                    <div>
                        <label for="reg-reason" class="block text-xs font-medium text-slate-700 mb-1">Reason for Adjustment *</label>
                        <textarea
                            id="reg-reason"
                            v-model="regForm.reason"
                            rows="3"
                            required
                            aria-required="true"
                            :disabled="submittingReg"
                            placeholder="Explain why the punch was missed or needs adjustment..."
                            class="w-full text-xs border border-slate-200 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 disabled:bg-slate-50 disabled:text-slate-500 disabled:cursor-not-allowed"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            :disabled="submittingReg"
                            @click="showRegularizationModal = false"
                            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 text-xs font-medium rounded-lg cursor-pointer"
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
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { useLeaveStore } from '../stores/leaveStore';
import { useEmployeeStore } from '../stores/employeeStore';
import { useAuthStore } from '../stores/authStore';
import LeaveRequestForm from '../components/leave/LeaveRequestForm.vue';

const leaveStore = useLeaveStore();
const employeeStore = useEmployeeStore();
const authStore = useAuthStore();
const activeTab = ref('leaves');
const showLeaveForm = ref(false);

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

const handleKeyDown = (e) => {
    if (e.key === 'Escape') {
        if (cancelling.value || submittingReg.value) return;
        if (showCancelLeaveModal.value) showCancelLeaveModal.value = false;
        if (showCancelRegModal.value) showCancelRegModal.value = false;
        if (showRegularizationModal.value) showRegularizationModal.value = false;
    }
};

const openRegularizationModal = async () => {
    if (employeeStore.employees.length === 0) {
        await employeeStore.fetchEmployees(1);
    }
    employeeList.value = employeeStore.employees;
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

const submitRegularization = async () => {
    if (!regForm.employee_id || !regForm.date || !regForm.reason) return;
    submittingReg.value = true;
    try {
        const payload = {
            employee_id: regForm.employee_id,
            date: regForm.date,
            requested_in: regForm.requested_in_time ? `${regForm.date} ${regForm.requested_in_time}:00` : null,
            requested_out: regForm.requested_out_time ? `${regForm.date} ${regForm.requested_out_time}:00` : null,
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
};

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
        case 'approved': return 'bg-emerald-50 border border-emerald-200 text-emerald-700';
        case 'rejected': return 'bg-rose-50 border border-rose-200 text-rose-700';
        case 'pending': return 'bg-amber-50 border border-amber-200 text-amber-700';
        case 'cancelled': return 'bg-slate-100 border border-slate-300 text-slate-600 line-through';
        default: return 'bg-slate-100 border border-slate-200 text-slate-600';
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
