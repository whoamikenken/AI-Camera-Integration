import { defineStore } from 'pinia';
import apiClient from '../api/client';
import notify from '../utils/notify';

export const useNotificationStore = defineStore('notification', {
    state: () => ({
        notifications: [],
        unreadCount: 0,
        loading: false,
    }),

    actions: {
        async fetchNotifications(filter = null) {
            this.loading = true;
            try {
                const params = filter === 'unread' ? { filter: 'unread' } : {};
                const res = await apiClient.get('/notifications', { params });
                this.notifications = res.data.data || [];
                this.unreadCount = res.data.unread_count ?? 0;
            } catch (err) {
                console.error('Failed to load notifications:', err);
            } finally {
                this.loading = false;
            }
        },

        async markAsRead(id) {
            try {
                await apiClient.put(`/notifications/${id}/read`);
                const item = this.notifications.find(n => n.id === id);
                if (item && !item.read_at) {
                    item.read_at = new Date().toISOString();
                    this.unreadCount = Math.max(0, this.unreadCount - 1);
                }
            } catch (err) {
                console.error('Failed to mark notification as read:', err);
            }
        },

        async markAllAsRead() {
            try {
                await apiClient.post('/notifications/mark-all-read');
                this.notifications.forEach(n => {
                    if (!n.read_at) {
                        n.read_at = new Date().toISOString();
                    }
                });
                this.unreadCount = 0;
                notify.toast('All notifications marked as read.', 'info');
            } catch (err) {
                console.error('Failed to mark all notifications as read:', err);
            }
        },

        handleLiveNotification(notif) {
            if (!notif) return;
            if (notif.id && this.notifications.some(n => n.id === notif.id)) {
                return;
            }
            const decoded = typeof notif.data === 'string'
                ? (() => { try { return JSON.parse(notif.data); } catch { return {}; } })()
                : (notif.data || {});

            const normalized = {
                ...notif,
                title: notif.title || decoded.title || 'System Notification',
                message: notif.message || decoded.message || '',
                level: notif.level || decoded.level || 'info',
                category: notif.category || decoded.category || 'system',
                action_url: notif.action_url || decoded.action_url || null,
                meta: notif.meta || decoded.meta || {},
            };

            this.notifications.unshift(normalized);
            this.unreadCount++;

            const toastType = normalized.level === 'critical'
                ? 'error'
                : (normalized.level === 'warning' ? 'warning' : (normalized.level === 'success' ? 'success' : 'info'));
            notify.toast(normalized.title, toastType);
        },
    },
});
