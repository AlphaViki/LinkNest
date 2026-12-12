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
    if (res.data.success) await loadOutgoing()
    return res.data
  }

  async function accept(id) {
    const res = await api.post(`/api/chat-requests/${id}/accept`)
    if (res.data.success) {
      incoming.value = incoming.value.filter(r => r.id !== id)
      // The ConversationStarted WebSocket event will add the conversation to chat store
    }
    return res.data
  }

  async function reject(id) {
    const res = await api.post(`/api/chat-requests/${id}/reject`)
    if (res.data.success) incoming.value = incoming.value.filter(r => r.id !== id)
    return res.data
  }

  function subscribeToUserChannel() {
    const authStore = useAuthStore()
    const chatStore = useChatStore()
    if (!globalThis.Echo || !authStore.user) return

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
        chatStore.addConversation({
          id:             e.conversation_id,
          origin:         e.origin,
          other_user:     e.with_user,
          latest_message: null,
          unread_count:   0,
          created_at:     new Date().toISOString(),
        })
        chatStore.subscribeToConversation(e.conversation_id)
      })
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
  }
})
