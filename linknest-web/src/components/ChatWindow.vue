<template>
  <div class="chat-window">
    <!-- Header -->
    <div class="cw-header">
      <button class="back-btn" @click="$emit('back')">←</button>
      <div class="cw-avatar">
        <img v-if="otherUser.avatar_url" :src="otherUser.avatar_url" alt="" class="avatar-img" />
        <span v-else>{{ initials(otherUser.name) }}</span>
      </div>
      <div class="cw-info">
        <div class="cw-name">{{ otherUser.name }}</div>
        <div class="cw-status" :class="{ online: usersStore.isOnline(otherUser.id) }">
          {{ otherUser.status !== 2 ? 'Unavailable' : presenceStatus }}
        </div>
      </div>

      <!-- Options menu -->
      <div class="options-wrap">
        <button class="options-btn" @click.stop="showOptions = !showOptions" title="Options">•••</button>
        <div v-if="showOptions" class="options-menu" v-click-outside="() => showOptions = false">
          <button class="opt-item" @click="doDisconnect">Disconnect</button>
          <button v-if="!blockStatus.i_blocked" class="opt-item danger" @click="doBlock">
            Block {{ otherUser.name }}
          </button>
          <button v-else class="opt-item" @click="doUnblock">Unblock {{ otherUser.name }}</button>
        </div>
      </div>
    </div>

    <!-- Offline banner -->
    <div v-if="chatStore.isOffline" class="offline-banner">
      You're offline — reconnecting…
    </div>

    <!-- Blocked banner -->
    <div v-if="blockStatus.they_blocked" class="blocked-banner">
      You have been blocked by this user.
    </div>

    <!-- Cached-messages indicator -->
    <div v-if="showCachedNotice" class="cached-banner">
      Showing cached messages — couldn't refresh.
    </div>

    <!-- Message list -->
    <div class="msg-list" ref="msgListRef" @scroll="onScroll">
      <!-- Infinite-scroll sentinel + spinner -->
      <div v-if="meta.has_more" ref="sentinelRef" class="scroll-sentinel">
        <span v-if="loadingMore" class="mini-spinner" />
      </div>

      <div v-if="loadError" class="load-error">
        Could not load messages.
        <button class="retry-link" @click="retryLoad">Tap to retry</button>
      </div>
      <div v-else-if="msgs.length === 0" class="empty-chat">
        Send the first message to {{ otherUser.name }}!
      </div>
      <MessageBubble
        v-for="(msg, i) in msgs"
        :key="msg.id"
        :msg="msg"
        :prev-msg="i > 0 ? msgs[i - 1] : null"
        @scroll-to="scrollToMessage"
      />
      <!-- Typing indicator -->
      <div v-if="isOtherTyping" class="typing-indicator">
        <span class="typing-dot" /><span class="typing-dot" /><span class="typing-dot" />
      </div>
      <div ref="bottomRef" />
    </div>

    <!-- Input -->
    <MessageInput
      :disabled="otherUser.status !== 2 || blockStatus.they_blocked || blockStatus.i_blocked"
      :conv-id="convId"
      @send="handleSend"
      @send-media="handleSendMedia"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted } from 'vue'
import { useChatStore }  from '../stores/chat'
import { useUsersStore } from '../stores/users'
import { useToastStore } from '../stores/toast'
import { useInfiniteScroll } from '../composables/useInfiniteScroll'
import MessageBubble from './MessageBubble.vue'
import MessageInput  from './MessageInput.vue'

const props = defineProps({ convId: { type: Number, required: true } })
defineEmits(['back'])

const chatStore   = useChatStore()
const usersStore  = useUsersStore()
const toastStore  = useToastStore()
const msgListRef  = ref(null)
const sentinelRef = ref(null)
const bottomRef   = ref(null)
const loadingMore = ref(false)
const meta        = ref({ has_more: false, next_cursor: null })
const pinToBottom = ref(true)
const showOptions = ref(false)
const blockStatus = ref({ i_blocked: false, they_blocked: false })
const loadError   = ref(false)
const showCachedNotice = ref(false)

const conv      = computed(() => chatStore.conversations.find(c => c.id === props.convId))
const otherUser = computed(() => conv.value?.other_user ?? {})
const msgs      = computed(() => chatStore.messages[props.convId] ?? [])
const isOtherTyping = computed(() => !!chatStore.typingUsers[props.convId])
const hasMore   = computed(() => meta.value.has_more)

const presenceStatus = computed(() => {
  const u = otherUser.value
  if (!u?.id) return ''
  if (usersStore.isOnline(u.id)) return '● Online'
  if (!u.last_seen_at) return ''
  return 'Last seen ' + relativeTime(u.last_seen_at)
})

