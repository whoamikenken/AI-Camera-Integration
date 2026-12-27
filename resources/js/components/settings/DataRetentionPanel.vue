<template>
  <div class="space-y-6">
    <!-- Top Header & Actions -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
      <div class="flex items-start gap-3">
        <div class="p-2 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 shrink-0">
          <ShieldCheck class="w-5 h-5" aria-hidden="true" />
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Data Retention &amp; Biometric Privacy</h3>
          <p class="text-xs text-slate-500 dark:text-slate-400">
            Configure automated daily retention pruning policies (BIPA / GDPR / PH DPA) and execute right-to-erasure requests.
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          @click="fetchRetentionSettings"
          :disabled="loading"
          class="px-3 py-2 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-medium border border-slate-200 dark:border-slate-700 rounded-lg shadow-xs transition-colors cursor-pointer disabled:opacity-50 inline-flex items-center gap-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        >
          <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin motion-reduce:animate-none': loading }" aria-hidden="true" />
          <span>Refresh</span>
        </button>
        <button
          type="button"
          @click="resetRetentionDefaults"
          :disabled="loading || saving"
          class="px-3 py-2 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 text-xs font-semibold border border-rose-200 dark:border-rose-500/30 rounded-lg shadow-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
        >
          Reset Defaults
        </button>
        <button
          type="button"
          @click="saveRetentionSettings"
          :disabled="saving || !hasChanges"
          class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-sm transition-all inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900"
        >
          <span v-if="saving" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin motion-reduce:animate-none"></span>
          <Save v-else class="w-3.5 h-3.5" aria-hidden="true" />
          <span>{{ saving ? 'Saving...' : 'Save Retention Policies' }}</span>
        </button>
      </div>
    </div>

    <!-- Automated Pruning Schedule Notice -->
    <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-4 flex items-start gap-3">
      <Clock class="w-4 h-4 text-indigo-600 dark:text-indigo-400 mt-0.5 shrink-0" aria-hidden="true" />
      <div class="text-xs text-slate-600 dark:text-slate-300 space-y-1">
        <p class="font-semibold text-slate-800 dark:text-slate-200">
          Scheduled Daily Pruning (<code class="font-mono text-[11px] px-1.5 py-0.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-indigo-700 dark:text-indigo-300">model:prune</code>)
        </p>
        <p class="text-slate-600 dark:text-slate-300">
          Expired records and their stored biometric snapshot images (for Stranger Snaps and Access Logs) are purged automatically every day. Set any retention window to <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">0</span> to disable automatic pruning for that table.
        </p>
      </div>
    </div>

    <!-- Retention Policy Form Card -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 shadow-xs space-y-5">
      <div class="border-b border-slate-100 dark:border-slate-800 pb-3">
        <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
          <Database class="w-4 h-4 text-indigo-600 dark:text-indigo-400" aria-hidden="true" />
          <span>Automated Retention Windows (Days)</span>
        </h4>
        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
          Controls how long telemetry, snapshots, sync logs, and audit trails are retained before mass pruning.
        </p>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <div
          v-for="field in retentionFields"
          :key="field.key"
          class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 rounded-xl p-4 flex flex-col justify-between gap-3"
        >
          <div>
            <div class="flex items-center justify-between gap-2">
              <label :for="field.inputId" class="block text-xs font-bold text-slate-900 dark:text-slate-100">
                {{ field.label }}
              </label>
              <span
                v-if="field.cleansMedia"
                class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30"
              >
                + Media Purge
              </span>
            </div>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
              {{ field.description }}
            </p>
          </div>

          <div>
            <div class="flex items-center gap-2">
              <input
                :id="field.inputId"
                v-model.number="settings[field.key]"
                type="number"
                min="0"
                max="3650"
                step="1"
                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
              />
              <span class="text-xs font-medium text-slate-600 dark:text-slate-300 shrink-0">days</span>
            </div>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5">
              Default: <span class="font-mono font-semibold text-slate-700 dark:text-slate-200">{{ field.defaultDays }}d</span>
              <span v-if="Number(settings[field.key]) === 0" class="ml-1.5 text-amber-700 dark:text-amber-300 font-semibold">(Pruning disabled)</span>
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Biometric Right-to-Erasure Tool -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 shadow-xs space-y-5">
      <div class="border-b border-slate-100 dark:border-slate-800 pb-3">
        <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
          <UserX class="w-4 h-4 text-rose-600 dark:text-rose-400" aria-hidden="true" />
          <span>Biometric Right-to-Erasure (PII &amp; Edge Template Purge)</span>
        </h4>
        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
          Anonymizes personal identifiers, purges stored face photos and access log snapshots, revokes consent metadata, dispatches edge camera DELETE sync commands, and logs a compliance audit record.
        </p>
      </div>

      <form @submit.prevent="executeErasure" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label for="erasure-subject-type" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
              Subject Type
            </label>
            <select
              id="erasure-subject-type"
              v-model="erasureForm.subjectType"
              class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer"
            >
              <option value="personnel">Personnel (Face Library / Employee)</option>
              <option value="visitor">Visitor Profile</option>
            </select>
          </div>

          <div>
            <label for="erasure-subject-id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
              {{ erasureForm.subjectType === 'personnel' ? 'Personnel Record ID *' : 'Visitor Record ID *' }}
            </label>
            <input
              id="erasure-subject-id"
              v-model.number="erasureForm.subjectId"
              type="number"
              min="1"
              required
              placeholder="e.g. 42"
              class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
          </div>

          <div>
            <label for="erasure-reason" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
              Compliance / Request Reason
            </label>
            <input
              id="erasure-reason"
              v-model="erasureForm.reason"
              type="text"
              maxlength="500"
              placeholder="e.g. Data Subject Erasure Request #DSR-2026-01"
              class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
            />
          </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2">
          <p class="text-xs text-slate-500 dark:text-slate-400">
            This action is irreversible. Historical attendance/visit counts are preserved without personal identifiers.
          </p>
          <button
            type="submit"
            :disabled="erasing || !erasureForm.subjectId"
            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 dark:bg-rose-600 dark:hover:bg-rose-500 text-white text-xs font-semibold rounded-lg shadow-sm transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900"
          >
            <span v-if="erasing" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin motion-reduce:animate-none"></span>
            <Trash2 v-else class="w-3.5 h-3.5" aria-hidden="true" />
            <span>{{ erasing ? 'Erasing Biometrics...' : 'Erase Biometrics & PII' }}</span>
          </button>
        </div>
      </form>

      <!-- Last Erasure Receipt -->
      <div
        v-if="lastErasureResult"
        role="status"
        aria-live="polite"
        class="bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 rounded-xl p-4 text-xs text-emerald-800 dark:text-emerald-200 space-y-1.5"
      >
        <div class="font-bold flex items-center gap-1.5">
          <CheckCircle2 class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>Erasure Completed ({{ lastErasureResult.subject_type }} #{{ lastErasureResult.subject_id }})</span>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 text-[11px]">
          <div>Photos Purged: <span class="font-mono font-bold">{{ lastErasureResult.photos_purged }}</span></div>
          <div>Logs Anonymized: <span class="font-mono font-bold">{{ lastErasureResult.access_logs_anonymized }}</span></div>
          <div>Edge DELETE Queued: <span class="font-mono font-bold">{{ lastErasureResult.edge_sync_dispatched ? 'Yes' : 'None needed' }}</span></div>
          <div>Timestamp: <span class="font-mono">{{ formatTimestamp(lastErasureResult.erased_at) }}</span></div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { ShieldCheck, RefreshCw, Save, Clock, Database, UserX, Trash2, CheckCircle2 } from 'lucide-vue-next';
import apiClient from '../../api/client';
import notify from '../../utils/notify';

const loading = ref(false);
const saving = ref(false);
const erasing = ref(false);
const lastErasureResult = ref(null);

const retentionFields = [
  {
    key: 'retention.stranger_snaps_days',
    inputId: 'retention-stranger-snaps-days',
    label: 'Stranger Snapshots',
    defaultDays: 30,
    cleansMedia: true,
    description: 'Retains unrecognized face capture rows and deletes stored face/scene images upon expiry.',
  },
  {
    key: 'retention.access_logs_days',
    inputId: 'retention-access-logs-days',
    label: 'Access & Verification Logs',
    defaultDays: 365,
    cleansMedia: true,
    description: 'Retains biometric verification telemetry and purges associated snapshot images when pruned.',
  },
  {
    key: 'retention.device_commands_days',
    inputId: 'retention-device-commands-days',
    label: 'Device Command History',
    defaultDays: 30,
    cleansMedia: false,
    description: 'Retains MQTT/HTTP downlink command tickets and hardware acknowledgement payloads.',
  },
  {
    key: 'retention.sync_tasks_days',
    inputId: 'retention-sync-tasks-days',
    label: 'Sync Outbox Tasks',
    defaultDays: 30,
    cleansMedia: false,
    description: 'Retains edge camera personnel provisioning and deletion outbox queue records.',
  },
  {
    key: 'retention.audit_logs_days',
    inputId: 'retention-audit-logs-days',
    label: 'System Audit Logs',
    defaultDays: 365,
    cleansMedia: false,
    description: 'Retains administrative, security, and compliance audit trail entries before scheduled pruning.',
  },
];

const defaultSettings = {
  'retention.stranger_snaps_days': 30,
  'retention.access_logs_days': 365,
  'retention.device_commands_days': 30,
  'retention.sync_tasks_days': 30,
  'retention.audit_logs_days': 365,
};

const settings = ref({ ...defaultSettings });
const originalSettings = ref({ ...defaultSettings });

const erasureForm = ref({
  subjectType: 'personnel',
  subjectId: null,
  reason: '',
});

const hasChanges = computed(() => {
  return JSON.stringify(settings.value) !== JSON.stringify(originalSettings.value);
});

const fetchRetentionSettings = async () => {
  loading.value = true;
  try {
    const res = await apiClient.get('/settings');
    const data = res.data?.data || res.data || {};
    const merged = { ...defaultSettings };

    if (typeof data === 'object') {
      const retentionGroup = data.retention;
      if (Array.isArray(retentionGroup)) {
        retentionGroup.forEach((item) => {
          if (item.key && Object.prototype.hasOwnProperty.call(merged, item.key)) {
            merged[item.key] = Number(item.value);
          }
        });
      }
    }

    settings.value = merged;
    originalSettings.value = JSON.parse(JSON.stringify(merged));
  } catch (err) {
    console.warn('Retention settings fetch error (using defaults):', err);
  } finally {
    loading.value = false;
  }
};

const saveRetentionSettings = async () => {
  saving.value = true;
  try {
    const payload = retentionFields.map((field) => ({
      key: field.key,
      value: Math.max(0, Number.parseInt(settings.value[field.key], 10) || 0),
      type: 'integer',
    }));

    await apiClient.put('/settings/bulk', { settings: payload });
    payload.forEach((item) => {
      settings.value[item.key] = item.value;
    });
    originalSettings.value = JSON.parse(JSON.stringify(settings.value));
    notify.toast('Data retention policies updated successfully.', 'success');
  } catch (err) {
    notify.error('Save Failed', err.response?.data?.message || 'Unable to update retention policies.');
  } finally {
    saving.value = false;
  }
};

const resetRetentionDefaults = async () => {
  const confirmed = await notify.confirm(
    'Reset Retention Policies',
    'Restore all data retention windows to their global default values?',
    'Yes, Reset',
    'Cancel',
    true
  );
  if (!confirmed) return;

  saving.value = true;
  try {
    await apiClient.post('/settings/reset', { group: 'retention' });
    await fetchRetentionSettings();
    notify.toast('Retention policies reset to defaults.', 'success');
  } catch (err) {
    notify.error('Reset Failed', err.response?.data?.message || 'Unable to reset retention policies.');
  } finally {
    saving.value = false;
  }
};

const executeErasure = async () => {
  const id = Number(erasureForm.value.subjectId);
  if (!id || id < 1) return;

  const subjectLabel = erasureForm.value.subjectType === 'personnel' ? `Personnel #${id}` : `Visitor #${id}`;
  const confirmed = await notify.confirm(
    `Erase Biometrics for ${subjectLabel}?`,
    `This will permanently anonymize PII, purge stored facial photos and snapshots, and dispatch a DELETE command to all edge cameras for ${subjectLabel}.`,
    'Yes, Erase Permanently',
    'Cancel',
    true
  );
  if (!confirmed) return;

  erasing.value = true;
  lastErasureResult.value = null;

  try {
    const endpoint = erasureForm.value.subjectType === 'personnel'
      ? `/personnel/${id}/erase-biometrics`
      : `/visitors/${id}/erase-biometrics`;

    const res = await apiClient.post(endpoint, {
      reason: erasureForm.value.reason || undefined,
    });

    lastErasureResult.value = res.data?.data?.erasure || null;
    erasureForm.value.subjectId = null;
    erasureForm.value.reason = '';
    notify.toast(res.data?.message || 'Biometric data erased successfully.', 'success');
  } catch (err) {
    notify.error('Erasure Failed', err.response?.data?.message || `Failed to erase biometrics for ${subjectLabel}.`);
  } finally {
    erasing.value = false;
  }
};

const formatTimestamp = (iso) => {
  if (!iso) return '--';
  try {
    return new Date(iso).toLocaleString();
  } catch {
    return iso;
  }
};

onMounted(() => {
  fetchRetentionSettings();
});
</script>
