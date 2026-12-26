<template>
    <section
        id="payroll-panel-compensation"
        role="tabpanel"
        aria-labelledby="payroll-tab-compensation"
        tabindex="0"
        class="space-y-6 focus:outline-hidden"
    >
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Left: Add Compensation Profile Form -->
            <div class="lg:col-span-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-2">Assign Compensation Profile</h2>
                <form @submit.prevent="submitCompensationProfile" class="space-y-3">
                    <div>
                        <label for="comp_emp" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Employee *</label>
                        <EmployeeAsyncSelect
                            id="comp_emp"
                            v-model="compForm.employee_id"
                            :required="true"
                            aria-label="Employee for compensation profile"
                            placeholder="Search employee by name or code..."
                        />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="comp_basis" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Pay Basis *</label>
                            <select id="comp_basis" v-model="compForm.pay_basis" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option value="monthly">Monthly</option>
                                <option value="daily">Daily</option>
                                <option value="hourly">Hourly</option>
                            </select>
                        </div>
                        <div>
                            <label for="comp_rate" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Base Rate *</label>
                            <input id="comp_rate" v-model.number="compForm.base_rate" type="number" step="0.01" min="0" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="comp_tax" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Tax Status</label>
                            <select id="comp_tax" v-model="compForm.tax_status" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option value="standard">Standard (TRAIN)</option>
                                <option value="exempt">Tax Exempt</option>
                                <option value="fixed_rate">Fixed Rate</option>
                            </select>
                        </div>
                        <div>
                            <label for="comp_eff" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Effective From *</label>
                            <input id="comp_eff" v-model="compForm.effective_from" type="date" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>
                    <button type="submit" :disabled="payrollStore.saving" class="w-full px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer">Save Compensation Profile</button>
                </form>
            </div>

            <!-- Right: Profiles List -->
            <div class="lg:col-span-8 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Employee Compensation Profiles</h2>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ payrollStore.compensationProfiles.length }} profile(s)</span>
                </div>

                <!-- Skeleton Loading Table (Matches 5-Column Geometry) -->
                <div v-if="payrollStore.loadingCompensation" class="overflow-x-auto" aria-hidden="true">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left">Employee</th>
                                <th scope="col" class="px-3 py-2.5 text-left">Basis</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Base Rate</th>
                                <th scope="col" class="px-3 py-2.5 text-left">Tax</th>
                                <th scope="col" class="px-4 py-2.5 text-left">Effective</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="i in 4" :key="`comp-skel-${i}`" class="animate-pulse motion-reduce:animate-none">
                                <td class="px-4 py-2.5"><div class="h-3.5 w-36 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-3 py-2.5"><div class="h-3.5 w-16 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-3 py-2.5"><div class="h-3.5 w-20 ml-auto rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-3 py-2.5"><div class="h-3.5 w-16 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                                <td class="px-4 py-2.5"><div class="h-3.5 w-28 rounded bg-slate-200 dark:bg-slate-700"></div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else-if="payrollStore.compensationError" role="alert" class="p-8 text-center">
                    <div class="inline-flex flex-col items-center gap-3 max-w-md mx-auto p-5 rounded-2xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30">
                        <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center" aria-hidden="true">
                            <AlertTriangle class="w-5 h-5" />
                        </div>
                        <div class="space-y-1">
                            <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Unable to Load Compensation Profiles</h3>
                            <p class="text-xs text-slate-600 dark:text-slate-300">{{ payrollStore.compensationError }}</p>
                        </div>
                        <button
                            type="button"
                            @click="payrollStore.fetchCompensationProfiles()"
                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                        >
                            <RefreshCw class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span>Retry</span>
                        </button>
                    </div>
                </div>
                <div v-else-if="payrollStore.compensationProfiles.length === 0" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">No compensation profiles configured yet.</div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left">Employee</th>
                                <th scope="col" class="px-3 py-2.5 text-left">Basis</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Base Rate</th>
                                <th scope="col" class="px-3 py-2.5 text-left">Tax</th>
                                <th scope="col" class="px-4 py-2.5 text-left">Effective</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-for="cp in payrollStore.compensationProfiles" :key="cp.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/80">
                                <td class="px-4 py-2.5 font-semibold text-slate-900 dark:text-slate-100">{{ cp.employee?.first_name }} {{ cp.employee?.last_name }} <span class="text-slate-500 dark:text-slate-400 font-mono">({{ cp.employee?.employee_code }})</span></td>
                                <td class="px-3 py-2.5 uppercase text-slate-600 dark:text-slate-300">{{ cp.pay_basis }}</td>
                                <td class="px-3 py-2.5 text-right font-mono font-semibold text-emerald-600 dark:text-emerald-400">{{ cp.currency }} {{ formatMoney(cp.base_rate) }}</td>
                                <td class="px-3 py-2.5 text-slate-600 dark:text-slate-300">{{ cp.tax_status }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-500 dark:text-slate-400">{{ cp.effective_from }} → {{ cp.effective_to || 'Open' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Pay Components Catalog & Assignments -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-2">Pay Components Catalog</h3>
                <form @submit.prevent="submitPayComponent" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="pay-comp-code" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Component Code *</label>
                        <input id="pay-comp-code" v-model="componentForm.code" type="text" required placeholder="Code (e.g. RICE)" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                    </div>
                    <div>
                        <label for="pay-comp-name" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Component Name *</label>
                        <input id="pay-comp-name" v-model="componentForm.name" type="text" required placeholder="Component Name" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                    </div>
                    <div>
                        <label for="pay-comp-category" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Category</label>
                        <select id="pay-comp-category" v-model="componentForm.category" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                            <option value="earning_allowance">Earning: Allowance</option>
                            <option value="earning_bonus">Earning: Bonus</option>
                            <option value="deduction_loan">Deduction: Loan</option>
                            <option value="deduction_other">Deduction: Other</option>
                        </select>
                    </div>
                    <div>
                        <label for="pay-comp-split" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Bi-Monthly Split Rule</label>
                        <select id="pay-comp-split" v-model="componentForm.bimonthly_split_rule" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                            <option value="split_50_50">Split 50/50</option>
                            <option value="cutoff_1_only">Cut-Off 1 Only</option>
                            <option value="cutoff_2_only">Cut-Off 2 Only</option>
                            <option value="full_each_cutoff">Full Each Cut-Off</option>
                        </select>
                    </div>
                    <div>
                        <label for="pay-comp-default-amount" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Default Amount</label>
                        <input id="pay-comp-default-amount" v-model.number="componentForm.default_amount" type="number" step="0.01" min="0" placeholder="Default Amount" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                    </div>
                    <div class="flex items-end">
                        <button type="submit" :disabled="payrollStore.saving" class="w-full px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold cursor-pointer inline-flex items-center justify-center gap-1.5"><Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Add Component</button>
                    </div>
                </form>
                <div
                    v-if="payrollStore.payComponentsError"
                    role="alert"
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-3 rounded-xl bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 text-xs"
                >
                    <div class="flex items-center gap-2 text-amber-800 dark:text-amber-200">
                        <AlertTriangle class="w-4 h-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                        <span>{{ payrollStore.payComponentsError }}</span>
                    </div>
                    <button
                        type="button"
                        @click="payrollStore.fetchPayComponents()"
                        class="px-2.5 py-1 bg-white dark:bg-slate-800 hover:bg-amber-100/60 dark:hover:bg-slate-700 text-amber-800 dark:text-amber-200 border border-amber-300 dark:border-amber-500/40 rounded-lg text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer shrink-0 transition-colors"
                    >
                        <RefreshCw class="w-3 h-3 shrink-0" aria-hidden="true" />
                        <span>Retry</span>
                    </button>
                </div>
                <div class="space-y-2 max-h-60 overflow-y-auto scrollbar-thin">
                    <div v-for="c in payrollStore.payComponents" :key="c.id" class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs">
                        <div>
                            <span class="font-mono font-bold text-slate-900 dark:text-slate-100">{{ c.code }}</span> — {{ c.name }}
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">({{ c.category }} &bull; {{ c.bimonthly_split_rule }})</span>
                        </div>
                        <button type="button" @click="payrollStore.deletePayComponent(c.id)" class="text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Delete</button>
                    </div>
                </div>
            </div>

            <!-- Retroactive Adjustments -->
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 border-b border-slate-100 dark:border-slate-800 pb-2">Retroactive Payroll Adjustments</h3>
                <form @submit.prevent="submitAdjustment" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="adj-employee" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Employee *</label>
                        <EmployeeAsyncSelect
                            id="adj-employee"
                            v-model="adjForm.employee_id"
                            :required="true"
                            aria-label="Employee for retroactive adjustment"
                            placeholder="Search employee..."
                        />
                    </div>
                    <div>
                        <label for="adj-type" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Adjustment Type</label>
                        <select id="adj-type" v-model="adjForm.adjustment_type" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                            <option value="earning">Earning (+)</option>
                            <option value="deduction">Deduction (-)</option>
                        </select>
                    </div>
                    <div>
                        <label for="adj-code" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Adjustment Code *</label>
                        <input id="adj-code" v-model="adjForm.code" type="text" required placeholder="Code (e.g. RETRO_OT)" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                    </div>
                    <div>
                        <label for="adj-amount" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Amount *</label>
                        <input id="adj-amount" v-model.number="adjForm.amount" type="number" step="0.01" min="0.01" required placeholder="Amount" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="adj-description" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Description *</label>
                        <input id="adj-description" v-model="adjForm.description" type="text" required placeholder="Description" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
                    </div>
                    <button type="submit" :disabled="payrollStore.saving" class="sm:col-span-2 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-lg text-xs font-semibold cursor-pointer inline-flex items-center justify-center gap-1.5"><Plus class="w-4 h-4 shrink-0" aria-hidden="true" /> Queue Adjustment</button>
                </form>
                <div class="space-y-2 max-h-60 overflow-y-auto scrollbar-thin">
                    <div v-for="adj in payrollStore.adjustments" :key="adj.id" class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-xs">
                        <div>
                            <div class="font-semibold text-slate-900 dark:text-slate-100">{{ adj.employee?.first_name }} {{ adj.employee?.last_name }} &bull; {{ adj.code }} ({{ adj.adjustment_type }})</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ adj.description }} &bull; {{ formatMoney(adj.amount) }} &bull; <span class="uppercase">{{ adj.status }}</span></div>
                        </div>
                        <button v-if="adj.status === 'pending'" type="button" @click="payrollStore.voidAdjustment(adj.id)" class="text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Void</button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { reactive, onMounted } from 'vue';
