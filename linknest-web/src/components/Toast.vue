<template>
  <Teleport to="body">
    <TransitionGroup name="toast" tag="div" class="toast-container">
      <div
        v-for="t in toasts"
        :key="t.id"
        class="toast"
        :class="t.type"
        role="alert"
      >
        {{ t.message }}
      </div>
    </TransitionGroup>
  </Teleport>
</template>

<script setup>
import { useToastStore } from '../stores/toast'
const toasts = useToastStore().toasts
</script>

<style scoped>
.toast-container {
  position: fixed; top: 1rem; left: 50%; transform: translateX(-50%);
  z-index: 600; display: flex; flex-direction: column; gap: 0.5rem;
  pointer-events: none; width: max-content; max-width: min(90vw, 360px);
}
.toast {
  padding: 0.625rem 1.125rem; border-radius: 0.5rem;
  font-size: 0.875rem; font-weight: 500; color: white;
  box-shadow: 0 4px 12px rgba(0,0,0,0.18);
  pointer-events: auto;
}
.toast.info    { background: #1f2937; }
.toast.success { background: #16a34a; }
.toast.error   { background: #dc2626; }

.toast-enter-active { transition: all 0.25s ease; }
.toast-leave-active { transition: all 0.2s ease; }
.toast-enter-from   { opacity: 0; transform: translateY(-0.75rem); }
.toast-leave-to     { opacity: 0; transform: translateY(-0.75rem); }
</style>
