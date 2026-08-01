<template>
  <div class="modal-overlay" @click.self="$emit('close')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="invite-modal-title">
      <div class="modal-header">
        <h3 id="invite-modal-title">Invite a new user</h3>
        <button class="close-btn" aria-label="Close" @click="$emit('close')">✕</button>
      </div>

      <form @submit.prevent="handleSend" class="modal-body">
        <label for="invite-email" style="display:block;margin-bottom:0.375rem;font-size:0.875rem;font-weight:500;">
          Email address
        </label>
        <div style="display:flex;gap:0.5rem;">
          <input id="invite-email" v-model="email" type="email" required class="invite-input" placeholder="friend@example.com" />
          <button type="submit" class="send-btn" :disabled="sending || !email">
            {{ sending ? '…' : 'Send' }}
          </button>
        </div>
        <div v-if="error"   class="msg error">{{ error }}</div>
        <div v-if="success" class="msg ok">{{ success }}</div>
      </form>

      <div class="modal-body" style="border-top:1px solid #e5e7eb;">
        <div style="font-size:0.875rem;font-weight:600;margin-bottom:0.625rem;color:#374151;">Sent invites</div>

        <div v-if="loadingInvites" style="color:#9ca3af;font-size:0.875rem;">Loading…</div>
        <div v-else-if="sentInvites.length === 0" style="color:#9ca3af;font-size:0.875rem;">No invites sent yet.</div>

        <div v-else class="invite-list">
          <div v-for="inv in sentInvites" :key="inv.id" class="invite-row">
            <div>
              <div style="font-size:0.875rem;">{{ inv.email }}</div>
              <div style="font-size:0.75rem;color:#9ca3af;">Sent {{ formatDate(inv.created_at) }}</div>
            </div>
            <div style="display:flex;align-items:center;gap:0.5rem;">
              <span :class="['inv-badge', 'inv-' + inv.status]">{{ inv.status }}</span>
              <button v-if="inv.status === 'pending'" class="cancel-btn" :disabled="cancelling[inv.id]"
                @click="handleCancel(inv.id)">
                {{ cancelling[inv.id] ? '…' : 'Cancel' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '../utils/api'

defineEmits(['close'])

const email   = ref('')
const error   = ref('')
const success = ref('')
const sending = ref(false)

const sentInvites    = ref([])
const loadingInvites = ref(true)
const cancelling     = ref({})

onMounted(loadInvites)

async function loadInvites() {
  loadingInvites.value = true
  try {
    const res = await api.get('/api/invites')
    if (res.data.success) sentInvites.value = res.data.data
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
      success.value = `Invite sent to ${email.value}. Link expires in 48 hours.`
      email.value   = ''
      await loadInvites()
    } else {
      error.value = res.data.message || 'Failed to send invite.'
    }
  } catch (e) {
    error.value = e.response?.data?.message || 'An error occurred.'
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
  } finally {
    delete cancelling.value[id]
  }
}

function formatDate(iso) {
  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}
</script>

<style scoped>
.modal-overlay {
  position: fixed; inset: 0;
  background: rgba(0,0,0,0.4);
  display: flex; align-items: center; justify-content: center;
  z-index: 1000;
  padding: 1rem;
}

.modal {
  background: white;
  border-radius: 0.5rem;
  width: 100%; max-width: 460px;
  max-height: 90vh;
  overflow-y: auto;
  box-shadow: 0 20px 40px rgba(0,0,0,0.15);
}

.modal-header {
  display: flex; justify-content: space-between; align-items: center;
  padding: 1rem 1.25rem;
  border-bottom: 1px solid #e5e7eb;
}
.modal-header h3 { margin: 0; font-size: 1rem; }

.close-btn {
  background: none; border: none; font-size: 1rem; cursor: pointer;
  color: #6b7280; padding: 0.25rem;
}

.modal-body { padding: 1rem 1.25rem; }

.invite-input {
  flex: 1; padding: 0.5rem 0.625rem;
  border: 1px solid #d1d5db; border-radius: 0.375rem; font-size: 0.875rem;
}
.invite-input:focus { outline: none; border-color: #0C447C; }

.send-btn {
  padding: 0.5rem 1rem; background: #0C447C; color: white;
  border: none; border-radius: 0.375rem; font-size: 0.875rem;
  font-weight: 500; cursor: pointer; white-space: nowrap;
}
.send-btn:disabled { opacity: 0.6; cursor: not-allowed; }

.msg { margin-top: 0.625rem; font-size: 0.875rem; padding: 0.5rem 0.625rem; border-radius: 0.25rem; }
.ok    { background: #dcfce7; color: #15803d; }
.error { background: #fee2e2; color: #b91c1c; }

.invite-list { display: flex; flex-direction: column; gap: 0.5rem; }
.invite-row  { display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: 1px solid #f3f4f6; }

.inv-badge { padding: 0.125rem 0.5rem; border-radius: 9999px; font-size: 0.6875rem; font-weight: 600; }
.inv-pending  { background: #fef9c3; color: #854d0e; }
.inv-used     { background: #dcfce7; color: #15803d; }
.inv-expired  { background: #f3f4f6; color: #9ca3af; }

.cancel-btn {
  padding: 0.125rem 0.5rem; font-size: 0.75rem;
  border: 1px solid #fca5a5; color: #b91c1c;
  background: white; border-radius: 0.25rem; cursor: pointer;
}
.cancel-btn:disabled { opacity: 0.6; cursor: not-allowed; }
</style>
