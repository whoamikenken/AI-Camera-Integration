<template>
  <div class="space-y-6">
    <!-- Top Stream Control Bar -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
      <div class="flex items-start sm:items-center gap-3 min-w-0">
        <div class="relative flex h-3.5 w-3.5 shrink-0 mt-1 sm:mt-0">
          <span v-if="store.wsConnected" class="animate-ping motion-reduce:animate-none absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
          <span :class="store.wsConnected ? 'bg-emerald-500' : 'bg-rose-500'" class="relative inline-flex rounded-full h-3.5 w-3.5"></span>
        </div>
        <div class="min-w-0">
          <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100 flex flex-wrap items-center gap-2">
            <span>Live Vision Telemetry Stream</span>
            <span class="text-xs px-2.5 py-0.5 rounded-full font-mono font-medium whitespace-nowrap shrink-0" :class="store.wsConnected ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30'">
              {{ store.wsConnected ? 'Reverb Connected' : 'Reconnecting...' }}
            </span>
          </h2>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Streaming live biometric verifications and edge AI vision telemetry</p>
        </div>
      </div>

      <div class="flex items-center gap-2 sm:gap-3 w-full sm:w-auto flex-wrap sm:flex-nowrap justify-start sm:justify-end">
        <!-- Audio Alert Toggle -->
        <button 
          type="button"
          role="switch"
          :aria-checked="store.soundEnabled"
          aria-label="Toggle audio alerts"
          @click="store.soundEnabled = !store.soundEnabled"
          class="min-h-[40px] sm:min-h-[34px] px-3 py-1.5 text-xs font-medium rounded-lg border transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer shadow-xs focus:outline-none focus:ring-2 focus:ring-indigo-500"
          :class="store.soundEnabled ? 'bg-indigo-50 dark:bg-indigo-500/15 border-indigo-200 dark:border-indigo-500/30 text-indigo-700 dark:text-indigo-300' : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-50 dark:hover:bg-slate-700'"
        >
          <Volume2 v-if="store.soundEnabled" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          <VolumeX v-else class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          <span>Audio Alert: {{ store.soundEnabled ? 'ON' : 'OFF' }}</span>
        </button>

        <!-- Stream Filter -->
        <select 
          :value="statusFilter" 
          @change="statusFilter = $event.target.value; onFilterChange()" 
          aria-label="Filter events by verification status"
          class="min-h-[40px] sm:min-h-[34px] flex-1 sm:flex-none bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-1.5 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs cursor-pointer"
        >
          <option value="all">All Events</option>
          <option value="1">Allowed (Whitelisted)</option>
          <option value="2">Rejected / Denied</option>
          <option value="3">Not Registered</option>
        </select>

        <!-- Refresh Button -->
        <button 
          @click="fetchLogs(currentPage)" 
          aria-label="Refresh telemetry logs"
          class="min-h-[40px] min-w-[40px] sm:min-h-[34px] sm:min-w-[34px] px-2.5 py-1.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-medium flex items-center justify-center transition-colors shadow-xs cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
          title="Refresh Logs"
        >
          <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
        </button>
      </div>
    </div>

    <!-- Main Live Access Telemetry Feed -->
    <div class="space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 flex items-center gap-2">
          Verification Feed ({{ totalLogs }})
        </h3>
        <div class="flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400">
          <span v-if="currentPage === 1" class="flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-medium">
            <span class="inline-block w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping motion-reduce:animate-none"></span>
            Live Auto-Updating
          </span>
          <span v-else class="text-slate-500 dark:text-slate-400 font-mono">Page {{ currentPage }} of {{ lastPage }}</span>
        </div>
      </div>

      <div 
        v-if="loading" 
        class="grid grid-cols-1 md:grid-cols-2 gap-3" 
        aria-busy="true" 
        aria-label="Loading telemetry logs"
      >
        <div 
          v-for="i in 6" 
          :key="i"
          class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 flex items-center justify-between gap-4 animate-pulse motion-reduce:animate-none shadow-xs"
        >
          <div class="flex items-center gap-4 min-w-0 flex-1">
            <div class="w-16 h-16 rounded-lg bg-slate-200 dark:bg-slate-700 shrink-0"></div>
            <div class="space-y-2 flex-1">
              <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-1/2"></div>
              <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-3/4"></div>
              <div class="h-2 bg-slate-100 dark:bg-slate-800 rounded w-1/3"></div>
            </div>
          </div>
          <div class="h-6 w-20 bg-slate-200 dark:bg-slate-700 rounded-full"></div>
        </div>
      </div>

      <div v-else-if="sortedLogs.length === 0" class="bg-white dark:bg-slate-900 border border-dashed border-slate-300 dark:border-slate-700 rounded-xl p-12 text-center text-slate-500 dark:text-slate-400 shadow-xs">
        <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 mb-3">
          <Video class="w-6 h-6" aria-hidden="true" />
        </div>
        <div class="font-medium text-slate-800 dark:text-slate-200">Awaiting Telemetry Events</div>
        <div class="text-xs mt-1 text-slate-500 dark:text-slate-400">Events published to MQTT topic <code class="text-indigo-600 dark:text-indigo-400 font-mono font-semibold">mqtt/face/+/Rec</code> will appear here instantly.</div>
      </div>

      <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div 
          v-for="log in sortedLogs" 
          :key="log.id || log.captured_at"
          class="border rounded-xl p-3.5 sm:p-4 transition-all hover:shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 relative group"
          :class="getCardBorderClass(log.verify_status)"
        >
          <div class="flex items-start sm:items-center gap-3 sm:gap-4 min-w-0 flex-1">
            <!-- Face Thumbnail (Unobstructed) -->
            <button 
              type="button"
              @click="openImageModal(log.snap_pic_url, log.scene_pic_url, log.person_name)"
              :aria-label="`Inspect snapshot for ${log.person_name || 'Unregistered Person'}`"
              class="relative w-14 h-14 sm:w-16 sm:h-16 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              <img v-if="log.snap_pic_url" :src="formatMediaUrl(log.snap_pic_url)" :alt="`Snapshot of ${log.person_name || 'person'}`" width="64" height="64" loading="lazy" decoding="async" class="w-full h-full object-cover hover:scale-105 transition-transform" />
              <div v-else class="w-full h-full flex items-center justify-center text-xs text-slate-500 dark:text-slate-400 font-mono">NO PIC</div>
            </button>

            <!-- Details -->
            <div class="min-w-0 flex-1 space-y-1">
              <!-- Mobile-only top status row so person name never truncates to 3 chars -->
              <div class="flex sm:hidden items-center justify-between gap-2">
                <span 
                  class="px-2.5 py-0.5 text-[11px] font-bold rounded-full uppercase tracking-wider whitespace-nowrap shadow-xs"
                  :class="getStatusBadgeClass(log.verify_status)"
                >
                  {{ getStatusText(log.verify_status) }}
                </span>
                <button 
                  v-if="log.scene_pic_url"
                  @click="openImageModal(log.snap_pic_url, log.scene_pic_url, log.person_name)"
                  :aria-label="`View full scene context for ${log.person_name || 'person'}`"
                  class="min-h-[36px] text-xs font-medium text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-slate-700 transition-colors shadow-xs cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
                  Scene
                </button>
              </div>

              <!-- Person Name & Metadata Pills -->
              <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span class="font-semibold text-slate-900 dark:text-slate-100 text-sm sm:text-base leading-snug break-words">{{ log.person_name || 'Unregistered Person' }}</span>
                <span v-if="log.customize_id" class="text-[11px] px-1.5 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 rounded font-mono shrink-0 border border-slate-200 dark:border-slate-700">ID: {{ log.customize_id }}</span>
                <span
                  v-if="log.is_no_mask === 1"
                  class="text-[10px] px-2 py-0.5 rounded-full font-bold uppercase tracking-wider whitespace-nowrap bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-500/40"
                >
                  No Mask
                </span>
              </div>

              <!-- Camera & Clean Single-Line Timestamp -->
              <div class="text-xs text-slate-500 dark:text-slate-400 flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-x-3 gap-y-0.5">
                <span class="whitespace-nowrap">Camera: <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ log.device_id }}</strong></span>
                <span class="whitespace-nowrap text-[11px] sm:text-xs">Captured: <span class="text-slate-700 dark:text-slate-300 font-mono">{{ formatDateTime(log.captured_at) }}</span></span>
              </div>

              <!-- Similarity Bar -->
              <div v-if="log.similarity" class="pt-0.5 flex items-center gap-2">
                <div class="w-28 bg-slate-100 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden border border-slate-200 dark:border-slate-700">
                  <div 
                    class="h-full rounded-full transition-all"
                    :class="log.similarity >= 80 ? 'bg-emerald-500' : 'bg-amber-500'"
                    :style="{ width: `${log.similarity}%` }"
                  ></div>
                </div>
                <span class="text-[11px] font-mono font-semibold whitespace-nowrap" :class="log.similarity >= 80 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'">
                  {{ log.similarity }}% match
                </span>
              </div>
            </div>
          </div>

          <!-- Desktop Status Badge -->
          <div class="hidden sm:flex shrink-0 flex-col items-end gap-2">
            <span 
              class="px-3 py-1 text-xs font-bold rounded-full uppercase tracking-wider whitespace-nowrap shadow-xs"
              :class="getStatusBadgeClass(log.verify_status)"
            >
              {{ getStatusText(log.verify_status) }}
            </span>
            <button 
              v-if="log.scene_pic_url"
              @click="openImageModal(log.snap_pic_url, log.scene_pic_url, log.person_name)"
              :aria-label="`View full scene context for ${log.person_name || 'person'}`"
              class="min-h-[32px] text-xs text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-slate-700 transition-colors shadow-xs cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              Scene
            </button>
          </div>
        </div>
      </div>

      <!-- Pagination Control Bar -->
      <div v-if="totalLogs > 0" class="flex flex-col sm:flex-row items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl text-xs text-slate-600 dark:text-slate-400 shadow-xs mt-4">
        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-3">
          <span>Showing <strong class="text-slate-900 dark:text-slate-100 font-mono">{{ fromCount }}</strong> to <strong class="text-slate-900 dark:text-slate-100 font-mono">{{ toCount }}</strong> of <strong class="text-slate-900 dark:text-slate-100 font-mono">{{ totalLogs }}</strong> telemetry logs</span>
          <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
            <span>Show:</span>
            <select :value="perPage" @change="perPage = Number($event.target.value); onPerPageChange()" aria-label="Items per page" class="min-h-[36px] sm:min-h-[32px] bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-2.5 py-1 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-indigo-500 cursor-pointer">
              <option :value="10">10</option>
              <option :value="20">20</option>
              <option :value="50">50</option>
            </select>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button 
            :disabled="currentPage === 1 || loading" 
            @click="goToPage(currentPage - 1)"
            class="min-h-[40px] sm:min-h-[34px] px-3.5 py-1.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 disabled:hover:bg-white dark:disabled:hover:bg-slate-800 text-slate-700 dark:text-slate-200 rounded-lg border border-slate-200 dark:border-slate-700 transition-colors flex items-center gap-1.5 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed"
          >
            <span>&larr;</span> Previous
          </button>
          
          <span class="min-h-[40px] sm:min-h-[34px] px-3 py-1.5 bg-slate-50 dark:bg-slate-800 rounded-lg border border-slate-200 dark:border-slate-700 font-mono text-slate-700 dark:text-slate-200 font-medium inline-flex items-center">
            {{ currentPage }} / {{ lastPage }}
          </span>

          <button 
            :disabled="currentPage === lastPage || loading" 
            @click="goToPage(currentPage + 1)"
            class="min-h-[40px] sm:min-h-[34px] px-3.5 py-1.5 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 disabled:hover:bg-white dark:disabled:hover:bg-slate-800 text-slate-700 dark:text-slate-200 rounded-lg border border-slate-200 dark:border-slate-700 transition-colors flex items-center gap-1.5 font-medium shadow-xs cursor-pointer disabled:cursor-not-allowed"
          >
            Next <span>&rarr;</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Image Inspection Modal -->
    <div 
      v-if="modal.show" 
      role="dialog"
      aria-modal="true"
      aria-labelledby="image-modal-title"
      @keydown.escape="modal.show = false"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm" 
      @click.self="modal.show = false"
    >
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-3xl w-full p-6 space-y-4 max-h-[90vh] overflow-y-auto shadow-2xl animate-in fade-in zoom-in-95 duration-150 motion-reduce:animate-none">
        <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
          <h3 id="image-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">{{ modal.title }} - High Resolution Snapshot</h3>
          <button 
            @click="modal.show = false" 
            aria-label="Close image inspection dialog"
            class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg font-bold cursor-pointer p-1 rounded focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >&times;</button>
        </div>
        <div class="grid grid-cols-1 gap-4">
          <div v-if="modal.snapUrl" class="space-y-2">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">Face Snapshot (Crop)</div>
            <img :src="formatMediaUrl(modal.snapUrl)" alt="High resolution facial crop" class="rounded-xl border border-slate-200 dark:border-slate-800 w-full max-h-72 object-contain bg-slate-950" />
          </div>
          <div v-if="modal.sceneUrl" class="space-y-2">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">Context Scene View</div>
            <img :src="formatMediaUrl(modal.sceneUrl)" alt="Wide-angle scene context" class="rounded-xl border border-slate-200 dark:border-slate-800 w-full max-h-72 object-contain bg-slate-950" />
          </div>
        </div>
        <div class="flex justify-end pt-2">
          <button @click="modal.show = false" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg border border-slate-300 dark:border-slate-700 cursor-pointer transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500">Close</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Volume2, VolumeX, RefreshCw, Video } from 'lucide-vue-next';
