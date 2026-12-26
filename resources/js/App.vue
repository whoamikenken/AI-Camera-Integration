<template>
    <!-- AUTHENTICATION GATE: RENDER LOGIN PAGE IF UNAUTHENTICATED -->
    <div v-if="!authStore.isAuthenticated" class="min-h-screen">
        <LoginPage />
    </div>

    <!-- AUTHENTICATED SYSTEM SHELL: SIDENAV + MAIN CONTENT WORKSPACE -->
    <div
        v-else
        class="h-screen overflow-hidden bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 flex font-sans antialiased selection:bg-indigo-500 selection:text-white"
    >
        <!-- MOBILE BACKDROP OVERLAY -->
        <div
            v-if="mobileMenuOpen"
            @click="closeMobileMenu(true)"
            class="fixed inset-0 z-40 bg-slate-900/50 dark:bg-slate-950/80 backdrop-blur-xs lg:hidden transition-opacity"
        ></div>

        <!-- SIDEBAR NAVIGATION (SIDENAV) -->
        <aside
            id="sidebar-nav"
            ref="sidebarRef"
            aria-label="Main Navigation"
            @keydown.escape="closeMobileMenu(true)"
            class="fixed inset-y-0 left-0 z-50 w-72 h-full lg:h-screen shrink-0 bg-white dark:bg-slate-900 border-r border-slate-200/80 dark:border-slate-800 flex flex-col justify-between transition-transform duration-300 ease-in-out lg:static lg:translate-x-0 shadow-sm lg:shadow-none"
            :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- Sidenav Top: Brand & Identity -->
            <div
                class="px-4 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-start justify-between gap-2 shrink-0"
            >
                <div class="min-w-0 flex-1 space-y-2">
                    <img
                        :src="themeStore.isDark ? logoDark : logoLight"
                        alt="Pinnacle Technologies Logo"
                        class="h-7 w-auto max-w-[160px] object-contain"
                    />
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <h1
                                class="text-sm font-bold tracking-tight text-slate-900 dark:text-slate-100 whitespace-nowrap truncate"
                            >
                                AI Camera Hub
                            </h1>
                            <span
                                class="shrink-0 px-1.5 py-0.5 rounded text-[10px] font-extrabold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 uppercase font-mono"
                                >{{ APP_VERSION }}</span
                            >
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium truncate">
                            Biometric Vision &amp; Attendance
                        </p>
                    </div>
                </div>
                <!-- Close button on mobile -->
                <button
                    ref="mobileCloseBtnRef"
                    type="button"
                    @click="closeMobileMenu(true)"
                    aria-label="Close navigation menu"
                    class="lg:hidden shrink-0 inline-flex items-center justify-center min-h-[36px] min-w-[36px] text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    <X class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>

            <!-- Sidenav Menu Navigation Links (Grouped & Scrollable) -->
            <nav class="min-h-0 flex-1 overflow-y-auto px-3.5 py-4 space-y-6 scrollbar-thin">
                <div
                    v-for="group in navGroups"
                    :key="group.title"
                    class="space-y-1"
                >
                    <div
                        class="px-3 text-[10px] font-bold tracking-wider text-slate-600 dark:text-slate-400 uppercase"
                    >
                        {{ group.title }}
                    </div>

                    <div class="space-y-0.5 pt-1">
                        <button
                            v-for="item in group.items"
                            :key="item.id"
                            type="button"
                            :aria-current="currentTab === item.id ? 'page' : undefined"
                            @click="switchTab(item.id)"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer group focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="
                                currentTab === item.id
                                    ? 'bg-indigo-600 text-white shadow-xs font-bold'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-100/80 dark:hover:bg-slate-800/80'
                            "
                        >
                            <div class="flex items-center gap-2.5">
                                <span
                                    aria-hidden="true"
                                    class="text-sm transition-transform group-hover:scale-110"
                                    >{{ item.icon }}</span
                                >
                                <span>{{ item.label }}</span>
                            </div>

                            <!-- Badges / Indicators -->
                            <span
                                v-if="
                                    item.id === 'sync' &&
                                    store.stats.sync?.pending > 0
                                "
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-mono font-bold"
                                :class="
                                    currentTab === item.id
                                        ? 'bg-white/20 text-white'
                                        : 'bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300'
                                "
                            >
                                {{ store.stats.sync?.pending }}
                            </span>
                            <span
                                v-else-if="
                                    item.id === 'strangers' &&
                                    store.stats.telemetry?.strangers_today > 0
                                "
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-mono font-bold"
                                :class="
                                    currentTab === item.id
                                        ? 'bg-white/20 text-white'
                                        : 'bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300'
                                "
                            >
                                {{ store.stats.telemetry?.strangers_today }}
                            </span>
                            <span
                                v-else-if="
                                    item.id === 'alerts' &&
                                    store.stats.telemetry?.unresolved_alerts > 0
                                "
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-mono font-bold animate-pulse motion-reduce:animate-none"
                                :class="
                                    currentTab === item.id
                                        ? 'bg-white/20 text-white'
                                        : 'bg-rose-100 dark:bg-rose-500/20 text-rose-800 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30'
                                "
                            >
                                {{ store.stats.telemetry?.unresolved_alerts }}
                            </span>
                        </button>
                    </div>
                </div>
            </nav>

            <!-- Sidenav Bottom: User Identity & Sign Out -->
            <div class="shrink-0 p-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50">
                <div
                    class="flex items-center justify-between p-2 rounded-xl bg-white dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 shadow-2xs"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div
                            class="w-8 h-8 rounded-full bg-indigo-600 text-white font-bold text-xs flex items-center justify-center shrink-0 shadow-2xs"
                        >
                            {{ authStore.userInitials }}
                        </div>
                        <div class="min-w-0 text-left">
                            <div
                                class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate leading-tight"
                            >
                                {{ authStore.userName }}
                            </div>
                            <div
                                class="text-[10px] text-indigo-600 dark:text-indigo-400 font-semibold uppercase truncate"
                            >
                                {{ authStore.primaryRoleBadge }}
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="handleLogout"
                        aria-label="Sign out"
                        class="inline-flex items-center justify-center min-h-[36px] min-w-[36px] text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 rounded-lg transition-colors cursor-pointer shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                        title="Sign Out"
                    >
                        <LogOut class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </aside>

        <!-- MAIN WORKSPACE CONTENT AREA -->
        <div class="flex-1 flex flex-col min-w-0 h-screen overflow-y-auto">
            <!-- Top Sticky App Bar -->
            <header
                class="bg-white/90 dark:bg-slate-900/90 border-b border-slate-200/80 dark:border-slate-800 sticky top-0 z-30 backdrop-blur-md px-3 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-2 shadow-2xs shrink-0"
            >
                <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                    <!-- Mobile Menu Trigger -->
                    <button
                        ref="mobileMenuTriggerRef"
                        type="button"
                        @click="openMobileMenu"
                        :aria-expanded="mobileMenuOpen"
                        aria-controls="sidebar-nav"
                        aria-label="Open navigation menu"
                        class="lg:hidden shrink-0 inline-flex items-center justify-center min-h-[36px] min-w-[36px] rounded-xl text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        title="Open Menu"
                    >
                        <Menu class="w-4 h-4" aria-hidden="true" />
                    </button>

                    <!-- Current View Title & Breadcrumb -->
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 sm:gap-2 min-w-0">
                            <span class="text-base shrink-0" aria-hidden="true">{{
                                currentTabMeta.icon
                            }}</span>
                            <h2
                                class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 tracking-tight truncate min-w-0"
                            >
                                {{ currentTabMeta.label }}
                            </h2>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 hidden sm:block truncate">
                            {{ currentTabMeta.description }}
                        </p>
                    </div>
                </div>

                <!-- Header Right: Theme Switcher, Notifications & Profile -->
                <div class="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
                    <ThemeSwitcher :compact="true" />

                    <!-- Notification Bell -->
                    <NotificationBell />

                    <!-- Quick User Menu Dropdown -->
                    <div class="relative" ref="userMenuRef" :key="'user-menu-dropdown'">
                        <button
                            @click="userMenuOpen = !userMenuOpen"
                            aria-haspopup="menu"
                            :aria-expanded="userMenuOpen"
                            aria-label="User profile menu"
                            @keydown.escape="userMenuOpen = false"
                            class="inline-flex items-center justify-center gap-2 min-h-[36px] min-w-[36px] p-1 sm:px-1.5 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer border border-transparent hover:border-slate-200 dark:hover:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <div
                                class="w-7 h-7 rounded-full bg-indigo-600 text-white font-bold text-xs flex items-center justify-center shadow-2xs"
                            >
                                {{ authStore.userInitials }}
                            </div>
                            <span
                                class="text-slate-500 dark:text-slate-400 text-xs hidden md:inline"
                                aria-hidden="true"
                                >▾</span
                            >
                        </button>

                        <!-- Dropdown Menu -->
                        <div
                            v-if="userMenuOpen"
                            role="menu"
                            aria-orientation="vertical"
                            aria-label="User account actions"
                            @keydown.escape="userMenuOpen = false"
                            class="absolute right-0 mt-2 w-56 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-xl py-2 z-50 divide-y divide-slate-100 dark:divide-slate-800 animate-in fade-in zoom-in-95 duration-150"
                        >
                            <div class="px-4 py-2 text-xs" role="none">
                                <div class="font-bold text-slate-900 dark:text-slate-100">
                                    {{ authStore.userName }}
                                </div>
                                <div
                                    class="text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate"
                                >
                                    {{ authStore.userEmail }}
                                </div>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    <span
                                        v-for="role in authStore.roles"
                                        :key="role"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300"
                                    >
                                        {{ role }}
                                    </span>
                                </div>
                            </div>

                            <div class="py-1 text-xs" role="none">
                                <button
                                    role="menuitem"
                                    tabindex="0"
                                    @click="profileModalOpen = true; userMenuOpen = false"
                                    class="w-full text-left px-4 py-2 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 flex items-center gap-2 cursor-pointer focus:bg-slate-50 dark:focus:bg-slate-800 focus:outline-none"
                                >
                                    <span aria-hidden="true">👤</span> My Profile &amp; Password
                                </button>
                                <button
                                    v-if="canAccessSettings"
                                    role="menuitem"
                                    tabindex="0"
                                    @click="switchTab('settings'); userMenuOpen = false"
                                    class="w-full text-left px-4 py-2 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 flex items-center gap-2 cursor-pointer focus:bg-slate-50 dark:focus:bg-slate-800 focus:outline-none"
                                >
                                    <span aria-hidden="true">⚙️</span> System Settings
                                </button>
                            </div>

                            <div class="py-1 text-xs" role="none">
                                <button
                                    role="menuitem"
                                    tabindex="0"
                                    @click="handleLogout"
                                    class="w-full text-left px-4 py-2 hover:bg-rose-50 dark:hover:bg-rose-500/15 text-rose-600 dark:text-rose-400 font-semibold flex items-center gap-2 cursor-pointer focus:bg-rose-50 dark:focus:bg-rose-500/15 focus:outline-none"
                                >
                                    <span aria-hidden="true">🚪</span> Sign Out
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <!-- KPI Summary Metric Cards (Telemetry & Device views only) -->
            <section v-if="showTelemetryKpiStrip" class="px-4 sm:px-6 lg:px-8 pt-6">
                <!-- Skeleton loader when store stats are fetching -->
                <div
                    v-if="store.statsLoading"
                    class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3"
                    aria-label="Loading metric summaries"
                    aria-busy="true"
                >
                    <div
                        v-for="i in 6"
                        :key="i"
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs animate-pulse motion-reduce:animate-none space-y-2"
                    >
                        <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-20"></div>
                        <div class="h-7 bg-slate-200 dark:bg-slate-700 rounded w-14"></div>
                        <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-24"></div>
                    </div>
                </div>

                <div
                    v-else
                    class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3"
                >
                    <!-- Metric 1: Total Verifications Today -->
                    <div
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
                    >
                        <div
                            class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider"
                        >
                            Scans Today
                        </div>
                        <div
                            class="text-2xl font-bold text-slate-900 dark:text-slate-100 mt-1 font-mono"
                        >
                            {{ store.stats.telemetry?.total_scans_today || 0 }}
                        </div>
                        <div
                            class="text-[10px] text-emerald-700 dark:text-emerald-400 font-medium mt-0.5"
                        >
                            {{
                                store.stats.telemetry?.allowed_today || 0
                            }}
                            allowed passes
                        </div>
                    </div>

                    <!-- Metric 2: Unregistered Strangers -->
                    <div
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
                    >
                        <div
                            class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider"
                        >
                            Strangers Today
                        </div>
                        <div
                            class="text-2xl font-bold text-amber-700 dark:text-amber-400 mt-1 font-mono"
                        >
                            {{ store.stats.telemetry?.strangers_today || 0 }}
                        </div>
                        <div
                            class="text-[10px] text-amber-700 dark:text-amber-300 font-medium mt-0.5"
                        >
                            Unregistered face captures
                        </div>
                    </div>

                    <!-- Metric 3: AI Safety & Security Alerts -->
                    <div
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
                        :class="
                            store.stats.telemetry?.unresolved_alerts > 0
                                ? 'border-rose-300 dark:border-rose-500/40 bg-rose-50/30 dark:bg-rose-500/10'
                                : ''
                        "
                    >
                        <div
                            class="text-[11px] font-bold uppercase tracking-wider flex items-center justify-between"
                            :class="
                                store.stats.telemetry?.unresolved_alerts > 0
                                    ? 'text-rose-700 dark:text-rose-300'
                                    : 'text-slate-500 dark:text-slate-400'
                            "
                        >
                            <span>AI Alerts</span>
                            <span
                                v-if="
                                    store.stats.telemetry?.unresolved_alerts > 0
                                "
                                class="w-2 h-2 rounded-full bg-rose-500 animate-ping motion-reduce:animate-none"
                            ></span>
                        </div>
                        <div
                            class="text-2xl font-bold mt-1 font-mono"
                            :class="
                                store.stats.telemetry?.unresolved_alerts > 0
                                    ? 'text-rose-600 dark:text-rose-400'
                                    : 'text-slate-900 dark:text-slate-100'
                            "
                        >
                            {{ store.stats.telemetry?.alerts_today || 0 }}
                        </div>
                        <div
                            class="text-[10px] font-medium mt-0.5"
                            :class="
                                store.stats.telemetry?.unresolved_alerts > 0
                                    ? 'text-rose-700 dark:text-rose-300 font-bold'
                                    : 'text-slate-500 dark:text-slate-400'
                            "
                        >
                            {{
                                store.stats.telemetry?.unresolved_alerts || 0
                            }}
                            unresolved
                        </div>
                    </div>

                    <!-- Metric 4: Online Camera Fleet -->
                    <div
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
                    >
                        <div
                            class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider"
                        >
                            Active Cameras
                        </div>
                        <div
                            class="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 font-mono"
                        >
                            {{ store.stats.devices?.online || 0 }} /
                            {{ store.stats.devices?.total || 0 }}
                        </div>
                        <div
                            class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 font-medium"
                        >
                            {{ store.stats.devices?.offline || 0 }} offline
                        </div>
                    </div>

                    <!-- Metric 5: Personnel Face Library -->
                    <div
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
                    >
                        <div
                            class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider"
                        >
                            Face Library
                        </div>
                        <div
                            class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 font-mono"
                        >
                            {{ store.stats.personnel?.total || 0 }}
                        </div>
                        <div
                            class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 font-medium"
                        >
                            {{ store.stats.personnel?.whitelisted || 0 }} allow
                            /
                            {{ store.stats.personnel?.blacklisted || 0 }} block
                        </div>
                    </div>

                    <!-- Metric 6: Redis Outbox Queue -->
                    <div
                        class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
                        :class="
                            store.stats.sync?.failed > 0
                                ? 'border-rose-300 dark:border-rose-500/40 bg-rose-50/30 dark:bg-rose-500/10'
                                : ''
                        "
                    >
                        <div
                            class="text-[11px] font-bold uppercase tracking-wider"
                            :class="
                                store.stats.sync?.failed > 0
                                    ? 'text-rose-700 dark:text-rose-300'
                                    : 'text-slate-500 dark:text-slate-400'
                            "
                        >
                            Sync Outbox
                        </div>
                        <div
                            class="text-2xl font-bold mt-1 font-mono"
                            :class="
                                store.stats.sync?.failed > 0
                                    ? 'text-rose-600 dark:text-rose-400'
                                    : 'text-slate-900 dark:text-slate-100'
                            "
                        >
                            {{
                                (store.stats.sync?.pending || 0) === 0 &&
                                (store.stats.sync?.failed || 0) > 0
                                    ? store.stats.sync.failed
                                    : store.stats.sync?.pending || 0
                            }}
                        </div>
                        <div
                            class="text-[10px] mt-0.5"
                            :class="
                                store.stats.sync?.failed > 0
                                    ? 'text-rose-700 dark:text-rose-400 font-bold'
                                    : 'text-slate-500 dark:text-slate-400 font-medium'
                            "
                        >
                            <template
                                v-if="
                                    (store.stats.sync?.pending || 0) === 0 &&
                                    (store.stats.sync?.failed || 0) > 0
                                "
                            >
                                failed {{ store.stats.sync.failed === 1 ? "task" : "tasks" }} • 0 pending
                            </template>
                            <template v-else>
                                {{ store.stats.sync?.failed || 0 }} failed tasks
                            </template>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Dynamic Active View Workspace -->
            <main class="px-4 sm:px-6 lg:px-8 py-6 flex-1 flex flex-col">
                <div class="flex-1">
                    <LiveTelemetry v-if="currentTab === 'live'" />
                    <StrangerSnapsMonitor
                        v-else-if="currentTab === 'strangers'"
                    />
                    <DeviceAlertsCenter v-else-if="currentTab === 'alerts'" />
                    <EmployeeDirectory v-else-if="currentTab === 'employees'" />
                    <ScheduleHub v-else-if="currentTab === 'schedules'" />
                    <AttendanceHub v-else-if="currentTab === 'attendance'" />
                    <LeaveHub v-else-if="currentTab === 'leave'" />
                    <SelfServicePortal v-else-if="currentTab === 'selfservice'" />
                    <VisitorHub v-else-if="currentTab === 'visitors'" />
                    <ReportsHub v-else-if="currentTab === 'reports'" />
                    <PayrollHub v-else-if="currentTab === 'payroll'" />
                    <PersonnelManager v-else-if="currentTab === 'personnel'" />
                    <DeviceManager v-else-if="currentTab === 'devices'" />
                    <AccessLogsHistory v-else-if="currentTab === 'logs'" />
                    <SyncTasksMonitor v-else-if="currentTab === 'sync'" />
                    <SettingsHub v-else-if="currentTab === 'settings'" />
                </div>
            </main>
        </div>

        <UserProfileModal :isOpen="profileModalOpen" @close="profileModalOpen = false" />
    </div>
