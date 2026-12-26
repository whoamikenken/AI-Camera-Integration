<template>
    <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 space-y-4 shadow-xs">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <h3 class="font-bold text-slate-900 dark:text-slate-100 text-base flex items-center gap-2">
                <span>💳</span> Leave Balances &amp; Entitlements
            </h3>
            <span class="text-xs text-slate-500 dark:text-slate-400 font-mono">Year: {{ new Date().getFullYear() }}</span>
        </div>

        <div v-if="leaveStore.loading" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
            <div v-for="i in 3" :key="i" class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 p-4 rounded-xl space-y-2.5 animate-pulse motion-reduce:animate-none">
                <div class="flex justify-between items-center">
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-1/3"></div>
                    <div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-16"></div>
                </div>
                <div class="w-full bg-slate-200 dark:bg-slate-700 h-2 rounded-full"></div>
                <div class="flex justify-between">
                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-1/4"></div>
                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-1/4"></div>
                </div>
            </div>
        </div>
        <div v-else-if="leaveStore.leaveBalances.length === 0" class="py-8 px-4 text-center flex flex-col items-center justify-center space-y-3">
            <div class="space-y-1 max-w-sm">
                <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">No leave balance quotas assigned yet.</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Define leave policies and allocate annual quotas so employees can view entitlements and submit requests.
                </p>
            </div>
            <button
                type="button"
                @click="emit('manage-allocations')"
                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-xl shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                <SlidersHorizontal class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>Configure Leave Allocations</span>
            </button>
        </div>
        <div v-else class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
            <div v-for="bal in leaveStore.leaveBalances" :key="bal.id" class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 p-4 rounded-xl space-y-2.5">
                <div class="flex justify-between items-center">
                    <span class="text-xs font-bold text-slate-700 dark:text-slate-200 uppercase tracking-wide">{{ bal.leave_type?.name || 'Leave' }}</span>
                    <span class="text-xs px-2.5 py-0.5 bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 rounded-full font-mono font-semibold">
                        {{ bal.remaining_days ?? bal.available ?? (Number(bal.allocated || 0) + Number(bal.carried_over || 0) - Number(bal.used || 0) - Number(bal.pending || 0)) }} left
                    </span>
                </div>
                <div class="w-full bg-slate-200 dark:bg-slate-700 h-2 rounded-full overflow-hidden" role="progressbar" :aria-valuenow="bal.used" aria-valuemin="0" :aria-valuemax="bal.allocated || 1" :aria-label="`${bal.leave_type?.name || 'Leave'} quota usage: ${bal.used} days out of ${bal.allocated} days`">
                    <div class="bg-indigo-600 dark:bg-indigo-500 h-full rounded-full transition-all duration-500" :style="{ width: `${Math.min(100, (bal.used / (bal.allocated || 1)) * 100)}%` }"></div>
                </div>
                <div class="flex justify-between text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                    <span>Used: <strong class="text-slate-700 dark:text-slate-200">{{ bal.used }}d</strong></span>
                    <span>Total: <strong class="text-slate-700 dark:text-slate-200">{{ bal.allocated }}d</strong></span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted } from 'vue';
import { SlidersHorizontal } from 'lucide-vue-next';
import { useLeaveStore } from '../../stores/leaveStore';

const emit = defineEmits(['manage-allocations']);
const leaveStore = useLeaveStore();

onMounted(() => {
    leaveStore.fetchLeaveBalances();
});
</script>
