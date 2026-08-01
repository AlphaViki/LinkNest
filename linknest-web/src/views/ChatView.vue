<template>
  <div class="chat-layout">
    <div class="sidebar-col" :class="{ 'mobile-hidden': isMobileChat }">
      <ConversationList ref="convListRef" @open="openChat" />
    </div>

    <div class="chat-col" :class="{ 'mobile-hidden': !isMobileChat }">
      <ChatWindow
        v-if="chatStore.activeConversationId"
        :conv-id="chatStore.activeConversationId"
        @back="closeChat"
      />
      <div v-else class="no-chat">
        <p>Select a conversation or invite a friend to start chatting.</p>
        <button class="btn" @click="showInviteModal = true">+ Invite friend</button>
      </div>
    </div>

    <!-- Mobile bottom nav — hidden when a chat is open -->
    <BottomNav v-if="!isMobileChat" :active="activeTab" @navigate="onNavigate" />

    <InviteModal v-if="showInviteModal" @close="showInviteModal = false" />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute }              from 'vue-router'
import { useChatStore }          from '../stores/chat'
import { useNotificationsStore } from '../stores/notifications'
import ConversationList from '../components/ConversationList.vue'
import ChatWindow       from '../components/ChatWindow.vue'
import InviteModal      from '../components/InviteModal.vue'
import BottomNav        from '../components/BottomNav.vue'

const chatStore  = useChatStore()
const notifStore = useNotificationsStore()
const route      = useRoute()
const showInviteModal = ref(false)
const convListRef = ref(null)
const activeTab   = ref('chats')

const isMobileChat = computed(() => chatStore.activeConversationId !== null)

function onNavigate(tab) {
  if (tab === 'invite') {
    showInviteModal.value = true
    return
  }
  activeTab.value = tab
  if (tab === 'requests') convListRef.value?.scrollToRequests?.()
}

onMounted(async () => {
  // Deep-link: /chat/:conversationId opens that conversation directly
  const routeConvId = route.params.conversationId ? Number.parseInt(route.params.conversationId) : null
  if (routeConvId) await openChat(routeConvId)
})

watch(() => route.params.conversationId, async (id) => {
  if (id) await openChat(Number.parseInt(id))
})

async function openChat(id) {
  await chatStore.openConversation(id)
  notifStore.clearUnread(id)
}

function closeChat() {
  chatStore.activeConversationId = null
}
</script>

<style scoped>
.chat-layout {
  display: flex;
  height: 100vh;
  overflow: hidden;
}

.sidebar-col {
  width: 320px;
  flex-shrink: 0;
}

.chat-col {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}

.no-chat {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 1rem;
  color: #9ca3af;
  text-align: center;
  padding: 2rem;
}

@media (max-width: 767px) {
  .sidebar-col,
  .chat-col {
    position: absolute;
    inset: 0;
    width: 100%;
  }
  /* Leave room for the fixed bottom nav on the sidebar (home) view */
  .sidebar-col {
    bottom: 3.5rem;
  }
  .mobile-hidden {
    display: none;
  }
}
</style>
