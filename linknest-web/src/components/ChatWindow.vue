<template>
  <EmptyState v-if="chatStore.conversationsLoaded && !conv" icon="ban" title="This conversation isn't available" text="It may have been closed or blocked.">
    <button type="button" class="btn" @click="$emit('back')">Back to chats</button>
  </EmptyState>

  <div v-else class="chat-window">
    <!-- Header -->
    <header class="cw-header">
      <button type="button" class="icon-btn back-btn" aria-label="Back to chats" @click="$emit('back')"><AppIcon name="back" :size="22" /></button>
      <div class="cw-person">
        <UserAvatar :name="otherUser.name" :src="otherUser.avatar_url" :online="isOnline" />
        <div class="cw-info">
          <h2 class="cw-name">{{ otherUser.name }}</h2>
          <p class="cw-status" :class="{ online: isOnline || isOtherTyping }">{{ statusText }}</p>
        </div>
        <!-- Covers the picture and name, so the heading stays a heading -->
        <button v-if="conv" type="button" class="cw-open" :aria-label="`View profile of ${otherUser.name}`" @click="showProfile = true" />
      </div>

      <div v-if="conv" ref="optionsRef" class="options" @keydown.esc="showOptions = false">
        <button ref="optionsBtn" type="button" class="icon-btn" aria-label="Conversation options" :aria-expanded="showOptions" @click="showOptions = !showOptions"><AppIcon name="more" /></button>
        <div v-if="showOptions" class="menu options-menu">
          <button type="button" class="menu-item" @click="openProfileFromMenu"><AppIcon name="user" /> View profile</button>
          <button type="button" class="menu-item" @click="doDisconnect"><AppIcon name="unlink" /> Disconnect</button>
          <button v-if="!blockStatus.i_blocked" type="button" class="menu-item is-danger" @click="doBlock"><AppIcon name="ban" /> Block</button>
          <button v-else type="button" class="menu-item" @click="doUnblock"><AppIcon name="ban" /> Unblock</button>
        </div>
      </div>
    </header>

    <div v-if="showCachedNotice" class="notice notice-info banner" role="status">Showing earlier messages. Couldn't refresh.</div>

    <!-- Message list -->
    <div class="thread">
      <div ref="msgListRef" class="msg-list" tabindex="0" role="log" aria-label="Messages" @scroll.passive="onScroll">
        <div ref="contentRef" class="msg-content">
          <!-- Infinite-scroll sentinel + spinner -->
          <div v-if="ready && meta.has_more" ref="sentinelRef" class="sentinel"><span class="spinner" aria-hidden="true" /><span class="sr-only">Loading older messages</span></div>

          <EmptyState v-if="loadError" icon="alert" title="Couldn't load messages">
            <button type="button" class="btn btn-secondary" @click="load">Try again</button>
          </EmptyState>
          <div v-else-if="!ready && msgs.length === 0" class="loading" role="status"><span class="spinner" aria-hidden="true" /><span class="sr-only">Loading messages</span></div>
          <EmptyState v-else-if="msgs.length === 0 && unsent.length === 0" title="No messages yet" :text="canSend ? `Say hello to ${otherUser.name}.` : ''" />

          <template v-for="(msg, i) in msgs" :key="msg.id">
            <div v-if="startsDay(i)" class="date-sep"><span>{{ formatDay(msg.created_at) }}</span></div>
            <div v-if="msg.id === firstUnreadId" class="unread-sep"><span>New messages</span></div>
            <MessageBubble
              :msg="msg" :other-name="otherUser.name"
              :first="!joins(i - 1, i)" :last="!joins(i, i + 1)" :menu-open="menu?.msg.id === msg.id"
              @scroll-to="scrollToMessage" @menu="openMenu"
            />
          </template>

          <!-- Not confirmed by the server yet -->
          <div v-for="item in unsent" :key="item.key" class="unsent" :class="item.status">
            <div class="unsent-bubble">{{ item.body }}</div>
            <div v-if="item.status === 'sending'" class="unsent-meta"><AppIcon name="clock" :size="14" /> Sending…</div>
            <div v-else class="unsent-meta">
              <AppIcon name="alert" :size="14" /> {{ item.error || 'Not sent' }}
              <button type="button" class="btn btn-ghost" @click="chatStore.retryUnsent(convId, item.key)">Retry</button>
              <button type="button" class="btn btn-ghost" @click="chatStore.discardUnsent(convId, item.key)">Delete</button>
            </div>
          </div>

          <div v-if="isOtherTyping" class="typing" aria-hidden="true"><i /><i /><i /></div>
        </div>
      </div>

      <button v-if="!pinToBottom" type="button" class="jump" :aria-label="newCount ? `${newCount} new messages, jump to latest` : 'Jump to latest'" @click="scrollToBottom(true)">
        <span v-if="newCount" class="count-badge">{{ newCount > 99 ? '99+' : newCount }}</span>
        <AppIcon name="chevron" :size="22" />
      </button>
    </div>

    <!-- Input -->
    <MessageInput v-if="canSend" :conv-id="convId" :other-name="otherUser.name" @send="handleSend" />
    <p v-else-if="conv" class="unavailable">{{ unavailableText }}</p>

    <MessageMenu v-if="menu" :msg="menu.msg" :anchor="menu.anchor" @close="menu = null" />
    <ContactProfile
      v-if="showProfile && conv" :user="otherUser" :status-text="statusText" :online="isOnline || isOtherTyping" :blocked="blockStatus.i_blocked"
      @close="showProfile = false" @disconnect="fromProfile(doDisconnect)" @block="fromProfile(doBlock)" @unblock="fromProfile(doUnblock)"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useAuthStore }  from '../stores/auth'
