<template>
    <section
        id="payroll-panel-policy"
        role="tabpanel"
        aria-labelledby="payroll-tab-policy"
        tabindex="0"
        class="space-y-6 focus:outline-hidden"
    >
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Left: Configuration Form -->
            <div class="lg:col-span-5 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-6 shadow-xs space-y-5">
                <div class="border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Payroll Cycle &amp; Policy Settings</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Configure cycle type, cut-off anchors, rate divisor, night differential, and computation rules.
                    </p>
                </div>

                <!-- Cycle Type Selection -->
                <fieldset class="space-y-2 border-0 p-0 m-0">
                    <legend class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Payroll Cycle Type</legend>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label
                            class="flex items-start gap-2.5 p-3.5 rounded-xl border cursor-pointer transition-colors"
                            :class="policyForm.cycle_type === 'monthly'
                                ? 'bg-indigo-50/50 dark:bg-indigo-500/15 border-indigo-500 dark:border-indigo-400 ring-2 ring-indigo-500/20'
                                : 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700 hover:bg-slate-100/70 dark:hover:bg-slate-800'"
                        >
                            <input type="radio" v-model="policyForm.cycle_type" value="monthly" @change="refreshPreview" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-slate-100">Monthly</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Fixed calendar month (1st to 28/29/30/31)</div>
                            </div>
                        </label>

                        <label
                            class="flex items-start gap-2.5 p-3.5 rounded-xl border cursor-pointer transition-colors"
                            :class="policyForm.cycle_type === 'bi-monthly'
                                ? 'bg-indigo-50/50 dark:bg-indigo-500/15 border-indigo-500 dark:border-indigo-400 ring-2 ring-indigo-500/20'
                                : 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700 hover:bg-slate-100/70 dark:hover:bg-slate-800'"
                        >
                            <input type="radio" v-model="policyForm.cycle_type" value="bi-monthly" @change="refreshPreview" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" />
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-slate-100">Bi-Monthly</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Two configurable cut-offs per month</div>
                            </div>
                        </label>
                    </div>
                </fieldset>

                <!-- Bi-Monthly Cut-Off Selectors -->
                <div class="space-y-4">
                    <div v-if="policyForm.cycle_type === 'bi-monthly'" class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mr-1">Presets:</span>
                        <button type="button" @click="applyPreset(15, 31)" class="px-2.5 py-1 rounded-lg text-[11px] font-medium border bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-700 cursor-pointer">1st–15th &amp; 16th–EOM</button>
                        <button type="button" @click="applyPreset(10, 25)" class="px-2.5 py-1 rounded-lg text-[11px] font-medium border bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-700 cursor-pointer">26th–10th &amp; 11th–25th</button>
                        <button type="button" @click="applyPreset(15, 30)" class="px-2.5 py-1 rounded-lg text-[11px] font-medium border bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-700 cursor-pointer">15th &amp; 30th</button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="cutoff_1_end_day" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Cut-Off 1 End Day</label>
                            <select id="cutoff_1_end_day" v-model.number="policyForm.cutoff_1_end_day" :disabled="policyForm.cycle_type === 'monthly'" @change="onCutoff1Changed" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer">
                                <option v-for="d in 27" :key="d" :value="d">Day {{ d }}</option>
                            </select>
                            <p v-if="formErrors.cutoff_1_end_day" class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ formErrors.cutoff_1_end_day[0] }}</p>
                        </div>

                        <div>
                            <label for="cutoff_2_end_day" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Cut-Off 2 End Day</label>
                            <select id="cutoff_2_end_day" v-model.number="policyForm.cutoff_2_end_day" :disabled="policyForm.cycle_type === 'monthly'" @change="refreshPreview" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer">
                                <option v-for="d in cutoff2Options" :key="d" :value="d">{{ d === 31 ? '31 — End of Month (auto-clamps to 28/29/30/31)' : `Day ${d}` }}</option>
                            </select>
                            <p v-if="formErrors.cutoff_2_end_day" class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ formErrors.cutoff_2_end_day[0] }}</p>
                        </div>
                    </div>
                </div>

                <!-- R2 Computation Policy Fields -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <div>
                        <label for="incomplete_punch_policy" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Missing Punch Handling</label>
                        <select id="incomplete_punch_policy" v-model="policyForm.incomplete_punch_policy" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                            <option value="block_run">Block Run Until Resolved</option>
                            <option value="treat_as_absent">Treat as Absent</option>
                            <option value="treat_as_half_day">Treat as Half Day</option>
                        </select>
                    </div>
                    <div>
                        <label for="overtime_approval_mode" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Overtime Approval</label>
                        <select id="overtime_approval_mode" v-model="policyForm.overtime_approval_mode" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                            <option value="pre_approved_only">Pre-Approved Only</option>
                            <option value="auto">Automatic from Biometrics</option>
                        </select>
                    </div>
                    <div>
                        <label for="working_days_per_year" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Working Days / Year</label>
                        <input id="working_days_per_year" v-model.number="policyForm.working_days_per_year" type="number" min="1" max="366" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                    </div>
                    <div>
                        <label for="rate_divisor_mode" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Rate Divisor Mode</label>
                        <select id="rate_divisor_mode" v-model="policyForm.rate_divisor_mode" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 cursor-pointer">
                            <option value="working_days_per_year">Working Days / Year</option>
                            <option value="actual_period_days">Actual Period Days</option>
                        </select>
                    </div>
                    <div>
                        <label for="standard_hours_per_day" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Std Hours / Day</label>
                        <input id="standard_hours_per_day" v-model.number="policyForm.standard_hours_per_day" type="number" step="0.5" min="1" max="24" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                    </div>
                    <div>
                        <label for="min_net_pay_floor" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Min Net Pay Floor</label>
                        <input id="min_net_pay_floor" v-model.number="policyForm.min_net_pay_floor" type="number" step="0.01" min="0" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                    </div>
                    <div>
                        <label for="night_diff_start" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Night Diff Start</label>
                        <input id="night_diff_start" v-model="policyForm.night_diff_start" type="time" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                    </div>
                    <div>
                        <label for="night_diff_end" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Night Diff End</label>
                        <input id="night_diff_end" v-model="policyForm.night_diff_end" type="time" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                    </div>
                </div>

                <div class="flex flex-wrap gap-4 text-xs text-slate-700 dark:text-slate-300">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" v-model="policyForm.rest_day_is_paid_if_unworked" class="rounded text-indigo-600 focus:ring-indigo-500" />
                        <span>Rest Day Paid Unworked (313/365d)</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" v-model="policyForm.special_non_working_paid_unworked" class="rounded text-indigo-600 focus:ring-indigo-500" />
                        <span>Special Non-Working Paid Unworked</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="resetPolicyForm" :disabled="payrollStore.savingPolicy" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold cursor-pointer">Reset</button>
                    <button type="button" @click="savePolicy" :disabled="payrollStore.savingPolicy || !payrollStore.defaultPolicy" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs cursor-pointer">
                        <svg v-if="payrollStore.savingPolicy" class="animate-spin h-3.5 w-3.5 text-white motion-reduce:animate-none" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>{{ payrollStore.savingPolicy ? 'Saving...' : 'Save Payroll Policy' }}</span>
                    </button>
                </div>
            </div>

            <!-- Right: Live 12-Month Cut-Off Schedule Preview -->
            <div class="lg:col-span-7 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Live 12-Month Cut-Off Preview</h2>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Verify exact start/end boundaries and February clamping before saving.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <label for="preview_year" class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Preview Year</label>
                        <select id="preview_year" v-model.number="previewYear" @change="refreshPreview" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer">
                            <option :value="2024">2024 (Leap)</option>
                            <option :value="2025">2025</option>
                            <option :value="2026">2026</option>
                            <option :value="2027">2027</option>
                            <option :value="2028">2028 (Leap)</option>
                        </select>
                    </div>
                </div>

                <div v-if="payrollStore.previewError" role="alert" class="p-6 text-xs text-rose-600 dark:text-rose-400">{{ payrollStore.previewError }}</div>
                <!-- Skeleton Loading Table (Matches 5-Column Geometry) -->
                <div v-else-if="payrollStore.loadingPreview" class="overflow-x-auto" aria-hidden="true">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/90 dark:bg-slate-800/90 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left">Period</th>
                                <th scope="col" class="px-3 py-2.5 text-left">Start Date</th>
                                <th scope="col" class="px-3 py-2.5 text-left">End Date</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Days</th>
                                <th scope="col" class="px-4 py-2.5 text-left">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="i in 6" :key="`prev-skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                                <td class="px-4 py-2.5"><div class="h-3.5 w-28 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-3 py-2.5"><div class="h-3.5 w-20 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-3 py-2.5"><div class="h-3.5 w-20 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-3 py-2.5"><div class="h-3.5 w-10 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-4 py-2.5"><div class="h-3.5 w-24 rounded bg-slate-100 dark:bg-slate-800"></div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="overflow-x-auto max-h-[520px] overflow-y-auto scrollbar-thin">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/90 dark:bg-slate-800/90 sticky top-0 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left">Period</th>
                                <th scope="col" class="px-3 py-2.5 text-left">Start Date</th>
                                <th scope="col" class="px-3 py-2.5 text-left">End Date</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Days</th>
                                <th scope="col" class="px-4 py-2.5 text-left">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="p in payrollStore.previewPeriods" :key="`${p.year}-${p.month}-${p.cutoff_sequence}`" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80 transition-colors" :class="p.clamped ? 'bg-amber-50/40 dark:bg-amber-500/5' : ''">
                                <td class="px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100">{{ p.label }}</td>
                                <td class="px-3 py-2.5 font-mono text-slate-700 dark:text-slate-300">{{ p.period_start }}</td>
                                <td class="px-3 py-2.5 font-mono text-slate-700 dark:text-slate-300">{{ p.period_end }}</td>
                                <td class="px-3 py-2.5 text-right font-mono font-semibold text-indigo-600 dark:text-indigo-400">{{ p.total_days }}d</td>
                                <td class="px-4 py-2.5">
                                    <span v-if="p.clamped" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30">{{ p.clamped_note || 'Clamped to month end' }}</span>
                                    <span v-else-if="p.clamped_note" class="text-[11px] text-slate-500 dark:text-slate-400">{{ p.clamped_note }}</span>
                                    <span v-else class="text-[11px] text-slate-500 dark:text-slate-400">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Payroll Groups CRUD -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-6 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Payroll Groups</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Segment employee classes (e.g., Salaried Monthly vs Operations Bi-Monthly).</p>
                </div>
                <form @submit.prevent="createPayrollGroup" class="flex flex-wrap items-center gap-2">
                    <label for="payroll-group-code" class="sr-only">Payroll group code</label>
                    <input
                        id="payroll-group-code"
                        v-model="groupForm.code"
                        type="text"
                        required
                        aria-label="Payroll group code"
                        placeholder="Code (e.g. EXEC)"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500"
                    />
                    <label for="payroll-group-name" class="sr-only">Payroll group name</label>
                    <input
                        id="payroll-group-name"
                        v-model="groupForm.name"
                        type="text"
                        required
                        aria-label="Payroll group name"
                        placeholder="Group Name"
                        class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500"
                    />
                    <button type="submit" :disabled="payrollStore.saving" class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold cursor-pointer inline-flex items-center gap-1.5"><Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Add Group</button>
                </form>
            </div>

            <div v-if="payrollStore.groups.length === 0" class="text-xs text-slate-500 dark:text-slate-400">No payroll groups configured.</div>
            <div v-else class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div v-for="grp in payrollStore.groups" :key="grp.id" class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-2">
                    <div>
                        <div class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ grp.name }} <span class="font-mono text-[11px] text-indigo-600 dark:text-indigo-400">({{ grp.code }})</span></div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">Policy: {{ grp.policy?.name || 'Default' }}</div>
                    </div>
                    <button type="button" @click="deletePayrollGroup(grp)" class="px-2.5 py-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 rounded-lg cursor-pointer">Delete</button>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import { usePayrollStore } from '../../stores/payrollStore';
