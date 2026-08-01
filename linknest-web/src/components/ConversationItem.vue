<template>
  <button
    class="conv-item"
    :class="{ active: active, deactivated: otherUser.status !== 2 }"
    @click="$emit('select')"
  >
    <div class="avatar-wrap">
      <div class="avatar">
        <img v-if="otherUser.avatar_url && !otherUser.avatar_url.includes('ui-avatars')"
             :src="otherUser.avatar_url" alt="" class="avatar-img" />
        <span v-else>{{ initials(otherUser.name) }}</span>
      </div>
      <span v-if="online" class="online-dot" title="Online" />
    </div>
    <div class="info">
      <div class="top-row">
        <span class="name">{{ otherUser.name }}</span>
        <span v-if="conv.latest_message" class="time">{{ formatTime(conv.latest_message.created_at) }}</span>
      </div>
      <div class="bottom-row">
        <span class="preview">{{ previewText }}</span>
        <span v-if="conv.unread_count > 0" class="badge">{{ conv.unread_count }}</span>
      </div>
    </div>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { useUsersStore } from '../stores/users'

const props = defineProps({
  conv:   { type: Object, required: true },
  active: { type: Boolean, default: false },
})
defineEmits(['select'])

const usersStore = useUsersStore()
const otherUser  = computed(() => props.conv.other_user)
const online     = computed(() => usersStore.isOnline(otherUser.value?.id))

const previewText = computed(() => {
  const m = props.conv.latest_message
  if (!m)           return `Say hello to ${otherUser.value.name}!`
  if (m.is_deleted) return 'This message was deleted'
  if (m.type === 'text') return m.body ?? ''
  return '📎 Attachment'
})

function initials(name = '') {
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
}

function formatTime(iso) {
  if (!iso) return ''
  const d   = new Date(iso)
  const now = new Date()
  if (d.toDateString() === now.toDateString()) {
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
  }
  return d.toLocaleDateString([], { day: 'numeric', month: 'short' })
}
</script>

<style scoped>
.conv-item {
  display: flex; align-items: center; gap: 0.625rem;
  width: 100%; padding: 0.75rem 1rem;
  background: none; border: none; text-align: left; cursor: pointer;
  transition: background 0.1s;
}
.conv-item:hover   { background: #f3f4f6; }
.conv-item.active  { background: #eff6ff; }
.conv-item.deactivated .name { color: #9ca3af; }

.avatar-wrap { position: relative; flex-shrink: 0; }
.avatar {
  width: 2.75rem; height: 2.75rem; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 0.8125rem; font-weight: 700;
  display: flex; align-items: center; justify-content: center;
  overflow: hidden;
}
.avatar-img { width: 100%; height: 100%; object-fit: cover; }

.online-dot {
  position: absolute; bottom: 1px; right: 1px;
  width: 0.625rem; height: 0.625rem;
  background: #22c55e; border-radius: 50%;
  border: 2px solid white;
}

.info  { flex: 1; min-width: 0; }
.top-row, .bottom-row { display: flex; justify-content: space-between; align-items: baseline; }
.name    { font-weight: 600; font-size: 0.9375rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.time    { font-size: 0.75rem; color: #9ca3af; flex-shrink: 0; margin-left: 0.25rem; }
.preview { font-size: 0.8125rem; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; }
.badge {
  flex-shrink: 0; margin-left: 0.375rem;
  background: #0C447C; color: white;
  font-size: 0.6875rem; font-weight: 700;
  padding: 0.125rem 0.375rem; border-radius: 9999px; min-width: 1.125rem; text-align: center;
}
</style>