import { useChatStore }  from '../stores/chat'
import { useUsersStore } from '../stores/users'
import { useToastStore } from '../stores/toast'
import { useInfiniteScroll } from '../composables/useInfiniteScroll'
import { confirmAction } from '../composables/useConfirm'
import { formatDay, formatLastSeen } from '../utils/format'
import ContactProfile from './ContactProfile.vue'
import MessageBubble from './MessageBubble.vue'
import MessageInput  from './MessageInput.vue'
import MessageMenu   from './MessageMenu.vue'
import AppIcon    from './ui/AppIcon.vue'
import EmptyState from './ui/EmptyState.vue'
import UserAvatar from './ui/UserAvatar.vue'

// ChatView keys this component by conversation, so all state below belongs to
// exactly one chat.
const props = defineProps({ convId: { type: Number, required: true } })
defineEmits(['back'])

const authStore   = useAuthStore()
const chatStore   = useChatStore()
const usersStore  = useUsersStore()
const toastStore  = useToastStore()
const msgListRef  = ref(null)
const contentRef  = ref(null)
const sentinelRef = ref(null)
const optionsRef  = ref(null)
const meta        = ref({ has_more: false, next_cursor: null })
const ready       = ref(false) // first page loaded and scrolled into place
const pinToBottom = ref(true)
const newCount    = ref(0)
const firstUnreadId = ref(null)
const showOptions = ref(false)
const optionsBtn  = ref(null)
const showProfile = ref(false)
const blockStatus = ref({ i_blocked: false, they_blocked: false })
const loadError   = ref(false)
const showCachedNotice = ref(false)
const menu        = ref(null) // { msg, anchor }

const conv      = computed(() => chatStore.conversations.find(c => c.id === props.convId))
const otherUser = computed(() => conv.value?.other_user ?? {})
const msgs      = computed(() => chatStore.messages[props.convId] ?? [])
const unsent    = computed(() => (chatStore.outbox[props.convId] ?? []).filter(m => m.userId === authStore.user?.id))
const isOtherTyping = computed(() => !!chatStore.typingUsers[props.convId])
const isOnline  = computed(() => usersStore.isOnline(otherUser.value.id))
const hasMore   = computed(() => meta.value.has_more)

