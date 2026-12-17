<template>
  <p v-if="loading" class="state" role="status"><span class="spinner" aria-hidden="true" /> Loading approvals…</p>
  <EmptyState v-else-if="loadError" icon="alert" title="Couldn't load approvals"><button type="button" class="btn btn-secondary" @click="load">Try again</button></EmptyState>
  <EmptyState v-else-if="adminStore.pendingUsers.length === 0" icon="check" title="Nothing to approve" text="New sign-ups will appear here." />

  <ul v-else class="people">
    <li v-for="user in adminStore.pendingUsers" :key="user.id" class="card person">
      <UserAvatar :name="user.name" :src="user.avatar_url" />
      <div class="info">
        <div class="name">{{ user.name }}</div>
        <div class="sub">{{ user.email }}</div>
        <div class="sub">Registered {{ formatDate(user.created_at) }}<template v-if="user.inviter">, invited by {{ user.inviter.name }}</template></div>
      </div>
      <div class="actions">
        <button type="button" class="btn" :disabled="!!busy[user.id]" :aria-label="`Approve ${user.name}`" @click="act(user, 'approve')">{{ busy[user.id] === 'approve' ? 'Approving…' : 'Approve' }}</button>
        <button type="button" class="btn btn-danger-quiet" :disabled="!!busy[user.id]" :aria-label="`Reject ${user.name}`" @click="handleReject(user)">{{ busy[user.id] === 'reject' ? 'Rejecting…' : 'Reject' }}</button>
      </div>
    </li>
  </ul>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useAdminStore } from '../stores/admin'
import { useToastStore } from '../stores/toast'
import { confirmAction } from '../composables/useConfirm'
import { formatDate } from '../utils/format'
import EmptyState from './ui/EmptyState.vue'
import UserAvatar from './ui/UserAvatar.vue'

const adminStore = useAdminStore()
const toastStore = useToastStore()
const loading   = ref(true)
const loadError = ref(false)
const busy      = ref({})

async function load() {
  loading.value   = true
  loadError.value = false
  try { await adminStore.loadPending() }
  catch { loadError.value = true }
  finally { loading.value = false }
}

onMounted(() => {
  load()
  adminStore.subscribeToNotifications()
})

async function act(user, action) {
  busy.value[user.id] = action
  try {
    const res = await adminStore[action](user.id)
    if (!res.success) throw new Error(res.message)
    toastStore.success(`${user.name} ${action === 'approve' ? 'approved' : 'rejected'}.`)
  } catch (err) {
    toastStore.error(err.response?.data?.message ?? `Could not ${action} ${user.name}. Please try again.`)
  } finally {
    delete busy.value[user.id]
  }
}

async function handleReject(user) {
  const ok = await confirmAction({ title: `Reject ${user.name}?`, message: "They won't be able to sign in. This can't be undone.", confirmText: 'Reject', danger: true })
  if (ok) await act(user, 'reject')
}
</script>

<style scoped>
.state { display: flex; align-items: center; gap: var(--sp-2); color: var(--text-muted); }
.people { display: grid; gap: var(--sp-3); list-style: none; }
.person { display: flex; flex-wrap: wrap; align-items: center; gap: var(--sp-3); padding: var(--sp-4); }
.info { flex: 1 1 12rem; min-width: 0; overflow-wrap: anywhere; }
.name { font-weight: 600; }
.sub { font-size: var(--text-sm); color: var(--text-muted); }
.actions { display: flex; gap: var(--sp-2); }
@media (max-width: 599px) { .actions { width: 100%; } .actions .btn { flex: 1; } }
</style>
