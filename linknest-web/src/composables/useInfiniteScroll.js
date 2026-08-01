import { onMounted, onUnmounted, watch } from 'vue'

/**
 * Attaches an IntersectionObserver to a sentinel element at the top of a
 * scroll container. When the sentinel becomes visible (user scrolled to top),
 * invokes `onReachTop`. Maintains scroll position after the caller prepends
 * older content, so the viewport does not jump.
 *
 * @param {Ref<HTMLElement>} sentinelRef  the top sentinel element
 * @param {Ref<HTMLElement>} scrollRef    the scroll container
 * @param {() => Promise<void>} onReachTop loader; prepends older messages
 * @param {Ref<boolean>} hasMore          when false, the observer disconnects
 */
export function useInfiniteScroll(sentinelRef, scrollRef, onReachTop, hasMore) {
  let observer = null
  let loading  = false

  async function handleIntersect(entries) {
    if (!entries[0].isIntersecting || loading || !hasMore.value) return
    loading = true

    const container = scrollRef.value
    const prevHeight = container ? container.scrollHeight : 0

    await onReachTop()

    // Preserve scroll position after prepend
    if (container) {
      const newHeight = container.scrollHeight
      container.scrollTop += newHeight - prevHeight
    }
    loading = false
  }

  function connect() {
    if (observer || !sentinelRef.value) return
    observer = new IntersectionObserver(handleIntersect, {
      root: scrollRef.value ?? null,
      threshold: 0.1,
    })
    observer.observe(sentinelRef.value)
  }

  function disconnect() {
    observer?.disconnect()
    observer = null
  }

  onMounted(connect)
  onUnmounted(disconnect)

  // Stop observing once there is nothing more to load
  watch(hasMore, val => { if (!val) disconnect() })

  return { connect, disconnect }
}
