<template>
  <div class="head">
    <h2>Invites</h2>
    <button type="button" class="btn" @click="showInviteModal = true"><AppIcon name="plus" :size="18" /> Invite user</button>
  </div>

  <p v-if="loading" class="state" role="status"><span class="spinner" aria-hidden="true" /> Loading invites…</p>
  <EmptyState v-else-if="loadError" icon="alert" title="Couldn't load invites"><button type="button" class="btn btn-secondary" @click="load">Try again</button></EmptyState>
  <EmptyState v-else-if="adminStore.allInvites.length === 0" icon="mail" title="No invites yet" text="Invite someone by email to get started." />

  <!-- Explicit roles keep table semantics when it becomes cards on phones -->
  <table v-else class="data-table" role="table" aria-label="Invites">
    <thead role="rowgroup">
      <tr role="row"><th role="columnheader">Invited email</th><th role="columnheader">Invited by</th><th role="columnheader">Status</th><th role="columnheader">Sent</th><th role="columnheader">Expires</th></tr>
    </thead>
    <tbody role="rowgroup">
      <tr v-for="invite in adminStore.allInvites" :key="invite.id" role="row">
        <td role="cell" class="cell-main email">{{ invite.email }}</td>
        <td role="cell" data-label="Invited by">{{ invite.inviter?.name ?? '—' }}</td>
        <td role="cell" data-label="Status"><span class="status-badge" :class="STATUS_CLASS[invite.status]">{{ invite.status }}</span></td>
        <td role="cell" data-label="Sent">{{ formatDate(invite.created_at) }}</td>
        <td role="cell" data-label="Expires">{{ formatDate(invite.expires_at) }}</td>
      </tr>
    </tbody>
  </table>

  <InviteModal v-if="showInviteModal" @close="onModalClose" />
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useAdminStore } from '../stores/admin'
import { formatDate } from '../utils/format'
import InviteModal from './InviteModal.vue'
import AppIcon    from './ui/AppIcon.vue'
import EmptyState from './ui/EmptyState.vue'

const STATUS_CLASS = { pending: 'is-warning', used: 'is-success' }

const adminStore = useAdminStore()
const loading         = ref(true)
const loadError       = ref(false)
const showInviteModal = ref(false)

async function load() {
  loadError.value = false
  try { await adminStore.loadInvites() }
  catch { loadError.value = true }
  finally { loading.value = false }
}
onMounted(load)

function onModalClose() {
  showInviteModal.value = false
  load()
}
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--sp-4); }
h2 { font-size: var(--text-lg); }
.state { display: flex; align-items: center; gap: var(--sp-2); color: var(--text-muted); }
.email { font-weight: 600; overflow-wrap: anywhere; }
</style>
