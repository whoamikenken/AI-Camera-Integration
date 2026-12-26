<template>
  <div class="space-y-6">
    <!-- Top Header Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
      <div>
        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
          <span aria-hidden="true">🛡️</span>
          <span>Access Control Groups &amp; Security Zones</span>
        </h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
          Configure security perimeters, assign edge cameras, and scope biometric dispatching to departments and personnel
        </p>
      </div>

      <div class="flex items-center gap-2">
        <button
          @click="openModal(null)"
          class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-sm transition-all flex items-center gap-1.5 cursor-pointer"
          aria-label="Create new access group"
        >
          <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>Create Access Group</span>
        </button>
      </div>
    </div>

    <!-- Filters and Search Toolbar -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-3 rounded-xl shadow-xs flex flex-col sm:flex-row gap-3 items-center justify-between">
      <div class="flex flex-1 w-full sm:w-auto items-center gap-2">
        <div class="relative flex-1 max-w-sm">
          <input
            v-model="searchQuery"
            @input="filterGroups"
            type="text"
            placeholder="Search by zone name or code..."
            class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-8 pr-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:bg-white dark:focus:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            aria-label="Search access groups by name or code"
          />
          <span class="absolute left-2.5 top-2 text-slate-400 dark:text-slate-500 text-xs" aria-hidden="true">🔍</span>
        </div>

        <select
          v-model="statusFilter"
          @change="filterGroups"
          class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:bg-white dark:focus:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer"
          aria-label="Filter access groups by status"
        >
          <option value="all">All Statuses</option>
          <option value="active">Active Only</option>
          <option value="inactive">Inactive Only</option>
        </select>
      </div>

      <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
        <button
          @click="fetchGroups"
          :disabled="loading"
          class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg transition-colors flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
          aria-label="Refresh access groups list"
        >
          <span :class="{ 'animate-spin motion-reduce:animate-none': loading }" aria-hidden="true">🔄</span>
          <span>Refresh</span>
        </button>
      </div>
    </div>

    <!-- Access Groups Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
          <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
            <tr>
              <th scope="col" class="py-3 px-4">Zone Code</th>
              <th scope="col" class="py-3 px-4">Group Name</th>
              <th scope="col" class="py-3 px-4">Description</th>
              <th scope="col" class="py-3 px-4 text-center">Cameras</th>
              <th scope="col" class="py-3 px-4 text-center">Departments</th>
              <th scope="col" class="py-3 px-4 text-center">Personnel</th>
              <th scope="col" class="py-3 px-4 text-center">Status</th>
              <th scope="col" class="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <!-- 5-Row Skeleton Loader -->
            <template v-if="loading">
              <tr v-for="n in 5" :key="'skeleton-' + n" class="animate-pulse motion-reduce:animate-none">
                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-36"></div></td>
                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-48"></div></td>
                <td class="py-3.5 px-4 text-center"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-8 mx-auto"></div></td>
                <td class="py-3.5 px-4 text-center"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-8 mx-auto"></div></td>
                <td class="py-3.5 px-4 text-center"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-8 mx-auto"></div></td>
                <td class="py-3.5 px-4 text-center"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-14 mx-auto"></div></td>
                <td class="py-3.5 px-4 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28 ml-auto"></div></td>
              </tr>
            </template>

            <!-- Empty State -->
            <tr v-else-if="filteredGroups.length === 0">
              <td colspan="8" class="py-12 text-center text-slate-500 dark:text-slate-400">
                <div class="flex flex-col items-center justify-center gap-2">
                  <span class="text-2xl" aria-hidden="true">🛡️</span>
                  <span class="font-medium text-slate-700 dark:text-slate-200">No access groups found</span>
                  <span class="text-slate-400 dark:text-slate-500 text-xs">Create your first access control zone to start scoping camera deployments</span>
                </div>
              </td>
            </tr>

            <!-- Data Rows -->
            <tr v-for="group in filteredGroups" :key="group.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
              <td class="py-3 px-4 font-mono font-semibold text-slate-900 dark:text-slate-100">
                <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700">
                  {{ group.code }}
                </span>
              </td>
              <td class="py-3 px-4 font-bold text-slate-900 dark:text-slate-100">{{ group.name }}</td>
              <td class="py-3 px-4 text-slate-600 dark:text-slate-300 max-w-xs truncate">{{ group.description || '--' }}</td>
              <td class="py-3 px-4 text-center">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-500/30">
                  {{ group.devices_count ?? group.devices?.length ?? 0 }}
                </span>
              </td>
              <td class="py-3 px-4 text-center">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-purple-50 dark:bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-500/30">
                  {{ group.departments_count ?? group.departments?.length ?? 0 }}
                </span>
              </td>
              <td class="py-3 px-4 text-center">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">
                  {{ group.personnel_count ?? group.personnel?.length ?? 0 }}
                </span>
              </td>
              <td class="py-3 px-4 text-center">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                  :class="group.is_active ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
                >
                  {{ group.is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>
              <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                <button
                  type="button"
                  @click="syncZone(group)"
                  :disabled="syncingId === group.id"
                  class="px-2.5 py-1 text-[11px] bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 font-semibold border border-indigo-200 dark:border-indigo-500/30 rounded transition-colors shadow-xs cursor-pointer disabled:opacity-50"
                  :aria-label="`Synchronize personnel roster for zone ${group.name} (${group.code})`"
                >
                  <span v-if="syncingId === group.id">Syncing...</span>
                  <span v-else>🔄 Sync Zone</span>
                </button>
                <button
                  type="button"
                  @click="openModal(group)"
                  class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium border border-slate-200 dark:border-slate-700 rounded transition-colors shadow-xs cursor-pointer"
                  :aria-label="`Edit access group ${group.name} (${group.code})`"
                >
                  Edit
                </button>
                <button
                  type="button"
                  @click="deleteGroup(group)"
                  class="px-2.5 py-1 text-[11px] bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 font-semibold border border-rose-200 dark:border-rose-500/30 rounded transition-colors shadow-xs cursor-pointer"
                  :aria-label="`Delete access group ${group.name} (${group.code})`"
                >
                  Delete
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- CREATE / EDIT MODAL -->
    <div
      v-if="showModal"
      role="dialog"
      aria-modal="true"
      aria-labelledby="group-modal-title"
      tabindex="-1"
      class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto"
      @keydown.escape="showModal = false"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-xl w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
          <h3 id="group-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
            <span aria-hidden="true">🛡️</span>
            <span>{{ editingGroupId ? 'Edit Access Control Group' : 'Create Access Control Group' }}</span>
          </h3>
          <button
            type="button"
            @click="showModal = false"
            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg p-1 cursor-pointer rounded focus:outline-none focus:ring-2 focus:ring-indigo-500"
            aria-label="Close dialog"
          >
            ✕
          </button>
        </div>

        <form @submit.prevent="saveGroup" novalidate class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="group-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Group / Zone Name <span class="text-rose-500">*</span></label>
              <input
                id="group-name"
                v-model="form.name"
                type="text"
                required
                aria-required="true"
                :aria-invalid="errors.name ? 'true' : 'false'"
                :aria-describedby="errors.name ? 'group-name-error' : undefined"
                placeholder="e.g. Data Center Secure Zone"
                class="w-full mt-1 bg-white dark:bg-slate-800 border rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2"
                :class="errors.name ? 'border-rose-400 dark:border-rose-500 focus:border-rose-500 focus:ring-rose-500/20' : 'border-slate-200 dark:border-slate-700 focus:border-indigo-500 focus:ring-indigo-500/20'"
                @input="errors.name = ''"
                @blur="validateField('name')"
              />
              <p v-if="errors.name" id="group-name-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 flex items-center gap-1 font-medium" role="alert">
                <span aria-hidden="true">⚠️</span>
                <span>{{ errors.name }}</span>
              </p>
            </div>

            <div>
              <label for="group-code" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Zone Code <span class="text-rose-500">*</span></label>
              <input
                id="group-code"
                v-model="form.code"
                type="text"
                required
                aria-required="true"
                :aria-invalid="errors.code ? 'true' : 'false'"
                :aria-describedby="errors.code ? 'group-code-error' : undefined"
                placeholder="e.g. ZONE-DC-01"
                class="w-full mt-1 bg-white dark:bg-slate-800 border rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 font-mono focus:outline-none focus:ring-2"
                :class="errors.code ? 'border-rose-400 dark:border-rose-500 focus:border-rose-500 focus:ring-rose-500/20' : 'border-slate-200 dark:border-slate-700 focus:border-indigo-500 focus:ring-indigo-500/20'"
                @input="errors.code = ''"
                @blur="validateField('code')"
              />
              <p v-if="errors.code" id="group-code-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 flex items-center gap-1 font-medium" role="alert">
                <span aria-hidden="true">⚠️</span>
                <span>{{ errors.code }}</span>
              </p>
            </div>
          </div>

          <div>
            <label for="group-description" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Description</label>
            <textarea
              id="group-description"
              v-model="form.description"
              rows="2"
              placeholder="Physical perimeter boundaries, security requirements..."
              class="w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            ></textarea>
          </div>

          <div class="flex items-center gap-2">
            <input
              id="group-is-active"
              v-model="form.is_active"
              type="checkbox"
              class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-4 w-4"
            />
            <label for="group-is-active" class="text-xs font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
              Active Zone (dispatches facial records to linked hardware)
            </label>
          </div>

          <!-- Section: Camera Hardware Assignment -->
          <fieldset class="space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800">
            <legend class="block text-xs font-semibold text-slate-700 dark:text-slate-300 w-full">
              <div class="flex items-center justify-between">
                <span>Attached Hardware Cameras ({{ form.device_ids.length }} selected)</span>
                <span class="text-[11px] text-slate-400 dark:text-slate-500 font-normal">Check cameras in this zone</span>
              </div>
            </legend>
            <div
              class="max-h-32 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-lg p-2 space-y-1 bg-slate-50 dark:bg-slate-800/60"
              role="group"
              aria-label="Available camera hardware"
              :aria-busy="loadingOptions ? 'true' : 'false'"
            >
              <!-- Animated Skeleton Cards during initial fetchOptions loading -->
              <template v-if="loadingOptions">
                <div
                  v-for="i in 3"
                  :key="`skel-device-${i}`"
                  class="flex items-center gap-2 p-1.5 rounded bg-white/70 dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700 shadow-xs animate-pulse motion-reduce:animate-none"
                  aria-hidden="true"
                >
                  <div class="w-3.5 h-3.5 rounded bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                  <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded" :class="i === 1 ? 'w-28' : i === 2 ? 'w-36' : 'w-24'"></div>
                  <div class="h-2.5 bg-slate-200 dark:bg-slate-700 rounded w-16"></div>
                </div>
              </template>
              <div v-else-if="availableDevices.length === 0" class="text-xs text-slate-400 dark:text-slate-500 p-2 text-center">
                No active devices available
              </div>
              <label
                v-else
                v-for="device in availableDevices"
                :key="device.id"
                class="flex items-center gap-2 p-1 rounded hover:bg-white dark:hover:bg-slate-800 text-xs cursor-pointer"
              >
                <input
                  type="checkbox"
                  :value="device.id"
                  v-model="form.device_ids"
                  class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                />
                <span class="font-medium text-slate-800 dark:text-slate-200">{{ device.name }}</span>
                <span class="font-mono text-[10px] text-slate-500 dark:text-slate-400">({{ device.device_id }})</span>
              </label>
            </div>
          </fieldset>

          <!-- Section: Department Assignment -->
          <fieldset class="space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800">
            <legend class="block text-xs font-semibold text-slate-700 dark:text-slate-300 w-full">
              <div class="flex items-center justify-between">
                <span>Authorized Departments ({{ form.department_ids.length }} selected)</span>
                <span class="text-[11px] text-slate-400 dark:text-slate-500 font-normal">All members auto-granted access</span>
              </div>
            </legend>
            <div
              class="max-h-32 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-lg p-2 space-y-1 bg-slate-50 dark:bg-slate-800/60"
              role="group"
              aria-label="Available departments"
              :aria-busy="loadingOptions ? 'true' : 'false'"
            >
              <!-- Animated Skeleton Cards during initial fetchOptions loading -->
              <template v-if="loadingOptions">
                <div
                  v-for="i in 3"
                  :key="`skel-dept-${i}`"
                  class="flex items-center gap-2 p-1.5 rounded bg-white/70 dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700 shadow-xs animate-pulse motion-reduce:animate-none"
                  aria-hidden="true"
                >
                  <div class="w-3.5 h-3.5 rounded bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                  <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded" :class="i === 1 ? 'w-32' : i === 2 ? 'w-24' : 'w-28'"></div>
                  <div class="h-2.5 bg-slate-200 dark:bg-slate-700 rounded w-12"></div>
                </div>
              </template>
              <div v-else-if="availableDepartments.length === 0" class="text-xs text-slate-400 dark:text-slate-500 p-2 text-center">
                No departments available
              </div>
              <label
                v-else
                v-for="dept in availableDepartments"
                :key="dept.id"
                class="flex items-center gap-2 p-1 rounded hover:bg-white dark:hover:bg-slate-800 text-xs cursor-pointer"
              >
                <input
                  type="checkbox"
                  :value="dept.id"
                  v-model="form.department_ids"
                  class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                />
                <span class="font-medium text-slate-800 dark:text-slate-200">{{ dept.name }}</span>
                <span class="font-mono text-[10px] text-slate-500 dark:text-slate-400">({{ dept.code }})</span>
              </label>
            </div>
          </fieldset>

          <!-- Section: Direct Personnel Assignment -->
          <fieldset class="space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800">
            <legend class="block text-xs font-semibold text-slate-700 dark:text-slate-300 w-full">
              <div class="flex items-center justify-between">
                <span>Direct Individual Personnel ({{ form.personnel_ids.length }} selected)</span>
                <span class="text-[11px] text-slate-400 dark:text-slate-500 font-normal">Specific personnel grants</span>
              </div>
            </legend>
            <div
              class="max-h-32 overflow-y-auto border border-slate-200 dark:border-slate-700 rounded-lg p-2 space-y-1 bg-slate-50 dark:bg-slate-800/60"
              role="group"
              aria-label="Available personnel"
              :aria-busy="loadingOptions ? 'true' : 'false'"
            >
              <!-- Animated Skeleton Cards during initial fetchOptions loading -->
              <template v-if="loadingOptions">
                <div
                  v-for="i in 3"
                  :key="`skel-person-${i}`"
                  class="flex items-center gap-2 p-1.5 rounded bg-white/70 dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700 shadow-xs animate-pulse motion-reduce:animate-none"
                  aria-hidden="true"
                >
                  <div class="w-3.5 h-3.5 rounded bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                  <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded" :class="i === 1 ? 'w-28' : i === 2 ? 'w-36' : 'w-24'"></div>
                  <div class="h-2.5 bg-slate-200 dark:bg-slate-700 rounded w-16"></div>
                </div>
              </template>
              <div v-else-if="availablePersonnel.length === 0" class="text-xs text-slate-400 dark:text-slate-500 p-2 text-center">
                No personnel records available
              </div>
              <label
                v-else
                v-for="person in availablePersonnel"
                :key="person.id"
                class="flex items-center gap-2 p-1 rounded hover:bg-white dark:hover:bg-slate-800 text-xs cursor-pointer"
              >
                <input
                  type="checkbox"
                  :value="person.id"
                  v-model="form.personnel_ids"
                  class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                />
                <span class="font-medium text-slate-800 dark:text-slate-200">{{ person.name }}</span>
                <span class="font-mono text-[10px] text-slate-500 dark:text-slate-400">(#{{ person.customize_id }})</span>
              </label>
            </div>
          </fieldset>

          <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2">
            <button
              type="button"
              @click="showModal = false"
              class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-sm transition-all cursor-pointer disabled:opacity-50"
            >
              {{ saving ? 'Saving...' : (editingGroupId ? 'Update Group' : 'Create Group') }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import apiClient from '../../api/client';
import notify from '../../utils/notify';

// State
const groups = ref([]);
const availableDevices = ref([]);
const availableDepartments = ref([]);
const availablePersonnel = ref([]);

const loading = ref(false);
const loadingOptions = ref(false);
const optionsLoaded = ref(false);
const saving = ref(false);
const syncingId = ref(null);

const searchQuery = ref('');
const statusFilter = ref('all');

// Modal State
const showModal = ref(false);
const editingGroupId = ref(null);
const errors = ref({
  name: '',
  code: '',
});
const form = ref({
  name: '',
  code: '',
  description: '',
  is_active: true,
  device_ids: [],
  department_ids: [],
  personnel_ids: [],
});

// Computed filtering
const filteredGroups = computed(() => {
  return groups.value.filter((g) => {
    const matchesSearch =
      !searchQuery.value ||
      g.name.toLowerCase().includes(searchQuery.value.toLowerCase()) ||
      g.code.toLowerCase().includes(searchQuery.value.toLowerCase()) ||
      (g.description && g.description.toLowerCase().includes(searchQuery.value.toLowerCase()));

    const matchesStatus =
      statusFilter.value === 'all' ||
      (statusFilter.value === 'active' && g.is_active) ||
      (statusFilter.value === 'inactive' && !g.is_active);

    return matchesSearch && matchesStatus;
  });
});

// Fetch functions
const fetchGroups = async () => {
  loading.value = true;
  try {
    const res = await apiClient.get('/access-groups?all=true');
    groups.value = res.data.data || res.data || [];
  } catch (e) {
    console.error('Failed to load access groups', e);
  } finally {
    loading.value = false;
  }
};

let fetchOptionsPromise = null;

const fetchOptions = async (force = false) => {
  if (optionsLoaded.value && !force) return;
  if (fetchOptionsPromise && !force) return fetchOptionsPromise;

  loadingOptions.value = true;
  fetchOptionsPromise = (async () => {
    try {
      const [devRes, deptRes, perRes] = await Promise.allSettled([
        apiClient.get('/devices?all=true'),
        apiClient.get('/departments?all=true'),
        apiClient.get('/personnel?all=true'),
      ]);

      if (devRes.status === 'fulfilled') {
        availableDevices.value = devRes.value.data.data || devRes.value.data || [];
      }
      if (deptRes.status === 'fulfilled') {
        availableDepartments.value = deptRes.value.data.data || deptRes.value.data || [];
      }
      if (perRes.status === 'fulfilled') {
        availablePersonnel.value = perRes.value.data.data || perRes.value.data || [];
      }
      optionsLoaded.value = true;
    } catch (e) {
      console.error('Failed to load related options', e);
    } finally {
      loadingOptions.value = false;
      fetchOptionsPromise = null;
    }
  })();

  return fetchOptionsPromise;
};

const filterGroups = () => {
  // Handled by reactive computed filteredGroups
};

const openModal = async (group) => {
  if (group) {
    editingGroupId.value = group.id;
    form.value = {
      name: group.name,
      code: group.code,
      description: group.description || '',
      is_active: Boolean(group.is_active),
      device_ids: (group.devices || []).map((d) => d.id),
      department_ids: (group.departments || []).map((d) => d.id),
      personnel_ids: (group.personnel || []).map((p) => p.id),
    };
  } else {
    editingGroupId.value = null;
    form.value = {
      name: '',
      code: '',
      description: '',
      is_active: true,
      device_ids: [],
      department_ids: [],
      personnel_ids: [],
    };
  }
  errors.value = { name: '', code: '' };
  showModal.value = true;

  const optionsPromise = fetchOptions();

  if (group) {
    try {
      const res = await apiClient.get(`/access-groups/${group.id}`);
      const data = res.data.data || res.data;
      form.value = {
        name: data.name,
        code: data.code,
        description: data.description || '',
        is_active: Boolean(data.is_active),
        device_ids: (data.devices || []).map((d) => d.id),
        department_ids: (data.departments || []).map((d) => d.id),
        personnel_ids: (data.personnel || []).map((p) => p.id),
      };
    } catch {
      // Fallback values already set from group parameter
    }
  }

  if (optionsPromise) {
    await optionsPromise;
  }
};

const validateField = (field) => {
  if (field === 'name') {
    errors.value.name = !form.value.name || !form.value.name.trim() ? 'Group / Zone name is required.' : '';
  } else if (field === 'code') {
    errors.value.code = !form.value.code || !form.value.code.trim() ? 'Zone code is required.' : '';
  }
};

const saveGroup = async () => {
  validateField('name');
  validateField('code');
  const hasError = Boolean(errors.value.name || errors.value.code);

  if (hasError) {
    notify.warning('Validation Warning', 'Both Group Name and Zone Code are required fields.');
    return;
  }

  saving.value = true;
  try {
    if (editingGroupId.value) {
      await apiClient.put(`/access-groups/${editingGroupId.value}`, form.value);
      notify.success('Success', 'Access control group updated successfully.');
    } else {
      await apiClient.post('/access-groups', form.value);
      notify.success('Success', 'Access control group created successfully.');
    }
    showModal.value = false;
    await fetchGroups();
  } catch (e) {
    if (e.response?.data?.errors) {
      const beErrors = e.response.data.errors;
      if (beErrors.name) errors.value.name = Array.isArray(beErrors.name) ? beErrors.name[0] : beErrors.name;
      if (beErrors.code) errors.value.code = Array.isArray(beErrors.code) ? beErrors.code[0] : beErrors.code;
    }
    console.error('Failed to save access group', e);
  } finally {
    saving.value = false;
  }
};

const deleteGroup = async (group) => {
  const confirmed = await notify.confirm(
    'Delete Access Group',
    `Are you sure you want to delete zone "${group.name}" (${group.code})? This will unbind all hardware turnstiles and personnel.`,
    'Yes, Delete'
  );

  if (!confirmed) return;

  try {
    await apiClient.delete(`/access-groups/${group.id}`);
    notify.success('Deleted', `Access group "${group.name}" was removed.`);
    await fetchGroups();
  } catch (e) {
    console.error('Failed to delete access group', e);
  }
};

const syncZone = async (group) => {
  const confirmed = await notify.confirm(
    'Synchronize Security Zone',
    `Dispatch complete facial roster for zone "${group.name}" across all linked camera devices?`,
    'Yes, Synchronize'
  );

  if (!confirmed) return;

  syncingId.value = group.id;
  try {
    const res = await apiClient.post(`/access-groups/${group.id}/sync-now`);
    const count = res.data.dispatched_count ?? res.data.personnel_count ?? 0;
    notify.success('Sync Dispatched', `Zone synchronization dispatched (${count} job(s) queued).`);
  } catch (e) {
    console.error('Failed to sync zone', e);
  } finally {
    syncingId.value = null;
  }
};

onMounted(() => {
  fetchGroups();
  fetchOptions();
});
</script>
