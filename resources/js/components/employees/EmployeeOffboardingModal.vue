<template>
  <div
    v-if="show && employee"
    ref="modalRef"
    role="dialog"
    aria-modal="true"
    tabindex="-1"
    aria-labelledby="offboard-modal-title"
    aria-describedby="offboard-modal-desc"
    @click.self="handleClose"
    @keydown.escape="handleClose"
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4 focus:outline-none"
  >
    <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 max-w-lg w-full max-h-[90vh] flex flex-col overflow-hidden">
      <!-- Header -->
      <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-800/70">
        <div class="flex items-center gap-3 min-w-0">
          <div class="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
            <UserMinus class="w-4 h-4" aria-hidden="true" />
          </div>
          <div class="min-w-0">
            <h3 id="offboard-modal-title" class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">
              {{ completedChecklist ? 'Offboarding & Revocation Checklist' : 'Offboard Employee & Revoke Access' }}
            </h3>
            <p id="offboard-modal-desc" class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
              {{ employee.first_name }} {{ employee.last_name || '' }} &bull; {{ employee.employee_code }}
            </p>
          </div>
        </div>
        <button
          type="button"
          @click="handleClose"
          aria-label="Close offboarding dialog"
          class="p-1.5 text-slate-400 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        >
          <X class="w-4 h-4" aria-hidden="true" />
        </button>
      </div>

      <!-- Body -->
      <div class="p-6 overflow-y-auto flex-1 space-y-4 text-xs">
        <!-- Pre-Execution Form -->
        <template v-if="!completedChecklist">
          <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 flex items-start gap-2.5 text-amber-800 dark:text-amber-200">
            <ShieldAlert class="w-4 h-4 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" aria-hidden="true" />
            <div class="leading-relaxed">
              Offboarding atomically revokes active API sessions, detaches access control zones, and dispatches edge camera facial deletion while preserving historical attendance, payroll, and telemetry records.
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="offboard_status" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Offboarding Status
              </label>
              <select
                id="offboard_status"
                ref="statusSelectRef"
                v-model="form.employment_status"
                class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
              >
                <option value="terminated">Terminated</option>
                <option value="resigned">Resigned</option>
                <option value="suspended">Suspended</option>
              </select>
            </div>

            <div>
              <label for="offboard_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Effective Date of Leaving
              </label>
              <input
                id="offboard_date"
                v-model="form.date_of_leaving"
                type="date"
                class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
              />
            </div>
          </div>

          <div>
            <label for="offboard_reason" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
              Revocation Reason
            </label>
            <textarea
              id="offboard_reason"
              v-model="form.reason"
              rows="2"
              maxlength="255"
              placeholder="e.g., Voluntary resignation, contract completion, policy termination..."
              class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 resize-none"
            ></textarea>
          </div>

          <!-- Planned Revocation Checklist -->
          <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/70 p-4 space-y-2.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">
              Automated Revocation Checklist
            </div>
            <ul class="space-y-2 text-slate-700 dark:text-slate-300">
              <li class="flex items-center gap-2">
                <KeyRound class="w-3.5 h-3.5 text-rose-500 dark:text-rose-400 shrink-0" aria-hidden="true" />
                <span>Deactivate user login &amp; revoke all Sanctum API tokens</span>
              </li>
              <li class="flex items-center gap-2">
                <Lock class="w-3.5 h-3.5 text-rose-500 dark:text-rose-400 shrink-0" aria-hidden="true" />
                <span>Detach all Access Control Group zone memberships</span>
              </li>
              <li class="flex items-center gap-2">
                <Camera class="w-3.5 h-3.5 text-rose-500 dark:text-rose-400 shrink-0" aria-hidden="true" />
                <span>
                  Mark biometric face profile revoked &amp; dispatch edge camera <code class="font-mono font-semibold">DELETE</code> sync
                </span>
              </li>
              <li class="flex items-center gap-2">
                <CheckCircle2 class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                <span>Preserve attendance punches, daily records, payroll items &amp; access logs</span>
              </li>
            </ul>
          </div>
        </template>

        <!-- Post-Execution Revocation Checklist & Edge Camera SyncTask Status -->
        <template v-else>
          <div
            role="status"
            aria-live="polite"
            class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 flex items-start gap-2.5 text-emerald-800 dark:text-emerald-200"
          >
            <CheckCircle2 class="w-4 h-4 shrink-0 mt-0.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
            <div>
              <div class="font-bold">Offboarding Completed</div>
              <div class="text-[11px] mt-0.5 opacity-90">
                Status set to <span class="uppercase font-semibold">{{ completedChecklist.employment_status }}</span>
                effective {{ completedChecklist.date_of_leaving }}.
              </div>
            </div>
          </div>

          <div class="rounded-xl border border-slate-200 dark:border-slate-800 divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
            <div class="px-4 py-3 flex items-center justify-between gap-2">
              <span class="text-slate-700 dark:text-slate-300 font-medium">User Account &amp; Sanctum Tokens</span>
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                :class="completedChecklist.user_deactivated
                  ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                  : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
              >
                {{ completedChecklist.user_deactivated
                  ? `Deactivated · ${completedChecklist.tokens_revoked} token(s) revoked`
                  : 'No linked user account' }}
              </span>
            </div>

            <div class="px-4 py-3 flex items-center justify-between gap-2">
              <span class="text-slate-700 dark:text-slate-300 font-medium">Access Control Groups</span>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">
                {{ completedChecklist.access_groups_detached }} group(s) detached
              </span>
            </div>

            <div class="px-4 py-3 flex items-center justify-between gap-2">
              <span class="text-slate-700 dark:text-slate-300 font-medium">Biometric Profile Revocation</span>
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                :class="completedChecklist.personnel_revoked
                  ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                  : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
              >
                {{ completedChecklist.personnel_revoked ? 'Revoked & DELETE Queued' : 'No biometric profile' }}
              </span>
            </div>

            <div class="px-4 py-3 flex items-center justify-between gap-2">
              <span class="text-slate-700 dark:text-slate-300 font-medium">Attendance &amp; Payroll History</span>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                Preserved
              </span>
            </div>
          </div>

          <!-- Edge Camera Deletion SyncTask Status -->
          <div v-if="employee.personnel_id" class="space-y-2">
            <div class="flex items-center justify-between">
              <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                Edge Camera Deletion Sync Tasks
              </span>
              <button
                type="button"
                @click="refreshSyncTasks"
                :disabled="refreshingTasks"
                class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 rounded-lg transition-colors cursor-pointer disabled:opacity-50"
              >
                <RefreshCw
                  class="w-3 h-3"
                  :class="refreshingTasks ? 'animate-spin motion-reduce:animate-none' : ''"
                  aria-hidden="true"
                />
                <span>{{ refreshingTasks ? 'Refreshing...' : 'Refresh Status' }}</span>
              </button>
            </div>

            <div
              v-if="syncTasks.length === 0"
              class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 flex items-center gap-2"
            >
              <Clock class="w-4 h-4 text-amber-500 dark:text-amber-400 shrink-0" aria-hidden="true" />
              <span>Deletion job dispatched to <code class="font-mono">camera-sync</code> queue. Click Refresh Status to view per-device SyncTask progress.</span>
            </div>

            <div v-else class="rounded-xl border border-slate-200 dark:border-slate-800 divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
              <div
                v-for="task in syncTasks"
                :key="task.id"
                class="px-3.5 py-2.5 flex items-center justify-between gap-2"
              >
                <div class="min-w-0">
                  <div class="font-semibold text-slate-900 dark:text-slate-100 truncate">
                    {{ task.device?.name || task.device_id }}
                  </div>
                  <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400">
                    {{ task.device_id }} &bull; {{ task.action }}
                  </div>
                </div>
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border shrink-0"
                  :class="syncStatusClass(task.status)"
                >
                  {{ task.status }}
                </span>
              </div>
            </div>
          </div>
        </template>
      </div>

      <!-- Footer -->
      <div class="px-6 py-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 flex items-center justify-end gap-2">
        <template v-if="!completedChecklist">
          <button
            type="button"
            @click="handleClose"
            class="px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="store.offboarding"
            @click="submitOffboard"
            class="px-4 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 dark:bg-rose-600 dark:hover:bg-rose-500 disabled:opacity-50 rounded-xl shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5"
          >
            <RefreshCw
              v-if="store.offboarding"
              class="w-3.5 h-3.5 animate-spin motion-reduce:animate-none"
              aria-hidden="true"
            />
            <span>{{ store.offboarding ? 'Offboarding...' : 'Confirm Offboarding & Revoke' }}</span>
          </button>
        </template>
        <template v-else>
          <button
            type="button"
            @click="handleClose"
            class="px-4 py-2 text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 rounded-xl shadow-xs transition-colors cursor-pointer"
          >
            Done
          </button>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, watch, nextTick } from 'vue';
