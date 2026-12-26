<template>
  <div 
    v-if="isOpen" 
    ref="modalRef"
    tabindex="-1"
    role="dialog"
    aria-modal="true"
    aria-labelledby="backfill-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm focus:outline-none" 
    @click.self="close" 
    @keydown.escape="close"
  >
    <div 
      class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-xl w-full p-6 space-y-5 shadow-2xl"
    >
      <!-- Modal Header -->
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3.5">
        <div>
          <h3 id="backfill-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
            <span>📥 Camera Log Historical Backfill</span>
          </h3>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
            Retrieve missing camera verification logs or stranger captures from onboard flash storage for selected date ranges
          </p>
        </div>
        <button 
          type="button" 
          @click="close" 
          aria-label="Close modal" 
          class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-xl font-bold cursor-pointer p-1 rounded focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
          &times;
        </button>
      </div>

      <!-- Form Content -->
      <div class="space-y-4 text-xs">
        <!-- Info Banner -->
        <div class="bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 p-3 rounded-xl text-indigo-900 dark:text-indigo-200 leading-relaxed flex items-start gap-2.5">
          <span class="text-base shrink-0">💡</span>
          <div>
            <strong>How Backfill Works:</strong> The hub sends HTTP POST <code class="font-mono text-indigo-700 dark:text-indigo-300">/action/ManualPushRecords</code> or <code class="font-mono text-indigo-700 dark:text-indigo-300">/action/ManualPushSnaps</code> commands to the edge camera. The camera then queries its local storage and streams historical logs back to the hub.
          </div>
        </div>

        <!-- Target Camera Selection -->
        <div>
          <label for="backfill-device" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Target Camera Device *</label>
          <select 
            id="backfill-device"
            v-model="form.deviceId" 
            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs font-mono"
          >
            <option value="all">🌐 All Active Camera Devices ({{ activeDevicesCount }})</option>
            <option v-for="device in store.devices" :key="device.id" :value="device.id">
              {{ device.name }} ({{ device.device_id }} - {{ device.ip_address }})
            </option>
          </select>
        </div>

        <!-- Log Type Selection -->
        <fieldset class="border-0 p-0 m-0">
          <legend class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Log Type to Backfill *</legend>
          <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Log Type">
            <button 
              type="button" 
              role="radio"
              :aria-checked="form.logType === 'both'"
              @click="form.logType = 'both'"
              class="py-2 px-3 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer"
              :class="form.logType === 'both' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
            >
              <span>🔄 All Logs</span>
            </button>
            <button 
              type="button" 
              role="radio"
              :aria-checked="form.logType === 'records'"
              @click="form.logType = 'records'"
              class="py-2 px-3 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer"
              :class="form.logType === 'records' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
            >
              <span>👥 Verification</span>
            </button>
            <button 
              type="button" 
              role="radio"
              :aria-checked="form.logType === 'snaps'"
              @click="form.logType = 'snaps'"
              class="py-2 px-3 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer"
              :class="form.logType === 'snaps' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
            >
              <span>🎭 Strangers</span>
            </button>
          </div>
        </fieldset>

        <!-- Quick Date Range Presets -->
        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label class="font-semibold text-slate-700 dark:text-slate-300">Quick Date Presets</label>
            <span class="text-[10px] text-slate-400 dark:text-slate-400 font-mono">Asia/Manila (UTC+8)</span>
          </div>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            <button 
              type="button" 
              @click="applyPreset('today')"
              class="py-1.5 px-2 bg-slate-100 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-700 dark:hover:text-indigo-300 text-slate-700 dark:text-slate-200 font-medium rounded-lg border border-slate-200 dark:border-slate-700 transition-colors text-center text-[11px] cursor-pointer"
            >
              📅 Today
            </button>
            <button 
              type="button" 
              @click="applyPreset('yesterday')"
              class="py-1.5 px-2 bg-slate-100 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-700 dark:hover:text-indigo-300 text-slate-700 dark:text-slate-200 font-medium rounded-lg border border-slate-200 dark:border-slate-700 transition-colors text-center text-[11px] cursor-pointer"
            >
              📅 Yesterday
            </button>
            <button 
              type="button" 
              @click="applyPreset('7days')"
              class="py-1.5 px-2 bg-slate-100 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-700 dark:hover:text-indigo-300 text-slate-700 dark:text-slate-200 font-medium rounded-lg border border-slate-200 dark:border-slate-700 transition-colors text-center text-[11px] cursor-pointer"
            >
              📅 Last 7 Days
            </button>
            <button 
              type="button" 
              @click="applyPreset('30days')"
              class="py-1.5 px-2 bg-slate-100 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-700 dark:hover:text-indigo-300 text-slate-700 dark:text-slate-200 font-medium rounded-lg border border-slate-200 dark:border-slate-700 transition-colors text-center text-[11px] cursor-pointer"
            >
              📅 Last 30 Days
            </button>
          </div>
        </div>

        <!-- Date & Time Inputs -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-3.5 rounded-xl">
          <div>
            <label for="backfill-start-time" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Start Date &amp; Time (TimeS) *</label>
            <input 
              id="backfill-start-time"
              v-model="form.timeS" 
              type="datetime-local" 
              class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" 
            />
          </div>
          <div>
            <label for="backfill-end-time" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">End Date &amp; Time (TimeE) *</label>
            <input 
              id="backfill-end-time"
              v-model="form.timeE" 
              type="datetime-local" 
              class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" 
            />
          </div>
        </div>

        <!-- Webhook Callback Address Field -->
        <div>
          <label for="backfill-callback" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Webhook Callback Address (SubscribeAddr)</label>
          <input 
            id="backfill-callback"
            v-model="form.subscribeAddr" 
            type="text" 
            placeholder="e.g. http://192.168.1.50:8080 or http://192.168.1.8:8085"
            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs" 
          />
          <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Re-streams historical logs to this reachable IPv4 callback endpoint via HTTP Subscribe.</p>
        </div>

        <!-- Progress Output Banner -->
        <div v-if="statusMessage" class="p-3 rounded-xl text-xs font-mono border" :class="statusSuccess ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-800 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-800 dark:text-rose-300 border-rose-200 dark:border-rose-500/30'">
          {{ statusMessage }}
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-800">
        <button 
          type="button" 
          @click="close" 
          class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg border border-slate-300 dark:border-slate-700 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-slate-400"
        >
          Cancel
        </button>

        <button 
          type="button" 
          @click="submitBackfill" 
          :disabled="loading"
          class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm disabled:opacity-50 transition-all flex items-center gap-2 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
          <svg v-if="loading" class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          <span v-if="loading" class="sr-only" role="status" aria-live="polite">Requesting historical backfill...</span>
          <span>{{ loading ? 'Requesting Backfill...' : '🚀 Start Historical Backfill' }}</span>
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue';
import { useCameraStore } from '../stores/cameraStore';
import notify from '../utils/notify';
import apiClient from '../api/client';

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false
  },
  initialDevice: {
    type: [Object, String, Number],
    default: null
  }
});

