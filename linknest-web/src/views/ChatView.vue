<template>
  <div class="chat-layout" :class="{ 'has-chat': hasChat }">
    <div class="list-pane">
      <ConversationList class="list" :view="activeTab" @open="openChat" @invite="showInviteModal = true" />
      <!-- Phones only; the desktop list shows requests and invites inline -->
      <BottomNav :active="activeTab" @navigate="onNavigate" />
    </div>

    <main class="chat-pane">
      <ChatWindow v-if="hasChat" :key="chatStore.activeConversationId" :conv-id="chatStore.activeConversationId" @back="closeChat" />
      <EmptyState v-else title="Your conversations" text="Pick a chat from the list, or invite a friend to start a new one.">
        <button type="button" class="btn" @click="showInviteModal = true"><AppIcon name="mail" /> Invite a friend</button>
      </EmptyState>
    </main>

    <InviteModal v-if="showInviteModal" @close="showInviteModal = false" />
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useChatStore } from '../stores/chat'
import ConversationList from '../components/ConversationList.vue'
import ChatWindow       from '../components/ChatWindow.vue'
import InviteModal      from '../components/InviteModal.vue'
import BottomNav        from '../components/BottomNav.vue'
import EmptyState       from '../components/ui/EmptyState.vue'
import AppIcon          from '../components/ui/AppIcon.vue'

const chatStore = useChatStore()
const route     = useRoute()
const router    = useRouter()
const showInviteModal = ref(false)
const activeTab = ref('chats')

const hasChat = computed(() => chatStore.activeConversationId !== null)

function onNavigate(tab) {
  if (tab === 'invite') showInviteModal.value = true
  else if (tab === 'profile') router.push({ name: 'profile' })
  else activeTab.value = tab
}

// The URL decides which chat is open, so the browser and phone Back buttons,
// refresh and notification links all behave the same way.
watch(() => route.params.conversationId, param => {
  const id = Number.parseInt(param)
  if (id) chatStore.openConversation(id)
  else chatStore.activeConversationId = null
}, { immediate: true })

// Blocking or disconnecting closes the chat from the store
watch(() => chatStore.activeConversationId, id => {
  if (id === null && route.name === 'chat-conversation') router.replace({ name: 'chat' })
})

function openChat(id) {
  const to = { name: 'chat-conversation', params: { conversationId: id } }
  // Moving between chats replaces the entry: Back always means "to the list"
  if (hasChat.value) router.replace(to)
  else router.push(to)
}

function closeChat() {
  if (window.history.state?.back === '/chat') router.back()
  else router.replace({ name: 'chat' })
}
</script>

<style scoped>
.chat-layout { flex: 1; min-height: 0; display: flex; }
.list-pane { display: flex; flex-direction: column; width: 100%; min-width: 0; }
.list { flex: 1; min-height: 0; }
.chat-pane { display: none; flex: 1; min-width: 0; min-height: 0; flex-direction: column; }

/* Phones: one full-screen pane at a time */
.has-chat .list-pane { display: none; }
.has-chat .chat-pane { display: flex; }

@media (min-width: 768px) {
  .list-pane, .has-chat .list-pane { display: flex; width: clamp(18rem, 26vw, 24rem); flex-shrink: 0; border-right: 1px solid var(--border); }
  .chat-pane { display: flex; }
}
</style>