import {
  UserMinus,
  ShieldAlert,
  CheckCircle2,
  Clock,
  RefreshCw,
  X,
  KeyRound,
  Camera,
  Lock,
} from 'lucide-vue-next';
import apiClient from '../../api/client';
import { useEmployeeStore } from '../../stores/employeeStore';

const props = defineProps({
  show: Boolean,
  employee: Object,
});

const emit = defineEmits(['close', 'offboarded']);

const store = useEmployeeStore();
const modalRef = ref(null);
const statusSelectRef = ref(null);

const completedChecklist = ref(null);
const syncTasks = ref([]);
const refreshingTasks = ref(false);

const form = reactive({
  employment_status: 'terminated',
  date_of_leaving: new Date().toISOString().slice(0, 10),
  reason: '',
});

watch(
  () => Boolean(props.show && props.employee),
  (isOpen) => {
    if (isOpen) {
      completedChecklist.value = null;
      syncTasks.value = [];
      form.employment_status = 'terminated';
      form.date_of_leaving = props.employee?.date_of_leaving
        ? String(props.employee.date_of_leaving).slice(0, 10)
        : new Date().toISOString().slice(0, 10);
      form.reason = '';
      nextTick(() => {
        statusSelectRef.value?.focus();
      });
    }
  }
);