const hadCachedMessages = msgs.value.length > 0

onMounted(async () => {
  try {
    const res = await chatStore.fetchMessages(props.convId)
    if (res?.meta) meta.value = res.meta
    loadError.value = false
  } catch {
    // Network failed — fall back to cached store state if present
    if (hadCachedMessages) showCachedNotice.value = true
    else loadError.value = true
  }
  await nextTick()
  scrollToBottom()
  await chatStore.markAsRead(props.convId).catch(() => {})
  try {
    blockStatus.value = await chatStore.fetchBlockStatus(props.convId)
  } catch { /* offline — keep defaults */ }
})

// Infinite scroll: load older messages when the top sentinel becomes visible
useInfiniteScroll(sentinelRef, msgListRef, loadMore, hasMore)

watch(() => msgs.value.length, async (newLen, oldLen) => {
  if (newLen > oldLen && pinToBottom.value) {
    await nextTick()
    scrollToBottom()
  }
})

watch(isOtherTyping, async (val) => {
  if (val && pinToBottom.value) {
    await nextTick()
    scrollToBottom()
  }
})

async function loadMore() {
  if (!meta.value.next_cursor || loadingMore.value) return
  loadingMore.value = true
  try {
    const res = await chatStore.fetchMessages(props.convId, meta.value.next_cursor)
    if (res?.meta) meta.value = res.meta
  } catch {
    toastStore.error('Could not load older messages.')
  } finally {
    loadingMore.value = false
  }
}

async function retryLoad() {
  loadError.value = false
  try {
    const res = await chatStore.fetchMessages(props.convId)
    if (res?.meta) meta.value = res.meta
    await nextTick()
    scrollToBottom()
  } catch {
    loadError.value = true
  }
}

const QUEUE_KEY = () => `ln_pending_msg_${props.convId}`

async function handleSend(text) {
  if (!navigator.onLine || chatStore.isOffline) {
    sessionStorage.setItem(QUEUE_KEY(), text)
    toastStore.error("You're offline. Your message will be sent when you reconnect.")
    return
  }
  try {
    await chatStore.sendMessage(props.convId, text)
  } catch {
    sessionStorage.setItem(QUEUE_KEY(), text)
    toastStore.error('Message failed to send. It has been saved as a draft.')
  }
}

async function handleSendMedia(media) {
  try {
    await chatStore.sendMediaMessage(props.convId, media)
  } catch {
    toastStore.error('Failed to send media. Tap to retry.')
  }
}

// On reconnect: prompt to send a queued draft (do not auto-send)
watch(() => chatStore.isOffline, (offline) => {
  if (offline) return
  const queued = sessionStorage.getItem(QUEUE_KEY())
  if (queued && confirm(`Send queued message?\n\n"${queued}"`)) {
    sessionStorage.removeItem(QUEUE_KEY())
    chatStore.sendMessage(props.convId, queued)
  }
})

function onScroll() {
  if (!msgListRef.value) return
  const { scrollTop, scrollHeight, clientHeight } = msgListRef.value
  pinToBottom.value = scrollHeight - scrollTop - clientHeight < 60
}

function scrollToBottom() {
  bottomRef.value?.scrollIntoView({ block: 'end' })
}

