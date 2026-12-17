<template>
  <div class="reactions">
    <button
      v-for="r in reactions" :key="r.emoji" type="button" class="chip" :aria-pressed="r.reacted_by_me"
      :aria-label="`${r.emoji} ${r.count}. ${r.reacted_by_me ? 'Remove your reaction' : 'React too'}`"
      @click="$emit('toggle', r.emoji)"
    >{{ r.emoji }} <span v-if="r.count > 1">{{ r.count }}</span></button>
  </div>
</template>

<script setup>
defineProps({ reactions: { type: Array, default: () => [] } })
defineEmits(['toggle'])
</script>

<style scoped>
.reactions { position: relative; display: flex; flex-wrap: wrap; gap: var(--sp-1); margin-top: -0.375rem; padding: 0 var(--sp-2); }
.chip { position: relative; display: inline-flex; align-items: center; justify-content: center; gap: 0.25rem; min-width: 2.25rem; min-height: 1.625rem; padding: 0 var(--sp-2); border: 1px solid var(--border); border-radius: var(--radius-full); background: var(--surface); font-size: var(--text-sm); }
.chip[aria-pressed='true'] { background: var(--brand-soft-strong); border-color: var(--brand); }
/* Small to look at, larger to tap */
@media (pointer: coarse) { .chip { min-width: 2.75rem; } .chip::after { content: ''; position: absolute; inset: -0.5rem 0; } }
</style>
