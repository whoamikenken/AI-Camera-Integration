import { defineStore } from 'pinia';
import apiClient from '../api/client';
import notify from '../utils/notify';
import { sanitizeApiError } from '../utils/apiError';

export const useVisitorStore = defineStore('visitor', {
    state: () => ({
        visits: [],
        visitors: [],
        watchlist: [],
        loading: false,
        saving: false,
        error: null,
        filters: {
            status: '',
            sync_status: '',
            search: '',
            date: '',
        },
        pagination: {
            current_page: 1,
            last_page: 1,
            per_page: 15,
            total: 0,
        },
        stats: {
            expected_today: 0,
            checked_in: 0,
            checked_out: 0,
            overdue: 0,
            no_show: 0,
            total: 0,
        },
    }),

    getters: {
        activeCheckedInVisits: (state) => {
            return state.visits.filter(v => v.status === 'checked_in');
        },
    },

    actions: {
        async fetchVisits(page = 1) {
            this.loading = true;
            this.error = null;
            try {
                const params = {
                    page,
                    per_page: this.pagination.per_page,
                    ...this.filters,
                };
                const res = await apiClient.get('/visits', { params });
                const data = res.data;

                if (Array.isArray(data)) {
                    this.visits = data;
                } else if (data.data && Array.isArray(data.data)) {
                    this.visits = data.data;
                    this.pagination.current_page = data.current_page || 1;
                    this.pagination.last_page = data.last_page || 1;
                    this.pagination.total = data.total || data.data.length;
                } else {
                    this.visits = [];
                }

                const serverStats = data.stats || data.meta?.stats || data.summary;
                if (serverStats) {
                    this.stats = {
                        expected_today: Number(serverStats.expected_today ?? 0),
                        checked_in: Number(serverStats.checked_in ?? 0),
                        checked_out: Number(serverStats.checked_out ?? 0),
                        overdue: Number(serverStats.overdue ?? serverStats.overstayed ?? 0),
                        no_show: Number(serverStats.no_show ?? 0),
                        total: Number(serverStats.total ?? 0),
                    };
                } else {
                    this.computeVisitorStats();
                }
            } catch (err) {
                this.error = sanitizeApiError(err, 'Visitor records are temporarily unavailable. Please try again shortly.');
            } finally {
                this.loading = false;
            }
        },

        computeVisitorStats() {
            const checkedIn = this.visits.filter(v => v.status === 'checked_in').length;
            const checkedOut = this.visits.filter(v => v.status === 'checked_out').length;
            const expected = this.visits.filter(v => v.status === 'expected').length;
            const noShow = this.visits.filter(v => v.status === 'no_show').length;
            const overdue = this.visits.filter(v => {
                if (v.status === 'overstayed' || v.is_overstay) return true;
                const deadline = v.expires_at || v.expected_departure;
                if (v.status === 'checked_in' && deadline) {
                    return new Date(deadline) < new Date();
                }
                return false;
            }).length;

            this.stats = {
                expected_today: expected,
                checked_in: checkedIn,
                checked_out: checkedOut,
                overdue: overdue,
                no_show: noShow,
                total: this.visits.length,
            };
        },

        async fetchStats() {
            try {
                const res = await apiClient.get('/visits/stats');
                const s = res.data?.stats || res.data?.data || res.data;
                if (s) {
                    this.stats = {
                        expected_today: Number(s.expected_today ?? 0),
                        checked_in: Number(s.checked_in ?? 0),
                        checked_out: Number(s.checked_out ?? 0),
                        overdue: Number(s.overdue ?? s.overstayed ?? 0),
                        no_show: Number(s.no_show ?? 0),
                        total: Number(s.total ?? 0),
                    };
                }
            } catch (err) {
                console.error('Failed to load visitor stats:', err);
            }
        },

        async fetchVisitors(search = '') {
            try {
                const res = await apiClient.get('/visitors', { params: { search } });
                this.visitors = res.data.data || res.data || [];
                return this.visitors;
            } catch (err) {
                console.error('Failed to load visitors directory:', err);
                return [];
            }
        },

        async createVisitor(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/visitors', payload);
                notify.success('Visitor Registered', 'Visitor identity created.');
                return res.data.data || res.data;
            } catch (err) {
                notify.error('Registration Error', sanitizeApiError(err, 'Could not register visitor. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async preRegisterVisit(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/visits/pre-register', payload);
                notify.success('Visit Pre-registered', 'Scheduled visit has been created.');
                await this.fetchVisits(1);
                return res.data;
            } catch (err) {
                notify.error('Pre-registration Failed', sanitizeApiError(err, 'Could not pre-register visit. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async checkInVisit(visitId, payload = {}) {
            try {
                const res = await apiClient.put(`/visits/${visitId}/check-in`, payload);
                notify.success('Visitor Checked In', 'Biometric whitelist access provisioned to cameras.');
                await this.fetchVisits(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Check-In Failed', sanitizeApiError(err, 'Could not check in visitor. Please try again shortly.'));
                throw err;
            }
        },

        async checkOutVisit(visitId) {
            try {
                const res = await apiClient.put(`/visits/${visitId}/check-out`);
                notify.toast('Visitor checked out. Camera access revoked.', 'info');
                await this.fetchVisits(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Check-Out Failed', sanitizeApiError(err, 'Could not check out visitor. Please try again shortly.'));
                throw err;
            }
        },

        async toggleWatchlist(visitorId, isBlocked, reason = '') {
            try {
                const res = await apiClient.post(`/visitors/${visitorId}/block`, {
                    is_blocked: isBlocked,
                    block_reason: reason,
                });
                notify.success('Watchlist Updated', res.data.message || 'Security status updated.');
                await this.fetchVisits(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Watchlist Error', sanitizeApiError(err, 'Failed to update watchlist. Please try again shortly.'));
                throw err;
            }
        },

        async searchVisitors(q = '') {
            try {
                const res = await apiClient.get('/visitors/search', { params: { q } });
                return res.data?.data || res.data || [];
            } catch (err) {
                console.error('Failed to search visitors:', err);
                return [];
            }
        },

        async fetchVisitorHistory(visitorId) {
            try {
                const res = await apiClient.get(`/visitors/${visitorId}/history`);
                return res.data?.data || res.data;
            } catch (err) {
                notify.error('History Load Error', sanitizeApiError(err, 'Could not load visitor history. Please try again shortly.'));
                throw err;
            }
        },

        async expressCheckIn(payload) {
            this.saving = true;
            try {
                const isFormData = typeof FormData !== 'undefined' && payload instanceof FormData;
                const res = await apiClient.post('/visits/express-check-in', payload, isFormData ? {
                    headers: { 'Content-Type': 'multipart/form-data' },
                } : {});
                notify.success('Visitor Checked In', res.data?.message || 'Temporary camera whitelist sync queued.');
                await this.fetchVisits(1);
                return res.data?.data || res.data;
            } catch (err) {
                notify.error('Check-In Failed', sanitizeApiError(err, 'Could not complete visitor check-in. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async retryVisitSync(visitId) {
            try {
                const res = await apiClient.post(`/visits/${visitId}/retry-sync`);
                notify.toast('Camera whitelist sync re-queued via Sync Outbox.', 'info');
                const updated = res.data?.data;
                if (updated) {
                    const idx = this.visits.findIndex(v => v.id === updated.id);
                    if (idx !== -1) this.visits[idx] = { ...this.visits[idx], ...updated };
                } else {
                    await this.fetchVisits(this.pagination.current_page);
                }
                return updated;
            } catch (err) {
                notify.error('Retry Failed', sanitizeApiError(err, 'Could not retry camera sync. Please try again shortly.'));
                throw err;
            }
        },

        handleLiveVisitorDetected(eventData) {
            if (!eventData) return;
            const idx = this.visits.findIndex(
                v => (eventData.visit_id && v.id === eventData.visit_id) ||
                     (eventData.visitor_id && v.visitor_id === eventData.visitor_id && (v.status === 'checked_in' || v.status === 'overstayed'))
            );
            if (idx !== -1) {
                const current = this.visits[idx];
                this.visits[idx] = {
                    ...current,
                    access_logs_count: (Number(current.access_logs_count) || 0) + 1,
                    latest_access_log: {
                        id: eventData.access_log_id,
                        device_id: eventData.device_id,
                        device: { name: eventData.device_name || eventData.device_id },
                        similarity: eventData.similarity,
                        snap_pic_url: eventData.snap_pic_url,
                        captured_at: eventData.captured_at,
                    },
                };
            }
            const score = eventData.similarity ? ` (${Number(eventData.similarity).toFixed(1)}%)` : '';
            notify.toast(`Visitor detected: ${eventData.visitor_name || 'Guest'} at ${eventData.device_name || eventData.device_id}${score}`, 'info');
        },

        handleLiveVisitorSyncUpdated(eventData) {
            if (!eventData) return;
            const targetId = eventData.visit_id || eventData.id;
            const idx = this.visits.findIndex(v => v.id === targetId);
            if (idx !== -1) {
                const existing = this.visits[idx];
                this.visits[idx] = {
                    ...existing,
                    status: eventData.status ?? existing.status,
                    sync_status: eventData.sync_status ?? existing.sync_status,
                    sync_error: eventData.sync_error !== undefined ? eventData.sync_error : existing.sync_error,
                    synced_at: eventData.synced_at ?? existing.synced_at,
                    revoked_at: eventData.revoked_at ?? existing.revoked_at,
                    overstay_alerted_at: eventData.overstay_alerted_at ?? existing.overstay_alerted_at,
                    visitor: existing.visitor ? {
                        ...existing.visitor,
                        camera_person_sn: eventData.camera_person_sn ?? existing.visitor.camera_person_sn,
                    } : existing.visitor,
                };
            }
            this.fetchStats();

            if (eventData.status === 'overstayed' && eventData.overstay_alerted_at) {
                notify.warning('Visitor Overstay Alert', `${eventData.visitor_name || 'Visitor'} has exceeded their pass expiry time.`);
            } else if (eventData.sync_status === 'failed' && eventData.sync_error) {
                notify.error('Visitor Camera Sync Failed', `${eventData.visitor_name || 'Visitor'}: ${eventData.sync_error}`);
            }
        },

        handleLiveVisitorCheckIn(visitData) {
            if (!visitData) return;
            const idx = this.visits.findIndex(v => v.id === visitData.id);
            if (idx !== -1) {
                this.visits[idx] = { ...this.visits[idx], ...visitData };
            } else {
                this.visits.unshift(visitData);
            }
            this.fetchStats();
            notify.toast(`Visitor Check-in: ${visitData.visitor_name || 'Guest'} arrived.`, 'info');
        },

        handleLiveVisitorCheckOut(visitData) {
            if (!visitData) return;
            const idx = this.visits.findIndex(v => v.id === visitData.id);
            if (idx !== -1) {
                this.visits[idx] = { ...this.visits[idx], ...visitData };
            }
            this.fetchStats();
            notify.toast(`Visitor Check-out: ${visitData.visitor_name || 'Guest'} departed.`, 'info');
        },

        async fetchOverstayedVisits() {
            try {
                const res = await apiClient.get('/visits/overstayed');
                return res.data.data || res.data || [];
            } catch (err) {
                console.error('Failed to load overstayed visits:', err);
                return [];
            }
        },

        async cancelVisit(visitId, reason = '') {
            try {
                const res = await apiClient.post(`/visits/${visitId}/cancel`, {
                    cancellation_reason: reason,
                    reason: reason,
                });
                notify.toast('Visit cancelled. Camera face revoked.', 'info');
                await this.fetchVisits(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Cancellation Failed', sanitizeApiError(err, 'Could not cancel visit. Please try again shortly.'));
                throw err;
            }
        },
    },
});
