import { ref } from 'vue'
import { defineStore } from 'pinia'

export const useToastStore = defineStore('toast', () => {
  const toasts = ref([])
  let nextId = 0

  function show(message, type = 'info', duration = 4000) {
    const id = ++nextId
    toasts.value.push({ id, message, type })
    setTimeout(() => { toasts.value = toasts.value.filter(t => t.id !== id) }, duration)
  }

  const success = (msg, ms) => show(msg, 'success', ms)
  const error   = (msg, ms) => show(msg, 'error',   ms)
  const info    = (msg, ms) => show(msg, 'info',     ms)

  return { toasts, show, success, error, info }
})
