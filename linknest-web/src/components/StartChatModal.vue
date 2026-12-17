<template>
  <BaseModal title="New conversation" @close="$emit('close')">
    <div class="search">
      <input v-model="search" type="search" class="input" placeholder="Search people" aria-label="Search people" />
    </div>
    <button type="button" class="row invite" @click="$emit('invite')">
      <span class="invite-icon"><AppIcon name="mail" /></span>
      <span class="name">Invite someone new by email</span>
    </button>

    <div v-if="loading" class="state" role="status"><span class="spinner" aria-hidden="true" /> Loading people…</div>
    <div v-else-if="loadError" class="notice notice-error">Couldn't load people. Close this and try again.</div>
    <p v-else-if="filtered.length === 0" class="state">
      {{ search.trim() ? 'No one matches that name.' : 'Everyone here is already connected with you.' }}
    </p>
    <ul v-else class="people">
      <li v-for="user in filtered" :key="user.id" class="row">
        <UserAvatar :name="user.name" :src="user.avatar_url" />
        <span class="name">{{ user.name }}</span>
        <span v-if="status[user.id] === 'sent'" class="sent"><AppIcon name="check" :size="16" /> Request sent</span>
        <button v-else type="button" class="btn btn-secondary" :disabled="!!status[user.id]" :aria-label="`Send chat request to ${user.name}`" @click="handleRequest(user)">
          {{ status[user.id] ? 'Sending…' : 'Request' }}
        </button>
      </li>
    </ul>
  </BaseModal>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useUsersStore } from '../stores/users'
import { useRequestsStore } from '../stores/requests'
import { useToastStore } from '../stores/toast'
import AppIcon    from './ui/AppIcon.vue'
import BaseModal  from './ui/BaseModal.vue'
import UserAvatar from './ui/UserAvatar.vue'

const emit = defineEmits(['close', 'invite'])

const usersStore    = useUsersStore()
const requestsStore = useRequestsStore()
const toastStore    = useToastStore()

const search    = ref('')
const loading   = ref(true)
const loadError = ref(false)
const status    = ref({}) // { [userId]: 'sending' | 'sent' }

onMounted(async () => {
  try { await usersStore.loadAvailable() }
  catch { loadError.value = true }
  finally { loading.value = false }
})

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return usersStore.availableUsers.filter(u => u.name.toLowerCase().includes(q))
})

async function handleRequest(user) {
  status.value[user.id] = 'sending'
  try {
    const res = await requestsStore.sendRequest(user.id)
    if (!res.success) throw new Error(res.message)
    if (res.data?.auto_accepted) {
      toastStore.success(`You can now chat with ${user.name}.`)
      emit('close')
      return
    }
    status.value[user.id] = 'sent'
  } catch (err) {
    delete status.value[user.id]
    toastStore.error(err.response?.data?.message ?? 'Could not send the request. Please try again.')
  }
}
</script>

<style scoped>
.search { margin-bottom: var(--sp-2); }
.people { list-style: none; }
.row { display: flex; align-items: center; gap: var(--sp-3); width: 100%; min-height: 3.5rem; text-align: left; }
.name { flex: 1; min-width: 0; overflow-wrap: anywhere; font-weight: 500; }
.invite { color: var(--brand); border-bottom: 1px solid var(--border); }
.invite-icon { display: grid; place-items: center; width: 2.5rem; height: 2.5rem; border-radius: 50%; background: var(--brand-soft); }
.state { display: flex; align-items: center; gap: var(--sp-2); padding: var(--sp-5) 0; color: var(--text-muted); }
.sent { display: inline-flex; align-items: center; gap: var(--sp-1); font-size: var(--text-sm); font-weight: 600; color: var(--success); }
</style>
