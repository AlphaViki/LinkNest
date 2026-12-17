<template>
  <Teleport to="body">
    <div class="backdrop" @click.self="$emit('close')" @contextmenu.prevent>
      <div ref="menuRef" class="menu" role="dialog" aria-label="Message actions" tabindex="-1" :style="style" @keydown="onKeydown">
        <ReactionPicker :message-id="msg.id" :conv-id="msg.conversation_id" :reactions="msg.reactions ?? []" @close="$emit('close')" />
        <button type="button" class="menu-item" @click="reply"><AppIcon name="reply" /> Reply</button>
        <button v-if="msg.type === 'text'" type="button" class="menu-item" @click="copy"><AppIcon name="copy" /> Copy text</button>
        <button v-if="timeLeft" type="button" class="menu-item is-danger" @click="remove">
          <AppIcon name="trash" /> <span>Delete for everyone <small>{{ timeLeft }} left</small></span>
        </button>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useChatStore } from '../stores/chat'
import { useToastStore } from '../stores/toast'
import { confirmAction } from '../composables/useConfirm'
import { useFocusTrap } from '../composables/useFocusTrap'
import ReactionPicker from './ReactionPicker.vue'
import AppIcon from './ui/AppIcon.vue'

const props = defineProps({
  msg:    { type: Object, required: true },
  anchor: { type: Object, required: true }, // { x, y } in the viewport
})
const emit = defineEmits(['close'])

const authStore  = useAuthStore()
const chatStore  = useChatStore()
const toastStore = useToastStore()
const menuRef = ref(null)
const style   = ref({})

useFocusTrap(menuRef, () => emit('close'))

// Keep the whole menu on screen, whichever corner it was opened from
onMounted(() => {
  const gap = 8
  const { offsetWidth: w, offsetHeight: h } = menuRef.value
  const x = props.anchor.x + w + gap > window.innerWidth ? props.anchor.x - w : props.anchor.x
  const y = props.anchor.y + h + gap > window.innerHeight ? props.anchor.y - h : props.anchor.y
  style.value = {
    left: `${Math.max(gap, Math.min(x, window.innerWidth - w - gap))}px`,
    top:  `${Math.max(gap, Math.min(y, window.innerHeight - h - gap))}px`,
  }
})

function onKeydown(e) {
  if (!['ArrowDown', 'ArrowUp'].includes(e.key)) return
  e.preventDefault()
  const items = [...menuRef.value.querySelectorAll('button')]
  const step  = e.key === 'ArrowDown' ? 1 : -1
  items[(items.indexOf(document.activeElement) + step + items.length) % items.length]?.focus()
}

// ── Delete window: the server allows it for 5 minutes ──────────────────────

const now   = ref(Date.now())
const timer = setInterval(() => { now.value = Date.now() }, 1000)
onUnmounted(() => clearInterval(timer))

const timeLeft = computed(() => {
  if (props.msg.sender_id !== authStore.user?.id) return ''
  const ms = new Date(props.msg.created_at).getTime() + 5 * 60 * 1000 - now.value
  if (ms <= 0) return ''
  return `${Math.floor(ms / 60000)}:${String(Math.floor((ms % 60000) / 1000)).padStart(2, '0')}`
})

// ── Actions ────────────────────────────────────────────────────────────────

function reply() {
  const { msg } = props
  emit('close')
  // After the menu has handed focus back, so the composer keeps it
  setTimeout(() => chatStore.setReplyTo(msg))
}

async function copy() {
  const text = props.msg.body ?? ''
  emit('close')
  try {
    await navigator.clipboard.writeText(text)
    toastStore.success('Copied')
  } catch {
    toastStore.error('Could not copy the text.')
  }
}

async function remove() {
  const { id, conversation_id: convId } = props.msg
  emit('close')
  const ok = await confirmAction({
    title: 'Delete this message?', message: 'It will be removed for both of you.', confirmText: 'Delete', danger: true,
  })
  if (!ok) return
  try {
    await chatStore.deleteMessage(id, convId)
  } catch (err) {
    toastStore.error(err.response?.data?.message ?? 'Could not delete the message.')
  }
}
</script>

<style scoped>
.backdrop { position: fixed; inset: 0; z-index: var(--z-menu); }
.menu { position: absolute; max-width: calc(100vw - 1rem); outline: none; }
small { display: block; font-size: var(--text-xs); color: var(--text-muted); line-height: 1.2; }
</style>
