import { nextTick, onUnmounted, watch } from 'vue'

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
    const fromBottom = container ? container.scrollHeight - container.scrollTop : 0

    await onReachTop()
    await nextTick() // the older messages must be in the DOM before measuring

    // Preserve scroll position after prepend
    if (container) container.scrollTop = container.scrollHeight - fromBottom
    loading = false
  }

  function connect() {
    if (observer || !sentinelRef.value) return
    observer = new IntersectionObserver(handleIntersect, {
      root: scrollRef.value ?? null,
      rootMargin: '200px 0px 0px 0px',
    })
    observer.observe(sentinelRef.value)
  }

  function disconnect() {
    observer?.disconnect()
    observer = null
  }

  // The sentinel is only rendered once the first page reports more history, and
  // goes away again at the start of the thread — so follow the element itself.
  watch(sentinelRef, el => { disconnect(); if (el) connect() }, { flush: 'post', immediate: true })
  onUnmounted(disconnect)

  return { connect, disconnect }
}
