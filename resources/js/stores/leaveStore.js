import { defineStore } from 'pinia';
import apiClient from '../api/client';
import notify from '../utils/notify';
import { sanitizeApiError } from '../utils/apiError';

export const useLeaveStore = defineStore('leave', {
    state: () => ({
        leaveTypes: [],
        leaveBalances: [],
        leaveRequests: [],
        regularizationRequests: [],
        loading: false,
        saving: false,
        error: null,
        filters: {
            status: '',
            leave_type_id: '',
            employee_id: '',
        },
        pagination: {
            current_page: 1,
            last_page: 1,
            per_page: 15,
            total: 0,
        },
    }),

    getters: {
        pendingRequestsCount: (state) => {
            return state.leaveRequests.filter(r => r.status === 'pending').length;
        },
        pendingRegularizationsCount: (state) => {
            return state.regularizationRequests.filter(r => r.status === 'pending').length;
        },
    },

    actions: {
        async fetchLeaveTypes() {
            try {
                const res = await apiClient.get('/leave-types');
                this.leaveTypes = res.data.data || res.data || [];
            } catch (err) {
                console.error('Failed to load leave types:', err);
            }
        },

        async fetchLeaveBalances(employeeId = null, year = null) {
            try {
                const params = {};
                if (employeeId) params.employee_id = employeeId;
                if (year) params.year = year;
                const res = await apiClient.get('/leave-balances', { params });
                this.leaveBalances = res.data.data || res.data || [];
            } catch (err) {
                console.error('Failed to load leave balances:', err);
            }
        },

        async fetchLeaveRequests(page = 1) {
            this.loading = true;
            this.error = null;
            try {
                const params = {
                    page,
                    per_page: this.pagination.per_page,
                    ...this.filters,
                };
                const res = await apiClient.get('/leave-requests', { params });
                const data = res.data;

                if (Array.isArray(data)) {
                    this.leaveRequests = data;
                } else if (data.data && Array.isArray(data.data)) {
                    this.leaveRequests = data.data;
                    this.pagination.current_page = data.current_page || 1;
                    this.pagination.last_page = data.last_page || 1;
                    this.pagination.total = data.total || data.data.length;
                } else {
                    this.leaveRequests = [];
                }
            } catch (err) {
                this.error = sanitizeApiError(err, 'Leave requests are temporarily unavailable. Please try again shortly.');
            } finally {
                this.loading = false;
            }
        },

        async createLeaveRequest(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/leave-requests', payload);
                notify.success('Leave Request Submitted', 'Your leave request has been submitted for approval.');
                await this.fetchLeaveRequests(1);
                return res.data;
            } catch (err) {
                notify.error('Submission Failed', sanitizeApiError(err, 'Could not submit leave request. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async approveLeaveRequest(id, remarks = '') {
            try {
                const res = await apiClient.put(`/leave-requests/${id}/approve`, { remarks });
                notify.success('Request Approved', 'Leave request has been approved.');
                await this.fetchLeaveRequests(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Approval Failed', sanitizeApiError(err, 'Could not approve leave request. Please try again shortly.'));
                throw err;
            }
        },

        async rejectLeaveRequest(id, remarks = '') {
            try {
                const res = await apiClient.put(`/leave-requests/${id}/reject`, { remarks });
                notify.toast('Leave request rejected.', 'info');
                await this.fetchLeaveRequests(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Rejection Failed', sanitizeApiError(err, 'Could not reject leave request. Please try again shortly.'));
                throw err;
            }
        },

        async fetchRegularizations(page = 1, params = {}) {
            try {
                const res = await apiClient.get('/regularization-requests', { params: { page, ...params } });
                this.regularizationRequests = res.data.data || res.data || [];
            } catch (err) {
                console.error('Failed to load regularizations:', err);
            }
        },

        async createRegularization(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/regularization-requests', payload);
                notify.success('Regularization Submitted', 'Your attendance regularization request has been submitted for approval.');
                await this.fetchRegularizations(1);
                return res.data;
            } catch (err) {
                notify.error('Submission Failed', sanitizeApiError(err, 'Could not submit regularization request. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async approveRegularization(id, remarks = '') {
            try {
                const res = await apiClient.put(`/regularization-requests/${id}/approve`, { remarks });
                notify.success('Regularization Approved', 'Punches updated and daily attendance recalculated.');
                await this.fetchRegularizations();
                return res.data;
            } catch (err) {
                notify.error('Approval Failed', sanitizeApiError(err, 'Could not approve regularization. Please try again shortly.'));
                throw err;
            }
        },

        async rejectRegularization(id, remarks = '') {
            try {
                const res = await apiClient.put(`/regularization-requests/${id}/reject`, {
                    remarks,
                    reason: remarks,
                });
                notify.toast('Regularization request rejected.', 'info');
                await this.fetchRegularizations();
                return res.data;
            } catch (err) {
                notify.error('Rejection Failed', sanitizeApiError(err, 'Could not reject regularization. Please try again shortly.'));
                throw err;
            }
        },

        async createLeaveType(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/leave-types', payload);
                notify.success('Leave Type Created', 'Leave type has been added.');
                await this.fetchLeaveTypes();
                return res.data;
            } catch (err) {
                notify.error('Creation Failed', sanitizeApiError(err, 'Could not create leave type. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async updateLeaveType(id, payload) {
            this.saving = true;
            try {
                const res = await apiClient.put(`/leave-types/${id}`, payload);
                notify.success('Leave Type Updated', 'Leave type changes saved.');
                await this.fetchLeaveTypes();
                return res.data;
            } catch (err) {
                notify.error('Update Failed', sanitizeApiError(err, 'Could not update leave type. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async deleteLeaveType(id) {
            try {
                const res = await apiClient.delete(`/leave-types/${id}`);
                notify.toast('Leave type deleted.', 'info');
                await this.fetchLeaveTypes();
                return res.data;
            } catch (err) {
                notify.error('Delete Failed', sanitizeApiError(err, 'Could not delete leave type. Please try again shortly.'));
                throw err;
            }
        },

        async allocateLeaveBalance(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/leave-balances/allocate', payload);
                notify.success('Balance Allocated', 'Employee leave balance has been updated.');
                await this.fetchLeaveBalances();
                return res.data;
            } catch (err) {
                notify.error('Allocation Failed', sanitizeApiError(err, 'Could not allocate leave balance. Please try again shortly.'));
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async cancelRegularization(id, remarks = '') {
            try {
                const res = await apiClient.post(`/regularization-requests/${id}/cancel`, {
                    cancellation_reason: remarks,
                    reason: remarks,
                });
                notify.success('Regularization Cancelled', 'Regularization request has been cancelled.');
                await this.fetchRegularizations();
                return res.data;
            } catch (err) {
                notify.error('Cancellation Failed', sanitizeApiError(err, 'Could not cancel regularization. Please try again shortly.'));
                throw err;
            }
        },

        async cancelLeaveRequest(id, reason = '') {
            try {
                const res = await apiClient.post(`/leave-requests/${id}/cancel`, {
                    cancellation_reason: reason,
                    reason: reason,
                });
                notify.success('Leave Request Cancelled', 'Leave request cancelled and balances restored.');
                await this.fetchLeaveRequests(this.pagination.current_page);
                return res.data;
            } catch (err) {
                notify.error('Cancellation Failed', sanitizeApiError(err, 'Could not cancel leave request. Please try again shortly.'));
                throw err;
            }
        },
    },
});
