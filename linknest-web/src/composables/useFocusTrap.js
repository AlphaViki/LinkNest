import { onMounted, onUnmounted, nextTick } from 'vue'

const FOCUSABLE = 'a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'

// Open dialogs, innermost last, so Esc and Tab only ever act on the top one.
const stack = []

/** Keeps focus inside `elRef`, closes on Esc, and returns focus on unmount. */
export function useFocusTrap(elRef, onEscape) {
  const id = Symbol('trap')
  const opener = document.activeElement

  function onKeydown(e) {
    if (stack.at(-1) !== id) return
    if (e.key === 'Escape') { e.preventDefault(); onEscape(); return }
    if (e.key !== 'Tab' || !elRef.value) return
    const items = [...elRef.value.querySelectorAll(FOCUSABLE)].filter(el => el.offsetParent !== null)
    if (!items.length) { e.preventDefault(); return }
    const first = items[0]
    const last  = items.at(-1)
    const inside = elRef.value.contains(document.activeElement)
    if (e.shiftKey && (document.activeElement === first || !inside)) { e.preventDefault(); last.focus() }
    else if (!e.shiftKey && (document.activeElement === last || !inside)) { e.preventDefault(); first.focus() }
  }

  onMounted(async () => {
    stack.push(id)
    document.addEventListener('keydown', onKeydown)
    await nextTick()
    const target = elRef.value?.querySelector('[data-autofocus]') ?? elRef.value
    target?.focus()
  })

  onUnmounted(() => {
    stack.splice(stack.indexOf(id), 1)
    document.removeEventListener('keydown', onKeydown)
    if (opener?.isConnected) opener.focus()
  })
}
