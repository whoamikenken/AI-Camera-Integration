<template>
    <div ref="containerRef" class="relative">
        <button
            @click="toggleDropdown"
            aria-haspopup="dialog"
            :aria-expanded="showDropdown"
            :aria-label="notificationStore.unreadCount > 0 ? `${notificationStore.unreadCount} unread notifications` : 'Notifications'"
            @keydown.escape="showDropdown = false"
            class="relative inline-flex items-center justify-center min-h-[36px] min-w-[36px] p-2 text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-100 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors border border-transparent hover:border-slate-200 dark:hover:border-slate-700 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            title="Notifications"
        >
            <span class="text-lg" aria-hidden="true">🔔</span>
            <span
                v-if="notificationStore.unreadCount > 0"
                class="absolute top-1 right-1 min-w-4 h-4 px-1 bg-rose-600 text-white font-bold text-[10px] rounded-full flex items-center justify-center animate-bounce motion-reduce:animate-none shadow-xs"
            >
                {{ notificationStore.unreadCount > 99 ? '99+' : notificationStore.unreadCount }}
            </span>
        </button>

        <!-- Dropdown Dialog Panel -->
        <div
            v-if="showDropdown"
            role="dialog"
            aria-label="Notifications Panel"
            aria-modal="false"
            @keydown.escape="showDropdown = false"
            class="absolute right-0 mt-2 w-[calc(100vw-2rem)] sm:w-[400px] bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-xl z-50 p-4 space-y-3 animate-in fade-in zoom-in-95 duration-150"
        >
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2.5">
                <div class="flex items-center gap-2">
                    <span class="text-sm" aria-hidden="true">🔔</span>
                    <span class="font-bold text-slate-900 dark:text-slate-100 text-sm">Notifications</span>
                    <span
                        v-if="notificationStore.unreadCount > 0"
                        class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30"
                    >
                        {{ notificationStore.unreadCount }} new
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        v-if="notificationStore.unreadCount > 0"
                        @click="notificationStore.markAllAsRead"
                        class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 cursor-pointer focus:underline focus:outline-none"
                    >
                        Mark all read
                    </button>
                    <button
                        @click="showDropdown = false"
                        aria-label="Close notifications panel"
                        class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-xs font-bold cursor-pointer p-1 rounded hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >✕</button>
                </div>
            </div>

            <!-- Filter Tabs -->
            <div role="group" aria-label="Filter notifications" class="flex items-center gap-1.5">
                <button
                    type="button"
                    :aria-pressed="activeFilter === 'all' ? 'true' : 'false'"
                    @click="activeFilter = 'all'"
                    :class="activeFilter === 'all' ? 'bg-slate-900 dark:bg-slate-700 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    All ({{ notificationStore.notifications.length }})
                </button>
                <button
                    type="button"
                    :aria-pressed="activeFilter === 'unread' ? 'true' : 'false'"
                    @click="activeFilter = 'unread'"
                    :class="activeFilter === 'unread' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    Unread ({{ notificationStore.unreadCount }})
                </button>
            </div>

            <div v-if="filteredNotifications.length === 0" class="py-8 text-center text-slate-500 dark:text-slate-400 text-xs">
                {{ activeFilter === 'unread' ? 'You are all caught up!' : 'No notifications to display.' }}
            </div>
            <div v-else class="space-y-2 max-h-80 overflow-y-auto pr-1 scrollbar-thin" role="feed" aria-label="Notifications list">
                <button
                    v-for="n in filteredNotifications"
                    :key="n.id"
                    type="button"
                    @click="handleClick(n)"
                    :aria-label="`${n.read_at ? 'Read' : 'Unread'} notification: ${n.title || 'System Notification'}`"
                    :class="itemClass(n)"
                    class="w-full text-left p-3 rounded-xl cursor-pointer hover:bg-slate-100/80 dark:hover:bg-slate-800/90 transition-colors space-y-1.5 block focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
                    <div class="flex justify-between items-start gap-2">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="text-sm shrink-0" aria-hidden="true">{{ categoryIcon(n.category) }}</span>
                            <span class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate">{{ n.title || 'System Notification' }}</span>
                        </div>
                        <span class="text-[10px] text-slate-500 dark:text-slate-400 font-mono whitespace-nowrap shrink-0">{{ formatTimestamp(n.created_at) }}</span>
                    </div>
                    <div class="text-[11px] text-slate-600 dark:text-slate-300 leading-relaxed pl-5">{{ n.message || n.data?.message || '' }}</div>
                    <div class="flex items-center justify-between pl-5 pt-0.5">
                        <span :class="severityBadgeClass(n.level)" class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider">
                            {{ n.level || 'info' }}
                        </span>
                        <span v-if="n.action_url" class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400">
                            View →
                        </span>
                    </div>
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useNotificationStore } from '../../stores/notificationStore';
import { formatDate } from '../../utils/date';

