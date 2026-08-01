<template>
  <div class="reaction-picker" @mouseleave="$emit('close')">
    <button
      v-for="emoji in EMOJIS"
      :key="emoji"
      class="emoji-btn"
      :class="{ active: myReactions.includes(emoji) }"
      @click="toggle(emoji)"
    >{{ emoji }}</button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useChatStore } from '../stores/chat'

const EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🔥']

const props = defineProps({
  messageId: { type: Number, required: true },
  convId:    { type: Number, required: true },
  reactions: { type: Array, default: () => [] },
})
const emit = defineEmits(['close'])

const chatStore = useChatStore()

const myReactions = computed(() =>
  props.reactions.filter(r => r.reacted_by_me).map(r => r.emoji)
)

async function toggle(emoji) {
  if (myReactions.value.includes(emoji)) {
    await chatStore.removeReaction(props.messageId, props.convId, emoji)
  } else {
    await chatStore.addReaction(props.messageId, props.convId, emoji)
  }
  emit('close')
}
</script>

<style scoped>
.reaction-picker {
  display: flex; gap: 0.25rem;
  background: white; border-radius: 9999px;
  padding: 0.375rem 0.5rem;
  box-shadow: 0 4px 12px rgba(0,0,0,0.15);
  border: 1px solid #e5e7eb;
}
.emoji-btn {
  background: none; border: none; cursor: pointer;
  font-size: 1.25rem; line-height: 1;
  border-radius: 50%; width: 2rem; height: 2rem;
  display: flex; align-items: center; justify-content: center;
  transition: transform 0.1s, background 0.1s;
}
.emoji-btn:hover  { transform: scale(1.25); background: #f3f4f6; }
.emoji-btn.active { background: #dbeafe; }
</style>
