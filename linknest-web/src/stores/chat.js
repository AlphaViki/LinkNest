import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'
import { useAuthStore } from './auth'

export const useChatStore = defineStore('chat', () => {
  const conversations        = ref([])
  const activeConversationId = ref(null)
  const messages             = ref({})   // { [convId]: Message[] }
  const isOffline            = ref(false)
  const replyTo              = ref(null) // message being replied to
  const typingUsers          = ref({})   // { [convId]: { userId, timeoutId } }

  const lastReceivedIds = ref(
    JSON.parse(sessionStorage.getItem('ln_last_ids') || '{}')
  )

  const echoSubs = {}

  // ── Typing debounce ───────────────────────────────────────────────────────
  let typingTimer = null
  function sendTypingEvent(convId) {
    if (typingTimer) return
    api.post(`/api/conversations/${convId}/typing`).catch(() => {})
    typingTimer = setTimeout(() => { typingTimer = null }, 2000)
  }

  // ── Computed ──────────────────────────────────────────────────────────────

  const activeConversation = computed(() =>
    conversations.value.find(c => c.id === activeConversationId.value) ?? null
  )

  const unreadTotal = computed(() =>
    conversations.value.reduce((n, c) => n + (c.unread_count || 0), 0)
  )

  // ── Actions ───────────────────────────────────────────────────────────────

  async function loadConversations() {
    const res = await api.get('/api/conversations')
    if (res.data.success) conversations.value = res.data.data
  }

  async function openConversation(id) {
    activeConversationId.value = id
    if (!messages.value[id]) await fetchMessages(id)
    subscribeToConversation(id)
    await markAsRead(id)
  }

  async function fetchMessages(id, before = null) {
    const params = before ? { before } : {}
    const res = await api.get(`/api/conversations/${id}/messages`, { params })
    if (res.data.success) {
      const incoming = res.data.data
      if (before) {
        messages.value[id] = [...incoming, ...(messages.value[id] || [])]
      } else {
        messages.value[id] = incoming
      }
      if (incoming.length) {
        lastReceivedIds.value[id] = incoming[incoming.length - 1].id
        saveLastIds()
      }
    }
    return res.data
  }

  async function sendMessage(convId, body) {
    const payload = { type: 'text', body }
    if (replyTo.value) payload.reply_to_id = replyTo.value.id
    const res = await api.post(`/api/conversations/${convId}/messages`, payload)
    if (res.data.success) {
      const msg = res.data.data
      pushMessage(convId, msg)
      updateConversationLatest(convId, msg)
      clearReplyTo()
    }
    return res.data
  }

  async function sendMediaMessage(convId, media) {
    const payload = { type: media.type, body: null, ...media }
    if (replyTo.value) payload.reply_to_id = replyTo.value.id
    const res = await api.post(`/api/conversations/${convId}/messages`, payload)
    if (res.data.success) {
      const msg = res.data.data
      pushMessage(convId, msg)
      updateConversationLatest(convId, msg)
      clearReplyTo()
    }
    return res.data
  }

  async function deleteMessage(messageId, convId) {
    const res = await api.delete(`/api/messages/${messageId}`)
    if (res.data.success) {
      updateMessageField(convId, messageId, 'is_deleted', true)
      updateMessageField(convId, messageId, 'body', null)
    }
    return res.data
  }

  async function addReaction(messageId, convId, emoji) {
    await api.post(`/api/messages/${messageId}/reactions`, { emoji })
  }

  async function removeReaction(messageId, convId, emoji) {
    await api.delete(`/api/messages/${messageId}/reactions/${encodeURIComponent(emoji)}`)
  }

  async function disconnect(convId) {
    const res = await api.post(`/api/conversations/${convId}/disconnect`)
    if (res.data.success) {
      conversations.value = conversations.value.filter(c => c.id !== convId)
      if (activeConversationId.value === convId) activeConversationId.value = null
    }
    return res.data
  }

  async function blockUser(convId) {
    const res = await api.post(`/api/conversations/${convId}/block`)
    if (res.data.success) {
      conversations.value = conversations.value.filter(c => c.id !== convId)
      if (activeConversationId.value === convId) activeConversationId.value = null
    }
    return res.data
  }

  async function unblockUser(convId) {
    return api.post(`/api/conversations/${convId}/unblock`)
  }

  async function fetchBlockStatus(convId) {
    const res = await api.get(`/api/conversations/${convId}/block-status`)
    return res.data.success ? res.data.data : { i_blocked: false, they_blocked: false }
  }

  async function markAsRead(convId) {
    // Always notify the server: when the chat is already open and a message
    // arrives live, unread_count is still 0 locally, but the message must still
    // be marked read so the sender gets the receipt. The endpoint is idempotent
    // (only unread messages from the other user are touched).
    await api.post(`/api/conversations/${convId}/messages/read`).catch(() => {})
    const conv = conversations.value.find(c => c.id === convId)
    if (conv) conv.unread_count = 0
  }

  async function markDelivered(messageId, convId) {
    await api.post(`/api/messages/${messageId}/delivered`)
    updateMessageField(convId, messageId, 'delivered_at', new Date().toISOString())
  }

  // ── Reply context ─────────────────────────────────────────────────────────

  function setReplyTo(message) { replyTo.value = message }
  function clearReplyTo()      { replyTo.value = null }

  // ── Real-time handlers ────────────────────────────────────────────────────

  function handleIncomingMessage(event) {
    const authStore = useAuthStore()
    const convId    = event.conversation_id

    pushMessage(convId, event)
    updateConversationLatest(convId, event)

    lastReceivedIds.value[convId] = event.id
    saveLastIds()

    if (event.sender_id !== authStore.user?.id) {
      markDelivered(event.id, convId)

      if (activeConversationId.value === convId) {
        markAsRead(convId)
      } else {
        const conv = conversations.value.find(c => c.id === convId)
        if (conv) conv.unread_count = (conv.unread_count || 0) + 1
      }
    }
  }

  function handleDelivered(event) {
    for (const convId of Object.keys(messages.value)) {
      updateMessageField(Number.parseInt(convId), event.message_id, 'delivered_at', event.delivered_at)
    }
  }

  function handleRead(event) {
    const authStore = useAuthStore()
    if (event.read_by_user_id === authStore.user?.id) return

    const msgs = messages.value[event.conversation_id]
    if (!msgs) return
    const updated = msgs.map(m => {
      if (m.sender_id === authStore.user?.id && !m.read_at) {
        return { ...m, read_at: event.read_at }
      }
      return m
    })
    messages.value = { ...messages.value, [event.conversation_id]: updated }
  }

  function handleMessageDeleted(event) {
    updateMessageField(event.conversation_id, event.message_id, 'is_deleted', true)
    updateMessageField(event.conversation_id, event.message_id, 'body', null)
  }

  function handleReactionUpdated(event) {
    const convId = event.conversation_id ?? findConvForMessage(event.message_id)
    if (!convId) return
    const msgs = messages.value[convId]
    if (!msgs) return
    const index = msgs.findIndex(m => m.id === event.message_id)
    if (index !== -1) {
      const updated = [...msgs]
      updated[index] = { ...updated[index], reactions: event.reactions }
      messages.value = { ...messages.value, [convId]: updated }
    }
  }

  function handleUserTyping(event) {
    const authStore = useAuthStore()
    if (event.user_id === authStore.user?.id) return

    const convId = event.conversation_id
    const existing = typingUsers.value[convId]
    if (existing?.timeoutId) clearTimeout(existing.timeoutId)

    const timeoutId = setTimeout(() => {
      const current = typingUsers.value[convId]
      if (current?.timeoutId === timeoutId) {
        delete typingUsers.value[convId]
      }
    }, 3000)

    typingUsers.value[convId] = { userId: event.user_id, timeoutId }
  }

  // ── Subscriptions ─────────────────────────────────────────────────────────

  function subscribeToConversation(convId) {
    if (echoSubs[convId] || !globalThis.Echo) return
    echoSubs[convId] = globalThis.Echo.private(`conversation.${convId}`)
      .listen('.MessageSent',      handleIncomingMessage)
      .listen('.MessageDelivered', handleDelivered)
      .listen('.MessageRead',      handleRead)
      .listen('.MessageDeleted',   handleMessageDeleted)
      .listen('.ReactionUpdated',  handleReactionUpdated)
      .listen('.UserTyping',       handleUserTyping)
  }

  function unsubscribeAll() {
    Object.keys(echoSubs).forEach(id => {
      globalThis.Echo?.leave(`conversation.${id}`)
      delete echoSubs[id]
    })
  }

  function watchConnectionState() {
    if (!globalThis.Echo) return
    const pusher = globalThis.Echo.connector.pusher
    pusher.connection.bind('connected', () => {
      isOffline.value = false
      catchUpAll()
    })
    pusher.connection.bind('disconnected', () => { isOffline.value = true })
    pusher.connection.bind('unavailable',  () => { isOffline.value = true })
  }

  async function catchUpAll() {
    const ids = Object.entries(lastReceivedIds.value)
    for (const [convId, lastId] of ids) {
      let cursor = lastId
      // Server caps `after` at 300 rows — drain in pages so a long offline gap
      // fully re-syncs, advancing the stored cursor as we go.
      for (;;) {
        const res = await api.get(`/api/conversations/${convId}/messages`, { params: { after: cursor } })
        const batch = res.data.success ? res.data.data : []
        if (!batch.length) break
        batch.forEach(msg => pushMessage(Number.parseInt(convId), msg))
        cursor = batch[batch.length - 1].id
        lastReceivedIds.value[convId] = cursor
        if (batch.length < 300) break
      }
    }
    saveLastIds()
  }

  // ── Helpers ───────────────────────────────────────────────────────────────

  function pushMessage(convId, msg) {
    const currentList = messages.value[convId] ? [...messages.value[convId]] : []
    if (currentList.some(m => m.id === msg.id)) return

    // Fast path: normal in-order arrival appends at the end.
    if (currentList.length === 0 || msg.id > currentList[currentList.length - 1].id) {
      currentList.push(msg)
    } else {
      // Out-of-order (e.g. reconnect catch-up racing a live event): binary-insert
      // by id so the timeline never renders out of sequence.
      let lo = 0, hi = currentList.length
      while (lo < hi) {
        const mid = (lo + hi) >> 1
        if (currentList[mid].id < msg.id) lo = mid + 1
        else hi = mid
      }
      currentList.splice(lo, 0, msg)
    }
    messages.value = { ...messages.value, [convId]: currentList }
  }

  function updateConversationLatest(convId, msg) {
    const conv = conversations.value.find(c => c.id === convId)
    if (conv) {
      conv.latest_message = { id: msg.id, type: msg.type, body: msg.body, sender_id: msg.sender_id, created_at: msg.created_at }
      conversations.value = [conv, ...conversations.value.filter(c => c.id !== convId)]
    }
  }

  function updateMessageField(convId, messageId, field, value) {
    const msgsArr = messages.value[convId]
    if (!msgsArr) return
    const index = msgsArr.findIndex(m => m.id === messageId)
    if (index !== -1) {
      const updated = [...msgsArr]
      updated[index] = { ...updated[index], [field]: value }
      messages.value = { ...messages.value, [convId]: updated }
    }
  }

  function findConvForMessage(messageId) {
    for (const [convId, msgs] of Object.entries(messages.value)) {
      if (msgs.some(m => m.id === messageId)) return Number.parseInt(convId)
    }
    return null
  }

  function addConversation(conv) {
    if (!conversations.value.some(c => c.id === conv.id)) {
      conversations.value.unshift(conv)
    }
  }

  function saveLastIds() {
    sessionStorage.setItem('ln_last_ids', JSON.stringify(lastReceivedIds.value))
  }

  return {
    conversations,
    activeConversationId,
    messages,
    isOffline,
    replyTo,
    typingUsers,
    activeConversation,
    unreadTotal,
    loadConversations,
    openConversation,
    fetchMessages,
    sendMessage,
    sendMediaMessage,
    deleteMessage,
    addReaction,
    removeReaction,
    disconnect,
    blockUser,
    unblockUser,
    fetchBlockStatus,
    markAsRead,
    markDelivered,
    setReplyTo,
    clearReplyTo,
    sendTypingEvent,
    handleIncomingMessage,
    handleDelivered,
    handleRead,
    handleMessageDeleted,
    handleReactionUpdated,
    handleUserTyping,
    subscribeToConversation,
    unsubscribeAll,
    watchConnectionState,
    addConversation,
  }
})