function scrollToMessage(msgId) {
  const el = msgListRef.value?.querySelector(`[data-msg-id="${msgId}"]`)
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

function initials(name = '') {
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
}

function relativeTime(iso) {
  const diff = Math.floor((Date.now() - new Date(iso)) / 1000)
  if (diff < 60)  return 'just now'
  if (diff < 3600) return Math.floor(diff / 60) + ' min ago'
  if (diff < 86400) return Math.floor(diff / 3600) + 'h ago'
  return new Date(iso).toLocaleDateString([], { day: 'numeric', month: 'short' })
}

// ── Options menu actions ───────────────────────────────────────────────────

async function doDisconnect() {
  showOptions.value = false
  if (!confirm('Hide this conversation? You can reconnect by sending a new chat request.')) return
  await chatStore.disconnect(props.convId)
}

async function doBlock() {
  showOptions.value = false
  const name = otherUser.value.name
  if (!confirm(`Block ${name}? They won't be able to send you a chat request.`)) return
  await chatStore.blockUser(props.convId)
}

async function doUnblock() {
  showOptions.value = false
  await chatStore.unblockUser(props.convId)
  blockStatus.value = await chatStore.fetchBlockStatus(props.convId)
}

// ── Click-outside directive ────────────────────────────────────────────────

const vClickOutside = {
  mounted(el, binding) {
    el._outside = (e) => { if (!el.contains(e.target)) binding.value(e) }
    // Register on the next tick so the very click that opened the menu can't
    // immediately trigger the outside-handler and close it again.
    setTimeout(() => document.addEventListener('click', el._outside), 0)
  },
  unmounted(el) { document.removeEventListener('click', el._outside) },
}
</script>

<style scoped>
.chat-window {
  display: flex; flex-direction: column;
  height: 100%; background: #f9fafb; overflow: hidden;
}

.cw-header {
  display: flex; align-items: center; gap: 0.75rem;
  padding: 0.75rem 1rem; background: white;
  border-bottom: 1px solid #e5e7eb; flex-shrink: 0;
}
.back-btn {
  background: none; border: none; font-size: 1.25rem;
  cursor: pointer; color: #6b7280; padding: 0.25rem;
}
.cw-avatar {
  width: 2.5rem; height: 2.5rem; border-radius: 50%; flex-shrink: 0;
  background: #dbeafe; color: #1d4ed8;
  font-size: 0.8125rem; font-weight: 700;
  display: flex; align-items: center; justify-content: center;
  overflow: hidden;
}
.avatar-img { width: 100%; height: 100%; object-fit: cover; }
.cw-name         { font-weight: 600; }
.cw-status       { font-size: 0.75rem; color: #9ca3af; }
.cw-status.online { color: #22c55e; }

/* Options menu */
.options-wrap { margin-left: auto; position: relative; }
.options-btn {
  background: none; border: none; cursor: pointer;
  font-size: 1.25rem; color: #6b7280; padding: 0.25rem 0.5rem;
  letter-spacing: 0.1em; line-height: 1;
}
.options-btn:hover { color: #111827; }
.options-menu {
  position: absolute; right: 0; top: calc(100% + 0.25rem);
  background: white; border: 1px solid #e5e7eb;
  border-radius: 0.5rem; box-shadow: 0 4px 12px rgba(0,0,0,0.12);
  min-width: 11rem; z-index: 50; overflow: hidden;
}
.opt-item {
  display: block; width: 100%; padding: 0.625rem 1rem;
  text-align: left; background: none; border: none;
  cursor: pointer; font-size: 0.875rem; color: #111827;
  transition: background 0.1s;
}
.opt-item:hover { background: #f9fafb; }
.opt-item.danger { color: #dc2626; }
.opt-item.danger:hover { background: #fef2f2; }

.offline-banner {
  background: #fef3c7; color: #92400e;
  text-align: center; padding: 0.375rem; font-size: 0.8125rem;
  border-bottom: 1px solid #fde68a; flex-shrink: 0;
}

.blocked-banner {
  background: #fee2e2; color: #991b1b;
  text-align: center; padding: 0.375rem; font-size: 0.8125rem;
  border-bottom: 1px solid #fecaca; flex-shrink: 0;
}

.msg-list {
  flex: 1; overflow-y: auto; padding: 1rem;
  display: flex; flex-direction: column; gap: 0.125rem;
}

.empty-chat { text-align: center; color: #9ca3af; padding: 2rem 0; font-size: 0.9375rem; }

.cached-banner {
  background: #eff6ff; color: #1d4ed8;
  text-align: center; padding: 0.375rem; font-size: 0.8125rem;
  border-bottom: 1px solid #bfdbfe; flex-shrink: 0;
}

.scroll-sentinel {
  display: flex; align-items: center; justify-content: center;
  min-height: 1.5rem; padding: 0.5rem 0;
}
.mini-spinner {
  width: 1.125rem; height: 1.125rem;
  border: 2px solid #d1d5db; border-top-color: #0C447C;
  border-radius: 50%; animation: spin 0.7s linear infinite;
}

.load-error { text-align: center; color: #9ca3af; padding: 2rem 0; font-size: 0.9375rem; }
.retry-link {
  background: none; border: none; color: #0C447C;
  cursor: pointer; text-decoration: underline; font-size: 0.9375rem;
}

/* Typing indicator */
.typing-indicator {
  display: flex; align-items: center; gap: 0.2rem;
  padding: 0.5rem 0.75rem;
  background: white; border-radius: 1rem;
  align-self: flex-start; box-shadow: 0 1px 2px rgba(0,0,0,0.08);
  margin-bottom: 0.25rem;
}
.typing-dot {
  width: 0.4rem; height: 0.4rem; border-radius: 50%;
  background: #9ca3af;
  animation: bounce 1.2s infinite ease-in-out;
}
.typing-dot:nth-child(2) { animation-delay: 0.2s; }
.typing-dot:nth-child(3) { animation-delay: 0.4s; }

@keyframes bounce {
  0%, 60%, 100% { transform: translateY(0); }
  30%            { transform: translateY(-0.35rem); }
}

@keyframes spin { to { transform: rotate(360deg); } }
</style>
