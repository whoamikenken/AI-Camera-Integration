<template>
    <div
        v-if="isOpen"
        role="dialog"
        aria-modal="true"
        aria-labelledby="visitor-wizard-title"
        @keydown.escape="close"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm overflow-y-auto"
        @click.self="close"
    >
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-t-2xl sm:rounded-2xl max-w-2xl w-full p-5 sm:p-6 shadow-2xl space-y-5 max-h-[85vh] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-4">
                <div class="flex items-center space-x-2">
                    <span class="text-xl" aria-hidden="true">🪪</span>
                    <div>
                        <h3 id="visitor-wizard-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                            {{ prefillSnap ? 'Check In Stranger as Visitor' : 'Visitor Check-In & Camera Provisioning' }}
                        </h3>
                        <nav aria-label="Check-in Steps" class="pt-1">
                            <ol class="flex items-center gap-2">
                                <li
                                    v-for="step in 3"
                                    :key="step"
                                    :aria-current="currentStep === step ? 'step' : undefined"
                                    class="flex items-center gap-1.5 text-xs font-semibold"
                                    :class="currentStep === step ? 'text-indigo-600 dark:text-indigo-400' : (currentStep > step ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400')"
                                >
                                    <span
                                        class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] border"
                                        :class="currentStep === step ? 'border-indigo-600 dark:border-indigo-400 bg-indigo-50 dark:bg-indigo-500/15 font-bold' : (currentStep > step ? 'border-emerald-600 dark:border-emerald-500 bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'border-slate-300 dark:border-slate-700')"
                                    >
                                        {{ currentStep > step ? '✓' : step }}
                                    </span>
                                    <span class="hidden sm:inline">{{ step === 1 ? 'Visitor Identity' : (step === 2 ? 'Host, Purpose & Expiry' : 'Face Biometrics & NDA') }}</span>
                                    <span v-if="step < 3" class="text-slate-300 dark:text-slate-600" aria-hidden="true">/</span>
                                </li>
                            </ol>
                            <div aria-live="polite" class="sr-only">Currently on Step {{ currentStep }} of 3: {{ stepTitle }}</div>
                        </nav>
                    </div>
                </div>
                <button
                    type="button"
                    @click="close"
                    aria-label="Close visitor check-in wizard"
                    class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[36px] sm:min-w-[36px] text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    <X class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>

            <!-- Error Banner -->
            <div
                v-if="stepError"
                role="alert"
                aria-live="assertive"
                class="p-3 bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs rounded-xl flex items-center justify-between shadow-xs"
            >
                <div class="flex items-center gap-1.5">
                    <span aria-hidden="true">⚠️</span>
                    <span>{{ stepError }}</span>
                </div>
                <button
                    type="button"
                    @click="stepError = ''"
                    aria-label="Dismiss error"
                    class="text-rose-400 hover:text-rose-600 dark:hover:text-rose-200 font-bold ml-2 cursor-pointer"
                >&times;</button>
            </div>

            <!-- Step 1: Visitor Identity & Returning Visitor Lookup -->
            <div v-if="currentStep === 1" class="space-y-4">
                <!-- Returning Visitor Search -->
                <div class="p-3.5 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl space-y-2.5">
                    <div class="flex items-center justify-between">
                        <label for="returning_visitor_search" class="text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1.5">
                            <span>🔍</span> Returning Visitor Lookup
                        </label>
                        <button
                            v-if="selectedVisitor"
                            type="button"
                            @click="clearSelectedVisitor"
                            class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 cursor-pointer"
                        >
                            + Switch to New Visitor
                        </button>
                    </div>

                    <div v-if="!selectedVisitor" class="relative">
                        <input
                            id="returning_visitor_search"
                            v-model="visitorSearchQuery"
                            @input="onVisitorSearchInput"
                            type="text"
                            placeholder="Search existing visitors by name, phone, or company to reuse face profile..."
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                        />
                        <div
                            v-if="searchingVisitors"
                            class="absolute right-3 top-2 text-[11px] text-slate-500 dark:text-slate-400"
                        >
                            Searching...
                        </div>
                        <div
                            v-if="searchResults.length > 0"
                            class="mt-1.5 max-h-44 overflow-y-auto bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl divide-y divide-slate-100 dark:divide-slate-800 shadow-md"
                        >
                            <button
                                v-for="v in searchResults"
                                :key="v.id"
                                type="button"
                                @click="selectReturningVisitor(v)"
                                class="w-full px-3 py-2 text-left hover:bg-indigo-50/60 dark:hover:bg-slate-800 flex items-center gap-3 transition-colors cursor-pointer"
                            >
                                <div class="w-9 h-9 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0 flex items-center justify-center">
                                    <img v-if="v.photo_url" :src="v.photo_url" :alt="v.name" class="w-full h-full object-cover" />
                                    <span v-else class="text-sm text-slate-400 dark:text-slate-500">👤</span>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate flex items-center gap-1.5">
                                        <span>{{ v.name }}</span>
                                        <span v-if="v.is_blocked" class="px-1.5 py-0.5 text-[9px] font-bold uppercase rounded bg-rose-100 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30">Watchlisted</span>
                                        <span v-else-if="v.photo_url" class="px-1.5 py-0.5 text-[9px] font-semibold rounded bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">Face On File</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                        {{ v.company || 'Individual' }} · {{ v.phone || v.email || 'No contact' }} · {{ v.visits_count || 0 }} prior visit(s)
                                    </div>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Selected Returning Visitor Banner -->
                    <div
                        v-else
                        class="flex items-center gap-3 p-2.5 rounded-xl border"
                        :class="selectedVisitor.is_blocked ? 'bg-rose-50 dark:bg-rose-500/15 border-rose-200 dark:border-rose-500/30' : 'bg-emerald-50/70 dark:bg-emerald-500/15 border-emerald-200 dark:border-emerald-500/30'"
                    >
                        <div class="w-12 h-12 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0 flex items-center justify-center">
                            <img v-if="selectedVisitor.photo_url" :src="selectedVisitor.photo_url" :alt="selectedVisitor.name" class="w-full h-full object-cover" />
                            <span v-else class="text-xl text-slate-300 dark:text-slate-600">👤</span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                                <span>{{ selectedVisitor.name }}</span>
                                <span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                                    Returning Visitor ({{ selectedVisitor.visits_count || 0 }} visits)
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">
                                {{ selectedVisitor.company || 'Individual' }} · {{ selectedVisitor.phone || selectedVisitor.email || 'No phone/email' }}
                            </div>
                            <div v-if="selectedVisitor.is_blocked" class="text-[11px] font-bold text-rose-700 dark:text-rose-300 mt-0.5">
                                🚫 Watchlisted: {{ selectedVisitor.block_reason || 'Entry restricted by security.' }}
                            </div>
                            <div v-else-if="selectedVisitor.photo_url" class="text-[11px] text-emerald-700 dark:text-emerald-300 font-medium mt-0.5">
                                ✓ Stored biometric face profile will be reused automatically.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Prefilled Stranger Snap Preview Indicator -->
                <div
                    v-if="prefillSnap && facePreviewUrl"
                    class="flex items-center gap-3 p-3 rounded-xl bg-indigo-50/70 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30"
                >
                    <img :src="facePreviewUrl" alt="Stranger snap face" class="w-12 h-12 rounded-xl object-cover border border-indigo-200 dark:border-indigo-500/40 shrink-0" />
                    <div class="text-xs">
                        <div class="font-bold text-indigo-950 dark:text-indigo-200">Face Pre-Filled from Stranger Snap #{{ prefillSnap.id }}</div>
                        <div class="text-[11px] text-indigo-700 dark:text-indigo-300">Captured on camera {{ prefillSnap.device_id }} — will be linked to this visitor profile and synced to the temporary whitelist.</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="vis_first_name" class="flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            <span>First Name</span>
                            <span v-if="!selectedVisitor" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30">Required</span>
                        </label>
                        <input
                            id="vis_first_name"
                            v-model="form.first_name"
                            @blur="validateStep1Field('first_name')"
                            @input="fieldErrors.first_name && validateStep1Field('first_name')"
                            :disabled="!!selectedVisitor"
                            type="text"
                            required
                            aria-required="true"
                            :aria-invalid="fieldErrors.first_name ? 'true' : undefined"
                            :aria-describedby="fieldErrors.first_name ? 'vis_first_name_error' : undefined"
                            class="w-full bg-white dark:bg-slate-800 disabled:bg-slate-100 dark:disabled:bg-slate-800/40 dark:disabled:text-slate-400 border rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:outline-none focus:ring-2 shadow-xs"
                            :class="fieldErrors.first_name ? 'border-rose-400 dark:border-rose-500 focus:ring-rose-500/20 focus:border-rose-500' : 'border-slate-200 dark:border-slate-700 focus:ring-indigo-500/20 focus:border-indigo-500'"
                        />
                        <p v-if="fieldErrors.first_name" id="vis_first_name_error" role="alert" class="mt-1 text-[11px] font-medium text-rose-700 dark:text-rose-400">
                            {{ fieldErrors.first_name }}
                        </p>
                    </div>
                    <div>
                        <label for="vis_last_name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Last Name</label>
                        <input
                            id="vis_last_name"
                            v-model="form.last_name"
                            :disabled="!!selectedVisitor"
                            type="text"
                            class="w-full bg-white dark:bg-slate-800 disabled:bg-slate-100 dark:disabled:bg-slate-800/40 dark:disabled:text-slate-400 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="vis_company" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Company / Organization</label>
                        <input
                            id="vis_company"
                            v-model="form.company"
                            type="text"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                        />
                    </div>
                    <div>
                        <label for="vis_phone" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone Number</label>
                        <input
                            id="vis_phone"
                            v-model="form.phone"
                            type="text"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="vis_email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Address (Optional)</label>
                        <input
                            id="vis_email"
                            v-model="form.email"
                            @blur="validateStep1Field('email')"
                            @input="fieldErrors.email && validateStep1Field('email')"
                            type="email"
                            :aria-invalid="fieldErrors.email ? 'true' : undefined"
                            :aria-describedby="fieldErrors.email ? 'vis_email_error' : undefined"
                            class="w-full bg-white dark:bg-slate-800 border rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:outline-none focus:ring-2 shadow-xs"
                            :class="fieldErrors.email ? 'border-rose-400 dark:border-rose-500 focus:ring-rose-500/20 focus:border-rose-500' : 'border-slate-200 dark:border-slate-700 focus:ring-indigo-500/20 focus:border-indigo-500'"
                        />
                        <p v-if="fieldErrors.email" id="vis_email_error" role="alert" class="mt-1 text-[11px] font-medium text-rose-700 dark:text-rose-400">
                            {{ fieldErrors.email }}
                        </p>
                    </div>
                    <div>
                        <label for="vis_notes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Notes</label>
                        <input
                            id="vis_notes"
                            v-model="form.notes"
                            type="text"
                            placeholder="Vehicle plate, escort info..."
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                        />
                    </div>
                </div>
            </div>

            <!-- Step 2: Host, Purpose & Pass Expiry -->
            <div v-if="currentStep === 2" class="space-y-4">
                <div>
                    <label for="vis_host_employee" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Host Employee</label>
                    <select
                        id="vis_host_employee"
                        v-model="form.host_employee_id"
                        class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs"
                    >
                        <option value="">Front Desk / Unassigned</option>
                        <option v-for="emp in employeeStore.employees" :key="emp.id" :value="emp.id">
                            {{ emp.first_name }} {{ emp.last_name }} ({{ emp.employee_code }})
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="vis_purpose" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Visit Purpose</label>
                        <select
                            id="vis_purpose"
                            v-model="form.purpose"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer shadow-xs"
                        >
                            <option value="meeting">Business Meeting</option>
                            <option value="interview">Job Interview</option>
                            <option value="delivery">Delivery / Logistics</option>
                            <option value="maintenance">Maintenance / Vendor</option>
                            <option value="personal">Personal Visit</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div>
                        <label for="vis_badge_number" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Badge Number</label>
                        <input
                            id="vis_badge_number"
                            v-model="form.badge_number"
                            type="text"
                            placeholder="e.g. V-102"
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                        />
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="vis_expires_at" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Temporary Camera Whitelist Expiry</label>
                        <div class="flex items-center gap-1">
                            <button type="button" @click="setExpiryPreset(2)" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/20 text-slate-700 dark:text-slate-300 hover:text-indigo-700 dark:hover:text-indigo-300 rounded cursor-pointer">+2h</button>
                            <button type="button" @click="setExpiryPreset(4)" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/20 text-slate-700 dark:text-slate-300 hover:text-indigo-700 dark:hover:text-indigo-300 rounded cursor-pointer">+4h</button>
                            <button type="button" @click="setExpiryPreset(8)" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/20 text-slate-700 dark:text-slate-300 hover:text-indigo-700 dark:hover:text-indigo-300 rounded cursor-pointer">+8h</button>
                            <button type="button" @click="setExpiryEndOfDay()" class="px-2 py-0.5 text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/20 text-slate-700 dark:text-slate-300 hover:text-indigo-700 dark:hover:text-indigo-300 rounded cursor-pointer">End of Day</button>
                        </div>
                    </div>
                    <input
                        id="vis_expires_at"
                        v-model="form.expires_at"
                        type="datetime-local"
                        class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
                    />
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                        Active visits past this time are flagged as <strong class="text-slate-700 dark:text-slate-200">overstayed</strong>, trigger an alert, and revoke temporary camera access.
                    </p>
                </div>
            </div>

            <!-- Step 3: Biometric Face Enrollment & NDA -->
            <div v-if="currentStep === 3" class="space-y-4">
                <div
                    @dragover.prevent="isDraggingPhoto = true"
                    @dragenter.prevent="isDraggingPhoto = true"
                    @dragleave.prevent="isDraggingPhoto = false"
                    @drop.prevent="handlePhotoDrop"
                    class="p-4 rounded-xl border-2 border-dashed flex flex-col sm:flex-row items-center gap-4 transition-colors"
                    :class="
                        isDraggingPhoto
                            ? 'bg-indigo-100/70 dark:bg-indigo-500/20 border-indigo-500 dark:border-indigo-400'
                            : 'bg-indigo-50/60 dark:bg-indigo-500/10 border-indigo-200/80 dark:border-indigo-500/30'
                    "
                >
                    <div class="relative shrink-0">
                        <div class="w-24 h-24 rounded-2xl bg-white dark:bg-slate-800 border-2 border-indigo-200 dark:border-indigo-500/40 overflow-hidden shadow-xs flex items-center justify-center">
                            <img v-if="facePreviewUrl" :src="facePreviewUrl" alt="Visitor face biometric preview" class="w-full h-full object-cover" />
                            <User v-else class="w-9 h-9 text-slate-400 dark:text-slate-500" aria-hidden="true" />
                        </div>
                        <button
                            v-if="facePreviewUrl && !selectedVisitor?.photo_url"
                            type="button"
                            @click="clearFace"
                            aria-label="Remove visitor face"
                            class="absolute -top-2 -right-2 bg-rose-500 text-white rounded-full w-6 h-6 flex items-center justify-center text-xs shadow-xs hover:bg-rose-600 cursor-pointer"
                        >
                            <X class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="flex-1 space-y-2 text-center sm:text-left">
                        <div class="text-xs font-bold text-indigo-950 dark:text-indigo-200">Biometric Face Enrollment</div>
                        <p class="text-[11px] text-indigo-800/90 dark:text-indigo-300 leading-relaxed">
                            {{ selectedVisitor?.photo_url && !photoFile && !photoBase64 && !selectedStrangerSnapId
                                ? 'Reusing this returning visitor’s saved face profile. Drag and drop or capture a new photo to replace it.'
                                : 'Drag and drop a clear frontal face photo here, upload from disk, or capture via webcam to sync into the camera temporary whitelist.' }}
                        </p>
                        <p class="text-[11px] text-slate-600 dark:text-slate-400">
                            Accepted formats: <strong class="font-semibold">JPG, PNG, WEBP</strong> · Max file size: <strong class="font-semibold">5 MB</strong>
                        </p>
                        <p
                            v-if="fieldErrors.photo"
                            role="alert"
                            class="text-[11px] font-medium text-rose-700 dark:text-rose-400"
                        >
                            {{ fieldErrors.photo }}
                        </p>
                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2 pt-1">
                            <label for="vis_photo_upload" class="px-3 py-1.5 min-h-[44px] sm:min-h-[34px] bg-white dark:bg-slate-800 border border-indigo-200 dark:border-indigo-500/40 hover:border-indigo-400 dark:hover:border-indigo-400 text-indigo-700 dark:text-indigo-300 font-semibold text-xs rounded-xl shadow-xs cursor-pointer inline-flex items-center gap-1.5 transition-colors focus-within:ring-2 focus-within:ring-indigo-500 focus-within:ring-offset-2 dark:focus-within:ring-offset-slate-900">
                                <Upload class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                <span>Upload Photo</span>
                                <input id="vis_photo_upload" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="handleFileUpload" />
                            </label>
                            <button
                                v-if="hasWebcamSupport"
                                type="button"
                                @click="openWebcam"
                                class="px-3 py-1.5 min-h-[44px] sm:min-h-[34px] bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer inline-flex items-center gap-1.5 transition-colors"
                            >
                                <Camera class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                <span>Webcam</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleStrangerSnapPicker"
                                class="px-3 py-1.5 min-h-[44px] sm:min-h-[34px] bg-amber-50 dark:bg-amber-500/15 hover:bg-amber-100 dark:hover:bg-amber-500/25 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 font-semibold text-xs rounded-xl shadow-xs cursor-pointer inline-flex items-center gap-1.5 transition-colors"
                            >
                                <UserRoundSearch class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ showSnapPicker ? 'Hide Stranger Snaps' : 'From Stranger Snaps' }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Live Webcam Capture -->
                <div v-if="webcamActive" class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex flex-col items-center gap-3">
                    <div class="relative w-64 h-48 bg-slate-950 rounded-xl overflow-hidden border border-slate-800 shadow-md">
                        <video ref="videoRef" autoplay playsinline muted class="w-full h-full object-cover"></video>
                        <div class="absolute inset-0 border-2 border-indigo-400/60 rounded-full w-36 h-44 m-auto pointer-events-none"></div>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" @click="captureWebcamFrame" class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg cursor-pointer shadow-xs">
                            📸 Capture Snapshot
                        </button>
                        <button type="button" @click="stopCamera" class="px-3.5 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-semibold rounded-lg cursor-pointer">
                            Cancel
                        </button>
                    </div>
                </div>

                <!-- Recent Stranger Snaps Picker -->
                <div v-if="showSnapPicker" class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700 dark:text-slate-200">Recent Stranger Captures (Click to Attach)</span>
                        <button type="button" @click="loadRecentStrangerSnaps" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 cursor-pointer">🔄 Refresh</button>
                    </div>
                    <div v-if="loadingSnaps" class="text-xs text-slate-500 dark:text-slate-400 py-4 text-center">Loading recent stranger snaps...</div>
                    <div v-else-if="recentStrangerSnaps.length === 0" class="text-xs text-slate-500 dark:text-slate-400 py-4 text-center">No recent stranger snapshots found.</div>
                    <div v-else class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <button
                            v-for="snap in recentStrangerSnaps"
                            :key="snap.id"
                            type="button"
                            @click="pickStrangerSnap(snap)"
                            class="group relative rounded-xl overflow-hidden border-2 transition-all cursor-pointer bg-slate-900 aspect-square"
                            :class="selectedStrangerSnapId === snap.id ? 'border-indigo-600 dark:border-indigo-400 ring-2 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 hover:border-indigo-400'"
                        >
                            <img :src="snap.snap_pic_url" :alt="`Snap #${snap.id}`" class="w-full h-full object-cover" />
                            <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-slate-950/90 to-transparent px-1.5 py-1 text-[10px] text-white font-mono truncate">
                                #{{ snap.id }} · {{ snap.device_id }}
                            </div>
                        </button>
                    </div>
                </div>

                <div class="flex items-center space-x-3 p-3.5 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl">
                    <input v-model="form.nda_signed" type="checkbox" id="ndaCheck" class="w-4 h-4 rounded text-indigo-600 border-slate-300 dark:border-slate-600 dark:bg-slate-800 focus:ring-indigo-500" />
                    <label for="ndaCheck" class="text-xs text-slate-700 dark:text-slate-300 font-medium cursor-pointer">Visitor has signed standard confidentiality agreement / NDA</label>
                </div>
            </div>

            <!-- Footer Buttons -->
            <div class="flex items-center justify-between pt-3 border-t border-slate-100 dark:border-slate-800">
                <button
                    v-if="currentStep > 1"
                    type="button"
                    @click="prevStep"
                    class="px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-xl border border-slate-200 dark:border-slate-700 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
                    ← Back
                </button>
                <div v-else></div>

                <div class="flex space-x-2">
                    <button
                        type="button"
                        @click="close"
                        class="px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-xl border border-slate-200 dark:border-slate-700 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >Cancel</button>
                    <button
                        v-if="currentStep < 3"
                        type="button"
                        @click="nextStep"
                        class="px-5 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 rounded-xl shadow-xs transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        Continue →
                    </button>
                    <button
                        v-else
                        type="button"
                        @click="handleCompleteCheckIn"
                        :disabled="submitting || selectedVisitor?.is_blocked"
                        class="px-5 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow-xs flex items-center gap-2 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                        <svg v-if="submitting" class="animate-spin h-4 w-4 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span>{{ submitting ? 'Provisioning Cameras...' : 'Confirm Check-In & Sync Face' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from 'vue';
import { Camera, Upload, User, UserRoundSearch, X } from 'lucide-vue-next';
import apiClient from '../../api/client';
import { useVisitorStore } from '../../stores/visitorStore';
import { useEmployeeStore } from '../../stores/employeeStore';
import { useBiometricCapture } from '../../composables/useBiometricCapture';

const props = defineProps({
    isOpen: Boolean,
    prefillSnap: {
        type: Object,
        default: null,
    },
});
const emit = defineEmits(['close', 'completed']);

const visitorStore = useVisitorStore();
const employeeStore = useEmployeeStore();

const currentStep = ref(1);
const submitting = ref(false);
const stepError = ref('');
const isDraggingPhoto = ref(false);

const MAX_PHOTO_BYTES = 5 * 1024 * 1024;
const ALLOWED_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const fieldErrors = reactive({
    first_name: '',
    email: '',
    photo: '',
});

const clearFieldErrors = () => {
    fieldErrors.first_name = '';
    fieldErrors.email = '';
    fieldErrors.photo = '';
};

const validateStep1Field = (field) => {
    if (field === 'first_name') {
        fieldErrors.first_name = !selectedVisitor.value && !String(form.first_name || '').trim()
            ? 'Visitor first name is required.'
            : '';
    } else if (field === 'email') {
        const email = String(form.email || '').trim();
        fieldErrors.email = email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)
            ? 'Please enter a valid email address.'
            : '';
    }
};

// Returning visitor lookup
const visitorSearchQuery = ref('');
const searchingVisitors = ref(false);
const searchResults = ref([]);
const selectedVisitor = ref(null);
let searchTimer = null;

// Biometric face attachment state
const videoRef = ref(null);
const photoFile = ref(null);
const photoBase64 = ref('');
const photoUrl = ref('');
const selectedStrangerSnapId = ref(null);
const showSnapPicker = ref(false);
const loadingSnaps = ref(false);
const recentStrangerSnaps = ref([]);

const {
    isStreaming: webcamActive,
    hasSupport: hasWebcamSupport,
    startCamera,
    stopCamera,
    capturePhoto,
    processImageFile,
} = useBiometricCapture({ targetSize: 480, minDimensions: 200 });

const toLocalDatetimeInput = (date) => {
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

const defaultEndOfDay = () => {
    const d = new Date();
    d.setHours(18, 0, 0, 0);
    if (d <= new Date()) {
        d.setHours(23, 59, 0, 0);
    }
    return toLocalDatetimeInput(d);
};

const form = reactive({
    first_name: '',
    last_name: '',
    company: '',
    phone: '',
    email: '',
    notes: '',
    host_employee_id: '',
    purpose: 'meeting',
    badge_number: '',
    expires_at: defaultEndOfDay(),
    nda_signed: true,
});

const facePreviewUrl = computed(() => {
    return photoBase64.value || photoUrl.value || selectedVisitor.value?.photo_url || '';
});

const stepTitle = computed(() => {
    switch (currentStep.value) {
        case 1: return 'Visitor Identity';
        case 2: return 'Host, Purpose & Expiry';
        case 3: return 'Face Biometrics & NDA';
        default: return '';
    }
});

const setExpiryPreset = (hours) => {
    const d = new Date(Date.now() + hours * 3600 * 1000);
    form.expires_at = toLocalDatetimeInput(d);
};

const setExpiryEndOfDay = () => {
    const d = new Date();
    d.setHours(23, 59, 0, 0);
    form.expires_at = toLocalDatetimeInput(d);
};

const resetState = () => {
    currentStep.value = 1;
    stepError.value = '';
    clearFieldErrors();
    isDraggingPhoto.value = false;
    visitorSearchQuery.value = '';
    searchResults.value = [];
    selectedVisitor.value = null;
    photoFile.value = null;
    photoBase64.value = '';
    photoUrl.value = '';
    selectedStrangerSnapId.value = null;
    showSnapPicker.value = false;
    stopCamera();

    Object.assign(form, {
        first_name: '',
        last_name: '',
        company: '',
        phone: '',
        email: '',
        notes: '',
        host_employee_id: '',
        purpose: 'meeting',
        badge_number: '',
        expires_at: defaultEndOfDay(),
        nda_signed: true,
    });

    if (props.prefillSnap) {
        selectedStrangerSnapId.value = props.prefillSnap.id;
        photoUrl.value = props.prefillSnap.snap_pic_url || '';
    }
};

const onVisitorSearchInput = () => {
    if (searchTimer) clearTimeout(searchTimer);
    const q = visitorSearchQuery.value.trim();
    if (q.length < 2) {
        searchResults.value = [];
        return;
    }
    searchTimer = setTimeout(async () => {
        searchingVisitors.value = true;
        try {
            searchResults.value = await visitorStore.searchVisitors(q);
        } finally {
            searchingVisitors.value = false;
        }
    }, 220);
};

const selectReturningVisitor = (v) => {
    selectedVisitor.value = v;
    searchResults.value = [];
    visitorSearchQuery.value = '';
    form.first_name = v.first_name || '';
    form.last_name = v.last_name || '';
    form.company = v.company || '';
    form.phone = v.phone || '';
    form.email = v.email || '';
    form.notes = v.notes || '';
};

const clearSelectedVisitor = () => {
    selectedVisitor.value = null;
    form.first_name = '';
    form.last_name = '';
    form.company = '';
    form.phone = '';
    form.email = '';
    form.notes = '';
};

const ingestPhotoFile = async (file) => {
    if (!file) return;
    fieldErrors.photo = '';
    if (file.type && !ALLOWED_PHOTO_TYPES.includes(file.type)) {
        fieldErrors.photo = 'Unsupported file type. Please upload a JPG, PNG, or WEBP image.';
        return;
    }
    if (file.size > MAX_PHOTO_BYTES) {
        fieldErrors.photo = 'Photo exceeds the 5 MB limit. Please choose a smaller image.';
        return;
    }

    selectedStrangerSnapId.value = null;
    photoUrl.value = '';
    photoFile.value = file;
    try {
        photoBase64.value = await processImageFile(file);
    } catch {
        const reader = new FileReader();
        reader.onload = (ev) => {
            photoBase64.value = ev.target?.result || '';
        };
        reader.readAsDataURL(file);
    }
};

const handleFileUpload = async (e) => {
    const file = e.target.files?.[0];
    await ingestPhotoFile(file);
};

const handlePhotoDrop = async (e) => {
    isDraggingPhoto.value = false;
    const file = e.dataTransfer?.files?.[0];
    await ingestPhotoFile(file);
};

const openWebcam = async () => {
    showSnapPicker.value = false;
    const ok = await startCamera(videoRef);
    if (!ok) {
        stepError.value = 'Could not access webcam. Please check browser camera permissions.';
    }
};

const captureWebcamFrame = () => {
    const dataUrl = capturePhoto(videoRef);
    if (dataUrl) {
        photoFile.value = null;
        photoUrl.value = '';
        selectedStrangerSnapId.value = null;
        photoBase64.value = dataUrl;
        stopCamera();
    }
};

const loadRecentStrangerSnaps = async () => {
    loadingSnaps.value = true;
    try {
        const res = await apiClient.get('/api/stranger-snaps', { params: { per_page: 8, page: 1 } });
        recentStrangerSnaps.value = res.data?.data || [];
    } catch {
        recentStrangerSnaps.value = [];
    } finally {
        loadingSnaps.value = false;
    }
};

const toggleStrangerSnapPicker = async () => {
    stopCamera();
    showSnapPicker.value = !showSnapPicker.value;
    if (showSnapPicker.value && recentStrangerSnaps.value.length === 0) {
        await loadRecentStrangerSnaps();
    }
};

const pickStrangerSnap = (snap) => {
    photoFile.value = null;
    photoBase64.value = '';
    selectedStrangerSnapId.value = snap.id;
    photoUrl.value = snap.snap_pic_url || '';
    showSnapPicker.value = false;
};

const clearFace = () => {
    photoFile.value = null;
    photoBase64.value = '';
    photoUrl.value = '';
    selectedStrangerSnapId.value = null;
    fieldErrors.photo = '';
};

const nextStep = () => {
    stepError.value = '';
    if (currentStep.value === 1) {
        if (selectedVisitor.value?.is_blocked) {
            stepError.value = 'This visitor is on the security watchlist and cannot be checked in.';
            return;
        }
        validateStep1Field('first_name');
        validateStep1Field('email');
        if (fieldErrors.first_name || fieldErrors.email) {
            stepError.value = fieldErrors.first_name || fieldErrors.email;
            return;
        }
    }
    if (currentStep.value < 3) {
        currentStep.value++;
    }
};

const prevStep = () => {
    stepError.value = '';
    stopCamera();
    if (currentStep.value > 1) {
        currentStep.value--;
    }
};

function handleGlobalKeydown(e) {
    if (e.key === 'Escape' && props.isOpen) {
        close();
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeydown);
});

onUnmounted(() => {
    stopCamera();
    window.removeEventListener('keydown', handleGlobalKeydown);
});

watch(() => props.isOpen, (val) => {
    if (val) {
        resetState();
        if (employeeStore.employees.length === 0) {
            employeeStore.fetchEmployees(1);
        }
    } else {
        stopCamera();
    }
});

const close = () => {
    stopCamera();
    emit('close');
};

const handleCompleteCheckIn = async () => {
    stepError.value = '';
    submitting.value = true;
    try {
        const fd = new FormData();
        if (selectedVisitor.value) {
            fd.append('visitor_id', String(selectedVisitor.value.id));
        } else {
            fd.append('first_name', form.first_name.trim());
            if (form.last_name) fd.append('last_name', form.last_name.trim());
        }
        if (form.company) fd.append('company', form.company.trim());
        if (form.phone) fd.append('phone', form.phone.trim());
        if (form.email) fd.append('email', form.email.trim());
        if (form.notes) fd.append('notes', form.notes.trim());
        if (form.host_employee_id) fd.append('host_employee_id', String(form.host_employee_id));
        fd.append('purpose', form.purpose || 'meeting');
        if (form.badge_number) fd.append('badge_number', form.badge_number.trim());
        fd.append('nda_signed', form.nda_signed ? '1' : '0');
        if (form.expires_at) {
            fd.append('expires_at', new Date(form.expires_at).toISOString());
        }

        if (photoFile.value) {
            fd.append('photo', photoFile.value);
        } else if (photoBase64.value) {
            fd.append('photo_base64', photoBase64.value);
        } else if (photoUrl.value && !selectedVisitor.value?.photo_url) {
            fd.append('photo_url', photoUrl.value);
        }

        if (selectedStrangerSnapId.value) {
            fd.append('source_stranger_snap_id', String(selectedStrangerSnapId.value));
        }

        const visit = await visitorStore.expressCheckIn(fd);
        emit('completed', visit);
        close();
    } catch (e) {
        stepError.value = e.response?.data?.message || 'Check-in failed. Please verify the information and try again.';
    } finally {
        submitting.value = false;
    }
};
</script>
