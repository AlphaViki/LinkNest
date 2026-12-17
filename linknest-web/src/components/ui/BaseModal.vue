<template>
  <Teleport to="body">
    <div class="overlay" @click.self="$emit('close')">
      <div ref="panelRef" class="panel" role="dialog" aria-modal="true" :aria-labelledby="titleId" tabindex="-1">
        <header class="panel-header">
          <h2 :id="titleId">{{ title }}</h2>
          <button type="button" class="icon-btn" aria-label="Close" @click="$emit('close')"><AppIcon name="close" /></button>
        </header>
        <div class="panel-body"><slot /></div>
        <footer v-if="$slots.footer" class="panel-footer"><slot name="footer" /></footer>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, useId } from 'vue'
import AppIcon from './AppIcon.vue'
import { useFocusTrap } from '../../composables/useFocusTrap'

defineProps({ title: { type: String, required: true } })
const emit = defineEmits(['close'])

const titleId  = useId()
const panelRef = ref(null)
useFocusTrap(panelRef, () => emit('close'))
</script>

<style scoped>
.overlay {
  position: fixed; inset: 0 0 auto; height: var(--app-height); z-index: var(--z-modal);
  display: flex; align-items: flex-end; justify-content: center;
  padding-top: calc(var(--safe-top) + var(--sp-6)); background: rgb(23 33 43 / 0.5);
}
/* Phones: bottom sheet, within thumb reach. Larger screens: centred dialog. */
.panel {
  display: flex; flex-direction: column; width: 100%; max-height: 100%;
  background: var(--surface); border-radius: var(--radius-lg) var(--radius-lg) 0 0;
  padding-bottom: var(--safe-bottom); box-shadow: var(--shadow-lg); outline: none;
  animation: rise 0.2s ease-out;
}
.panel-header { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-2); padding: var(--sp-3) var(--sp-3) var(--sp-2) var(--sp-5); }
.panel-header h2 { font-size: var(--text-lg); }
.panel-body { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: var(--sp-2) var(--sp-5) var(--sp-5); }
.panel-footer { display: flex; justify-content: flex-end; gap: var(--sp-2); padding: 0 var(--sp-5) var(--sp-5); }

@media (min-width: 600px) {
  .overlay { align-items: center; padding: var(--sp-6); }
  .panel { max-width: 28rem; border-radius: var(--radius-lg); }
}
@keyframes rise { from { transform: translateY(1.5rem); opacity: 0; } }
</style>
