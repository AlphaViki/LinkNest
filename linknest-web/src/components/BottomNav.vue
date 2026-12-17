<template>
  <nav class="bottom-nav" aria-label="Main">
    <button
      v-for="tab in tabs" :key="tab.id" type="button" class="nav-tab"
      :aria-current="active === tab.id ? 'page' : undefined"
      @click="$emit('navigate', tab.id)"
    >
      <span class="nav-icon">
        <AppIcon :name="tab.icon" :size="22" />
        <span v-if="tab.count > 0" class="count-badge nav-badge">{{ tab.count > 99 ? '99+' : tab.count }}</span>
      </span>
      {{ tab.label }}
    </button>
  </nav>
</template>

<script setup>
import { computed } from 'vue'
import { useChatStore }     from '../stores/chat'
import { useRequestsStore } from '../stores/requests'
import AppIcon from './ui/AppIcon.vue'

defineProps({ active: { type: String, default: 'chats' } })
defineEmits(['navigate'])

const chatStore     = useChatStore()
const requestsStore = useRequestsStore()

const tabs = computed(() => [
  { id: 'chats',    label: 'Chats',    icon: 'chat',  count: chatStore.unreadTotal },
  { id: 'requests', label: 'Requests', icon: 'users', count: requestsStore.pendingIncomingCount },
  { id: 'invite',   label: 'Invite',   icon: 'mail',  count: 0 },
  { id: 'profile',  label: 'Profile',  icon: 'user',  count: 0 },
])
</script>

<style scoped>
.bottom-nav {
  display: flex; flex-shrink: 0; padding-bottom: var(--safe-bottom);
  background: var(--surface); border-top: 1px solid var(--border);
}
.nav-tab {
  flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.125rem;
  min-height: 3.5rem; color: var(--text-muted); font-size: var(--text-xs); font-weight: 500;
}
.nav-tab[aria-current] { color: var(--brand); font-weight: 700; }
.nav-tab:focus-visible { outline-offset: -3px; }
.nav-icon { position: relative; display: flex; }
.nav-badge { position: absolute; top: -0.5rem; left: 0.875rem; box-shadow: 0 0 0 2px var(--surface); }

@media (min-width: 768px) { .bottom-nav { display: none; } }
</style>