const unavailableText = computed(() => {
  if (blockStatus.value.i_blocked)    return `You blocked ${otherUser.value.name}. Unblock to send messages.`
  if (blockStatus.value.they_blocked) return "You can't message this person."
  if (otherUser.value.status !== 2)   return 'This person is no longer available.'
  return ''
})
const canSend = computed(() => !!conv.value && !unavailableText.value)

const statusText = computed(() => {
  const u = otherUser.value
  if (!u.id) return ''
  if (u.status !== 2)      return 'Unavailable'
  if (isOtherTyping.value) return 'Typing…'
  if (isOnline.value)      return 'Online'
  return u.last_seen_at ? `Last seen ${formatLastSeen(u.last_seen_at)}` : 'Offline'
})

// ── Loading ────────────────────────────────────────────────────────────────

async function load() {
  loadError.value = false
  try {
    const res = await chatStore.fetchMessages(props.convId)
    if (res?.meta) meta.value = res.meta
    markFirstUnread()
    showCachedNotice.value = false
  } catch {
    // Network failed — fall back to messages already in memory if there are any
    if (msgs.value.length) showCachedNotice.value = true
    else loadError.value = true
  }
  await nextTick()
  scrollToBottom()
  ready.value = !loadError.value
}

// Must run before the chat is marked read
function markFirstUnread() {
  const unread = msgs.value.find(m => m.sender_id !== authStore.user?.id && !m.read_at && !m.is_deleted)
  firstUnreadId.value = unread?.id ?? null
}

onMounted(async () => {
  await load()
  await chatStore.markAsRead(props.convId)
  try {
    blockStatus.value = await chatStore.fetchBlockStatus(props.convId)
  } catch { /* offline — keep defaults */ }
})

// Stay at the latest message when images load, the composer grows or the
// on-screen keyboard opens.
const resizeObserver = new ResizeObserver(() => { if (pinToBottom.value) scrollToBottom() })
watch(contentRef, el => {
  resizeObserver.disconnect()
  if (!el) return
  resizeObserver.observe(el)
  resizeObserver.observe(msgListRef.value)
}, { flush: 'post', immediate: true })
onUnmounted(() => resizeObserver.disconnect())

// Infinite scroll: load older messages when the top sentinel becomes visible
useInfiniteScroll(sentinelRef, msgListRef, loadMore, hasMore)

async function loadMore() {
  if (!meta.value.next_cursor) return
  try {
    const res = await chatStore.fetchMessages(props.convId, meta.value.next_cursor)
    if (res?.meta) meta.value = res.meta
  } catch {
    toastStore.error('Could not load older messages.')
  }
}

// ── Grouping ───────────────────────────────────────────────────────────────

const GROUP_GAP = 5 * 60 * 1000

function startsDay(i) {
  if (i === 0) return true
  return new Date(msgs.value[i].created_at).toDateString() !== new Date(msgs.value[i - 1].created_at).toDateString()
}

/** Whether neighbouring messages a and b belong to the same visual group. */
function joins(a, b) {
  const x = msgs.value[a]
  const y = msgs.value[b]
  return !!x && !!y && x.sender_id === y.sender_id && !startsDay(b) && y.id !== firstUnreadId.value &&
    new Date(y.created_at) - new Date(x.created_at) < GROUP_GAP
}

// ── Scrolling ──────────────────────────────────────────────────────────────

let lastTop = 0

// Only moving up releases the pin. Content growing below (an image loading)
// also leaves us short of the end, but the reader did not ask for that.
function onScroll() {
  const { scrollTop, scrollHeight, clientHeight } = msgListRef.value
  if (scrollHeight - scrollTop - clientHeight < 60) {
    pinToBottom.value = true
    newCount.value = 0
  } else if (scrollTop < lastTop) {
    pinToBottom.value = false
  }
  lastTop = scrollTop
}

