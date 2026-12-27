<template>
  <div class="space-y-5">
    <!-- Compact Hub Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 px-5 py-4 rounded-2xl shadow-xs">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight">System Administration &amp; Settings</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Manage organization hierarchy, biometric parameters, security policies, and audit logs</p>
      </div>
    </div>

    <!-- Full-Width Unified Module Tab Bar -->
    <ModuleTabs v-slot="{ tablistClass, getTabClass, handleKeydown }">
      <div role="tablist" aria-label="Settings navigation tabs" class="flex flex-wrap items-center gap-1.5" :class="tablistClass" @keydown="handleKeydown">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          type="button"
          role="tab"
          :id="'settings-tab-' + tab.id"
          :aria-selected="activeTab === tab.id ? 'true' : 'false'"
          :aria-controls="'settings-panel-' + tab.id"
          :tabindex="activeTab === tab.id ? 0 : -1"
          @click="activeTab = tab.id"
          :class="getTabClass(activeTab === tab.id)"
        >
          <span aria-hidden="true">{{ tab.icon }}</span>
          <span>{{ tab.label }}</span>
        </button>
      </div>
    </ModuleTabs>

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
        v-else-if="activeTab === 'retention'"
        id="settings-panel-retention"
        role="tabpanel"
        aria-labelledby="settings-tab-retention"
        tabindex="0"
      >
        <DataRetentionPanel />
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
import ModuleTabs from '../common/ModuleTabs.vue';

const DepartmentManager = defineAsyncComponent(() => import('./DepartmentManager.vue'));
const AccessGroupManager = defineAsyncComponent(() => import('./AccessGroupManager.vue'));
const UserManagement = defineAsyncComponent(() => import('./UserManagement.vue'));
const RolesAndPermissionsManager = defineAsyncComponent(() => import('./RolesAndPermissionsManager.vue'));
const SystemSettings = defineAsyncComponent(() => import('./SystemSettings.vue'));
const NotificationChannelsManager = defineAsyncComponent(() => import('./NotificationChannelsManager.vue'));
const DataRetentionPanel = defineAsyncComponent(() => import('./DataRetentionPanel.vue'));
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
  { id: 'retention', label: 'Data Retention & Privacy', icon: '🔒', check: () => authStore.isAdmin || authStore.hasPermission('settings.view') || authStore.hasPermission('settings.manage') },
  { id: 'audit', label: 'Audit Trail', icon: '📋', check: () => authStore.isAdmin || authStore.hasPermission('settings.view') || authStore.hasPermission('settings.manage') },
];

const tabs = computed(() => allTabs.filter((t) => t.check()));

watch(tabs, (visible) => {
  if (visible.length > 0 && !visible.some((t) => t.id === activeTab.value)) {
    activeTab.value = visible[0].id;
  }
}, { immediate: true });
</script>
