<template>
  <div class="empty">
    <span class="empty-icon"><AppIcon :name="icon" :size="28" /></span>
    <p class="empty-title">{{ title }}</p>
    <p v-if="text" class="empty-text">{{ text }}</p>
    <slot />
  </div>
</template>

<script setup>
import AppIcon from './AppIcon.vue'
defineProps({
  icon:  { type: String, default: 'chat' },
  title: { type: String, required: true },
  text:  { type: String, default: '' },
})
</script>

<style scoped>
.empty { display: flex; flex-direction: column; align-items: center; gap: var(--sp-1); padding: var(--sp-8) var(--sp-4); margin: auto; max-width: 24rem; text-align: center; }
.empty-icon { display: grid; place-items: center; width: 3.5rem; height: 3.5rem; margin-bottom: var(--sp-2); border-radius: 50%; background: var(--brand-soft); color: var(--brand); }
.empty-title { font-weight: 600; }
.empty-text { font-size: var(--text-sm); color: var(--text-muted); }
.empty > :deep(.btn) { margin-top: var(--sp-3); }
</style>