function scrollToBottom(smooth = false) {
  const el = msgListRef.value
  pinToBottom.value = true
  newCount.value = 0
  el?.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'auto' })
}

// Follows the newest message only; loading older history does not change it
watch(() => msgs.value.at(-1)?.id, async (id, oldId) => {
  if (!ready.value || !id || (oldId && id < oldId)) return
  const mine = msgs.value.at(-1).sender_id === authStore.user?.id
  if (!mine && !pinToBottom.value) { newCount.value++; return }
  await nextTick()
  scrollToBottom()
})

function scrollToMessage(msgId) {
  const el = msgListRef.value?.querySelector(`[data-msg-id="${msgId}"]`)
  if (!el) { toastStore.info('That message is further up. Scroll up to load it.'); return }
  el.scrollIntoView({ behavior: 'smooth', block: 'center' })
  el.classList.add('flash')
  setTimeout(() => el.classList.remove('flash'), 1600)
}

function openMenu(payload) { menu.value = payload }

async function handleSend(text) {
  chatStore.queueMessage(props.convId, text)
  await nextTick()
  scrollToBottom()
}

// ── Options menu actions ───────────────────────────────────────────────────

function onDocumentPointer(e) {
  if (showOptions.value && !optionsRef.value?.contains(e.target)) showOptions.value = false
}
onMounted(() => document.addEventListener('pointerdown', onDocumentPointer))
onUnmounted(() => document.removeEventListener('pointerdown', onDocumentPointer))

function openProfileFromMenu() {
  optionsBtn.value.focus() // focus returns here once the profile closes
  showOptions.value = false
  showProfile.value = true
}

// Close the profile first, so its confirmation is not stacked on top of it
async function fromProfile(action) {
  showProfile.value = false
  await nextTick()
  await action()
}

async function attempt(action) {
  try { await action() }
  catch (err) { toastStore.error(err.response?.data?.message ?? 'Something went wrong. Please try again.') }
}

async function doDisconnect() {
  showOptions.value = false
  const ok = await confirmAction({
    title: 'Disconnect this chat?',
    message: "It will be hidden for both of you. You can't undo this.",
    confirmText: 'Disconnect',
    danger: true,
  })
  if (ok) await attempt(() => chatStore.disconnect(props.convId))
}

async function doBlock() {
  showOptions.value = false
  const ok = await confirmAction({
    title: `Block ${otherUser.value.name}?`,
    message: "They won't be able to message you or send you a chat request. You can unblock them from your profile.",
    confirmText: 'Block',
    danger: true,
  })
  if (ok) await attempt(() => chatStore.blockUser(props.convId))
}

async function doUnblock() {
  showOptions.value = false
  await attempt(async () => {
    await chatStore.unblockUser(props.convId)
    blockStatus.value = await chatStore.fetchBlockStatus(props.convId)
  })
}
</script>

<style scoped>
.chat-window { flex: 1; min-height: 0; display: flex; flex-direction: column; container-type: inline-size; }

