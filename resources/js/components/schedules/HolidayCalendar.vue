<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
      <div>
        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 tracking-tight">Holiday Calendar</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
          Manage official public non-working holidays, company observances, and optional floaters.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <!-- View Toggle (Month Grid vs List Table) -->
        <div class="flex items-center bg-slate-100 dark:bg-slate-800 p-1 rounded-xl border border-slate-200 dark:border-slate-700">
          <button
            type="button"
            @click="store.setCalendarView('month')"
            class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all cursor-pointer"
            :class="store.calendarViewMode === 'month' ? 'bg-white dark:bg-indigo-600 text-indigo-700 dark:text-white border border-slate-200/80 dark:border-indigo-500 shadow-xs' : 'border border-transparent text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
          >
            🗓️ Month
          </button>
          <button
            type="button"
            @click="store.setCalendarView('list')"
            class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all cursor-pointer"
            :class="store.calendarViewMode === 'list' ? 'bg-white dark:bg-indigo-600 text-indigo-700 dark:text-white border border-slate-200/80 dark:border-indigo-500 shadow-xs' : 'border border-transparent text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
          >
            📋 List
          </button>
        </div>

        <button
          v-if="canManageSchedules"
          type="button"
          @click="showSyncPublicModal = true"
          :disabled="store.saving"
          class="px-3.5 py-2 text-xs font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 border border-rose-200 dark:border-rose-500/30 rounded-xl shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-50"
        >
          <span aria-hidden="true">🇵🇭</span> Sync Public Holidays
        </button>

        <button
          type="button"
          @click="openCreateModal"
          class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5"
        >
          <Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Add Holiday
        </button>
      </div>
    </div>

    <!-- Calendar Month Navigation Bar -->
    <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2">
        <button
          @click="store.navigateMonth(-1)"
          aria-label="Previous month"
          class="p-2 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl cursor-pointer transition-colors"
          title="Previous Month"
        >
          ◀
        </button>
        <span class="text-sm font-bold text-slate-900 dark:text-slate-100 font-mono">
          {{ monthNames[store.calendarMonth] }} {{ store.calendarYear }}
        </span>
        <button
          @click="store.navigateMonth(1)"
          aria-label="Next month"
          class="p-2 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl cursor-pointer transition-colors"
          title="Next Month"
        >
          ▶
        </button>
        <button
          @click="store.setToday"
          class="ml-2 px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg cursor-pointer border border-slate-200 dark:border-slate-700"
        >
          Today
        </button>
      </div>

      <!-- Legend -->
      <div class="flex flex-wrap items-center gap-3 text-[10px]">
        <button
          type="button"
          @click="handlePublicHolidayLabelClick"
          class="flex items-center gap-1 text-rose-700 dark:text-rose-400 font-medium cursor-pointer select-none bg-transparent border-0 p-0 focus:outline-none"
        >
          <span class="w-2.5 h-2.5 rounded-full bg-rose-500" aria-hidden="true"></span> Public Holiday
        </button>
        <span class="flex items-center gap-1 text-indigo-700 dark:text-indigo-400 font-medium">
          <span class="w-2.5 h-2.5 rounded-full bg-indigo-500" aria-hidden="true"></span> Company Observance
        </span>
        <span class="flex items-center gap-1 text-amber-700 dark:text-amber-400 font-medium">
          <span class="w-2.5 h-2.5 rounded-full bg-amber-500" aria-hidden="true"></span> Optional / Floater
        </span>
      </div>
    </div>

    <!-- View Mode A: Native 7-Column Month Grid -->
    <div v-if="store.calendarViewMode === 'month'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
      <div class="overflow-x-auto">
        <div class="min-w-[600px]">
          <!-- Weekday Headers -->
          <div role="row" class="grid grid-cols-7 border-b border-slate-200 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-800/70 text-center py-2.5 text-xs font-bold text-slate-600 dark:text-slate-300">
            <div role="columnheader" aria-label="Sunday">Sun</div>
            <div role="columnheader" aria-label="Monday">Mon</div>
            <div role="columnheader" aria-label="Tuesday">Tue</div>
            <div role="columnheader" aria-label="Wednesday">Wed</div>
            <div role="columnheader" aria-label="Thursday">Thu</div>
            <div role="columnheader" aria-label="Friday">Fri</div>
            <div role="columnheader" aria-label="Saturday">Sat</div>
          </div>

          <!-- Days Grid -->
          <div class="grid grid-cols-7 divide-x divide-y divide-slate-100 dark:divide-slate-800 min-h-[480px]">
            <div
              v-for="(day, idx) in calendarDays"
              :key="idx"
              class="p-2 min-h-[90px] flex flex-col justify-between transition-colors relative"
              :class="[
                !day.currentMonth ? 'bg-slate-50/40 dark:bg-slate-950/50 text-slate-300 dark:text-slate-600' : 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200',
                day.isWeekend && day.currentMonth ? 'bg-slate-50/20 dark:bg-slate-800/30' : '',
                day.isToday ? 'ring-2 ring-indigo-500/50 ring-inset bg-indigo-50/10 dark:bg-indigo-500/10' : ''
              ]"
            >
              <div class="flex items-center justify-between">
                <span
                  class="text-xs font-bold rounded-full w-6 h-6 flex items-center justify-center"
                  :class="day.isToday ? 'bg-indigo-600 text-white' : ''"
                >
                  {{ day.dayNum }}
                </span>
              </div>

              <!-- Holiday Chips on this date -->
              <div class="space-y-1 mt-1 flex-1 overflow-y-auto max-h-16">
                <button
                  v-for="h in day.holidays"
                  :key="h.id"
                  type="button"
                  @click="editHoliday(h)"
                  :aria-label="`Edit holiday ${h.name}`"
                  class="w-full text-left p-1 rounded-md text-[10px] font-bold border truncate cursor-pointer transition-transform hover:scale-[1.02]"
                  :class="holidayChipClass(h.type)"
                  :title="h.name + (h.is_recurring ? ' (Annual Recurring)' : '')"
                >
                  {{ h.name }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- View Mode B: Holiday List View Table -->
    <div v-else class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50/80 dark:bg-slate-800/70 border-b border-slate-200/80 dark:border-slate-800 text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
            <tr>
              <th scope="col" class="px-5 py-3.5">Holiday Name</th>
              <th scope="col" class="px-4 py-3.5">Date</th>
              <th scope="col" class="px-4 py-3.5">Category</th>
              <th scope="col" class="px-4 py-3.5">Recurrence</th>
              <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <!-- Structured Empty State -->
            <tr v-if="store.holidays.length === 0">
              <td colspan="5" class="py-12 text-center text-slate-500 dark:text-slate-400">
                <div class="flex flex-col items-center justify-center gap-2">
                  <span class="text-3xl" aria-hidden="true">🗓️</span>
                  <span class="font-medium text-slate-700 dark:text-slate-200 text-sm">No holidays found for {{ store.calendarYear }}</span>
                  <span class="text-slate-400 dark:text-slate-500 text-xs">There are no official public or company holidays configured for this year.</span>
                  <button
                    type="button"
                    @click="openCreateModal"
                    :aria-label="`Add new holiday for ${store.calendarYear}`"
                    class="mt-2 px-3.5 py-1.5 bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 text-xs font-semibold rounded-lg border border-indigo-200 dark:border-indigo-500/30 transition-colors cursor-pointer inline-flex items-center gap-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                  >
                    <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Add Holiday</span>
                  </button>
                </div>
              </td>
            </tr>

            <template v-else>
              <tr
                v-for="h in store.holidays"
                :key="h.id"
                class="hover:bg-slate-50/60 dark:hover:bg-slate-800/80 transition-colors"
              >
                <td class="px-5 py-3.5 font-bold text-slate-900 dark:text-slate-100">{{ h.name }}</td>
                <td class="px-4 py-3.5 font-mono text-slate-700 dark:text-slate-300">{{ h.date }}</td>
                <td class="px-4 py-3.5">
                  <span
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border"
                    :class="holidayChipClass(h.type)"
                  >
                    {{ h.type }}
                  </span>
                </td>
                <td class="px-4 py-3.5 text-slate-500 dark:text-slate-400">
                  {{ h.is_recurring ? '🔄 Annual Recurring' : 'Single Event' }}
                </td>
                <td class="px-5 py-3.5 text-right space-x-1">
                  <button
                    type="button"
                    @click="editHoliday(h)"
                    :aria-label="`Edit holiday ${h.name} (${h.date})`"
                    class="p-1.5 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 rounded-lg cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                  >
                    <span aria-hidden="true">✏️</span>
                  </button>
                  <button
                    type="button"
                    @click="deleteHoliday(h)"
                    :aria-label="`Delete holiday ${h.name} (${h.date})`"
                    class="p-1.5 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 rounded-lg cursor-pointer focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    <span aria-hidden="true">🗑️</span>
                  </button>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Create / Edit Holiday Modal -->
    <div
      v-if="showModal"
      class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="holiday-modal-title"
      tabindex="-1"
      @keydown.escape="showModal = false"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
          <h3 id="holiday-modal-title" class="text-sm font-bold text-slate-900 dark:text-slate-100">
            {{ isEditing ? 'Edit Holiday' : 'Add New Holiday' }}
          </h3>
          <button
            type="button"
            @click="showModal = false"
            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer"
            aria-label="Close dialog"
          >
            ✕
          </button>
        </div>

        <form @submit.prevent="saveHoliday" class="space-y-4 text-xs">
          <div class="space-y-3">
            <div>
              <label for="holiday_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Holiday Name <span class="text-rose-500">*</span>
              </label>
              <input
                id="holiday_name"
                v-model="form.name"
                type="text"
                placeholder="e.g. Independence Day"
                class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                required
                aria-required="true"
              />
            </div>

            <div>
              <label for="holiday_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Holiday Date <span class="text-rose-500">*</span>
              </label>
              <input
                id="holiday_date"
                v-model="form.date"
                type="date"
                class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                required
                aria-required="true"
              />
            </div>

            <div>
              <label for="holiday_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Holiday Category
              </label>
              <select
                id="holiday_type"
                v-model="form.type"
                class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"
              >
                <option value="public">Public Holiday (Official)</option>
                <option value="company">Company Holiday</option>
                <option value="optional">Optional / Floater</option>
              </select>
            </div>

            <div class="pt-1">
              <div class="inline-flex items-center gap-2 cursor-pointer">
                <input
                  id="holiday_is_recurring"
                  v-model="form.is_recurring"
                  type="checkbox"
                  class="rounded text-indigo-600"
                />
                <label for="holiday_is_recurring" class="font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                  Repeats Annually on this Month &amp; Day
                </label>
              </div>
            </div>
          </div>

          <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
            <button
              type="button"
              @click="showModal = false"
              class="px-3 py-1.5 text-xs text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              class="px-4 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl cursor-pointer shadow-xs"
            >
              {{ isEditing ? 'Save Changes' : 'Create Holiday' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Import Philippine Public Holidays Confirmation Modal -->
    <div
      v-if="showSyncPublicModal"
      class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="sync-public-holidays-title"
      tabindex="-1"
      @keydown.escape="closeSyncPublicModal"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
          <h3 id="sync-public-holidays-title" class="text-sm font-bold text-slate-900 dark:text-slate-100">
            Import Philippine Public Holidays
          </h3>
          <button
            type="button"
            @click="closeSyncPublicModal"
            :disabled="store.saving"
            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer disabled:opacity-50"
            aria-label="Close dialog"
          >
            ✕
          </button>
        </div>

        <div class="space-y-2 text-xs text-slate-600 dark:text-slate-300">
          <p>
            Do you want to pull the official <strong class="text-slate-900 dark:text-slate-100">Philippines (PH)</strong> public holidays for
            <strong class="font-mono text-slate-900 dark:text-slate-100">{{ store.calendarYear }}</strong> and add any missing entries to the calendar?
          </p>
          <p class="text-[11px] text-slate-500 dark:text-slate-400">
            Existing holidays on the same date (including annual recurring entries) will be skipped automatically to avoid duplicates.
          </p>
        </div>

        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
          <button
            type="button"
            @click="closeSyncPublicModal"
            :disabled="store.saving"
            class="px-3 py-1.5 text-xs text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl cursor-pointer disabled:opacity-50"
          >
            Cancel
          </button>
          <button
            type="button"
            @click="confirmSyncPublicHolidays"
            :disabled="store.saving"
            class="px-4 py-1.5 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-xl cursor-pointer shadow-xs disabled:opacity-60 inline-flex items-center gap-1.5"
          >
            <span v-if="store.saving">Pulling...</span>
            <span v-else>Pull &amp; Add Holidays</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import { useScheduleStore } from '../../stores/scheduleStore';
import { useAuthStore } from '../../stores/authStore';
import notify from '../../utils/notify';

const store = useScheduleStore();
const authStore = useAuthStore();
const canManageSchedules = computed(() => authStore.hasPermission('schedules.manage'));
const showModal = ref(false);
const showSyncPublicModal = ref(false);
const editingId = ref(null);
const isEditing = computed(() => !!editingId.value);

const publicLabelClickCount = ref(0);
let publicLabelClickTimer = null;

function handlePublicHolidayLabelClick() {
  clearTimeout(publicLabelClickTimer);
  publicLabelClickCount.value += 1;

  if (publicLabelClickCount.value >= 5) {
    publicLabelClickCount.value = 0;
    showSyncPublicModal.value = true;
    return;
  }

  publicLabelClickTimer = setTimeout(() => {
    publicLabelClickCount.value = 0;
  }, 2000);
}

function closeSyncPublicModal() {
  if (!store.saving) {
    showSyncPublicModal.value = false;
  }
}

async function confirmSyncPublicHolidays() {
  try {
    await store.syncPublicHolidays(store.calendarYear, authStore.user?.organization_id ?? null);
    showSyncPublicModal.value = false;
  } catch {
    // Error notification is handled in the store action
  }
}

function handleKeyDown(e) {
  if (e.key === 'Escape') {
    if (showSyncPublicModal.value && !store.saving) {
      showSyncPublicModal.value = false;
    } else if (showModal.value) {
      showModal.value = false;
    }
  }
}

const monthNames = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December'
];

const form = reactive({
  name: '',
  date: new Date().toISOString().slice(0, 10),
  type: 'public',
  is_recurring: false,
});

onMounted(() => {
  store.fetchHolidays();
  window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
  clearTimeout(publicLabelClickTimer);
  window.removeEventListener('keydown', handleKeyDown);
});

// Compute 35-42 calendar days for current month view
const calendarDays = computed(() => {
  const year = store.calendarYear;
  const month = store.calendarMonth;

  const firstDayOfMonth = new Date(year, month, 1).getDay(); // 0 = Sun
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const daysInPrevMonth = new Date(year, month, 0).getDate();

  const days = [];
  const todayStr = new Date().toISOString().slice(0, 10);

  // 1. Previous month trailing days
  for (let i = firstDayOfMonth - 1; i >= 0; i--) {
    const d = daysInPrevMonth - i;
    const dateStr = `${month === 0 ? year - 1 : year}-${String(month === 0 ? 12 : month).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    days.push({
      dayNum: d,
      currentMonth: false,
      isWeekend: false,
      isToday: dateStr === todayStr,
      date: dateStr,
      holidays: store.holidaysMap[dateStr] || [],
    });
  }

  // 2. Current month days
  for (let d = 1; d <= daysInMonth; d++) {
    const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    const dayOfWeek = new Date(year, month, d).getDay();
    const isWeekend = dayOfWeek === 0 || dayOfWeek === 6;

    // Check exact date or annual recurrence
    const monthDay = `${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    const matchedHolidays = store.holidays.filter(h => {
      if (h.date === dateStr) return true;
      if (h.is_recurring && h.date && h.date.slice(5) === monthDay) return true;
      return false;
    });

    days.push({
      dayNum: d,
      currentMonth: true,
      isWeekend,
      isToday: dateStr === todayStr,
      date: dateStr,
      holidays: matchedHolidays,
    });
  }

  // 3. Next month leading days to complete grid (multiples of 7)
  const remaining = (7 - (days.length % 7)) % 7;
  for (let d = 1; d <= remaining; d++) {
    const dateStr = `${month === 11 ? year + 1 : year}-${String(month === 11 ? 1 : month + 2).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    days.push({
      dayNum: d,
      currentMonth: false,
      isWeekend: false,
      isToday: dateStr === todayStr,
      date: dateStr,
      holidays: store.holidaysMap[dateStr] || [],
    });
  }

  return days;
});

function holidayChipClass(type) {
  switch (type) {
    case 'public':
      return 'bg-rose-100 dark:bg-rose-500/20 text-rose-800 dark:text-rose-300 border-rose-200 dark:border-rose-500/30';
    case 'company':
      return 'bg-indigo-100 dark:bg-indigo-500/20 text-indigo-800 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30';
    case 'optional':
      return 'bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300 border-amber-200 dark:border-amber-500/30';
    default:
      return 'bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border-slate-200 dark:border-slate-700';
  }
}

function openCreateModal() {
  editingId.value = null;
  form.name = '';
  form.date = new Date().toISOString().slice(0, 10);
  form.type = 'public';
  form.is_recurring = false;
  showModal.value = true;
}

function editHoliday(h) {
  editingId.value = h.id;
  form.name = h.name;
  form.date = h.date;
  form.type = h.type || 'public';
  form.is_recurring = !!h.is_recurring;
  showModal.value = true;
}

async function saveHoliday() {
  if (!form.name || !form.date) {
    notify.warning('Validation Required', 'Please enter name and date.');
    return;
  }

  if (isEditing.value) {
    await store.updateHoliday(editingId.value, { ...form });
  } else {
    await store.createHoliday({ ...form });
  }
  showModal.value = false;
}

async function deleteHoliday(h) {
  const confirmed = await notify.confirm(
    'Remove Holiday?',
    `Remove holiday "${h.name}"?`,
    'Remove',
    'Cancel',
    true
  );
  if (confirmed) {
    await store.deleteHoliday(h.id);
  }
}
</script>
