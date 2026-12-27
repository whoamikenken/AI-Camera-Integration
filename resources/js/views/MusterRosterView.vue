<template>
    <div class="space-y-5">
        <!-- Active Emergency Banner OR Standby Header -->
        <section
            :aria-live="activeEvent ? 'assertive' : 'polite'"
            class="rounded-2xl border p-4 sm:p-5 shadow-xs transition-colors"
            :class="
                activeEvent
                    ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-500/50'
                    : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800'
            "
        >
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-start gap-3 min-w-0">
                    <div
                        class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                        :class="
                            activeEvent
                                ? 'bg-rose-600 text-white shadow-sm'
                                : 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/30'
                        "
                    >
                        <Siren
                            class="w-5 h-5"
                            :class="activeEvent ? 'animate-pulse motion-reduce:animate-none' : ''"
                            aria-hidden="true"
                        />
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2
                                class="text-base sm:text-lg font-bold tracking-tight"
                                :class="
                                    activeEvent
                                        ? 'text-rose-900 dark:text-rose-100'
                                        : 'text-slate-900 dark:text-slate-100'
                                "
                            >
                                <template v-if="activeEvent">
                                    ACTIVE {{ formatEventType(activeEvent.type) }} &mdash; {{ activeEvent.location_name }}
                                </template>
                                <template v-else>
                                    Emergency Muster Roster
                                </template>
                            </h2>

                            <span
                                v-if="activeEvent"
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wide bg-rose-600 text-white"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping motion-reduce:animate-none"></span>
                                <span>Live Muster</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30"
                            >
                                <ShieldCheck class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Standby</span>
                            </span>
                        </div>

                        <p
                            v-if="activeEvent"
                            class="text-xs text-rose-800 dark:text-rose-200 mt-1"
                        >
                            Triggered {{ formatDateTime(activeEvent.triggered_at) }}
                            <span v-if="activeEvent.triggered_by_name">by {{ activeEvent.triggered_by_name }}</span>
                            <span v-if="activeEvent.notes"> &bull; {{ activeEvent.notes }}</span>
                        </p>
                        <p
                            v-else
                            class="text-xs text-slate-500 dark:text-slate-400 mt-1"
                        >
                            Real-time on-premises headcount from directional attendance punches and active checked-in visitors.
                        </p>
                    </div>
                </div>

                <!-- Primary Emergency & Export Controls -->
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="fetchRoster()"
                        :disabled="loading"
                        aria-label="Refresh muster roster"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-xl text-xs font-semibold bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <RefreshCw
                            class="w-4 h-4"
                            :class="loading ? 'animate-spin motion-reduce:animate-none' : ''"
                            aria-hidden="true"
                        />
                        <span>Refresh</span>
                    </button>

                    <button
                        type="button"
                        @click="handleExport('csv')"
                        :disabled="exporting !== null"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-xl text-xs font-semibold bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <FileSpreadsheet class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                        <span>{{ exporting === 'csv' ? 'Exporting...' : 'CSV' }}</span>
                    </button>

                    <button
                        type="button"
                        @click="handleExport('pdf')"
                        :disabled="exporting !== null"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-xl text-xs font-semibold bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <FileText class="w-4 h-4 text-rose-600 dark:text-rose-400" aria-hidden="true" />
                        <span>{{ exporting === 'pdf' ? 'Exporting...' : 'PDF' }}</span>
                    </button>

                    <button
                        v-if="activeEvent && canManageEmergency"
                        type="button"
                        @click="handleResolveEvent"
                        :disabled="submitting"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white shadow-xs transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                    >
                        <CheckCircle2 class="w-4 h-4" aria-hidden="true" />
                        <span>Resolve &amp; All Clear</span>
                    </button>

                    <button
                        v-else-if="!activeEvent && canManageEmergency"
                        type="button"
                        @click="openTriggerModal"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 dark:bg-rose-600 dark:hover:bg-rose-500 text-white shadow-xs transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                    >
                        <AlertTriangle class="w-4 h-4" aria-hidden="true" />
                        <span>Trigger Emergency</span>
                    </button>
                </div>
            </div>

            <!-- Progress bar when active event -->
            <div v-if="activeEvent" class="mt-4 pt-3 border-t border-rose-200/80 dark:border-rose-500/30">
                <div class="flex items-center justify-between text-xs font-semibold text-rose-900 dark:text-rose-100 mb-1.5">
                    <span>Muster Accountability Progress</span>
                    <span class="font-mono">
                        {{ summary.accounted_count }} / {{ summary.total_on_premises }} ({{ summary.completion_percentage }}%)
                    </span>
                </div>
                <div class="w-full h-2.5 bg-rose-200/80 dark:bg-rose-950 rounded-full overflow-hidden">
                    <div
                        class="h-full bg-emerald-600 dark:bg-emerald-500 rounded-full transition-all duration-300"
                        :style="{ width: `${Math.min(100, Math.max(0, summary.completion_percentage || 0))}%` }"
                    ></div>
                </div>
            </div>
        </section>

        <!-- Summary KPI Cards -->
        <section aria-label="On-premises headcount summary">
            <div
                v-if="loading && !hasLoadedOnce"
                class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3"
                aria-hidden="true"
            >
                <div
                    v-for="i in 5"
                    :key="i"
                    class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs animate-pulse motion-reduce:animate-none space-y-2"
                >
                    <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-20"></div>
                    <div class="h-7 bg-slate-200 dark:bg-slate-700 rounded w-12"></div>
                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-24"></div>
                </div>
            </div>

            <div v-else class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        On-Premises Total
                    </div>
                    <div class="text-2xl font-bold font-mono text-slate-900 dark:text-slate-100 mt-1">
                        {{ summary.total_on_premises }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                        {{ summary.employees_count }} staff &bull; {{ summary.visitors_count }} visitors
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">
                        Accounted Safe
                    </div>
                    <div class="text-2xl font-bold font-mono text-emerald-700 dark:text-emerald-400 mt-1">
                        {{ summary.accounted_count }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                        Verified at assembly point
                    </div>
                </div>

                <div
                    class="bg-white dark:bg-slate-900 border rounded-2xl p-4 shadow-xs"
                    :class="
                        activeEvent && summary.unaccounted_count > 0
                            ? 'border-amber-300 dark:border-amber-500/40 bg-amber-50/40 dark:bg-amber-500/10'
                            : 'border-slate-200/80 dark:border-slate-800'
                    "
                >
                    <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">
                        Unaccounted
                    </div>
                    <div class="text-2xl font-bold font-mono text-amber-700 dark:text-amber-400 mt-1">
                        {{ summary.unaccounted_count }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                        Pending roll call check
                    </div>
                </div>

                <div
                    class="bg-white dark:bg-slate-900 border rounded-2xl p-4 shadow-xs"
                    :class="
                        summary.missing_count > 0
                            ? 'border-rose-300 dark:border-rose-500/40 bg-rose-50/40 dark:bg-rose-500/10'
                            : 'border-slate-200/80 dark:border-slate-800'
                    "
                >
                    <div class="text-[11px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400">
                        Reported Missing
                    </div>
                    <div class="text-2xl font-bold font-mono text-rose-700 dark:text-rose-400 mt-1">
                        {{ summary.missing_count }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                        Requires immediate sweep
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs col-span-2 sm:col-span-1">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Exempt / Offsite
                    </div>
                    <div class="text-2xl font-bold font-mono text-slate-700 dark:text-slate-300 mt-1">
                        {{ summary.exempt_count }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                        Confirmed away from site
                    </div>
                </div>
            </div>
        </section>

        <!-- Filters Toolbar -->
        <section
            aria-label="Roster filters"
            class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs"
        >
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label
                        for="muster-location-filter"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1"
                    >
                        Facility / Location
                    </label>
                    <select
                        id="muster-location-filter"
                        v-model="filters.location_id"
                        @change="fetchRoster()"
                        class="w-full min-h-[44px] px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">All Locations</option>
                        <option v-for="loc in locations" :key="loc.id" :value="String(loc.id)">
                            {{ loc.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        for="muster-type-filter"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1"
                    >
                        Person Type
                    </label>
                    <select
                        id="muster-type-filter"
                        v-model="filters.subject_type"
                        @change="fetchRoster()"
                        class="w-full min-h-[44px] px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">All People</option>
                        <option value="employee">Employees Only</option>
                        <option value="visitor">Visitors Only</option>
                    </select>
                </div>

                <div>
                    <label
                        for="muster-status-filter"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1"
                    >
                        Muster Status
                    </label>
                    <select
                        id="muster-status-filter"
                        v-model="filters.status"
                        @change="fetchRoster()"
                        class="w-full min-h-[44px] px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">All Statuses</option>
                        <option value="unaccounted">Unaccounted</option>
                        <option value="missing">Missing</option>
                        <option value="accounted">Accounted</option>
                        <option value="exempt">Exempt</option>
                    </select>
                </div>

                <div>
                    <label
                        for="muster-search-input"
                        class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1"
                    >
                        Quick Search
                    </label>
                    <div class="relative">
                        <Search
                            class="w-4 h-4 text-slate-500 dark:text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"
                            aria-hidden="true"
                        />
                        <input
                            id="muster-search-input"
                            v-model.trim="filters.search"
                            @input="debouncedFetchRoster"
                            type="search"
                            placeholder="Name, badge, dept, phone..."
                            class="w-full min-h-[44px] pl-9 pr-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                    </div>
                </div>
            </div>
        </section>

        <!-- Error State with Retry -->
        <div
            v-if="loadError"
            role="alert"
            class="bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div class="flex items-center gap-2.5 text-xs text-rose-800 dark:text-rose-200">
                <AlertTriangle class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>{{ loadError }}</span>
            </div>
            <button
                type="button"
                @click="fetchRoster()"
                class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white cursor-pointer"
            >
                Retry
            </button>
        </div>

        <!-- Mobile-First Tap-to-Account Roster List -->
        <section
            aria-label="On-premises personnel and visitors muster roll"
            class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden"
        >
            <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2 bg-slate-50/70 dark:bg-slate-800/50">
                <div class="flex items-center gap-2">
                    <Users class="w-4 h-4 text-indigo-600 dark:text-indigo-400" aria-hidden="true" />
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                        On-Premises Roll Call ({{ roster.length }})
                    </h3>
                </div>
                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">
                    Updated {{ generatedAt ? formatTime(generatedAt) : '—' }}
                </span>
            </div>

            <!-- Loading Skeleton -->
            <div v-if="loading && !hasLoadedOnce" class="divide-y divide-slate-100 dark:divide-slate-800" aria-hidden="true">
                <div
                    v-for="i in 5"
                    :key="i"
                    class="p-4 flex items-center justify-between gap-4 animate-pulse motion-reduce:animate-none"
                >
                    <div class="space-y-2 flex-1">
                        <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-44"></div>
                        <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-64"></div>
                    </div>
                    <div class="h-11 bg-slate-200 dark:bg-slate-700 rounded-xl w-32"></div>
                </div>
            </div>

            <!-- Empty State -->
            <div
                v-else-if="roster.length === 0"
                class="p-10 text-center space-y-2"
            >
                <ShieldCheck class="w-10 h-10 mx-auto text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                <p class="text-sm font-bold text-slate-900 dark:text-slate-100">
                    No personnel or visitors match the current filters
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Headcount updates automatically from directional attendance punches and active visitor check-ins.
                </p>
            </div>

            <!-- Roster Rows (Mobile-First Cards + Desktop Row Layout) -->
            <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                <li
                    v-for="person in roster"
                    :key="person.subject_key"
                    class="p-4 flex flex-col md:flex-row md:items-center justify-between gap-3 transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/60"
                    :class="
                        person.muster_status === 'accounted'
                            ? 'bg-emerald-50/30 dark:bg-emerald-500/5'
                            : person.muster_status === 'missing'
                                ? 'bg-rose-50/40 dark:bg-rose-500/10'
                                : ''
                    "
                >
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span
                                class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wide border"
                                :class="
                                    person.subject_type === 'employee'
                                        ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30'
                                        : 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-500/30'
                                "
                            >
                                {{ person.subject_type }}
                            </span>

                            <span class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate">
                                {{ person.name }}
                            </span>

                            <span class="text-xs font-mono text-slate-600 dark:text-slate-300">
                                {{ person.code_or_badge }}
                            </span>

                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                :class="statusBadgeClass(person.muster_status)"
                            >
                                {{ person.muster_status }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                            <span>{{ person.department_or_company }}</span>
                            <span class="inline-flex items-center gap-1">
                                <MapPin class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                {{ person.location_name }}
                            </span>
                            <span v-if="person.last_seen_at" class="inline-flex items-center gap-1">
                                <Clock class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                Last seen {{ formatTime(person.last_seen_at) }}
                                <span v-if="person.last_device_name">({{ person.last_device_name }})</span>
                            </span>
                            <span v-if="person.emergency_contact_phone || person.phone" class="inline-flex items-center gap-1 font-mono">
                                <Phone class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                {{ person.emergency_contact_phone || person.phone }}
                            </span>
                        </div>

                        <p
                            v-if="person.accounted_at && person.muster_status === 'accounted'"
                            class="text-[11px] text-emerald-700 dark:text-emerald-300 font-medium"
                        >
                            Accounted at {{ formatTime(person.accounted_at) }}
                            <span v-if="person.accounted_by">by {{ person.accounted_by }}</span>
                        </p>
                    </div>

                    <!-- Tap-to-Account Controls (Active Emergency) -->
                    <div
                        v-if="activeEvent"
                        class="flex items-center gap-2 shrink-0 w-full md:w-auto"
                    >
                        <button
                            type="button"
                            @click="toggleAccounted(person)"
                            :disabled="updatingKey === person.subject_key"
                            class="flex-1 md:flex-none inline-flex items-center justify-center gap-2 min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="
                                person.muster_status === 'accounted'
                                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white'
                                    : 'bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white'
                            "
                        >
                            <CheckCircle2 v-if="person.muster_status === 'accounted'" class="w-4 h-4" aria-hidden="true" />
                            <UserCheck v-else class="w-4 h-4" aria-hidden="true" />
                            <span>{{ person.muster_status === 'accounted' ? 'Accounted' : 'Tap to Account' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="setPersonStatus(person, person.muster_status === 'missing' ? 'unaccounted' : 'missing')"
                            :disabled="updatingKey === person.subject_key"
                            :aria-label="`Mark ${person.name} as missing`"
                            class="inline-flex items-center justify-center gap-1 min-h-[44px] min-w-[44px] px-3 py-2 rounded-xl text-xs font-semibold border transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                            :class="
                                person.muster_status === 'missing'
                                    ? 'bg-rose-600 text-white border-rose-600'
                                    : 'bg-white dark:bg-slate-800 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30 hover:bg-rose-50 dark:hover:bg-rose-500/15'
                            "
                        >
                            <AlertTriangle class="w-4 h-4" aria-hidden="true" />
                            <span class="hidden sm:inline">Missing</span>
                        </button>

                        <button
                            type="button"
                            @click="setPersonStatus(person, person.muster_status === 'exempt' ? 'unaccounted' : 'exempt')"
                            :disabled="updatingKey === person.subject_key"
                            :aria-label="`Mark ${person.name} as exempt`"
                            class="inline-flex items-center justify-center min-h-[44px] px-3 py-2 rounded-xl text-xs font-semibold border transition-colors cursor-pointer disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500"
                            :class="
                                person.muster_status === 'exempt'
                                    ? 'bg-slate-700 text-white border-slate-700'
                                    : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'
                            "
                        >
                            Exempt
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <!-- Recent Emergency Events Log -->
        <section
            v-if="recentEvents.length > 0"
            aria-label="Recent emergency events"
            class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden"
        >
            <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                    Recent Emergency &amp; Drill History
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-600 dark:text-slate-300 border-b border-slate-100 dark:border-slate-800">
                        <tr>
                            <th class="px-4 py-2.5 font-bold uppercase tracking-wider">Type</th>
                            <th class="px-4 py-2.5 font-bold uppercase tracking-wider">Location</th>
                            <th class="px-4 py-2.5 font-bold uppercase tracking-wider">Status</th>
                            <th class="px-4 py-2.5 font-bold uppercase tracking-wider">Triggered</th>
                            <th class="px-4 py-2.5 font-bold uppercase tracking-wider">Resolved</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                        <tr v-for="ev in recentEvents" :key="ev.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/60">
                            <td class="px-4 py-2.5 font-semibold text-slate-900 dark:text-slate-100">
                                {{ formatEventType(ev.type) }}
                            </td>
                            <td class="px-4 py-2.5">{{ ev.location_name }}</td>
                            <td class="px-4 py-2.5">
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    :class="
                                        ev.status === 'active'
                                            ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30'
                                            : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                                    "
                                >
                                    {{ ev.status }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-[11px]">
                                {{ formatDateTime(ev.triggered_at) }}
                            </td>
                            <td class="px-4 py-2.5 font-mono text-[11px]">
                                {{ ev.resolved_at ? formatDateTime(ev.resolved_at) : '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Trigger Emergency Modal -->
        <div
            v-if="triggerModalOpen"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs"
            @click.self="closeTriggerModal"
            @keydown.escape="closeTriggerModal"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="trigger-emergency-title"
                class="w-full sm:max-w-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden max-h-[85vh] overflow-y-auto"
            >
                <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2 bg-rose-50/70 dark:bg-rose-950/40">
                    <div class="flex items-center gap-2">
                        <AlertTriangle class="w-5 h-5 text-rose-600 dark:text-rose-400" aria-hidden="true" />
                        <h3 id="trigger-emergency-title" class="text-sm font-bold text-rose-900 dark:text-rose-100">
                            Trigger Emergency / Facility Lockdown
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="closeTriggerModal"
                        aria-label="Close modal"
                        class="inline-flex items-center justify-center min-h-[36px] min-w-[36px] rounded-lg text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                    >
                        <X class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitTriggerEvent" class="p-5 space-y-4">
                    <div>
                        <label
                            for="trigger-event-type"
                            class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1"
                        >
                            Emergency Type <span class="text-rose-600 dark:text-rose-400">*</span>
                        </label>
                        <select
                            id="trigger-event-type"
                            v-model="triggerForm.type"
                            required
                            class="w-full min-h-[44px] px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500"
                        >
                            <option value="evacuation">Building Evacuation</option>
                            <option value="fire">Fire Alarm</option>
                            <option value="earthquake">Earthquake</option>
                            <option value="lockdown">Facility Lockdown</option>
                            <option value="medical">Medical Emergency</option>
                            <option value="drill">Safety / Evacuation Drill</option>
                            <option value="other">Other Emergency</option>
                        </select>
                    </div>

                    <div>
                        <label
                            for="trigger-event-location"
                            class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1"
                        >
                            Affected Location
                        </label>
                        <select
                            id="trigger-event-location"
                            v-model="triggerForm.location_id"
                            class="w-full min-h-[44px] px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500"
                        >
                            <option value="">All Locations (Site-Wide)</option>
                            <option v-for="loc in locations" :key="loc.id" :value="String(loc.id)">
                                {{ loc.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label
                            for="trigger-event-notes"
                            class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1"
                        >
                            Instructions / Notes
                        </label>
                        <textarea
                            id="trigger-event-notes"
                            v-model.trim="triggerForm.notes"
                            rows="3"
                            maxlength="1000"
                            placeholder="Assembly point, lockdown sector, or safety instructions..."
                            class="w-full px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-rose-500"
                        ></textarea>
                    </div>

                    <p class="text-[11px] text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3">
                        Triggering will snapshot the live on-premises headcount, broadcast a real-time alert to connected dashboards, and dispatch high-priority alerts to verified Telegram, Discord, and Viber admin bots.
                    </p>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="closeTriggerModal"
                            class="min-h-[44px] px-4 py-2 rounded-xl text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="submitting"
                            class="min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white cursor-pointer disabled:opacity-50"
                        >
                            {{ submitting ? 'Triggering...' : 'Confirm & Dispatch Alert' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    FileSpreadsheet,
    FileText,
    MapPin,
    Phone,
    RefreshCw,
    Search,
    ShieldCheck,
    Siren,
    UserCheck,
    Users,
    X,
} from "lucide-vue-next";
import apiClient from "../api/client";
import echo from "../echo";
import notify from "../utils/notify";
import { useAuthStore } from "../stores/authStore";

const authStore = useAuthStore();

const loading = ref(false);
const hasLoadedOnce = ref(false);
const loadError = ref("");
const submitting = ref(false);
const exporting = ref(null);
const updatingKey = ref(null);

const activeEvent = ref(null);
const recentEvents = ref([]);
const locations = ref([]);
const roster = ref([]);
const generatedAt = ref(null);
const summary = ref({
    total_on_premises: 0,
    employees_count: 0,
    visitors_count: 0,
    accounted_count: 0,
    unaccounted_count: 0,
    missing_count: 0,
    exempt_count: 0,
    completion_percentage: 100,
});

const filters = ref({
    location_id: "",
    subject_type: "",
    status: "",
    search: "",
});

const triggerModalOpen = ref(false);
const triggerForm = ref({
    type: "evacuation",
    location_id: "",
    notes: "",
});

const canManageEmergency = computed(() => {
    if (authStore.isSuperAdmin || authStore.isAdmin) return true;
    return (
        authStore.hasPermission("devices.manage") ||
        authStore.hasPermission("attendance.manage") ||
        authStore.hasPermission("visitors.manage")
    );
});

let searchTimer = null;

const debouncedFetchRoster = () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        fetchRoster();
    }, 250);
};

const buildQueryParams = () => {
    const params = {};
    if (filters.value.location_id) params.location_id = filters.value.location_id;
    if (filters.value.subject_type) params.subject_type = filters.value.subject_type;
    if (filters.value.status) params.status = filters.value.status;
    if (filters.value.search) params.search = filters.value.search;
    return params;
};

const fetchRoster = async () => {
    loading.value = true;
    loadError.value = "";
    try {
        const response = await apiClient.get("/emergency/muster-roster", {
            params: buildQueryParams(),
        });
        const data = response.data?.data || {};
        activeEvent.value = data.active_event || null;
        recentEvents.value = Array.isArray(data.recent_events) ? data.recent_events : [];
        locations.value = Array.isArray(data.locations) ? data.locations : [];
        roster.value = Array.isArray(data.roster) ? data.roster : [];
        generatedAt.value = data.generated_at || null;
        if (data.summary) {
            summary.value = data.summary;
        }
        hasLoadedOnce.value = true;
    } catch (err) {
        loadError.value = "Unable to load live emergency muster roster. Please try again.";
    } finally {
        loading.value = false;
    }
};

const openTriggerModal = () => {
    triggerForm.value = {
        type: "evacuation",
        location_id: filters.value.location_id || "",
        notes: "",
    };
    triggerModalOpen.value = true;
};

const closeTriggerModal = () => {
    triggerModalOpen.value = false;
};

const submitTriggerEvent = async () => {
    const confirmed = await notify.confirm(
        "Trigger Emergency Alert?",
        "This will start a live muster roll call and send high-priority notifications to security and administrators.",
        "Yes, Trigger Emergency",
        "Cancel",
        true,
    );
    if (!confirmed) return;

    submitting.value = true;
    try {
        await apiClient.post("/emergency/events", {
            type: triggerForm.value.type,
            location_id: triggerForm.value.location_id ? Number(triggerForm.value.location_id) : null,
            notes: triggerForm.value.notes || null,
        });
        triggerModalOpen.value = false;
        notify.toast("Emergency event triggered and alerts dispatched", "warning");
        await fetchRoster();
    } catch {
        // Error surfaced by apiClient interceptor
    } finally {
        submitting.value = false;
    }
};

const handleResolveEvent = async () => {
    if (!activeEvent.value) return;

    const confirmed = await notify.confirm(
        "Resolve Emergency & Issue All Clear?",
        `Unaccounted: ${summary.value.unaccounted_count}, Missing: ${summary.value.missing_count}. Confirm all personnel are safe before closing this event.`,
        "Issue All Clear",
        "Keep Active",
        false,
    );
    if (!confirmed) return;

    submitting.value = true;
    try {
        await apiClient.put(`/emergency/events/${activeEvent.value.id}/resolve`, {});
        notify.toast("Emergency resolved — All Clear issued", "success");
        await fetchRoster();
    } catch {
        // Error surfaced by apiClient interceptor
    } finally {
        submitting.value = false;
    }
};

const setPersonStatus = async (person, nextStatus) => {
    if (!activeEvent.value) return;
    updatingKey.value = person.subject_key;
    try {
        const response = await apiClient.patch(
            `/emergency/events/${activeEvent.value.id}/muster/${person.subject_id}`,
            {
                subject_type: person.subject_type,
                status: nextStatus,
            },
        );
        const data = response.data?.data;
        if (data?.checkin) {
            person.muster_status = data.checkin.status;
            person.accounted_at = data.checkin.accounted_at;
            person.accounted_by = data.checkin.accounted_by;
        }
        if (data?.summary) {
            summary.value = data.summary;
        }
    } catch {
        // Error surfaced by apiClient interceptor
    } finally {
        updatingKey.value = null;
    }
};

const toggleAccounted = async (person) => {
    const nextStatus = person.muster_status === "accounted" ? "unaccounted" : "accounted";
    await setPersonStatus(person, nextStatus);
};

const handleExport = async (format) => {
    exporting.value = format;
    try {
        const params = { ...buildQueryParams(), format };
        if (activeEvent.value?.id) {
            params.event_id = activeEvent.value.id;
        }
        const response = await apiClient.get("/emergency/muster-roster/export", {
            params,
            responseType: "blob",
        });

        const mime = format === "pdf" ? "application/pdf" : "text/csv;charset=utf-8;";
        const blob = new Blob([response.data], { type: mime });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.setAttribute("download", `muster-roster.${format}`);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
        notify.toast(`Muster roster exported as ${format.toUpperCase()}`, "success");
    } catch {
        notify.error("Export Failed", `Could not export muster roster as ${format.toUpperCase()}.`);
    } finally {
        exporting.value = null;
    }
};

const formatEventType = (type) => {
    const labels = {
        fire: "Fire Alarm",
        earthquake: "Earthquake",
        lockdown: "Facility Lockdown",
        evacuation: "Evacuation",
        medical: "Medical Emergency",
        drill: "Safety Drill",
        other: "Emergency",
    };
    return labels[type] || String(type || "Emergency").toUpperCase();
};

const statusBadgeClass = (status) => {
    switch (status) {
        case "accounted":
            return "bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30";
        case "missing":
            return "bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30";
        case "exempt":
            return "bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700";
        default:
            return "bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/30";
    }
};

const formatDateTime = (iso) => {
    if (!iso) return "—";
    try {
        return new Date(iso).toLocaleString();
    } catch {
        return iso;
    }
};

const formatTime = (iso) => {
    if (!iso) return "—";
    try {
        return new Date(iso).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
    } catch {
        return iso;
    }
};

onMounted(() => {
    fetchRoster();
    echo.private("emergency-muster").listen(".EmergencyAlertBroadcasted", () => {
        fetchRoster();
    });
});

onUnmounted(() => {
    if (searchTimer) clearTimeout(searchTimer);
    echo.leave("emergency-muster");
});
</script>
