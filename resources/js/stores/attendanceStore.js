import { defineStore } from 'pinia';
import apiClient from '../api/client';
import notify from '../utils/notify';
import { sanitizeApiError } from '../utils/apiError';

export const useAttendanceStore = defineStore('attendance', {
    state: () => ({
        dailyRoster: [],
        records: [],
        punches: [],
        selectedDate: new Date().toISOString().slice(0, 10),
        selectedDepartmentId: '',
        selectedStatus: '',
        searchQuery: '',
        loading: false,
        finalizing: false,
        error: null,
        stats: {
            total_employees: 0,
            present: 0,
            absent: 0,
            late: 0,
            on_leave: 0,
            early_out: 0,
            half_day: 0,
            holiday: 0,
            attendance_rate: 0,
        },
        pagination: {
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: 0,
        },
        recentLivePunches: [],
    }),

    getters: {
        filteredRoster: (state) => {
            return state.dailyRoster.filter(item => {
                const name = `${item.employee?.first_name || ''} ${item.employee?.last_name || ''} ${item.employee?.personnel?.name || ''}`.toLowerCase();
                const code = (item.employee?.employee_code || '').toLowerCase();
                const query = state.searchQuery.toLowerCase();
                const matchesSearch = !query || name.includes(query) || code.includes(query);
                const matchesDept = !state.selectedDepartmentId || item.employee?.department_id == state.selectedDepartmentId;
                const matchesStatus = !state.selectedStatus || item.status === state.selectedStatus;
                return matchesSearch && matchesDept && matchesStatus;
            });
        },
    },

    actions: {
        setDate(date) {
            this.selectedDate = date;
            this.fetchDailyAttendance();
        },

        async fetchDailyAttendance() {
            this.loading = true;
            this.error = null;
            try {
                const params = {
                    date: this.selectedDate,
                };
                if (this.selectedDepartmentId) params.department_id = this.selectedDepartmentId;
                if (this.selectedStatus) params.status = this.selectedStatus;

                const res = await apiClient.get('/attendance/daily', { params });
                const data = res.data;

                if (Array.isArray(data)) {
                    this.dailyRoster = data;
                } else if (data.data) {
                    this.dailyRoster = data.data;
                } else if (data.roster) {
                    this.dailyRoster = data.roster;
                } else {
                    this.dailyRoster = [];
                }

                // Sync pagination from data.records if present
                if (data.records && typeof data.records === 'object') {
                    this.pagination = {
                        current_page: Number(data.records.current_page || 1),
                        last_page: Number(data.records.last_page || 1),
                        per_page: Number(data.records.per_page || 50),
                        total: Number(data.records.total || 0),
                    };
                }

                // Bind summary metrics from server if provided, fallback to local compute
                const summary = data.summary || data.stats;
                if (summary) {
                    const total = Number(summary.total ?? summary.total_employees ?? 0);
                    const present = Number(summary.present ?? 0);
                    this.stats = {
                        total_employees: total,
                        present: present,
                        absent: Number(summary.absent ?? 0),
                        late: Number(summary.late ?? 0),
                        on_leave: Number(summary.on_leave ?? 0),
                        early_out: Number(summary.early_out ?? 0),
                        half_day: Number(summary.half_day ?? 0),
                        holiday: Number(summary.holiday ?? 0),
                        attendance_rate: total > 0 ? Math.round((present / total) * 100) : 0,
                    };
                } else {
                    this.computeLocalStats();
                }
            } catch (err) {
                console.error('Failed to fetch daily attendance:', err);
                this.error = sanitizeApiError(err, 'Attendance records are temporarily unavailable. Please try again shortly.');
            } finally {
                this.loading = false;
            }
        },

        computeLocalStats() {
            const total = this.dailyRoster.length;
            const present = this.dailyRoster.filter(r => ['present', 'late', 'early_out', 'late_and_early_out', 'half_day'].includes(r.status)).length;
            const absent = this.dailyRoster.filter(r => r.status === 'absent').length;
            const late = this.dailyRoster.filter(r => r.is_late || ['late', 'late_and_early_out'].includes(r.status)).length;
            const on_leave = this.dailyRoster.filter(r => r.status === 'on_leave').length;
            const early_out = this.dailyRoster.filter(r => r.is_early_out || ['early_out', 'late_and_early_out'].includes(r.status)).length;
            const half_day = this.dailyRoster.filter(r => r.status === 'half_day').length;
            const holiday = this.dailyRoster.filter(r => r.status === 'holiday').length;

            this.stats = {
                total_employees: total,
                present,
                absent,
                late,
                on_leave,
                early_out,
                half_day,
                holiday,
                attendance_rate: total > 0 ? Math.round((present / total) * 100) : 0,
            };
        },

        async fetchEmployeePunches(employeeId, date = null) {
            try {
                const params = { employee_id: employeeId };
                if (date) params.date = date;
                const res = await apiClient.get('/attendance/punches', { params });
                this.punches = res.data.data || res.data || [];
                return this.punches;
            } catch (err) {
                this.error = sanitizeApiError(err, 'Punch logs are temporarily unavailable. Please try again shortly.');
                return [];
            }
        },

        async submitManualEntry(payload) {
            try {
                const res = await apiClient.post('/attendance/manual-entry', payload);
                notify.success('Manual Entry Added', 'Attendance punch recorded successfully.');
                await this.fetchDailyAttendance();
                return res.data;
            } catch (err) {
                notify.error('Entry Failed', sanitizeApiError(err, 'Could not record attendance entry. Please try again shortly.'));
                throw err;
            }
        },

        async overrideStatus(recordId, payload) {
            try {
                const res = await apiClient.put(`/attendance/${recordId}/override`, payload);
                notify.success('Status Overridden', 'Attendance status updated successfully.');
                await this.fetchDailyAttendance();
                return res.data;
            } catch (err) {
                notify.error('Override Failed', sanitizeApiError(err, 'Could not override status. Please try again shortly.'));
                throw err;
            }
        },

        async triggerDailyFinalizer(date = null) {
            this.finalizing = true;
            try {
                const res = await apiClient.post('/attendance/finalize-daily', {
                    date: date || this.selectedDate,
                });
                notify.success('Finalization Complete', res.data.message || 'Daily attendance records finalized.');
                await this.fetchDailyAttendance();
                return res.data;
            } catch (err) {
                notify.error('Finalization Error', sanitizeApiError(err, 'Failed to finalize attendance. Please try again shortly.'));
                throw err;
            } finally {
                this.finalizing = false;
            }
        },

        handleLivePunch(eventData) {
            if (!eventData || !eventData.punch) return;
            const punch = eventData.punch;
            this.recentLivePunches.unshift({
                ...punch,
                received_at: new Date().toISOString(),
            });
            if (this.recentLivePunches.length > 30) {
                this.recentLivePunches.pop();
            }

            // Update roster item in-place if viewing today
            const today = new Date().toISOString().slice(0, 10);
            if (this.selectedDate === today && eventData.record) {
                const idx = this.dailyRoster.findIndex(r => r.employee_id === eventData.record.employee_id);
                if (idx !== -1) {
                    this.dailyRoster[idx] = { ...this.dailyRoster[idx], ...eventData.record };
                    this.computeLocalStats();
                } else {
                    this.fetchDailyAttendance();
                }
            }
        },
    },
});
