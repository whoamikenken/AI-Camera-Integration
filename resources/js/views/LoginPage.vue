<template>
  <div class="relative min-h-screen bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8 font-sans antialiased selection:bg-indigo-500 selection:text-white transition-colors duration-150">
    <!-- Top-Right Theme Switcher Bar -->
    <div class="absolute top-4 right-4 sm:top-6 sm:right-6 z-10">
      <ThemeSwitcher />
    </div>

    <main class="w-full">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <!-- Pinnacle Logo & Branding -->
      <div class="flex justify-center items-center gap-3">
        <img :src="themeStore.isDark ? logoDark : logoLight" alt="Pinnacle Technologies" class="h-10 w-auto" />
      </div>
      <h1 class="mt-4 text-center text-xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
        AI Camera Hub &amp; Attendance
      </h1>
      <p class="mt-1 text-center text-xs text-slate-500 dark:text-slate-400">
        Enterprise Biometric Access Control &amp; Workforce Portal
      </p>
    </div>

    <div class="mt-6 sm:mx-auto sm:w-full sm:max-w-md">
      <div class="bg-white dark:bg-slate-900 py-8 px-6 shadow-xl border border-slate-200/80 dark:border-slate-800 rounded-2xl sm:px-10">
        <!-- Error Banner -->
        <div
          v-if="authStore.loginError"
          data-testid="login-error"
          role="alert"
          aria-live="assertive"
          class="mb-5 bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300 px-4 py-3 rounded-xl text-xs flex items-center justify-between shadow-xs"
        >
          <div class="flex items-center gap-2">
            <span class="text-rose-500 dark:text-rose-400 text-sm" aria-hidden="true">⚠️</span>
            <span>{{ authStore.loginError }}</span>
          </div>
          <button
            @click="authStore.loginError = null"
            aria-label="Dismiss error"
            class="text-rose-400 hover:text-rose-600 dark:hover:text-rose-200 font-bold ml-2 cursor-pointer p-1 rounded focus:outline-none focus:ring-2 focus:ring-rose-500"
          >&times;</button>
        </div>

        <form class="space-y-5" @submit.prevent="handleSubmit">
          <!-- Email Input -->
          <div>
            <label for="email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Work Email Address
            </label>
            <div class="mt-1 relative">
              <input
                id="email"
                data-testid="login-email"
                ref="emailInput"
                v-model="form.email"
                type="email"
                autocomplete="email"
                required
                :aria-invalid="authStore.loginError ? 'true' : 'false'"
                placeholder="name@company.com"
                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-base sm:text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
              />
            </div>
          </div>

          <!-- Password Input -->
          <div>
            <label for="password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Password
            </label>
            <div class="mt-1 relative">
              <input
                id="password"
                data-testid="login-password"
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                required
                :aria-invalid="authStore.loginError ? 'true' : 'false'"
                placeholder="••••••••"
                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 pr-10 text-base sm:text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 shadow-xs"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                :aria-pressed="showPassword"
                class="absolute inset-y-0 right-0 min-w-[36px] flex items-center justify-center text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40 rounded-r-lg"
                title="Toggle password visibility"
              >
                <EyeOff v-if="showPassword" class="w-4 h-4" aria-hidden="true" />
                <Eye v-else class="w-4 h-4" aria-hidden="true" />
              </button>
            </div>
          </div>

          <!-- Remember Me & Forgot Password -->
          <div class="flex items-center justify-between">
            <div class="flex items-center">
              <input
                id="remember-me"
                v-model="form.remember"
                type="checkbox"
                class="h-3.5 w-3.5 text-indigo-600 focus:ring-indigo-500 border-slate-300 dark:border-slate-600 dark:bg-slate-800 rounded cursor-pointer"
              />
              <label for="remember-me" class="ml-2 block text-xs text-slate-600 dark:text-slate-300 cursor-pointer">
                Keep me signed in
              </label>
            </div>

            <div class="text-xs">
              <button
                type="button"
                @click="forgotPasswordAlert"
                data-testid="forgot-password-trigger"
                class="font-medium text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 cursor-pointer focus:outline-none focus:underline"
              >
                Forgot password?
              </button>
            </div>
          </div>

          <!-- Submit Button -->
          <div>
            <button
              type="submit"
              data-testid="login-submit"
              :disabled="authStore.loading"
              class="w-full flex justify-center py-2.5 px-4 border border-transparent rounded-lg shadow-sm text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-offset-2 dark:focus:ring-offset-slate-900 focus:ring-indigo-500 disabled:opacity-50 transition-all cursor-pointer"
            >
              <span v-if="authStore.loading" class="flex items-center gap-2">
                <span class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin motion-reduce:animate-none"></span>
                Authenticating...
              </span>
              <span v-else>Sign In to Console</span>
            </button>
          </div>
        </form>

        <!-- Self-Registration CTA (when enabled in public settings) -->
        <div v-if="allowSelfRegistration" class="mt-4 text-center">
          <p class="text-xs text-slate-500 dark:text-slate-400">
            New employee?
            <button
              type="button"
              @click="openRegisterModal"
              class="font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 cursor-pointer focus:outline-none focus:underline ml-1"
            >
              Create an account
            </button>
          </p>
        </div>

        <!-- Quick-Fill Developer / Demo Switcher -->
        <div v-if="enableDemoLogin" class="mt-6 pt-5 border-t border-slate-100 dark:border-slate-800">
          <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Quick Fill Roles</span>
            <span class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">pw: password</span>
          </div>
          <div class="grid grid-cols-2 gap-2 text-[11px]">
            <button
              type="button"
              @click="prefill('admin@camera.hub', 'password')"
              class="px-2 py-1.5 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded border border-slate-200 dark:border-slate-700 text-left font-medium transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              👑 Super Admin
            </button>
            <button
              type="button"
              @click="prefill('hr@camera.hub', 'password')"
              class="px-2 py-1.5 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded border border-slate-200 dark:border-slate-700 text-left font-medium transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              💼 HR Manager
            </button>
            <button
              type="button"
              @click="prefill('security@camera.hub', 'password')"
              class="px-2 py-1.5 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded border border-slate-200 dark:border-slate-700 text-left font-medium transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              🛡️ Security
            </button>
            <button
              type="button"
              @click="prefill('reception@camera.hub', 'password')"
              class="px-2 py-1.5 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded border border-slate-200 dark:border-slate-700 text-left font-medium transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
              🎫 Receptionist
            </button>
          </div>
        </div>
      </div>
    </div>
    </main>
    <!-- Self-Registration Modal -->
    <div
      v-if="showRegisterModal"
      ref="registerModalRef"
      role="dialog"
      aria-modal="true"
      aria-labelledby="register-modal-title"
      tabindex="-1"
      class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
      @keydown.escape="closeRegisterModal"
      @click.self="closeRegisterModal"
    >
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 id="register-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Create Employee Account</h3>
          <button type="button" @click="closeRegisterModal" aria-label="Close registration modal" class="text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg leading-none cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded">&times;</button>
        </div>

        <form @submit.prevent="handleRegister" class="space-y-3">
          <div>
            <label for="reg-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Full Name *</label>
            <input id="reg-name" ref="registerNameInput" v-model="registerForm.name" type="text" required aria-required="true" placeholder="Jane Doe" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-base sm:text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
          </div>
          <div>
            <label for="reg-email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Work Email *</label>
            <input id="reg-email" v-model="registerForm.email" type="email" required aria-required="true" placeholder="jane@company.com" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-base sm:text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
          </div>
          <div>
            <label for="reg-phone" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone</label>
            <input id="reg-phone" v-model="registerForm.phone" type="text" placeholder="+63 900 000 0000" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-base sm:text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500" />
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="reg-password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Password *</label>
              <input id="reg-password" v-model="registerForm.password" type="password" required aria-required="true" minlength="8" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-base sm:text-sm text-slate-900 dark:text-slate-100" />
            </div>
            <div>
              <label for="reg-password-confirm" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Confirm *</label>
              <input
                id="reg-password-confirm"
                ref="registerConfirmInput"
                v-model="registerForm.password_confirmation"
                type="password"
                required
                aria-required="true"
                minlength="8"
                :aria-invalid="registerPasswordMismatch ? 'true' : 'false'"
                :aria-describedby="registerPasswordMismatch ? 'reg-password-mismatch-error' : undefined"
                :class="registerPasswordMismatch ? 'border-rose-500 dark:border-rose-400 focus:ring-rose-500/20' : 'border-slate-200 dark:border-slate-700'"
                class="w-full bg-white dark:bg-slate-800 border rounded-lg px-3 py-2 text-base sm:text-sm text-slate-900 dark:text-slate-100"
              />
            </div>
          </div>
          <p
            v-if="registerPasswordMismatch"
            id="reg-password-mismatch-error"
            role="alert"
            class="text-[11px] font-medium text-rose-600 dark:text-rose-400"
          >
            Passwords do not match. Please confirm your password.
          </p>
          <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
            <button type="button" @click="closeRegisterModal" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
              Cancel
            </button>
            <button type="submit" :disabled="authStore.loading" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer disabled:opacity-50">
              {{ authStore.loading ? 'Registering...' : 'Register Account' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, nextTick, onMounted } from 'vue';
import { Eye, EyeOff } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import logoLight from '../../images/pinnacle-logo-light.svg';
import logoDark from '../../images/pinnacle-logo-dark.svg';
import apiClient from '../api/client';
import { useAuthStore } from '../stores/authStore';
import { useThemeStore } from '../stores/themeStore';
import ThemeSwitcher from '../components/common/ThemeSwitcher.vue';
import notify, { getSwalThemeConfig } from '../utils/notify';

const authStore = useAuthStore();
const themeStore = useThemeStore();
const enableDemoLogin = import.meta.env.VITE_ENABLE_DEMO_LOGIN === 'true';
const showPassword = ref(false);
const emailInput = ref(null);
const allowSelfRegistration = ref(false);
const showRegisterModal = ref(false);
const registerModalRef = ref(null);
const registerNameInput = ref(null);
const registerConfirmInput = ref(null);
const registerSubmitted = ref(false);
let registerTriggerEl = null;

const form = ref({
  email: '',
  password: '',
  remember: true,
});

const registerForm = ref({
  name: '',
  email: '',
  phone: '',
  password: '',
  password_confirmation: '',
});

const registerPasswordMismatch = computed(() => {
  const { password, password_confirmation } = registerForm.value;
  if (!password_confirmation && !registerSubmitted.value) return false;
  return password !== password_confirmation;
});

const prefill = (email, password) => {
  form.value.email = email;
  form.value.password = password;
};

const handleSubmit = async () => {
  try {
    await authStore.login({
      email: form.value.email,
      password: form.value.password,
      remember: form.value.remember,
    });
  } catch (err) {
    emailInput.value?.focus();
  }
};

const openRegisterModal = () => {
  if (typeof document !== 'undefined') {
    registerTriggerEl = document.activeElement;
  }
  registerSubmitted.value = false;
  registerForm.value = { name: '', email: '', phone: '', password: '', password_confirmation: '' };
  showRegisterModal.value = true;
  nextTick(() => {
    if (registerNameInput.value) {
      registerNameInput.value.focus();
    } else {
      registerModalRef.value?.focus();
    }
  });
};

const closeRegisterModal = () => {
  showRegisterModal.value = false;
  if (registerTriggerEl && typeof registerTriggerEl.focus === 'function') {
    const el = registerTriggerEl;
    registerTriggerEl = null;
    nextTick(() => el.focus());
  }
};

const handleRegister = async () => {
  registerSubmitted.value = true;
  if (registerForm.value.password !== registerForm.value.password_confirmation) {
    registerConfirmInput.value?.focus();
    return;
  }
  await authStore.register({ ...registerForm.value });
  closeRegisterModal();
};

const openResetTokenFlow = async (prefillEmail = '') => {
  const { modal } = getSwalThemeConfig();
  const isDark = document.documentElement.classList.contains('dark');
  const inputBg = isDark ? '#1e293b' : '#ffffff';
  const inputColor = isDark ? '#f1f5f9' : '#0f172a';
  const inputBorder = isDark ? '#334155' : '#cbd5e1';

  const result = await Swal.mixin(modal).fire({
    title: 'Reset Password with Token',
    html: `
      <div style="text-align:left;display:flex;flex-direction:column;gap:8px;margin-top:8px;">
        <label style="font-size:11px;font-weight:600;">Email Address</label>
        <input id="swal-reset-email" type="email" value="${String(prefillEmail).replace(/"/g, '&quot;')}" placeholder="name@company.com" style="width:100%;padding:8px;border-radius:8px;border:1px solid ${inputBorder};background:${inputBg};color:${inputColor};font-size:12px;" />
        <label style="font-size:11px;font-weight:600;">Reset Token</label>
        <input id="swal-reset-token" type="text" placeholder="Paste reset token" style="width:100%;padding:8px;border-radius:8px;border:1px solid ${inputBorder};background:${inputBg};color:${inputColor};font-size:12px;" />
        <label style="font-size:11px;font-weight:600;">New Password</label>
        <input id="swal-reset-password" type="password" placeholder="Minimum 8 characters" style="width:100%;padding:8px;border-radius:8px;border:1px solid ${inputBorder};background:${inputBg};color:${inputColor};font-size:12px;" />
        <label style="font-size:11px;font-weight:600;">Confirm New Password</label>
        <input id="swal-reset-password-confirm" type="password" placeholder="Confirm password" style="width:100%;padding:8px;border-radius:8px;border:1px solid ${inputBorder};background:${inputBg};color:${inputColor};font-size:12px;" />
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Reset Password',
    cancelButtonText: 'Cancel',
    preConfirm: () => {
      const email = document.getElementById('swal-reset-email')?.value?.trim() || '';
      const token = document.getElementById('swal-reset-token')?.value?.trim() || '';
      const password = document.getElementById('swal-reset-password')?.value || '';
      const password_confirmation = document.getElementById('swal-reset-password-confirm')?.value || '';
      if (!email || !token || !password) {
        Swal.showValidationMessage('Email, reset token, and new password are required.');
        return false;
      }
      if (password !== password_confirmation) {
        Swal.showValidationMessage('Passwords do not match.');
        return false;
      }
      return { email, token, password, password_confirmation };
    },
  });

  if (result.isConfirmed && result.value) {
    try {
      await authStore.resetPassword(result.value);
    } catch (err) {
      notify.error('Reset Failed', err.response?.data?.message || 'Invalid or expired password reset token.');
    }
  }
};

const forgotPasswordAlert = async () => {
  const { modal } = getSwalThemeConfig({ denyVariant: 'neutral' });
  const isDark = document.documentElement.classList.contains('dark');
  const result = await Swal.mixin(modal).fire({
    icon: 'info',
    iconColor: '#6366f1',
    title: 'Password Reset Assistance',
    text: 'Enter your work email address to request password reset instructions, or use an existing reset token.',
    input: 'text',
    inputValue: form.value.email || '',
    inputPlaceholder: 'name@company.com',
    inputAttributes: {
      type: 'email',
      'aria-label': 'Work email address for password reset',
      style: isDark
        ? 'background:#1e293b;color:#f1f5f9;border:1px solid #334155;border-radius:0.5rem;font-size:0.75rem;'
        : 'background:#ffffff;color:#0f172a;border:1px solid #cbd5e1;border-radius:0.5rem;font-size:0.75rem;',
    },
    inputValidator: (value) => {
      const trimmed = typeof value === 'string' ? value.trim() : '';
      if (trimmed && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
        return 'Please enter a valid email address.';
      }
      return undefined;
    },
    showCancelButton: true,
    showDenyButton: true,
    confirmButtonText: 'Send Reset Request',
    denyButtonText: 'Have a reset token?',
    cancelButtonText: 'Cancel',
    reverseButtons: true,
  });

  if (result.isDenied) {
    await openResetTokenFlow(form.value.email || '');
    return;
  }

  const email = typeof result.value === 'string' ? result.value.trim() : '';
  if (result.isConfirmed && email) {
    try {
      const res = await authStore.forgotPassword(email);
      await notify.success('Reset Instructions Sent', res?.message || 'If an account matches that email, reset instructions have been issued.');
    } catch (err) {
      await notify.error('Request Failed', err.response?.data?.message || 'Could not process password reset request.');
    }
  }
};

onMounted(async () => {
  try {
    const res = await apiClient.get('/settings/public');
    const data = res.data?.data || res.data || {};
    allowSelfRegistration.value = Boolean(data['auth.allow_self_registration']);
  } catch {
    allowSelfRegistration.value = false;
  }
});
</script>
