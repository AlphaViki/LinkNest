<template>
  <BaseModal title="Profile" @close="$emit('close')">
    <div class="person">
      <UserAvatar :name="user.name" :src="user.avatar_url" size="xl" zoomable />
      <p class="name">{{ user.name }}</p>
      <p class="status" :class="{ online }">{{ statusText }}</p>
    </div>
    <div class="actions">
      <button type="button" class="btn btn-secondary" @click="$emit('disconnect')"><AppIcon name="unlink" :size="18" /> Disconnect</button>
      <button v-if="!blocked" type="button" class="btn btn-danger-quiet" @click="$emit('block')"><AppIcon name="ban" :size="18" /> Block</button>
      <button v-else type="button" class="btn btn-secondary" @click="$emit('unblock')"><AppIcon name="ban" :size="18" /> Unblock</button>
    </div>
  </BaseModal>
</template>

<script setup>
import AppIcon    from './ui/AppIcon.vue'
import BaseModal  from './ui/BaseModal.vue'
import UserAvatar from './ui/UserAvatar.vue'

defineProps({
  user:       { type: Object, required: true },
  statusText: { type: String, default: '' },
  online:     { type: Boolean, default: false },
  blocked:    { type: Boolean, default: false },
})
defineEmits(['close', 'block', 'unblock', 'disconnect'])
</script>

<style scoped>
.person { display: flex; flex-direction: column; align-items: center; text-align: center; }
.name { max-width: 100%; margin-top: var(--sp-3); font-size: var(--text-lg); font-weight: 700; overflow-wrap: anywhere; }
.status { font-size: var(--text-sm); color: var(--text-muted); }
.status.online { color: var(--success); font-weight: 600; }
.actions { display: flex; gap: var(--sp-2); margin-top: var(--sp-5); }
.actions .btn { flex: 1; }
</style>