import notify from '../../utils/notify';

const emit = defineEmits(['policy-saved']);

const payrollStore = usePayrollStore();
const previewYear = ref(new Date().getFullYear());
const formErrors = ref({});

const policyForm = reactive({
    cycle_type: 'bi-monthly',
    cutoff_1_end_day: 15,
    cutoff_2_end_day: 31,
    incomplete_punch_policy: 'block_run',
    overtime_approval_mode: 'pre_approved_only',
    working_days_per_year: 261,
    rate_divisor_mode: 'working_days_per_year',
    standard_hours_per_day: 8.0,
    night_diff_start: '22:00',
    night_diff_end: '06:00',
    min_net_pay_floor: 0.0,
    rest_day_is_paid_if_unworked: false,
    special_non_working_paid_unworked: false,
});

const groupForm = reactive({ code: '', name: '' });

const cutoff2Options = computed(() => {
    const start = Math.min(31, Number(policyForm.cutoff_1_end_day || 1) + 1);
    const opts = [];
    for (let d = start; d <= 31; d++) opts.push(d);
    return opts;
});

const syncFormFromDefaultPolicy = () => {
    const p = payrollStore.defaultPolicy;
    if (!p) return;
    policyForm.cycle_type = p.cycle_type || 'bi-monthly';
    policyForm.cutoff_1_end_day = p.cutoff_1_end_day ?? 15;
    policyForm.cutoff_2_end_day = p.cutoff_2_end_day ?? 31;
    policyForm.incomplete_punch_policy = p.incomplete_punch_policy || 'block_run';
    policyForm.overtime_approval_mode = p.overtime_approval_mode || 'pre_approved_only';
    policyForm.working_days_per_year = p.working_days_per_year ?? 261;
    policyForm.rate_divisor_mode = p.rate_divisor_mode || 'working_days_per_year';
    policyForm.standard_hours_per_day = p.standard_hours_per_day ?? 8.0;
    policyForm.night_diff_start = (p.night_diff_start || '22:00:00').slice(0, 5);
    policyForm.night_diff_end = (p.night_diff_end || '06:00:00').slice(0, 5);
    policyForm.min_net_pay_floor = p.min_net_pay_floor ?? 0.0;
    policyForm.rest_day_is_paid_if_unworked = Boolean(p.rest_day_is_paid_if_unworked);
    policyForm.special_non_working_paid_unworked = Boolean(p.special_non_working_paid_unworked);
};

