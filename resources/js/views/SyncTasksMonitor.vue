<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-xl shadow-sm">
      <div>
        <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">Edge Device Sync Outbox Queue</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Monitor background Redis job queue state for personnel biometric provisioning to WAN MQTT edge cameras</p>
      </div>
      <div class="flex items-center gap-2 flex-wrap">
        <button
          type="button"
          @click="retryAllFailed"
          :disabled="retryingAll || failedCount === 0"
          class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 disabled:bg-slate-100 dark:disabled:bg-slate-800 disabled:text-slate-400 dark:disabled:text-slate-500 text-white border border-rose-600 disabled:border-slate-200 dark:disabled:border-slate-700 rounded-lg text-xs font-semibold transition-colors cursor-pointer disabled:cursor-not-allowed inline-flex items-center gap-1.5 shadow-xs"
          title="Re-queue all failed sync tasks across edge cameras"
        >
          <Loader2 v-if="retryingAll" class="w-3.5 h-3.5 shrink-0 animate-spin motion-reduce:animate-none" aria-hidden="true" />
          <RotateCcw v-else class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          <span>{{ retryingAll ? 'Retrying Failed...' : (failedCount > 0 ? `Retry All Failed (${failedCount})` : 'Retry All Failed') }}</span>
        </button>
        <button @click="fetchTasks" class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-medium transition-colors cursor-pointer inline-flex items-center gap-1.5">
          <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          <span>Refresh Tasks</span>
        </button>
      </div>
    </div>

    <!-- Filter Bar -->
    <div class="flex items-center gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-3 rounded-xl shadow-sm">
      <label for="sync-status-filter" class="sr-only">Filter sync tasks by status</label>
      <select id="sync-status-filter" v-model="statusFilter" @change="fetchTasks" aria-label="Filter sync tasks by status" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer">
        <option value="">All Task Statuses</option>
        <option value="PENDING">PENDING</option>
        <option value="PROCESSING">PROCESSING</option>
        <option value="COMPLETED">COMPLETED</option>
        <option value="FAILED">FAILED</option>
      </select>
    </div>

    <!-- Tasks Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-sm">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
          <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
            <tr>
              <th scope="col" class="py-3 px-4">Task ID</th>
              <th scope="col" class="py-3 px-4">Target Camera</th>
              <th scope="col" class="py-3 px-4">Personnel</th>
              <th scope="col" class="py-3 px-4">Operation</th>
              <th scope="col" class="py-3 px-4">Status</th>
              <th scope="col" class="py-3 px-4">Attempts</th>
              <th scope="col" class="py-3 px-4">Last Updated</th>
              <th scope="col" class="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <template v-if="loading">
              <tr v-for="i in 5" :key="`skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-12"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                <td class="py-3 px-4">
                  <div class="space-y-1">
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-32"></div>
                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-20"></div>
                  </div>
                </td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-8"></div></td>
                <td class="py-3 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                <td class="py-3 px-4 text-right"><div class="h-6 bg-slate-200 dark:bg-slate-700 rounded w-16 ml-auto"></div></td>
              </tr>
            </template>
            <tr v-else-if="tasks.length === 0">
              <td colspan="8" class="py-12 text-center text-slate-400 dark:text-slate-400">No sync tasks recorded.</td>
            </tr>
            <tr v-for="task in tasks" :key="task.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
              <td class="py-3 px-4 font-mono text-slate-500 dark:text-slate-400">#{{ task.id }}</td>
              <td class="py-3 px-4 font-mono text-indigo-600 dark:text-indigo-400 font-semibold">{{ task.device?.name || task.device_id }}</td>
              <td class="py-3 px-4">
                <div class="font-semibold text-slate-900 dark:text-slate-100">{{ task.personnel?.name || task.payload?.person_name || (task.personnel_id ? `Person #${task.personnel_id}` : 'Deleted Personnel') }}</div>
                <div class="text-[11px] text-slate-400 dark:text-slate-400 font-mono">CustomID: {{ task.personnel?.customize_id || task.payload?.customize_id || '--' }}</div>
              </td>
              <td class="py-3 px-4 font-mono font-bold" :class="getActionColor(task.action)">{{ task.action }}</td>
              <td class="py-3 px-4">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase tracking-wider" :class="getStatusBadgeClass(task.status)">
                  {{ task.status }}
                </span>
                <div v-if="task.error_message" class="mt-1.5 space-y-1 max-w-sm">
                  <div class="text-[11px] font-mono text-rose-700 dark:text-rose-400 break-words leading-snug" :title="task.error_message">
                    {{ task.error_message }}
                  </div>
                  <div class="text-[11px] text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-md px-2 py-1 leading-snug flex items-start gap-1.5">
                    <AlertCircle class="w-3.5 h-3.5 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                    <span>{{ getErrorRemediationTip(task.error_message) }}</span>
                  </div>
                </div>
              </td>
              <td class="py-3 px-4 font-mono">{{ task.attempts }}</td>
              <td class="py-3 px-4 font-mono text-slate-500 dark:text-slate-400">{{ formatDateTime(task.updated_at) }}</td>
              <td class="py-3 px-4 text-right">
                <button 
                  v-if="task.status === 'FAILED'" 
                  @click="retryTask(task)"
                  :disabled="retryingId === task.id || retryingAll"
                  :aria-label="`Retry sync task #${task.id} for ${task.personnel?.name || 'Personnel'}`"
                  class="px-2.5 py-1 text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 rounded-md transition-colors disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer inline-flex items-center gap-1"
                >
                  <Loader2 v-if="retryingId === task.id" class="w-3 h-3 shrink-0 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                  <RotateCcw v-else class="w-3 h-3 shrink-0" aria-hidden="true" />
                  <span>{{ retryingId === task.id ? 'Retrying...' : 'Retry' }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { RefreshCw, RotateCcw, Loader2, AlertCircle } from 'lucide-vue-next';
import { useCameraStore } from '../stores/cameraStore';
import { formatDateTime } from '../utils/date';
import notify from '../utils/notify';
import apiClient from '../api/client';
import echo from '../echo';

const store = useCameraStore();
const MAX_SYNC_TASKS = 50;
const tasks = ref([]);
const loading = ref(false);
const statusFilter = ref('');
const retryingId = ref(null);
const retryingAll = ref(false);

const failedCount = computed(() => {
  const loadedFailed = tasks.value.filter(t => t.status === 'FAILED').length;
  const statsFailed = store.stats.sync?.failed || 0;
  return Math.max(loadedFailed, statsFailed);
});

async function fetchTasks() {
  loading.value = true;
  try {
    const params = {};
    if (statusFilter.value) {
      params.status = statusFilter.value;
    }
    const res = await apiClient.get('/api/sync-tasks', { params });
    tasks.value = res.data.data || [];
  } catch (err) {
    console.error('Failed to load sync tasks:', err);
  } finally {
    loading.value = false;
  }
}

function handleLiveSyncTaskUpdated(e) {
  if (!e || !e.id) return;
  const index = tasks.value.findIndex(t => String(t.id) === String(e.id));
  if (index !== -1) {
    tasks.value[index] = { ...tasks.value[index], ...e };
  } else if (!statusFilter.value || statusFilter.value === e.status) {
    tasks.value.unshift(e);
    if (tasks.value.length > MAX_SYNC_TASKS) {
      tasks.value.splice(MAX_SYNC_TASKS);
    }
  }
}

async function retryTask(task) {
  retryingId.value = task.id;
  try {
    await apiClient.post(`/api/sync-tasks/${task.id}/retry`);
    notify.success('Task Re-queued', `Sync task #${task.id} has been re-dispatched to the camera-sync queue.`);
    fetchTasks();
    store.fetchStats();
  } catch (err) {
    notify.error('Retry Failed', err.response?.data?.message || 'Failed to re-dispatch sync task');
  } finally {
    retryingId.value = null;
  }
}

async function retryAllFailed() {
  if (retryingAll.value || failedCount.value === 0) return;

  const confirmed = await notify.confirm(
    `Retry All Failed Sync Tasks (${failedCount.value})?`,
    'This will re-queue every failed biometric provisioning task on the WAN MQTT camera-sync queue.',
    'Yes, Retry All Failed',
    'Cancel',
    false
  );

  if (!confirmed) return;

  retryingAll.value = true;
  try {
    const res = await apiClient.post('/api/sync-tasks/retry-failed');
    const count = res.data?.retried_count ?? 0;
    notify.success(
      'Failed Tasks Re-queued',
      res.data?.message || `Re-dispatched ${count} failed sync ${count === 1 ? 'task' : 'tasks'} to the camera-sync queue.`
    );
    await Promise.all([fetchTasks(), store.fetchStats()]);
  } catch (err) {
    notify.error('Bulk Retry Failed', err.response?.data?.message || 'Failed to re-dispatch failed sync tasks.');
  } finally {
    retryingAll.value = false;
  }
}

function getErrorRemediationTip(errorMessage) {
  const msg = String(errorMessage || '').toLowerCase();

  if (msg.includes('464') || msg.includes('get pic feature fail') || msg.includes('feature fail') || msg.includes('extract') || msg.includes('face quality')) {
    return 'Tip: Face image quality is too low or obstructed. Upload a clearer, well-lit front-facing photo in Personnel & Faces before retrying.';
  }
  if (msg.includes('463') || msg.includes('pic size') || msg.includes('too large') || msg.includes('image format') || msg.includes('decode') || msg.includes('no photo')) {
    return 'Tip: Camera rejected the photo format or file size. Re-upload a standard JPEG/PNG face image under 2MB and retry.';
  }
  if (msg.includes('465') || msg.includes('memory') || msg.includes('full') || msg.includes('capacity') || msg.includes('storage') || msg.includes('limit')) {
    return 'Tip: Edge camera face storage is full. Remove unused personnel or wipe stale templates in Camera Devices before retrying.';
  }
  if (msg.includes('466') || msg.includes('duplicate') || msg.includes('already exist') || msg.includes('id exist')) {
    return 'Tip: A conflicting face or Custom ID already exists on the camera. Run a Face Audit on the device before retrying.';
  }
  if (msg.includes('timeout') || msg.includes('timed out') || msg.includes('no ack') || msg.includes('ack')) {
    return 'Tip: Camera did not acknowledge the WAN MQTT command in time. Verify device heartbeat and broker connectivity, then retry.';
  }
  if (msg.includes('offline') || msg.includes('disconnected') || msg.includes('unreachable') || msg.includes('connection refused') || msg.includes('broker')) {
    return 'Tip: Edge camera or MQTT broker is currently unreachable. Confirm the camera shows Online in Camera Devices before retrying.';
  }
  if (msg.includes('401') || msg.includes('403') || msg.includes('unauthorized') || msg.includes('auth')) {
    return 'Tip: Camera authentication failed. Verify the device credentials in Camera Devices configuration.';
  }
  return 'Tip: Verify the camera is online over WAN MQTT and check the personnel photo quality before retrying.';
}

function getActionColor(action) {
  switch (action) {
    case 'ADD': return 'text-emerald-600 dark:text-emerald-400';
    case 'EDIT': return 'text-amber-600 dark:text-amber-400';
    case 'DELETE': return 'text-rose-600 dark:text-rose-400';
    default: return 'text-slate-600 dark:text-slate-300';
  }
}

function getStatusBadgeClass(status) {
  switch (status) {
    case 'COMPLETED': return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30';
    case 'FAILED': return 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30';
    case 'PROCESSING': return 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-500/30';
    default: return 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700';
  }
}

onMounted(() => {
  fetchTasks();
  echo.private('sync-tasks')
    .listen('.SyncTaskUpdated', handleLiveSyncTaskUpdated);
});

onUnmounted(() => {
  echo.private('sync-tasks')
    .stopListening('.SyncTaskUpdated', handleLiveSyncTaskUpdated);
});
</script>
