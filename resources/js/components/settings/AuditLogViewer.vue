<template>
  <div class="space-y-4">
    <!-- Top Filter Bar -->
    <div class="flex flex-col lg:flex-row lg:items-center gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-3 rounded-xl shadow-xs">
      <div class="relative flex-1 w-full">
        <input
          aria-label="Search audit logs"
          v-model="search"
          @input="debouncedFetch"
          type="text"
          placeholder="Search by actor, IP address, or entity ID..."
          class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-9 pr-4 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
        />
        <span class="absolute left-3 top-2.5 text-slate-400 dark:text-slate-500 text-xs">🔍</span>
      </div>

      <div class="flex flex-wrap sm:flex-nowrap items-center gap-2.5 w-full lg:w-auto">
        <select aria-label="Filter by action" v-model="actionFilter" @change="fetchLogs(1)" class="w-full sm:w-36 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-200 cursor-pointer shadow-xs">
          <option value="">All Actions</option>
          <option value="create">Created</option>
          <option value="update">Updated</option>
          <option value="delete">Deleted</option>
          <option value="login">Login</option>
          <option value="logout">Logout</option>
        </select>

        <select aria-label="Filter by entity" v-model="entityFilter" @change="fetchLogs(1)" class="w-full sm:w-40 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs rounded-lg px-3 py-2 text-slate-700 dark:text-slate-200 cursor-pointer shadow-xs">
          <option value="">All Entities</option>
          <option value="Department">Department</option>
          <option value="Designation">Designation</option>
          <option value="Location">Location</option>
          <option value="Device">Device</option>
          <option value="Personnel">Personnel</option>
          <option value="Setting">Setting</option>
          <option value="User">User</option>
        </select>

        <label class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 text-xs font-medium text-slate-700 dark:text-slate-200 cursor-pointer select-none whitespace-nowrap shrink-0">
          <input
            type="checkbox"
            v-model="includeHeartbeats"
            @change="fetchLogs(1)"
            class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5 cursor-pointer"
          />
          <span>Include automated device heartbeats</span>
        </label>

        <button
          type="button"
          @click="fetchLogs(1)"
          aria-label="Refresh audit logs"
          class="px-3 py-2 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold border border-slate-200 dark:border-slate-700 rounded-lg shadow-xs transition-colors cursor-pointer shrink-0"
          title="Refresh logs"
        >
          🔄
        </button>
      </div>
    </div>

    <!-- Data Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
          <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
            <tr>
              <th scope="col" class="py-3 px-4">Timestamp (PHT)</th>
              <th scope="col" class="py-3 px-4">Actor</th>
              <th scope="col" class="py-3 px-4">Action</th>
              <th scope="col" class="py-3 px-4">Target Entity</th>
              <th scope="col" class="py-3 px-4">IP Address</th>
              <th scope="col" class="py-3 px-4 text-right">Details</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800" :aria-busy="loading ? 'true' : 'false'">
            <!-- 5-Row Skeleton Loader (AUD-08) -->
            <template v-if="loading">
              <tr v-for="i in 5" :key="`skel-audit-${i}`" class="animate-pulse motion-reduce:animate-none">
                <td class="py-3 px-4">
                  <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div>
                </td>
                <td class="py-3 px-4">
                  <div class="space-y-1.5">
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div>
                    <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-36"></div>
                  </div>
                </td>
                <td class="py-3 px-4">
                  <div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-16"></div>
                </td>
                <td class="py-3 px-4">
                  <div class="space-y-1.5">
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div>
                    <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-16"></div>
                  </div>
                </td>
                <td class="py-3 px-4">
                  <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div>
                </td>
                <td class="py-3 px-4 text-right">
                  <div class="h-6 bg-slate-200 dark:bg-slate-700 rounded w-20 ml-auto"></div>
                </td>
              </tr>
            </template>
            <tr v-else-if="logs.length === 0">
              <td colspan="6" class="py-12 text-center text-slate-500 dark:text-slate-400">No audit records match the selected criteria.</td>
            </tr>
            <tr v-for="log in logs" :key="log.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
              <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-300">{{ formatTimestamp(log.created_at) }}</td>
              <td class="py-3 px-4">
                <div class="font-bold text-slate-900 dark:text-slate-100">{{ log.user?.name || log.user_name || 'System / Auto' }}</div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">{{ log.user?.email || '' }}</div>
              </td>
              <td class="py-3 px-4">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider"
                  :class="actionBadgeClass(log.action)"
                >
                  {{ log.action }}
                </span>
              </td>
              <td class="py-3 px-4">
                <div class="font-medium text-slate-800 dark:text-slate-200">{{ cleanEntityName(log.auditable_type) }}</div>
                <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400">ID: #{{ log.auditable_id || 'N/A' }}</div>
              </td>
              <td class="py-3 px-4 font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ log.ip_address || '127.0.0.1' }}</td>
              <td class="py-3 px-4 text-right">
                <button
                  type="button"
                  @click="inspectDiff(log)"
                  :aria-label="`Inspect diff for ${log.action} ${cleanEntityName(log.auditable_type)} #${log.auditable_id || log.id}`"
                  class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-indigo-600 dark:text-indigo-400 font-semibold border border-slate-200 dark:border-slate-700 rounded transition-colors shadow-xs cursor-pointer"
                >
                  Inspect Diff
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="p-3 bg-slate-50 dark:bg-slate-800/70 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
        <div>Showing Page {{ pagination.current_page }} of {{ pagination.last_page }} ({{ pagination.total }} records)</div>
        <div class="flex items-center gap-1">
          <button
            @click="fetchLogs(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-2.5 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 rounded disabled:opacity-40 cursor-pointer shadow-xs"
          >
            Previous
          </button>
          <button
            @click="fetchLogs(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page"
            class="px-2.5 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 rounded disabled:opacity-40 cursor-pointer shadow-xs"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- DIFF MODAL -->
    <div
      v-if="selectedLog"
      ref="modalRef"
      role="dialog"
      aria-modal="true"
      aria-labelledby="diff-modal-title"
      tabindex="-1"
      class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4 focus:outline-none"
      @click.self="closeDiffModal"
      @keydown.escape="closeDiffModal"
      @keydown="handleModalKeydown"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-2xl w-full p-6 shadow-2xl max-h-[85vh] flex flex-col space-y-4">
        <div class="flex items-start justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
          <div>
            <h3 id="diff-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Audit Log Details &amp; Change Diff</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ formatTimestamp(selectedLog.created_at) }} &bull; {{ selectedLog.user?.name || 'System' }}</p>
          </div>
          <button
            type="button"
            aria-label="Close diff modal"
            @click="closeDiffModal"
            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold cursor-pointer p-1 rounded focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >
            &times;
          </button>
        </div>

        <div class="flex-1 overflow-y-auto space-y-4 pr-1 text-xs">
          <!-- Metadata -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 bg-slate-50 dark:bg-slate-800/70 p-3 rounded-xl border border-slate-200/80 dark:border-slate-700">
            <div>
              <div class="text-[10px] text-slate-500 dark:text-slate-400 uppercase font-bold">Action</div>
              <div class="font-bold text-slate-800 dark:text-slate-200 capitalize">{{ selectedLog.action }}</div>
            </div>
            <div>
              <div class="text-[10px] text-slate-500 dark:text-slate-400 uppercase font-bold">Entity</div>
              <div class="font-bold text-slate-800 dark:text-slate-200">{{ cleanEntityName(selectedLog.auditable_type) }} #{{ selectedLog.auditable_id }}</div>
            </div>
            <div>
              <div class="text-[10px] text-slate-500 dark:text-slate-400 uppercase font-bold">IP Address</div>
              <div class="font-mono text-slate-800 dark:text-slate-200">{{ selectedLog.ip_address }}</div>
            </div>
            <div>
              <div class="text-[10px] text-slate-500 dark:text-slate-400 uppercase font-bold">User Agent</div>
              <div class="truncate text-slate-600 dark:text-slate-300" :title="selectedLog.user_agent">{{ selectedLog.user_agent || '--' }}</div>
            </div>
          </div>

          <!-- Diff Values -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <h4 class="text-xs font-bold text-rose-700 dark:text-rose-400 mb-1.5 flex items-center gap-1">
                <span>◀</span> Previous State (Old Values)
              </h4>
              <pre class="bg-rose-50/50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 rounded-lg p-3 font-mono text-[11px] text-slate-800 dark:text-slate-200 whitespace-pre-wrap max-h-60 overflow-y-auto">{{ formatJson(selectedLog.old_values) }}</pre>
            </div>

            <div>
              <h4 class="text-xs font-bold text-emerald-700 dark:text-emerald-400 mb-1.5 flex items-center gap-1">
                <span>▶</span> New State (New Values)
              </h4>
              <pre class="bg-emerald-50/50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 rounded-lg p-3 font-mono text-[11px] text-slate-800 dark:text-slate-200 whitespace-pre-wrap max-h-60 overflow-y-auto">{{ formatJson(selectedLog.new_values) }}</pre>
            </div>
          </div>
        </div>

        <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end">
          <button
            type="button"
            @click="closeDiffModal"
            class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-semibold rounded-lg cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >
            Close
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, nextTick, onMounted, onUnmounted } from 'vue';
import apiClient from '../../api/client';
import { formatDateTime } from '../../utils/date';