import { Plus, AlertTriangle, RefreshCw } from 'lucide-vue-next';
import { usePayrollStore } from '../../stores/payrollStore';
import EmployeeAsyncSelect from './EmployeeAsyncSelect.vue';

const payrollStore = usePayrollStore();

const compForm = reactive({
    employee_id: '',
    pay_basis: 'monthly',
    base_rate: 25000,
    tax_status: 'standard',
    effective_from: new Date().toISOString().slice(0, 10),
});

const componentForm = reactive({
    code: '',
    name: '',
    category: 'earning_allowance',
    bimonthly_split_rule: 'split_50_50',
    default_amount: 0,
});

const adjForm = reactive({
    employee_id: '',
    adjustment_type: 'earning',
    code: '',
    amount: 0,
    description: '',
});

const formatMoney = (val) => Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const submitCompensationProfile = async () => {
    await payrollStore.saveCompensationProfile(compForm);
};

const submitPayComponent = async () => {
    await payrollStore.createPayComponent(componentForm);
    componentForm.code = '';
    componentForm.name = '';
    componentForm.default_amount = 0;
};

const submitAdjustment = async () => {
    await payrollStore.createAdjustment(adjForm);
    adjForm.code = '';
    adjForm.amount = 0;
    adjForm.description = '';
};

onMounted(() => {
    Promise.all([
        payrollStore.fetchCompensationProfiles(),
        payrollStore.fetchPayComponents(),
        payrollStore.fetchAdjustments(),
    ]);
});
</script>