.cw-header {
  display: flex; align-items: center; gap: var(--sp-3); flex-shrink: 0;
  min-height: var(--bar-height); padding: 0 var(--sp-2) 0 var(--sp-4);
  background: var(--surface); border-bottom: 1px solid var(--border);
}
.cw-person { position: relative; flex: 1; min-width: 0; display: flex; align-items: center; gap: var(--sp-3); align-self: stretch; }
.cw-open { position: absolute; inset: var(--sp-1) 0 var(--sp-1) calc(-1 * var(--sp-1)); border-radius: var(--radius-sm); }
.cw-open:hover { background: rgb(12 68 124 / 0.05); }
.cw-info { flex: 1; min-width: 0; }
.cw-name { font-size: var(--text-md); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cw-status { font-size: var(--text-xs); color: var(--text-muted); min-height: 1.125rem; }
.cw-status.online { color: var(--success); font-weight: 600; }
.options { position: relative; }
.options-menu { position: absolute; right: 0; top: calc(100% + var(--sp-1)); z-index: var(--z-menu); }
@media (max-width: 767px) { .cw-header { padding-left: var(--sp-1); gap: var(--sp-2); } }
@media (min-width: 768px) { .back-btn { display: none; } }

.banner { flex-shrink: 0; border-radius: 0; padding: var(--sp-2); text-align: center; }

.thread { flex: 1; min-height: 0; position: relative; display: flex; }
.msg-list { flex: 1; min-width: 0; display: flex; flex-direction: column; overflow-y: auto; overscroll-behavior: contain; overflow-anchor: none; }
.msg-list:focus-visible { outline-offset: -3px; }
/* Readable measure on wide monitors; short threads sit next to the composer */
.msg-content { flex-shrink: 0; width: 100%; max-width: 60rem; margin: auto auto 0; padding: var(--sp-4); display: flex; flex-direction: column; }
@container (max-width: 480px) { .msg-content { padding: var(--sp-3); } }

.sentinel, .loading { display: flex; justify-content: center; padding: var(--sp-4); color: var(--text-subtle); }

.date-sep, .unread-sep { display: flex; justify-content: center; margin: var(--sp-4) 0 var(--sp-1); font-size: var(--text-xs); font-weight: 600; }
.date-sep span { padding: 0.125rem var(--sp-3); border-radius: var(--radius-full); background: var(--border); color: var(--text-muted); }
.unread-sep { align-items: center; gap: var(--sp-3); color: var(--brand); }
.unread-sep::before, .unread-sep::after { content: ''; flex: 1; height: 1px; background: var(--brand-soft-strong); }

.unsent { align-self: flex-end; display: flex; flex-direction: column; align-items: flex-end; max-width: min(80%, 36rem); margin-top: var(--sp-2); }
.unsent-bubble { padding: var(--sp-2) var(--sp-3); border-radius: var(--radius-lg); background: var(--brand); color: var(--on-brand); opacity: 0.8; white-space: pre-wrap; overflow-wrap: anywhere; }
.unsent.failed .unsent-bubble { opacity: 1; background: var(--surface); color: var(--text); border: 1px solid var(--danger); }
.unsent-meta { display: flex; align-items: center; justify-content: flex-end; flex-wrap: wrap; gap: var(--sp-1); font-size: var(--text-xs); color: var(--text-muted); }
.unsent.failed .unsent-meta { color: var(--danger); }
.unsent-meta .btn { padding: 0 var(--sp-2); font-size: var(--text-sm); }

.typing { display: flex; gap: 0.25rem; align-self: flex-start; margin-top: var(--sp-2); padding: 0.75rem; border-radius: var(--radius-lg); background: var(--surface); box-shadow: var(--shadow-sm); }
.typing i { width: 0.4rem; height: 0.4rem; border-radius: 50%; background: var(--text-subtle); animation: bounce 1.2s infinite ease-in-out; }
.typing i:nth-child(2) { animation-delay: 0.2s; }
.typing i:nth-child(3) { animation-delay: 0.4s; }
@keyframes bounce { 30% { transform: translateY(-0.3rem); } 0%, 60%, 100% { transform: none; } }

.jump {
  position: absolute; right: var(--sp-4); bottom: var(--sp-3); z-index: 2;
  display: flex; align-items: center; justify-content: center; gap: var(--sp-1);
  min-width: 2.75rem; height: 2.75rem; padding: 0 0.625rem; border-radius: var(--radius-full);
  background: var(--surface); color: var(--brand); border: 1px solid var(--border); box-shadow: var(--shadow-lg);
}
.unavailable { flex-shrink: 0; padding: var(--sp-4) var(--sp-4) calc(var(--sp-4) + var(--safe-bottom)); text-align: center; color: var(--text-muted); background: var(--surface); border-top: 1px solid var(--border); }
</style>
