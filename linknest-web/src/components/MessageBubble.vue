<template>
  <div
    :class="['bubble-wrap', isMine ? 'mine' : 'theirs']"
    :data-msg-id="msg.id"
    @mouseenter="hovered = true"
    @mouseleave="hovered = false; showPicker = false"
  >
    <!-- Date separator -->
    <div v-if="showDate" class="date-sep">{{ formatDate(msg.created_at) }}</div>

    <!-- Bubble + context trigger -->
    <div
      class="bubble-outer"
      @contextmenu.prevent="onRightClick"
      @touchstart="onTouchStart"
      @touchend="onTouchEnd"
    >
      <!-- Reaction picker trigger (desktop hover) -->
      <button
        v-if="!msg.is_deleted && hovered"
        class="react-trigger"
        :class="isMine ? 'react-trigger-left' : 'react-trigger-right'"
        @click.stop="showPicker = !showPicker"
        title="React"
      >😊</button>

      <!-- Reaction picker popover -->
      <div
        v-if="showPicker"
        class="picker-popover"
        :class="isMine ? 'picker-left' : 'picker-right'"
      >
        <ReactionPicker
          :message-id="msg.id"
          :conv-id="msg.conversation_id"
          :reactions="msg.reactions ?? []"
          @close="showPicker = false"
        />
      </div>

      <!-- The bubble itself -->
      <div
        :ref="el => { if (el) bubbleEl = el }"
        :class="['bubble', isMine ? 'bubble-mine' : 'bubble-theirs', { deleted: msg.is_deleted }]"
      >
        <!-- Reply quote block -->
        <div
          v-if="msg.reply_to && !msg.is_deleted"
          class="reply-quote"
          @click="$emit('scroll-to', msg.reply_to_id)"
        >
          <div class="reply-quote-bar" />
          <div class="reply-quote-body">
            <span class="reply-quote-name">{{ quoteSenderName }}</span>
            <span class="reply-quote-text">{{ quoteText }}</span>
          </div>
        </div>

        <!-- Message body / media -->
        <em v-if="msg.is_deleted" class="deleted-text">This message was deleted</em>
        <template v-else>
          <ImageBubble v-if="msg.type === 'image'" :msg="msg" />
          <VideoBubble v-else-if="msg.type === 'video'" :msg="msg" />
          <FileBubble  v-else-if="msg.type === 'file'"  :msg="msg" />
          <span v-else>{{ msg.body }}</span>
        </template>

        <!-- Timestamp + tick -->
        <div v-if="isMine" class="meta">
          <span class="ts">{{ formatTime(msg.created_at) }}</span>
          <span class="tick" :class="tickClass" aria-hidden="true">{{ tickIcon }}</span>
        </div>
        <div v-else class="meta">
          <span class="ts">{{ formatTime(msg.created_at) }}</span>
        </div>
      </div>

      <!-- Reaction display chips -->
      <ReactionDisplay
        v-if="(msg.reactions ?? []).length"
        :reactions="msg.reactions"
        @toggle="toggleReaction"
      />
    </div>

    <!-- Context menu (unsend + reply) -->
    <div
      v-if="showMenu"
      class="ctx-menu"
      :style="menuStyle"
      v-click-outside="closeMenu"
    >
      <button class="ctx-item" @click="replyToMsg">Reply</button>
      <button
        v-if="isMine && canDelete && !msg.is_deleted"
        class="ctx-item danger"
        @click="confirmDelete"
      >Delete message{{ countdown ? ` (${countdown})` : '' }}</button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onUnmounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useChatStore } from '../stores/chat'
import ReactionPicker  from './ReactionPicker.vue'
import ReactionDisplay from './ReactionDisplay.vue'
import ImageBubble     from './ImageBubble.vue'
import VideoBubble     from './VideoBubble.vue'
import FileBubble      from './FileBubble.vue'

const props = defineProps({
  msg:     { type: Object, required: true },
  prevMsg: { type: Object, default: null },
})
const emit = defineEmits(['scroll-to'])

const authStore = useAuthStore()
const chatStore = useChatStore()

