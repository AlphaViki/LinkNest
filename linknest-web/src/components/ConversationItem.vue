<template>
  <button
    type="button" class="conv-item"
    :class="{ active, unread: conv.unread_count > 0 }"
    :aria-current="active ? 'true' : undefined"
    @click="$emit('select')"
  >
    <UserAvatar :name="otherUser.name" :src="otherUser.avatar_url" size="lg" :online="online" />
    <span class="info">
      <span class="row">
        <span class="name">{{ otherUser.name }}</span>
        <span v-if="conv.latest_message" class="time">{{ formatListTime(conv.latest_message.created_at) }}</span>
      </span>
      <span class="row">
        <span class="preview"><span v-if="draft" class="draft">Draft: </span>{{ previewText }}</span>
        <span v-if="conv.unread_count > 0" class="count-badge">
          {{ conv.unread_count > 99 ? '99+' : conv.unread_count }}<span class="sr-only"> unread</span>
        </span>
      </span>
    </span>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore }  from '../stores/auth'
import { useChatStore }  from '../stores/chat'
import { useUsersStore } from '../stores/users'
import UserAvatar from './ui/UserAvatar.vue'
import { formatListTime, messagePreview } from '../utils/format'

const props = defineProps({
  conv:   { type: Object, required: true },
  active: { type: Boolean, default: false },
})
defineEmits(['select'])

const authStore  = useAuthStore()
const chatStore  = useChatStore()
const usersStore = useUsersStore()
const otherUser  = computed(() => props.conv.other_user)
const online     = computed(() => usersStore.isOnline(otherUser.value.id))
const draft      = computed(() => !props.active && chatStore.drafts[props.conv.id]?.trim())

const previewText = computed(() => {
  if (draft.value) return draft.value
  const m = props.conv.latest_message
  if (otherUser.value.status !== 2) return 'Account unavailable'
  if (!m) return 'No messages yet'
  return (m.sender_id === authStore.user?.id ? 'You: ' : '') + messagePreview(m)
})
</script>

<style scoped>
.conv-item {
  display: flex; align-items: center; gap: var(--sp-3); text-align: left;
  width: calc(100% - 2 * var(--sp-2)); margin: 0 var(--sp-2); padding: 0.625rem var(--sp-2);
  border-radius: var(--radius-md); transition: background-color 0.1s;
}
.conv-item:hover { background: var(--surface-hover); }
.conv-item.active { background: var(--brand-soft); }
.conv-item:focus-visible { outline-offset: -2px; }
.info { flex: 1; min-width: 0; }
.row { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-2); min-height: 1.375rem; }
.name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.time { flex-shrink: 0; font-size: var(--text-xs); color: var(--text-subtle); font-variant-numeric: tabular-nums; }
.preview { flex: 1; min-width: 0; font-size: var(--text-sm); color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.draft { color: var(--danger); }
.unread .name { font-weight: 750; }
.unread .preview { color: var(--text); font-weight: 600; }
.unread .time { color: var(--brand); font-weight: 600; }
</style>
