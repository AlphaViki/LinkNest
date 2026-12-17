<template>
  <div class="filters">
    <input v-model="search" class="input" type="search" placeholder="Search by name or email" aria-label="Search users" />
    <select v-model="statusFilter" class="input" aria-label="Filter by status">
      <option value="">All statuses</option>
      <option v-for="id in [2, 1, 3, 4]" :key="id" :value="String(id)">{{ STATUS[id].label }}</option>
    </select>
  </div>

  <p v-if="loading" class="state" role="status"><span class="spinner" aria-hidden="true" /> Loading users…</p>
  <EmptyState v-else-if="loadError" icon="alert" title="Couldn't load users"><button type="button" class="btn btn-secondary" @click="load">Try again</button></EmptyState>
  <EmptyState v-else-if="filtered.length === 0" icon="search" title="No users match" text="Try a different name, email or status." />

  <!-- Explicit roles keep table semantics when it becomes cards on phones -->
  <table v-else class="data-table" role="table" aria-label="Users">
    <thead role="rowgroup">
      <tr role="row"><th role="columnheader">User</th><th role="columnheader">Status</th><th role="columnheader">Last seen</th><th role="columnheader">Joined</th><th role="columnheader"><span class="sr-only">Actions</span></th></tr>
    </thead>
    <tbody role="rowgroup">
      <tr v-for="user in filtered" :key="user.id" role="row">
        <td role="cell" class="cell-main">
          <div class="user">
            <UserAvatar :name="user.name" :src="user.avatar_url" size="sm" />
            <div class="who"><div class="name">{{ user.name }}</div><div class="email">{{ user.email }}</div></div>
          </div>
        </td>
        <td role="cell" data-label="Status"><span class="status-badge" :class="STATUS[user.status]?.class">{{ STATUS[user.status]?.label ?? 'Unknown' }}</span></td>
        <td role="cell" data-label="Last seen">{{ formatDate(user.last_seen_at) }}</td>
        <td role="cell" data-label="Joined">{{ formatDate(user.created_at) }}</td>
        <td role="cell" class="cell-action">
          <button v-if="user.status === 2" type="button" class="btn btn-danger-quiet" :disabled="busy[user.id]" :aria-label="`Deactivate ${user.name}`" @click="handleDeactivate(user)">Deactivate</button>
          <button v-else-if="user.status === 3" type="button" class="btn btn-secondary" :disabled="busy[user.id]" :aria-label="`Reactivate ${user.name}`" @click="act(user, 'activate')">Reactivate</button>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAdminStore } from '../stores/admin'
import { useToastStore } from '../stores/toast'
import { confirmAction } from '../composables/useConfirm'
import { formatDate } from '../utils/format'
import EmptyState from './ui/EmptyState.vue'
import UserAvatar from './ui/UserAvatar.vue'

const STATUS = {
  1: { label: 'Pending',     class: 'is-warning' },
  2: { label: 'Active',      class: 'is-success' },
  3: { label: 'Deactivated', class: 'is-danger' },
  4: { label: 'Rejected',    class: '' },
}

const adminStore = useAdminStore()
const toastStore = useToastStore()
const loading      = ref(true)
const loadError    = ref(false)
const search       = ref('')
const statusFilter = ref('')
const busy         = ref({})

async function load() {
  loading.value   = true
  loadError.value = false
  try { await adminStore.loadUsers() }
  catch { loadError.value = true }
  finally { loading.value = false }
}
onMounted(load)

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return adminStore.allUsers.filter(u => {
    const matchSearch = !q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q)
    const matchStatus = !statusFilter.value || String(u.status) === statusFilter.value
    return matchSearch && matchStatus
  })
})

async function act(user, action) {
  busy.value[user.id] = true
  try {
    const res = await adminStore[action](user.id)
    if (!res.success) throw new Error(res.message)
    toastStore.success(`${user.name} ${action === 'activate' ? 'reactivated' : 'deactivated'}.`)
  } catch (err) {
    toastStore.error(err.response?.data?.message ?? `Could not update ${user.name}. Please try again.`)
  } finally {
    delete busy.value[user.id]
  }
}

async function handleDeactivate(user) {
  const ok = await confirmAction({ title: `Deactivate ${user.name}?`, message: 'They will be logged out immediately. You can reactivate them later.', confirmText: 'Deactivate', danger: true })
  if (ok) await act(user, 'deactivate')
}
</script>

<style scoped>
.filters { display: flex; flex-wrap: wrap; gap: var(--sp-2); margin-bottom: var(--sp-4); }
.filters input { flex: 1 1 14rem; width: auto; }
.filters select { flex: 0 1 11rem; width: auto; }
@media (max-width: 479px) { .filters select { flex: 1 1 100%; } }
.state { display: flex; align-items: center; gap: var(--sp-2); color: var(--text-muted); }
.user { display: flex; align-items: center; gap: var(--sp-3); min-width: 0; }
.who { min-width: 0; overflow-wrap: anywhere; }
.name { font-weight: 600; }
.email { font-size: var(--text-sm); color: var(--text-muted); }
</style>
