<template>
  <div class="offline-region" role="status">
    <div v-if="message" class="offline-banner"><span class="dot" aria-hidden="true" />{{ message }}</div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useChatStore } from '../stores/chat'
import { useOnline } from '../composables/useOnline'

const authStore = useAuthStore()
const chatStore = useChatStore()
const online    = useOnline()

const message = computed(() => {
  if (!online.value) return "You're offline. Unsent messages stay in the chat for you to retry."
  if (authStore.isAuthenticated && chatStore.isOffline) return 'Reconnecting…'
  return ''
})
</script>

<style scoped>
/* In the page flow, so it never covers the header or Back button */
.offline-region { flex-shrink: 0; }
.offline-banner {
  display: flex; align-items: center; justify-content: center; gap: var(--sp-2);
  padding: var(--sp-2) var(--sp-4); background: var(--text); color: #fff;
  font-size: var(--text-sm); text-align: center;
}
.dot { width: 0.5rem; height: 0.5rem; flex-shrink: 0; border-radius: 50%; background: #f5b544; animation: pulse 1.5s ease-in-out infinite; }
</style>
