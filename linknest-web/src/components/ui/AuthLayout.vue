<template>
  <main class="auth">
    <div class="auth-inner">
      <div class="brand"><span class="mark"><AppIcon name="chat" :size="24" /></span>{{ APP_NAME }}</div>
      <div class="panel card">
        <h1>{{ title }}</h1>
        <p v-if="subtitle" class="subtitle">{{ subtitle }}</p>
        <slot />
      </div>
    </div>
  </main>
</template>

<script setup>
import AppIcon from './AppIcon.vue'
import { APP_NAME } from '../../utils/appName'

defineProps({
  title:    { type: String, required: true },
  subtitle: { type: String, default: '' },
})
</script>

<style scoped>
.auth { flex: 1; min-height: 0; overflow-y: auto; display: flex; padding: var(--sp-4) var(--sp-4) calc(var(--sp-4) + var(--safe-bottom)); }
/* margin:auto centres, yet still scrolls from the top on short screens */
.auth-inner { width: 100%; max-width: 26rem; margin: auto; }
.brand { display: flex; align-items: center; justify-content: center; gap: var(--sp-3); margin-bottom: var(--sp-5); font-size: var(--text-xl); font-weight: 700; color: var(--brand); }
.mark { display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: var(--radius-md); background: var(--brand); color: var(--on-brand); }
.panel { display: flex; flex-direction: column; padding: clamp(1.25rem, 5vw, 2rem); box-shadow: var(--shadow-sm); }
h1 { font-size: var(--text-xl); }
.subtitle { margin-top: var(--sp-1); color: var(--text-muted); }
.panel > :deep(form), .panel > :deep(.stack) { display: flex; flex-direction: column; gap: var(--sp-4); margin-top: var(--sp-5); }
</style>
