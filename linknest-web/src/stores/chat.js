import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'
import { useAuthStore } from './auth'

const OUTBOX_KEY = 'ln_outbox'

export const useChatStore = defineStore('chat', () => {
  const conversations        = ref([])
  const activeConversationId = ref(null)
  const messages             = ref({})   // { [convId]: Message[] }
  const isOffline            = ref(false)
  const replyTo              = ref(null) // message being replied to
  const typingUsers          = ref({})   // { [convId]: { userId, timeoutId } }
  const conversationsLoaded  = ref(false)
  const drafts               = ref({})   // { [convId]: string }

  // Texts not yet confirmed by the server: { [convId]: { key, body, replyTo, status }[] }
  // Kept for the browser session so an unsent message is never lost.
  const outbox = ref(loadOutbox())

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
    conversationsLoaded.value = true
  }

  /** Load one conversation in full, add it to the list and start listening. */
  async function fetchConversation(id) {
    const res = await api.get(`/api/conversations/${id}`)
    if (!res.data.success) return
    addConversation(res.data.data)
    subscribeToConversation(id)
  }

  // ChatWindow loads the messages and marks them read once it is on screen.
  function openConversation(id) {
    if (activeConversationId.value !== id) clearReplyTo()
    activeConversationId.value = id
    subscribeToConversation(id)
  }

  async function fetchMessages(id, before = null) {
    const params = before ? { before } : {}
    const res = await api.get(`/api/conversations/${id}/messages`, { params })
    if (res.data.success) {
      const incoming = res.data.data
      if (before) {
        messages.value[id] = [...incoming, ...(messages.value[id] || [])]
      } else {
        // Keep anything that arrived live while this request was in flight
        const newest = incoming.at(-1)?.id ?? 0
        messages.value[id] = [...incoming, ...(messages.value[id] ?? []).filter(m => m.id > newest)]
        if (incoming.length) {
          lastReceivedIds.value[id] = messages.value[id].at(-1).id
          saveLastIds()
        }
      }
    }
    return res.data
  }

  async function sendMessage(convId, body, replyToId = null) {
    const payload = { type: 'text', body }
    if (replyToId) payload.reply_to_id = replyToId
    const res = await api.post(`/api/conversations/${convId}/messages`, payload)
    if (res.data.success) {
      const msg = res.data.data
      pushMessage(convId, msg)
      updateConversationLatest(convId, msg)
    }
    return res.data
  }

  // ── Outbox ────────────────────────────────────────────────────────────────

  function loadOutbox() {
    try {
      const saved = JSON.parse(sessionStorage.getItem(OUTBOX_KEY) || '{}')
      // A send interrupted by a reload has an unknown result: let the user decide
      for (const list of Object.values(saved)) list.forEach(m => { m.status = 'failed' })
      return saved
    } catch { return {} }
  }

  function saveOutbox() { sessionStorage.setItem(OUTBOX_KEY, JSON.stringify(outbox.value)) }

  function discardUnsent(convId, key) {
    outbox.value[convId] = (outbox.value[convId] ?? []).filter(m => m.key !== key)
    saveOutbox()
  }

  // One send at a time, so quick messages keep the order they were typed in
  let sendChain = Promise.resolve()
  function deliver(convId, item) {
    item.status = 'sending'
    saveOutbox()
    sendChain = sendChain.then(async () => {
      try {
        const res = await sendMessage(convId, item.body, item.replyTo?.id)
        if (!res.success) throw new Error(res.message)
        discardUnsent(convId, item.key)
      } catch (err) {
        item.status = 'failed'
        item.error  = err.response?.data?.message ?? ''
        saveOutbox()
      }
    })
    return sendChain
  }

  function queueMessage(convId, body) {
    const r = replyTo.value
    outbox.value[convId] ??= []
    const list = outbox.value[convId] // read back through the ref so it stays reactive
    list.push({
      userId: useAuthStore().user?.id,
      key: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
      body,
      replyTo: r ? { id: r.id } : null,
      status: 'sending',
    })
    clearReplyTo()
    return deliver(convId, list.at(-1))
  }

  function retryUnsent(convId, key) {
    const item = (outbox.value[convId] ?? []).find(m => m.key === key)
    if (item && item.status !== 'sending') return deliver(convId, item)
  }

  async function sendMediaMessage(convId, media, replyToId = null) {
    const payload = { type: media.type, body: null, ...media }
    if (replyToId) payload.reply_to_id = replyToId
    const res = await api.post(`/api/conversations/${convId}/messages`, payload)
    if (res.data.success) {
      const msg = res.data.data
      pushMessage(convId, msg)
      updateConversationLatest(convId, msg)
      if (replyTo.value?.id === replyToId) clearReplyTo()
    }
    return res.data
  }

  async function deleteMessage(messageId, convId) {
    const res = await api.delete(`/api/messages/${messageId}`)
    if (res.data.success) applyDeletion(convId, messageId)
    return res.data
  }

  async function addReaction(messageId, convId, emoji) {
    const res = await api.post(`/api/messages/${messageId}/reactions`, { emoji })
    if (res.data.success) updateMessageField(convId, messageId, 'reactions', res.data.data)
  }

  async function removeReaction(messageId, convId, emoji) {
    const res = await api.delete(`/api/messages/${messageId}/reactions/${encodeURIComponent(emoji)}`)
    if (res.data.success) updateMessageField(convId, messageId, 'reactions', res.data.data)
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
    await api.post(`/api/messages/${messageId}/delivered`).catch(() => {})
    updateMessageField(convId, messageId, 'delivered_at', new Date().toISOString())
  }

  // ── Reply context ─────────────────────────────────────────────────────────

  function setReplyTo(message) { replyTo.value = message }
  function clearReplyTo()      { replyTo.value = null }

  // ── Real-time handlers ────────────────────────────────────────────────────

  function handleIncomingMessage(event) {
    const authStore = useAuthStore()
    const convId    = event.conversation_id

    // Our own message can come back over the socket before the HTTP response;
    // drop its "sending" copy now so it never shows twice.
    if (event.sender_id === authStore.user?.id) {
      const sending = (outbox.value[convId] ?? []).find(m => m.status === 'sending' && m.body === event.body)
      if (sending) discardUnsent(convId, sending.key)
    }

    pushMessage(convId, withReplyQuote(convId, event))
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
    applyDeletion(event.conversation_id, event.message_id)
  }

  function handleReactionUpdated(event) {
    // reacted_by_me is computed for whoever reacted, so work it out for us here
    const myId = useAuthStore().user?.id
    const reactions = event.reactions.map(r => ({ ...r, reacted_by_me: r.user_ids.includes(myId) }))
    const convId = event.conversation_id ?? findConvForMessage(event.message_id)
    if (!convId) return
    const msgs = messages.value[convId]
    if (!msgs) return
    const index = msgs.findIndex(m => m.id === event.message_id)
    if (index !== -1) {
      const updated = [...msgs]
      updated[index] = { ...updated[index], reactions }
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

  let watchingConnection = false
  function watchConnectionState() {
    if (!globalThis.Echo || watchingConnection) return
    watchingConnection = true
    const pusher = globalThis.Echo.connector.pusher
    let connectedBefore = pusher.connection.state === 'connected'
    pusher.connection.bind('connected', async () => {
      isOffline.value = false
      const reconnected = connectedBefore
      connectedBefore = true
      await catchUpAll()
      if (reconnected) refreshAfterGap()
    })
    pusher.connection.bind('disconnected', () => { isOffline.value = true })
    pusher.connection.bind('unavailable',  () => { isOffline.value = true })
  }

  // catchUpAll only covers chats opened this session; previews and unread counts
  // of every other chat may have moved on while the connection was down.
  async function refreshAfterGap() {
    if (!useAuthStore().token) return
    await loadConversations().catch(() => {})
    if (activeConversationId.value && document.visibilityState === 'visible') markAsRead(activeConversationId.value)
  }

  async function catchUpAll() {
    if (!useAuthStore().token) return
    const ids = Object.entries(lastReceivedIds.value)
    for (const [convId, lastId] of ids) {
      let cursor = lastId
      // Server caps `after` at 300 rows — drain in pages so a long offline gap
      // fully re-syncs, advancing the stored cursor as we go.
      for (;;) {
        const res = await api.get(`/api/conversations/${convId}/messages`, { params: { after: cursor } }).catch(() => null)
        if (!res) break // still offline, or no longer a participant
        const batch = res.data.success ? res.data.data : []
        if (!batch.length) break
        batch.forEach(msg => pushMessage(Number.parseInt(convId), msg))
        updateConversationLatest(Number.parseInt(convId), batch.at(-1))
        cursor = batch[batch.length - 1].id
        lastReceivedIds.value[convId] = cursor
        if (batch.length < 300) break
      }
    }
    saveLastIds()
  }

  // ── Helpers ───────────────────────────────────────────────────────────────

  // Live events carry only reply_to_id; the quoted message is usually loaded
  function withReplyQuote(convId, msg) {
    if (!msg.reply_to_id || msg.reply_to) return msg
    const quoted = messages.value[convId]?.find(m => m.id === msg.reply_to_id)
    return quoted ? { ...msg, reply_to: quoted } : msg
  }

  function applyDeletion(convId, messageId) {
    updateMessageField(convId, messageId, 'is_deleted', true)
    updateMessageField(convId, messageId, 'body', null)
    // Replies hold their own copy of the text they quote
    for (const m of messages.value[convId] ?? []) {
      if (m.reply_to?.id === messageId) updateMessageField(convId, m.id, 'reply_to', { ...m.reply_to, is_deleted: true, body: null })
    }
    if (replyTo.value?.id === messageId) clearReplyTo()
    const latest = conversations.value.find(c => c.id === convId)?.latest_message
    if (latest?.id === messageId) { latest.is_deleted = true; latest.body = null }
  }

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
      conv.latest_message = { id: msg.id, type: msg.type, body: msg.body, is_deleted: !!msg.is_deleted, sender_id: msg.sender_id, created_at: msg.created_at }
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

  /** Forget everything about the signed-in user (called on logout). */
  function reset() {
    unsubscribeAll()
    conversations.value        = []
    conversationsLoaded.value  = false
    activeConversationId.value = null
    messages.value             = {}
    replyTo.value              = null
    typingUsers.value          = {}
    drafts.value               = {}
    outbox.value               = {}
    lastReceivedIds.value      = {}
    sessionStorage.removeItem(OUTBOX_KEY)
    sessionStorage.removeItem('ln_last_ids')
  }

  return {
    conversations,
    conversationsLoaded,
    drafts,
    outbox,
    activeConversationId,
    messages,
    isOffline,
    replyTo,
    typingUsers,
    activeConversation,
    unreadTotal,
    loadConversations,
    fetchConversation,
    openConversation,
    queueMessage,
    retryUnsent,
    discardUnsent,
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
    reset,
  }
})
