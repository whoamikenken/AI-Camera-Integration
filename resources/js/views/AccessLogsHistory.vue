<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">Access Telemetry & Audit Logs</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Search and filter historical facial recognition verification events, admission statuses, and match similarities</p>
      </div>
      <div class="flex items-center gap-2">
        <button @click="showBackfillModal = true" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white border border-indigo-600 dark:border-indigo-500 rounded-lg text-xs font-semibold shadow-xs flex items-center gap-1.5 cursor-pointer transition-colors">
          <Download class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          <span>Historical Backfill</span>
        </button>
        <button @click="fetchLogs(1)" class="px-3 py-1.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold shadow-xs flex items-center gap-1.5 cursor-pointer transition-colors">
          <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          <span>Refresh Logs</span>
        </button>
      </div>
    </div>

    <!-- Filters -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-3 rounded-xl shadow-xs">
      <input 
        aria-label="Search by person name or custom ID"
        v-model="filters.search" 
        @input="debouncedFetch"
        type="text" 
        placeholder="Search person name or custom ID..."
        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
      />

      <select aria-label="Filter by verification status" v-model="filters.status" @change="fetchLogs(1)" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
        <option value="">All Verification Statuses</option>
        <option value="1">Allowed (Whitelisted)</option>
        <option value="2">Rejected / Denied</option>
        <option value="3">Not Registered</option>
      </select>

      <select aria-label="Filter by camera device" v-model="filters.deviceId" @change="fetchLogs(1)" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
        <option value="">All Cameras</option>
        <option v-for="d in store.devices" :key="d.device_id" :value="d.device_id">{{ d.name }} ({{ d.device_id }})</option>
      </select>

      <input 
        aria-label="Minimum match percentage"
        v-model="filters.minSimilarity" 
        @change="fetchLogs(1)"
        type="number" 
        min="0" 
        max="100" 
        placeholder="Min Match % (e.g. 80)" 
        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
      />
    </div>

    <!-- Bulk Selection Bar -->
    <div
      v-if="selectedIds.length > 0"
      role="region"
      aria-label="Bulk selection actions"
      class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 rounded-xl text-xs"
    >
      <div class="font-semibold text-indigo-900 dark:text-indigo-200">
        {{ selectedIds.length }} {{ selectedIds.length === 1 ? 'log' : 'logs' }} selected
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

    <!-- Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs">
      <div class="overflow-x-auto max-h-[65vh]">
        <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
          <thead class="sticky top-0 z-10 bg-slate-50 dark:bg-slate-800/95 backdrop-blur-xs text-slate-600 dark:text-slate-300 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
            <tr>
              <th scope="col" class="py-3 px-3 w-10">
                <input
                  type="checkbox"
                  :checked="allVisibleSelected"
                  :indeterminate.prop="someVisibleSelected"
                  @change="toggleSelectAll"
                  aria-label="Select all visible access logs"
                  class="w-4 h-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:bg-slate-800 focus:ring-indigo-500 cursor-pointer"
                />
              </th>
              <th scope="col" class="py-3 px-4">Face</th>
              <th scope="col" class="py-3 px-4" :aria-sort="getAriaSort('captured_at')">
                <button
                  type="button"
                  @click="toggleSort('captured_at')"
                  class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer"
                >
                  <span>Timestamp</span>
                  <component :is="getSortIcon('captured_at')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </button>
              </th>
              <th scope="col" class="py-3 px-4" :aria-sort="getAriaSort('device')">
                <button
                  type="button"
                  @click="toggleSort('device')"
                  class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer"
                >
                  <span>Camera</span>
                  <component :is="getSortIcon('device')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </button>
              </th>
              <th scope="col" class="py-3 px-4" :aria-sort="getAriaSort('person_name')">
                <button
                  type="button"
                  @click="toggleSort('person_name')"
                  class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer"
                >
                  <span>Person Details</span>
                  <component :is="getSortIcon('person_name')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </button>
              </th>
              <th scope="col" class="py-3 px-4" :aria-sort="getAriaSort('similarity')">
                <button
                  type="button"
                  @click="toggleSort('similarity')"
                  class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer"
                >
                  <span>Match %</span>
                  <component :is="getSortIcon('similarity')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </button>
              </th>
              <th scope="col" class="py-3 px-4" :aria-sort="getAriaSort('verify_status')">
                <button
                  type="button"
                  @click="toggleSort('verify_status')"
                  class="inline-flex items-center gap-1 uppercase font-semibold hover:text-slate-900 dark:hover:text-slate-100 cursor-pointer"
                >
                  <span>Status</span>
                  <component :is="getSortIcon('verify_status')" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </button>
              </th>
              <th scope="col" class="py-3 px-4 text-right">Scene</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800 stagger-list">
            <SkeletonLoader v-if="loading" variant="table" :rows="6" :columns="8" />
            <tr v-else-if="sortedLogs.length === 0">
              <td colspan="8" class="p-0">
                <EmptyState
                  :icon="ClipboardList"
                  title="No access logs found"
                  description="No verification events match your current search or filter settings."
                  :action-label="hasActiveFilters ? 'Reset Filters' : 'Refresh Logs'"
                  @action="hasActiveFilters ? resetFilters() : fetchLogs(1)"
                />
              </td>
            </tr>
            <tr
              v-else
              v-for="log in sortedLogs"
              :key="log.id"
              class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors"
              :class="selectedIds.includes(log.id) ? 'bg-indigo-50/40 dark:bg-indigo-500/10' : ''"
            >
              <td class="py-3 px-3">
                <input
                  type="checkbox"
                  :checked="selectedIds.includes(log.id)"
                  @change="toggleRowSelection(log.id)"
                  :aria-label="'Select access log for ' + (log.person_name || 'Unregistered')"
                  class="w-4 h-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:bg-slate-800 focus:ring-indigo-500 cursor-pointer"
                />
              </td>
              <td class="py-3 px-4">
                <div role="button" tabindex="0" :aria-label="'Inspect face snapshot for ' + (log.person_name || 'Unregistered')" class="w-10 h-10 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0 cursor-pointer" @click="openImage(log.snap_pic_url, log.scene_pic_url, log.person_name)" @keydown.enter="openImage(log.snap_pic_url, log.scene_pic_url, log.person_name)">
                  <img v-if="log.snap_pic_url" :src="formatMediaUrl(log.snap_pic_url)" :alt="`Face snapshot of ${log.person_name || 'Unregistered person'}`" class="w-full h-full object-cover" />
                  <span v-else class="w-full h-full flex items-center justify-center text-[10px] text-slate-500 dark:text-slate-400">No Pic</span>
                </div>
              </td>
              <td class="py-3 px-4 font-mono text-slate-700 dark:text-slate-300 font-medium whitespace-nowrap">{{ formatDateTime(log.captured_at) }}</td>
              <td class="py-3 px-4 font-mono text-slate-700 dark:text-slate-300 font-medium">{{ log.device?.name || log.device_id }}</td>
              <td class="py-3 px-4">
                <div class="font-bold text-slate-900 dark:text-slate-100">{{ log.person_name || 'Unregistered' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">ID: {{ log.customize_id || '--' }}</div>
              </td>
              <td class="py-3 px-4 font-mono">
                <span v-if="log.similarity" :class="log.similarity >= 80 ? 'text-emerald-700 dark:text-emerald-400 font-bold' : 'text-amber-700 dark:text-amber-400 font-bold'">
                  {{ log.similarity }}%
                </span>
                <span v-else class="text-slate-500 dark:text-slate-400">--</span>
              </td>
              <td class="py-3 px-4">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider" :class="getStatusBadgeClass(log.verify_status)">
                  {{ getStatusText(log.verify_status) }}
                </span>
              </td>
              <td class="py-3 px-4 text-right">
                <button v-if="log.scene_pic_url" type="button" @click="openImage(log.snap_pic_url, log.scene_pic_url, log.person_name)" class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 font-semibold cursor-pointer">
                  Inspect
                </button>
                <span v-else class="text-slate-500 dark:text-slate-400 text-xs">None</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination & Visual Progress Bar -->
      <div v-if="pagination.total > 0" class="p-3 border-t border-slate-200 dark:border-slate-800 space-y-2 text-xs text-slate-600 dark:text-slate-400">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            Showing <span class="font-semibold text-slate-800 dark:text-slate-200">{{ pagination.from }}</span> to
            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ pagination.to }}</span> of
            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ pagination.total }}</span> entries
            <span class="ml-1.5 text-[11px] font-mono text-slate-500 dark:text-slate-400">({{ paginationProgressPercent }}%)</span>
          </div>
          <div v-if="pagination.total > pagination.per_page" class="flex items-center gap-1">
            <button type="button" @click="changePage(pagination.current_page - 1)" :disabled="pagination.current_page === 1" class="px-3 py-1.5 min-h-[44px] sm:min-h-0 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-lg border border-slate-200 dark:border-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed">Prev</button>
            <span class="px-2 font-mono text-slate-700 dark:text-slate-200 font-medium">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <button type="button" @click="changePage(pagination.current_page + 1)" :disabled="pagination.current_page === pagination.last_page" class="px-3 py-1.5 min-h-[44px] sm:min-h-0 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-lg border border-slate-200 dark:border-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed">Next</button>
          </div>
        </div>
        <div
          class="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden"
          role="progressbar"
          :aria-valuenow="paginationProgressPercent"
          aria-valuemin="0"
          aria-valuemax="100"
          aria-label="Pagination progress"
        >
          <div
            class="h-full bg-indigo-600 dark:bg-indigo-500 rounded-full transition-all duration-300"
            :style="{ width: `${paginationProgressPercent}%` }"
          ></div>
        </div>
      </div>
    </div>

    <!-- Modal -->
    <div v-if="modal.show" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm" @click.self="modal.show = false" @keydown.escape="modal.show = false">
      <div role="dialog" aria-modal="true" aria-labelledby="access-log-modal-title" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-t-2xl sm:rounded-2xl max-w-3xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4 shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
          <h3 id="access-log-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">{{ modal.title }} - Snapshot Inspection</h3>
          <button type="button" @click="modal.show = false" aria-label="Close dialog" class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg cursor-pointer">
            <X class="w-4 h-4" aria-hidden="true" />
          </button>
        </div>
        <div class="grid grid-cols-1 gap-4">
          <div v-if="modal.snapUrl">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1">Face Crop</div>
            <img :src="formatMediaUrl(modal.snapUrl)" :alt="`Face crop snapshot of ${modal.title}`" class="rounded-xl border border-slate-200 dark:border-slate-800 w-full max-h-72 object-contain bg-slate-950" />
          </div>
          <div v-if="modal.sceneUrl">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1">Scene View</div>
            <img :src="formatMediaUrl(modal.sceneUrl)" :alt="`Full scene view for ${modal.title}`" class="rounded-xl border border-slate-200 dark:border-slate-800 w-full max-h-72 object-contain bg-slate-950" />
          </div>
        </div>
      </div>
    </div>

    <!-- Historical Backfill Modal -->
    <HistoricalBackfillModal
      :is-open="showBackfillModal"
      @close="showBackfillModal = false"
      @success="fetchLogs"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { ArrowDown, ArrowUp, ArrowUpDown, ClipboardList, Download, RefreshCw, X } from 'lucide-vue-next';
