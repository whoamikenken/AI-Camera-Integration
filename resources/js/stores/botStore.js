import { defineStore } from 'pinia';
import apiClient from '../api/client';
import notify from '../utils/notify';

function upsertByKey(list, item, key) {
    if (!item || item[key] === undefined) return list;
    const idx = list.findIndex((entry) => entry[key] === item[key]);
    if (idx === -1) {
        return [...list, item];
    }
    const next = list.slice();
    next[idx] = item;
    return next;
}

export const useBotStore = defineStore('bot', {
    state: () => ({
        integrations: [],
        subscriptions: [],
        verificationCode: null,
        loadingIntegrations: false,
        loadingSubscriptions: false,
        issuingCode: false,
        savingPlatform: null,
        registeringPlatform: null,
        testingSubscriptionId: null,
        updatingSubscriptionId: null,
        revokingSubscriptionId: null,
    }),

    getters: {
        integrationByPlatform: (state) => (platform) => {
            return state.integrations.find((item) => item.platform === platform) || null;
        },
        activeSubscriptionsCount: (state) => {
            return state.subscriptions.filter((sub) => sub.status === 'active').length;
        },
    },

    actions: {
        async fetchIntegrations() {
            this.loadingIntegrations = true;
            try {
                const res = await apiClient.get('/bots/integrations', {
                    skip403Notify: true,
                });
                this.integrations = res.data?.data || [];
                return this.integrations;
            } catch (err) {
                if (err.response?.status !== 403) {
                    notify.error(
                        'Load Error',
                        err.response?.data?.message || 'Failed to load admin bot integrations.'
                    );
                }
                return this.integrations;
            } finally {
                this.loadingIntegrations = false;
            }
        },

        async saveIntegration(platform, payload) {
            this.savingPlatform = platform;
            try {
                const res = await apiClient.put(`/bots/integrations/${platform}`, payload);
                const updated = res.data?.data;
                if (updated) {
                    this.integrations = upsertByKey(this.integrations, updated, 'platform');
                }
                notify.toast(res.data?.message || 'Bot credentials saved.', 'success');
                return updated;
            } catch (err) {
                if (err.response?.status !== 422 && err.response?.status !== 403) {
                    notify.error(
                        'Save Failed',
                        err.response?.data?.message || 'Could not save bot integration.'
                    );
                }
                throw err;
            } finally {
                this.savingPlatform = null;
            }
        },

        async registerWebhook(platform) {
            this.registeringPlatform = platform;
            try {
                const res = await apiClient.post(`/bots/integrations/${platform}/register-webhook`);
                const updated = res.data?.data;
                if (updated) {
                    this.integrations = upsertByKey(this.integrations, updated, 'platform');
                }
                notify.toast(res.data?.message || 'Webhook registered successfully.', 'success');
                return updated;
            } catch (err) {
                const updated = err.response?.data?.data;
                if (updated) {
                    this.integrations = upsertByKey(this.integrations, updated, 'platform');
                }
                if (err.response?.status !== 422 && err.response?.status !== 403) {
                    notify.error(
                        'Webhook Registration Failed',
                        err.response?.data?.message || 'Could not register bot webhook.'
                    );
                }
                throw err;
            } finally {
                this.registeringPlatform = null;
            }
        },

        async issueVerificationCode(platform) {
            this.issuingCode = true;
            try {
                const res = await apiClient.post('/bots/verification-code', { platform });
                this.verificationCode = res.data?.data || null;
                return this.verificationCode;
            } catch (err) {
                if (err.response?.status !== 422 && err.response?.status !== 403) {
                    notify.error(
                        'Code Generation Failed',
                        err.response?.data?.message || 'Could not issue verification code.'
                    );
                }
                throw err;
            } finally {
                this.issuingCode = false;
            }
        },

        async fetchSubscriptions(params = {}) {
            this.loadingSubscriptions = true;
            try {
                const res = await apiClient.get('/bots/subscriptions', {
                    params,
                    skip403Notify: true,
                });
                this.subscriptions = res.data?.data || [];
                return this.subscriptions;
            } catch (err) {
                if (err.response?.status !== 403) {
                    notify.error(
                        'Load Error',
                        err.response?.data?.message || 'Failed to load verified bot subscribers.'
                    );
                }
                return this.subscriptions;
            } finally {
                this.loadingSubscriptions = false;
            }
        },

        async updateSubscription(id, payload) {
            this.updatingSubscriptionId = id;
            try {
                const res = await apiClient.patch(`/bots/subscriptions/${id}`, payload);
                const updated = res.data?.data;
                if (updated) {
                    this.subscriptions = upsertByKey(this.subscriptions, updated, 'id');
                }
                notify.toast(res.data?.message || 'Subscriber preferences updated.', 'success');
                return updated;
            } catch (err) {
                if (err.response?.status !== 422 && err.response?.status !== 403) {
                    notify.error(
                        'Update Failed',
                        err.response?.data?.message || 'Could not update subscriber preferences.'
                    );
                }
                throw err;
            } finally {
                this.updatingSubscriptionId = null;
            }
        },

        async revokeSubscription(id) {
            this.revokingSubscriptionId = id;
            try {
                const res = await apiClient.delete(`/bots/subscriptions/${id}`);
                const updated = res.data?.data;
                if (updated) {
                    this.subscriptions = upsertByKey(this.subscriptions, updated, 'id');
                } else {
                    await this.fetchSubscriptions();
                }
                notify.toast(res.data?.message || 'Bot subscription revoked.', 'success');
                return updated;
            } catch (err) {
                if (err.response?.status !== 403) {
                    notify.error(
                        'Revoke Failed',
                        err.response?.data?.message || 'Could not revoke bot subscription.'
                    );
                }
                throw err;
            } finally {
                this.revokingSubscriptionId = null;
            }
        },

        async testSubscription(id) {
            this.testingSubscriptionId = id;
            try {
                const res = await apiClient.post(`/bots/subscriptions/${id}/test`);
                const updated = res.data?.data;
                if (updated) {
                    this.subscriptions = upsertByKey(this.subscriptions, updated, 'id');
                }
                notify.toast(res.data?.message || 'Test DM delivered.', 'success');
                return updated;
            } catch (err) {
                const updated = err.response?.data?.data;
                if (updated) {
                    this.subscriptions = upsertByKey(this.subscriptions, updated, 'id');
                }
                if (err.response?.status !== 422 && err.response?.status !== 403) {
                    notify.error(
                        'Delivery Failed',
                        err.response?.data?.message || 'Failed to deliver test DM.'
                    );
                }
                throw err;
            } finally {
                this.testingSubscriptionId = null;
            }
        },

        clearVerificationCode() {
            this.verificationCode = null;
        },
    },
});