import { useCameraStore } from '../stores/cameraStore';
import { formatDateTime } from '../utils/date';
import formatMediaUrl from '../utils/media';
import apiClient from '../api/client';

const store = useCameraStore();
const MAX_FEED_BUFFER = 50;
const statusFilter = ref('all');
const perPage = ref(10);
const currentPage = ref(1);
const totalLogs = ref(0);
const lastPage = ref(1);
const fromCount = ref(0);
const toCount = ref(0);
const loading = ref(false);
let pollTimer = null;
let fetchInFlight = false;

const logs = ref([]);

function revokeLogObjectUrls(item) {
  if (!item || typeof item !== 'object' || typeof URL === 'undefined' || typeof URL.revokeObjectURL !== 'function') {
    return;
  }
  ['snap_pic_url', 'scene_pic_url', 'objectUrl'].forEach((field) => {
    const val = item[field];
    if (typeof val === 'string' && val.startsWith('blob:')) {
      try {
        URL.revokeObjectURL(val);
      } catch (e) {
        // ignore
      }
    }
  });
}

const modal = ref({
  show: false,
  snapUrl: '',
  sceneUrl: '',
  title: ''
});

function normalizeLogItem(log) {
  if (!log || typeof log !== 'object') return log;
  const rawTimestamp = log.captured_at || log.created_at;
  const parsed = rawTimestamp ? Date.parse(rawTimestamp) : 0;
  const _timestampMs = Number.isNaN(parsed) ? 0 : parsed;
  if (log._timestampMs === _timestampMs) {
    return log;
  }
  return { ...log, _timestampMs };
}