const refreshPreview = async () => {
    await payrollStore.fetchCyclePreview({
        cycle_type: policyForm.cycle_type,
        year: previewYear.value,
        cutoff_1_end_day: policyForm.cutoff_1_end_day,
        cutoff_2_end_day: policyForm.cutoff_2_end_day,
    });
};

const onCutoff1Changed = () => {
    if (policyForm.cutoff_2_end_day <= policyForm.cutoff_1_end_day) {
        policyForm.cutoff_2_end_day = Math.min(31, policyForm.cutoff_1_end_day + 1);
    }
    refreshPreview();
};

const applyPreset = (d1, d2) => {
    policyForm.cycle_type = 'bi-monthly';
    policyForm.cutoff_1_end_day = d1;
    policyForm.cutoff_2_end_day = d2;
    refreshPreview();
};

const resetPolicyForm = () => {
    formErrors.value = {};
    syncFormFromDefaultPolicy();
    refreshPreview();
};

const savePolicy = async () => {
    if (!payrollStore.defaultPolicy) return;
    formErrors.value = {};
    const payload = {
        cycle_type: policyForm.cycle_type,
        cutoff_1_end_day: policyForm.cycle_type === 'monthly' ? null : policyForm.cutoff_1_end_day,
        cutoff_2_end_day: policyForm.cycle_type === 'monthly' ? null : policyForm.cutoff_2_end_day,
        incomplete_punch_policy: policyForm.incomplete_punch_policy,
        overtime_approval_mode: policyForm.overtime_approval_mode,
        working_days_per_year: policyForm.working_days_per_year,
        rate_divisor_mode: policyForm.rate_divisor_mode,
        standard_hours_per_day: policyForm.standard_hours_per_day,
        night_diff_start: policyForm.night_diff_start,
        night_diff_end: policyForm.night_diff_end,
        min_net_pay_floor: policyForm.min_net_pay_floor,
        rest_day_is_paid_if_unworked: policyForm.rest_day_is_paid_if_unworked,
        special_non_working_paid_unworked: policyForm.special_non_working_paid_unworked,
        is_default: true,
    };

    const result = await payrollStore.updatePolicy(payrollStore.defaultPolicy.id, payload);
    if (!result.ok) {
        formErrors.value = result.errors || {};
        return;
    }

    emit('policy-saved', result.data?.cycle_type || policyForm.cycle_type);
};

const createPayrollGroup = async () => {
    if (!payrollStore.defaultPolicy) return;
    await payrollStore.createGroup({
        code: groupForm.code,
        name: groupForm.name,
        payroll_policy_id: payrollStore.defaultPolicy.id,
    });
    groupForm.code = '';
    groupForm.name = '';
};

const deletePayrollGroup = async (grp) => {
    const ok = await notify.confirm('Delete Payroll Group?', `Remove "${grp.name}"?`, 'Delete', 'Cancel', true);
    if (!ok) return;
    await payrollStore.deleteGroup(grp.id);
};

watch(
    () => payrollStore.defaultPolicy,
    (policy) => {
        if (policy) {
            syncFormFromDefaultPolicy();
        }
    },
    { immediate: true }
);

onMounted(() => {
    syncFormFromDefaultPolicy();
    refreshPreview();
});
</script>