const search = ref('');
const actionFilter = ref('');
const entityFilter = ref('');
const includeHeartbeats = ref(false);
const loading = ref(false);
const logs = ref([]);
const selectedLog = ref(null);
const modalRef = ref(null);
let previousActiveElement = null;

const FOCUSABLE_SELECTOR = [
  'a[href]:not([tabindex="-1"])',
  'area[href]:not([tabindex="-1"])',
  'input:not([disabled]):not([type="hidden"]):not([tabindex="-1"])',
  'select:not([disabled]):not([tabindex="-1"])',
  'textarea:not([disabled]):not([tabindex="-1"])',
  'button:not([disabled]):not([tabindex="-1"])',
  'iframe:not([tabindex="-1"])',
  'object:not([tabindex="-1"])',
  'embed:not([tabindex="-1"])',
  '[tabindex]:not([tabindex="-1"]):not([disabled])',
  '[contenteditable="true"]:not([tabindex="-1"])',
].join(', ');

function getFocusableElements() {
  if (!modalRef.value) return [];
  const elements = Array.from(modalRef.value.querySelectorAll(FOCUSABLE_SELECTOR));
  return elements.filter((el) => {
    if (el.hasAttribute('disabled') || el.getAttribute('aria-hidden') === 'true') {
      return false;
    }
    const style = window.getComputedStyle ? window.getComputedStyle(el) : null;
    if (style && (style.display === 'none' || style.visibility === 'hidden')) {
      return false;
    }
    const hasSize = el.offsetWidth > 0 || el.offsetHeight > 0 || el.getClientRects().length > 0;
    const isVisibleInTest = style && style.display !== 'none' && style.visibility !== 'hidden';
    return hasSize || isVisibleInTest;
  });
}