const isMine   = computed(() => props.msg.sender_id === authStore.user?.id)
const hovered  = ref(false)
const showPicker = ref(false)
const showMenu = ref(false)
const menuStyle = ref({})
const bubbleEl  = ref(null)

// ── Date / tick helpers ────────────────────────────────────────────────────

const showDate = computed(() => {
  if (!props.prevMsg) return true
  return new Date(props.msg.created_at).toDateString() !== new Date(props.prevMsg.created_at).toDateString()
})

const tickClass = computed(() => {
  if (props.msg.read_at)      return 'read'
  if (props.msg.delivered_at) return 'delivered'
  return 'sent'
})

const tickIcon = computed(() => {
  if (props.msg.read_at)      return '✓✓'
  if (props.msg.delivered_at) return '✓✓'
  return '✓'
})

// ── Reply quote ────────────────────────────────────────────────────────────

const quoteSenderName = computed(() => {
  const r = props.msg.reply_to
  if (!r) return ''
  return r.sender_id === authStore.user?.id ? 'You' : (props.msg.reply_to_sender_name ?? 'Someone')
})

const quoteText = computed(() => {
  const r = props.msg.reply_to
  if (!r) return ''
  if (r.is_deleted) return 'Original message deleted'
  if (!r.body)      return '📎 Attachment'
  return r.body.length > 60 ? r.body.slice(0, 60) + '…' : r.body
})

// ── Unsend / delete ────────────────────────────────────────────────────────

const canDelete = computed(() => {
  if (!isMine.value) return false
  return new Date(props.msg.created_at) > new Date(Date.now() - 5 * 60 * 1000)
})

const countdown = ref('')
let countdownInterval = null

function startCountdown() {
  function tick() {
    const ms = new Date(props.msg.created_at).getTime() + 5 * 60 * 1000 - Date.now()
    if (ms <= 0) { countdown.value = ''; clearInterval(countdownInterval); return }
    const m = Math.floor(ms / 60000)
    const s = Math.floor((ms % 60000) / 1000)
    countdown.value = `${m}m ${s.toString().padStart(2,'0')}s`
  }
  tick()
  countdownInterval = setInterval(tick, 1000)
}

onUnmounted(() => { if (countdownInterval) clearInterval(countdownInterval) })

// ── Context menu ───────────────────────────────────────────────────────────

function openMenu(x, y) {
  if (isMine.value && canDelete.value && !props.msg.is_deleted) startCountdown()
  showMenu.value = true
  menuStyle.value = { top: y + 'px', left: x + 'px' }
}

function closeMenu() { showMenu.value = false }

function onRightClick(e) {
  openMenu(e.clientX, e.clientY)
}

let touchTimer = null
function onTouchStart(e) {
  touchTimer = setTimeout(() => {
    const t = e.touches[0]
    openMenu(t.clientX, t.clientY)
  }, 500)
}
function onTouchEnd() { clearTimeout(touchTimer) }

function replyToMsg() {
  chatStore.setReplyTo(props.msg)
  closeMenu()
}

async function confirmDelete() {
  closeMenu()
  if (!confirm('Delete this message for everyone?')) return
  await chatStore.deleteMessage(props.msg.id, props.msg.conversation_id)
}

// ── Reactions ──────────────────────────────────────────────────────────────

async function toggleReaction(emoji) {
  const r = (props.msg.reactions ?? []).find(x => x.emoji === emoji)
  if (r?.reacted_by_me) {
    await chatStore.removeReaction(props.msg.id, props.msg.conversation_id, emoji)
  } else {
    await chatStore.addReaction(props.msg.id, props.msg.conversation_id, emoji)
  }
}

// ── Click-outside directive ────────────────────────────────────────────────

const vClickOutside = {
  mounted(el, binding) {
    el._outside = (e) => { if (!el.contains(e.target)) binding.value(e) }
    document.addEventListener('click', el._outside)
  },
  unmounted(el) { document.removeEventListener('click', el._outside) },
}

function formatTime(iso) {
  return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
}

