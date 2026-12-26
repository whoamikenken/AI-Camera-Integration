<template>
    <div
        v-if="isOpen"
        ref="modalRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="user-profile-modal-title"
        tabindex="-1"
        class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
        @keydown.escape="$emit('close')"
        @click.self="$emit('close')"
    >
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 flex items-center justify-center font-bold text-sm">
                        {{ authStore.userInitials }}
                    </div>
                    <div>
                        <h3 id="user-profile-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">My Account &amp; Security</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            {{ authStore.primaryRoleBadge }} • {{ authStore.userEmail }}
                        </p>
                    </div>
                </div>
                <button type="button" @click="$emit('close')" aria-label="Close profile dialog" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <!-- Modal Sub-Tabs -->
            <div role="tablist" aria-label="Profile settings tabs" class="flex flex-wrap gap-2 border-b border-slate-200 dark:border-slate-800 pb-1">
                <button
                    id="profile-tab-details"
                    ref="detailsTabRef"
                    role="tab"
                    type="button"
                    :tabindex="activeTab === 'details' ? 0 : -1"
                    :aria-selected="activeTab === 'details' ? 'true' : 'false'"
                    aria-controls="profile-panel-details"
                    @click="activeTab = 'details'"
                    @keydown="handleTabKeydown($event, 'details')"
                    class="px-3.5 py-1.5 text-xs font-semibold rounded-t-lg border-b-2 cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    :class="activeTab === 'details'
                        ? 'text-indigo-600 dark:text-indigo-400 border-indigo-600 dark:border-indigo-400'
                        : 'text-slate-500 dark:text-slate-400 border-transparent hover:text-slate-800 dark:hover:text-slate-200'"
                >
                    Profile Details
                </button>
                <button
                    id="profile-tab-password"
                    ref="passwordTabRef"
                    role="tab"
                    type="button"
                    :tabindex="activeTab === 'password' ? 0 : -1"
                    :aria-selected="activeTab === 'password' ? 'true' : 'false'"
                    aria-controls="profile-panel-password"
                    @click="activeTab = 'password'"
                    @keydown="handleTabKeydown($event, 'password')"
                    class="px-3.5 py-1.5 text-xs font-semibold rounded-t-lg border-b-2 cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    :class="activeTab === 'password'
                        ? 'text-indigo-600 dark:text-indigo-400 border-indigo-600 dark:border-indigo-400'
                        : 'text-slate-500 dark:text-slate-400 border-transparent hover:text-slate-800 dark:hover:text-slate-200'"
                >
                    Change Password
                </button>
            </div>

            <!-- Profile Details Panel -->
            <form
                v-if="activeTab === 'details'"
                id="profile-panel-details"
                role="tabpanel"
                aria-labelledby="profile-tab-details"
                @submit.prevent="saveProfile"
                class="space-y-3"
            >
                <div>
                    <label for="prof-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Full Name *</label>
                    <input id="prof-name" v-model="profileForm.name" type="text" required aria-required="true" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                </div>
                <div>
                    <label for="prof-email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Address *</label>
                    <input id="prof-email" v-model="profileForm.email" type="email" required aria-required="true" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                </div>
                <div>
                    <label for="prof-phone" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone Number</label>
                    <input id="prof-phone" v-model="profileForm.phone" type="text" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                </div>

                <div v-if="authStore.user?.employee" class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 text-xs">
                    <div class="font-semibold text-slate-700 dark:text-slate-300">Linked Employee Record</div>
                    <div class="text-slate-500 dark:text-slate-400 mt-0.5 font-mono">
                        {{ authStore.user.employee.employee_code }} — {{ authStore.user.employee.first_name }} {{ authStore.user.employee.last_name || '' }}
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                    <button type="button" @click="$emit('close')" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                        Close
                    </button>
                    <button type="submit" :disabled="saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer disabled:opacity-50">
                        {{ saving ? 'Saving...' : 'Save Profile' }}
                    </button>
                </div>
            </form>

            <!-- Change Password Panel -->
            <form
                v-else
                id="profile-panel-password"
                role="tabpanel"
                aria-labelledby="profile-tab-password"
                @submit.prevent="savePassword"
                class="space-y-3"
            >
                <div>
                    <label for="pwd-current" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Current Password *</label>
                    <input id="pwd-current" v-model="passwordForm.current_password" type="password" required aria-required="true" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                </div>
                <div>
                    <label for="pwd-new" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">New Password *</label>
                    <input id="pwd-new" v-model="passwordForm.password" type="password" required aria-required="true" minlength="8" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                </div>
                <div>
                    <label for="pwd-confirm" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Confirm New Password *</label>
                    <input
                        id="pwd-confirm"
                        ref="pwdConfirmRef"
                        v-model="passwordForm.password_confirmation"
                        type="password"
                        required
                        aria-required="true"
                        minlength="8"
                        :aria-invalid="hasPasswordMismatch ? 'true' : 'false'"
                        :aria-describedby="hasPasswordMismatch ? 'pwd-confirm-error' : undefined"
                        :class="hasPasswordMismatch ? 'border-rose-500 dark:border-rose-400 focus:ring-rose-500/20' : 'border-slate-200 dark:border-slate-700'"
                        class="w-full bg-white dark:bg-slate-800 border rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100"
                    />
                    <p
                        v-if="hasPasswordMismatch"
                        id="pwd-confirm-error"
                        role="alert"
                        class="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400"
                    >
                        New password and confirmation do not match.
                    </p>
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                    <button type="button" @click="$emit('close')" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                        Close
                    </button>
                    <button type="submit" :disabled="saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer disabled:opacity-50">
                        {{ saving ? 'Updating...' : 'Update Password' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, nextTick, watch } from 'vue';
import { useAuthStore } from '../../stores/authStore';
import notify from '../../utils/notify';

const props = defineProps({
    isOpen: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);
const authStore = useAuthStore();

const activeTab = ref('details');
const saving = ref(false);
const modalRef = ref(null);
const detailsTabRef = ref(null);
const passwordTabRef = ref(null);
const pwdConfirmRef = ref(null);
const passwordAttempted = ref(false);
let previouslyFocused = null;

const profileForm = ref({
    name: '',
    email: '',
    phone: '',
});

const passwordForm = ref({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const hasPasswordMismatch = computed(() => {
    const { password, password_confirmation } = passwordForm.value;
    if (!password_confirmation && !passwordAttempted.value) return false;
    return password !== password_confirmation;
});

const handleTabKeydown = (event, current) => {
    const order = ['details', 'password'];
    const idx = order.indexOf(current);
    let nextIdx = null;
    if (event.key === 'ArrowRight') {
        nextIdx = (idx + 1) % order.length;
    } else if (event.key === 'ArrowLeft') {
        nextIdx = (idx - 1 + order.length) % order.length;
    } else if (event.key === 'Home') {
        nextIdx = 0;
    } else if (event.key === 'End') {
        nextIdx = order.length - 1;
    }
    if (nextIdx === null) return;
    event.preventDefault();
    const target = order[nextIdx];
    activeTab.value = target;
    nextTick(() => {
        if (target === 'details') detailsTabRef.value?.focus();
        else passwordTabRef.value?.focus();
    });
};

watch(
    () => props.isOpen,
    (open) => {
        if (open) {
            if (typeof document !== 'undefined') {
                previouslyFocused = document.activeElement;
            }
            activeTab.value = 'details';
            passwordAttempted.value = false;
            if (authStore.user) {
                profileForm.value = {
                    name: authStore.user.name || '',
                    email: authStore.user.email || '',
                    phone: authStore.user.phone || '',
                };
            }
            passwordForm.value = {
                current_password: '',
                password: '',
                password_confirmation: '',
            };
            nextTick(() => {
                modalRef.value?.focus();
            });
        } else if (previouslyFocused && typeof previouslyFocused.focus === 'function') {
            const el = previouslyFocused;
            previouslyFocused = null;
            nextTick(() => el.focus());
        }
    },
    { immediate: true }
);

const saveProfile = async () => {
    saving.value = true;
    try {
        await authStore.updateProfile({ ...profileForm.value });
        emit('close');
    } catch (err) {
        notify.error('Update Failed', err.response?.data?.message || 'Unable to update profile.');
    } finally {
        saving.value = false;
    }
};

const savePassword = async () => {
    passwordAttempted.value = true;
    if (passwordForm.value.password !== passwordForm.value.password_confirmation) {
        pwdConfirmRef.value?.focus();
        return;
    }
    saving.value = true;
    try {
        await authStore.changePassword({ ...passwordForm.value });
        passwordForm.value = { current_password: '', password: '', password_confirmation: '' };
        passwordAttempted.value = false;
        emit('close');
    } catch (err) {
        notify.error('Password Error', err.response?.data?.message || 'Unable to change password.');
    } finally {
        saving.value = false;
    }
};
</script>
