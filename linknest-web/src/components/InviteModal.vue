<template>
  <BaseModal title="Invite a friend" @close="$emit('close')">
    <form class="field" @submit.prevent="handleSend">
      <label for="invite-email" class="field-label">Email address</label>
      <div class="send-row">
        <input id="invite-email" v-model="email" type="email" required class="input" placeholder="friend@example.com" autocomplete="off" />
        <button type="submit" class="btn" :disabled="sending || !email">{{ sending ? 'Sending…' : 'Send' }}</button>
      </div>
      <div role="status">
        <p v-if="error" class="field-error">{{ error }}</p>
        <p v-if="success" class="field-success">{{ success }}</p>
      </div>
    </form>

    <h3 class="sent-title">Sent invites</h3>
    <p v-if="loadingInvites" class="muted">Loading…</p>
    <p v-else-if="loadError" class="field-error">Couldn't load your invites.</p>
    <p v-else-if="sentInvites.length === 0" class="muted">No invites sent yet.</p>
    <ul v-else class="invites">
      <li v-for="inv in sentInvites" :key="inv.id">
        <div class="who">
          <div class="email">{{ inv.email }}</div>
          <div class="muted">Sent {{ formatDate(inv.created_at) }}</div>
        </div>
        <span class="status-badge" :class="STATUS_CLASS[inv.status]">{{ inv.status }}</span>
        <button v-if="inv.status === 'pending'" type="button" class="btn btn-danger-quiet" :disabled="cancelling[inv.id]" :aria-label="`Cancel invite to ${inv.email}`" @click="handleCancel(inv.id)">
          Cancel
        </button>
      </li>
    </ul>
  </BaseModal>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '../utils/api'
import { formatDate } from '../utils/format'
import { useToastStore } from '../stores/toast'
import BaseModal from './ui/BaseModal.vue'

defineEmits(['close'])

const STATUS_CLASS = { pending: 'is-warning', used: 'is-success' }
const toastStore = useToastStore()

const email   = ref('')
const error   = ref('')
const success = ref('')
const sending = ref(false)

const sentInvites    = ref([])
const loadingInvites = ref(true)
const loadError      = ref(false)
const cancelling     = ref({})

onMounted(loadInvites)

async function loadInvites() {
  loadError.value = false
  try {
    const res = await api.get('/api/invites')
    if (res.data.success) sentInvites.value = res.data.data
  } catch {
    loadError.value = true
  } finally {
    loadingInvites.value = false
  }
}

async function handleSend() {
  error.value   = ''
  success.value = ''
  sending.value = true
  try {
    const res = await api.post('/api/invites', { email: email.value })
    if (res.data.success) {
      success.value = `Invite sent to ${email.value}. The link expires in 48 hours.`
      email.value   = ''
      await loadInvites()
    } else {
      error.value = res.data.message || 'Failed to send invite.'
    }
  } catch (e) {
    error.value = e.response?.data?.message || 'Could not send the invite. Please try again.'
  } finally {
    sending.value = false
  }
}

async function handleCancel(id) {
  cancelling.value[id] = true
  try {
    await api.delete(`/api/invites/${id}`)
    sentInvites.value = sentInvites.value.map(i =>
      i.id === id ? { ...i, status: 'expired' } : i
    )
  } catch (e) {
    toastStore.error(e.response?.data?.message ?? 'Could not cancel the invite.')
  } finally {
    delete cancelling.value[id]
  }
}
</script>

<style scoped>
.send-row { display: flex; gap: var(--sp-2); }
.sent-title { margin-top: var(--sp-5); padding-top: var(--sp-4); border-top: 1px solid var(--border); font-size: var(--text-base); }
.invites { list-style: none; }
.invites li { display: flex; align-items: center; gap: var(--sp-2); min-height: 3.5rem; border-bottom: 1px solid var(--border); }
.invites li:last-child { border-bottom: 0; }
.who { flex: 1; min-width: 0; }
.email { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.muted { font-size: var(--text-sm); color: var(--text-muted); }
.invites .btn { padding: 0 var(--sp-3); font-size: var(--text-sm); }
</style>
