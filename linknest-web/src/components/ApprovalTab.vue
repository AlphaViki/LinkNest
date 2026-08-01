<template>
  <div>
    <div v-if="loading" style="color:#6b7280;padding:1rem 0;">Loading…</div>

    <div v-else-if="adminStore.pendingUsers.length === 0" class="empty-state">
      No pending approvals.
    </div>

    <div v-else class="user-cards">
      <div v-for="user in adminStore.pendingUsers" :key="user.id" class="user-card">
        <div class="user-card-avatar">{{ initials(user.name) }}</div>
        <div class="user-card-info">
          <div class="user-card-name">{{ user.name }}</div>
          <div class="user-card-email">{{ user.email }}</div>
          <div class="user-card-meta">
            Registered {{ formatDate(user.created_at) }}
            <span v-if="user.inviter"> · Invited by {{ user.inviter.name }}</span>
          </div>
        </div>
        <div class="user-card-actions">
          <button class="btn btn-approve" :disabled="busy[user.id]" @click="handleApprove(user.id)">
            {{ busy[user.id] === 'approve' ? '…' : 'Approve' }}
          </button>
          <button class="btn btn-reject" :disabled="busy[user.id]" @click="handleReject(user.id)">
            {{ busy[user.id] === 'reject' ? '…' : 'Reject' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useAdminStore } from '../stores/admin'

const adminStore = useAdminStore()
const loading = ref(true)
const busy = ref({})

onMounted(async () => {
  await adminStore.loadPending()
  adminStore.subscribeToNotifications()
  loading.value = false
})

async function handleApprove(id) {
  busy.value[id] = 'approve'
  await adminStore.approve(id)
  delete busy.value[id]
}

async function handleReject(id) {
  if (!confirm('Reject this user? This cannot be undone.')) return
  busy.value[id] = 'reject'
  await adminStore.reject(id)
  delete busy.value[id]
}

function initials(name) {
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
}

function formatDate(iso) {
  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<style scoped>
.empty-state { color: #6b7280; padding: 2rem 0; }

.user-cards { display: flex; flex-direction: column; gap: 0.75rem; }

.user-card {
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  padding: 1rem;
  display: flex;
  align-items: center;
  gap: 1rem;
}

.user-card-avatar {
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 50%;
  background: #dbeafe;
  color: #1d4ed8;
  font-weight: 700;
  font-size: 0.875rem;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.user-card-info { flex: 1; min-width: 0; }
.user-card-name  { font-weight: 600; }
.user-card-email { color: #6b7280; font-size: 0.875rem; }
.user-card-meta  { color: #9ca3af; font-size: 0.75rem; margin-top: 0.125rem; }

.user-card-actions { display: flex; gap: 0.5rem; flex-shrink: 0; }

.btn { padding: 0.375rem 0.75rem; border: none; border-radius: 0.375rem; font-size: 0.875rem; font-weight: 500; cursor: pointer; }
.btn:disabled { opacity: 0.6; cursor: not-allowed; }
.btn-approve { background: #dcfce7; color: #15803d; }
.btn-approve:hover:not(:disabled) { background: #bbf7d0; }
.btn-reject  { background: #fee2e2; color: #b91c1c; }
.btn-reject:hover:not(:disabled)  { background: #fecaca; }
</style>
