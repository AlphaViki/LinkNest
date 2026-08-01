<template>
  <div class="req-card">
    <div class="avatar">{{ initials(req.user.name) }}</div>
    <div class="info">
      <div class="name">{{ req.user.name }}</div>
      <div class="sub">wants to chat</div>
    </div>
    <div class="actions">
      <button class="btn accept" :disabled="busy" @click="handleAccept">{{ busy === 'accept' ? '…' : 'Accept' }}</button>
      <button class="btn reject" :disabled="busy" @click="handleReject">{{ busy === 'reject' ? '…' : 'Reject' }}</button>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRequestsStore } from '../stores/requests'

const props = defineProps({ req: { type: Object, required: true } })
const emit  = defineEmits(['accepted', 'rejected'])
const store = useRequestsStore()
const busy  = ref(false)

async function handleAccept() {
  busy.value = 'accept'
  await store.accept(props.req.id)
  emit('accepted')
  busy.value = false
}

async function handleReject() {
  busy.value = 'reject'
  await store.reject(props.req.id)
  emit('rejected')
  busy.value = false
}

function initials(name) {
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
}
</script>

<style scoped>
.req-card {
  display: flex; align-items: center; gap: 0.625rem;
  padding: 0.625rem 1rem;
  background: #fffbeb; border-bottom: 1px solid #fde68a;
}
.avatar {
  width: 2.25rem; height: 2.25rem; border-radius: 50%;
  background: #fde68a; color: #92400e;
  font-size: 0.75rem; font-weight: 700; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
}
.info  { flex: 1; min-width: 0; }
.name  { font-weight: 600; font-size: 0.875rem; }
.sub   { font-size: 0.75rem; color: #92400e; }
.actions { display: flex; gap: 0.375rem; flex-shrink: 0; }
.btn { padding: 0.25rem 0.625rem; border: none; border-radius: 0.25rem; font-size: 0.8125rem; font-weight: 500; cursor: pointer; }
.btn:disabled { opacity: 0.6; cursor: not-allowed; }
.accept { background: #dcfce7; color: #15803d; }
.reject { background: #fee2e2; color: #b91c1c; }
</style>
