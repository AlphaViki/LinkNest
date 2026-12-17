<template>
  <Teleport to="body">
    <TransitionGroup name="toast" tag="div" class="toasts" role="status" aria-live="polite">
      <div v-for="t in toasts" :key="t.id" class="toast" :class="t.type">
        <AppIcon :name="t.type === 'success' ? 'check' : 'alert'" :size="18" />
        {{ t.message }}
      </div>
    </TransitionGroup>
  </Teleport>
</template>

<script setup>
import { storeToRefs } from 'pinia'
import { useToastStore } from '../stores/toast'
import AppIcon from './ui/AppIcon.vue'

// The store replaces this array when a toast expires, so keep the ref itself
const { toasts } = storeToRefs(useToastStore())
</script>

<style scoped>
.toasts {
  position: fixed; top: calc(var(--safe-top) + var(--sp-3)); left: 50%; transform: translateX(-50%);
  z-index: var(--z-toast); display: flex; flex-direction: column; align-items: center; gap: var(--sp-2);
  width: max-content; max-width: min(90vw, 26rem); pointer-events: none;
}
.toast {
  display: flex; align-items: center; gap: var(--sp-2); padding: var(--sp-3) var(--sp-4);
  border-radius: var(--radius-sm); background: var(--text); color: #fff;
  font-size: var(--text-base); box-shadow: var(--shadow-lg);
}
.toast.success { background: var(--success); }
.toast.error   { background: var(--danger); }
.toast-enter-active, .toast-leave-active { transition: opacity 0.2s, transform 0.2s; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateY(-0.75rem); }
</style>