import { useCameraStore } from '../stores/cameraStore';
import { formatDateTime } from '../utils/date';
import formatMediaUrl from '../utils/media';
import HistoricalBackfillModal from '../components/HistoricalBackfillModal.vue';
import SkeletonLoader from '../components/common/SkeletonLoader.vue';
import EmptyState from '../components/common/EmptyState.vue';
import apiClient from '../api/client';
import { usePaginatedResource } from '../composables/usePaginatedResource';

const store = useCameraStore();
const showBackfillModal = ref(false);
const selectedIds = ref([]);
const sortKey = ref('captured_at');
const sortDir = ref('desc');

const filters = ref({
  search: '',
  status: '',
  deviceId: '',
  minSimilarity: ''
});

const {
  items: logs,
  loading,
  pagination,
  fetch: fetchLogsPage,
} = usePaginatedResource((params) => {
  const queryParams = { ...params };
  const searchTerm = String(filters.value.search ?? '').trim();
  if (searchTerm !== '') {
    queryParams.search = searchTerm;
  }
  if (filters.value.status !== '' && filters.value.status !== null && filters.value.status !== undefined) {
    queryParams.verify_status = filters.value.status;
  }
  if (filters.value.deviceId !== '' && filters.value.deviceId !== null && filters.value.deviceId !== undefined) {
    queryParams.device_id = filters.value.deviceId;
  }
  if (filters.value.minSimilarity !== '' && filters.value.minSimilarity !== null && filters.value.minSimilarity !== undefined) {
    queryParams.min_similarity = filters.value.minSimilarity;
  }
  return apiClient.get('/api/access-logs', {
    params: queryParams,
  });
}, { initialPerPage: 15, immediate: false });

