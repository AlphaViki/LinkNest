<template>
  <div class="reply-preview">
    <div class="reply-bar" />
    <div class="reply-body">
      <span class="reply-name">{{ senderName }}</span>
      <span class="reply-text">{{ previewText }}</span>
    </div>
    <button class="close-btn" @click="$emit('clear')">✕</button>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  message: { type: Object, required: true },
})
defineEmits(['clear'])

const senderName = computed(() =>
  props.message.sender?.name ?? 'Someone'
)

const previewText = computed(() => {
  const m = props.message
  if (m.is_deleted) return 'This message was deleted'
  if (m.type === 'image') return m.file_url ? '📷 Photo' : '📷 Photo (expired)'
  if (m.type === 'video') return m.file_url ? '🎬 Video' : '🎬 Video (expired)'
  if (m.type === 'file')  return m.file_name ? `📎 ${m.file_name}` : '📎 File (expired)'
  if (!m.body) return '📎 Attachment'
  return m.body.length > 80 ? m.body.slice(0, 80) + '…' : m.body
})
</script>

<style scoped>
.reply-preview {
  display: flex; align-items: center; gap: 0.5rem;
  background: #f0f7ff; border-top: 1px solid #bfdbfe;
  padding: 0.5rem 1rem;
}
.reply-bar {
  width: 3px; border-radius: 9999px;
  background: #0C447C; flex-shrink: 0; align-self: stretch;
}
.reply-body {
  flex: 1; min-width: 0; display: flex; flex-direction: column;
}
.reply-name {
  font-size: 0.75rem; font-weight: 600; color: #0C447C;
}
.reply-text {
  font-size: 0.8125rem; color: #6b7280;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.close-btn {
  background: none; border: none; cursor: pointer;
  color: #9ca3af; font-size: 0.875rem; padding: 0.25rem;
  flex-shrink: 0; line-height: 1;
}
.close-btn:hover { color: #6b7280; }
</style>
