<template>
    <div class="space-y-6">
        <!-- Live Overstay Prompt Banner -->
        <div
            v-if="overstayedVisits.length > 0"
            role="alert"
            class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div class="flex items-start gap-3">
                <span class="text-xl leading-none mt-0.5" aria-hidden="true">🚨</span>
                <div>
                    <div class="text-xs font-bold text-rose-900 dark:text-rose-200 uppercase tracking-wide">
                        Overstay Alert — {{ overstayedVisits.length }} Active Visitor{{ overstayedVisits.length > 1 ? 's' : '' }} Past Pass Expiry
                    </div>
                    <p class="text-xs text-rose-700 dark:text-rose-300 mt-0.5">
                        {{ overstayedVisits.map(v => v.visitor?.name || `${v.visitor?.first_name || ''} ${v.visitor?.last_name || ''}`.trim()).join(', ') }}
                        — temporary camera access is revoked on expiry. Please verify departure and check out.
                    </p>
                </div>
            </div>
            <button
                type="button"
                @click="filterOverstayed"
                class="px-3.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer shrink-0"
            >
                View Overstayed
            </button>
        </div>

        <!-- Module Header Bar with Primary Desk CTAs -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-5 rounded-2xl shadow-xs">
            <div class="min-w-0">
                <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 tracking-tight">Front Desk &amp; Express Check-In</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Check in walk-in guests, pre-register expected arrivals, and monitor temporary biometric camera access.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="openPreRegisterModal"
                    class="px-3.5 py-2 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold transition-colors inline-flex items-center gap-1.5 shadow-xs cursor-pointer whitespace-nowrap"
                    title="Pre-register expected visitor"
                >
                    <CalendarPlus class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Pre-Register</span>
                </button>
                <button
                    type="button"
                    @click="showWizard = true"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white rounded-xl text-xs font-semibold transition-colors inline-flex items-center gap-1.5 shadow-xs cursor-pointer whitespace-nowrap"
                >
                    <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Check In Visitor</span>
                </button>
            </div>
        </div>

        <!-- KPI Metrics Grid (4 Even Cards) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 uppercase font-bold tracking-wider">Expected Today</div>
                <div class="text-2xl font-bold text-slate-900 dark:text-slate-100 mt-1 font-mono">{{ visitorStore.stats.expected_today }}</div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Pre-registered</div>
            </div>
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-emerald-700 dark:text-emerald-400 uppercase font-bold tracking-wider">Currently On-Site</div>
                <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1 font-mono">{{ visitorStore.stats.checked_in }}</div>
                <div class="text-[10px] text-emerald-700 dark:text-emerald-400 font-medium mt-1">Active Camera Whitelist</div>
            </div>
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-rose-700 dark:text-rose-400 uppercase font-bold tracking-wider">Overstay Alert</div>
                <div class="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1 font-mono">{{ visitorStore.stats.overdue }}</div>
                <div class="text-[10px] text-rose-600 dark:text-rose-400 font-medium mt-1">Security Action Required</div>
            </div>
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-2xl shadow-xs">
                <div class="text-[11px] text-sky-700 dark:text-sky-400 uppercase font-bold tracking-wider">Checked Out</div>
                <div class="text-2xl font-bold text-sky-600 dark:text-sky-400 mt-1 font-mono">{{ visitorStore.stats.checked_out }}</div>
                <div class="text-[10px] text-sky-700 dark:text-sky-400 font-medium mt-1">Access Revoked</div>
            </div>
        </div>

        <!-- Active Visits Table -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 space-y-4 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse motion-reduce:animate-none"></span>
                    <h3 class="font-bold text-slate-900 dark:text-slate-100 text-base">Visitor Management &amp; Biometric Visit Log</h3>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="visitorStore.filters.search"
                        @input="debouncedSearch"
                        type="text"
                        placeholder="Search name, phone, badge..."
                        aria-label="Search visits"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs w-48"
                    />
                    <select aria-label="Filter visits by status" v-model="visitorStore.filters.status" @change="visitorStore.fetchVisits(1)"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
                        <option value="">All Statuses</option>
                        <option value="checked_in">Checked In (Active)</option>
                        <option value="overstayed">Overstayed</option>
                        <option value="expected">Expected</option>
                        <option value="checked_out">Checked Out</option>
                        <option value="no_show">No Show</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <input
                        v-model="visitorStore.filters.date"
                        @change="visitorStore.fetchVisits(1)"
                        type="date"
                        aria-label="Filter visits by date"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs"
                    />
                    <select aria-label="Filter visits by camera sync status" v-model="visitorStore.filters.sync_status" @change="visitorStore.fetchVisits(1)"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs">
                        <option value="">All Sync States</option>
                        <option value="synced">Synced</option>
                        <option value="partial">Partial</option>
                        <option value="pending">Pending</option>
                        <option value="failed">Failed</option>
                        <option value="revoked">Revoked</option>
                    </select>
                    <button aria-label="Refresh visits" @click="visitorStore.fetchVisits(1)" class="p-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 rounded-lg border border-slate-200 dark:border-slate-700 text-xs cursor-pointer transition-colors" title="Refresh">
                        🔄
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-800/70 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th scope="col" class="px-4 py-3">Visitor</th>
                            <th scope="col" class="px-4 py-3">Host &amp; Purpose</th>
                            <th scope="col" class="px-4 py-3">Check-In / Expiry</th>
                            <th scope="col" class="px-4 py-3">Visit Status</th>
                            <th scope="col" class="px-4 py-3">Camera Sync</th>
                            <th scope="col" class="px-4 py-3">Last Scan</th>
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template v-if="visitorStore.loading">
                            <tr v-for="i in 5" :key="`skel-visit-${i}`" class="animate-pulse motion-reduce:animate-none" aria-hidden="true">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                                        <div class="space-y-1.5 flex-1">
                                            <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-32"></div>
                                            <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-40"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-24 mb-1.5"></div>
                                    <div class="h-4 bg-slate-100 dark:bg-slate-800 rounded-full w-16"></div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-20 mb-1.5"></div>
                                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-24"></div>
                                </td>
                                <td class="px-4 py-3"><div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-20"></div></td>
                                <td class="px-4 py-3"><div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-16"></div></td>
                                <td class="px-4 py-3">
                                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-24 mb-1.5"></div>
                                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-16"></div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="h-6 bg-slate-200 dark:bg-slate-700 rounded-lg w-32 ml-auto"></div>
                                </td>
                            </tr>
                        </template>
                        <tr v-else-if="visitorStore.visits.length === 0" class="text-center">
                            <td colspan="7" class="py-10 text-slate-500 dark:text-slate-400 text-xs">No visits found.</td>
                        </tr>
                        <tr v-else v-for="visit in visitorStore.visits" :key="visit.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0 flex items-center justify-center">
                                        <img v-if="visit.visitor?.photo_url" :src="visit.visitor.photo_url" :alt="visit.visitor?.name" class="w-full h-full object-cover" />
                                        <span v-else class="text-base text-slate-400 dark:text-slate-500">👤</span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                                            <span>{{ visit.visitor?.first_name }} {{ visit.visitor?.last_name || '' }}</span>
                                            <span v-if="visit.badge_number" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-100 dark:border-indigo-500/30 font-bold">
                                                {{ visit.badge_number }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                            {{ visit.visitor?.company || 'Individual' }}
                                            <span v-if="visit.visitor?.phone"> · {{ visit.visitor.phone }}</span>
                                            <span v-if="visit.visitor?.camera_person_sn" class="font-mono text-slate-400 dark:text-slate-500"> · SN #{{ visit.visitor.camera_person_sn }}</span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="font-medium text-slate-800 dark:text-slate-200">{{ visit.host?.first_name ? `${visit.host.first_name} ${visit.host.last_name || ''}`.trim() : 'Front Desk' }}</div>
                                <span class="capitalize inline-block mt-0.5 px-2 py-0.5 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-full text-[10px] font-medium text-slate-700 dark:text-slate-300">{{ visit.purpose }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-300">
                                <div>In: {{ formatTime(visit.check_in_time) }}</div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Exp: {{ formatTime(visit.expires_at || visit.expected_departure) }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span v-if="visit.status === 'overstayed' || isOverstay(visit)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-100 dark:bg-rose-500/20 border border-rose-300 dark:border-rose-500/40 text-rose-700 dark:text-rose-300 animate-pulse motion-reduce:animate-none">
                                    ⚠️ Overstay
                                </span>
                                <span v-else-if="visit.status === 'checked_in'" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300">
                                    Checked In
                                </span>
                                <span v-else-if="visit.status === 'expected'" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-sky-50 dark:bg-sky-500/15 border border-sky-200 dark:border-sky-500/30 text-sky-700 dark:text-sky-300">
                                    Expected
                                </span>
                                <span v-else-if="visit.status === 'checked_out'" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                                    Checked Out
                                </span>
                                <span v-else-if="visit.status === 'no_show'" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300">
                                    No Show
                                </span>
                                <span v-else-if="visit.status === 'cancelled'" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-500 dark:text-slate-400 line-through">
                                    Cancelled
                                </span>
                                <span v-else class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                                    {{ visit.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        v-if="visit.sync_status === 'synced'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30"
                                    >
                                        ✓ Synced
                                    </span>
                                    <span
                                        v-else-if="visit.sync_status === 'partial'"
                                        :title="visit.sync_error || 'Partially synced across cameras'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 cursor-help"
                                    >
                                        ⚠️ Partial
                                    </span>
                                    <span
                                        v-else-if="visit.sync_status === 'failed'"
                                        :title="visit.sync_error || 'Camera sync failed'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 cursor-help"
                                    >
                                        ✕ Failed
                                    </span>
                                    <span
                                        v-else-if="visit.sync_status === 'revoked'"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700"
                                    >
                                        Revoked
                                    </span>
                                    <span
                                        v-else
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30"
                                    >
                                        ⏳ Pending
                                    </span>

                                    <button
                                        v-if="(visit.sync_status === 'failed' || visit.sync_status === 'partial' || visit.sync_status === 'pending') && visit.status !== 'expected'"
                                        type="button"
                                        @click="handleRetrySync(visit)"
                                        :disabled="retryingVisitId === visit.id"
                                        title="Retry Camera Whitelist Sync"
                                        class="px-1.5 py-0.5 text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 rounded cursor-pointer disabled:opacity-50"
                                    >
                                        {{ retryingVisitId === visit.id ? '...' : '🔄 Retry' }}
                                    </button>
                                </div>
                                <div v-if="visit.sync_status === 'failed' && visit.sync_error" class="text-[10px] text-rose-600 dark:text-rose-400 mt-0.5 max-w-[180px] truncate" :title="visit.sync_error">
                                    {{ visit.sync_error }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div v-if="visit.latest_access_log">
                                    <div class="font-medium text-slate-800 dark:text-slate-200 truncate max-w-[140px]">
                                        📷 {{ visit.latest_access_log.device?.name || visit.latest_access_log.device_id }}
                                    </div>
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">
                                        {{ formatTime(visit.latest_access_log.captured_at) }}
                                        <span v-if="visit.latest_access_log.similarity"> · {{ Number(visit.latest_access_log.similarity).toFixed(0) }}%</span>
                                        <span v-if="visit.access_logs_count > 1" class="text-indigo-600 dark:text-indigo-400 font-semibold"> ({{ visit.access_logs_count }} scans)</span>
                                    </div>
                                </div>
                                <span v-else class="text-[11px] text-slate-400 dark:text-slate-500">No scans yet</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                                <button
                                    v-if="visit.visitor_id"
                                    type="button"
                                    @click="openHistory(visit.visitor_id)"
                                    class="px-2 py-1 bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 rounded-lg text-xs font-semibold transition-colors cursor-pointer"
                                    title="View visitor profile, visit history & camera movement scans"
                                >
                                    📜 History
                                </button>
                                <button :aria-label="'Issue pass for ' + (visit.visitor?.first_name || '') + ' ' + (visit.visitor?.last_name || '')" @click="openBadge(visit)" class="px-2 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                                    🪪 Pass
                                </button>
                                <button v-if="visit.status === 'checked_in' || visit.status === 'overstayed'" :aria-label="'Check out ' + (visit.visitor?.first_name || '') + ' ' + (visit.visitor?.last_name || '')" @click="confirmCheckOut(visit)" class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold transition-colors shadow-xs cursor-pointer">
                                    Check Out
                                </button>
                                <button v-else-if="visit.status === 'expected'" :aria-label="'Check in ' + (visit.visitor?.first_name || '') + ' ' + (visit.visitor?.last_name || '')" @click="openDirectCheckInModal(visit)" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold transition-colors shadow-xs cursor-pointer">
                                    Check In
                                </button>
                                <button v-if="visit.status === 'expected' || visit.status === 'checked_in' || visit.status === 'overstayed'" :aria-label="'Cancel visit for ' + (visit.visitor?.first_name || '') + ' ' + (visit.visitor?.last_name || '')" @click="openCancelModal(visit)" class="px-2 py-1 bg-slate-600 hover:bg-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600 text-white rounded-lg text-xs font-semibold transition-colors shadow-xs cursor-pointer">
                                    Cancel
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Controls -->
            <div v-if="visitorStore.pagination.last_page > 1" class="flex items-center justify-between pt-3 border-t border-slate-100 dark:border-slate-800 text-xs text-slate-500 dark:text-slate-400">
                <div>
                    Page {{ visitorStore.pagination.current_page }} of {{ visitorStore.pagination.last_page }}
                    ({{ visitorStore.pagination.total }} total)
                </div>
                <div class="flex items-center gap-1.5">
                    <button
                        :disabled="visitorStore.pagination.current_page <= 1"
                        @click="visitorStore.fetchVisits(visitorStore.pagination.current_page - 1)"
                        aria-label="Previous page"
                        class="px-3 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 rounded-lg cursor-pointer transition-colors shadow-xs"
                    >
                        Previous
                    </button>
                    <button
                        :disabled="visitorStore.pagination.current_page >= visitorStore.pagination.last_page"
                        @click="visitorStore.fetchVisits(visitorStore.pagination.current_page + 1)"
                        aria-label="Next page"
                        class="px-3 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 rounded-lg cursor-pointer transition-colors shadow-xs"
                    >
                        Next
                    </button>
                </div>
            </div>
        </div>

        <!-- Modals -->
        <VisitorCheckInWizard :isOpen="showWizard" @close="showWizard = false" @completed="visitorStore.fetchVisits(1)" />
        <VisitorBadge :isOpen="showBadgeModal" :visit="selectedVisit" @close="showBadgeModal = false" />

        <!-- Visitor Profile & Movement History Modal -->
        <div
            v-if="showHistoryModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="visitor-history-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="showHistoryModal = false"
            @keydown.escape="showHistoryModal = false"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-3xl w-full max-h-[88vh] overflow-y-auto p-6 shadow-2xl space-y-5">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden flex items-center justify-center">
                            <img v-if="historyData?.visitor?.photo_url" :src="historyData.visitor.photo_url" :alt="historyData.visitor.name" class="w-full h-full object-cover" />
                            <span v-else class="text-xl text-slate-400 dark:text-slate-500">👤</span>
                        </div>
                        <div>
                            <h3 id="visitor-history-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">{{ historyData?.visitor?.name || 'Visitor History' }}</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ historyData?.visitor?.company || 'Individual' }}
                                <span v-if="historyData?.visitor?.phone"> · {{ historyData.visitor.phone }}</span>
                                <span v-if="historyData?.visitor?.camera_person_sn" class="font-mono"> · Camera SN #{{ historyData.visitor.camera_person_sn }}</span>
                            </p>
                        </div>
                    </div>
                    <button @click="showHistoryModal = false" aria-label="Close visitor history" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-xl font-bold cursor-pointer rounded-lg px-1 focus:outline-none focus:ring-2 focus:ring-indigo-500">&times;</button>
                </div>

                <div v-if="loadingHistory" class="space-y-5" aria-busy="true">
                    <span class="sr-only" role="status" aria-live="polite">Loading visitor history and camera movement logs...</span>
                    <div class="space-y-2" aria-hidden="true">
                        <div class="h-3.5 w-32 bg-slate-200 dark:bg-slate-700 rounded animate-pulse motion-reduce:animate-none"></div>
                        <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden divide-y divide-slate-100 dark:divide-slate-800">
                            <div v-for="i in 3" :key="`skel-hist-visit-${i}`" class="grid grid-cols-6 gap-3 px-3 py-2.5 animate-pulse motion-reduce:animate-none">
                                <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded"></div>
                                <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded"></div>
                                <div class="h-3.5 bg-slate-100 dark:bg-slate-800 rounded"></div>
                                <div class="h-3.5 bg-slate-100 dark:bg-slate-800 rounded"></div>
                                <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded"></div>
                                <div class="h-3.5 bg-slate-100 dark:bg-slate-800 rounded"></div>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-2" aria-hidden="true">
                        <div class="h-3.5 w-48 bg-slate-200 dark:bg-slate-700 rounded animate-pulse motion-reduce:animate-none"></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div v-for="i in 2" :key="`skel-hist-scan-${i}`" class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 animate-pulse motion-reduce:animate-none">
                                <div class="w-11 h-11 rounded-lg bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                                <div class="flex-1 space-y-1.5">
                                    <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-28"></div>
                                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-36"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <template v-else-if="historyData">
                    <!-- Past Visits -->
                    <div class="space-y-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400">
                            Visit History ({{ historyData.visits?.length || 0 }})
                        </h4>
                        <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden">
                            <table class="w-full text-xs text-left text-slate-700 dark:text-slate-300">
                                <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[10px] border-b border-slate-200 dark:border-slate-800">
                                    <tr>
                                        <th scope="col" class="px-3 py-2">Visit #</th>
                                        <th scope="col" class="px-3 py-2">Host / Purpose</th>
                                        <th scope="col" class="px-3 py-2">Check-In</th>
                                        <th scope="col" class="px-3 py-2">Check-Out</th>
                                        <th scope="col" class="px-3 py-2">Status</th>
                                        <th scope="col" class="px-3 py-2">Sync</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <tr v-for="v in historyData.visits" :key="v.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/60">
                                        <td class="px-3 py-2 font-mono font-semibold text-slate-900 dark:text-slate-100">#{{ v.id }} {{ v.badge_number ? `(${v.badge_number})` : '' }}</td>
                                        <td class="px-3 py-2">{{ v.host?.first_name || 'Front Desk' }} · <span class="capitalize">{{ v.purpose }}</span></td>
                                        <td class="px-3 py-2 font-mono">{{ formatDateTime(v.check_in_time) }}</td>
                                        <td class="px-3 py-2 font-mono">{{ formatDateTime(v.check_out_time) }}</td>
                                        <td class="px-3 py-2 uppercase font-bold text-[10px]">{{ v.status }}</td>
                                        <td class="px-3 py-2 uppercase font-bold text-[10px]">{{ v.sync_status || 'pending' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Camera Access Movement Logs -->
                    <div class="space-y-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400">
                            Camera Recognition Movement History ({{ historyData.access_logs?.length || 0 }})
                        </h4>
                        <div v-if="!historyData.access_logs?.length" class="p-6 text-center text-xs text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-800/70 rounded-xl border border-slate-200 dark:border-slate-800">
                            No camera recognition events logged for this visitor yet.
                        </div>
                        <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-64 overflow-y-auto pr-1">
                            <div
                                v-for="log in historyData.access_logs"
                                :key="log.id"
                                class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700"
                            >
                                <div class="w-11 h-11 rounded-lg bg-slate-900 dark:bg-slate-950 overflow-hidden shrink-0 flex items-center justify-center">
                                    <img v-if="log.snap_pic_url" :src="log.snap_pic_url" alt="Capture" class="w-full h-full object-cover" />
                                    <span v-else class="text-sm text-slate-500">📷</span>
                                </div>
                                <div class="flex-1 min-w-0 text-xs">
                                    <div class="font-bold text-slate-900 dark:text-slate-100 truncate">{{ log.device?.name || log.device_id }}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">
                                        {{ formatDateTime(log.captured_at) }}
                                    </div>
                                    <div class="text-[10px] text-emerald-700 dark:text-emerald-400 font-semibold">
                                        Visit #{{ log.visit_id || '—' }} · Confidence: {{ log.similarity ? `${Number(log.similarity).toFixed(1)}%` : 'N/A' }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Confirmation Modal -->
        <div v-if="showConfirmModal" role="dialog" aria-modal="true" aria-labelledby="confirm-dialog-title" tabindex="-1" class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4" @keydown.escape="showConfirmModal = false">
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-sm w-full p-6 shadow-2xl space-y-4">
                <h3 id="confirm-dialog-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Confirm Action</h3>
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ confirmMessage }}</p>
                <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2">
                    <button @click="showConfirmModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">Cancel</button>
                    <button @click="executeCheckOut" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer">Confirm</button>
                </div>
            </div>
        </div>

        <!-- Cancellation Modal -->
        <div
            v-if="showCancelModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cancel-visit-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="showCancelModal = false"
            @keydown.escape="showCancelModal = false"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 id="cancel-visit-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Cancel Visit</h3>
                    <button @click="showCancelModal = false" aria-label="Close cancel visit modal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer">&times;</button>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Are you sure you want to cancel the visit for
                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ visitToCancel?.visitor?.first_name }} {{ visitToCancel?.visitor?.last_name || '' }}</span>?
                    Camera biometric access will be immediately de-provisioned while retaining their profile and history.
                </p>
                <div>
                    <label for="cancel_visit_reason" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Cancellation Reason</label>
                    <textarea id="cancel_visit_reason" v-model="cancelReason" rows="3" placeholder="Enter reason for visit cancellation..." class="w-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 rounded-lg p-2.5 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button @click="showCancelModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                        Dismiss
                    </button>
                    <button :disabled="cancelling" @click="executeCancelVisit" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white text-xs font-semibold rounded-lg shadow-sm cursor-pointer">
                        <span v-if="cancelling">Cancelling...</span>
                        <span v-else>Confirm Cancel</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Pre-Register Visit Modal -->
        <div
            v-if="showPreRegisterModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="pre-register-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="showPreRegisterModal = false"
            @keydown.escape="showPreRegisterModal = false"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-lg w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="pre-register-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Pre-Register Expected Visit</h3>
                    <button type="button" @click="showPreRegisterModal = false" aria-label="Close pre-register modal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <form @submit.prevent="submitPreRegister" class="space-y-4">
                    <div role="group" aria-label="Visitor registration mode" class="flex gap-2 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl">
                        <button type="button" :aria-pressed="preRegForm.mode === 'existing' ? 'true' : 'false'" @click="preRegForm.mode = 'existing'" class="flex-1 py-1.5 text-xs font-semibold rounded-lg cursor-pointer transition-colors" :class="preRegForm.mode === 'existing' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-600 dark:text-slate-300'">
                            Returning Visitor
                        </button>
                        <button type="button" :aria-pressed="preRegForm.mode === 'new' ? 'true' : 'false'" @click="preRegForm.mode = 'new'" class="flex-1 py-1.5 text-xs font-semibold rounded-lg cursor-pointer transition-colors" :class="preRegForm.mode === 'new' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-600 dark:text-slate-300'">
                            New Visitor
                        </button>
                    </div>

                    <div v-if="preRegForm.mode === 'existing'" class="space-y-2">
                        <label for="prereg-visitor-search" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Search &amp; Select Visitor *</label>
                        <input
                            id="prereg-visitor-search"
                            v-model="preRegVisitorSearch"
                            @input="searchPreRegVisitors"
                            type="text"
                            placeholder="Type visitor name, phone, or company..."
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500"
                        />
                        <select
                            v-model="preRegForm.visitor_id"
                            aria-label="Select returning visitor"
                            required
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer"
                        >
                            <option value="">-- Choose a visitor --</option>
                            <option v-for="v in preRegVisitorOptions" :key="v.id" :value="v.id" :disabled="v.is_blocked">
                                {{ v.first_name }} {{ v.last_name || '' }} ({{ v.company || v.phone || 'Individual' }}){{ v.is_blocked ? ' [BLOCKED]' : '' }}
                            </option>
                        </select>
                    </div>

                    <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label for="prereg-fullname" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Full Name *</label>
                            <input id="prereg-fullname" v-model="preRegForm.full_name" type="text" required placeholder="Jane Doe" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                        </div>
                        <div>
                            <label for="prereg-company" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Company</label>
                            <input id="prereg-company" v-model="preRegForm.company" type="text" placeholder="Acme Inc." class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="prereg-phone" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone</label>
                            <input id="prereg-phone" v-model="preRegForm.phone" type="text" placeholder="+639..." class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="prereg-host" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Host Employee</label>
                            <select id="prereg-host" v-model="preRegForm.host_employee_id" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                                <option value="">Front Desk / Unassigned</option>
                                <option v-for="emp in hostEmployees" :key="emp.id" :value="emp.id">
                                    {{ emp.name || `${emp.first_name} ${emp.last_name || ''}` }} ({{ emp.employee_code }})
                                </option>
                            </select>
                        </div>
                        <div>
                            <label for="prereg-purpose" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Purpose</label>
                            <select id="prereg-purpose" v-model="preRegForm.purpose" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                                <option value="meeting">Meeting</option>
                                <option value="interview">Interview</option>
                                <option value="delivery">Delivery</option>
                                <option value="vendor">Vendor / Contractor</option>
                                <option value="maintenance">Maintenance</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="prereg-arrival" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Expected Arrival</label>
                            <input id="prereg-arrival" v-model="preRegForm.expected_arrival" type="datetime-local" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showPreRegisterModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">Cancel</button>
                        <button type="submit" :disabled="preRegistering" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer">
                            {{ preRegistering ? 'Saving...' : 'Pre-Register Visit' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Direct Check-In Confirmation Modal -->
        <div
            v-if="showDirectCheckInModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="direct-checkin-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="showDirectCheckInModal = false"
            @keydown.escape="showDirectCheckInModal = false"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="direct-checkin-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Confirm Visitor Check-In</h3>
                    <button type="button" @click="showDirectCheckInModal = false" aria-label="Close direct check-in modal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Check in <span class="font-bold text-slate-900 dark:text-slate-100">{{ directCheckInVisit?.visitor?.first_name }} {{ directCheckInVisit?.visitor?.last_name || '' }}</span> and provision temporary camera whitelist access.
                </p>

                <form @submit.prevent="submitDirectCheckIn" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="checkin-badge" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Badge Number</label>
                            <input id="checkin-badge" v-model="directCheckInForm.badge_number" type="text" placeholder="e.g. V-105" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-mono" />
                        </div>
                        <div>
                            <label for="checkin-expiry" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Pass Validity (Hours)</label>
                            <select id="checkin-expiry" v-model.number="directCheckInForm.expiry_hours" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                                <option :value="2">2 Hours</option>
                                <option :value="4">4 Hours</option>
                                <option :value="8">8 Hours (Full Day)</option>
                                <option :value="12">12 Hours</option>
                                <option :value="24">24 Hours</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700">
                        <div>
                            <div class="text-xs font-semibold text-slate-800 dark:text-slate-200">NDA / Safety Briefing Signed</div>
                            <div class="text-[10px] text-slate-500 dark:text-slate-400">Confirm visitor acknowledged site rules</div>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="directCheckInForm.nda_signed ? 'true' : 'false'"
                            aria-label="NDA signed"
                            @click="directCheckInForm.nda_signed = !directCheckInForm.nda_signed"
                            class="relative inline-flex h-5 w-9 items-center rounded-full transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-800"
                            :class="directCheckInForm.nda_signed ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-700'"
                        >
                            <span class="inline-block h-3.5 w-3.5 transform rounded-full bg-white transition-transform" :class="directCheckInForm.nda_signed ? 'translate-x-4.5' : 'translate-x-1'" />
                        </button>
                    </div>

                    <div>
                        <label for="checkin-photo" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Update Face Photo (Optional)</label>
                        <input id="checkin-photo" type="file" accept="image/jpeg,image/png,image/webp" @change="onDirectCheckInPhotoChange" class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 dark:file:bg-indigo-500/20 file:text-indigo-700 dark:file:text-indigo-300 cursor-pointer" />
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showDirectCheckInModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">Cancel</button>
                        <button type="submit" :disabled="directCheckingIn" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer">
                            {{ directCheckingIn ? 'Checking In...' : 'Confirm Check-In' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { Plus, CalendarPlus } from 'lucide-vue-next';
import apiClient from '../../api/client';
import { useVisitorStore } from '../../stores/visitorStore';
import VisitorCheckInWizard from './VisitorCheckInWizard.vue';
import VisitorBadge from './VisitorBadge.vue';

const visitorStore = useVisitorStore();
const showWizard = ref(false);
const showBadgeModal = ref(false);
const showConfirmModal = ref(false);
const confirmMessage = ref('');
const visitToCheckOut = ref(null);
const selectedVisit = ref(null);

const showCancelModal = ref(false);
const visitToCancel = ref(null);
const cancelReason = ref('');
const cancelling = ref(false);

const showPreRegisterModal = ref(false);
const preRegistering = ref(false);
const preRegVisitorSearch = ref('');
const preRegVisitorOptions = ref([]);
const hostEmployees = ref([]);
const preRegForm = reactive({
    mode: 'existing',
    visitor_id: '',
    full_name: '',
    company: '',
    phone: '',
    host_employee_id: '',
    purpose: 'meeting',
    expected_arrival: '',
});

const showDirectCheckInModal = ref(false);
const directCheckingIn = ref(false);
const directCheckInVisit = ref(null);
const directCheckInPhotoFile = ref(null);
const directCheckInForm = reactive({
    badge_number: '',
    expiry_hours: 8,
    nda_signed: true,
});

const retryingVisitId = ref(null);
const showHistoryModal = ref(false);
const loadingHistory = ref(false);
const historyData = ref(null);
let searchDebounce = null;
let preRegSearchDebounce = null;

onMounted(() => {
    visitorStore.fetchVisits(1);
});

const isOverstay = (visit) => {
    if (visit.status === 'overstayed' || visit.is_overstay) return true;
    const deadline = visit.expires_at || visit.expected_departure;
    if (visit.status === 'checked_in' && deadline) {
        return new Date(deadline) < new Date();
    }
    return false;
};

const overstayedVisits = computed(() => {
    return visitorStore.visits.filter(v => isOverstay(v));
});

const filterOverstayed = () => {
    visitorStore.filters.status = 'overstayed';
    visitorStore.fetchVisits(1);
};

const debouncedSearch = () => {
    if (searchDebounce) clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        visitorStore.fetchVisits(1);
    }, 250);
};

const openBadge = (visit) => {
    selectedVisit.value = visit;
    showBadgeModal.value = true;
};

const openHistory = async (visitorId) => {
    showHistoryModal.value = true;
    loadingHistory.value = true;
    historyData.value = null;
    try {
        historyData.value = await visitorStore.fetchVisitorHistory(visitorId);
    } finally {
        loadingHistory.value = false;
    }
};

const handleRetrySync = async (visit) => {
    retryingVisitId.value = visit.id;
    try {
        await visitorStore.retryVisitSync(visit.id);
    } finally {
        retryingVisitId.value = null;
    }
};

const confirmCheckOut = (visit) => {
    visitToCheckOut.value = visit;
    confirmMessage.value = `Check out visitor ${visit.visitor?.first_name || ''} and revoke temporary camera whitelist access?`;
    showConfirmModal.value = true;
};

const executeCheckOut = async () => {
    if (visitToCheckOut.value) {
        await visitorStore.checkOutVisit(visitToCheckOut.value.id);
        showConfirmModal.value = false;
        visitToCheckOut.value = null;
    }
};

const openCancelModal = (visit) => {
    visitToCancel.value = visit;
    cancelReason.value = '';
    showCancelModal.value = true;
};

const executeCancelVisit = async () => {
    if (visitToCancel.value) {
        cancelling.value = true;
        try {
            await visitorStore.cancelVisit(visitToCancel.value.id, cancelReason.value);
            showCancelModal.value = false;
            visitToCancel.value = null;
            cancelReason.value = '';
        } finally {
            cancelling.value = false;
        }
    }
};

const openDirectCheckInModal = (visit) => {
    directCheckInVisit.value = visit;
    directCheckInForm.badge_number = visit.badge_number || `V-${String(visit.id).padStart(3, '0')}`;
    directCheckInForm.expiry_hours = 8;
    directCheckInForm.nda_signed = visit.nda_signed ?? true;
    directCheckInPhotoFile.value = null;
    showDirectCheckInModal.value = true;
};

const onDirectCheckInPhotoChange = (e) => {
    directCheckInPhotoFile.value = e.target.files?.[0] || null;
};

const submitDirectCheckIn = async () => {
    if (!directCheckInVisit.value) return;
    directCheckingIn.value = true;
    try {
        const expiresAt = new Date(Date.now() + Number(directCheckInForm.expiry_hours || 8) * 3600 * 1000).toISOString();
        let payload;
        if (directCheckInPhotoFile.value) {
            payload = new FormData();
            payload.append('badge_number', directCheckInForm.badge_number || '');
            payload.append('expires_at', expiresAt);
            payload.append('nda_signed', directCheckInForm.nda_signed ? '1' : '0');
            payload.append('photo', directCheckInPhotoFile.value);
        } else {
            payload = {
                badge_number: directCheckInForm.badge_number || null,
                expires_at: expiresAt,
                nda_signed: !!directCheckInForm.nda_signed,
            };
        }
        await visitorStore.checkInVisit(directCheckInVisit.value.id, payload);
        showDirectCheckInModal.value = false;
        directCheckInVisit.value = null;
    } finally {
        directCheckingIn.value = false;
    }
};

const openPreRegisterModal = async () => {
    preRegForm.mode = 'existing';
    preRegForm.visitor_id = '';
    preRegForm.full_name = '';
    preRegForm.company = '';
    preRegForm.phone = '';
    preRegForm.host_employee_id = '';
    preRegForm.purpose = 'meeting';
    const nowLocal = new Date(Date.now() + 30 * 60000);
    preRegForm.expected_arrival = new Date(nowLocal.getTime() - nowLocal.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    preRegVisitorSearch.value = '';
    showPreRegisterModal.value = true;

    try {
        const [visitorsList, empRes] = await Promise.all([
            visitorStore.searchVisitors(''),
            hostEmployees.value.length ? Promise.resolve(null) : apiClient.get('/employees', { params: { all: true } }).catch(() => null),
        ]);
        preRegVisitorOptions.value = visitorsList || [];
        if (empRes?.data) {
            hostEmployees.value = Array.isArray(empRes.data) ? empRes.data : (empRes.data.data || []);
        }
    } catch {
        // Ignore load errors
    }
};

const searchPreRegVisitors = () => {
    if (preRegSearchDebounce) clearTimeout(preRegSearchDebounce);
    preRegSearchDebounce = setTimeout(async () => {
        preRegVisitorOptions.value = await visitorStore.searchVisitors(preRegVisitorSearch.value);
    }, 200);
};

const submitPreRegister = async () => {
    preRegistering.value = true;
    try {
        let visitorId = preRegForm.visitor_id;
        if (preRegForm.mode === 'new') {
            const created = await visitorStore.createVisitor({
                full_name: preRegForm.full_name,
                company: preRegForm.company || null,
                phone: preRegForm.phone || null,
            });
            visitorId = created.id;
        }
        if (!visitorId) return;

        await visitorStore.preRegisterVisit({
            visitor_id: Number(visitorId),
            host_employee_id: preRegForm.host_employee_id ? Number(preRegForm.host_employee_id) : null,
            purpose: preRegForm.purpose || 'meeting',
            expected_arrival: preRegForm.expected_arrival ? new Date(preRegForm.expected_arrival).toISOString() : undefined,
        });
        showPreRegisterModal.value = false;
    } finally {
        preRegistering.value = false;
    }
};

const formatTime = (ts) => {
    if (!ts) return '—';
    try {
        const d = new Date(ts);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {
        return ts;
    }
};

const formatDateTime = (ts) => {
    if (!ts) return '—';
    try {
        const d = new Date(ts);
        return d.toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
    } catch {
        return ts;
    }
};
</script>
