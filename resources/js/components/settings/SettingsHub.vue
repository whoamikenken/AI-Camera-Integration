<template>
  <div class="space-y-6">
    <!-- Hub Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">System Administration &amp; Settings</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">Manage organization hierarchy, biometric parameters, security policies, and audit logs</p>
      </div>

      <!-- Settings Sub-Navigation Pill Bar -->
      <div role="tablist" aria-label="Settings navigation tabs" class="flex flex-wrap items-center gap-1.5 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl border border-slate-200 dark:border-slate-700">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          type="button"
          role="tab"
          :id="'settings-tab-' + tab.id"
          :aria-selected="activeTab === tab.id ? 'true' : 'false'"
          :aria-controls="'settings-panel-' + tab.id"
          @click="activeTab = tab.id"
          class="px-3.5 py-1.5 text-xs font-semibold rounded-lg transition-all flex items-center gap-1.5 cursor-pointer"
          :class="activeTab === tab.id ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-slate-100'"
        >
          <span>{{ tab.icon }}</span>
          <span>{{ tab.label }}</span>
        </button>
      </div>
    </div>

    <!-- Active Sub-View Component -->
    <div>
      <div
        v-if="activeTab === 'departments'"
        id="settings-panel-departments"
        role="tabpanel"
        aria-labelledby="settings-tab-departments"
        tabindex="0"
      >
        <DepartmentManager />
      </div>
      <div
        v-else-if="activeTab === 'access-groups'"
        id="settings-panel-access-groups"
        role="tabpanel"
        aria-labelledby="settings-tab-access-groups"
        tabindex="0"
      >
        <AccessGroupManager />
      </div>
      <div
        v-else-if="activeTab === 'users'"
        id="settings-panel-users"
        role="tabpanel"
        aria-labelledby="settings-tab-users"
        tabindex="0"
      >
        <UserManagement />
      </div>
      <div
        v-else-if="activeTab === 'roles'"
        id="settings-panel-roles"
        role="tabpanel"
        aria-labelledby="settings-tab-roles"
        tabindex="0"
      >
        <RolesAndPermissionsManager />
      </div>
      <div
        v-else-if="activeTab === 'system'"
        id="settings-panel-system"
        role="tabpanel"
        aria-labelledby="settings-tab-system"
        tabindex="0"
      >
        <SystemSettings />
      </div>
      <div
        v-else-if="activeTab === 'channels'"
        id="settings-panel-channels"
        role="tabpanel"
        aria-labelledby="settings-tab-channels"
        tabindex="0"
      >
        <NotificationChannelsManager />
      </div>
      <div
        v-else-if="activeTab === 'audit'"
        id="settings-panel-audit"
        role="tabpanel"
        aria-labelledby="settings-tab-audit"
        tabindex="0"
      >
        <AuditLogViewer />
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, defineAsyncComponent } from 'vue';
import { useAuthStore } from '../../stores/authStore';

const DepartmentManager = defineAsyncComponent(() => import('./DepartmentManager.vue'));
const AccessGroupManager = defineAsyncComponent(() => import('./AccessGroupManager.vue'));
const UserManagement = defineAsyncComponent(() => import('./UserManagement.vue'));
const RolesAndPermissionsManager = defineAsyncComponent(() => import('./RolesAndPermissionsManager.vue'));
const SystemSettings = defineAsyncComponent(() => import('./SystemSettings.vue'));
const NotificationChannelsManager = defineAsyncComponent(() => import('./NotificationChannelsManager.vue'));
const AuditLogViewer = defineAsyncComponent(() => import('./AuditLogViewer.vue'));

const authStore = useAuthStore();
const activeTab = ref('departments');

const allTabs = [
  { id: 'departments', label: 'Organization & Departments', icon: '🏢', check: () => authStore.isAdmin || authStore.hasPermission('organizations.view') || authStore.hasPermission('organizations.manage') },
  { id: 'access-groups', label: 'Access Groups & Zones', icon: '🛡️', check: () => authStore.isAdmin || authStore.hasPermission('devices.manage') },
  { id: 'users', label: 'User Accounts', icon: '👤', check: () => authStore.isAdmin || authStore.hasPermission('users.view') || authStore.hasPermission('users.manage') },
  { id: 'roles', label: 'Roles & Permissions', icon: '🔐', check: () => authStore.isAdmin || authStore.hasPermission('roles.manage') },
  { id: 'system', label: 'System Parameters', icon: '⚙️', check: () => authStore.isAdmin || authStore.hasPermission('settings.view') || authStore.hasPermission('settings.manage') },
  { id: 'channels', label: 'Alert Channels', icon: '🔔', check: () => authStore.isAdmin || authStore.hasPermission('settings.view') || authStore.hasPermission('settings.manage') },
  { id: 'audit', label: 'Audit Trail', icon: '📋', check: () => authStore.isAdmin || authStore.hasPermission('settings.view') || authStore.hasPermission('settings.manage') },
];

const tabs = computed(() => allTabs.filter((t) => t.check()));

watch(tabs, (visible) => {
  if (visible.length > 0 && !visible.some((t) => t.id === activeTab.value)) {
    activeTab.value = visible[0].id;
  }
}, { immediate: true });
</script>
