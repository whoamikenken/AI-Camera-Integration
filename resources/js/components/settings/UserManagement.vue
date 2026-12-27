<template>
    <div class="space-y-6">
        <!-- Header & Filters -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 p-4 rounded-xl shadow-xs">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">User Accounts &amp; Access Control</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Manage operator logins, role assignments, employee links, and active account status.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <input
                    v-model="filters.search"
                    @input="debouncedSearch"
                    type="search"
                    aria-label="Search users"
                    placeholder="Search name, email, phone..."
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 w-52"
                />
                <select
                    v-model="filters.role"
                    @change="fetchUsers(1)"
                    aria-label="Filter by role"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                >
                    <option value="">All Roles</option>
                    <option v-for="role in roles" :key="role.id" :value="role.slug">{{ role.name }}</option>
                </select>
                <select
                    v-model="filters.is_active"
                    @change="fetchUsers(1)"
                    aria-label="Filter by active status"
                    class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 font-medium cursor-pointer"
                >
                    <option value="">All Statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
                <button
                    v-if="canManageUsers"
                    type="button"
                    @click="openModal(null)"
                    class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs transition-colors cursor-pointer inline-flex items-center gap-1.5"
                >
                    <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>Add User</span>
                </button>
            </div>
        </div>

        <!-- Users Table -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 uppercase text-[11px] font-semibold border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th scope="col" class="py-3 px-4">User</th>
                            <th scope="col" class="py-3 px-4">Roles</th>
                            <th scope="col" class="py-3 px-4">Linked Employee</th>
                            <th scope="col" class="py-3 px-4">Organization</th>
                            <th scope="col" class="py-3 px-4">Status</th>
                            <th scope="col" class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template v-if="loading">
                            <tr v-for="i in 5" :key="`skel-user-${i}`" class="animate-pulse motion-reduce:animate-none">
                                <td class="py-3.5 px-4">
                                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-36 mb-1"></div>
                                    <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-44"></div>
                                </td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-28"></div></td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24"></div></td>
                                <td class="py-3.5 px-4"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-16"></div></td>
                                <td class="py-3.5 px-4 text-right"><div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-24 ml-auto"></div></td>
                            </tr>
                        </template>
                        <tr v-else-if="users.length === 0">
                            <td colspan="6" class="py-12 text-center text-slate-500 dark:text-slate-400">No users matched your search criteria.</td>
                        </tr>
                        <tr v-else v-for="u in users" :key="u.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                                    <span>{{ u.name }}</span>
                                    <span v-if="u.id === authStore.user?.id" class="px-1.5 py-0.5 text-[10px] rounded bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 font-semibold">You</span>
                                </div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">{{ u.email }}</div>
                                <div v-if="u.phone" class="text-[10px] text-slate-500 dark:text-slate-400">{{ u.phone }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="r in u.roles || []"
                                        :key="r.id || r.slug"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30"
                                    >
                                        {{ r.name || r.slug }}
                                    </span>
                                    <span v-if="!u.roles || u.roles.length === 0" class="text-slate-400 dark:text-slate-500 italic">No roles</span>
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                <span v-if="u.employee" class="text-slate-800 dark:text-slate-200 font-medium">
                                    {{ u.employee.first_name }} {{ u.employee.last_name || '' }}
                                    <span class="text-[10px] font-mono text-slate-400 dark:text-slate-500">({{ u.employee.employee_code }})</span>
                                </span>
                                <span v-else class="text-slate-400 dark:text-slate-500 italic">Unlinked</span>
                            </td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300">
                                {{ u.organization?.name || 'Global' }}
                            </td>
                            <td class="py-3 px-4">
                                <button
                                    v-if="canManageUsers"
                                    type="button"
                                    role="switch"
                                    :aria-checked="Boolean(u.is_active)"
                                    :aria-label="`Toggle active status for ${u.name}`"
                                    :disabled="u.id === authStore.user?.id"
                                    @click="toggleActive(u)"
                                    class="relative inline-flex h-5 w-9 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-50"
                                    :class="[
                                        u.is_active ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-700',
                                        u.id === authStore.user?.id ? 'cursor-not-allowed' : 'cursor-pointer'
                                    ]"
                                >
                                    <span
                                        class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow transition duration-200"
                                        :class="u.is_active ? 'translate-x-4' : 'translate-x-0'"
                                    />
                                </button>
                                <span
                                    v-else
                                    class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                    :class="u.is_active
                                        ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                                        : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30'"
                                >
                                    {{ u.is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                                <button
                                    v-if="canManageUsers"
                                    type="button"
                                    :aria-label="`Edit user ${u.name}`"
                                    @click="openModal(u)"
                                    class="px-2.5 py-1 text-[11px] bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium border border-slate-200 dark:border-slate-700 rounded shadow-xs cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    v-if="canManageUsers"
                                    type="button"
                                    :aria-label="`Delete user ${u.name}`"
                                    :disabled="u.id === authStore.user?.id"
                                    @click="deleteUser(u)"
                                    class="px-2.5 py-1 text-[11px] bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 disabled:opacity-40 text-rose-700 dark:text-rose-300 font-semibold border border-rose-200 dark:border-rose-500/30 rounded shadow-xs cursor-pointer disabled:cursor-not-allowed"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="pagination.last_page > 1" class="flex items-center justify-between px-4 py-3 border-t border-slate-100 dark:border-slate-800 text-xs text-slate-500 dark:text-slate-400">
                <span>Page {{ pagination.current_page }} of {{ pagination.last_page }} ({{ pagination.total }} users)</span>
                <div class="flex gap-2">
                    <button
                        type="button"
                        :disabled="pagination.current_page <= 1"
                        @click="fetchUsers(pagination.current_page - 1)"
                        class="px-2.5 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded disabled:opacity-50 cursor-pointer"
                    >
                        Previous
                    </button>
                    <button
                        type="button"
                        :disabled="pagination.current_page >= pagination.last_page"
                        @click="fetchUsers(pagination.current_page + 1)"
                        class="px-2.5 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded disabled:opacity-50 cursor-pointer"
                    >
                        Next
                    </button>
                </div>
            </div>
        </div>

        <!-- User Create/Edit Modal -->
        <div
            v-if="showModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="user-modal-title"
            tabindex="-1"
            class="fixed inset-0 z-50 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
            @keydown.escape="showModal = false"
            @click.self="showModal = false"
        >
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between">
                    <h3 id="user-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                        {{ editingUserId ? 'Edit User Account' : 'Create User Account' }}
                    </h3>
                    <button type="button" @click="showModal = false" aria-label="Close user modal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <form @submit.prevent="saveUser" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="user-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Full Name *</label>
                            <input id="user-name" v-model="userForm.name" type="text" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="user-email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Address *</label>
                            <input id="user-email" v-model="userForm.email" type="email" required class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="user-phone" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone</label>
                            <input id="user-phone" v-model="userForm.phone" type="text" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label for="user-password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ editingUserId ? 'New Password (optional)' : 'Password *' }}
                            </label>
                            <input
                                id="user-password"
                                v-model="userForm.password"
                                type="password"
                                :required="!editingUserId"
                                minlength="8"
                                :placeholder="editingUserId ? 'Leave blank to keep current' : 'Min 8 characters'"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div v-if="authStore.isSuperAdmin">
                            <label for="user-org" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Organization</label>
                            <select id="user-org" v-model="userForm.organization_id" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option :value="null">Global / Unassigned</option>
                                <option v-for="org in organizations" :key="org.id" :value="org.id">{{ org.name }} ({{ org.code }})</option>
                            </select>
                        </div>
                        <div>
                            <label for="user-emp" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Linked Employee Profile</label>
                            <select id="user-emp" v-model="userForm.employee_id" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-900 dark:text-slate-100">
                                <option :value="null">None (Unlinked)</option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                    {{ emp.first_name }} {{ emp.last_name || '' }} ({{ emp.employee_code }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Roles Multi-Select -->
                    <fieldset class="border border-slate-200 dark:border-slate-700 rounded-xl p-3 space-y-2">
                        <legend class="text-xs font-semibold text-slate-700 dark:text-slate-300 px-1">Assigned Roles</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <label
                                v-for="role in assignableRoles"
                                :key="role.id"
                                class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer"
                            >
                                <input
                                    type="checkbox"
                                    :value="role.id"
                                    v-model="userForm.roles"
                                    :disabled="isSelfSuperAdminLock(role)"
                                    class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                                />
                                <span>{{ role.name }}</span>
                            </label>
                        </div>
                    </fieldset>

                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input
                            type="checkbox"
                            v-model="userForm.is_active"
                            :disabled="editingUserId === authStore.user?.id"
                            class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500 h-3.5 w-3.5"
                        />
                        <span>Account is Active</span>
                    </label>

                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                        <button type="button" @click="showModal = false" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-medium rounded-lg cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" :disabled="saving" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-xs cursor-pointer disabled:opacity-50">
                            {{ saving ? 'Saving...' : (editingUserId ? 'Save Changes' : 'Create User') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import apiClient from '../../api/client';
import { useAuthStore } from '../../stores/authStore';
import notify from '../../utils/notify';

const authStore = useAuthStore();

const users = ref([]);
const roles = ref([]);
const employees = ref([]);
const organizations = ref([]);
const loading = ref(false);
const saving = ref(false);
const showModal = ref(false);
const editingUserId = ref(null);
let searchTimer = null;

const filters = ref({
    search: '',
    role: '',
    is_active: '',
});

const pagination = ref({
    current_page: 1,
    last_page: 1,
    total: 0,
});

const userForm = ref({
    name: '',
    email: '',
    phone: '',
    password: '',
    organization_id: null,
    employee_id: null,
    roles: [],
    is_active: true,
});

const canManageUsers = computed(() => authStore.hasPermission('users.manage'));
const assignableRoles = computed(() => {
    if (authStore.isSuperAdmin) return roles.value;
    return roles.value.filter(r => r.slug !== 'super-admin');
});

const isSelfSuperAdminLock = (role) => {
    return editingUserId.value === authStore.user?.id && role.slug === 'super-admin' && authStore.isSuperAdmin;
};

const fetchUsers = async (page = 1) => {
    loading.value = true;
    try {
        const params = { page, per_page: 15 };
        if (filters.value.search) params.search = filters.value.search;
        if (filters.value.role) params.role = filters.value.role;
        if (filters.value.is_active !== '') params.is_active = filters.value.is_active;

        const res = await apiClient.get('/users', { params });
        const payload = res.data;
        users.value = payload.data || [];
        pagination.value = {
            current_page: payload.current_page || 1,
            last_page: payload.last_page || 1,
            total: payload.total || users.value.length,
        };
    } catch (err) {
        notify.error('Users Load Error', err.response?.data?.message || 'Failed to load user accounts.');
    } finally {
        loading.value = false;
    }
};

const fetchLookups = async () => {
    const [rolesRes, empRes, orgRes] = await Promise.allSettled([
        apiClient.get('/roles'),
        apiClient.get('/employees', { params: { all: true } }),
        apiClient.get('/organizations'),
    ]);
    if (rolesRes.status === 'fulfilled') {
        roles.value = rolesRes.value.data?.data || rolesRes.value.data || [];
    }
    if (empRes.status === 'fulfilled') {
        employees.value = empRes.value.data?.data || empRes.value.data || [];
    }
    if (orgRes.status === 'fulfilled') {
        organizations.value = orgRes.value.data?.data || orgRes.value.data || [];
    }
};

const debouncedSearch = () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => fetchUsers(1), 250);
};

const openModal = (user) => {
    if (user) {
        editingUserId.value = user.id;
        userForm.value = {
            name: user.name,
            email: user.email,
            phone: user.phone || '',
            password: '',
            organization_id: user.organization_id || null,
            employee_id: user.employee?.id || null,
            roles: (user.roles || []).map(r => r.id),
            is_active: Boolean(user.is_active),
        };
    } else {
        editingUserId.value = null;
        userForm.value = {
            name: '',
            email: '',
            phone: '',
            password: '',
            organization_id: authStore.user?.organization_id || null,
            employee_id: null,
            roles: [],
            is_active: true,
        };
    }
    showModal.value = true;
};

const saveUser = async () => {
    saving.value = true;
    try {
        const payload = {
            name: userForm.value.name,
            email: userForm.value.email,
            phone: userForm.value.phone || null,
            organization_id: userForm.value.organization_id || null,
            employee_id: userForm.value.employee_id || null,
            roles: userForm.value.roles,
            is_active: userForm.value.is_active,
        };
        if (userForm.value.password) {
            payload.password = userForm.value.password;
        }

        if (editingUserId.value) {
            await apiClient.put(`/users/${editingUserId.value}`, payload);
            notify.toast('User account updated.');
        } else {
            await apiClient.post('/users', payload);
            notify.toast('User account created.');
        }
        showModal.value = false;
        await fetchUsers(pagination.value.current_page);
    } catch (err) {
        notify.error('Save Failed', err.response?.data?.message || 'Unable to save user account.');
    } finally {
        saving.value = false;
    }
};

const toggleActive = async (user) => {
    if (user.id === authStore.user?.id) return;
    const nextState = !user.is_active;
    try {
        await apiClient.put(`/users/${user.id}`, { is_active: nextState });
        user.is_active = nextState;
        notify.toast(`User ${nextState ? 'activated' : 'deactivated'}.`);
    } catch (err) {
        notify.error('Update Failed', err.response?.data?.message || 'Unable to change user status.');
    }
};

const deleteUser = async (user) => {
    if (user.id === authStore.user?.id) return;
    const confirmed = await notify.confirm(
        'Delete User Account',
        `Are you sure you want to delete "${user.name}" (${user.email})? Active API tokens and bot subscriptions will be revoked.`,
        'Delete User',
        'Cancel',
        true
    );
    if (!confirmed) return;

    try {
        await apiClient.delete(`/users/${user.id}`);
        notify.toast('User account deleted.');
        await fetchUsers(pagination.value.current_page);
    } catch (err) {
        notify.error('Delete Failed', err.response?.data?.message || 'Unable to delete user.');
    }
};

onMounted(() => {
    fetchLookups();
    fetchUsers(1);
});
</script>