</template>

<script>
export const APP_VERSION = "v4.2";
</script>

<script setup>
import {
    ref,
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    defineAsyncComponent,
    watch,
} from "vue";
import { LogOut, Menu, X } from "lucide-vue-next";
import logoLight from "../images/pinnacle-logo-light.svg";
import logoDark from "../images/pinnacle-logo-dark.svg";
import { useCameraStore } from "./stores/cameraStore";
import { useAuthStore } from "./stores/authStore";
import { useAttendanceStore } from "./stores/attendanceStore";
import { useVisitorStore } from "./stores/visitorStore";
import { useNotificationStore } from "./stores/notificationStore";
import { useThemeStore } from "./stores/themeStore";
import echo from "./echo";
import LoginPage from "./views/LoginPage.vue";
import NotificationBell from "./components/notifications/NotificationBell.vue";
import ThemeSwitcher from "./components/common/ThemeSwitcher.vue";
import UserProfileModal from "./components/common/UserProfileModal.vue";

// Async Loaded Views
const LiveTelemetry = defineAsyncComponent(
    () => import("./views/LiveTelemetry.vue"),
);
const StrangerSnapsMonitor = defineAsyncComponent(
    () => import("./views/StrangerSnapsMonitor.vue"),
);
const DeviceAlertsCenter = defineAsyncComponent(
    () => import("./views/DeviceAlertsCenter.vue"),
);
const PersonnelManager = defineAsyncComponent(
    () => import("./views/PersonnelManager.vue"),
);
const DeviceManager = defineAsyncComponent(
    () => import("./views/DeviceManager.vue"),
);
const AccessLogsHistory = defineAsyncComponent(
    () => import("./views/AccessLogsHistory.vue"),
);
const SyncTasksMonitor = defineAsyncComponent(
    () => import("./views/SyncTasksMonitor.vue"),
);

