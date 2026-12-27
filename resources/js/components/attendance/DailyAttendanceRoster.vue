<template>
    <div class="space-y-4">
        <!-- Controls & Filters Bar -->
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
            <div class="flex flex-wrap items-center gap-3">
                <input v-model="attendanceStore.selectedDate" @change="handleDateChange" type="date"
                    aria-label="Filter attendance by date"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs" />

                <select v-model="attendanceStore.selectedDepartmentId" @change="attendanceStore.fetchDailyAttendance"
                    aria-label="Filter attendance by department"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
                    <option value="">All Departments</option>
                    <option v-for="dept in employeeStore.departments" :key="dept.id" :value="dept.id">{{ dept.name }}</option>
                </select>

                <select v-model="attendanceStore.selectedStatus" @change="attendanceStore.fetchDailyAttendance"
                    aria-label="Filter attendance by status"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
                    <option value="">All Statuses</option>
                    <option value="present">Present</option>
                    <option value="late">Late</option>
                    <option value="absent">Absent</option>
                    <option value="on_leave">On Leave</option>
                    <option value="early_out">Early Out</option>
                    <option value="half_day">Half Day</option>
                </select>

                <div class="relative">
                    <input v-model="attendanceStore.searchQuery" type="text" placeholder="Search employee or code..."
                        aria-label="Search employee by name or code"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-8 pr-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 w-56 shadow-xs" />
                    <Search class="w-3.5 h-3.5 absolute left-2.5 top-2 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="showManualModal = true" class="px-3.5 py-1.5 min-h-[44px] sm:min-h-0 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition-colors flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <PenLine class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                    <span>Manual Punch</span>
                </button>
                <button type="button" @click="handleFinalize" :disabled="attendanceStore.finalizing" class="px-3.5 py-1.5 min-h-[44px] sm:min-h-0 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-semibold rounded-lg transition-colors flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                    <Settings :class="{'animate-spin': attendanceStore.finalizing}" class="w-3.5 h-3.5 shrink-0 motion-reduce:animate-none" aria-hidden="true" />
                    <span>Finalize Day</span>
                </button>
                <button type="button" @click="attendanceStore.fetchDailyAttendance" :disabled="attendanceStore.loading" aria-label="Refresh daily attendance roster" class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[34px] sm:min-w-[34px] bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 text-slate-600 dark:text-slate-300 rounded-lg border border-slate-200 dark:border-slate-700 text-xs cursor-pointer transition-colors" title="Refresh">
                    <RefreshCw :class="{'animate-spin': attendanceStore.loading}" class="w-3.5 h-3.5 motion-reduce:animate-none" aria-hidden="true" />
                </button>
            </div>
        </div>

        <!-- Bulk Selection Bar -->
        <div
            v-if="selectedKeys.length > 0"
            role="region"
            aria-label="Bulk attendance roster actions"
            class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 rounded-xl text-xs"
        >
            <div class="font-semibold text-indigo-900 dark:text-indigo-200">
                {{ selectedKeys.length }} {{ selectedKeys.length === 1 ? 'employee' : 'employees' }} selected
            </div>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="exportSelectedCsv"
                    class="px-3 py-1.5 min-h-[44px] sm:min-h-0 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-xs inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                >
                    <Download class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                    <span>Export Selected CSV</span>
                </button>
                <button
                    type="button"
                    @click="clearSelection"
                    class="px-3 py-1.5 min-h-[44px] sm:min-h-0 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 font-semibold rounded-lg cursor-pointer transition-colors"
                >
                    Clear
                </button>
            </div>
        </div>

        <!-- Attendance Roster Table -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto max-h-[65vh]">
                <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                    <thead class="sticky top-0 z-10 bg-slate-50 dark:bg-slate-800/95 backdrop-blur-xs text-xs uppercase tracking-wider text-slate-600 dark:text-slate-300 font-semibold border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th scope="col" class="px-3 py-3 w-10">
                                <input
                                    type="checkbox"
                                    :checked="allPageSelected"
                                    :indeterminate.prop="somePageSelected"
                                    @change="toggleSelectAll"
                                    aria-label="Select all visible employees"
                                    class="w-4 h-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:bg-slate-800 focus:ring-indigo-500 cursor-pointer"
                                />
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('employee')">
                                <button type="button" @click="toggleSort('employee')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>Employee</span>
                                    <component :is="getSortIcon('employee')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('department')">
                                <button type="button" @click="toggleSort('department')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>Department</span>
                                    <component :is="getSortIcon('department')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('shift')">
                                <button type="button" @click="toggleSort('shift')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>Shift</span>
                                    <component :is="getSortIcon('shift')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('first_clock_in')">
                                <button type="button" @click="toggleSort('first_clock_in')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>First In</span>
                                    <component :is="getSortIcon('first_clock_in')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('last_clock_out')">
                                <button type="button" @click="toggleSort('last_clock_out')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>Last Out</span>
                                    <component :is="getSortIcon('last_clock_out')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('total_work_hours')">
                                <button type="button" @click="toggleSort('total_work_hours')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>Work Hours</span>
                                    <component :is="getSortIcon('total_work_hours')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3" :aria-sort="getAriaSort('status')">
                                <button type="button" @click="toggleSort('status')" class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer">
                                    <span>Status</span>
                                    <component :is="getSortIcon('status')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 stagger-list">
                        <SkeletonLoader v-if="attendanceStore.loading" variant="table" :rows="5" :columns="9" />
                        <tr v-else-if="sortedRoster.length === 0">
                            <td colspan="9" class="p-0">
                                <EmptyState
                                    :icon="Users"
                                    title="No attendance records found"
                                    description="No employee attendance entries match the selected date and filters."
                                    :action-label="hasActiveFilters ? 'Reset Filters' : 'Manual Punch'"
                                    @action="hasActiveFilters ? resetFilters() : (showManualModal = true)"
                                />
                            </td>
                        </tr>
                        <tr
                            v-else
                            v-for="item in paginatedRoster"
                            :key="getRowKey(item)"
                            class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors"
                            :class="selectedKeys.includes(getRowKey(item)) ? 'bg-indigo-50/40 dark:bg-indigo-500/10' : ''"
                        >
                            <td class="px-3 py-3">
                                <input
                                    type="checkbox"
                                    :checked="selectedKeys.includes(getRowKey(item))"
                                    @change="toggleRowSelection(getRowKey(item))"
                                    :aria-label="`Select ${item.employee?.first_name || 'employee'}`"
                                    class="w-4 h-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:bg-slate-800 focus:ring-indigo-500 cursor-pointer"
                                />
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 rounded-full bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center overflow-hidden flex-shrink-0 shadow-2xs">
                                        <img v-if="item.employee?.personnel?.photo_url || item.employee?.avatar" :src="item.employee?.personnel?.photo_url || item.employee?.avatar" alt="" class="w-full h-full object-cover" />
                                        <span v-else class="text-xs font-bold text-slate-500 dark:text-slate-400">{{ (item.employee?.first_name || 'E')[0] }}</span>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-slate-900 dark:text-slate-100">{{ item.employee?.first_name }} {{ item.employee?.last_name || '' }}</div>
                                        <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ item.employee?.employee_code }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 text-xs">{{ item.employee?.department?.name || '—' }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 text-xs">{{ item.shift?.name || 'General' }}</td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <span v-if="item.first_clock_in" class="text-emerald-600 dark:text-emerald-400 font-bold">{{ formatTime(item.first_clock_in) }}</span>
                                <span v-else class="text-slate-500 dark:text-slate-400">—</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <span v-if="item.last_clock_out" class="text-indigo-600 dark:text-indigo-400 font-bold">{{ formatTime(item.last_clock_out) }}</span>
                                <span v-else class="text-slate-500 dark:text-slate-400">—</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <span v-if="item.total_work_hours > 0" class="text-slate-800 dark:text-slate-200 font-semibold">{{ Number(item.total_work_hours).toFixed(1) }}h</span>
                                <span v-else class="text-slate-500 dark:text-slate-400">0.0h</span>
                                <span v-if="item.overtime_hours > 0" class="ml-1 text-[10px] text-amber-600 dark:text-amber-400 font-bold">(+{{ Number(item.overtime_hours).toFixed(1) }} OT)</span>
                            </td>
                            <td class="px-4 py-3">
                                <span :class="getStatusBadgeClass(item.status)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider">
                                    {{ formatStatus(item.status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                                <button type="button" @click="openCalendar(item.employee)" :aria-label="`View calendar for ${item.employee?.first_name || 'employee'}`" title="View Calendar" class="inline-flex items-center gap-1 px-2.5 py-1.5 min-h-[36px] sm:min-h-0 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                                    <Calendar class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                    <span>Calendar</span>
                                </button>
                                <button type="button" @click="openOverrideModal(item)" :aria-label="`Override status for ${item.employee?.first_name || 'employee'}`" title="Override Status" class="inline-flex items-center gap-1 px-2.5 py-1.5 min-h-[36px] sm:min-h-0 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                                    <PenLine class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                    <span>Edit</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination & Visual Progress Bar -->
            <div v-if="sortedRoster.length > 0" class="p-3 border-t border-slate-200 dark:border-slate-800 space-y-2 text-xs text-slate-600 dark:text-slate-400">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        Showing <span class="font-semibold text-slate-800 dark:text-slate-200">{{ pageFrom }}</span> to
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ pageTo }}</span> of
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ sortedRoster.length }}</span> employees
                        <span class="ml-1.5 text-[11px] font-mono text-slate-500 dark:text-slate-400">({{ paginationProgressPercent }}%)</span>
                    </div>
                    <div v-if="totalPages > 1" class="flex items-center gap-1">
                        <button type="button" @click="currentPage = Math.max(1, currentPage - 1)" :disabled="currentPage === 1" class="px-3 py-1.5 min-h-[44px] sm:min-h-0 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-lg border border-slate-200 dark:border-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed">Prev</button>
                        <span class="px-2 font-mono text-slate-700 dark:text-slate-200 font-medium">{{ currentPage }} / {{ totalPages }}</span>
                        <button type="button" @click="currentPage = Math.min(totalPages, currentPage + 1)" :disabled="currentPage === totalPages" class="px-3 py-1.5 min-h-[44px] sm:min-h-0 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-lg border border-slate-200 dark:border-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed">Next</button>
                    </div>
                </div>
                <div
                    class="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden"
                    role="progressbar"
                    :aria-valuenow="paginationProgressPercent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="Roster pagination progress"
                >
                    <div
                        class="h-full bg-indigo-600 dark:bg-indigo-500 rounded-full transition-all duration-300"
                        :style="{ width: `${paginationProgressPercent}%` }"
                    ></div>
                </div>
            </div>
        </div>

        <!-- Modals -->
        <ManualAttendanceEntry :isOpen="showManualModal" @close="showManualModal = false" @saved="attendanceStore.fetchDailyAttendance" />
        <EmployeeAttendanceCalendar :isOpen="showCalendarModal" :employee="selectedEmployee" @close="showCalendarModal = false" />

        <!-- Status Override Modal (ROST-05) -->
        <div
            v-if="showOverrideModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="override-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm"
            @click.self="showOverrideModal = false"
            @keydown.escape="showOverrideModal = false"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-t-2xl sm:rounded-2xl max-w-md w-full max-h-[85vh] overflow-y-auto p-6 shadow-2xl space-y-4 animate-in fade-in zoom-in-95 duration-150">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center space-x-2">
                        <PenLine class="w-4 h-4 text-indigo-600 dark:text-indigo-400" aria-hidden="true" />
                        <h3 id="override-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Override Attendance Status</h3>
                    </div>
                    <button
                        type="button"
                        @click="showOverrideModal = false"
                        aria-label="Close dialog"
                        class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <X class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>

                <div v-if="currentRecord" class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 p-3 rounded-xl text-xs space-y-1">
                    <div class="flex justify-between text-slate-600 dark:text-slate-300">
                        <span>Employee:</span>
                        <span class="font-semibold text-slate-900 dark:text-slate-100">{{ currentRecord.employee?.first_name }} {{ currentRecord.employee?.last_name || '' }} ({{ currentRecord.employee?.employee_code }})</span>
                    </div>
                    <div class="flex justify-between text-slate-600 dark:text-slate-300">
                        <span>Current Status:</span>
                        <span class="font-bold uppercase tracking-wider text-[10px] px-2 py-0.5 rounded-full" :class="getStatusBadgeClass(currentRecord.status)">
                            {{ formatStatus(currentRecord.status) }}
                        </span>
                    </div>
                </div>

                <div class="space-y-3">
                    <div>
                        <label for="override_status" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Status</label>
                        <select
                            id="override_status"
                            v-model="overrideForm.status"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
                        >
                            <option value="present">Present</option>
                            <option value="late">Late</option>
                            <option value="early_out">Early Out</option>
                            <option value="late_and_early_out">Late &amp; Early Out</option>
                            <option value="half_day">Half Day</option>
                            <option value="on_leave">On Leave</option>
                            <option value="holiday">Holiday</option>
                            <option value="weekend">Weekend</option>
                            <option value="rest_day">Rest Day</option>
                            <option value="absent">Absent</option>
                        </select>
                    </div>
                    <div>
                        <label for="override_remarks" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">HR Remarks</label>
                        <textarea
                            id="override_remarks"
                            v-model="overrideForm.remarks"
                            rows="2"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                            placeholder="Reason for override..."
                        ></textarea>
                    </div>
                </div>
                <div class="flex justify-end space-x-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        @click="showOverrideModal = false"
                        class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold transition-colors cursor-pointer"
                    >Cancel</button>
                    <button
                        type="button"
                        @click="saveOverride"
                        :disabled="isSavingOverride"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold transition-colors shadow-xs cursor-pointer flex items-center gap-1.5"
                    >
                        <svg
                            v-if="isSavingOverride"
                            class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                            fill="none"
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>{{ isSavingOverride ? 'Saving...' : 'Save' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted, reactive } from 'vue';
import { ArrowDown, ArrowUp, ArrowUpDown, Calendar, Download, PenLine, RefreshCw, Search, Settings, Users, X } from 'lucide-vue-next';
import { useAttendanceStore } from '../../stores/attendanceStore';
import { useEmployeeStore } from '../../stores/employeeStore';
import ManualAttendanceEntry from './ManualAttendanceEntry.vue';
import EmployeeAttendanceCalendar from './EmployeeAttendanceCalendar.vue';
import SkeletonLoader from '../common/SkeletonLoader.vue';
import EmptyState from '../common/EmptyState.vue';
import notify from '../../utils/notify';

const attendanceStore = useAttendanceStore();
const employeeStore = useEmployeeStore();

const showManualModal = ref(false);
const showCalendarModal = ref(false);
const showOverrideModal = ref(false);
const isSavingOverride = ref(false);
const selectedEmployee = ref(null);
const currentRecord = ref(null);

const sortKey = ref('employee');
const sortDir = ref('asc');
const selectedKeys = ref([]);
const currentPage = ref(1);
const pageSize = 25;

const getRowKey = (item) => String(item.id || item.employee_id);

const hasActiveFilters = computed(() => {
    return Boolean(
        attendanceStore.selectedDepartmentId ||
        attendanceStore.selectedStatus ||
        String(attendanceStore.searchQuery || '').trim()
    );
});

const resetFilters = () => {
    attendanceStore.selectedDepartmentId = '';
    attendanceStore.selectedStatus = '';
    attendanceStore.searchQuery = '';
    currentPage.value = 1;
    selectedKeys.value = [];
    attendanceStore.fetchDailyAttendance();
};

const toggleSort = (key) => {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = key;
        sortDir.value = key === 'total_work_hours' ? 'desc' : 'asc';
    }
    currentPage.value = 1;
};

