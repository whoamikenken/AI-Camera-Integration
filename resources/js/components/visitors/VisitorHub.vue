<template>
    <div class="space-y-5">
        <div class="bg-white dark:bg-slate-900 px-5 py-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
            <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <span aria-hidden="true">🏢</span> Visitor Management System
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Visitor registration, host notifications, badge issuance, and temporary biometric whitelist sync.</p>
        </div>

        <!-- Inline Non-Blocking Error Banner -->
        <SectionErrorBanner
            :message="visitorStore.error || ''"
            :retrying="visitorStore.loading"
            @retry="visitorStore.fetchVisits(visitorStore.pagination.current_page)"
        />

        <!-- Unified Module Tab Bar -->
        <ModuleTabs v-slot="{ tablistClass, getTabClass, handleKeydown }">
            <div role="tablist" aria-label="Visitor management tabs" class="flex flex-wrap items-center gap-1.5" :class="tablistClass" @keydown="handleKeydown">
                <button
                    type="button"
                    role="tab"
                    id="visitor-tab-dashboard"
                    :aria-selected="activeSubTab === 'dashboard' ? 'true' : 'false'"
                    aria-controls="visitor-panel-dashboard"
                    :tabindex="activeSubTab === 'dashboard' ? 0 : -1"
                    @click="activeSubTab = 'dashboard'"
                    :class="getTabClass(activeSubTab === 'dashboard')"
                >
                    <span aria-hidden="true">🪪</span> Visitor Overview
                </button>
                <button
                    type="button"
                    role="tab"
                    id="visitor-tab-watchlist"
                    :aria-selected="activeSubTab === 'watchlist' ? 'true' : 'false'"
                    aria-controls="visitor-panel-watchlist"
                    :tabindex="activeSubTab === 'watchlist' ? 0 : -1"
                    @click="activeSubTab = 'watchlist'"
                    :class="getTabClass(activeSubTab === 'watchlist')"
                >
                    <span aria-hidden="true">🛡️</span> Security Watchlist
                </button>
            </div>
        </ModuleTabs>

        <!-- Sub Tabs Content -->
        <div
            v-if="activeSubTab === 'dashboard'"
            id="visitor-panel-dashboard"
            role="tabpanel"
            aria-labelledby="visitor-tab-dashboard"
            tabindex="0"
            class="focus:outline-none"
        >
            <VisitorDashboard />
        </div>
        <div
            v-else-if="activeSubTab === 'watchlist'"
            id="visitor-panel-watchlist"
            role="tabpanel"
            aria-labelledby="visitor-tab-watchlist"
            tabindex="0"
            class="focus:outline-none"
        >
            <WatchlistManager />
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { useVisitorStore } from '../../stores/visitorStore';
import ModuleTabs from '../common/ModuleTabs.vue';
import SectionErrorBanner from '../common/SectionErrorBanner.vue';
import VisitorDashboard from './VisitorDashboard.vue';
import WatchlistManager from './WatchlistManager.vue';

const visitorStore = useVisitorStore();
const activeSubTab = ref('dashboard');
</script>
