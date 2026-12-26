<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Roles &amp; Permission Matrix</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Define RBAC roles and fine-grained domain permissions across security, HRIS, and payroll.</p>
            </div>
            <button
                type="button"
                @click="openModal(null)"
                class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5"
            >
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>New Role</span>
            </button>
        </div>

        <!-- Roles List -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th scope="col" class="py-3 px-4">Role</th>
                            <th scope="col" class="py-3 px-4">Slug</th>
                            <th scope="col" class="py-3 px-4">Description</th>
                            <th scope="col" class="py-3 px-4">Permissions</th>
                            <th scope="col" class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template v-if="loading">
                            <tr v-for="i in 5" :key="`skel-role-${i}`" class="animate-pulse motion-reduce:animate-none">
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-32"></div></td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-48"></div></td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-20"></div></td>
                                <td class="py-3.5 px-4 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24 ml-auto"></div></td>
                            </tr>
                        </template>
                        <tr v-else-if="roles.length === 0">
                            <td colspan="5" class="py-12 text-center text-slate-500 dark:text-slate-400">No roles found.</td>
                        </tr>
                        <tr v-else v-for="role in roles" :key="role.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
                            <td class="py-3 px-4 font-bold text-slate-900 dark:text-slate-100">
                                <div class="flex items-center gap-2">
                                    <span>{{ role.name }}</span>
                                    <span v-if="role.is_system" class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                        System
                                    </span>
                                </div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600 dark:text-slate-300">{{ role.slug }}</td>
                            <td class="py-3 px-4 text-slate-500 dark:text-slate-400">{{ role.description || '--' }}</td>
                            <td class="py-3 px-4">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                                    {{ role.permissions?.length || 0 }} permissions
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    :aria-label="`Edit permissions for ${role.name}`"
                                    @click="openModal(role)"
                                    class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium border border-slate-200 dark:border-slate-700 rounded shadow-xs cursor-pointer"
                                >
                                    Edit Permissions
                                </button>
                                <button
                                    v-if="!role.is_system"
                                    type="button"
                                    :aria-label="`Delete role ${role.name}`"
                                    @click="deleteRole(role)"
                                    class="px-2.5 py-1 text-[11px] bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 font-semibold border border-rose-200 dark:border-rose-500/30 rounded shadow-xs cursor-pointer"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Role Create/Edit Modal -->
        <div
            v-if="showModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="role-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
            @keydown.escape="showModal = false"
            @click.self="showModal = false"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-3xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between">
                    <h3 id="role-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                        {{ editingRole ? `Edit Role: ${editingRole.name}` : 'Create Custom Role' }}
                    </h3>
                    <button type="button" @click="showModal = false" aria-label="Close role modal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <form @submit.prevent="saveRole" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="role-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Role Name *</label>
                            <input id="role-name" v-model="roleForm.name" type="text" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="role-slug" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Slug</label>
                            <input
                                id="role-slug"
                                v-model="roleForm.slug"
                                type="text"
                                :disabled="Boolean(editingRole?.is_system)"
                                placeholder="auto-generated-from-name"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 disabled:opacity-50"
                            />
                        </div>
                    </div>

                    <div>
                        <label for="role-desc" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Description</label>
                        <input id="role-desc" v-model="roleForm.description" type="text" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                    </div>

                    <!-- Grouped Permissions Matrix -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-200">Permissions Catalog ({{ roleForm.permissions.length }} selected)</span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <fieldset
                                v-for="(perms, groupName) in permissionGroups"
                                :key="groupName"
                                class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 space-y-2"
                            >
                                <legend class="px-1.5 text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                                    {{ groupName || 'General' }}
                                </legend>
                                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-1.5 -mt-1">
                                    <span class="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                        {{ perms.filter(p => roleForm.permissions.includes(p.id)).length }} / {{ perms.length }} selected
                                    </span>
                                    <button
                                        type="button"
                                        :aria-label="`${isGroupAllSelected(perms) ? 'Clear' : 'Select all'} ${groupName || 'General'} permissions`"
                                        @click="toggleGroup(perms)"
                                        class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                                    >
                                        {{ isGroupAllSelected(perms) ? 'Clear' : 'Select All' }}
                                    </button>
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        v-for="p in perms"
                                        :key="p.id"
                                        class="flex items-start gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer"
                                    >
                                        <input
                                            type="checkbox"
                                            :value="p.id"
                                            v-model="roleForm.permissions"
                                            class="mt-0.5 rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                                        />
                                        <span>
                                            <span class="font-medium text-slate-800 dark:text-slate-200">{{ p.name || p.slug }}</span>
                                            <span class="block text-[10px] font-mono text-slate-400 dark:text-slate-500">{{ p.slug }}</span>
                                        </span>
                                    </label>
                                </div>
                            </fieldset>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                        <button type="button" @click="showModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" :disabled="saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer disabled:opacity-50">
                            {{ saving ? 'Saving...' : 'Save Role' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import apiClient from '../../api/client';
import notify from '../../utils/notify';

const roles = ref([]);
const permissionGroups = ref({});
const loading = ref(false);
const saving = ref(false);
const showModal = ref(false);
const editingRole = ref(null);

const roleForm = ref({
    name: '',
    slug: '',
    description: '',
    permissions: [],
});

const fetchData = async () => {
    loading.value = true;
    try {
        const [rolesRes, permsRes] = await Promise.all([
            apiClient.get('/roles'),
            apiClient.get('/permissions'),
        ]);
        roles.value = rolesRes.data?.data || rolesRes.data || [];
        permissionGroups.value = permsRes.data?.data || permsRes.data || {};
    } catch (err) {
        notify.error('Load Error', err.response?.data?.message || 'Failed to load roles and permissions.');
    } finally {
        loading.value = false;
    }
};

const openModal = (role) => {
    if (role) {
        editingRole.value = role;
        roleForm.value = {
            name: role.name,
            slug: role.slug,
            description: role.description || '',
            permissions: (role.permissions || []).map(p => p.id),
        };
    } else {
        editingRole.value = null;
        roleForm.value = {
            name: '',
            slug: '',
            description: '',
            permissions: [],
        };
    }
    showModal.value = true;
};

const isGroupAllSelected = (perms) => {
    if (!Array.isArray(perms) || perms.length === 0) return false;
    return perms.every(p => roleForm.value.permissions.includes(p.id));
};

const toggleGroup = (perms) => {
    const ids = perms.map(p => p.id);
    if (isGroupAllSelected(perms)) {
        roleForm.value.permissions = roleForm.value.permissions.filter(id => !ids.includes(id));
    } else {
        const merged = new Set([...roleForm.value.permissions, ...ids]);
        roleForm.value.permissions = Array.from(merged);
    }
};

const saveRole = async () => {
    saving.value = true;
    try {
        const payload = {
            name: roleForm.value.name,
            description: roleForm.value.description || null,
            permissions: roleForm.value.permissions,
        };
        if (!editingRole.value?.is_system && roleForm.value.slug) {
            payload.slug = roleForm.value.slug;
        }

        if (editingRole.value) {
            await apiClient.put(`/roles/${editingRole.value.id}`, payload);
            notify.toast('Role permissions updated.');
        } else {
            await apiClient.post('/roles', payload);
            notify.toast('Custom role created.');
        }
        showModal.value = false;
        await fetchData();
    } catch (err) {
        notify.error('Save Failed', err.response?.data?.message || 'Unable to save role.');
    } finally {
        saving.value = false;
    }
};

const deleteRole = async (role) => {
    if (role.is_system) return;
    const confirmed = await notify.confirm(
        'Delete Role',
        `Delete custom role "${role.name}"? Users assigned this role will lose its permissions.`,
        'Delete Role',
        'Cancel',
        true
    );
    if (!confirmed) return;

    try {
        await apiClient.delete(`/roles/${role.id}`);
        notify.toast('Role deleted.');
        await fetchData();
    } catch (err) {
        notify.error('Delete Failed', err.response?.data?.message || 'Unable to delete role.');
    }
};

onMounted(fetchData);
</script>
