import { defineStore } from 'pinia';
import apiClient from '../api/client';
import notify from '../utils/notify';
import { sanitizeApiError } from '../utils/apiError';

export const useReportStore = defineStore('report', {
    state: () => ({
        loading: false,
        error: null,
        dailyReportData: null,
        monthlyReportData: null,
        departmentReportData: null,
        payrollData: null,
    }),

    actions: {
        async fetchDailyReport(date, departmentId = null) {
            this.loading = true;
            this.error = null;
            try {
                const params = { date };
                if (departmentId) params.department_id = departmentId;
                const res = await apiClient.get('/reports/attendance/daily', { params });
                this.dailyReportData = res.data;
                return res.data;
            } catch (err) {
                this.error = sanitizeApiError(err, 'Daily attendance report is temporarily unavailable. Please try again shortly.');
                return null;
            } finally {
                this.loading = false;
            }
        },

        async fetchMonthlyReport(month, year, departmentId = null) {
            this.loading = true;
            this.error = null;
            try {
                const params = { month, year };
                if (departmentId) params.department_id = departmentId;
                const res = await apiClient.get('/reports/attendance/monthly', { params });
                this.monthlyReportData = res.data;
                return res.data;
            } catch (err) {
                this.error = sanitizeApiError(err, 'Monthly attendance report is temporarily unavailable. Please try again shortly.');
                return null;
            } finally {
                this.loading = false;
            }
        },

        async fetchDepartmentReport(startDate, endDate) {
            this.loading = true;
            this.error = null;
            try {
                const res = await apiClient.get('/reports/attendance/department', {
                    params: { start_date: startDate, end_date: endDate },
                });
                this.departmentReportData = res.data;
                return res.data;
            } catch (err) {
                this.error = sanitizeApiError(err, 'Department analytics are temporarily unavailable. Please try again shortly.');
                return null;
            } finally {
                this.loading = false;
            }
        },

        async exportReport(type, format = 'csv', params = {}) {
            try {
                const res = await apiClient.get('/reports/export', {
                    params: { type, format, ...params },
                    responseType: 'blob',
                });
                const blob = new Blob([res.data], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.setAttribute('download', `${type}_report_${new Date().toISOString().slice(0, 10)}.${format}`);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
                notify.toast('Report downloaded successfully.', 'success');
            } catch (err) {
                notify.error('Export Failed', 'Failed to export report data.');
            }
        },

        async fetchPayrollPreview(month, year, extraParams = {}) {
            this.loading = true;
            this.error = null;
            try {
                const res = await apiClient.get('/payroll/export', {
                    params: { month, year, format: 'json', ...extraParams },
                    responseType: 'json',
                });
                this.payrollData = res.data;
                return res.data;
            } catch (err) {
                this.error = sanitizeApiError(err, 'Payroll summary is temporarily unavailable. Please try again shortly.');
                return null;
            } finally {
                this.loading = false;
            }
        },

        async exportPayroll(month, year, format = 'csv', extraParams = {}) {
            try {
                const res = await apiClient.get('/payroll/export', {
                    params: { month, year, format, ...extraParams },
                    responseType: format === 'csv' ? 'blob' : 'json',
                });

                const paddedMonth = String(month).padStart(2, '0');
                const cutoffSuffix = extraParams.cycle_type === 'bi-monthly' && extraParams.cutoff_sequence
                    ? `_c${extraParams.cutoff_sequence}`
                    : '';
                if (format === 'csv') {
                    const blob = new Blob([res.data], { type: 'text/csv;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = url;
                    link.setAttribute('download', `payroll_${year}_${paddedMonth}${cutoffSuffix}.csv`);
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    URL.revokeObjectURL(url);
                    notify.toast('Payroll CSV exported.', 'success');
                } else {
                    this.payrollData = res.data;
                    const blob = new Blob([JSON.stringify(res.data, null, 2)], { type: 'application/json;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = url;
                    link.setAttribute('download', `payroll_${year}_${paddedMonth}${cutoffSuffix}.json`);
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    URL.revokeObjectURL(url);
                    notify.toast('Payroll JSON exported.', 'success');
                }
            } catch (err) {
                notify.error('Payroll Export Failed', 'Could not export payroll data.');
            }
        },
    },
});