const notificationStore = useNotificationStore();
const showDropdown = ref(false);
const activeFilter = ref('all');
const containerRef = ref(null);

const filteredNotifications = computed(() => {
    if (activeFilter.value === 'unread') {
        return notificationStore.notifications.filter(n => !n.read_at);
    }
    return notificationStore.notifications;
});

const toggleDropdown = () => {
    showDropdown.value = !showDropdown.value;
    if (showDropdown.value && notificationStore.notifications.length === 0 && !notificationStore.loading) {
        notificationStore.fetchNotifications();
    }
};

const handleClick = (n) => {
    if (!n.read_at) {
        notificationStore.markAsRead(n.id);
    }
    if (n.action_url) {
        const target = n.action_url.startsWith('#') ? n.action_url : `#${n.action_url}`;
        window.location.hash = target;
        showDropdown.value = false;
    }
};

const handleOutsideClick = (event) => {
    if (showDropdown.value && containerRef.value && !containerRef.value.contains(event.target)) {
        showDropdown.value = false;
    }
};

const categoryIcon = (category) => {
    const map = {
        alert: '🚨',
        access: '⛔',
        device: '📷',
        campaign: '🔄',
        leave: '🏖️',
        regularization: '🕒',
        visitor: '🪪',
        personnel: '👤',
        system: 'ℹ️',
    };
    return map[category] || '🔔';
};

const itemClass = (n) => {
    if (n.read_at) {
        return 'bg-slate-50/70 dark:bg-slate-800/50 text-slate-600 dark:text-slate-300 border border-slate-200/60 dark:border-slate-700/60';
    }
    if (n.level === 'critical') {
        return 'bg-rose-50/70 dark:bg-rose-500/15 text-slate-900 dark:text-slate-100 border border-rose-200 dark:border-rose-500/30 border-l-4 border-l-rose-600 dark:border-l-rose-500 shadow-xs';
    }
    if (n.level === 'warning') {
        return 'bg-amber-50/70 dark:bg-amber-500/15 text-slate-900 dark:text-slate-100 border border-amber-200 dark:border-amber-500/30 border-l-4 border-l-amber-500 shadow-xs';
    }
    if (n.level === 'success') {
        return 'bg-emerald-50/70 dark:bg-emerald-500/15 text-slate-900 dark:text-slate-100 border border-emerald-200 dark:border-emerald-500/30 border-l-4 border-l-emerald-600 dark:border-l-emerald-500 shadow-xs';
    }
    return 'bg-indigo-50/70 dark:bg-indigo-500/15 text-slate-900 dark:text-slate-100 border border-indigo-200 dark:border-indigo-500/30 border-l-4 border-l-indigo-600 dark:border-l-indigo-500 shadow-xs';
};

const severityBadgeClass = (level) => {
    if (level === 'critical') return 'bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300';
    if (level === 'warning') return 'bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300';
    if (level === 'success') return 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300';
    return 'bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300';
};

const formatTimestamp = (ts) => {
    if (!ts) return '';
    try {
        const d = new Date(ts);
        if (isNaN(d.getTime())) return '';
        const diffSec = Math.floor((Date.now() - d.getTime()) / 1000);
        if (diffSec >= 0 && diffSec < 60) return 'Just now';
        if (diffSec >= 60 && diffSec < 3600) return `${Math.floor(diffSec / 60)}m ago`;
        if (diffSec >= 3600 && diffSec < 86400) return `${Math.floor(diffSec / 3600)}h ago`;
        return formatDate(ts);
    } catch {
        return '';
    }
};

onMounted(() => {
    document.addEventListener('click', handleOutsideClick);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleOutsideClick);
});
</script>
