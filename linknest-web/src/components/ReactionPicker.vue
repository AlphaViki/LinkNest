<template>
  <div class="picker" role="group" aria-label="React">
    <button
      v-for="(label, emoji) in EMOJIS" :key="emoji" type="button" class="emoji"
      :aria-label="label" :aria-pressed="myReactions.includes(emoji)" @click="toggle(emoji)"
    >{{ emoji }}</button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useChatStore } from '../stores/chat'
import { useToastStore } from '../stores/toast'

// The same six the API accepts (ReactionController::ALLOWED_EMOJIS)
const EMOJIS = { '👍': 'Like', '❤️': 'Love', '😂': 'Laugh', '😮': 'Surprised', '😢': 'Sad', '🔥': 'Fire' }

const props = defineProps({
  messageId: { type: Number, required: true },
  convId:    { type: Number, required: true },
  reactions: { type: Array, default: () => [] },
})
const emit = defineEmits(['close'])

const chatStore  = useChatStore()
const toastStore = useToastStore()

const myReactions = computed(() =>
  props.reactions.filter(r => r.reacted_by_me).map(r => r.emoji)
)

async function toggle(emoji) {
  const { messageId, convId } = props
  const action = myReactions.value.includes(emoji) ? 'removeReaction' : 'addReaction'
  emit('close')
  try {
    await chatStore[action](messageId, convId, emoji)
  } catch {
    toastStore.error('Could not update the reaction.')
  }
}
</script>

<style scoped>
.picker { display: flex; justify-content: space-between; padding-bottom: var(--sp-1); margin-bottom: var(--sp-1); border-bottom: 1px solid var(--border); }
.emoji { width: var(--tap); height: var(--tap); border-radius: 50%; font-size: 1.375rem; line-height: 1; }
.emoji:hover { background: var(--surface-hover); }
.emoji[aria-pressed='true'] { background: var(--brand-soft-strong); }
</style>