const emit = defineEmits(['close', 'success']);

const modalRef = ref(null);
let previousActiveElement = null;

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'area[href]',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  'button:not([disabled])',
  'iframe',
  'object',
  'embed',
  '[tabindex]:not([tabindex="-1"]):not([disabled])',
  '[contenteditable="true"]',
].join(', ');

function getFocusableElements() {
  if (!modalRef.value) return [];
  const elements = Array.from(modalRef.value.querySelectorAll(FOCUSABLE_SELECTOR));
  return elements.filter((el) => {
    return (
      el.offsetWidth > 0 ||
      el.offsetHeight > 0 ||
      el.getClientRects().length > 0
    ) && window.getComputedStyle(el).visibility !== 'hidden';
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

  if (e.shiftKey) {
    if (document.activeElement === firstElement || document.activeElement === modalRef.value || !modalRef.value.contains(document.activeElement)) {
      e.preventDefault();
      lastElement.focus();
    }
  } else {
    if (document.activeElement === lastElement || document.activeElement === modalRef.value || !modalRef.value.contains(document.activeElement)) {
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

function handleGlobalKeydown(e) {
  if (!props.isOpen) return;

  if (e.key === 'Escape') {
    close();
    return;
  }

  if (e.key === 'Tab') {
    trapFocus(e);
  }
}

const store = useCameraStore();
const loading = ref(false);
const statusMessage = ref('');
const statusSuccess = ref(true);

const form = ref({
  deviceId: 'all',
  logType: 'both', // 'both', 'records', 'snaps'
  timeS: '',
  timeE: '',
  subscribeAddr: window.location.origin
});

const activeDevicesCount = computed(() => store.devices.length);

watch(() => props.isOpen, (isOpen, wasOpen) => {
  if (isOpen) {
    statusMessage.value = '';
    if (props.initialDevice) {
      if (typeof props.initialDevice === 'object' && props.initialDevice.id) {
        form.value.deviceId = props.initialDevice.id;
      } else {
        form.value.deviceId = props.initialDevice;
      }
    } else {
      form.value.deviceId = 'all';
    }
    if (!form.value.timeS || !form.value.timeE) {
      applyPreset('today');
    }
    if (!wasOpen) {
      previousActiveElement = document.activeElement;
      focusInitialElement();
    }
  } else if (!isOpen && wasOpen) {
    restoreFocus();
  }
}, { immediate: true });

onMounted(() => {
  window.addEventListener('keydown', handleGlobalKeydown);
  if (props.isOpen) {
    previousActiveElement = document.activeElement;
    focusInitialElement();
  }
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleGlobalKeydown);
  restoreFocus();
});

function close() {
  emit('close');
}

function formatDateForInput(d) {
  const pad = (n) => String(n).padStart(2, '0');
  const year = d.getFullYear();
  const month = pad(d.getMonth() + 1);
  const day = pad(d.getDate());
  const hours = pad(d.getHours());
  const minutes = pad(d.getMinutes());
  return `${year}-${month}-${day}T${hours}:${minutes}`;
}

function applyPreset(preset) {
  const now = new Date();
  const end = new Date(now);

  let start = new Date(now);

  if (preset === 'today') {
    start.setHours(0, 0, 0, 0);
  } else if (preset === 'yesterday') {
    start.setDate(start.getDate() - 1);
    start.setHours(0, 0, 0, 0);
    end.setDate(end.getDate() - 1);
    end.setHours(23, 59, 59, 999);
  } else if (preset === '7days') {
    start.setDate(start.getDate() - 7);
    start.setHours(0, 0, 0, 0);
  } else if (preset === '30days') {
    start.setDate(start.getDate() - 30);
    start.setHours(0, 0, 0, 0);
  }

  form.value.timeS = formatDateForInput(start);
  form.value.timeE = formatDateForInput(end);
}

function formatApiTime(dtStr) {
  if (!dtStr) return '';
  const trimmed = dtStr.trim();
  if (trimmed.length === 16) {
    return `${trimmed}:00`;
  }
  return trimmed;
}

async function submitBackfill() {
  if (!form.value.timeS || !form.value.timeE) {
    notify.warning('Date Range Required', 'Please select both start and end dates.');
    return;
  }

  const timeSFormatted = formatApiTime(form.value.timeS);
  const timeEFormatted = formatApiTime(form.value.timeE);

  if (new Date(timeSFormatted) >= new Date(timeEFormatted)) {
    notify.warning('Invalid Date Range', 'Start date must be before end date.');
    return;
  }

  // Determine target devices list
  let targets = [];
  if (form.value.deviceId === 'all') {
    targets = [...store.devices];
  } else {
    const found = store.devices.find(d => String(d.id) === String(form.value.deviceId));
    if (found) {
      targets = [found];
    }
  }

  if (targets.length === 0) {
    notify.warning('No Camera Selected', 'Please register or select a valid camera device.');
    return;
  }

  loading.value = true;
  statusMessage.value = '';

  let successCount = 0;
  let totalCalls = 0;
  let errors = [];

  for (const dev of targets) {
    const devName = dev.name || dev.device_id;

    // 1. Dispatch ManualPushRecords if requested
    if (form.value.logType === 'both' || form.value.logType === 'records') {
      totalCalls++;
      try {
        const res = await apiClient.post(`/api/devices/${dev.id}/manual-push-records`, {
          time_s: timeSFormatted,
          time_e: timeEFormatted,
          subscribe_addr: form.value.subscribeAddr
        });
        if (res.data.success) {
          successCount++;
        } else {
          errors.push(`${devName} (Records): ${res.data.error || 'Camera rejected command'}`);
        }
      } catch (err) {
        errors.push(`${devName} (Records): ${err.response?.data?.message || err.message}`);
      }
    }

    // 2. Dispatch ManualPushSnaps if requested
    if (form.value.logType === 'both' || form.value.logType === 'snaps') {
      totalCalls++;
      try {
        const res = await apiClient.post(`/api/devices/${dev.id}/manual-push-snaps`, {
          time_s: timeSFormatted,
          time_e: timeEFormatted,
          subscribe_addr: form.value.subscribeAddr
        });
        if (res.data.success) {
          successCount++;
        } else {
          errors.push(`${devName} (Snaps): ${res.data.error || 'Camera rejected command'}`);
        }
      } catch (err) {
        errors.push(`${devName} (Snaps): ${err.response?.data?.message || err.message}`);
      }
    }
  }

  loading.value = false;

  if (successCount > 0) {
    statusSuccess.value = true;
    statusMessage.value = `✓ Successfully dispatched ${successCount}/${totalCalls} backfill request(s) for period ${timeSFormatted} to ${timeEFormatted}. Cameras are streaming records back to the hub.`;
    notify.success('Backfill Requested', `Dispatched backfill stream command to ${targets.length} camera(s).`);
    emit('success');
  } else {
    statusSuccess.value = false;
    statusMessage.value = `❌ Failed to trigger backfill: ${errors.join('; ')}`;
    notify.error('Backfill Command Failed', errors[0] || 'Cameras rejected backfill commands.');
  }
}
</script>
