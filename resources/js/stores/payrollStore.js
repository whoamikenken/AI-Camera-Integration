import { defineStore } from 'pinia';
import apiClient from '../api/client.js';
import notify from '../utils/notify.js';
import echo from '../echo.js';

export const usePayrollStore = defineStore('payroll', {
    state: () => ({
        loadingPolicies: false,
        savingPolicy: false,
        loadingPreview: false,
        loadingSummary: false,
        loadingRuns: false,
        loadingRunItems: false,
        loadingCompensation: false,
        loadingPayslips: false,
        loadingOvertime: false,
        saving: false,

        defaultPolicy: null,
        policies: [],
        groups: [],
        previewPeriods: [],
        previewError: null,
        attendanceSummary: null,

        runs: [],
        activeRun: null,
        runItems: [],
        runProgress: null,

        compensationProfiles: [],
        payComponents: [],
        employeePayComponents: [],
        adjustments: [],
        payslips: [],
        overtimeRequests: [],
        echoSubscribed: false,
        _refreshingKey: null,
    }),

    actions: {
        _syncRunInState(run) {
            if (!run || !run.id) return;
            if (this.activeRun?.id === run.id) {
                this.activeRun = { ...this.activeRun, ...run };
            }
            const idx = this.runs.findIndex((r) => r.id === run.id);
            if (idx !== -1) {
                this.runs[idx] = { ...this.runs[idx], ...run };
            } else {
                this.runs = [run, ...this.runs];
            }
        },

        subscribePayrollChannel() {
            if (this.echoSubscribed || !echo?.private) return;
            try {
                echo.private('payroll').listen('.PayrollRunProgressUpdated', (payload) => {
                    this.runProgress = payload;
                    const idx = this.runs.findIndex((r) => r.id === payload.run_id);
                    if (idx !== -1) {
                        this.runs[idx] = {
                            ...this.runs[idx],
                            status: payload.status,
                            blocking_anomalies_count: payload.blocking_anomalies_count ?? this.runs[idx].blocking_anomalies_count,
                        };
                    }
                    const isTerminal =
                        payload.status === 'COMPUTED' ||
                        payload.status === 'FAILED' ||
                        payload.status === 'FINALIZED';

                    if (this.activeRun?.id === payload.run_id) {
                        this.activeRun = {
                            ...this.activeRun,
                            status: payload.status,
                            blocking_anomalies_count: payload.blocking_anomalies_count ?? this.activeRun.blocking_anomalies_count,
                        };
                    }

                    if (isTerminal) {
                        const refreshKey = `${payload.run_id}:${payload.status}`;
                        if (this._refreshingKey !== refreshKey) {
                            this._refreshingKey = refreshKey;
                            const tasks = [];
                            if (this.activeRun?.id === payload.run_id) {
                                tasks.push(this.fetchRun(payload.run_id));
                                tasks.push(this.fetchRunItems(payload.run_id));
                            } else {
                                tasks.push(this.fetchRuns());
                            }
                            if (payload.status === 'FINALIZED') {
                                tasks.push(this.fetchPayslips());
                            }
                            Promise.all(tasks).finally(() => {
                                if (this._refreshingKey === refreshKey) {
                                    this._refreshingKey = null;
                                }
                            });
                        }
                    }
                });
                this.echoSubscribed = true;
            } catch {
                // Echo optional in non-browser/offline environments
            }
        },

        unsubscribePayrollChannel() {
            if (!this.echoSubscribed || !echo?.leave) return;
            try {
                echo.leave('payroll');
            } catch {
                // Ignore
            }
            this.echoSubscribed = false;
        },

        async fetchPolicies() {
            this.loadingPolicies = true;
            try {
                const res = await apiClient.get('/payroll/policies');
                const payload = res.data?.data || {};
                this.defaultPolicy = payload.default_policy || null;
                this.policies = payload.policies || [];
                this.groups = payload.groups || [];
                return payload;
            } catch (err) {
                notify.error('Payroll Policy Error', err.response?.data?.message || 'Failed to load payroll policies.');
                return null;
            } finally {
                this.loadingPolicies = false;
            }
        },

        async updatePolicy(id, payload) {
            this.savingPolicy = true;
            try {
                const res = await apiClient.put(`/payroll/policies/${id}`, payload);
                const updated = res.data?.data;
                if (updated) {
                    if (updated.is_default) {
                        this.defaultPolicy = updated;
                    }
                    const idx = this.policies.findIndex((p) => p.id === updated.id);
                    if (idx !== -1) {
                        this.policies[idx] = updated;
                    }
                }
                notify.toast('Payroll cycle & policy saved.', 'success');
                return { ok: true, data: updated };
            } catch (err) {
                const errors = err.response?.data?.errors || {};
                const message = err.response?.data?.message || 'Failed to save payroll policy.';
                notify.error('Validation Error', message);
                return { ok: false, message, errors };
            } finally {
                this.savingPolicy = false;
            }
        },

        async createGroup(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/payroll/groups', payload);
                notify.toast('Payroll group created.', 'success');
                await this.fetchPolicies();
                return res.data?.data;
            } catch (err) {
                notify.error('Group Creation Failed', err.response?.data?.message || 'Could not create payroll group.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async updateGroup(id, payload) {
            this.saving = true;
            try {
                const res = await apiClient.put(`/payroll/groups/${id}`, payload);
                notify.toast('Payroll group updated.', 'success');
                await this.fetchPolicies();
                return res.data?.data;
            } catch (err) {
                notify.error('Group Update Failed', err.response?.data?.message || 'Could not update payroll group.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async deleteGroup(id) {
            try {
                await apiClient.delete(`/payroll/groups/${id}`);
                notify.toast('Payroll group deleted.', 'info');
                await this.fetchPolicies();
            } catch (err) {
                notify.error('Delete Failed', err.response?.data?.message || 'Could not delete payroll group.');
                throw err;
            }
        },

        async fetchCyclePreview({ cycle_type, year, month = null, cutoff_1_end_day = null, cutoff_2_end_day = null, pay_day_1 = null, pay_day_2 = null }) {
            this.loadingPreview = true;
            this.previewError = null;
            try {
                const params = { cycle_type, year };
                if (month !== null && month !== '') params.month = month;
                if (cycle_type === 'bi-monthly') {
                    params.cutoff_1_end_day = cutoff_1_end_day;
                    params.cutoff_2_end_day = cutoff_2_end_day;
                    if (pay_day_2 !== null && pay_day_2 !== '') params.pay_day_2 = pay_day_2;
                }
                if (pay_day_1 !== null && pay_day_1 !== '') params.pay_day_1 = pay_day_1;

                const res = await apiClient.get('/payroll/cycles/preview', { params });
                this.previewPeriods = res.data?.data?.periods || [];
                return this.previewPeriods;
            } catch (err) {
                this.previewPeriods = [];
                this.previewError = err.response?.data?.message || 'Invalid cut-off configuration.';
                return [];
            } finally {
                this.loadingPreview = false;
            }
        },

        async fetchAttendanceSummary(params = {}) {
            this.loadingSummary = true;
            try {
                const res = await apiClient.get('/payroll/attendance-summary', { params });
                this.attendanceSummary = res.data;
                return res.data;
            } catch (err) {
                notify.error('Attendance Summary Error', err.response?.data?.message || 'Failed to load payroll attendance summary.');
                return null;
            } finally {
                this.loadingSummary = false;
            }
        },

        // Payroll Runs
        async fetchRuns(params = {}) {
            this.loadingRuns = true;
            try {
                const res = await apiClient.get('/payroll/runs', { params });
                this.runs = res.data?.data || res.data || [];
                if (!this.activeRun && this.runs.length > 0) {
                    this.activeRun = this.runs[0];
                }
                return this.runs;
            } catch (err) {
                notify.error('Payroll Runs Error', err.response?.data?.message || 'Failed to load payroll runs.');
                return [];
            } finally {
                this.loadingRuns = false;
            }
        },

        async createRun(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/payroll/runs', payload);
                const run = res.data?.data;
                notify.success('Payroll Run Created', `Draft run ${run?.run_code || ''} initialized.`);
                if (run) {
                    this._syncRunInState(run);
                    this.activeRun = run;
                    this.runItems = [];
                } else {
                    await this.fetchRuns();
                }
                return run;
            } catch (err) {
                notify.error('Run Creation Failed', err.response?.data?.message || 'Could not create payroll run.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async fetchRun(id) {
            try {
                const res = await apiClient.get(`/payroll/runs/${id}`);
                const run = res.data?.data;
                if (run) {
                    this.activeRun = run;
                    const idx = this.runs.findIndex((r) => r.id === run.id);
                    if (idx !== -1) this.runs[idx] = run;
                }
                return run;
            } catch (err) {
                notify.error('Payroll Run Error', err.response?.data?.message || 'Failed to load run details.');
                return null;
            }
        },

        async fetchRunItems(id, params = {}) {
            this.loadingRunItems = true;
            try {
                const res = await apiClient.get(`/payroll/runs/${id}/items`, { params });
                this.runItems = res.data?.data || res.data || [];
                return this.runItems;
            } catch (err) {
                notify.error('Ledger Error', err.response?.data?.message || 'Failed to load payroll items.');
                return [];
            } finally {
                this.loadingRunItems = false;
            }
        },

        async computeRun(id) {
            this.saving = true;
            try {
                const res = await apiClient.post(`/payroll/runs/${id}/compute`);
                notify.toast('Payroll calculation started.', 'info');
                const updated = res.data?.data;
                if (updated) {
                    this._syncRunInState(updated);
                }
                // When Echo is subscribed and calculation is queued asynchronously,
                // Echo's PayrollRunProgressUpdated event refreshes activeRun & items upon completion.
                if (!this.echoSubscribed) {
                    await Promise.all([
                        updated ? Promise.resolve(updated) : this.fetchRun(id),
                        this.fetchRunItems(id),
                    ]);
                } else if (updated && (updated.status === 'COMPUTED' || updated.status === 'FAILED')) {
                    await this.fetchRunItems(id);
                }
                return updated;
            } catch (err) {
                notify.error('Compute Failed', err.response?.data?.message || 'Could not compute payroll run.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async transitionRun(id, action, payload = {}) {
            this.saving = true;
            try {
                const res = await apiClient.post(`/payroll/runs/${id}/${action}`, payload);
                const updated = res.data?.data;
                if (updated) {
                    this._syncRunInState(updated);
                }

                if (res.status === 202) {
                    notify.toast(res.data?.message || `Payroll ${action} queued.`, 'info');
                    if (!this.echoSubscribed) {
                        await Promise.all([
                            updated ? Promise.resolve(updated) : this.fetchRun(id),
                            this.fetchRunItems(id),
                            action === 'finalize' ? this.fetchPayslips() : Promise.resolve(),
                        ]);
                    } else if (updated?.status === 'FINALIZED') {
                        await Promise.all([
                            this.fetchRunItems(id),
                            this.fetchPayslips(),
                        ]);
                    }
                    return updated;
                }

                notify.success('Run Updated', res.data?.message || 'Payroll run status updated.');
                if (!updated) {
                    await this.fetchRun(id);
                }
                if (action === 'finalize') {
                    await Promise.all([
                        this.fetchRunItems(id),
                        this.fetchPayslips(),
                    ]);
                } else if (action === 'void') {
                    await this.fetchRunItems(id);
                }
                return updated;
            } catch (err) {
                notify.error('Action Failed', err.response?.data?.message || `Failed to ${action} payroll run.`);
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async exportRun(id, runCode, format = 'xlsx') {
            try {
                const res = await apiClient.get(`/payroll/runs/${id}/export`, {
                    params: { format },
                    responseType: format === 'json' ? 'json' : 'blob',
                });
                const mime = format === 'xlsx'
                    ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    : (format === 'json' ? 'application/json' : 'text/csv;charset=utf-8;');
                const data = format === 'json' ? JSON.stringify(res.data, null, 2) : res.data;
                const blob = new Blob([data], { type: mime });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.setAttribute('download', `payroll_ledger_${runCode || id}.${format}`);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
                notify.toast(`Ledger exported as ${format.toUpperCase()}.`, 'success');
            } catch (err) {
                notify.error('Export Failed', err.response?.data?.message || 'Failed to export payroll ledger.');
            }
        },

        // Compensation & Pay Components
        async fetchCompensationProfiles(params = {}) {
            this.loadingCompensation = true;
            try {
                const res = await apiClient.get('/payroll/compensation-profiles', { params });
                this.compensationProfiles = res.data?.data || res.data || [];
                return this.compensationProfiles;
            } catch (err) {
                notify.error('Compensation Error', err.response?.data?.message || 'Failed to load compensation profiles.');
                return [];
            } finally {
                this.loadingCompensation = false;
            }
        },

        async saveCompensationProfile(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/payroll/compensation-profiles', payload);
                notify.toast('Compensation profile saved.', 'success');
                await this.fetchCompensationProfiles();
                return res.data?.data;
            } catch (err) {
                notify.error('Save Failed', err.response?.data?.message || 'Could not save compensation profile.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async fetchPayComponents() {
            try {
                const res = await apiClient.get('/payroll/pay-components');
                this.payComponents = res.data?.data || res.data || [];
                return this.payComponents;
            } catch (err) {
                notify.error('Pay Components Error', err.response?.data?.message || 'Failed to load pay components.');
                return [];
            }
        },

        async createPayComponent(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/payroll/pay-components', payload);
                notify.toast('Pay component created.', 'success');
                await this.fetchPayComponents();
                return res.data?.data;
            } catch (err) {
                notify.error('Create Failed', err.response?.data?.message || 'Could not create pay component.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async deletePayComponent(id) {
            try {
                await apiClient.delete(`/payroll/pay-components/${id}`);
                notify.toast('Pay component deleted.', 'info');
                await this.fetchPayComponents();
            } catch (err) {
                notify.error('Delete Failed', err.response?.data?.message || 'Could not delete pay component.');
                throw err;
            }
        },

        async fetchEmployeePayComponents(params = {}) {
            try {
                const res = await apiClient.get('/payroll/employee-pay-components', { params });
                this.employeePayComponents = res.data?.data || res.data || [];
                return this.employeePayComponents;
            } catch (err) {
                return [];
            }
        },

        async assignEmployeePayComponent(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/payroll/employee-pay-components', payload);
                notify.toast('Component assigned to employee.', 'success');
                await this.fetchEmployeePayComponents();
                return res.data?.data;
            } catch (err) {
                notify.error('Assignment Failed', err.response?.data?.message || 'Could not assign component.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async removeEmployeePayComponent(id) {
            try {
                await apiClient.delete(`/payroll/employee-pay-components/${id}`);
                notify.toast('Employee assignment removed.', 'info');
                await this.fetchEmployeePayComponents();
            } catch (err) {
                notify.error('Remove Failed', err.response?.data?.message || 'Could not remove assignment.');
                throw err;
            }
        },

        // Adjustments
        async fetchAdjustments(params = {}) {
            try {
                const res = await apiClient.get('/payroll/adjustments', { params });
                this.adjustments = res.data?.data || res.data || [];
                return this.adjustments;
            } catch (err) {
                return [];
            }
        },

        async createAdjustment(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/payroll/adjustments', payload);
                notify.toast('Payroll adjustment recorded.', 'success');
                await this.fetchAdjustments();
                return res.data?.data;
            } catch (err) {
                notify.error('Adjustment Failed', err.response?.data?.message || 'Could not create adjustment.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async voidAdjustment(id) {
            try {
                await apiClient.post(`/payroll/adjustments/${id}/void`);
                notify.toast('Adjustment voided.', 'info');
                await this.fetchAdjustments();
            } catch (err) {
                notify.error('Void Failed', err.response?.data?.message || 'Could not void adjustment.');
                throw err;
            }
        },

        // Payslips
        async fetchPayslips(params = {}) {
            this.loadingPayslips = true;
            try {
                const res = await apiClient.get('/payslips', { params });
                this.payslips = res.data?.data || res.data || [];
                return this.payslips;
            } catch (err) {
                notify.error('Payslips Error', err.response?.data?.message || 'Failed to load payslips.');
                return [];
            } finally {
                this.loadingPayslips = false;
            }
        },

        async downloadPayslip(payslip) {
            try {
                const res = await apiClient.get(`/payslips/${payslip.id}/download`, { responseType: 'blob' });
                const contentType = res.headers?.['content-type'] || 'application/pdf';
                const ext = contentType.includes('html') ? 'html' : 'pdf';
                const blob = new Blob([res.data], { type: contentType });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.setAttribute('download', `payslip_${payslip.payslip_number}.${ext}`);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
                notify.toast('Payslip downloaded.', 'success');
            } catch (err) {
                notify.error('Download Failed', err.response?.data?.message || 'Could not download payslip.');
            }
        },

        // Overtime Requests
        async fetchOvertimeRequests(params = {}) {
            this.loadingOvertime = true;
            try {
                const res = await apiClient.get('/overtime-requests', { params });
                this.overtimeRequests = res.data?.data || res.data || [];
                return this.overtimeRequests;
            } catch (err) {
                return [];
            } finally {
                this.loadingOvertime = false;
            }
        },

        async createOvertimeRequest(payload) {
            this.saving = true;
            try {
                const res = await apiClient.post('/overtime-requests', payload);
                notify.success('Overtime Submitted', 'Your overtime request has been submitted.');
                await this.fetchOvertimeRequests();
                return res.data?.data;
            } catch (err) {
                notify.error('Overtime Failed', err.response?.data?.message || 'Could not submit overtime request.');
                throw err;
            } finally {
                this.saving = false;
            }
        },

        async approveOvertimeRequest(id, approvedMinutes = null) {
            try {
                const res = await apiClient.put(`/overtime-requests/${id}/approve`, {
                    approved_minutes: approvedMinutes,
                });
                notify.success('Overtime Approved', 'Overtime request approved.');
                await this.fetchOvertimeRequests();
                return res.data?.data;
            } catch (err) {
                notify.error('Approval Failed', err.response?.data?.message || 'Could not approve overtime.');
                throw err;
            }
        },

        async rejectOvertimeRequest(id, reason = '') {
            try {
                const res = await apiClient.put(`/overtime-requests/${id}/reject`, {
                    rejection_reason: reason,
                });
                notify.toast('Overtime request rejected.', 'info');
                await this.fetchOvertimeRequests();
                return res.data?.data;
            } catch (err) {
                notify.error('Rejection Failed', err.response?.data?.message || 'Could not reject overtime.');
                throw err;
            }
        },
    },
});