function trapFocus(e) {
  if (!modalRef.value) return;

  const focusable = getFocusableElements();
  if (focusable.length === 0) {
    e.preventDefault();
    modalRef.value.focus();
    return;
  }

  const firstElement = focusable[0];
  const lastElement = focusable[focusable.length - 1];
  const isInside = modalRef.value.contains(document.activeElement) && document.activeElement !== modalRef.value;

  if (e.shiftKey) {
    if (!isInside || document.activeElement === firstElement) {
      e.preventDefault();
      lastElement.focus();
    }
  } else {
    if (!isInside || document.activeElement === lastElement) {
      e.preventDefault();
      firstElement.focus();
    }
  }
}

function focusInitialElement() {
  nextTick(() => {
    if (!modalRef.value) return;
    const focusable = getFocusableElements();
    if (focusable.length > 0) {
      focusable[0].focus();
    } else {
      modalRef.value.focus();
    }
  });
}

function restoreFocus() {
  nextTick(() => {
    if (previousActiveElement && typeof previousActiveElement.focus === 'function') {
      if (document.contains(previousActiveElement)) {
        previousActiveElement.focus();
      }
    }
    previousActiveElement = null;
  });
}

function handleModalKeydown(e) {
  if (e.key === 'Tab') {
    trapFocus(e);
  }
}

function handleGlobalKeydown(e) {
  if (!selectedLog.value) return;

  if (e.defaultPrevented) return;

  if (e.key === 'Escape') {
    e.preventDefault();
    closeDiffModal();
    return;
  }

  if (e.key === 'Tab') {
    trapFocus(e);
  }
}

watch(
  () => Boolean(selectedLog.value),
  (isOpen, wasOpen) => {
    if (isOpen && !wasOpen) {
      if (!previousActiveElement) {
        previousActiveElement = document.activeElement;
      }
      focusInitialElement();
    } else if (!isOpen && wasOpen) {
      restoreFocus();
    }
  }
);
const inspectDiff = (log) => {
  previousActiveElement = document.activeElement;
  selectedLog.value = log;
};

const closeDiffModal = () => {
  selectedLog.value = null;
};

const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
});

let debounceTimer = null;
const debouncedFetch = () => {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => fetchLogs(1), 300);
};

const fetchLogs = async (page = 1) => {
  loading.value = true;
  try {
    const res = await apiClient.get('/audit-logs', {
      params: {
        page,
        per_page: 20,
        search: search.value || undefined,
        action: actionFilter.value || undefined,
        auditable_type: entityFilter.value || undefined,
        include_heartbeats: includeHeartbeats.value ? 1 : undefined,
      }
    });

    const data = res.data;
    logs.value = data.data || [];
    pagination.value = {
      current_page: data.current_page || 1,
      last_page: data.last_page || 1,
      total: data.total || 0,
    };
  } catch (err) {
    console.error('Audit logs error', err);
  } finally {
    loading.value = false;
  }
};

const formatTimestamp = (ts) => {
  return formatDateTime(ts);
};

const cleanEntityName = (type) => {
  if (!type) return 'System';
  return type.replace(/^App\\Models\\/, '');
};

const formatJson = (val) => {
  if (!val) return 'None';
  if (typeof val === 'string') {
    try {
      return JSON.stringify(JSON.parse(val), null, 2);
    } catch {
      return val;
    }
  }
  return JSON.stringify(val, null, 2);
};

const actionBadgeClass = (action) => {
  switch (action) {
    case 'create':
    case 'created':
    case 'approved':
      return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30';
    case 'update':
    case 'updated':
      return 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30';
    case 'delete':
    case 'deleted':
    case 'rejected':
      return 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30';
    case 'login':
    case 'logout':
      return 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30';
    default:
      return 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700';
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleGlobalKeydown);
  if (selectedLog.value) {
    previousActiveElement = document.activeElement;
    focusInitialElement();
  }
  fetchLogs();
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleGlobalKeydown);
  restoreFocus();
});
</script>
