<template>
  <div>
    <div class="filters">
      <input v-model="search" class="search-input" type="search" placeholder="Search by name or email…" />
      <select v-model="statusFilter" class="status-select">
        <option value="">All statuses</option>
        <option value="2">Active</option>
        <option value="1">Pending</option>
        <option value="3">Deactivated</option>
        <option value="4">Rejected</option>
      </select>
    </div>

    <div v-if="loading" style="color:#6b7280;padding:1rem 0;">Loading…</div>

    <div v-else-if="filtered.length === 0" style="color:#6b7280;padding:1rem 0;">No users found.</div>

    <table v-else class="users-table">
      <thead>
        <tr>
          <th>User</th>
          <th>Status</th>
          <th>Last seen</th>
          <th>Joined</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="user in filtered" :key="user.id">
          <td>
            <div class="user-cell">
              <div class="user-avatar">{{ initials(user.name) }}</div>
              <div>
                <div class="user-name">{{ user.name }}</div>
                <div class="user-email">{{ user.email }}</div>
              </div>
            </div>
          </td>
          <td><span :class="['status-badge', 'status-' + user.status]">{{ statusLabel(user.status) }}</span></td>
          <td class="muted">{{ user.last_seen_at ? formatDate(user.last_seen_at) : '—' }}</td>
          <td class="muted">{{ formatDate(user.created_at) }}</td>
          <td>
            <button v-if="user.status === 2" class="action-btn danger" :disabled="busy[user.id]"
              @click="handleDeactivate(user.id)">
              {{ busy[user.id] ? '…' : 'Deactivate' }}
            </button>
            <button v-else-if="user.status === 3" class="action-btn" :disabled="busy[user.id]"
              @click="handleActivate(user.id)">
              {{ busy[user.id] ? '…' : 'Reactivate' }}
            </button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAdminStore } from '../stores/admin'

const adminStore = useAdminStore()
const loading = ref(true)
const search = ref('')
const statusFilter = ref('')
const busy = ref({})

onMounted(async () => {
  await adminStore.loadUsers()
  loading.value = false
})

const filtered = computed(() => {
  const q = search.value.toLowerCase()
  return adminStore.allUsers.filter(u => {
    const matchSearch = !q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q)
    const matchStatus = !statusFilter.value || String(u.status) === statusFilter.value
    return matchSearch && matchStatus
  })
})

async function handleDeactivate(id) {
  if (!confirm('Deactivate this user? They will be logged out immediately.')) return
  busy.value[id] = true
  await adminStore.deactivate(id)
  delete busy.value[id]
}

async function handleActivate(id) {
  busy.value[id] = true
  await adminStore.activate(id)
  delete busy.value[id]
}

function initials(name) {
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
}

function formatDate(iso) {
  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}

const STATUS_LABELS = { 1: 'Pending', 2: 'Active', 3: 'Deactivated', 4: 'Rejected' }
function statusLabel(s) { return STATUS_LABELS[s] ?? 'Unknown' }
</script>

<style scoped>
.filters { display: flex; gap: 0.75rem; margin-bottom: 1rem; flex-wrap: wrap; }

.search-input, .status-select {
  padding: 0.4rem 0.625rem;
  border: 1px solid #d1d5db;
  border-radius: 0.375rem;
  font-size: 0.875rem;
}
.search-input { flex: 1; min-width: 160px; }

.users-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
.users-table th { text-align: left; padding: 0.5rem 0.75rem; border-bottom: 2px solid #e5e7eb; color: #6b7280; font-weight: 600; white-space: nowrap; }
.users-table td { padding: 0.625rem 0.75rem; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.users-table td.muted { white-space: nowrap; }

.user-cell { display: flex; align-items: center; gap: 0.625rem; }
.user-avatar {
  width: 2rem; height: 2rem; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 0.75rem; font-weight: 700;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.user-name  { font-weight: 500; }
.user-email { color: #9ca3af; font-size: 0.75rem; }
.muted      { color: #9ca3af; }

.status-badge { padding: 0.125rem 0.5rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; }
.status-1 { background:#fef9c3; color:#854d0e; }
.status-2 { background:#dcfce7; color:#15803d; }
.status-3 { background:#fee2e2; color:#b91c1c; }
.status-4 { background:#f3f4f6; color:#6b7280; }

.action-btn { padding: 0.25rem 0.625rem; border: 1px solid #d1d5db; border-radius: 0.25rem; background: white; font-size: 0.8125rem; cursor: pointer; }
.action-btn.danger { border-color: #fca5a5; color: #b91c1c; }
.action-btn:disabled { opacity: 0.6; cursor: not-allowed; }
</style>