function formatDate(iso) {
  const d = new Date(iso)
  const now = new Date()
  if (d.toDateString() === now.toDateString()) return 'Today'
  const yesterday = new Date(now); yesterday.setDate(now.getDate() - 1)
  if (d.toDateString() === yesterday.toDateString()) return 'Yesterday'
  return d.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long' })
}
</script>

<style scoped>
.bubble-wrap { display: flex; flex-direction: column; position: relative; }
.mine   { align-items: flex-end; }
.theirs { align-items: flex-start; }

.date-sep {
  align-self: center; margin: 0.75rem 0;
  background: #e5e7eb; color: #4b5563;
  font-size: 0.75rem; padding: 0.125rem 0.625rem; border-radius: 9999px;
}

.bubble-outer {
  position: relative; display: flex; flex-direction: column;
  max-width: 70%;
}

/* reaction trigger button */
.react-trigger {
  position: absolute; top: 0.25rem;
  background: white; border: 1px solid #e5e7eb;
  border-radius: 50%; width: 1.75rem; height: 1.75rem;
  cursor: pointer; font-size: 0.875rem;
  display: flex; align-items: center; justify-content: center;
  box-shadow: 0 1px 3px rgba(0,0,0,0.1); z-index: 1;
  transition: opacity 0.1s;
}
.react-trigger-right { right: -2.25rem; }
.react-trigger-left  { left: -2.25rem; }

.picker-popover {
  position: absolute; z-index: 10; bottom: calc(100% + 0.5rem);
}
.picker-right { left: 0; }
.picker-left  { right: 0; }

.bubble {
  padding: 0.5rem 0.75rem;
  border-radius: 1rem; word-break: break-word;
  font-size: 0.9375rem; line-height: 1.5;
  margin-bottom: 0.125rem;
}
.bubble-mine   { background: #0C447C; color: white; border-bottom-right-radius: 0.25rem; }
.bubble-theirs { background: white; color: #111827; border-bottom-left-radius: 0.25rem; box-shadow: 0 1px 2px rgba(0,0,0,0.08); }
.deleted { background: #f3f4f6 !important; color: #6b7280 !important; }
.deleted-text { font-style: italic; }

/* Reply quote block */
.reply-quote {
  display: flex; gap: 0.375rem; align-items: stretch;
  background: rgba(255,255,255,0.15); border-radius: 0.5rem;
  padding: 0.3rem 0.5rem; margin-bottom: 0.375rem;
  cursor: pointer; overflow: hidden;
}
.bubble-theirs .reply-quote { background: #f3f4f6; }
.reply-quote-bar { width: 3px; border-radius: 9999px; background: #60a5fa; flex-shrink: 0; }
.reply-quote-body { display: flex; flex-direction: column; min-width: 0; }
.reply-quote-name { font-size: 0.7rem; font-weight: 700; color: #93c5fd; }
.bubble-theirs .reply-quote-name { color: #0C447C; }
.reply-quote-text { font-size: 0.8rem; opacity: 0.7; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.meta { display: flex; justify-content: flex-end; align-items: center; gap: 0.25rem; margin-top: 0.25rem; }
.ts   { font-size: 0.6875rem; opacity: 0.7; }
.tick { font-size: 0.75rem; }
.tick.sent      { color: #a5c8f5; }
.tick.delivered { color: #a5c8f5; }
.tick.read      { color: #60efff; }

/* Context menu */
.ctx-menu {
  position: fixed; z-index: 100;
  background: white; border: 1px solid #e5e7eb;
  border-radius: 0.5rem; box-shadow: 0 4px 12px rgba(0,0,0,0.15);
  overflow: hidden; min-width: 10rem;
}
.ctx-item {
  display: block; width: 100%;
  padding: 0.625rem 1rem; text-align: left;
  background: none; border: none; cursor: pointer;
  font-size: 0.875rem; color: #111827;
  transition: background 0.1s;
}
.ctx-item:hover { background: #f9fafb; }
.ctx-item.danger { color: #dc2626; }
.ctx-item.danger:hover { background: #fef2f2; }
</style>
