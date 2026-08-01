<template>
  <div v-if="reactions.length" class="reaction-row">
    <button
      v-for="r in reactions"
      :key="r.emoji"
      class="reaction-chip"
      :class="{ mine: r.reacted_by_me }"
      :title="r.user_ids.length + ' reaction(s)'"
      @click="$emit('toggle', r.emoji)"
    >
      <span>{{ r.emoji }}</span>
      <span class="count">{{ r.count }}</span>
    </button>
  </div>
</template>

<script setup>
defineProps({
  reactions: { type: Array, default: () => [] },
})
defineEmits(['toggle'])
</script>

<style scoped>
.reaction-row {
  display: flex; flex-wrap: wrap; gap: 0.25rem;
  margin-top: 0.25rem;
}
.reaction-chip {
  display: flex; align-items: center; gap: 0.2rem;
  background: #f3f4f6; border: 1px solid #e5e7eb;
  border-radius: 9999px; padding: 0.125rem 0.5rem;
  font-size: 0.8125rem; cursor: pointer;
  transition: background 0.1s, border-color 0.1s;
}
.reaction-chip:hover { background: #e5e7eb; }
.reaction-chip.mine  { background: #dbeafe; border-color: #93c5fd; }
.count { font-size: 0.75rem; color: #6b7280; }
</style>
