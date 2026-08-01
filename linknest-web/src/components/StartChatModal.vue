<template>
  <div class="overlay" @click.self="$emit('close')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="start-chat-title">
      <div class="modal-header">
        <h3 id="start-chat-title">Start a conversation</h3>
        <button class="close-btn" aria-label="Close" @click="$emit('close')">✕</button>
      </div>
      <div class="modal-body">
        <input v-model="search" type="search" class="search-input" placeholder="Search people…" />
        <div v-if="loading" style="color:#9ca3af;font-size:0.875rem;padding:0.5rem 0;">Loading…</div>
        <div v-else-if="filtered.length === 0" style="color:#9ca3af;font-size:0.875rem;padding:0.5rem 0;">
          No available users.
        </div>
        <div v-else class="user-list">
          <button
            v-for="user in filtered"
            :key="user.id"
            class="user-row"
            :disabled="sent[user.id]"
            @click="handleRequest(user.id)"
          >
            <div class="avatar">{{ initials(user.name) }}</div>
            <span class="name">{{ user.name }}</span>
            <span v-if="sent[user.id]" class="sent-label">Request sent</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useUsersStore } from '../stores/users'
import { useRequestsStore } from '../stores/requests'

defineEmits(['close'])

const usersStore    = useUsersStore()
const requestsStore = useRequestsStore()

const search  = ref('')
const loading = ref(true)
const sent    = ref({})

onMounted(async () => {
  await usersStore.loadAvailable()
  loading.value = false
})

const filtered = computed(() => {
  const q = search.value.toLowerCase()
  return usersStore.availableUsers.filter(u => u.name.toLowerCase().includes(q))
})

async function handleRequest(userId) {
  sent.value[userId] = true
  await requestsStore.sendRequest(userId)
}

function initials(name) {
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
}
</script>

<style scoped>
.overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.4);
  display: flex; align-items: center; justify-content: center;
  z-index: 1000; padding: 1rem;
}
.modal {
  background: white; border-radius: 0.5rem;
  width: 100%; max-width: 380px; max-height: 80vh;
  display: flex; flex-direction: column;
  box-shadow: 0 20px 40px rgba(0,0,0,0.15);
}
.modal-header {
  display: flex; justify-content: space-between; align-items: center;
  padding: 1rem 1.25rem; border-bottom: 1px solid #e5e7eb;
}
.modal-header h3 { margin: 0; font-size: 1rem; }
.close-btn { background: none; border: none; font-size: 1rem; cursor: pointer; color: #6b7280; }
.modal-body { padding: 1rem 1.25rem; overflow-y: auto; flex: 1; }
.search-input {
  width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #d1d5db;
  border-radius: 0.375rem; font-size: 0.875rem; margin-bottom: 0.75rem;
}
.user-list { display: flex; flex-direction: column; gap: 0.25rem; }
.user-row {
  display: flex; align-items: center; gap: 0.625rem;
  padding: 0.5rem; border: none; background: none;
  border-radius: 0.375rem; cursor: pointer; text-align: left; width: 100%;
}
.user-row:hover:not(:disabled) { background: #f3f4f6; }
.user-row:disabled { opacity: 0.7; cursor: default; }
.avatar {
  width: 2.25rem; height: 2.25rem; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 0.75rem; font-weight: 700; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
}
.name { font-size: 0.9375rem; flex: 1; }
.sent-label { font-size: 0.75rem; color: #15803d; }
</style>
