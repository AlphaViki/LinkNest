<template>
  <div class="row" :class="[isMine ? 'mine' : 'theirs', { first, last, 'menu-open': menuOpen }]" :data-msg-id="msg.id">
    <div class="column">
      <div
        class="bubble" :class="{ deleted: msg.is_deleted, media: isVisual }"
        @contextmenu="onContextMenu"
        @touchstart.passive="onTouchStart" @touchmove.passive="cancelPress" @touchend="onTouchEnd" @touchcancel="cancelPress"
      >
        <span class="sr-only">{{ isMine ? 'You' : otherName }}: </span>

        <!-- Reply quote block -->
        <button v-if="msg.reply_to_id && !msg.is_deleted" type="button" class="quote" @click="$emit('scroll-to', msg.reply_to_id)">
          <span class="quote-name">{{ quoteName }}</span>
          <span class="quote-text">{{ quoteText }}</span>
        </button>

        <!-- Message body / media -->
        <em v-if="msg.is_deleted">Message deleted</em>
        <ImageBubble v-else-if="msg.type === 'image'" :msg="msg" />
        <VideoBubble v-else-if="msg.type === 'video'" :msg="msg" />
        <FileBubble  v-else-if="msg.type === 'file'"  :msg="msg" :mine="isMine" />
        <span v-else class="text">{{ msg.body }}</span>

        <!-- Timestamp + tick -->
        <span class="meta">
          <time :datetime="msg.created_at">{{ formatTime(msg.created_at) }}</time>
          <span v-if="isMine && !msg.is_deleted" class="tick" :class="{ read: msg.read_at }">
            <AppIcon :name="msg.read_at || msg.delivered_at ? 'checks' : 'check'" :size="16" />
            <span class="sr-only">{{ receipt }}</span>
          </span>
        </span>
      </div>

      <ReactionDisplay v-if="msg.reactions?.length && !msg.is_deleted" :reactions="msg.reactions" @toggle="toggleReaction" />
    </div>

    <!-- Mouse and keyboard; on touch the same menu opens with a long press -->
    <button v-if="!msg.is_deleted" type="button" class="icon-btn more" aria-label="Message actions" aria-haspopup="dialog" @click="openFrom($event.currentTarget)">
      <AppIcon name="more" :size="18" />
    </button>
  </div>
</template>

<script setup>
import { computed, onUnmounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useChatStore } from '../stores/chat'
import { useToastStore } from '../stores/toast'
import { formatTime, messagePreview } from '../utils/format'
import ReactionDisplay from './ReactionDisplay.vue'
import ImageBubble     from './ImageBubble.vue'
import VideoBubble     from './VideoBubble.vue'
import FileBubble      from './FileBubble.vue'
import AppIcon         from './ui/AppIcon.vue'

const props = defineProps({
  msg:       { type: Object, required: true },
  otherName: { type: String, default: '' },
  first:     { type: Boolean, default: true }, // first in a run from one sender
  last:      { type: Boolean, default: true },
  menuOpen:  { type: Boolean, default: false },
})
const emit = defineEmits(['scroll-to', 'menu'])

const authStore  = useAuthStore()
const chatStore  = useChatStore()
const toastStore = useToastStore()

const isMine   = computed(() => props.msg.sender_id === authStore.user?.id)
const isVisual = computed(() => !props.msg.is_deleted && ['image', 'video'].includes(props.msg.type) && !!props.msg.file_url)
const receipt  = computed(() => {
  if (props.msg.read_at) return 'Read'
  return props.msg.delivered_at ? 'Delivered' : 'Sent'
})

const quoteName = computed(() => {
  const r = props.msg.reply_to
  if (!r) return 'Reply'
  return r.sender_id === authStore.user?.id ? 'You' : props.otherName
})
const quoteText = computed(() => props.msg.reply_to ? messagePreview(props.msg.reply_to) : 'View original message')

// ── Opening the action menu ────────────────────────────────────────────────

function open(x, y) {
  if (!props.msg.is_deleted) emit('menu', { msg: props.msg, anchor: { x, y } })
}

