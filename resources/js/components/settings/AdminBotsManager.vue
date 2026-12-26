<template>
    <div class="space-y-6">
        <!-- Section Header -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span aria-hidden="true">🤖</span> Verified Admin Bots (Personal DMs)
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Connect Telegram, Discord, and Viber bots so active Hub administrators, HR managers, and security leads can verify via one-time pairing codes and receive personal DM alerts.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="refreshAll"
                    :disabled="botStore.loadingIntegrations || botStore.loadingSubscriptions"
                    class="px-3 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer transition-colors disabled:opacity-50"
                >
                    Refresh
                </button>
                <button
                    type="button"
                    @click="openLinkModal()"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer transition-colors"
                >
                    <span aria-hidden="true">🔗</span> Link My Admin Account
                </button>
            </div>
        </div>

        <!-- Platform Setup Cards -->
        <div
            v-if="botStore.loadingIntegrations && botStore.integrations.length === 0"
            class="grid grid-cols-1 xl:grid-cols-3 gap-4"
            aria-hidden="true"
        >
            <div
                v-for="i in 3"
                :key="i"
                class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4 animate-pulse motion-reduce:animate-none"
            >
                <div class="flex items-center justify-between">
                    <div class="h-5 w-28 rounded bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-5 w-16 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                </div>
                <div class="space-y-2.5">
                    <div class="h-8 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-8 rounded-lg bg-slate-100 dark:bg-slate-800"></div>
                    <div class="h-8 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                </div>
                <div class="flex gap-2">
                    <div class="h-8 flex-1 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-8 flex-1 rounded-lg bg-slate-100 dark:bg-slate-800"></div>
                </div>
            </div>
        </div>

        <div v-else class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div
                v-for="meta in platformMetas"
                :key="meta.id"
                class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs flex flex-col justify-between gap-4"
            >
                <div class="space-y-4">
                    <!-- Card Header -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span
                                class="inline-flex h-9 w-9 items-center justify-center rounded-xl border text-base shrink-0"
                                :class="meta.iconBgClass"
                                aria-hidden="true"
                            >
                                {{ meta.icon }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ meta.label }}</h4>
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                        :class="statusBadge(meta.id).classes"
                                    >
                                        {{ statusBadge(meta.id).label }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                    {{ meta.subtitle }}
                                </p>
                            </div>
                        </div>

                        <!-- Enable / Disable Switch -->
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="forms[meta.id].is_active ? 'true' : 'false'"
                            :aria-label="`Enable ${meta.label} bot`"
                            :disabled="botStore.savingPlatform === meta.id"
                            @click="togglePlatformActive(meta.id)"
                            class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors cursor-pointer focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-50"
                            :class="forms[meta.id].is_active ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-700'"
                        >
                            <span
                                class="inline-block h-3.5 w-3.5 transform rounded-full bg-white transition-transform"
                                :class="forms[meta.id].is_active ? 'translate-x-4.5' : 'translate-x-1'"
                            />
                        </button>
                    </div>

                    <!-- Viber Default-Disabled Notice -->
                    <div
                        v-if="meta.id === 'viber'"
                        class="rounded-xl px-3 py-2 text-[11px] border bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30"
                    >
                        Viber is disabled by default until an Auth Token is configured and the integration is explicitly enabled.
                    </div>

                    <!-- Telegram Credential Fields -->
                    <div v-if="meta.id === 'telegram'" class="space-y-3">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label for="bot_tg_token" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Bot Token
                                </label>
                                <span
                                    v-if="integrationFor('telegram')?.credentials?.has_bot_token"
                                    class="text-[10px] font-mono text-slate-500 dark:text-slate-400"
                                >
                                    {{ integrationFor('telegram')?.credentials?.bot_token_masked }}
                                </span>
                            </div>
                            <input
                                id="bot_tg_token"
                                v-model="forms.telegram.bot_token"
                                type="password"
                                autocomplete="off"
                                :placeholder="integrationFor('telegram')?.credentials?.has_bot_token ? 'Leave blank to keep existing' : '123456789:ABCdefGHIjklMNO...'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label for="bot_tg_secret" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Webhook Secret Token
                                </label>
                                <span
                                    v-if="integrationFor('telegram')?.credentials?.has_webhook_secret"
                                    class="text-[10px] font-mono text-slate-500 dark:text-slate-400"
                                >
                                    {{ integrationFor('telegram')?.credentials?.webhook_secret_masked }}
                                </span>
                            </div>
                            <input
                                id="bot_tg_secret"
                                v-model="forms.telegram.webhook_secret"
                                type="password"
                                autocomplete="off"
                                :placeholder="integrationFor('telegram')?.credentials?.has_webhook_secret ? 'Leave blank to keep existing' : 'Random secret for X-Telegram-Bot-Api-Secret-Token'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <label for="bot_tg_username" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Bot Username (enables deep link &amp; QR)
                            </label>
                            <input
                                id="bot_tg_username"
                                v-model="forms.telegram.bot_username"
                                type="text"
                                placeholder="HubAlertsBot"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>
                    </div>

                    <!-- Discord Credential Fields -->
                    <div v-else-if="meta.id === 'discord'" class="space-y-3">
                        <div>
                            <label for="bot_dc_app_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Application ID
                            </label>
                            <input
                                id="bot_dc_app_id"
                                v-model="forms.discord.application_id"
                                type="text"
                                autocomplete="off"
                                placeholder="123456789012345678"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label for="bot_dc_public_key" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Ed25519 Public Key
                                </label>
                                <span
                                    v-if="integrationFor('discord')?.credentials?.has_public_key"
                                    class="text-[10px] font-mono text-slate-500 dark:text-slate-400"
                                >
                                    {{ integrationFor('discord')?.credentials?.public_key_masked }}
                                </span>
                            </div>
                            <input
                                id="bot_dc_public_key"
                                v-model="forms.discord.public_key"
                                type="password"
                                autocomplete="off"
                                :placeholder="integrationFor('discord')?.credentials?.has_public_key ? 'Leave blank to keep existing' : '64-character hex public key'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label for="bot_dc_token" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Bot Token
                                </label>
                                <span
                                    v-if="integrationFor('discord')?.credentials?.has_bot_token"
                                    class="text-[10px] font-mono text-slate-500 dark:text-slate-400"
                                >
                                    {{ integrationFor('discord')?.credentials?.bot_token_masked }}
                                </span>
                            </div>
                            <input
                                id="bot_dc_token"
                                v-model="forms.discord.bot_token"
                                type="password"
                                autocomplete="off"
                                :placeholder="integrationFor('discord')?.credentials?.has_bot_token ? 'Leave blank to keep existing' : 'Discord bot token'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <label for="bot_dc_username" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Bot Display Name (Optional)
                            </label>
                            <input
                                id="bot_dc_username"
                                v-model="forms.discord.bot_username"
                                type="text"
                                placeholder="AI Camera Hub Bot"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>
                    </div>

                    <!-- Viber Credential Fields -->
                    <div v-else-if="meta.id === 'viber'" class="space-y-3">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label for="bot_vb_token" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Viber Auth Token
                                </label>
                                <span
                                    v-if="integrationFor('viber')?.credentials?.has_auth_token"
                                    class="text-[10px] font-mono text-slate-500 dark:text-slate-400"
                                >
                                    {{ integrationFor('viber')?.credentials?.auth_token_masked }}
                                </span>
                            </div>
                            <input
                                id="bot_vb_token"
                                v-model="forms.viber.auth_token"
                                type="password"
                                autocomplete="off"
                                :placeholder="integrationFor('viber')?.credentials?.has_auth_token ? 'Leave blank to keep existing' : 'Viber Partners Auth Token'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>

                        <div>
                            <label for="bot_vb_username" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Bot Account Name (Optional)
                            </label>
                            <input
                                id="bot_vb_username"
                                v-model="forms.viber.bot_username"
                                type="text"
                                placeholder="Hub Alerts"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            />
                        </div>
                    </div>

                    <!-- Copyable Webhook URL -->
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-3 space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                {{ meta.id === 'discord' ? 'Interactions Endpoint URL' : 'Webhook URL' }}
                            </span>
                            <button
                                type="button"
                                @click="copyText(webhookUrlFor(meta.id), `${meta.label} webhook URL copied.`)"
                                class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                            >
                                Copy URL
                            </button>
                        </div>
                        <div class="font-mono text-[11px] text-slate-700 dark:text-slate-300 break-all select-all">
                            {{ webhookUrlFor(meta.id) }}
                        </div>
                        <div v-if="integrationFor(meta.id)?.webhook_registered_at" class="text-[10px] text-emerald-700 dark:text-emerald-300">
                            ✓ Registered {{ formatTimestamp(integrationFor(meta.id).webhook_registered_at) }}
                        </div>
                    </div>

                    <!-- Webhook Error Alert -->
                    <div
                        v-if="integrationFor(meta.id)?.last_webhook_error"
                        class="rounded-xl px-3 py-2 text-[11px] border bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30 break-words"
                    >
                        <strong>Webhook Error:</strong> {{ integrationFor(meta.id).last_webhook_error }}
                    </div>
                </div>

                <!-- Card Footer Actions & Collapsible Guide -->
                <div class="space-y-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="handleSaveIntegration(meta.id)"
                            :disabled="botStore.savingPlatform === meta.id"
                            class="flex-1 px-3 py-2 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center justify-center gap-1.5 cursor-pointer transition-colors"
                        >
                            <svg
                                v-if="botStore.savingPlatform === meta.id"
                                class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                                fill="none"
                                viewBox="0 0 24 24"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                            </svg>
                            <span>{{ botStore.savingPlatform === meta.id ? 'Saving...' : 'Save Credentials' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="handleRegisterWebhook(meta.id)"
                            :disabled="botStore.registeringPlatform === meta.id || !integrationFor(meta.id)?.has_credentials"
                            class="flex-1 px-3 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold flex items-center justify-center gap-1.5 cursor-pointer transition-colors"
                        >
                            <svg
                                v-if="botStore.registeringPlatform === meta.id"
                                class="animate-spin h-3.5 w-3.5 motion-reduce:animate-none"
                                fill="none"
                                viewBox="0 0 24 24"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                            </svg>
                            <span>{{ botStore.registeringPlatform === meta.id ? 'Registering...' : 'Register Webhook' }}</span>
                        </button>
                    </div>

                    <div>
                        <button
                            type="button"
                            :aria-expanded="guideOpen[meta.id] ? 'true' : 'false'"
                            :aria-controls="`bot-guide-${meta.id}`"
                            @click="guideOpen[meta.id] = !guideOpen[meta.id]"
                            class="w-full flex items-center justify-between text-[11px] font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100 py-1 cursor-pointer"
                        >
                            <span>{{ meta.label }} Setup Guide</span>
                            <span aria-hidden="true">{{ guideOpen[meta.id] ? '▲' : '▼' }}</span>
                        </button>
                        <ol
                            v-if="guideOpen[meta.id]"
                            :id="`bot-guide-${meta.id}`"
                            class="mt-2 space-y-1.5 pl-4 list-decimal text-[11px] text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3"
                        >
                            <li v-for="(step, idx) in meta.guideSteps" :key="idx">{{ step }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <!-- Verified Admin Subscribers Table -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
            <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span>Verified Admin Subscribers</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                            {{ botStore.activeSubscriptionsCount }} active
                        </span>
                    </h4>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Personal DM recipients automatically re-verify active Hub status and eligible role before every delivery.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <label for="bot_sub_status_filter" class="sr-only">Filter subscribers by status</label>
                    <select
                        id="bot_sub_status_filter"
                        v-model="statusFilter"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                    >
                        <option value="all">All Statuses</option>
                        <option value="active">Active Only</option>
                        <option value="revoked">Revoked Only</option>
                    </select>
                </div>
            </div>

            <!-- Skeleton Loading -->
            <div
                v-if="botStore.loadingSubscriptions"
                class="p-5 space-y-3"
                aria-hidden="true"
            >
                <div
                    v-for="i in 3"
                    :key="i"
                    class="flex items-center justify-between gap-4 p-3 rounded-xl border border-slate-100 dark:border-slate-800 animate-pulse motion-reduce:animate-none"
                >
                    <div class="flex items-center gap-3 flex-1">
                        <div class="h-8 w-8 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                        <div class="space-y-1.5 flex-1">
                            <div class="h-3 w-36 rounded bg-slate-200 dark:bg-slate-700"></div>
                            <div class="h-2.5 w-24 rounded bg-slate-100 dark:bg-slate-800"></div>
                        </div>
                    </div>
                    <div class="h-5 w-20 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-5 w-24 rounded bg-slate-100 dark:bg-slate-800"></div>
                    <div class="flex gap-2">
                        <div class="h-7 w-16 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                        <div class="h-7 w-16 rounded-lg bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else-if="filteredSubscriptions.length === 0" class="p-10 text-center space-y-3">
                <div class="text-2xl" aria-hidden="true">🛡️</div>
                <div class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                    No verified admin bot subscribers yet
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                    Configure at least one bot platform above, then click <strong>Link My Admin Account</strong> to generate a 10-minute verification code.
                </p>
                <button
                    type="button"
                    @click="openLinkModal()"
                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                >
                    Link My Admin Account
                </button>
            </div>

            <!-- Subscribers Table -->
            <div v-else class="overflow-x-auto scrollbar-thin">
                <table class="min-w-full divide-y divide-slate-100 dark:divide-slate-800 text-left">
                    <thead class="bg-slate-50 dark:bg-slate-800/70">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Hub User</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Role</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Platform</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Platform User</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Categories</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Min Severity</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Mute / State</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Last Delivery</th>
                            <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr
                            v-for="sub in filteredSubscriptions"
                            :key="sub.id"
                            class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors"
                        >
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="text-xs font-bold text-slate-900 dark:text-slate-100">
                                    {{ sub.user?.name || `User #${sub.user_id}` }}
                                </div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ sub.user?.email || '—' }}
                                </div>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="role in (sub.user?.roles || [])"
                                        :key="role"
                                        class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700"
                                    >
                                        {{ role }}
                                    </span>
                                    <span v-if="!sub.user?.roles?.length" class="text-[11px] text-slate-400 dark:text-slate-500">—</span>
                                </div>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                    :class="platformBadgeClass(sub.platform)"
                                >
                                    <span aria-hidden="true">{{ platformMetaMap[sub.platform]?.icon || '🤖' }}</span>
                                    <span>{{ platformMetaMap[sub.platform]?.label || sub.platform }}</span>
                                </span>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="text-xs font-mono text-slate-800 dark:text-slate-200">
                                    {{ sub.platform_username ? `@${sub.platform_username}` : sub.platform_user_id }}
                                </div>
                                <div v-if="sub.platform_username" class="text-[10px] font-mono text-slate-400 dark:text-slate-500">
                                    ID: {{ sub.platform_user_id }}
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1 max-w-[180px]">
                                    <span
                                        v-for="cat in (sub.categories || ['all'])"
                                        :key="cat"
                                        class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30"
                                    >
                                        {{ cat }}
                                    </span>
                                </div>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    :class="levelBadgeClass(sub.min_level)"
                                >
                                    {{ sub.min_level || 'info' }}
                                </span>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="sub.status === 'revoked'"
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30"
                                >
                                    Revoked ({{ sub.revoked_reason || 'revoked' }})
                                </span>
                                <span
                                    v-else-if="sub.is_muted"
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30"
                                    :title="sub.muted_until ? `Muted until ${formatTimestamp(sub.muted_until)}` : ''"
                                >
                                    Muted until {{ formatShortTime(sub.muted_until) }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30"
                                >
                                    Active
                                </span>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <div v-if="sub.last_delivery_status" class="space-y-0.5">
                                    <span
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold border"
                                        :class="sub.last_delivery_status === 'sent'
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                                            : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30'"
                                        :title="sub.last_delivery_error || ''"
                                    >
                                        {{ sub.last_delivery_status === 'sent' ? '✓ Sent' : '✕ Failed' }}
                                    </span>
                                    <div v-if="sub.last_notified_at" class="text-[10px] text-slate-400 dark:text-slate-500">
                                        {{ formatTimestamp(sub.last_notified_at) }}
                                    </div>
                                </div>
                                <span v-else class="text-[11px] text-slate-400 dark:text-slate-500">No deliveries yet</span>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        :aria-label="`Send test DM to ${sub.user?.name || 'User #' + sub.user_id} on ${platformMetaMap[sub.platform]?.label || sub.platform}`"
                                        @click="handleTestDm(sub)"
                                        :disabled="sub.status !== 'active' || botStore.testingSubscriptionId === sub.id"
                                        class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-40 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-[11px] font-semibold cursor-pointer transition-colors"
                                    >
                                        {{ botStore.testingSubscriptionId === sub.id ? 'Sending...' : 'Test DM' }}
                                    </button>
                                    <button
                                        type="button"
                                        :aria-label="`Edit filters for ${sub.user?.name || 'User #' + sub.user_id} on ${platformMetaMap[sub.platform]?.label || sub.platform}`"
                                        @click="openFilterModal(sub)"
                                        :disabled="sub.status !== 'active'"
                                        class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-40 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-[11px] font-semibold cursor-pointer transition-colors"
                                    >
                                        Edit Filters
                                    </button>
                                    <button
                                        type="button"
                                        :aria-label="`Revoke ${platformMetaMap[sub.platform]?.label || sub.platform} subscription for ${sub.user?.name || 'User #' + sub.user_id}`"
                                        @click="handleRevoke(sub)"
                                        :disabled="sub.status !== 'active' || botStore.revokingSubscriptionId === sub.id"
                                        class="px-2.5 py-1 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 disabled:opacity-40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 rounded-lg text-[11px] font-semibold cursor-pointer transition-colors"
                                    >
                                        Revoke
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Link My Admin Account Modal -->
        <div
            v-if="linkModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="bot-link-modal-title"
            tabindex="-1"
            @click.self="closeLinkModal"
            @keydown.escape="closeLinkModal"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto scrollbar-thin">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 id="bot-link-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                        Link My Admin Account
                    </h3>
                    <button
                        type="button"
                        @click="closeLinkModal"
                        aria-label="Close modal"
                        class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 p-1 rounded-lg cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <!-- Platform Picker -->
                <div>
                    <div id="bot-platform-picker-label" class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Choose Messaging Platform</div>
                    <div role="radiogroup" aria-labelledby="bot-platform-picker-label" class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <button
                            v-for="(meta, idx) in platformMetas"
                            :key="meta.id"
                            :ref="(el) => { if (el) platformRadioRefs[idx] = el; }"
                            type="button"
                            role="radio"
                            :aria-checked="selectedLinkPlatform === meta.id ? 'true' : 'false'"
                            :tabindex="selectedLinkPlatform === meta.id ? 0 : -1"
                            @click="selectLinkPlatform(meta.id)"
                            @keydown="handlePlatformKeydown($event, idx)"
                            class="px-3 py-2 rounded-xl border text-xs font-semibold flex items-center justify-center gap-1.5 cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="selectedLinkPlatform === meta.id
                                ? 'bg-indigo-50 text-indigo-700 border-indigo-300 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/40'
                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-slate-800/70 dark:text-slate-300 dark:border-slate-700 dark:hover:bg-slate-800'"
                        >
                            <span aria-hidden="true">{{ meta.icon }}</span>
                            <span>{{ meta.label }}</span>
                        </button>
                    </div>
                </div>

                <!-- Issuing Skeleton -->
                <div
                    v-if="botStore.issuingCode"
                    class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 p-6 space-y-3 animate-pulse motion-reduce:animate-none"
                    aria-hidden="true"
                >
                    <div class="h-4 w-32 mx-auto rounded bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-10 w-52 mx-auto rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-3 w-40 mx-auto rounded bg-slate-100 dark:bg-slate-800"></div>
                </div>

                <!-- Active Pairing Code Display -->
                <div
                    v-else-if="botStore.verificationCode && botStore.verificationCode.platform === selectedLinkPlatform"
                    class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 p-5 space-y-4 text-center"
                >
                    <div class="space-y-1">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            One-Time Pairing Code
                        </div>
                        <div class="flex items-center justify-center gap-2">
                            <span class="text-2xl sm:text-3xl font-mono font-extrabold tracking-widest text-slate-900 dark:text-slate-100 select-all">
                                {{ botStore.verificationCode.code }}
                            </span>
                            <button
                                type="button"
                                @click="copyText(botStore.verificationCode.code, 'Pairing code copied.')"
                                class="px-2.5 py-1.5 bg-white dark:bg-slate-900 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                            >
                                Copy
                            </button>
                        </div>
                    </div>

                    <!-- Countdown (aria-live="polite") -->
                    <div aria-live="polite" class="text-xs font-semibold">
                        <span
                            v-if="!isCodeExpired"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 font-mono"
                        >
                            Expires in {{ formattedCountdown }}
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30"
                        >
                            Expired (00:00) — Click Regenerate for a new code
                        </span>
                    </div>

                    <!-- Telegram Deep Link + Offline QR SVG -->
                    <div
                        v-if="selectedLinkPlatform === 'telegram' && botStore.verificationCode.deep_link"
                        class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-3"
                    >
                        <div class="flex justify-center">
                            <div class="inline-flex flex-col items-center p-2 bg-white rounded-lg border border-slate-200 shadow-xs">
                                <svg
                                    v-if="qrData.size > 0 && qrData.path"
                                    :viewBox="`0 0 ${qrData.size + 8} ${qrData.size + 8}`"
                                    class="w-36 h-36"
                                    shape-rendering="crispEdges"
                                    role="img"
                                    aria-label="Telegram deep-link verification QR code"
                                >
                                    <rect :width="qrData.size + 8" :height="qrData.size + 8" fill="#ffffff" />
                                    <path :d="qrData.path" transform="translate(4, 4)" fill="#0f172a" />
                                </svg>
                            </div>
                        </div>

                        <div>
                            <a
                                :href="botStore.verificationCode.deep_link"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-xs font-semibold transition-colors"
                            >
                                <span aria-hidden="true">✈️</span>
                                <span>Open Telegram &amp; Verify Automatically</span>
                            </a>
                        </div>
                    </div>

                    <!-- Per-Platform Command Instructions -->
                    <div class="text-left rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 p-3.5 space-y-1.5 text-xs text-slate-700 dark:text-slate-300">
                        <div class="font-bold text-slate-900 dark:text-slate-100">How to complete verification:</div>
                        <p v-if="selectedLinkPlatform === 'telegram'">
                            Open your Hub bot in Telegram and tap <strong>Start</strong> via the link/QR above, or send:
                            <code class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 font-mono text-[11px]">/verify {{ botStore.verificationCode.code }}</code>
                        </p>
                        <p v-else-if="selectedLinkPlatform === 'discord'">
                            In a server shared with the Hub bot (with DMs enabled from server members), run slash command:
                            <code class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 font-mono text-[11px]">/verify code:{{ botStore.verificationCode.code }}</code>
                        </p>
                        <p v-else>
                            Open a chat with the Hub Viber bot and send:
                            <code class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 font-mono text-[11px]">verify {{ botStore.verificationCode.code }}</code>
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Once verified, you can use <code class="font-mono">/status</code>, <code class="font-mono">/mute 8h</code>, <code class="font-mono">/unmute</code>, or <code class="font-mono">/unlink</code> directly in chat.
                        </p>
                    </div>
                </div>

                <!-- Code Error / Empty Fallback -->
                <div
                    v-else
                    class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 p-6 text-center text-xs text-slate-600 dark:text-slate-300 space-y-3"
                >
                    <p>Click <strong>Regenerate</strong> to issue a fresh 10-minute verification code for {{ platformMetaMap[selectedLinkPlatform]?.label }}.</p>
                </div>

                <div class="flex items-center justify-between pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        @click="issueCodeForSelectedPlatform"
                        :disabled="botStore.issuingCode"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        {{ botStore.issuingCode ? 'Generating...' : 'Regenerate Code' }}
                    </button>
                    <button
                        type="button"
                        @click="closeLinkModal"
                        class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer transition-colors"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>

        <!-- Edit Subscriber Filters Modal -->
        <div
            v-if="filterModalOpen && editingSub"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="bot-filter-modal-title"
            tabindex="-1"
            @click.self="closeFilterModal"
            @keydown.escape="closeFilterModal"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto scrollbar-thin">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 id="bot-filter-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                            Edit Subscriber Filters
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            {{ editingSub.user?.name || `User #${editingSub.user_id}` }} &bull; {{ platformMetaMap[editingSub.platform]?.label || editingSub.platform }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeFilterModal"
                        aria-label="Close modal"
                        class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 p-1 rounded-lg cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <form @submit.prevent="saveSubFilters" class="space-y-5">
                    <div class="space-y-4">
                        <fieldset class="border-0 p-0 m-0">
                            <legend class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Alert Categories</legend>
                            <div class="flex flex-wrap gap-2">
                                <label
                                    v-for="cat in categoryOptions"
                                    :key="cat.value"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs cursor-pointer transition-colors"
                                    :class="filterForm.categories.includes(cat.value)
                                        ? 'bg-indigo-50 text-indigo-700 border-indigo-300 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/40'
                                        : 'bg-slate-50 text-slate-600 border-slate-200 dark:bg-slate-800/70 dark:text-slate-300 dark:border-slate-700'"
                                >
                                    <input
                                        type="checkbox"
                                        :value="cat.value"
                                        v-model="filterForm.categories"
                                        @change="onFilterCategoryToggle(cat.value)"
                                        class="rounded text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <span>{{ cat.label }}</span>
                                </label>
                            </div>
                        </fieldset>

                        <div>
                            <label for="sub_min_level" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Minimum Severity Level
                            </label>
                            <select
                                id="sub_min_level"
                                v-model="filterForm.min_level"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                            >
                                <option value="info">Info &amp; Above (All Alerts)</option>
                                <option value="warning">Warning &amp; Above</option>
                                <option value="error">Error &amp; Critical Only</option>
                                <option value="critical">Critical Only</option>
                            </select>
                        </div>

                        <div>
                            <label for="sub_mute_action" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Mute Duration (Critical alerts always bypass mute)
                            </label>
                            <select
                                id="sub_mute_action"
                                v-model="filterForm.muteAction"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                            >
                                <option value="keep">Keep current mute state</option>
                                <option value="unmute">Unmute (Active delivery)</option>
                                <option value="1">Mute for 1 hour</option>
                                <option value="8">Mute for 8 hours</option>
                                <option value="24">Mute for 24 hours</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            @click="closeFilterModal"
                            class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="botStore.updatingSubscriptionId === editingSub.id"
                            class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 cursor-pointer"
                        >
                            <svg
                                v-if="botStore.updatingSubscriptionId === editingSub.id"
                                class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                            </svg>
                            <span>{{ botStore.updatingSubscriptionId === editingSub.id ? 'Saving...' : 'Save Filters' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useBotStore } from '../../stores/botStore';
import notify from '../../utils/notify';
import { encodeQrMatrix } from '../../utils/qrSvg';

const botStore = useBotStore();

const platformMetas = [
    {
        id: 'telegram',
        label: 'Telegram',
        icon: '✈️',
        subtitle: 'Bot API webhook & deep-link verification',
        iconBgClass: 'bg-sky-50 border-sky-200 dark:bg-sky-500/15 dark:border-sky-500/30',
        guideSteps: [
            'Message @BotFather on Telegram and run /newbot to receive your Bot Token and bot username.',
            'Generate a random Webhook Secret Token and paste both fields above.',
            'Click Save Credentials, then click Register Webhook to register this Hub URL with Telegram.',
        ],
    },
    {
        id: 'discord',
        label: 'Discord',
        icon: '🎮',
        subtitle: 'HTTPS Interactions slash commands & DMs',
        iconBgClass: 'bg-indigo-50 border-indigo-200 dark:bg-indigo-500/15 dark:border-indigo-500/30',
        guideSteps: [
            'Create an app in the Discord Developer Portal and copy Application ID, Public Key, and Bot Token.',
            'In General Information, set the Interactions Endpoint URL to the Discord Webhook URL above.',
            'Invite the bot to your admin server, click Save Credentials, then click Register Webhook to register slash commands.',
        ],
    },
    {
        id: 'viber',
        label: 'Viber',
        icon: '💜',
        subtitle: 'Viber Partners bot webhook (disabled by default)',
        iconBgClass: 'bg-purple-50 border-purple-200 dark:bg-purple-500/15 dark:border-purple-500/30',
        guideSteps: [
            'Create a Bot Account in the Viber Admin Panel and copy your Auth Token.',
            'Paste the Auth Token, toggle the switch ON, and click Save Credentials.',
            'Click Register Webhook to register the Viber webhook over valid public HTTPS.',
        ],
    },
];

const platformMetaMap = Object.fromEntries(platformMetas.map((m) => [m.id, m]));

const categoryOptions = [
    { value: 'all', label: 'All Notifications' },
    { value: 'security', label: 'Security & Strangers' },
    { value: 'device', label: 'Devices & Cameras' },
    { value: 'visitor', label: 'Visitors' },
    { value: 'attendance', label: 'Attendance' },
    { value: 'leave', label: 'Leaves & Regularization' },
    { value: 'system', label: 'System' },
];

const forms = reactive({
    telegram: { is_active: false, bot_token: '', webhook_secret: '', bot_username: '' },
    discord: { is_active: false, application_id: '', public_key: '', bot_token: '', bot_username: '' },
    viber: { is_active: false, auth_token: '', bot_username: '' },
});

const guideOpen = reactive({
    telegram: false,
    discord: false,
    viber: false,
});

const statusFilter = ref('all');
const linkModalOpen = ref(false);
const selectedLinkPlatform = ref('telegram');
const platformRadioRefs = ref([]);
const countdownSeconds = ref(0);
let countdownTimer = null;

const filterModalOpen = ref(false);
const editingSub = ref(null);
const filterForm = reactive({
    categories: ['all'],
    min_level: 'info',
    muteAction: 'keep',
});

const integrationFor = (platform) => botStore.integrationByPlatform(platform);

const syncFormsFromIntegrations = (items) => {
    for (const item of items || []) {
        if (!forms[item.platform]) continue;
        forms[item.platform].is_active = Boolean(item.is_active);
        forms[item.platform].bot_username = item.bot_username || '';
        if (item.platform === 'discord' && item.credentials?.application_id) {
            forms.discord.application_id = item.credentials.application_id;
        }
    }
};

watch(
    () => botStore.integrations,
    (items) => syncFormsFromIntegrations(items),
    { deep: true, immediate: true }
);

const webhookUrlFor = (platform) => {
    const item = integrationFor(platform);
    if (item?.webhook_url) return item.webhook_url;
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    return `${origin}/api/webhooks/bots/${platform}`;
};

const statusBadge = (platform) => {
    const item = integrationFor(platform);
    if (!item || !item.has_credentials) {
        return {
            label: 'Not configured',
            classes: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        };
    }
    if (item.last_webhook_error) {
        return {
            label: 'Error',
            classes: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
        };
    }
    if (item.is_active) {
        return {
            label: 'Connected',
            classes: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        };
    }
    return {
        label: 'Disabled',
        classes: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
    };
};

const platformBadgeClass = (platform) => {
    const map = {
        telegram: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30',
        discord: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30',
        viber: 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-500/30',
    };
    return map[platform] || 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
};

const levelBadgeClass = (level) => {
    const map = {
        info: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        warning: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
        error: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
        critical: 'bg-rose-100 text-rose-800 border-rose-300 dark:bg-rose-500/20 dark:text-rose-200 dark:border-rose-500/40',
    };
    return map[level] || map.info;
};

const filteredSubscriptions = computed(() => {
    if (statusFilter.value === 'all') {
        return botStore.subscriptions;
    }
    return botStore.subscriptions.filter((sub) => sub.status === statusFilter.value);
});

const qrData = computed(() => {
    const code = botStore.verificationCode;
    if (!code || code.platform !== selectedLinkPlatform.value || selectedLinkPlatform.value !== 'telegram' || !code.deep_link) {
        return { size: 0, modules: [], path: '' };
    }
    return encodeQrMatrix(code.deep_link);
});

const isCodeExpired = computed(() => {
    return Boolean(botStore.verificationCode && botStore.verificationCode.platform === selectedLinkPlatform.value) && countdownSeconds.value <= 0;
});

const formattedCountdown = computed(() => {
    const secs = Math.max(0, countdownSeconds.value);
    const mins = Math.floor(secs / 60);
    const rem = secs % 60;
    return `${String(mins).padStart(2, '0')}:${String(rem).padStart(2, '0')}`;
});

const buildCredentialsPayload = (platform) => {
    const f = forms[platform];
    const creds = {};
    if (platform === 'telegram') {
        if (f.bot_token.trim()) creds.bot_token = f.bot_token.trim();
        if (f.webhook_secret.trim()) creds.webhook_secret = f.webhook_secret.trim();
    } else if (platform === 'discord') {
        if (f.application_id.trim()) creds.application_id = f.application_id.trim();
        if (f.public_key.trim()) creds.public_key = f.public_key.trim();
        if (f.bot_token.trim()) creds.bot_token = f.bot_token.trim();
    } else if (platform === 'viber') {
        if (f.auth_token.trim()) creds.auth_token = f.auth_token.trim();
    }
    return creds;
};

const clearSecretInputs = (platform) => {
    if (platform === 'telegram') {
        forms.telegram.bot_token = '';
        forms.telegram.webhook_secret = '';
    } else if (platform === 'discord') {
        forms.discord.public_key = '';
        forms.discord.bot_token = '';
    } else if (platform === 'viber') {
        forms.viber.auth_token = '';
    }
};

const handleSaveIntegration = async (platform) => {
    try {
        await botStore.saveIntegration(platform, {
            is_active: forms[platform].is_active,
            bot_username: forms[platform].bot_username.trim() || null,
            credentials: buildCredentialsPayload(platform),
        });
        clearSecretInputs(platform);
    } catch {
        // Store and apiClient handle validation/error feedback
    }
};

const togglePlatformActive = async (platform) => {
    const nextState = !forms[platform].is_active;
    const item = integrationFor(platform);
    forms[platform].is_active = nextState;

    if (!item?.has_credentials) {
        return;
    }

    try {
        await botStore.saveIntegration(platform, {
            is_active: nextState,
            bot_username: forms[platform].bot_username.trim() || null,
            credentials: buildCredentialsPayload(platform),
        });
        clearSecretInputs(platform);
    } catch {
        forms[platform].is_active = !nextState;
    }
};

const handleRegisterWebhook = async (platform) => {
    try {
        await botStore.registerWebhook(platform);
    } catch {
        // Handled by store + apiClient
    }
};

const stopCountdown = () => {
    if (countdownTimer) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
};

const syncCountdown = () => {
    const code = botStore.verificationCode;
    if (!code?.expires_at) {
        countdownSeconds.value = 0;
        return;
    }
    const expiresMs = new Date(code.expires_at).getTime();
    const diff = Math.max(0, Math.floor((expiresMs - Date.now()) / 1000));
    countdownSeconds.value = Number.isFinite(diff) ? diff : (code.ttl_seconds || 600);
    if (countdownSeconds.value <= 0) {
        stopCountdown();
    }
};

const startCountdown = () => {
    stopCountdown();
    syncCountdown();
    if (countdownSeconds.value > 0) {
        countdownTimer = setInterval(syncCountdown, 1000);
    }
};

const issueCodeForSelectedPlatform = async () => {
    stopCountdown();
    botStore.clearVerificationCode();
    try {
        await botStore.issueVerificationCode(selectedLinkPlatform.value);
        startCountdown();
    } catch {
        stopCountdown();
        botStore.clearVerificationCode();
    }
};

const openLinkModal = async (platform = null) => {
    if (platform) {
        selectedLinkPlatform.value = platform;
    }
    botStore.clearVerificationCode();
    linkModalOpen.value = true;
    await issueCodeForSelectedPlatform();
};

const selectLinkPlatform = async (platform) => {
    if (selectedLinkPlatform.value === platform && botStore.verificationCode?.platform === platform) {
        return;
    }
    selectedLinkPlatform.value = platform;
    botStore.clearVerificationCode();
    await issueCodeForSelectedPlatform();
};

const handlePlatformKeydown = (event, currentIndex) => {
    const total = platformMetas.length;
    let nextIndex = null;

    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
        nextIndex = (currentIndex + 1) % total;
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
        nextIndex = (currentIndex - 1 + total) % total;
    } else if (event.key === 'Home') {
        nextIndex = 0;
    } else if (event.key === 'End') {
        nextIndex = total - 1;
    }

    if (nextIndex === null) return;
    event.preventDefault();
    const targetPlatform = platformMetas[nextIndex]?.id;
    if (targetPlatform) {
        selectLinkPlatform(targetPlatform);
        platformRadioRefs.value[nextIndex]?.focus();
    }
};

const closeLinkModal = () => {
    linkModalOpen.value = false;
    stopCountdown();
    botStore.clearVerificationCode();
};

const openFilterModal = (sub) => {
    editingSub.value = sub;
    filterForm.categories = [...(sub.categories && sub.categories.length ? sub.categories : ['all'])];
    filterForm.min_level = sub.min_level || 'info';
    filterForm.muteAction = 'keep';
    filterModalOpen.value = true;
};

const closeFilterModal = () => {
    filterModalOpen.value = false;
    editingSub.value = null;
};

const onFilterCategoryToggle = (val) => {
    if (val === 'all' && filterForm.categories.includes('all')) {
        filterForm.categories = ['all'];
    } else if (val !== 'all') {
        filterForm.categories = filterForm.categories.filter((c) => c !== 'all');
        if (filterForm.categories.length === 0) {
            filterForm.categories = ['all'];
        }
    }
};

const saveSubFilters = async () => {
    if (!editingSub.value) return;
    const payload = {
        categories: filterForm.categories,
        min_level: filterForm.min_level,
    };
    if (filterForm.muteAction === 'unmute') {
        payload.muted_until = null;
    } else if (['1', '8', '24'].includes(filterForm.muteAction)) {
        payload.mute_hours = Number(filterForm.muteAction);
    }

    try {
        await botStore.updateSubscription(editingSub.value.id, payload);
        closeFilterModal();
    } catch {
        // Handled by store + apiClient
    }
};

const handleTestDm = async (sub) => {
    try {
        await botStore.testSubscription(sub.id);
    } catch {
        // Handled by store + apiClient
    }
};

const handleRevoke = async (sub) => {
    const label = sub.user?.name || `User #${sub.user_id}`;
    const platformLabel = platformMetaMap[sub.platform]?.label || sub.platform;
    const confirmed = await notify.confirm(
        'Revoke Bot Subscription?',
        `Revoke ${platformLabel} alert DMs for ${label}? They will need a new verification code to re-link.`,
        'Revoke',
        'Cancel',
        true
    );
    if (!confirmed) return;

    try {
        await botStore.revokeSubscription(sub.id);
    } catch {
        // Handled by store + apiClient
    }
};

const copyText = async (text, successMsg = 'Copied to clipboard.') => {
    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            notify.toast(successMsg, 'success');
            return;
        }
    } catch {
        // Fallback below
    }
    try {
        const el = document.createElement('textarea');
        el.value = text;
        el.setAttribute('readonly', '');
        el.style.position = 'absolute';
        el.style.left = '-9999px';
        document.body.appendChild(el);
        el.select();
        document.execCommand('copy');
        document.body.removeChild(el);
        notify.toast(successMsg, 'success');
    } catch {
        notify.error('Copy Failed', 'Please copy the value manually.');
    }
};

const formatTimestamp = (iso) => {
    if (!iso) return '—';
    try {
        return new Date(iso).toLocaleString();
    } catch {
        return iso;
    }
};

const formatShortTime = (iso) => {
    if (!iso) return '—';
    try {
        return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {
        return iso;
    }
};

const handleGlobalKeydown = (event) => {
    if (event.key !== 'Escape') return;
    if (filterModalOpen.value) {
        closeFilterModal();
    } else if (linkModalOpen.value) {
        closeLinkModal();
    }
};

const refreshAll = async () => {
    await Promise.all([botStore.fetchIntegrations(), botStore.fetchSubscriptions()]);
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', handleGlobalKeydown);
    }
    refreshAll();
});

onBeforeUnmount(() => {
    stopCountdown();
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleGlobalKeydown);
    }
});
</script>
