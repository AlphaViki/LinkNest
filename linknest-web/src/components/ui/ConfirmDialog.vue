<template>
  <BaseModal v-if="pendingConfirm" :key="pendingConfirm.title" :title="pendingConfirm.title" @close="pendingConfirm.resolve(false)">
    <p class="message">{{ pendingConfirm.message }}</p>
    <template #footer>
      <button type="button" class="btn btn-secondary" data-autofocus @click="pendingConfirm.resolve(false)">Cancel</button>
      <button type="button" class="btn" :class="{ 'btn-danger': pendingConfirm.danger }" @click="pendingConfirm.resolve(true)">
        {{ pendingConfirm.confirmText ?? 'Confirm' }}
      </button>
    </template>
  </BaseModal>
</template>

<script setup>
import BaseModal from './BaseModal.vue'
import { pendingConfirm } from '../../composables/useConfirm'
</script>

<style scoped>
.message { color: var(--text-muted); }
</style>
