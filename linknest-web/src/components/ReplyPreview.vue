<template>
  <div class="reply-preview">
    <AppIcon name="reply" :size="18" />
    <div class="body">
      <div class="name">Replying to {{ senderName }}</div>
      <div class="text">{{ messagePreview(message) }}</div>
    </div>
    <button type="button" class="icon-btn" aria-label="Cancel reply" @click="$emit('clear')"><AppIcon name="close" :size="18" /></button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'
import { messagePreview } from '../utils/format'
import AppIcon from './ui/AppIcon.vue'

const props = defineProps({ message: { type: Object, required: true } })
defineEmits(['clear'])

const authStore  = useAuthStore()
const senderName = computed(() =>
  props.message.sender_id === authStore.user?.id ? 'yourself' : (props.message.sender?.name ?? 'message')
)
</script>

<style scoped>
.reply-preview { display: flex; align-items: center; gap: var(--sp-3); padding: var(--sp-1) var(--sp-1) var(--sp-1) var(--sp-3); border-left: 3px solid var(--brand); border-radius: var(--radius-sm); background: var(--brand-soft); color: var(--brand); }
.body { flex: 1; min-width: 0; font-size: var(--text-sm); }
.name { font-weight: 600; }
.text { color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
</style>