// Always order logs with recent logs on top (pre-parsed epoch descending)
const sortedLogs = computed(() => {
  return [...logs.value].sort((a, b) => {
    const timeA = a._timestampMs ?? 0;
    const timeB = b._timestampMs ?? 0;
    if (timeB !== timeA) {
      return timeB - timeA;
    }
    return (Number(b.id) || 0) - (Number(a.id) || 0);
  });
});

function hydrateFromStoreLiveLogs() {
  if (!store.liveLogs || store.liveLogs.length === 0) return false;
  const filtered = store.liveLogs
    .filter(l => l && (statusFilter.value === 'all' || String(l.verify_status) === String(statusFilter.value)))
    .map(normalizeLogItem)
    .sort((a, b) => {
      const timeA = a._timestampMs ?? 0;
      const timeB = b._timestampMs ?? 0;
      if (timeB !== timeA) return timeB - timeA;
      return (Number(b.id) || 0) - (Number(a.id) || 0);
    });
  const limit = Math.min(perPage.value, MAX_FEED_BUFFER);
  logs.value = filtered.slice(0, limit);
  const storeTotal = store.recentLogsMeta?.total ?? store.liveLogsMeta?.total ?? filtered.length;
  totalLogs.value = Math.max(storeTotal, filtered.length);
  currentPage.value = 1;
  lastPage.value = Math.max(1, Math.ceil(totalLogs.value / perPage.value));
  fromCount.value = logs.value.length > 0 ? 1 : 0;
  toCount.value = logs.value.length;
  return true;
}

