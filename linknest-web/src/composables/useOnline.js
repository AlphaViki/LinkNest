import { ref } from 'vue'

// Shared across the app; the listeners live as long as the page does.
const online = ref(navigator.onLine)
window.addEventListener('online',  () => { online.value = true })
window.addEventListener('offline', () => { online.value = false })

export function useOnline() { return online }
