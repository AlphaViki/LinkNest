<template>
  <div class="wrap">
    <input v-bind="$attrs" v-model="model" :type="visible ? 'text' : 'password'" class="input" />
    <button type="button" class="icon-btn" :aria-label="visible ? 'Hide password' : 'Show password'" @click="visible = !visible">
      <AppIcon :name="visible ? 'eyeOff' : 'eye'" />
    </button>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import AppIcon from './AppIcon.vue'

defineOptions({ inheritAttrs: false })
const model   = defineModel({ type: String, default: '' })
const visible = ref(false)
</script>

<style scoped>
.wrap { position: relative; }
.input { padding-right: calc(var(--tap) + var(--sp-1)); }
.icon-btn { position: absolute; right: 0; top: 0; }
</style>