async function fetchLogs(page = 1, silent = false) {
  if (fetchInFlight && silent) return;
  fetchInFlight = true;
  if (!silent) {
    loading.value = true;
  }
  try {
    const params = {
      page,
      per_page: perPage.value,
    };
    if (statusFilter.value !== 'all') {
      params.verify_status = statusFilter.value;
    }

    const res = await apiClient.get('/api/access-logs', { params });
    const fetchedLogs = (res.data.data || []).map(normalizeLogItem);

    if (page === 1) {
      const mergedMap = new Map();
      fetchedLogs.forEach(l => {
        if (l && (l.id || l.captured_at)) {
          const key = l.id ? String(l.id) : `${l.captured_at}_${l.device_id}`;
          mergedMap.set(key, l);
        }
      });
      store.liveLogs.forEach(l => {
        if (l && (l.id || l.captured_at) && (statusFilter.value === 'all' || String(l.verify_status) === String(statusFilter.value))) {
          const key = l.id ? String(l.id) : `${l.captured_at}_${l.device_id}`;
          const existing = mergedMap.get(key);
          mergedMap.set(key, normalizeLogItem(existing ? { ...existing, ...l } : l));
        }
      });
      const merged = Array.from(mergedMap.values()).sort((a, b) => {
        const timeA = a._timestampMs ?? 0;
        const timeB = b._timestampMs ?? 0;
        if (timeB !== timeA) return timeB - timeA;
        return (Number(b.id) || 0) - (Number(a.id) || 0);
      });
      const limit = Math.min(perPage.value, MAX_FEED_BUFFER);
      logs.value.forEach(revokeLogObjectUrls);
      logs.value = merged.slice(0, limit);
    } else {
      logs.value.forEach(revokeLogObjectUrls);
      logs.value = fetchedLogs.slice(0, MAX_FEED_BUFFER);
    }

    currentPage.value = res.data.current_page || 1;
    lastPage.value = res.data.last_page || 1;
    totalLogs.value = res.data.total || 0;
    fromCount.value = res.data.from || 0;
    toCount.value = res.data.to || 0;
  } catch (err) {
    console.error('Failed to fetch telemetry logs:', err);
  } finally {
    fetchInFlight = false;
    if (!silent) {
      loading.value = false;
    }
  }
}

