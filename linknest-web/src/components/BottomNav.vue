<template>
  <nav class="bottom-nav">
    <button class="nav-tab" :class="{ active: active === 'chats' }" @click="$emit('navigate', 'chats')">
      <span class="nav-icon">
        💬
        <span v-if="notifStore.totalUnread > 0" class="nav-badge">{{ cap(notifStore.totalUnread) }}</span>
      </span>
      <span class="nav-label">Chats</span>
    </button>

    <button class="nav-tab" :class="{ active: active === 'requests' }" @click="$emit('navigate', 'requests')">
      <span class="nav-icon">
        👥
        <span v-if="requestsStore.pendingIncomingCount > 0" class="nav-badge">{{ cap(requestsStore.pendingIncomingCount) }}</span>
      </span>
      <span class="nav-label">Requests</span>
    </button>

    <button class="nav-tab" :class="{ active: active === 'invite' }" @click="$emit('navigate', 'invite')">
      <span class="nav-icon">✉️</span>
      <span class="nav-label">Invite</span>
    </button>
  </nav>
</template>

<script setup>
import { useNotificationsStore } from '../stores/notifications'
import { useRequestsStore }      from '../stores/requests'

defineProps({ active: { type: String, default: 'chats' } })
defineEmits(['navigate'])

const notifStore    = useNotificationsStore()
const requestsStore = useRequestsStore()

const cap = n => (n > 99 ? '99+' : n)
</script>

<style scoped>
.bottom-nav {
  display: none;
}

@media (max-width: 767px) {
  .bottom-nav {
    display: flex;
    position: fixed; bottom: 0; left: 0; right: 0; z-index: 400;
    background: white; border-top: 1px solid #e5e7eb;
    height: 3.5rem;
    padding-bottom: env(safe-area-inset-bottom, 0);
  }
}

.nav-tab {
  flex: 1; display: flex; flex-direction: column;
  align-items: center; justify-content: center; gap: 0.125rem;
  background: none; border: none; cursor: pointer;
  color: #9ca3af; padding: 0.375rem 0;
  transition: color 0.15s;
}
.nav-tab.active { color: #0C447C; }

.nav-icon { position: relative; font-size: 1.25rem; line-height: 1; }
.nav-label { font-size: 0.6875rem; font-weight: 500; }

.nav-badge {
  position: absolute; top: -0.375rem; right: -0.625rem;
  background: #ef4444; color: white;
  font-size: 0.5625rem; font-weight: 700;
  min-width: 1rem; height: 1rem; padding: 0 0.25rem;
  border-radius: 9999px;
  display: flex; align-items: center; justify-content: center;
}
</style>