const getSortIcon = (key) => {
    if (sortKey.value !== key) return ArrowUpDown;
    return sortDir.value === 'asc' ? ArrowUp : ArrowDown;
};

const getAriaSort = (key) => {
    if (sortKey.value !== key) return 'none';
    return sortDir.value === 'asc' ? 'ascending' : 'descending';
};

const sortedRoster = computed(() => {
    const list = [...(attendanceStore.filteredRoster || [])];
    const dir = sortDir.value === 'asc' ? 1 : -1;
    return list.sort((a, b) => {
        switch (sortKey.value) {
            case 'department':
                return String(a.employee?.department?.name || '').localeCompare(String(b.employee?.department?.name || '')) * dir;
            case 'shift':
                return String(a.shift?.name || 'General').localeCompare(String(b.shift?.name || 'General')) * dir;
            case 'first_clock_in':
                return (new Date(a.first_clock_in || 0).getTime() - new Date(b.first_clock_in || 0).getTime()) * dir;
            case 'last_clock_out':
                return (new Date(a.last_clock_out || 0).getTime() - new Date(b.last_clock_out || 0).getTime()) * dir;
            case 'total_work_hours':
                return (Number(a.total_work_hours || 0) - Number(b.total_work_hours || 0)) * dir;
            case 'status':
                return String(a.status || '').localeCompare(String(b.status || '')) * dir;
            default: {
                const nameA = `${a.employee?.first_name || ''} ${a.employee?.last_name || ''}`.trim();
                const nameB = `${b.employee?.first_name || ''} ${b.employee?.last_name || ''}`.trim();
                return nameA.localeCompare(nameB) * dir;
            }
        }
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(sortedRoster.value.length / pageSize)));

const paginatedRoster = computed(() => {
    const start = (currentPage.value - 1) * pageSize;
    return sortedRoster.value.slice(start, start + pageSize);
});

const pageFrom = computed(() => (sortedRoster.value.length === 0 ? 0 : (currentPage.value - 1) * pageSize + 1));
const pageTo = computed(() => Math.min(currentPage.value * pageSize, sortedRoster.value.length));
const paginationProgressPercent = computed(() => {
    if (sortedRoster.value.length === 0) return 0;
    return Math.min(100, Math.round((pageTo.value / sortedRoster.value.length) * 100));
});

watch(() => sortedRoster.value.length, () => {
    if (currentPage.value > totalPages.value) {
        currentPage.value = totalPages.value;
    }
});

const allPageSelected = computed(() => {
    return paginatedRoster.value.length > 0 && paginatedRoster.value.every((item) => selectedKeys.value.includes(getRowKey(item)));
});

const somePageSelected = computed(() => {
    return paginatedRoster.value.some((item) => selectedKeys.value.includes(getRowKey(item))) && !allPageSelected.value;
});

const toggleSelectAll = (event) => {
    const pageKeys = paginatedRoster.value.map(getRowKey);
    if (event.target.checked) {
        selectedKeys.value = Array.from(new Set([...selectedKeys.value, ...pageKeys]));
    } else {
        selectedKeys.value = selectedKeys.value.filter((k) => !pageKeys.includes(k));
    }
};

const toggleRowSelection = (key) => {
    if (selectedKeys.value.includes(key)) {
        selectedKeys.value = selectedKeys.value.filter((k) => k !== key);
    } else {
        selectedKeys.value = [...selectedKeys.value, key];
    }
};

const clearSelection = () => {
    selectedKeys.value = [];
};

const exportSelectedCsv = () => {
    const chosen = sortedRoster.value.filter((item) => selectedKeys.value.includes(getRowKey(item)));
    if (chosen.length === 0) return;
    const headers = ['Employee', 'Code', 'Department', 'Shift', 'First In', 'Last Out', 'Work Hours', 'Status'];
    const rows = chosen.map((item) => [
        `${item.employee?.first_name || ''} ${item.employee?.last_name || ''}`.trim(),
        item.employee?.employee_code || '',
        item.employee?.department?.name || '',
        item.shift?.name || 'General',
        item.first_clock_in ? formatTime(item.first_clock_in) : '',
        item.last_clock_out ? formatTime(item.last_clock_out) : '',
        Number(item.total_work_hours || 0).toFixed(1),
        formatStatus(item.status),
    ]);
    const csv = [headers, ...rows]
        .map((r) => r.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(','))
        .join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `attendance-roster-${attendanceStore.selectedDate || 'export'}.csv`;
    a.click();
    URL.revokeObjectURL(url);
};

const overrideForm = reactive({
    status: 'present',
    remarks: '',
});

const closeOverrideModal = () => {
    showOverrideModal.value = false;
    currentRecord.value = null;
};

const handleGlobalKeydown = (e) => {
    if (e.key === 'Escape' && showOverrideModal.value) {
        closeOverrideModal();
    }
};

onMounted(() => {
    employeeStore.fetchMetadata();
    attendanceStore.fetchDailyAttendance();
    window.addEventListener('keydown', handleGlobalKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleGlobalKeydown);
});

const handleDateChange = () => {
    attendanceStore.fetchDailyAttendance();
};

const handleFinalize = async () => {
    const confirmed = await notify.confirm(
        'Finalize Daily Attendance',
        `Finalize daily attendance records for ${attendanceStore.selectedDate}?`,
        'Yes, Finalize'
    );
    if (confirmed) {
        await attendanceStore.triggerDailyFinalizer();
    }
};
const finalizeAttendance = handleFinalize;

const openCalendar = (employee) => {
    selectedEmployee.value = employee;
    showCalendarModal.value = true;
};

const openOverrideModal = (record) => {
    currentRecord.value = record;
    overrideForm.status = record.status || 'present';
    overrideForm.remarks = record.remarks || '';
    showOverrideModal.value = true;
};

const saveOverride = async () => {
    if (!currentRecord.value?.id) return;
    isSavingOverride.value = true;
    try {
        await attendanceStore.overrideStatus(currentRecord.value.id, overrideForm);
        closeOverrideModal();
    } catch {
        // error handled by store/notify
    } finally {
        isSavingOverride.value = false;
    }
};

const formatTime = (ts) => {
    if (!ts) return '';
    try {
        const d = new Date(ts);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {
        return ts;
    }
};

const formatStatus = (s) => (s || 'absent').replace(/_/g, ' ');

const getStatusBadgeClass = (status) => {
    switch (status) {
        case 'present': return 'bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300';
        case 'late': case 'late_and_early_out': return 'bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300';
        case 'absent': return 'bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300';
        case 'on_leave': return 'bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-indigo-700 dark:text-indigo-300';
        case 'half_day': case 'early_out': return 'bg-sky-50 dark:bg-sky-500/15 border border-sky-200 dark:border-sky-500/30 text-sky-700 dark:text-sky-300';
        default: return 'bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300';
    }
};
</script>