function goToPage(page) {
  if (page >= 1 && page <= lastPage.value) {
    fetchLogs(page);
  }
}

function onFilterChange() {
  currentPage.value = 1;
  fetchLogs(1);
}

function onPerPageChange() {
  currentPage.value = 1;
  fetchLogs(1);
}

// Watch shallow reference for real-time incoming websocket logs in cameraStore
watch(
  () => store.liveLogs,
  (newLiveLogs) => {
    if (!newLiveLogs || newLiveLogs.length === 0) return;
    if (currentPage.value !== 1) return;

    const latestLog = normalizeLogItem(newLiveLogs[0]);
    if (!latestLog) return;

    if (statusFilter.value === 'all' || String(latestLog.verify_status) === String(statusFilter.value)) {
      const index = logs.value.findIndex(
        l => (l.id && String(l.id) === String(latestLog.id)) ||
             (l._timestampMs > 0 && l._timestampMs === latestLog._timestampMs && String(l.device_id) === String(latestLog.device_id))
      );
      if (index !== -1) {
        logs.value[index] = normalizeLogItem({ ...logs.value[index], ...latestLog });
      } else {
        logs.value = [latestLog, ...logs.value];
        totalLogs.value++;
        const limit = Math.min(perPage.value, MAX_FEED_BUFFER);
        while (logs.value.length > limit) {
          const evicted = logs.value.pop();
          revokeLogObjectUrls(evicted);
        }
      }
    }
  },
  { immediate: true }
);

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

function getCardBorderClass(status) {
  switch (Number(status)) {
    case 1: return 'bg-white dark:bg-slate-900 border-emerald-200/80 dark:border-emerald-500/30 hover:border-emerald-300 dark:hover:border-emerald-500/50';
    case 2: return 'bg-rose-50/20 dark:bg-rose-950/25 border-rose-200 dark:border-rose-500/30 hover:border-rose-300 dark:hover:border-rose-500/50';
    case 3: return 'bg-white dark:bg-slate-900 border-amber-200/80 dark:border-amber-500/30 hover:border-amber-300 dark:hover:border-amber-500/50';
    default: return 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700';
  }
}

function openImageModal(snapUrl, sceneUrl, title) {
  modal.value = {
    show: true,
    snapUrl,
    sceneUrl,
    title: title || 'Biometric Capture'
  };
}

const handleKeydown = (e) => {
  if (e.key === 'Escape' && modal.value.show) {
    modal.value.show = false;
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleKeydown);
  // Avoid redundant initial GET /api/access-logs when cameraStore already hydrated or has an initial fetch in flight
  if (store.liveLogs && store.liveLogs.length > 0 && statusFilter.value === 'all') {
    hydrateFromStoreLiveLogs();
  } else if (store.recentLogsLoading || store.liveLogsLoading) {
    loading.value = true;
    const stopWatch = watch(
      () => store.recentLogsLoading || store.liveLogsLoading,
      (isStoreLoading) => {
        if (!isStoreLoading) {
          stopWatch();
          loading.value = false;
          if (!hydrateFromStoreLiveLogs()) {
            fetchLogs(1);
          }
        }
      }
    );
  } else {
    fetchLogs(1);
  }
  if (pollTimer) clearInterval(pollTimer);
  pollTimer = setInterval(() => {
    if (store.wsConnected) return;
    if (currentPage.value === 1) {
      fetchLogs(1, true);
    }
  }, 4000);
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeydown);
  if (pollTimer) clearInterval(pollTimer);
  logs.value.forEach(revokeLogObjectUrls);
});
</script>
