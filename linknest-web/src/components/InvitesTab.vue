<template>
  <div>
    <div class="invites-header">
      <h3 class="invites-title">Invites</h3>
      <button class="invite-btn" @click="showInviteModal = true">+ Invite User</button>
    </div>

    <div v-if="loading" style="color:#6b7280;padding:1rem 0;">Loading…</div>

    <div v-else-if="adminStore.allInvites.length === 0" style="color:#6b7280;padding:1rem 0;">
      No invites sent yet.
    </div>

    <table v-else class="invites-table">
      <thead>
        <tr>
          <th>Inviter</th>
          <th>Invited email</th>
          <th>Status</th>
          <th>Sent</th>
          <th>Expires</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="invite in adminStore.allInvites" :key="invite.id" :class="{ expired: invite.status === 'expired' }">
          <td>{{ invite.inviter?.name ?? '—' }}</td>
          <td>{{ invite.email }}</td>
          <td><span :class="['status-badge', 'status-' + invite.status]">{{ invite.status }}</span></td>
          <td class="muted">{{ formatDate(invite.created_at) }}</td>
          <td class="muted">{{ formatDate(invite.expires_at) }}</td>
        </tr>
      </tbody>
    </table>

    <InviteModal v-if="showInviteModal" @close="onModalClose" />
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useAdminStore } from '../stores/admin'
import InviteModal from './InviteModal.vue'

const adminStore = useAdminStore()
const loading = ref(true)
const showInviteModal = ref(false)

onMounted(async () => {
  await adminStore.loadInvites()
  loading.value = false
})

async function onModalClose() {
  showInviteModal.value = false
  await adminStore.loadInvites()
}

function formatDate(iso) {
  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<style scoped>
.invites-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}
.invites-title { margin: 0; font-size: 1.0625rem; color: #111827; }

.invite-btn {
  background: #0C447C;
  color: white;
  border: none;
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
  white-space: nowrap;
}
.invite-btn:hover { background: #0a386a; }

.invites-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
.invites-table th { text-align: left; padding: 0.5rem 0.75rem; border-bottom: 2px solid #e5e7eb; color: #6b7280; font-weight: 600; white-space: nowrap; }
.invites-table td { padding: 0.625rem 0.75rem; border-bottom: 1px solid #f3f4f6; }
.invites-table td.muted { white-space: nowrap; }

.expired td { color: #9ca3af; }

.muted { color: #9ca3af; }

.status-badge { padding: 0.125rem 0.5rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; }
.status-pending  { background: #fef9c3; color: #854d0e; }
.status-used     { background: #dcfce7; color: #15803d; }
.status-expired  { background: #f3f4f6; color: #6b7280; }
</style>
