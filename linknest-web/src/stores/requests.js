import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'
import { useAuthStore } from './auth'
import { useChatStore } from './chat'

export const useRequestsStore = defineStore('requests', () => {
  const incoming = ref([])
  const outgoing = ref([])

  const pendingIncomingCount = computed(() => incoming.value.length)

  async function loadIncoming() {
    const res = await api.get('/api/chat-requests')
    if (res.data.success) incoming.value = res.data.data
  }

  async function loadOutgoing() {
    const res = await api.get('/api/chat-requests/sent')
    if (res.data.success) outgoing.value = res.data.data
  }

  async function sendRequest(userId) {
    const res = await api.post('/api/chat-requests', { receiver_id: userId })
    if (res.data.success) {
      // They had already asked us: the server connects both sides straight away
      if (res.data.data?.auto_accepted) {
        incoming.value = incoming.value.filter(r => r.user?.id !== userId)
        await useChatStore().fetchConversation(res.data.data.conversation_id)
      }
      await loadOutgoing().catch(() => {})
    }
    return res.data
  }

  async function accept(id) {
    const res = await api.post(`/api/chat-requests/${id}/accept`)
    if (res.data.success) {
      incoming.value = incoming.value.filter(r => r.id !== id)
      // Also arrives through ConversationStarted; adding it twice is a no-op, and
      // this way the chat appears even while the socket is down.
      await useChatStore().fetchConversation(res.data.data.conversation_id).catch(() => {})
    }
    return res.data
  }

  async function reject(id) {
    const res = await api.post(`/api/chat-requests/${id}/reject`)
    if (res.data.success) incoming.value = incoming.value.filter(r => r.id !== id)
    return res.data
  }

  let subscribedUserId = null
  function subscribeToUserChannel() {
    const authStore = useAuthStore()
    const chatStore = useChatStore()
    if (!globalThis.Echo || !authStore.user || subscribedUserId === authStore.user.id) return
    subscribedUserId = authStore.user.id

    globalThis.Echo.private(`presence.${authStore.user.id}`)
      .listen('.ChatRequestReceived', (e) => {
        if (!incoming.value.find(r => r.id === e.request_id)) {
          incoming.value.unshift({
            id: e.request_id,
            user: e.sender,
            created_at: e.created_at,
          })
        }
      })
      .listen('.ChatRequestAccepted', (e) => {
        outgoing.value = outgoing.value.filter(r => r.id !== e.request_id)
        // conversation will arrive via ConversationStarted
      })
      .listen('.ConversationStarted', (e) => {
        // The event has no account status, and without one the chat would be
        // treated as unavailable — so load the full conversation.
        chatStore.fetchConversation(e.conversation_id).catch(() => {
          chatStore.addConversation({
            id:             e.conversation_id,
            origin:         e.origin,
            other_user:     { ...e.with_user, status: 2 },
            latest_message: null,
            unread_count:   0,
            created_at:     new Date().toISOString(),
          })
          chatStore.subscribeToConversation(e.conversation_id)
        })
      })
  }

  function reset() {
    incoming.value = []
    outgoing.value = []
    subscribedUserId = null
  }

  return {
    incoming,
    outgoing,
    pendingIncomingCount,
    loadIncoming,
    loadOutgoing,
    sendRequest,
    accept,
    reject,
    subscribeToUserChannel,
    reset,
  }
})
