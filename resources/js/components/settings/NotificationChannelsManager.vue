<template>
    <div class="space-y-6">
        <!-- Header Card -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span aria-hidden="true">🔔</span> Admin Alert Channels (Discord, Telegram &amp; Webhooks)
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Forward admin notifications—stranger alerts, camera offline/online events, visitor arrivals, and leave/regularization requests—directly to Discord, Telegram, Slack, Microsoft Teams, or a custom webhook.
                </p>
            </div>
            <button
                type="button"
                @click="openCreateModal"
                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 shadow-xs cursor-pointer transition-colors shrink-0"
            >
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Add Alert Channel
            </button>
        </div>

        <!-- Channels List -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
            <div v-if="loading" class="divide-y divide-slate-100 dark:divide-slate-800" aria-busy="true">
                <span class="sr-only" role="status" aria-live="polite">Loading notification channels...</span>
                <div
                    v-for="i in 3"
                    :key="`skel-ch-${i}`"
                    aria-hidden="true"
                    class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 animate-pulse motion-reduce:animate-none"
                >
                    <div class="space-y-2 flex-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <div class="h-5 w-20 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                            <div class="h-4 w-40 rounded bg-slate-200 dark:bg-slate-700"></div>
                            <div class="h-4 w-16 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                        </div>
                        <div class="h-3 w-64 rounded bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <div class="h-5 w-9 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                        <div class="h-7 w-16 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                        <div class="h-7 w-14 rounded-lg bg-slate-100 dark:bg-slate-800"></div>
                        <div class="h-7 w-16 rounded-lg bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                </div>
            </div>
            <div v-else-if="channels.length === 0" class="p-10 text-center space-y-3">
                <div class="text-2xl" aria-hidden="true">📡</div>
                <div class="text-sm font-semibold text-slate-800 dark:text-slate-200">No external alert channels configured</div>
                <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                    Connect a Discord Webhook or Telegram Bot so admins receive instant alerts for camera events, security warnings, and HR requests.
                </p>
                <button
                    type="button"
                    @click="openCreateModal"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                >
                    Connect Discord or Telegram
                </button>
            </div>
            <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                <div
                    v-for="ch in channels"
                    :key="ch.id"
                    class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors"
                >
                    <div class="space-y-1.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                :class="driverBadgeClass(ch.driver)"
                            >
                                {{ driverMeta(ch.driver).icon }} {{ driverMeta(ch.driver).label }}
                            </span>
                            <span class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">{{ ch.name }}</span>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase tracking-wide border"
                                :class="levelBadgeClass(ch.min_level)"
                            >
                                Min: {{ ch.min_level }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                            <span v-if="ch.driver === 'telegram'" class="font-mono">
                                Chat ID: {{ ch.config?.chat_id || '—' }}
                                <template v-if="ch.config?.thread_id"> &bull; Topic #{{ ch.config.thread_id }}</template>
                            </span>
                            <span v-else class="font-mono truncate max-w-xs">
                                {{ ch.config?.webhook_url_masked || 'Webhook configured' }}
                            </span>
                            <span>&bull;</span>
                            <span>Categories: {{ (ch.categories || ['all']).join(', ') }}</span>
                        </div>

                        <div v-if="ch.last_sent_at" class="flex flex-wrap items-center gap-2 text-[11px]">
                            <span
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md font-semibold"
                                :class="ch.last_status === 'sent'
                                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                    : 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300'"
                            >
                                {{ ch.last_status === 'sent' ? '✓ Last Sent' : '✕ Last Failed' }}
                            </span>
                            <span class="text-slate-400 dark:text-slate-500">{{ formatTimestamp(ch.last_sent_at) }}</span>
                            <span v-if="ch.last_error" class="text-rose-600 dark:text-rose-400 truncate max-w-md" :title="ch.last_error">
                                {{ ch.last_error }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <!-- Active Switch -->
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="ch.is_active ? 'true' : 'false'"
                            :aria-label="`Toggle ${ch.name}`"
                            @click="toggleActive(ch)"
                            class="relative inline-flex h-5 w-9 items-center rounded-full transition-colors cursor-pointer focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="ch.is_active ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-700'"
                        >
                            <span
                                class="inline-block h-3.5 w-3.5 transform rounded-full bg-white transition-transform"
                                :class="ch.is_active ? 'translate-x-4.5' : 'translate-x-1'"
                            />
                        </button>

                        <button
                            type="button"
                            :aria-label="`Send test alert to ${ch.name}`"
                            @click="sendTest(ch)"
                            :disabled="testingId === ch.id"
                            class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer transition-colors disabled:opacity-50"
                        >
                            {{ testingId === ch.id ? 'Sending...' : '📨 Test' }}
                        </button>
                        <button
                            type="button"
                            :aria-label="`Edit channel ${ch.name}`"
                            @click="openEditModal(ch)"
                            class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            :aria-label="`Delete channel ${ch.name}`"
                            @click="deleteChannel(ch)"
                            class="px-3 py-1.5 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Verified Admin Bots (Personal 1-to-1 DMs) -->
        <AdminBotsManager />

        <!-- Add / Edit Modal -->
        <div
            v-if="modalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="channel-modal-title"
            tabindex="-1"
            @click.self="closeModal"
            @keydown.escape="closeModal"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto scrollbar-thin">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="channel-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                        {{ editingChannel ? 'Edit Alert Channel' : 'Add Alert Channel' }}
                    </h3>
                    <button
                        type="button"
                        @click="closeModal"
                        aria-label="Close modal"
                        class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 p-1 rounded-lg cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <form @submit.prevent="saveChannel" class="space-y-5">
                    <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="channel_name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Channel Name</label>
                            <input
                                id="channel_name"
                                v-model="form.name"
                                type="text"
                                placeholder="e.g., Admin Discord Alerts"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>
                        <div>
                            <label for="channel_driver" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Platform</label>
                            <select
                                id="channel_driver"
                                v-model="form.driver"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                            >
                                <option value="discord">Discord (Webhook)</option>
                                <option value="telegram">Telegram (Bot API)</option>
                                <option value="slack">Slack (Incoming Webhook)</option>
                                <option value="teams">Microsoft Teams (Webhook)</option>
                                <option value="webhook">Generic JSON Webhook</option>
                            </select>
                        </div>
                    </div>

                    <!-- Telegram Fields -->
                    <template v-if="form.driver === 'telegram'">
                        <div>
                            <label for="tg_bot_token" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Telegram Bot Token
                                <span v-if="editingChannel" class="font-normal text-slate-400 dark:text-slate-500">(leave blank to keep existing)</span>
                            </label>
                            <input
                                id="tg_bot_token"
                                v-model="form.config.bot_token"
                                type="password"
                                placeholder="123456789:ABCdefGHIjklMNOpqrsTUVwxyz"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500"
                            />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="tg_chat_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Chat / Group / Channel ID</label>
                                <input
                                    id="tg_chat_id"
                                    v-model="form.config.chat_id"
                                    type="text"
                                    placeholder="-1001234567890"
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500"
                                />
                            </div>
                            <div>
                                <label for="tg_thread_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Topic / Thread ID (Optional)</label>
                                <input
                                    id="tg_thread_id"
                                    v-model="form.config.thread_id"
                                    type="text"
                                    placeholder="e.g., 42"
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500"
                                />
                            </div>
                        </div>
                    </template>

                    <!-- Discord / Slack / Teams / Webhook Fields -->
                    <template v-else>
                        <div>
                            <label for="webhook_url" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ driverMeta(form.driver).label }} Webhook URL
                                <span v-if="editingChannel" class="font-normal text-slate-400 dark:text-slate-500">(leave blank to keep existing)</span>
                            </label>
                            <input
                                id="webhook_url"
                                v-model="form.config.webhook_url"
                                type="url"
                                :placeholder="form.driver === 'discord' ? 'https://discord.com/api/webhooks/...' : 'https://...'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500"
                            />
                        </div>
                        <div v-if="form.driver === 'discord'">
                            <label for="discord_username" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Bot Display Name (Optional)</label>
                            <input
                                id="discord_username"
                                v-model="form.config.username"
                                type="text"
                                placeholder="AI Camera Hub Alerts"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500"
                            />
                        </div>
                    </template>

                    <!-- Severity & Categories -->
                    <div>
                        <label for="min_level" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Minimum Severity Level</label>
                        <select
                            id="min_level"
                            v-model="form.min_level"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                        >
                            <option value="info">Info &amp; Above (All Alerts)</option>
                            <option value="warning">Warning &amp; Above</option>
                            <option value="error">Error &amp; Critical Only</option>
                            <option value="critical">Critical Only</option>
                        </select>
                    </div>

                        <fieldset class="border-0 p-0 m-0">
                            <legend class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Notification Categories</legend>
                            <div class="flex flex-wrap gap-2">
                                <label
                                    v-for="cat in categoryOptions"
                                    :key="cat.value"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs cursor-pointer transition-colors"
                                    :class="form.categories.includes(cat.value)
                                        ? 'bg-indigo-50 text-indigo-700 border-indigo-300 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/40'
                                        : 'bg-slate-50 text-slate-600 border-slate-200 dark:bg-slate-800/70 dark:text-slate-300 dark:border-slate-700'"
                                >
                                    <input
                                        type="checkbox"
                                        :value="cat.value"
                                        v-model="form.categories"
                                        @change="onCategoryToggle(cat.value)"
                                        class="rounded text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <span>{{ cat.label }}</span>
                                </label>
                            </div>
                        </fieldset>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="saving"
                            class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 cursor-pointer"
                        >
                            <svg v-if="saving" class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>{{ saving ? 'Saving...' : (editingChannel ? 'Update Channel' : 'Save Channel') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import apiClient from '../../api/client';
import notify from '../../utils/notify';
import AdminBotsManager from './AdminBotsManager.vue';

const channels = ref([]);
const loading = ref(false);
const saving = ref(false);
const testingId = ref(null);
const modalOpen = ref(false);
const editingChannel = ref(null);

const categoryOptions = [
    { value: 'all', label: 'All Notifications' },
    { value: 'alert', label: 'AI Alerts & Safety' },
    { value: 'access', label: 'Access Denials' },
    { value: 'stranger', label: 'Stranger Detections' },
    { value: 'device', label: 'Devices & Cameras' },
    { value: 'visitor', label: 'Visitors' },
    { value: 'leave', label: 'Leaves' },
    { value: 'regularization', label: 'Regularizations' },
    { value: 'personnel', label: 'Personnel & Sync' },
    { value: 'campaign', label: 'Bulk Campaigns' },
];

const form = reactive({
    name: '',
    driver: 'discord',
    min_level: 'info',
    categories: ['all'],
    is_active: true,
    config: {
        webhook_url: '',
        username: '',
        bot_token: '',
        chat_id: '',
        thread_id: '',
    },
});

const driverMeta = (driver) => {
    const map = {
        discord: { label: 'Discord', icon: '🎮' },
        telegram: { label: 'Telegram', icon: '✈️' },
        slack: { label: 'Slack', icon: '💬' },
        teams: { label: 'MS Teams', icon: '🟦' },
        webhook: { label: 'Webhook', icon: '🔗' },
    };
    return map[driver] || { label: driver, icon: '🔔' };
};

const driverBadgeClass = (driver) => {
    const map = {
        discord: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
        telegram: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30',
        slack: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        teams: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
        webhook: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    };
    return map[driver] || map.webhook;
};

const levelBadgeClass = (level) => {
    const map = {
        info: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        warning: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
        error: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
        critical: 'bg-rose-100 text-rose-800 border-rose-300 dark:bg-rose-500/20 dark:text-rose-200 dark:border-rose-500/40',
    };
    return map[level] || map.info;
};

const formatTimestamp = (iso) => {
    try {
        return new Date(iso).toLocaleString();
    } catch {
        return iso;
    }
};

const loadChannels = async () => {
    loading.value = true;
    try {
        const res = await apiClient.get('/notification-channels');
        channels.value = res.data?.data || [];
    } catch (err) {
        notify.error('Load Error', err.response?.data?.message || 'Failed to load alert channels.');
    } finally {
        loading.value = false;
    }
};

const resetForm = () => {
    form.name = '';
    form.driver = 'discord';
    form.min_level = 'info';
    form.categories = ['all'];
    form.is_active = true;
    form.config = { webhook_url: '', username: '', bot_token: '', chat_id: '', thread_id: '' };
};

const openCreateModal = () => {
    editingChannel.value = null;
    resetForm();
    modalOpen.value = true;
};

const openEditModal = (ch) => {
    editingChannel.value = ch;
    form.name = ch.name;
    form.driver = ch.driver;
    form.min_level = ch.min_level || 'info';
    form.categories = [...(ch.categories || ['all'])];
    form.is_active = !!ch.is_active;
    form.config = {
        webhook_url: '',
        username: ch.config?.username || '',
        bot_token: '',
        chat_id: ch.config?.chat_id || '',
        thread_id: ch.config?.thread_id || '',
    };
    modalOpen.value = true;
};

const closeModal = () => {
    modalOpen.value = false;
    editingChannel.value = null;
};

const onCategoryToggle = (val) => {
    if (val === 'all' && form.categories.includes('all')) {
        form.categories = ['all'];
    } else if (val !== 'all') {
        form.categories = form.categories.filter((c) => c !== 'all');
        if (form.categories.length === 0) {
            form.categories = ['all'];
        }
    }
};

const saveChannel = async () => {
    saving.value = true;
    try {
        const payload = {
            name: form.name,
            driver: form.driver,
            min_level: form.min_level,
            categories: form.categories,
            is_active: form.is_active,
            config: { ...form.config },
        };

        if (editingChannel.value) {
            await apiClient.put(`/notification-channels/${editingChannel.value.id}`, payload);
            notify.toast('Alert channel updated.', 'success');
        } else {
            await apiClient.post('/notification-channels', payload);
            notify.toast('Alert channel added.', 'success');
        }
        closeModal();
        await loadChannels();
    } catch (err) {
        notify.error('Validation Error', err.response?.data?.message || 'Failed to save alert channel.');
    } finally {
        saving.value = false;
    }
};

const toggleActive = async (ch) => {
    try {
        await apiClient.put(`/notification-channels/${ch.id}`, { is_active: !ch.is_active });
        ch.is_active = !ch.is_active;
        notify.toast(`${ch.name} ${ch.is_active ? 'enabled' : 'paused'}.`, 'success');
    } catch (err) {
        notify.error('Update Failed', err.response?.data?.message || 'Could not update channel status.');
    }
};

const sendTest = async (ch) => {
    testingId.value = ch.id;
    try {
        await apiClient.post(`/notification-channels/${ch.id}/test`);
        notify.toast(`Test alert delivered to ${ch.name}.`, 'success');
        await loadChannels();
    } catch (err) {
        notify.error('Delivery Failed', err.response?.data?.message || 'Failed to deliver test alert.');
        await loadChannels();
    } finally {
        testingId.value = null;
    }
};

const deleteChannel = async (ch) => {
    const confirmed = await notify.confirm(
        'Delete Alert Channel?',
        `Remove "${ch.name}"? Admin alerts will no longer be sent to this destination.`,
        'Delete',
        'Cancel',
        'warning'
    );
    if (!confirmed) return;

    try {
        await apiClient.delete(`/notification-channels/${ch.id}`);
        notify.toast('Alert channel deleted.', 'success');
        await loadChannels();
    } catch (err) {
        notify.error('Delete Failed', err.response?.data?.message || 'Failed to delete alert channel.');
    }
};

onMounted(loadChannels);
</script>
