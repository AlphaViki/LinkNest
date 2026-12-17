import { onMounted, onUnmounted } from 'vue'

/**
 * iOS keeps the layout viewport at full height when the keyboard opens, which
 * would leave the composer underneath it. While a keyboard is open, size the
 * app to the visual viewport instead. (Android resizes the page itself through
 * `interactive-widget=resizes-content`, where this is a harmless no-op.)
 */
export function useViewportHeight() {
  const vv   = window.visualViewport
  const root = document.documentElement

  function update() {
    if (vv.scale > 1.01) return // pinch-zoom, not a keyboard
    const open = window.innerHeight - vv.height > 120
    root.classList.toggle('keyboard-open', open)
    if (open) {
      root.style.setProperty('--app-height', `${vv.height}px`)
      window.scrollTo(0, 0)
    } else {
      root.style.removeProperty('--app-height')
    }
  }

  onMounted(() => vv?.addEventListener('resize', update))
  onUnmounted(() => vv?.removeEventListener('resize', update))
}
