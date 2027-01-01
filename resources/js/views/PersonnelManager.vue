<template>
  <div class="space-y-6">
    <!-- Header with Action Buttons -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">Personnel & Face Library</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Manage whitelisted employees, blacklisted individuals, schedules, and biometric templates</p>
      </div>

      <div class="flex items-center gap-3">
        <button 
          data-testid="btn-add-personnel"
          @click="openCreateModal"
          class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer"
        >
          <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>Enroll New Person</span>
        </button>
      </div>
    </div>

    <!-- Biometric vs HR Employee Directory Guidance Banner -->
    <div class="bg-indigo-50/70 dark:bg-indigo-500/10 border border-indigo-200/80 dark:border-indigo-500/30 rounded-xl px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
      <div class="flex items-start gap-2.5 text-indigo-950 dark:text-indigo-200">
        <Info class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" aria-hidden="true" />
        <p class="leading-relaxed">
          <strong class="font-semibold">Biometric Face Library vs. HR Employee Directory:</strong>
          Records here sync face credentials to edge cameras for access control. Link a person to the <strong>Employee Directory</strong> (individually or via bulk selection) to enable attendance, schedules, leave, and payroll tracking using their Custom ID.
        </p>
      </div>
      <button
        v-if="unlinkedOnPageCount > 0"
        type="button"
        @click="selectAllUnlinkedOnPage"
        class="shrink-0 px-3 py-1.5 bg-white dark:bg-slate-800 hover:bg-indigo-100/70 dark:hover:bg-slate-700 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/40 rounded-lg text-xs font-semibold transition-colors cursor-pointer inline-flex items-center gap-1.5 shadow-2xs"
        title="Select all personnel on this page who are not yet linked to the HR Employee Directory"
      >
        <Briefcase class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
        <span>Select Unlinked ({{ unlinkedOnPageCount }})</span>
      </button>
    </div>

    <!-- Filter & Search Bar -->
    <div class="flex flex-col sm:flex-row items-center gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-3 rounded-xl shadow-xs">
      <div class="relative flex-1 w-full">
        <input 
          v-model="search" 
          @input="fetchPersonnel(1)"
          type="text" 
          aria-label="Search personnel by name, ID number, phone, or custom ID"
          placeholder="Search by name, ID number, phone, or custom ID..."
          class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-9 pr-4 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
        />
        <Search class="w-3.5 h-3.5 absolute left-3 top-2.5 text-slate-400 dark:text-slate-500 pointer-events-none" aria-hidden="true" />
      </div>

      <select v-model="personTypeFilter" @change="fetchPersonnel(1)" aria-label="Filter personnel by category" class="w-full sm:w-44 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
        <option value="">All Categories</option>
        <option value="0">Whitelist (Allow)</option>
        <option value="1">Blacklist (Block)</option>
      </select>

      <select v-model="validityFilter" @change="fetchPersonnel(1)" aria-label="Filter personnel by validity schedule" class="w-full sm:w-44 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
        <option value="">All Validity</option>
        <option value="0">Permanent</option>
        <option value="1">Temporary Schedule</option>
      </select>
    </div>

    <!-- Floating Personnel Batch Action Toolbar -->
    <transition name="fade">
      <div 
        v-if="selectedPersonnelCount > 0"
        role="region"
        aria-label="Personnel batch actions toolbar"
        class="sticky top-4 z-40 bg-slate-900 dark:bg-slate-800 text-white p-3.5 rounded-2xl shadow-xl border border-slate-800 dark:border-slate-700 flex flex-col sm:flex-row items-center justify-between gap-3"
      >
        <div class="flex items-center gap-3">
          <div class="flex items-center gap-2">
            <span class="w-6 h-6 rounded-full bg-indigo-500/20 text-indigo-400 flex items-center justify-center text-xs font-bold font-mono">
              {{ selectedPersonnelCount }}
            </span>
            <span class="text-xs font-semibold text-slate-200">
              {{ selectedPersonnelCount === 1 ? '1 person selected' : `${selectedPersonnelCount} personnel selected` }}
            </span>
          </div>
          <span class="text-slate-600 dark:text-slate-500 text-xs hidden sm:inline">|</span>
          <span class="text-[11px] text-slate-400 hidden sm:inline">Bulk Personnel Operations</span>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-end">
          <!-- Bulk Link to HR Employee Directory -->
          <button
            v-if="unlinkedSelectedCount > 0"
            @click="executeBulkConvertToEmployee"
            :disabled="bulkActionLoading"
            class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
            aria-label="Add selected personnel to HR Employee Directory"
          >
            <Briefcase class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>Link to Employee Directory ({{ unlinkedSelectedCount }})</span>
          </button>

          <!-- Sync to Cameras -->
          <button 
            @click="executeBulkSyncPersonnel" 
            :disabled="bulkActionLoading"
            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
            aria-label="Sync selected personnel to edge cameras"
          >
            <Zap class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>Sync to Cameras ({{ selectedPersonnelCount }})</span>
          </button>

          <!-- Delete Selected -->
          <button 
            @click="confirmBulkDeletePersonnel" 
            :disabled="bulkActionLoading"
            class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
            aria-label="Delete selected personnel records"
          >
            <Trash2 class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>Delete Selected ({{ selectedPersonnelCount }})</span>
          </button>

          <!-- Clear Selection -->
          <button 
            @click="clearPersonnelSelection"
            class="px-2.5 py-1.5 bg-slate-800 dark:bg-slate-700 hover:bg-slate-700 dark:hover:bg-slate-600 text-slate-300 dark:text-slate-200 border border-transparent dark:border-slate-600 text-xs font-medium rounded-lg transition-colors cursor-pointer inline-flex items-center gap-1"
            aria-label="Clear personnel selection"
          >
            <X class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>Clear</span>
          </button>
        </div>
      </div>
    </transition>

    <!-- Personnel Data Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
          <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
            <tr>
              <th scope="col" class="py-3 px-4 w-10 text-center">
                <input 
                  type="checkbox" 
                  :checked="isAllPersonnelSelected" 
                  :indeterminate.prop="isPersonnelIndeterminate"
                  @change="toggleSelectAllPersonnel"
                  aria-label="Select all personnel on this page"
                  class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-4 w-4 cursor-pointer"
                />
              </th>
              <th scope="col" class="py-3 px-4">Photo</th>
              <th scope="col" class="py-3 px-4">Custom ID</th>
              <th scope="col" class="py-3 px-4">Name</th>
              <th scope="col" class="py-3 px-4">Category</th>
              <th scope="col" class="py-3 px-4">ID / Phone</th>
              <th scope="col" class="py-3 px-4">Schedule</th>
              <th scope="col" class="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <template v-if="loading">
              <tr v-for="i in 5" :key="i" class="animate-pulse motion-reduce:animate-none" aria-busy="true">
                <td class="py-3 px-4 text-center"><div class="h-4 w-4 bg-slate-200 dark:bg-slate-700 rounded mx-auto"></div></td>
                <td class="py-3 px-4"><div class="w-10 h-10 rounded-full bg-slate-200 dark:bg-slate-700"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div></td>
                <td class="py-3 px-4"><div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-20"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                <td class="py-3 px-4 text-right"><div class="h-6 bg-slate-200 dark:bg-slate-700 rounded w-24 ml-auto"></div></td>
              </tr>
            </template>
            <tr v-else-if="records.length === 0">
              <td colspan="8" class="py-12 text-center text-slate-500 dark:text-slate-400">No personnel records found. Click "Enroll New Person" to add one.</td>
            </tr>
            <tr 
              v-for="person in records" 
              :key="person.id" 
              :class="selectedPersonnelIds.includes(person.id) ? 'bg-indigo-50/40 dark:bg-indigo-500/15' : 'hover:bg-slate-50 dark:hover:bg-slate-800/80'"
              class="transition-colors"
            >
              <td class="py-3 px-4 text-center">
                <input 
                  type="checkbox" 
                  :value="person.id" 
                  v-model="selectedPersonnelIds"
                  :aria-label="`Select ${person.name}`"
                  class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-4 w-4 cursor-pointer"
                />
              </td>
              <td class="py-3 px-4">
                <div class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0">
                  <img v-if="person.photo_url || person.photo_base64" :src="person.photo_url || person.photo_base64" :alt="`Biometric face photo of ${person.name || 'personnel member'}`" class="w-full h-full object-cover" />
                  <div v-else class="w-full h-full flex items-center justify-center text-slate-500 dark:text-slate-400 text-[10px]">No Pic</div>
                </div>
              </td>
              <td class="py-3 px-4 font-mono text-slate-900 dark:text-slate-100 font-medium">#{{ person.customize_id }}</td>
              <td class="py-3 px-4 font-bold text-slate-900 dark:text-slate-100">{{ person.name }}</td>
              <td class="py-3 px-4">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider" :class="person.person_type === 0 ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30'">
                  {{ person.person_type === 0 ? 'Whitelist' : 'Blacklist' }}
                </span>
              </td>
              <td class="py-3 px-4 text-slate-600 dark:text-slate-300">
                <div class="font-mono text-slate-800 dark:text-slate-200">{{ person.id_card || '--' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">{{ person.tel_num || '--' }}</div>
              </td>
              <td class="py-3 px-4">
                <span v-if="person.temp_valid === 0" class="text-slate-600 dark:text-slate-300 font-medium">Permanent</span>
                <span v-else class="text-amber-700 dark:text-amber-400 font-semibold text-[11px]">
                  Temp ({{ formatDate(person.valid_begin) }} ~ {{ formatDate(person.valid_end) }})
                </span>
              </td>
              <td class="py-3 px-4 text-right">
                <div class="flex items-center justify-end gap-1.5">
                  <button 
                    v-if="!person.employee"
                    type="button"
                    @click="convertToEmployee(person)" 
                    :disabled="convertingId === person.id"
                    :aria-label="`Link ${person.name} to HR Employee Directory`"
                    class="p-1.5 bg-white dark:bg-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-500/15 text-slate-500 dark:text-slate-400 hover:text-emerald-700 dark:hover:text-emerald-300 border border-slate-200 dark:border-slate-700 hover:border-emerald-300 dark:hover:border-emerald-500/40 rounded transition-colors shadow-2xs cursor-pointer disabled:opacity-50 inline-flex items-center justify-center"
                    title="Link to HR Employee Directory (uses Custom ID as Employee ID)"
                  >
                    <Briefcase class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                  </button>
                  <span 
                    v-else 
                    class="px-2 py-0.5 rounded text-[10px] font-bold font-mono bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 inline-flex items-center gap-1"
                    title="Linked to HR Employee Directory"
                  >
                    <Briefcase class="w-3 h-3 shrink-0" aria-hidden="true" />
                    <span>Emp #{{ person.employee.employee_code }}</span>
                  </span>

                  <button 
                    @click="triggerSync(person)" 
                    :disabled="syncingId === person.id" 
                    :aria-label="`Sync ${person.name} to cameras`"
                    class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-indigo-600 dark:text-indigo-400 font-semibold border border-slate-200 dark:border-slate-700 rounded transition-colors shadow-2xs cursor-pointer disabled:opacity-50 inline-flex items-center gap-1" 
                    title="Sync face template to edge cameras"
                  >
                    <Zap class="w-3 h-3 shrink-0" aria-hidden="true" />
                    <span>{{ syncingId === person.id ? 'Syncing...' : 'Sync' }}</span>
                  </button>
                  <button 
                    @click="openEditModal(person)" 
                    :aria-label="`Edit personnel record for ${person.name}`"
                    class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium border border-slate-200 dark:border-slate-700 rounded transition-colors shadow-2xs cursor-pointer"
                  >
                    Edit
                  </button>
                  <button 
                    type="button"
                    @click="erasePersonBiometrics(person)" 
                    :disabled="erasingId === person.id"
                    :aria-label="`Erase biometrics and PII for ${person.name}`"
                    class="px-2.5 py-1 text-[11px] bg-amber-50 dark:bg-amber-500/15 hover:bg-amber-100 dark:hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 font-semibold border border-amber-200 dark:border-amber-500/30 rounded transition-colors shadow-2xs cursor-pointer disabled:opacity-50 inline-flex items-center gap-1"
                    title="Anonymize PII, purge stored photos, and dispatch edge camera DELETE"
                  >
                    <ShieldOff class="w-3 h-3 shrink-0" aria-hidden="true" />
                    <span>{{ erasingId === person.id ? 'Erasing...' : 'Erase' }}</span>
                  </button>
                  <button 
                    @click="deletePerson(person)" 
                    :aria-label="`Delete personnel record for ${person.name}`"
                    class="px-2.5 py-1 text-[11px] bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 font-semibold border border-rose-200 dark:border-rose-500/30 rounded transition-colors shadow-2xs cursor-pointer"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="pagination.total > pagination.per_page" class="p-3 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between text-xs text-slate-600 dark:text-slate-400">
        <div>Showing {{ pagination.from }} to {{ pagination.to }} of {{ pagination.total }} records</div>
        <div class="flex items-center gap-1">
          <button @click="changePage(pagination.current_page - 1)" :disabled="pagination.current_page === 1" class="px-3 py-1 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 rounded border border-slate-200 dark:border-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed">Prev</button>
          <span class="px-2 font-mono text-slate-700 dark:text-slate-200 font-medium">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
          <button @click="changePage(pagination.current_page + 1)" :disabled="pagination.current_page === pagination.last_page" class="px-3 py-1 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 rounded border border-slate-200 dark:border-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed">Next</button>
        </div>
      </div>
    </div>

    <!-- Create / Edit Modal -->
    <div 
      v-if="modal.show" 
      role="dialog"
      aria-modal="true"
      aria-labelledby="personnel-modal-title"
      @keydown.escape="modal.show = false"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm" 
      @click.self="modal.show = false"
    >
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-2xl w-full p-6 space-y-4 max-h-[90vh] overflow-y-auto shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
          <h3 id="personnel-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">{{ modal.isEdit ? 'Edit Person Record' : 'Enroll New Person & Face' }}</h3>
          <button 
            @click="modal.show = false" 
            aria-label="Close personnel modal"
            class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg font-bold cursor-pointer p-1 rounded focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >&times;</button>
        </div>

        <form @submit.prevent="savePersonnel" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Full Name -->
            <div>
              <label for="person_name" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Full Name *</label>
              <input id="person_name" v-model="form.name" required type="text" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" />
            </div>

            <!-- Person Type (Whitelist / Blacklist) -->
            <div>
              <label for="person_type" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Category *</label>
              <select id="person_type" v-model="form.person_type" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer">
                <option :value="0">Whitelist (Allowed Access)</option>
                <option :value="1">Blacklist (Denied / Alarm)</option>
              </select>
            </div>

            <!-- ID Card -->
            <div>
              <label for="person_id_card" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">National ID / Badge Number</label>
              <input id="person_id_card" v-model="form.id_card" type="text" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" />
            </div>

            <!-- Phone Number -->
            <div>
              <label for="person_tel_num" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Phone Number</label>
              <input id="person_tel_num" v-model="form.tel_num" type="text" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" />
            </div>

            <!-- Gender & Birthday -->
            <div>
              <label for="person_gender" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Gender</label>
              <select id="person_gender" v-model="form.gender" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer">
                <option :value="0">Male</option>
                <option :value="1">Female</option>
              </select>
            </div>

            <div>
              <label for="person_birthday" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Birthday</label>
              <input id="person_birthday" v-model="form.birthday" type="date" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" />
            </div>
          </div>

          <!-- Schedule & Validity -->
          <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-4 space-y-3 shadow-xs">
            <div class="flex items-center justify-between flex-wrap gap-2">
              <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Access Schedule & Validity</span>
              <div class="flex items-center gap-4 text-xs">
                <label class="flex items-center gap-1.5 cursor-pointer">
                  <input type="radio" :value="0" v-model="form.temp_valid" class="text-indigo-600" />
                  <span class="text-slate-800 dark:text-slate-200 font-medium">Permanent</span>
                </label>
                <label class="flex items-center gap-1.5 cursor-pointer">
                  <input type="radio" :value="1" v-model="form.temp_valid" class="text-indigo-600" />
                  <span class="text-slate-800 dark:text-slate-200 font-medium">Temporary Period</span>
                </label>
              </div>
            </div>

            <div v-if="form.temp_valid === 1" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
              <div>
                <label for="valid_begin" class="block text-[11px] text-slate-500 dark:text-slate-400 mb-1">Valid Start Time</label>
                <input id="valid_begin" v-model="form.valid_begin" type="datetime-local" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" />
              </div>
              <div>
                <label for="valid_end" class="block text-[11px] text-slate-500 dark:text-slate-400 mb-1">Valid End Time</label>
                <input id="valid_end" v-model="form.valid_end" type="datetime-local" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" />
              </div>
            </div>
          </div>

          <!-- Face Photo Upload & Preview -->
          <div class="space-y-2">
            <label for="person_photo" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Biometric Face Image *</label>
            <div class="flex items-center gap-4">
              <div class="w-20 h-20 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden flex items-center justify-center shrink-0">
                <img v-if="previewPhoto" :src="previewPhoto" alt="Biometric photo preview" class="w-full h-full object-cover" />
                <span v-else class="text-2xl text-slate-400 dark:text-slate-500" aria-hidden="true">👤</span>
              </div>
              <div class="flex-1">
                <input id="person_photo" type="file" accept="image/*" aria-label="Upload personnel biometric photo" @change="onFileSelected" class="text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer" />
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Recommended: Clear frontal facial photo (&lt; 2MB). Auto-encoded to Base64 for edge device synchronization.</p>
              </div>
            </div>
          </div>

          <div class="flex justify-end gap-3 pt-3 border-t border-slate-200 dark:border-slate-800">
            <button type="button" @click="modal.show = false" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg border border-slate-300 dark:border-slate-700 transition-colors cursor-pointer">Cancel</button>
            <button 
              type="submit" 
              :disabled="saving" 
              class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm disabled:opacity-50 transition-all cursor-pointer flex items-center gap-1.5"
            >
              <span v-if="saving" class="animate-spin motion-reduce:animate-none inline-block w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full" aria-hidden="true"></span>
              <span>{{ saving ? 'Saving & Enrolling...' : (modal.isEdit ? 'Update Personnel' : 'Enroll Personnel') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Bulk Campaign Progress Modal Integration -->
    <BulkCampaignProgressModal 
      :show="campaignStore.modalVisible"
      :title="campaignStore.modalTitle"
      :campaign="campaignStore.activeCampaign"
      @close="campaignStore.closeModal"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Plus, Search, Zap, Trash2, Briefcase, Info, X, ShieldOff } from 'lucide-vue-next';
import { useBulkCampaignStore } from '../stores/bulkCampaignStore';
import BulkCampaignProgressModal from '../components/BulkCampaignProgressModal.vue';
import notify from '../utils/notify';
import apiClient from '../api/client';
import echo from '../echo';

const campaignStore = useBulkCampaignStore();
const selectedPersonnelIds = ref([]);
const bulkActionLoading = ref(false);
const erasingId = ref(null);

const selectedPersonnelCount = computed(() => selectedPersonnelIds.value.length);
const isAllPersonnelSelected = computed(() => {
  return records.value.length > 0 && selectedPersonnelIds.value.length === records.value.length;
});
const isPersonnelIndeterminate = computed(() => {
  return selectedPersonnelIds.value.length > 0 && selectedPersonnelIds.value.length < records.value.length;
});

const unlinkedOnPage = computed(() => records.value.filter(p => !p.employee));
const unlinkedOnPageCount = computed(() => unlinkedOnPage.value.length);
const unlinkedSelectedRecords = computed(() =>
  records.value.filter(p => selectedPersonnelIds.value.includes(p.id) && !p.employee)
);
const unlinkedSelectedCount = computed(() => unlinkedSelectedRecords.value.length);

function selectAllUnlinkedOnPage() {
  selectedPersonnelIds.value = unlinkedOnPage.value.map(p => p.id);
}

function toggleSelectAllPersonnel() {
  if (isAllPersonnelSelected.value) {
    selectedPersonnelIds.value = [];
  } else {
    selectedPersonnelIds.value = records.value.map(p => p.id);
  }
}

function clearPersonnelSelection() {
  selectedPersonnelIds.value = [];
}

async function executeBulkConvertToEmployee() {
  const targets = unlinkedSelectedRecords.value;
  if (targets.length === 0) return;

  const confirmed = await notify.confirm(
    `Link ${targets.length} ${targets.length === 1 ? 'Person' : 'Personnel'} to Employee Directory?`,
    `This will create HR Employee Directory profiles for the selected biometric records using their Custom ID as Employee ID.`,
    'Yes, Link to Directory',
    'Cancel',
    false
  );

  if (!confirmed) return;

  bulkActionLoading.value = true;
  try {
    const results = await Promise.allSettled(
      targets.map(person => apiClient.post(`/api/personnel/${person.id}/convert-to-employee`))
    );
    const succeeded = results.filter(r => r.status === 'fulfilled').length;
    const failed = results.length - succeeded;

    if (succeeded > 0) {
      notify.success(
        'Linked to Employee Directory',
        failed > 0
          ? `Linked ${succeeded} personnel to Employee Directory (${failed} failed).`
          : `Successfully linked ${succeeded} ${succeeded === 1 ? 'person' : 'personnel'} to the Employee Directory.`
      );
    } else {
      notify.error('Bulk Link Failed', 'Could not link the selected personnel records to the Employee Directory.');
    }

    clearPersonnelSelection();
    await fetchPersonnel(pagination.value.current_page);
  } finally {
    bulkActionLoading.value = false;
  }
}

async function executeBulkSyncPersonnel() {
  if (selectedPersonnelIds.value.length === 0) return;
  bulkActionLoading.value = true;
  try {
    await campaignStore.startPersonnelSync(selectedPersonnelIds.value);
    clearPersonnelSelection();
  } catch (err) {
    notify.error('Bulk Sync Error', err.response?.data?.message || 'Failed to dispatch bulk sync.');
  } finally {
    bulkActionLoading.value = false;
  }
}

async function confirmBulkDeletePersonnel() {
  if (selectedPersonnelIds.value.length === 0) return;
  const confirmed = await notify.confirm(
    `Delete ${selectedPersonnelCount.value} Personnel Records?`,
    `This will permanently delete the selected personnel records and wipe their face templates from all edge cameras. This action cannot be undone.`,
    'Yes, Delete Selected',
    'Cancel',
    true
  );

  if (!confirmed) return;

  bulkActionLoading.value = true;
  try {
    await campaignStore.startPersonnelDelete(selectedPersonnelIds.value);
    clearPersonnelSelection();
    fetchPersonnel(pagination.value.current_page);
  } catch (err) {
    notify.error('Bulk Delete Error', err.response?.data?.message || 'Failed to dispatch bulk deletion.');
  } finally {
    bulkActionLoading.value = false;
  }
}

const records = ref([]);
const loading = ref(false);
const saving = ref(false);
const syncingId = ref(null);
const convertingId = ref(null);
const search = ref('');
const personTypeFilter = ref('');
const validityFilter = ref('');

const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
  per_page: 15,
  from: 0,
  to: 0,
});

const modal = ref({
  show: false,
  isEdit: false,
  id: null,
});

const previewPhoto = ref(null);
const selectedFile = ref(null);

const form = ref({
  name: '',
  person_type: 0,
  gender: 0,
  id_card: '',
  tel_num: '',
  address: '',
  birthday: '',
  temp_valid: 0,
  valid_begin: '',
  valid_end: '',
  effect_number: 10000,
});

async function fetchPersonnel(page = 1) {
  const targetPage = typeof page === 'number' && !Number.isNaN(page) ? page : 1;
  if (targetPage === 1) {
    clearPersonnelSelection();
  }
  loading.value = true;
  try {
    const params = { page: targetPage };
    const searchTerm = String(search.value ?? '').trim();
    if (searchTerm !== '') {
      params.search = searchTerm;
    }
    if (personTypeFilter.value !== '' && personTypeFilter.value !== null && personTypeFilter.value !== undefined) {
      params.person_type = personTypeFilter.value;
    }
    if (validityFilter.value !== '' && validityFilter.value !== null && validityFilter.value !== undefined) {
      params.temp_valid = validityFilter.value;
    }
    const res = await apiClient.get('/api/personnel', { params });
    records.value = res.data.data;
    pagination.value = {
      current_page: res.data.current_page,
      last_page: res.data.last_page,
      total: res.data.total,
      per_page: res.data.per_page,
      from: res.data.from,
      to: res.data.to,
    };
  } catch (err) {
    console.error('Failed to fetch personnel:', err);
  } finally {
    loading.value = false;
  }
}

function changePage(page) {
  if (page >= 1 && page <= pagination.value.last_page) {
    fetchPersonnel(page);
  }
}

function formatDate(dateStr) {
  if (!dateStr) return '';
  return new Date(dateStr).toLocaleDateString();
}

function openCreateModal() {
  modal.value = { show: true, isEdit: false, id: null };
  previewPhoto.value = null;
  selectedFile.value = null;
  form.value = {
    name: '',
    person_type: 0,
    gender: 0,
    id_card: '',
    tel_num: '',
    address: '',
    birthday: '',
    temp_valid: 0,
    valid_begin: '',
    valid_end: '',
    effect_number: 10000,
  };
}

function openEditModal(person) {
  modal.value = { show: true, isEdit: true, id: person.id };
  previewPhoto.value = person.photo_url || person.photo_base64;
  selectedFile.value = null;
  form.value = {
    name: person.name,
    person_type: person.person_type,
    gender: person.gender,
    id_card: person.id_card || '',
    tel_num: person.tel_num || '',
    address: person.address || '',
    birthday: person.birthday || '',
    temp_valid: person.temp_valid,
    valid_begin: person.valid_begin ? person.valid_begin.substring(0, 16) : '',
    valid_end: person.valid_end ? person.valid_end.substring(0, 16) : '',
    effect_number: person.effect_number || 10000,
  };
}

function onFileSelected(e) {
  const file = e.target.files[0];
  if (file) {
    selectedFile.value = file;
    const reader = new FileReader();
    reader.onload = (event) => {
      previewPhoto.value = event.target.result;
    };
    reader.readAsDataURL(file);
  }
}

async function savePersonnel() {
  saving.value = true;
  try {
    const data = new FormData();
    Object.keys(form.value).forEach(key => {
      if (form.value[key] !== null && form.value[key] !== undefined) {
        data.append(key, form.value[key]);
      }
    });

    if (selectedFile.value) {
      data.append('photo', selectedFile.value);
    } else if (previewPhoto.value && previewPhoto.value.startsWith('data:image')) {
      data.append('photo_base64', previewPhoto.value);
    }

    if (modal.value.isEdit) {
      await apiClient.post(`/api/personnel/${modal.value.id}`, data, {
        headers: { 'Content-Type': 'multipart/form-data' }
      });
    } else {
      await apiClient.post('/api/personnel', data, {
        headers: { 'Content-Type': 'multipart/form-data' }
      });
    }

    modal.value.show = false;
    fetchPersonnel(pagination.value.current_page);
    notify.toast(modal.value.isEdit ? 'Personnel updated successfully' : 'Personnel enrolled & queued for sync', 'success');
  } catch (err) {
    notify.error('Save Failed', err.response?.data?.message || 'Failed to save personnel record');
  } finally {
    saving.value = false;
  }
}

async function erasePersonBiometrics(person) {
  const confirmed = await notify.confirm(
    `Erase Biometrics for ${person.name}?`,
    `This will anonymize PII, purge stored facial photos and snapshots, revoke consent metadata, and wipe face credentials from all edge cameras for ${person.name} (#${person.customize_id}).`,
    'Yes, Erase Biometrics',
    'Cancel',
    true
  );

  if (!confirmed) return;

  erasingId.value = person.id;
  try {
    const res = await apiClient.post(`/api/personnel/${person.id}/erase-biometrics`, {
      reason: 'Initiated from Personnel Directory',
    });
    fetchPersonnel(pagination.value.current_page);
    notify.toast(res.data?.message || `Biometrics erased for ${person.name}`, 'success');
  } catch (err) {
    notify.error('Erasure Failed', err.response?.data?.message || 'Failed to erase biometric data');
  } finally {
    erasingId.value = null;
  }
}

async function deletePerson(person) {
  const confirmed = await notify.confirm(
    `Delete ${person.name}?`,
    `This will permanently remove ${person.name} (#${person.customize_id}) from the database and wipe their face credentials from all edge camera units.`,
    'Yes, Delete Person',
    'Cancel',
    true
  );

  if (!confirmed) return;

  try {
    await apiClient.delete(`/api/personnel/${person.id}`);
    fetchPersonnel(pagination.value.current_page);
    notify.toast(`Removed ${person.name} successfully`, 'success');
  } catch (err) {
    notify.error('Delete Failed', err.response?.data?.message || 'Failed to delete personnel record');
  }
}

async function triggerSync(person) {
  syncingId.value = person.id;
  try {
    await apiClient.post(`/api/personnel/${person.id}/sync-now`);
    notify.success('Sync Task Queued', `Face credentials and access rules for ${person.name} are queued on the camera-sync Redis worker.`);
  } catch (err) {
    notify.error('Sync Failed', 'Failed to dispatch camera sync job');
  } finally {
    syncingId.value = null;
  }
}

async function convertToEmployee(person) {
  const confirmed = await notify.confirm(
    'Add to Employee Directory?',
    `Do you want to add "${person.name}" (#${person.customize_id}) to the Employee Directory using Custom ID "${person.customize_id}" as Employee ID?`,
    'Yes, Add to Directory',
    'Cancel',
    false
  );

  if (!confirmed) return;

  convertingId.value = person.id;
  try {
    const res = await apiClient.post(`/api/personnel/${person.id}/convert-to-employee`);
    notify.success('Added to Employee Directory', res.data.message || 'Personnel successfully added to Employee Directory.');
    fetchPersonnel(pagination.value.current_page);
  } catch (err) {
    notify.error('Promotion Failed', err.response?.data?.message || 'Failed to convert personnel to employee.');
  } finally {
    convertingId.value = null;
  }
}

let liveRefreshTimer = null;

function handleLivePersonnelUpdated() {
  if (modal.value.show) return;
  if (liveRefreshTimer) {
    clearTimeout(liveRefreshTimer);
  }
  liveRefreshTimer = setTimeout(() => {
    liveRefreshTimer = null;
    if (!modal.value.show) {
      fetchPersonnel(pagination.value.current_page);
    }
  }, 400);
}

function handleGlobalKeydown(e) {
  if (e.key === 'Escape' && modal.value.show) {
    modal.value.show = false;
  }
}

onMounted(() => {
  fetchPersonnel();
  window.addEventListener('keydown', handleGlobalKeydown);
  echo.private('personnel')
    .listen('.PersonnelUpdated', handleLivePersonnelUpdated);
});

onUnmounted(() => {
  if (liveRefreshTimer) {
    clearTimeout(liveRefreshTimer);
    liveRefreshTimer = null;
  }
  window.removeEventListener('keydown', handleGlobalKeydown);
  echo.private('personnel')
    .stopListening('.PersonnelUpdated', handleLivePersonnelUpdated);
});
</script>