function fetchLogs(page = 1) {
  const targetPage = typeof page === 'number' && !Number.isNaN(page) ? page : 1;
  selectedIds.value = [];
  fetchLogsPage(targetPage);
}

const hasActiveFilters = computed(() => {
  return Boolean(
    String(filters.value.search || '').trim() ||
    filters.value.status !== '' ||
    filters.value.deviceId !== '' ||
    filters.value.minSimilarity !== ''
  );
});

function resetFilters() {
  filters.value = { search: '', status: '', deviceId: '', minSimilarity: '' };
  fetchLogs(1);
}

function toggleSort(key) {
  if (sortKey.value === key) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
  } else {
    sortKey.value = key;
    sortDir.value = key === 'captured_at' || key === 'similarity' ? 'desc' : 'asc';
  }
}

function getSortIcon(key) {
  if (sortKey.value !== key) return ArrowUpDown;
  return sortDir.value === 'asc' ? ArrowUp : ArrowDown;
}

function getAriaSort(key) {
  if (sortKey.value !== key) return 'none';
  return sortDir.value === 'asc' ? 'ascending' : 'descending';
}

const sortedLogs = computed(() => {
  const list = [...(logs.value || [])];
  const dir = sortDir.value === 'asc' ? 1 : -1;
  return list.sort((a, b) => {
    let valA;
    let valB;
    switch (sortKey.value) {
      case 'device':
        valA = String(a.device?.name || a.device_id || '').toLowerCase();
        valB = String(b.device?.name || b.device_id || '').toLowerCase();
        return valA.localeCompare(valB) * dir;
      case 'person_name':
        valA = String(a.person_name || 'Unregistered').toLowerCase();
        valB = String(b.person_name || 'Unregistered').toLowerCase();
        return valA.localeCompare(valB) * dir;
      case 'similarity':
        valA = Number(a.similarity ?? -1);
        valB = Number(b.similarity ?? -1);
        return (valA - valB) * dir;
      case 'verify_status':
        valA = Number(a.verify_status ?? 0);
        valB = Number(b.verify_status ?? 0);
        return (valA - valB) * dir;
      default:
        valA = new Date(a.captured_at || 0).getTime();
        valB = new Date(b.captured_at || 0).getTime();
        return (valA - valB) * dir;
    }
  });
});

