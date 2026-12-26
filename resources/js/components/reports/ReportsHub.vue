<template>
    <div class="space-y-6">
        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                    <span>📈</span> Reports &amp; Analytics
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Audit attendance patterns, daily and monthly trends, and department analytics.</p>
            </div>
        </div>

        <AttendanceReports />
    </div>
</template>

<script setup>
import AttendanceReports from './AttendanceReports.vue';
</script>