// Async Loaded Hubs & Directories
const SettingsHub = defineAsyncComponent(
    () => import("./components/settings/SettingsHub.vue"),
);
const EmployeeDirectory = defineAsyncComponent(
    () => import("./components/employees/EmployeeDirectory.vue"),
);
const ScheduleHub = defineAsyncComponent(
    () => import("./components/schedules/ScheduleHub.vue"),
);
const AttendanceHub = defineAsyncComponent(
    () => import("./components/attendance/AttendanceHub.vue"),
);
const LeaveHub = defineAsyncComponent(
    () => import("./components/leave/LeaveHub.vue"),
);
const VisitorHub = defineAsyncComponent(
    () => import("./components/visitors/VisitorHub.vue"),
);
const ReportsHub = defineAsyncComponent(
    () => import("./components/reports/ReportsHub.vue"),
);
const PayrollHub = defineAsyncComponent(
    () => import("./components/payroll/PayrollHub.vue"),
);
const SelfServicePortal = defineAsyncComponent(
    () => import("./views/SelfServicePortal.vue"),
);

const store = useCameraStore();
const authStore = useAuthStore();
const attendanceStore = useAttendanceStore();
const visitorStore = useVisitorStore();
const notificationStore = useNotificationStore();
const themeStore = useThemeStore();