async function submitOffboard() {
  if (!props.employee || store.offboarding) return;
  try {
    const res = await store.offboardEmployee(props.employee.id, {
      employment_status: form.employment_status,
      date_of_leaving: form.date_of_leaving || undefined,
      reason: form.reason || undefined,
    });
    completedChecklist.value = res?.checklist || {
      employment_status: form.employment_status,
      date_of_leaving: form.date_of_leaving,
      user_deactivated: false,
      tokens_revoked: 0,
      access_groups_detached: 0,
      personnel_revoked: Boolean(props.employee.personnel_id),
      sync_tasks: [],
    };
    syncTasks.value = Array.isArray(completedChecklist.value.sync_tasks)
      ? completedChecklist.value.sync_tasks
      : [];
    emit('offboarded', res);
  } catch (err) {
    console.error('Offboarding error:', err);
  }
}

async function refreshSyncTasks() {
  if (!props.employee?.personnel_id || refreshingTasks.value) return;
  refreshingTasks.value = true;
  try {
    const res = await apiClient.get('/sync-tasks', {
      params: {
        personnel_id: props.employee.personnel_id,
        action: 'DELETE',
        per_page: 25,
      },
    });
    const payload = res.data;
    syncTasks.value = Array.isArray(payload?.data) ? payload.data : (Array.isArray(payload) ? payload : []);
  } catch (err) {
    console.warn('Failed to refresh sync tasks:', err);
  } finally {
    refreshingTasks.value = false;
  }
}

function syncStatusClass(status) {
  switch (String(status || '').toUpperCase()) {
    case 'COMPLETED':
      return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30';
    case 'FAILED':
      return 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30';
    case 'PROCESSING':
      return 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30';
    default:
      return 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30';
  }
}

function handleClose() {
  emit('close');
}
</script>
