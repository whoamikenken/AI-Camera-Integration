<template>
  <div class="space-y-6">
    <!-- Top Action Bar & Metrics -->
    <div class="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 tracking-tight">Workforce Directory</h2>
          <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 whitespace-nowrap">
            {{ store.totalCount }} Total Employees
          </span>
        </div>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
          Manage employee records, organizational roles, assigned shifts, and camera facial recognition links.
        </p>
      </div>

      <div class="flex flex-wrap lg:flex-nowrap items-center justify-start lg:justify-end gap-2 w-full lg:w-auto shrink-0">
        <!-- View Toggle (Table vs Grid) -->
        <div class="inline-flex items-center bg-slate-100 dark:bg-slate-800/90 p-1 rounded-xl border border-slate-200 dark:border-slate-700 shrink-0" role="group" aria-label="View layout switcher">
          <button
            type="button"
            @click="store.setViewMode('table')"
            :aria-pressed="store.viewMode === 'table'"
            class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all cursor-pointer whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            :class="store.viewMode === 'table'
              ? 'bg-white dark:bg-indigo-600 text-indigo-700 dark:text-white border border-slate-200/80 dark:border-indigo-500 shadow-xs'
              : 'border border-transparent text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
            title="Table View"
          >
            📋 Table
          </button>
          <button
            type="button"
            @click="store.setViewMode('grid')"
            :aria-pressed="store.viewMode === 'grid'"
            class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all cursor-pointer whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            :class="store.viewMode === 'grid'
              ? 'bg-white dark:bg-indigo-600 text-indigo-700 dark:text-white border border-slate-200/80 dark:border-indigo-500 shadow-xs'
              : 'border border-transparent text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
            title="Grid Cards"
          >
            🔲 Grid
          </button>
        </div>

        <!-- Export CSV -->
        <button
          type="button"
          @click="store.exportCsv"
          class="px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer shadow-xs inline-flex items-center gap-1.5 whitespace-nowrap shrink-0"
        >
          <span aria-hidden="true">📥</span> Export CSV
        </button>

        <!-- Import CSV -->
        <button
          type="button"
          @click="openImportModal"
          class="px-3 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer shadow-xs inline-flex items-center gap-1.5 whitespace-nowrap shrink-0"
        >
          <span aria-hidden="true">📤</span> Import
        </button>

        <!-- Enroll New Employee -->
        <button
          type="button"
          data-testid="btn-add-employee"
          @click="openCreateModal"
          class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 rounded-xl shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5 whitespace-nowrap shrink-0"
        >
          <Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Enroll Employee
        </button>
      </div>
    </div>

    <!-- Live Filters Row -->
    <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs space-y-3">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <!-- Search Box -->
        <div class="relative lg:col-span-1">
          <input
            v-model="searchQuery"
            type="text"
            aria-label="Search workforce by name, employee code, or email"
            placeholder="Search name, code, email..."
            class="w-full pl-8 pr-3 py-2 text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            @input="handleSearch"
          />
          <span class="absolute left-2.5 top-2.5 text-xs text-slate-400 dark:text-slate-500 pointer-events-none">🔍</span>
        </div>

        <!-- Department Filter -->
        <div>
          <select
            :value="store.filters.department_id"
            @change="store.setFilter('department_id', $event.target.value)"
            aria-label="Filter by department"
            class="w-full px-3 py-2 text-xs border border-slate-200 dark:border-slate-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"
          >
            <option value="">All Departments</option>
            <option v-for="dept in store.departments" :key="dept.id" :value="dept.id">
              {{ dept.name }}
            </option>
          </select>
        </div>

        <!-- Designation Filter -->
        <div>
          <select
            :value="store.filters.designation_id"
            @change="store.setFilter('designation_id', $event.target.value)"
            aria-label="Filter by designation"
            class="w-full px-3 py-2 text-xs border border-slate-200 dark:border-slate-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"
          >
            <option value="">All Roles / Designations</option>
            <option v-for="desig in store.designations" :key="desig.id" :value="desig.id">
              {{ desig.name }}
            </option>
          </select>
        </div>

        <!-- Status Filter -->
        <div>
          <select
            :value="store.filters.employment_status"
            @change="store.setFilter('employment_status', $event.target.value)"
            aria-label="Filter by employment status"
            class="w-full px-3 py-2 text-xs border border-slate-200 dark:border-slate-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"
          >
            <option value="">All Employment Statuses</option>
            <option value="active">Active (Whitelisted)</option>
            <option value="probation">Probation</option>
            <option value="suspended">Suspended (Blacklisted)</option>
            <option value="terminated">Terminated</option>
            <option value="resigned">Resigned</option>
          </select>
        </div>

        <!-- Employment Type -->
        <div>
          <select
            :value="store.filters.employment_type"
            @change="store.setFilter('employment_type', $event.target.value)"
            aria-label="Filter by work type"
            class="w-full px-3 py-2 text-xs border border-slate-200 dark:border-slate-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"
          >
            <option value="">All Work Types</option>
            <option value="full-time">Full-Time</option>
            <option value="part-time">Part-Time</option>
            <option value="contract">Contract</option>
            <option value="intern">Intern</option>
            <option value="temporary">Temporary</option>
          </select>
        </div>
      </div>

      <!-- Reset Filter Pill Bar -->
      <div v-if="store.hasActiveFilters" class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-xs">
        <span class="text-slate-500 dark:text-slate-400">Filtered view active</span>
        <button
          type="button"
          @click="resetAllFilters"
          class="text-indigo-600 dark:text-indigo-400 font-semibold hover:text-indigo-800 dark:hover:text-indigo-300 cursor-pointer"
        >
          Reset All Filters ✕
        </button>
      </div>
    </div>

    <!-- Loading Skeletons (EMP-07) -->
    <div v-if="store.loading" role="status" aria-label="Loading workforce directory">
      <span class="sr-only">Loading workforce directory...</span>

      <!-- Mode 1: Table Skeleton (5 animated rows matching column geometry) -->
      <div v-if="store.viewMode === 'table'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs" aria-hidden="true">
            <thead class="bg-slate-50/80 dark:bg-slate-800/70 border-b border-slate-200/80 dark:border-slate-800 text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
              <tr>
                <th scope="col" class="px-5 py-3.5">Employee</th>
                <th scope="col" class="px-4 py-3.5">Code</th>
                <th scope="col" class="px-4 py-3.5">Department &amp; Role</th>
                <th scope="col" class="px-4 py-3.5">Shift Schedule</th>
                <th scope="col" class="px-4 py-3.5">Status</th>
                <th scope="col" class="px-4 py-3.5">Camera Face Biometrics</th>
                <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="i in 5" :key="`skel-emp-${i}`" class="animate-pulse motion-reduce:animate-none">
                <td class="px-5 py-3.5">
                  <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                    <div class="space-y-1.5">
                      <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-28"></div>
                      <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-20"></div>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3.5">
                  <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-16"></div>
                </td>
                <td class="px-4 py-3.5">
                  <div class="space-y-1.5">
                    <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-24"></div>
                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-16"></div>
                  </div>
                </td>
                <td class="px-4 py-3.5">
                  <div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-lg w-24"></div>
                </td>
                <td class="px-4 py-3.5">
                  <div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-16"></div>
                </td>
                <td class="px-4 py-3.5">
                  <div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-24"></div>
                </td>
                <td class="px-5 py-3.5 text-right">
                  <div class="inline-flex items-center gap-1 justify-end">
                    <div class="w-7 h-7 bg-slate-200 dark:bg-slate-700 rounded-lg"></div>
                    <div class="w-7 h-7 bg-slate-200 dark:bg-slate-700 rounded-lg"></div>
                    <div class="w-7 h-7 bg-slate-200 dark:bg-slate-700 rounded-lg"></div>
                    <div class="w-7 h-7 bg-slate-200 dark:bg-slate-700 rounded-lg"></div>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Mode 2: Grid Skeleton (6 animated cards matching card geometry) -->
      <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" aria-hidden="true">
        <div
          v-for="i in 6"
          :key="`skel-card-${i}`"
          class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col justify-between animate-pulse motion-reduce:animate-none"
        >
          <div class="flex items-start gap-4">
            <div class="w-14 h-14 rounded-2xl bg-slate-200 dark:bg-slate-700 shrink-0"></div>
            <div class="flex-1 min-w-0 space-y-2">
              <div class="flex items-center justify-between gap-2">
                <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div>
                <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded-full w-14 shrink-0"></div>
              </div>
              <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-16"></div>
              <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-32"></div>
            </div>
          </div>
          <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-20"></div>
            <div class="flex items-center gap-1">
              <div class="h-6 w-12 bg-slate-200 dark:bg-slate-700 rounded-lg"></div>
              <div class="h-6 w-12 bg-slate-200 dark:bg-slate-700 rounded-lg"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Empty State -->
    <div v-else-if="store.employees.length === 0" class="bg-white dark:bg-slate-900 rounded-2xl p-10 text-center border border-slate-200 dark:border-slate-800 shadow-xs space-y-4">
      <div class="text-4xl" aria-hidden="true">👥</div>
      <div>
        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">No Employees Found</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
          {{ store.hasActiveFilters
            ? 'No employees match the applied filter criteria. Try resetting your filters or searching by a different keyword.'
            : 'No HR employee records have been linked or registered in the Workforce Directory yet.' }}
        </p>
      </div>

      <div
        v-if="!store.hasActiveFilters"
        class="max-w-xl mx-auto text-left rounded-xl bg-indigo-50/70 dark:bg-indigo-500/10 border border-indigo-200/80 dark:border-indigo-500/30 p-4 text-xs text-slate-700 dark:text-slate-300 space-y-1.5"
      >
        <div class="font-bold text-indigo-800 dark:text-indigo-300">
          How Personnel &amp; Faces link to Employee Directory
        </div>
        <p class="leading-relaxed text-slate-600 dark:text-slate-300">
          Biometric profiles in <strong>Personnel &amp; Faces</strong> store facial templates pushed to edge cameras for access control.
          Enrolling or linking them here as <strong>Employees</strong> attaches HR departments, shift schedules, leave quotas, and payroll profiles so camera scans automatically generate attendance records.
        </p>
        <p class="text-[11px] text-slate-500 dark:text-slate-400">
          Tip: You can click <strong>Enroll Employee</strong> below, bulk-import a CSV, or promote existing camera profiles directly from <strong>Personnel &amp; Faces</strong>.
        </p>
      </div>

      <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
        <button
          v-if="store.hasActiveFilters"
          type="button"
          @click="resetAllFilters"
          class="px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xs transition-colors cursor-pointer"
        >
          Reset Filters
        </button>
        <button
          type="button"
          @click="openCreateModal"
          class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 rounded-xl shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5"
        >
          <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>Enroll First Employee</span>
        </button>
      </div>
    </div>

    <!-- Content: Mode 1 - High Density Table View -->
    <div v-else-if="store.viewMode === 'table'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50/80 dark:bg-slate-800/70 border-b border-slate-200/80 dark:border-slate-800 text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
            <tr>
              <th scope="col" class="px-5 py-3.5">Employee</th>
              <th scope="col" class="px-4 py-3.5">Code</th>
              <th scope="col" class="px-4 py-3.5">Department &amp; Role</th>
              <th scope="col" class="px-4 py-3.5">Shift Schedule</th>
              <th scope="col" class="px-4 py-3.5">Status</th>
              <th scope="col" class="px-4 py-3.5">Camera Face Biometrics</th>
              <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr
              v-for="emp in store.employees"
              :key="emp.id"
              class="hover:bg-slate-50/60 dark:hover:bg-slate-800/80 transition-colors"
            >
              <!-- Name & Avatar -->
              <td class="px-5 py-3.5">
                <div class="flex items-center gap-3">
                  <div class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden flex items-center justify-center shrink-0">
                    <img
                      v-if="emp.avatar || emp.personnel?.photo_base64"
                      :src="emp.avatar || emp.personnel?.photo_base64"
                      alt="Avatar"
                      class="w-full h-full object-cover"
                    />
                    <span v-else class="text-xs font-bold text-slate-500 dark:text-slate-400">
                      {{ emp.first_name[0] }}{{ emp.last_name ? emp.last_name[0] : '' }}
                    </span>
                  </div>
                  <div>
                    <div class="font-bold text-slate-900 dark:text-slate-100 leading-tight">
                      {{ emp.first_name }} {{ emp.last_name }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate max-w-[180px]">
                      {{ emp.work_email || emp.phone || 'No contact' }}
                    </div>
                  </div>
                </div>
              </td>

              <!-- Employee Code -->
              <td class="px-4 py-3.5 font-mono text-[11px] font-bold text-slate-700 dark:text-slate-300">
                {{ emp.employee_code }}
              </td>

              <!-- Dept & Role -->
              <td class="px-4 py-3.5">
                <div class="font-medium text-slate-900 dark:text-slate-100">{{ emp.department?.name || '—' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ emp.designation?.name || 'Staff' }}</div>
              </td>

              <!-- Shift Schedule -->
              <td class="px-4 py-3.5">
                <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200">
                  <span class="w-2 h-2 rounded-full" :style="{ backgroundColor: emp.shift?.color || '#3B82F6' }"></span>
                  <span>{{ emp.shift?.name || 'Standard Day' }}</span>
                </div>
              </td>

              <!-- Status -->
              <td class="px-4 py-3.5">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border"
                  :class="statusPillClass(emp.employment_status)"
                >
                  {{ emp.employment_status || 'active' }}
                </span>
              </td>

              <!-- Face Biometric Link -->
              <td class="px-4 py-3.5">
                <span
                  v-if="emp.personnel_id && emp.personnel?.revoked_at"
                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30"
                  :title="emp.personnel?.revocation_reason || 'Biometric Access Revoked'"
                >
                  <span>Revoked (#{{ emp.personnel?.customize_id }})</span>
                </span>
                <span
                  v-else-if="emp.personnel_id"
                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30"
                  title="Biometric Face Enrolled & Synced"
                >
                  <span>📷 Linked (#{{ emp.personnel?.customize_id }})</span>
                </span>
                <span
                  v-else
                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30"
                  title="No Face Photo Enrolled"
                >
                  <span>⚠️ No Face</span>
                </span>
              </td>

              <!-- Row Actions -->
              <td class="px-5 py-3.5 text-right">
                <div class="inline-flex items-center gap-1">
                  <button
                    @click="viewProfile(emp)"
                    :aria-label="`View full profile of ${emp.first_name} ${emp.last_name || ''}`"
                    class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    title="View Full Profile"
                  >
                    <span aria-hidden="true">👁️</span>
                  </button>
                  <button
                    @click="editEmployee(emp)"
                    :aria-label="`Edit employee ${emp.first_name} ${emp.last_name || ''}`"
                    class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    title="Edit Record"
                  >
                    <span aria-hidden="true">✏️</span>
                  </button>
                  <button
                    @click="openAssignShiftModal(emp)"
                    :aria-label="`Assign shift schedule for ${emp.first_name} ${emp.last_name || ''}`"
                    class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    title="Assign Shift"
                  >
                    <span aria-hidden="true">⏱️</span>
                  </button>
                  <button
                    v-if="isOffboarded(emp)"
                    type="button"
                    @click="confirmRehire(emp)"
                    :disabled="store.rehiring"
                    :aria-label="`Rehire ${emp.first_name} ${emp.last_name || ''}`"
                    class="p-1.5 text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-500/15 disabled:opacity-40 disabled:cursor-not-allowed rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    title="Rehire Employee"
                  >
                    <UserCheck class="w-4 h-4" aria-hidden="true" />
                  </button>
                  <button
                    v-else
                    type="button"
                    @click="openOffboardModal(emp)"
                    :disabled="store.offboarding"
                    :aria-label="`Offboard ${emp.first_name} ${emp.last_name || ''}`"
                    class="p-1.5 text-amber-600 dark:text-amber-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 disabled:opacity-40 disabled:cursor-not-allowed rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
                    title="Offboard & Revoke Access"
                  >
                    <UserMinus class="w-4 h-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    @click="confirmDelete(emp)"
                    :disabled="store.deleting"
                    :aria-label="`Delete record for ${emp.first_name} ${emp.last_name || ''}`"
                    class="p-1.5 text-slate-400 dark:text-slate-500 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 disabled:opacity-40 disabled:cursor-not-allowed rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
                    title="Archive / Soft Delete"
                  >
                    <span aria-hidden="true">🗑️</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination Footer -->
      <div class="px-5 py-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
        <div>
          Showing page <span class="font-bold text-slate-800 dark:text-slate-200">{{ store.pagination.current_page }}</span> of
          <span class="font-bold text-slate-800 dark:text-slate-200">{{ store.pagination.last_page }}</span>
          ({{ store.pagination.total }} records)
        </div>
        <div class="flex items-center gap-1.5">
          <button
            :disabled="store.pagination.current_page <= 1"
            @click="store.fetchEmployees(store.pagination.current_page - 1)"
            class="px-3 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 rounded-lg cursor-pointer transition-colors shadow-xs"
          >
            Previous
          </button>
          <button
            :disabled="store.pagination.current_page >= store.pagination.last_page"
            @click="store.fetchEmployees(store.pagination.current_page + 1)"
            class="px-3 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 rounded-lg cursor-pointer transition-colors shadow-xs"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- Content: Mode 2 - Modern Card Grid View -->
    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <div
        v-for="emp in store.employees"
        :key="emp.id"
        class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs hover:shadow-md transition-all flex flex-col justify-between"
      >
        <div class="flex items-start gap-4">
          <div class="w-14 h-14 rounded-2xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden flex items-center justify-center shrink-0">
            <img
              v-if="emp.avatar || emp.personnel?.photo_base64"
              :src="emp.avatar || emp.personnel?.photo_base64"
              alt="Avatar"
              class="w-full h-full object-cover"
            />
            <span v-else class="text-xl text-slate-400 dark:text-slate-500">👤</span>
          </div>

          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2">
              <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">
                {{ emp.first_name }} {{ emp.last_name }}
              </h4>
              <span
                class="px-2 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wider border shrink-0"
                :class="statusPillClass(emp.employment_status)"
              >
                {{ emp.employment_status || 'active' }}
              </span>
            </div>

            <div class="text-[11px] font-mono text-indigo-600 dark:text-indigo-400 font-semibold mt-0.5">
              {{ emp.employee_code }}
            </div>
            <div class="text-xs text-slate-600 dark:text-slate-400 mt-1 truncate">
              {{ emp.designation?.name || 'Staff' }} &bull; {{ emp.department?.name || 'Unassigned' }}
            </div>
          </div>
        </div>

        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs">
          <div class="flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full" :style="{ backgroundColor: emp.shift?.color || '#3B82F6' }"></span>
            <span class="text-[11px] text-slate-600 dark:text-slate-300">{{ emp.shift?.name || 'Standard Day' }}</span>
          </div>

          <div class="flex items-center gap-1">
            <button
              @click="viewProfile(emp)"
              :aria-label="`View profile of ${emp.first_name} ${emp.last_name || ''}`"
              class="px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:text-slate-200 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              Profile
            </button>
            <button
              @click="editEmployee(emp)"
              :aria-label="`Edit record for ${emp.first_name} ${emp.last_name || ''}`"
              class="px-2.5 py-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              Edit
            </button>
            <button
              v-if="isOffboarded(emp)"
              type="button"
              @click="confirmRehire(emp)"
              :disabled="store.rehiring"
              :aria-label="`Rehire ${emp.first_name} ${emp.last_name || ''}`"
              class="px-2.5 py-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 hover:bg-emerald-100 dark:hover:bg-emerald-500/25 disabled:opacity-40 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500"
            >
              Rehire
            </button>
            <button
              v-else
              type="button"
              @click="openOffboardModal(emp)"
              :disabled="store.offboarding"
              :aria-label="`Offboard ${emp.first_name} ${emp.last_name || ''}`"
              class="px-2.5 py-1 text-[11px] font-semibold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 disabled:opacity-40 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
            >
              Offboard
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modals -->
    <!-- 1. Profile Modal -->
    <EmployeeProfileModal
      :show="showProfileModal"
      :employee="selectedEmployee"
      @close="showProfileModal = false"
      @edit="editFromProfile"
      @assign-shift="openAssignShiftModal"
    />

    <!-- 2. Form Modal (Create / Edit) -->
    <EmployeeFormModal
      :show="showFormModal"
      :employee="selectedEmployee"
      @close="showFormModal = false"
      @saved="handleSaved"
    />

    <!-- 2B. Offboarding & Biometric Revocation Modal -->
    <EmployeeOffboardingModal
      :show="showOffboardModal"
      :employee="selectedEmployee"
      @close="closeOffboardModal"
      @offboarded="handleOffboarded"
    />

    <!-- 3. Assign Shift Modal (EMP-08) -->
    <div
      v-if="showShiftModal && selectedEmployee"
      ref="shiftModalRef"
      role="dialog"
      aria-modal="true"
      tabindex="-1"
      aria-labelledby="assign-shift-modal-title"
      @click.self="closeShiftModal"
      @keydown.escape="closeShiftModal"
      class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
          <h3 id="assign-shift-modal-title" class="text-sm font-bold text-slate-900 dark:text-slate-100">
            Assign Shift Schedule: {{ selectedEmployee.first_name }} {{ selectedEmployee.last_name || '' }}
          </h3>
          <button
            type="button"
            @click="closeShiftModal"
            aria-label="Close dialog"
            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >
            ✕
          </button>
        </div>

        <div class="space-y-3 text-xs">
          <div>
            <label for="assign_shift_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Target Shift</label>
            <select
              id="assign_shift_id"
              ref="shiftSelectRef"
              v-model="shiftForm.shift_id"
              class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"
            >
              <option v-for="s in store.shifts" :key="s.id" :value="s.id">
                {{ s.name }} ({{ s.shift_start }} - {{ s.shift_end }})
              </option>
            </select>
          </div>

          <div>
            <label for="assign_effective_from" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Effective From</label>
            <input
              id="assign_effective_from"
              v-model="shiftForm.effective_from"
              type="date"
              class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
          </div>

          <div>
            <label for="assign_effective_to" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Effective To (Optional)</label>
            <input
              id="assign_effective_to"
              v-model="shiftForm.effective_to"
              type="date"
              placeholder="Indefinite"
              class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
          <button
            type="button"
            @click="closeShiftModal"
            class="px-3 py-1.5 text-xs text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg cursor-pointer"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="isSubmittingShift || !shiftForm.shift_id || !shiftForm.effective_from"
            @click="submitAssignShift"
            class="px-4 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 rounded-lg cursor-pointer shadow-xs inline-flex items-center gap-1.5"
          >
            <svg
              v-if="isSubmittingShift"
              class="animate-spin h-3 w-3 text-white motion-reduce:animate-none"
              fill="none"
              viewBox="0 0 24 24"
              aria-hidden="true"
            >
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span>{{ isSubmittingShift ? 'Applying...' : 'Apply Shift' }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- 4. CSV Import Modal (EMP-08) -->
    <div
      v-if="showImportModal"
      ref="importModalRef"
      role="dialog"
      aria-modal="true"
      tabindex="-1"
      aria-labelledby="csv-import-modal-title"
      aria-describedby="csv-import-modal-desc"
      @click.self="closeImportModal"
      @keydown.escape="closeImportModal"
      class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
          <h3 id="csv-import-modal-title" class="text-sm font-bold text-slate-900 dark:text-slate-100">
            Bulk Import Employees from CSV
          </h3>
          <button
            type="button"
            @click="closeImportModal"
            aria-label="Close dialog"
            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >
            ✕
          </button>
        </div>

        <p id="csv-import-modal-desc" class="text-xs text-slate-500 dark:text-slate-400">
          Upload a CSV file containing workforce headers: <code>employee_code</code>, <code>first_name</code>, <code>last_name</code>, <code>work_email</code>.
        </p>

        <div>
          <label for="csv_import_file" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1 text-xs">
            Select CSV File
          </label>
          <input
            id="csv_import_file"
            ref="fileInputRef"
            type="file"
            accept=".csv,.txt"
            aria-describedby="csv-import-modal-desc"
            @change="importFile = $event.target.files?.[0]"
            class="block w-full text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 dark:file:bg-indigo-500/15 file:text-indigo-700 dark:file:text-indigo-300 hover:file:bg-indigo-100 dark:hover:file:bg-indigo-500/25 cursor-pointer"
          />
        </div>

        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
          <button
            type="button"
            @click="closeImportModal"
            class="px-3 py-1.5 text-xs text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg cursor-pointer"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="!importFile || isImporting"
            @click="submitImport"
            class="px-4 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 rounded-lg cursor-pointer shadow-xs inline-flex items-center gap-1.5"
          >
            <svg
              v-if="isImporting"
              class="animate-spin h-3 w-3 text-white motion-reduce:animate-none"
              fill="none"
              viewBox="0 0 24 24"
              aria-hidden="true"
            >
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span>{{ isImporting ? 'Importing...' : 'Upload & Import' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, onUnmounted, nextTick } from 'vue';
import { Plus, UserMinus, UserCheck } from 'lucide-vue-next';
import { useEmployeeStore } from '../../stores/employeeStore';
import EmployeeProfileModal from './EmployeeProfileModal.vue';
import EmployeeFormModal from './EmployeeFormModal.vue';
import EmployeeOffboardingModal from './EmployeeOffboardingModal.vue';
import notify from '../../utils/notify';

const store = useEmployeeStore();

const searchQuery = ref('');
let searchDebounce = null;

const showProfileModal = ref(false);
const showFormModal = ref(false);
const showOffboardModal = ref(false);
const showShiftModal = ref(false);
const showImportModal = ref(false);

const selectedEmployee = ref(null);
const importFile = ref(null);

// Focus and submission management references
const shiftModalRef = ref(null);
const shiftSelectRef = ref(null);
const importModalRef = ref(null);
const fileInputRef = ref(null);
let lastFocusedElement = null;

const isSubmittingShift = ref(false);
const isImporting = ref(false);

const shiftForm = reactive({
  shift_id: '',
  effective_from: new Date().toISOString().slice(0, 10),
  effective_to: '',
});

function handleGlobalKeydown(e) {
  if (e.key === 'Escape') {
    if (showShiftModal.value) {
      closeShiftModal();
    } else if (showImportModal.value) {
      closeImportModal();
    }
  }
}

onMounted(async () => {
  window.addEventListener('keydown', handleGlobalKeydown);
  await store.fetchMetadata();
  await store.fetchEmployees(1);
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleGlobalKeydown);
});

function handleSearch() {
  clearTimeout(searchDebounce);
  searchDebounce = setTimeout(() => {
    store.setFilter('search', searchQuery.value);
  }, 300);
}

function resetAllFilters() {
  searchQuery.value = '';
  store.resetFilters();
}

function openCreateModal() {
  selectedEmployee.value = null;
  showFormModal.value = true;
}

function editEmployee(emp) {
  selectedEmployee.value = emp;
  showFormModal.value = true;
}

function viewProfile(emp) {
  selectedEmployee.value = emp;
  showProfileModal.value = true;
}

function editFromProfile(emp) {
  showProfileModal.value = false;
  editEmployee(emp);
}

function openAssignShiftModal(emp) {
  lastFocusedElement = document.activeElement;
  selectedEmployee.value = emp;
  shiftForm.shift_id = emp.shift_id || (store.shifts[0]?.id ?? '');
  shiftForm.effective_from = new Date().toISOString().slice(0, 10);
  shiftForm.effective_to = '';
  showShiftModal.value = true;
  nextTick(() => {
    shiftSelectRef.value?.focus();
  });
}

function closeShiftModal() {
  showShiftModal.value = false;
  nextTick(() => {
    if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
      lastFocusedElement.focus();
    }
  });
}

async function submitAssignShift() {
  if (!shiftForm.shift_id || !shiftForm.effective_from || isSubmittingShift.value) return;
  isSubmittingShift.value = true;
  try {
    await store.assignShift(selectedEmployee.value.id, shiftForm);
    closeShiftModal();
  } catch (err) {
    console.error('Assign shift error:', err);
  } finally {
    isSubmittingShift.value = false;
  }
}

function openImportModal() {
  lastFocusedElement = document.activeElement;
  showImportModal.value = true;
  nextTick(() => {
    fileInputRef.value?.focus();
  });
}

function closeImportModal() {
  showImportModal.value = false;
  importFile.value = null;
  nextTick(() => {
    if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
      lastFocusedElement.focus();
    }
  });
}

async function submitImport() {
  if (!importFile.value || isImporting.value) return;
  isImporting.value = true;
  try {
    await store.importCsv(importFile.value);
    closeImportModal();
  } catch (err) {
    console.error('CSV import error:', err);
  } finally {
    isImporting.value = false;
  }
}

async function confirmDelete(emp) {
  if (store.deleting) return;
  const confirmed = await notify.confirm(
    'Delete Employee Record',
    `Are you sure you want to delete ${emp.first_name} ${emp.last_name || ''}? This will revoke camera biometric access.`,
    'Yes, Delete',
    'Cancel',
    true
  );
  if (confirmed) {
    try {
      await store.deleteEmployee(emp.id);
    } catch (err) {
      console.error('Failed to delete employee:', err);
    }
  }
}

function handleSaved() {
  // Handled inside store
}

function isOffboarded(emp) {
  return ['terminated', 'resigned', 'suspended'].includes(emp.employment_status) || Boolean(emp.personnel?.revoked_at);
}

function openOffboardModal(emp) {
  lastFocusedElement = document.activeElement;
  selectedEmployee.value = emp;
  showOffboardModal.value = true;
}

function closeOffboardModal() {
  showOffboardModal.value = false;
  nextTick(() => {
    if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
      lastFocusedElement.focus();
    }
  });
}

function handleOffboarded() {
  // Store refreshes directory automatically
}

async function confirmRehire(emp) {
  if (store.rehiring) return;
  const confirmed = await notify.confirm(
    'Rehire Employee',
    `Restore ${emp.first_name} ${emp.last_name || ''} to active status, reactivate their account, and re-provision camera biometrics?`,
    'Yes, Rehire',
    'Cancel',
    false
  );
  if (confirmed) {
    try {
      await store.rehireEmployee(emp.id);
    } catch (err) {
      console.error('Failed to rehire employee:', err);
    }
  }
}

function statusPillClass(status) {
  switch (status) {
    case 'active':
      return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30';
    case 'probation':
      return 'bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-200 dark:border-blue-500/30';
    case 'suspended':
      return 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30';
    case 'terminated':
    case 'resigned':
      return 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30';
    default:
      return 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700';
  }
}
</script>
