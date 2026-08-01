import { precacheAndRoute, cleanupOutdatedCaches } from 'workbox-precaching'
import { registerRoute } from 'workbox-routing'
import { NetworkOnly, CacheFirst, StaleWhileRevalidate } from 'workbox-strategies'
import { ExpirationPlugin } from 'workbox-expiration'

// Injected by vite-plugin-pwa at build time — app shell
precacheAndRoute(self.__WB_MANIFEST)
cleanupOutdatedCaches()

// API calls: always network, never cache
registerRoute(
  ({ url }) => url.pathname.startsWith('/api/'),
  new NetworkOnly()
)

// S3 signed image URLs: cache for 1 hour (matches URL TTL)
registerRoute(
  ({ url, request }) =>
    request.destination === 'image' &&
    (url.hostname.includes('amazonaws.com') || url.hostname.includes('s3.')),
  new CacheFirst({
    cacheName: 'linknest-s3-images',
    plugins: [
      new ExpirationPlugin({ maxEntries: 100, maxAgeSeconds: 3600 }),
    ],
  })
)

// Static fonts and icons: cache first, long TTL
registerRoute(
  ({ url }) => url.pathname.startsWith('/icons/') || url.pathname.startsWith('/fonts/'),
  new CacheFirst({
    cacheName: 'linknest-static',
    plugins: [
      new ExpirationPlugin({ maxEntries: 40, maxAgeSeconds: 7 * 24 * 3600 }),
    ],
  })
)

// ui-avatars fallback images
registerRoute(
  ({ url }) => url.hostname === 'ui-avatars.com',
  new StaleWhileRevalidate({
    cacheName: 'linknest-avatars',
    plugins: [
      new ExpirationPlugin({ maxEntries: 200, maxAgeSeconds: 24 * 3600 }),
    ],
  })
)

// Push notifications
self.addEventListener('push', event => {
  if (!event.data) return
  const data = event.data.json()
  event.waitUntil(
    self.registration.showNotification(data.title, {
      body:  data.body,
      icon:  '/icons/icon-192.png',
      badge: '/icons/badge-72.png',
      data:  { url: data.url ?? '/' },
    })
  )
})

self.addEventListener('notificationclick', event => {
  event.notification.close()
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(clientList => {
      const url = event.notification.data?.url ?? '/'
      for (const client of clientList) {
        if (client.url.includes(self.location.origin) && 'focus' in client) {
          client.navigate(url)
          return client.focus()
        }
      }
      if (clients.openWindow) return clients.openWindow(url)
    })
  )
})