const allVisibleSelected = computed(() => {
  return sortedLogs.value.length > 0 && sortedLogs.value.every((l) => selectedIds.value.includes(l.id));
});

const someVisibleSelected = computed(() => {
  return selectedIds.value.length > 0 && !allVisibleSelected.value;
});

function toggleSelectAll(event) {
  if (event.target.checked) {
    selectedIds.value = sortedLogs.value.map((l) => l.id);
  } else {
    selectedIds.value = [];
  }
}

function toggleRowSelection(id) {
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((item) => item !== id);
  } else {
    selectedIds.value = [...selectedIds.value, id];
  }
}

function clearSelection() {
  selectedIds.value = [];
}

function exportSelectedCsv() {
  const chosen = sortedLogs.value.filter((l) => selectedIds.value.includes(l.id));
  if (chosen.length === 0) return;
  const headers = ['ID', 'Timestamp', 'Camera', 'Person Name', 'Custom ID', 'Match %', 'Status'];
  const rows = chosen.map((l) => [
    l.id,
    formatDateTime(l.captured_at),
    l.device?.name || l.device_id || '',
    l.person_name || 'Unregistered',
    l.customize_id || '',
    l.similarity ?? '',
    getStatusText(l.verify_status),
  ]);
  const csv = [headers, ...rows]
    .map((r) => r.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(','))
    .join('\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `access-logs-selected-${new Date().toISOString().slice(0, 10)}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

const paginationProgressPercent = computed(() => {
  const total = Number(pagination.value.total || 0);
  const to = Number(pagination.value.to || 0);
  if (total <= 0) return 0;
  return Math.min(100, Math.round((to / total) * 100));
});

const modal = ref({ show: false, snapUrl: '', sceneUrl: '', title: '' });

let debounceTimer = null;
function debouncedFetch() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => fetchLogs(1), 300);
}

function changePage(page) {
  if (page >= 1 && page <= pagination.value.last_page) {
    fetchLogs(page);
  }
}

function getStatusText(status) {
  switch (Number(status)) {
    case 1: return 'Allowed';
    case 2: return 'Rejected';
    case 3: return 'Unregistered';
    default: return 'Captured';
  }
}

function getStatusBadgeClass(status) {
  switch (Number(status)) {
    case 1: return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30';
    case 2: return 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30';
    case 3: return 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30';
    default: return 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700';
  }
}

function openImage(snapUrl, sceneUrl, title) {
  modal.value = { show: true, snapUrl, sceneUrl, title: title || 'Biometric Capture' };
}

onMounted(() => {
  fetchLogs(1);
  if (store.devices.length === 0) {
    store.fetchDevices();
  }
});
</script>
