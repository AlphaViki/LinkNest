<template>
  <div class="req-card">
    <UserAvatar :name="req.user.name" :src="req.user.avatar_url" />
    <div class="info">
      <div class="name">{{ req.user.name }}</div>
      <div class="sub">Wants to chat</div>
    </div>
    <div class="actions">
      <button type="button" class="btn" :disabled="!!busy" :aria-label="`Accept ${req.user.name}`" @click="respond('accept')">Accept</button>
      <button type="button" class="btn btn-secondary" :disabled="!!busy" :aria-label="`Reject ${req.user.name}`" @click="respond('reject')">Reject</button>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRequestsStore } from '../stores/requests'
import { useToastStore } from '../stores/toast'
import UserAvatar from './ui/UserAvatar.vue'

const props = defineProps({ req: { type: Object, required: true } })
const store      = useRequestsStore()
const toastStore = useToastStore()
const busy       = ref('')

async function respond(action) {
  busy.value = action
  try {
    const res = await store[action](props.req.id)
    if (!res.success) throw new Error(res.message)
    if (action === 'accept') toastStore.success(`You can now chat with ${props.req.user.name}.`)
  } catch (err) {
    toastStore.error(err.response?.data?.message ?? 'Something went wrong. Please try again.')
  } finally {
    busy.value = ''
  }
}
</script>

<style scoped>
.req-card { display: flex; flex-wrap: wrap; align-items: center; gap: var(--sp-2) var(--sp-3); padding: var(--sp-2) var(--sp-4); }
.info { flex: 1 1 7rem; min-width: 0; }
.name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sub { font-size: var(--text-sm); color: var(--text-muted); }
.actions { display: flex; gap: var(--sp-2); }
.actions .btn { padding: 0 var(--sp-3); font-size: var(--text-sm); }
@media (pointer: fine) and (min-width: 768px) { .actions .btn { min-height: 2rem; } }
</style>