const ACTIVE_TAB_STORAGE_KEY = "camera_hub_active_tab";
const VALID_TAB_IDS = new Set([
    "live",
    "strangers",
    "alerts",
    "devices",
    "selfservice",
    "attendance",
    "leave",
    "employees",
    "schedules",
    "visitors",
    "personnel",
    "logs",
    "reports",
    "payroll",
    "sync",
    "settings",
]);

const resolveInitialTab = () => {
    if (typeof window !== "undefined") {
        const hashTab = window.location.hash.replace(/^#\/?/, "").trim();
        if (hashTab && VALID_TAB_IDS.has(hashTab)) {
            return hashTab;
        }
        try {
            const savedTab = localStorage.getItem(ACTIVE_TAB_STORAGE_KEY);
            if (savedTab && VALID_TAB_IDS.has(savedTab)) {
                return savedTab;
            }
        } catch {
            // Ignore storage access errors
        }
    }
    return "live";
};

const persistTab = (tabId, { replaceHistory = false } = {}) => {
    if (typeof window === "undefined") return;
    try {
        localStorage.setItem(ACTIVE_TAB_STORAGE_KEY, tabId);
    } catch {
        // Ignore storage access errors
    }
    const targetHash = `#${tabId}`;
    if (window.location.hash !== targetHash) {
        if (replaceHistory && window.history?.replaceState) {
            window.history.replaceState(null, "", targetHash);
        } else {
            window.location.hash = targetHash;
        }
    }
};

const currentTab = ref(resolveInitialTab());
const userMenuOpen = ref(false);
const userMenuRef = ref(null);
const mobileMenuOpen = ref(false);
const mobileMenuTriggerRef = ref(null);
const mobileCloseBtnRef = ref(null);
const sidebarRef = ref(null);
const profileModalOpen = ref(false);

const openMobileMenu = () => {
    mobileMenuOpen.value = true;
    nextTick(() => {
        mobileCloseBtnRef.value?.focus();
    });
};

const closeMobileMenu = (restoreFocus = false) => {
    if (!mobileMenuOpen.value) return;
    mobileMenuOpen.value = false;
    if (restoreFocus) {
        nextTick(() => {
            mobileMenuTriggerRef.value?.focus();
        });
    }
};

const handleGlobalKeydown = (event) => {
    if (event.key === "Escape" && mobileMenuOpen.value) {
        event.preventDefault();
        closeMobileMenu(true);
    }
};

const handleClickOutside = (event) => {
    if (
        userMenuOpen.value &&
        userMenuRef.value &&
        !userMenuRef.value.contains(event.target)
    ) {
        userMenuOpen.value = false;
    }
};

const rawNavGroups = [
    {
        title: "Real-Time Telemetry",
        items: [
            {
                id: "live",
                label: "Live Telemetry",
                icon: "📹",
                description:
                    "Real-time facial recognition and pass-through event stream",
                roles: ["super-admin", "admin", "security"],
                permissions: ["devices.view"],
            },
            {
                id: "strangers",
                label: "Stranger Snaps",
                icon: "🎭",
                description:
                    "Unregistered face biometric detections and identity discovery",
                roles: ["super-admin", "admin", "security"],
                permissions: ["devices.view"],
            },
            {
                id: "alerts",
                label: "AI Alerts & Alarms",
                icon: "🚨",
                description:
                    "PPE safety, intrusion, fire/smoke, and edge AI security alarms",
                roles: ["super-admin", "admin", "security"],
                permissions: ["devices.view", "devices.manage"],
            },
            {
                id: "devices",
                label: "Camera Devices",
                icon: "📡",
                description:
                    "Edge camera fleet management, health, and parameters",
                roles: ["super-admin", "admin", "security"],
                permissions: ["devices.view", "devices.manage"],
            },
        ],
    },
    {
        title: "Workforce & Attendance",
        items: [
            {
                id: "selfservice",
                label: "Self-Service Portal",
                icon: "🙋",
                description:
                    "Personal leave requests, attendance regularizations, overtime & payslips",
                roles: [
                    "super-admin",
                    "admin",
                    "hr-manager",
                    "manager",
                    "employee",
                    "receptionist",
                ],
                permissions: ["selfservice.view"],
            },
            {
                id: "attendance",
                label: "Attendance Engine",
                icon: "📊",
                description: "Biometric time clock, roster, and live punches",
                roles: ["super-admin", "admin", "hr-manager", "manager", "security"],
                permissions: ["attendance.view"],
            },
            {
                id: "leave",
                label: "Leave & Quotas",
                icon: "🏖️",
                description:
                    "Employee leave requests, approvals, and team calendar",
                roles: ["super-admin", "admin", "hr-manager", "manager"],
                permissions: ["leaves.view"],
            },
            {
                id: "employees",
                label: "Employee Directory",
                icon: "👤",
                description:
                    "Staff profiles, biometric linkage, and department hierarchy",
                roles: ["super-admin", "admin", "hr-manager", "manager"],
                permissions: ["employees.view", "employees.manage"],
                requireRoleMatch: true,
            },
            {
                id: "schedules",
                label: "Work Schedules",
                icon: "🕐",
                description:
                    "Shift rules, roster assignments, and holiday calendar",
                roles: ["super-admin", "admin", "hr-manager", "manager"],
                permissions: ["schedules.view", "shifts.view"],
            },
        ],
    },
    {
        title: "Access & Face Library",
        items: [
            {
                id: "visitors",
                label: "Visitor Management",
                icon: "🏢",
                description:
                    "Visitor check-in, badges, and temporary camera whitelists",
                roles: [
                    "super-admin",
                    "admin",
                    "receptionist",
                    "security",
                    "hr-manager",
                ],
                permissions: ["visitors.view"],
            },
            {
                id: "personnel",
                label: "Personnel & Faces",
                icon: "👥",
                description:
                    "Whitelist and blacklist identity database synchronized to cameras",
                roles: ["super-admin", "admin", "security", "hr-manager"],
                permissions: ["personnel.view"],
            },
            {
                id: "logs",
                label: "Access Audit Logs",
                icon: "📋",
                description:
                    "Historical verification log search, filters, and records",
                roles: ["super-admin", "admin", "security", "hr-manager"],
                permissions: ["devices.view", "attendance.view"],
                requireRoleMatch: true,
            },
        ],
    },
    {
        title: "System & Analytics",
        items: [
            {
                id: "reports",
                label: "Reports & Analytics",
                icon: "📈",
                description:
                    "Attendance metrics, daily/monthly trends, and department analytics",
                roles: ["super-admin", "admin", "hr-manager", "manager"],
                permissions: ["reports.view"],
            },
            {
                id: "payroll",
                label: "Payroll",
                icon: "💰",
                description:
                    "Monthly payable days, overtime hours, and payroll exports",
                roles: ["super-admin", "admin", "hr-manager"],
                permissions: ["payroll.view"],
                requireRoleMatch: true,
            },
            {
                id: "sync",
                label: "Sync Outbox Queue",
                icon: "⚡",
                description:
                    "Asynchronous edge camera dispatch job queue tracking",
                roles: ["super-admin", "admin", "security"],
                permissions: ["devices.manage"],
            },
            {
                id: "settings",
                label: "Settings & Org",
                icon: "⚙️",
                description:
                    "System parameters, department hierarchy, and audit logs",
                requiresAdmin: true,
                permissions: [
                    "users.view",
                    "users.manage",
                    "roles.manage",
                    "settings.view",
                    "settings.manage",
                ],
            },
        ],
    },
];

const canAccessItem = (item) => {
    if (authStore.isSuperAdmin) return true;
    const hasPermsLoaded =
        Array.isArray(authStore.permissions) && authStore.permissions.length > 0;
    const permOk =
        !item.permissions ||
        item.permissions.some((p) => authStore.hasPermission(p));
    const roleOk = !item.roles || authStore.hasAnyRole(item.roles);

    if (item.requiresAdmin) {
        return authStore.isAdmin || (hasPermsLoaded && permOk);
    }

    if (hasPermsLoaded) {
        if (item.requireRoleMatch) {
            return permOk && roleOk;
        }
        return permOk;
    }

    return roleOk;
};

const canAccessSettings = computed(() => {
    const settingsItem = rawNavGroups
        .flatMap((g) => g.items)
        .find((i) => i.id === "settings");
    return settingsItem ? canAccessItem(settingsItem) : authStore.isAdmin;
});

const TELEMETRY_KPI_TABS = new Set(["live", "strangers", "alerts", "devices", "sync"]);

const canViewTelemetryStats = computed(() => {
    if (authStore.isSuperAdmin || authStore.isAdmin) return true;
    if (Array.isArray(authStore.permissions) && authStore.permissions.length > 0) {
        return (
            authStore.hasPermission("devices.view") ||
            authStore.hasPermission("attendance.view")
        );
    }
    return authStore.hasAnyRole(["super-admin", "admin", "security", "hr-manager", "manager"]);
});

const showTelemetryKpiStrip = computed(() => {
    return canViewTelemetryStats.value && TELEMETRY_KPI_TABS.has(currentTab.value);
});

const navGroups = computed(() => {
    return rawNavGroups
        .map((group) => {
            const filteredItems = group.items.filter(canAccessItem);
            return { ...group, items: filteredItems };
        })
        .filter((group) => group.items.length > 0);
});

const allTabsFlat = computed(() => {
    return rawNavGroups.flatMap((g) => g.items);
});

const currentTabMeta = computed(() => {
    return (
        allTabsFlat.value.find((t) => t.id === currentTab.value) || {
            id: currentTab.value,
            label: "Dashboard",
            icon: "📹",
            description: "Biometric Access Control & Edge Stream Processor",
        }
    );
});

const switchTab = (tabId) => {
    if (!VALID_TAB_IDS.has(tabId)) return;
    const allowedIds = navGroups.value.flatMap((g) => g.items.map((i) => i.id));
    if (allowedIds.length > 0 && !allowedIds.includes(tabId)) return;
    currentTab.value = tabId;
    persistTab(tabId);
    mobileMenuOpen.value = false;
};

const handleHashChange = () => {
    const hashTab = window.location.hash.replace(/^#\/?/, "").trim();
    if (!hashTab || !VALID_TAB_IDS.has(hashTab)) return;
    const allowedIds = navGroups.value.flatMap((g) => g.items.map((i) => i.id));
    if (allowedIds.length === 0 || allowedIds.includes(hashTab)) {
        currentTab.value = hashTab;
        try {
            localStorage.setItem(ACTIVE_TAB_STORAGE_KEY, hashTab);
        } catch {
            // Ignore storage access errors
        }
    }
};

const handleLogout = async () => {
    userMenuOpen.value = false;
    try {
        localStorage.removeItem(ACTIVE_TAB_STORAGE_KEY);
    } catch {
        // Ignore storage access errors
    }
    if (typeof window !== "undefined" && window.history?.replaceState) {
        window.history.replaceState(null, "", window.location.pathname + window.location.search);
    }
    await authStore.logout();
};

let isTelemetryInitialized = false;

const initTelemetry = () => {
    if (isTelemetryInitialized) return;
    isTelemetryInitialized = true;

    const canDevices = authStore.isSuperAdmin || authStore.hasPermission("devices.view") || authStore.hasPermission("devices.manage");
    const canAttendance = authStore.isSuperAdmin || authStore.hasPermission("attendance.view");
    const canPersonnel = authStore.isSuperAdmin || authStore.hasPermission("personnel.view") || authStore.hasPermission("personnel.manage");
    const canVisitors = authStore.isSuperAdmin || authStore.hasPermission("visitors.view") || authStore.hasPermission("visitors.manage");
    const canAlerts = authStore.isSuperAdmin || authStore.hasRole("security") || authStore.hasPermission("devices.manage") || authStore.hasPermission("devices.view");
    const canStrangers = authStore.isSuperAdmin || authStore.hasRole("security") || authStore.hasPermission("devices.view");

    if (canDevices || canAttendance) {
        store.fetchStats();
        echo.private("access-logs")
            .listen(".AccessLogReceived", (e) => store.addLiveLog(e));
    }

    if (canDevices) {
        store.fetchDevices();
        echo.private("device-status")
            .listen(".DeviceStatusUpdated", (e) => store.updateDeviceStatus(e));
        echo.private("sync-tasks")
            .listen(".SyncTaskUpdated", (e) => store.handleSyncTaskUpdated(e));
    }

    if (canStrangers) {
        echo.private("stranger-snaps")
            .listen(".StrangerSnapReceived", (e) => store.addStrangerSnap(e));
    }

    if (canAlerts) {
        echo.private("device-alerts")
            .listen(".DeviceAlertReceived", (e) => store.addDeviceAlert(e))
            .listen(".DeviceAlertUpdated", (e) => store.updateAlertStatus(e));
    }

    if (canPersonnel) {
        echo.private("personnel")
            .listen(".PersonnelUpdated", (e) => store.handlePersonnelUpdated(e));
    }

    if (canAttendance) {
        echo.private("attendance")
            .listen(".AttendancePunchReceived", (e) =>
                attendanceStore.handleLivePunch(e),
            );
    }

    if (canVisitors) {
        echo.private("visitors")
            .listen(".VisitorCheckedIn", (e) =>
                visitorStore.handleLiveVisitorCheckIn(e),
            )
            .listen(".VisitorCheckedOut", (e) =>
                visitorStore.handleLiveVisitorCheckOut(e),
            )
            .listen(".VisitorDetected", (e) =>
                visitorStore.handleLiveVisitorDetected(e),
            )
            .listen(".VisitorSyncUpdated", (e) =>
                visitorStore.handleLiveVisitorSyncUpdated(e),
            );
    }

    notificationStore.fetchNotifications();

    if (authStore.user?.id) {
        echo.private(`notifications.${authStore.user.id}`)
            .listen(".NotificationCreated", (e) =>
                notificationStore.handleLiveNotification(e),
            );
    }

    if (echo.connector?.pusher?.connection) {
        if (!window.onEchoConnected) {
            window.onEchoConnected = () => { store.wsConnected = true; };
            window.onEchoDisconnected = () => { store.wsConnected = false; };
            window.onEchoConnecting = () => { store.wsConnected = false; };
        }
        echo.connector.pusher.connection.bind("connected", window.onEchoConnected);
        echo.connector.pusher.connection.bind("disconnected", window.onEchoDisconnected);
        echo.connector.pusher.connection.bind("connecting", window.onEchoConnecting);
        
        if (echo.connector.pusher.connection.state === "connected") {
            store.wsConnected = true;
        }
    }
};

const cleanupTelemetry = () => {
    if (!isTelemetryInitialized) return;
    isTelemetryInitialized = false;

    if (echo.connector?.pusher?.connection) {
        if (window.onEchoConnected) echo.connector.pusher.connection.unbind("connected", window.onEchoConnected);
        if (window.onEchoDisconnected) echo.connector.pusher.connection.unbind("disconnected", window.onEchoDisconnected);
        if (window.onEchoConnecting) echo.connector.pusher.connection.unbind("connecting", window.onEchoConnecting);
    }

    echo.leave("access-logs");
    echo.leave("stranger-snaps");
    echo.leave("device-alerts");
    echo.leave("device-status");
    echo.leave("personnel");
    echo.leave("sync-tasks");
    echo.leave("attendance");
    echo.leave("visitors");
    if (authStore.user?.id) {
        echo.leave(`notifications.${authStore.user.id}`);
    }
};

onMounted(async () => {
    window.addEventListener("click", handleClickOutside);
    window.addEventListener("keydown", handleGlobalKeydown);
    window.addEventListener("hashchange", handleHashChange);
    persistTab(currentTab.value, { replaceHistory: true });
    await authStore.initAuth();
    if (authStore.isAuthenticated) {
        initTelemetry();
    }
});

watch(
    () => authStore.isAuthenticated,
    (isAuthed) => {
        if (isAuthed) {
            initTelemetry();
        } else {
            cleanupTelemetry();
        }
    },
);

watch(
    navGroups,
    (groups) => {
        if (!authStore.isAuthenticated) return;
        const allowedIds = groups.flatMap((g) => g.items.map((i) => i.id));
        if (allowedIds.length > 0 && !allowedIds.includes(currentTab.value)) {
            currentTab.value = allowedIds[0];
            persistTab(allowedIds[0], { replaceHistory: true });
        }
    },
    { immediate: true },
);

onUnmounted(() => {
    window.removeEventListener("click", handleClickOutside);
    window.removeEventListener("keydown", handleGlobalKeydown);
    window.removeEventListener("hashchange", handleHashChange);
    cleanupTelemetry();
});
</script>