function openFrom(el) {
  const r = el.getBoundingClientRect()
  open(isMine.value ? r.right : r.left, r.bottom)
}

function onContextMenu(e) {
  // Keep the browser's own menu while text is selected
  if (window.getSelection()?.toString()) return
  e.preventDefault()
  open(e.clientX, e.clientY)
}

let pressTimer  = null
let longPressed = false
function onTouchStart(e) {
  const { clientX, clientY } = e.touches[0]
  longPressed = false
  clearTimeout(pressTimer)
  pressTimer = setTimeout(() => { longPressed = true; open(clientX, clientY) }, 450)
}
function cancelPress() { clearTimeout(pressTimer) }
function onTouchEnd(e) {
  cancelPress()
  if (longPressed) e.preventDefault() // no click on whatever is under the finger
}
onUnmounted(cancelPress)

// ── Reactions ──────────────────────────────────────────────────────────────

async function toggleReaction(emoji) {
  const mine = props.msg.reactions.find(x => x.emoji === emoji)?.reacted_by_me
  try {
    await chatStore[mine ? 'removeReaction' : 'addReaction'](props.msg.id, props.msg.conversation_id, emoji)
  } catch {
    toastStore.error('Could not update the reaction.')
  }
}
</script>

<style scoped>
.row { display: flex; align-items: center; gap: var(--sp-1); margin-top: 0.1875rem; border-radius: var(--radius-sm); }
.row.first { margin-top: var(--sp-3); }
.mine { flex-direction: row-reverse; }
.column { display: flex; flex-direction: column; max-width: min(82%, 36rem); min-width: 0; }
.mine .column { align-items: flex-end; }
.theirs .column { align-items: flex-start; }

.bubble {
  --r: 0.375rem;
  max-width: 100%; padding: var(--sp-2) var(--sp-3); border-radius: var(--radius-lg);
  overflow-wrap: anywhere; -webkit-touch-callout: none;
}
.bubble.media { padding: var(--sp-1); }
.mine .bubble { background: var(--brand); color: var(--on-brand); }
.theirs .bubble { background: var(--surface); box-shadow: var(--shadow-sm); }
/* Runs from one sender read as a single block */
.mine:not(.first) .bubble { border-top-right-radius: var(--r); }
.mine:not(.last) .bubble { border-bottom-right-radius: var(--r); }
.theirs:not(.first) .bubble { border-top-left-radius: var(--r); }
.theirs:not(.last) .bubble { border-bottom-left-radius: var(--r); }
.row .bubble.deleted { background: transparent; color: var(--text-muted); box-shadow: none; border: 1px solid var(--border); }
.text { white-space: pre-wrap; }

.meta { float: right; display: inline-flex; align-items: center; gap: 0.1875rem; margin: 0.375rem 0 -0.125rem var(--sp-3); font-size: 0.6875rem; line-height: 1.2; color: var(--text-subtle); font-variant-numeric: tabular-nums; }
.mine .bubble:not(.deleted) .meta { color: var(--on-brand-muted); }
.media .meta { margin: var(--sp-1) var(--sp-2); }
.tick { display: inline-flex; }
.tick.read { color: #7ee2ff; }

.quote { display: flex; flex-direction: column; width: 100%; margin-bottom: 0.375rem; padding: 0.3rem var(--sp-2); border-left: 3px solid var(--brand); border-radius: 0.375rem; background: var(--surface-hover); text-align: left; font-size: var(--text-sm); }
.mine .quote { background: rgb(255 255 255 / 0.14); border-color: var(--on-brand-muted); }
.quote-name { font-weight: 700; }
.quote-text { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

.more { opacity: 0; width: 2rem; height: 2rem; }
.row:hover .more, .more:focus-visible, .menu-open .more { opacity: 1; }

/* Touch: long press replaces the button, and must not start a text selection */
@media (hover: none) {
  .more { display: none; }
  .bubble { user-select: none; -webkit-user-select: none; }
}

.flash { animation: flash 1.6s ease-out; }
@keyframes flash { 0%, 40% { background: var(--brand-soft-strong); } }
</style>
