# LinkNest — Phase 7: PWA Polish & Production Readiness

**Phase:** 7 of 7  
**Sprint Duration:** Week 10  
**App State at End of Phase:** The application is production-ready. It works offline (showing cached chat history and a clear offline banner), can be installed as a native-feeling app on any device, has a polished mobile layout with proper bottom navigation, loads messages incrementally as the user scrolls, and has passed end-to-end testing on both mobile and desktop. This is the deployable MVP.

---

## What Previous Phases Delivered

**Phase 1:** PWA manifest configured, service worker set to cache-first for app shell, app is installable. Pusher configured as the WebSocket broadcast driver.
**Phase 2:** User onboarding complete
**Phase 3:** Full text chat, WebSocket reconnect + catch-up via Pusher
**Phase 4:** Reactions, reply, unsend, typing, profile, block
**Phase 5:** Push notifications, presence, real SMTP
**Phase 6:** Image, video, file sharing with S3 and 7-day expiry

---

## Goal of This Phase

The app already works well. This phase makes it feel native, behave correctly offline, and handle edge cases that only appear when users actually start using it daily. No new features are introduced — this is about quality, polish, and production stability.

---

## Dependencies

- All previous phases complete
- `vite-plugin-pwa` installed and configured from Phase 1
- Service worker exists but only caches the app shell
- Offline banner component skeleton exists from Phase 1 setup

---

## What Needs to Be Implemented

### 1. Service Worker — Full Caching Strategy

Extend the service worker via `vite-plugin-pwa` workbox configuration:

**Cache First (long-lived):**
- App shell: HTML, CSS, JS bundles, fonts, icons, manifest
- Static assets: `/icons/*`, `/fonts/*`
- Avatars from S3: cache for 24 hours (keyed by URL)

**Network First (fresh data preferred):**
- All `/api/*` requests — never served from cache
- WebSocket connections — handled natively, not by service worker

**Cache on success (runtime caching):**
- Already-loaded images from S3 signed URLs — cached by the signed URL key for 1 hour (matching the URL TTL)
- Voice notes and videos: **not cached** — too large and have short expiry; load on demand only

**Important:** API responses are never cached. If the network is unavailable, API calls fail gracefully — the UI shows the cached last state and an offline banner, but does not attempt to serve stale API data.

### 2. Offline Behaviour

**`OfflineBanner.vue`** — sticky bar at the top of the app:
- Shown when `navigator.onLine === false` OR when the WebSocket connection is disconnected
- Content: `"You are offline. Messages will send when reconnected."`
- Hides automatically when connectivity is restored
- Uses `window.addEventListener('online')` and `window.addEventListener('offline')` events
- Also listens to Echo connection state events: `connected`, `disconnected`

**Cached chat history:**
- When the app loads offline, previously loaded conversations are shown from the Pinia store (which was populated during the last online session)
- Messages persist in Pinia state across navigation within the session
- A subtle "Showing cached messages" indicator is shown if the conversation could not refresh from the API

**Message send while offline:**
- In Phase 3, sending a message while offline fails silently
- In Phase 7: detect offline state before attempting send
- Show error: `"You're offline. Your message will be sent when you reconnect."`
- Queue the unsent message in `sessionStorage` as a pending draft
- On reconnect, prompt the user: `"Send queued message?"` — do NOT auto-send (user should confirm)
- Note: Full background sync (IndexedDB + Background Sync API) is post-MVP. This is a lightweight sessionStorage approach.

### 3. PWA Install Prompt

**`InstallBanner.vue`** component:
- Captures the `beforeinstallprompt` browser event globally in `App.vue` and stores it
- Shown only on the user's **second or later visit** (check a localStorage flag `hasVisited`)
- Displayed as a subtle bottom sheet on mobile, a small banner on desktop
- Content: `"Add LinkNest to your home screen for faster access."` with `[Install]` and `[Not now]` buttons
- On `[Install]`: call `event.prompt()` — shows the native browser install dialog
- On `[Not now]`: dismiss and set a localStorage flag `installDismissedAt = now()` — don't show again for 7 days
- Works on Android Chrome and desktop Chrome/Edge
- iOS Safari: show a custom sheet explaining "Tap the Share button, then 'Add to Home Screen'" (no `beforeinstallprompt` on iOS)

**iOS detection:**
```js
const isIos = /iphone|ipad|ipod/.test(navigator.userAgent.toLowerCase())
const isInStandaloneMode = window.matchMedia('(display-mode: standalone)').matches
if (isIos && !isInStandaloneMode) { showIosInstallInstructions() }
```

### 4. Mobile Layout Polish

**Bottom Navigation Bar (mobile only — `< 768px`):**

Three tabs with icons and labels:

| Tab | Icon | Badge |
|---|---|---|
| Chats | Chat bubble | Total unread messages (red pill) |
| Requests | Person + plus | Pending incoming chat requests count |
| Invite | Person + envelope | None |

The bottom nav is always visible on mobile. On desktop it is hidden — the sidebar navigation takes its place.

**`Chats` tab:** Opens `ChatView.vue` with the sidebar conversation list  
**`Requests` tab:** Opens `ChatView.vue` scrolled to the Requests section  
**`Invite` tab:** Opens `InviteModal.vue` directly

**Mobile-specific layout rules:**
- Sidebar is full-screen on mobile — conversation list IS the home screen
- Tapping a conversation slides to the `ChatWindow` full-screen with a back arrow in the header
- Back arrow returns to the sidebar (conversation list)
- The bottom nav is hidden when a `ChatWindow` is open (only the back arrow is shown)
- `ProfileView.vue` accessible from a profile icon in the sidebar header — not in the bottom nav

**Touch interactions:**
- Long-press on a message (mobile): opens context menu (Reply, React, Delete if own and within 5 min)
- Swipe right on a message: activates reply (quick reply UX)
- Pull down to refresh in the conversation list: re-fetches conversations
- Swipe left on a conversation item: reveals "Disconnect" shortcut action

### 5. Infinite Scroll (Upward Message Pagination)

This was listed in Phase 3 but only the API cursor-based pagination was implemented. The frontend infinite scroll component is built here.

**`useInfiniteScroll.js` composable:**
- Attaches an `IntersectionObserver` to a sentinel element at the top of the message list
- When the sentinel becomes visible (user scrolled to top): calls `loadMoreMessages(convId)`
- `loadMoreMessages` calls `GET /api/conversations/{id}/messages?before={oldestMessageId}&limit=50`
- Prepends the returned messages to the top of the message list
- If `has_more = false`: removes the sentinel — no more loading
- Maintains scroll position after prepending (uses `scrollHeight` diff to avoid jump)

**Loading indicator:** A small spinner at the top of the message list while loading older messages. Hidden when `has_more = false`.

### 6. App Icons & Splash Screens

Create all required PWA icons:

| File | Size | Purpose |
|---|---|---|
| `/public/icons/icon-192.png` | 192×192 | Android home screen |
| `/public/icons/icon-512.png` | 512×512 | Splash screen, Play Store |
| `/public/icons/icon-512-maskable.png` | 512×512 | Android adaptive icon |
| `/public/icons/badge-72.png` | 72×72 | Push notification badge (monochrome) |
| `/public/icons/apple-touch-icon.png` | 180×180 | iOS home screen |

All icons should use the LinkNest brand color (`#0C447C`) as background with a simple chat-bubble icon in white.

### 7. Session-Expired UX Polish

The Axios 401 interceptor was defined in Phase 1. This phase ensures the UX is complete:

- When a 401 occurs mid-session: immediately clear token from store + localStorage
- Save the current route path to `sessionStorage` as `postLoginRedirect`
- Show a toast: "Your session expired. Please log in again."
- Redirect to `/login`
- After successful re-login + OTP: redirect to the path saved in `postLoginRedirect`
- If the user had unsent message text: it was saved to `sessionStorage` in the MessageInput blur handler — restore it after returning to the conversation

### 8. Error Boundaries & Empty States

Add proper empty states and error messages throughout the app:

| Situation | Message shown |
|---|---|
| Conversation list empty | `"No chats yet. Tap + to start a new conversation or invite a friend."` |
| No users available for new chat | `"You're connected with everyone! Invite more friends."` |
| No incoming requests | `"No pending requests."` |
| Failed to load messages | `"Could not load messages. Tap to retry."` with retry button |
| Network error on send | `"Message failed to send. Tap to retry."` with the message shown in an error state |
| Media upload error | `"Upload failed — tap to retry"` on the preview |
| 410 on media download | `"This media has expired and can no longer be downloaded."` |

### 9. Performance & Polish

**Virtualised message list:**
- For conversations with many messages (200+), rendering all bubbles causes lag
- Use `vue-virtual-scroller` or a manual windowing approach for the message list
- Only render messages visible in the viewport ± a buffer of 20 above/below

**Image lazy loading:**
- Image thumbnails in chat bubbles use `loading="lazy"` on the `<img>` tag
- Images outside the viewport are not fetched until they scroll into view

**Debounce and throttle:**
- The typing event is already debounced (Phase 4)
- Scroll event for infinite scroll uses `IntersectionObserver` (no scroll listener needed)
- Search inputs in the sidebar and admin tabs are debounced at 300ms

**Smooth animations:**
- New message bubbles slide in from the bottom (CSS `transform` + `opacity` transition)
- Request cards fade out on accept/reject
- Notification toasts slide in from the top and auto-dismiss after 3 seconds

### 10. End-to-End Testing

Test the following flows manually on both **Android Chrome (mobile)** and **Desktop Chrome**:

**Auth flow:**
- [ ] Login with correct credentials on new browser → OTP required
- [ ] Enter correct OTP → trusted session created
- [ ] Login again on same browser → OTP skipped
- [ ] Login on a second browser → first browser session revoked

**User lifecycle:**
- [ ] Invite a new user → registration → pending → admin approval → active
- [ ] Approved user appears in inviter's sidebar immediately

**Chat:**
- [ ] Send text message → delivered in real time
- [ ] Delivery tick: single → double grey → double blue
- [ ] React to message → both sides update
- [ ] Reply to a message → quoted block shows correctly
- [ ] Unsend within 5 minutes → tombstone on both sides
- [ ] Type in input → other user sees "typing..."
- [ ] Disconnect from network → offline banner shows → reconnect → missed messages appear

**Media (Phase 6 regression):**
- [ ] Send image → recipient sees thumbnail
- [ ] Tap thumbnail → lightbox opens
- [ ] Download image → original filename downloaded
- [ ] Send file → file card shows with download button

**PWA:**
- [ ] App is installable from browser prompt
- [ ] Installed app opens correctly on second launch
- [ ] Offline: app shell loads, cached conversations visible, offline banner shown
- [ ] Push notification arrives on background device
- [ ] Tapping push notification deep-links to correct conversation

---

## What This Phase Does NOT Include

| Feature | Note |
|---|---|
| Audio / voice notes | Post-MVP (lowest priority, as specified) |
| Full background sync (IndexedDB) | Post-MVP |
| E2E encryption | Post-MVP |
| Voice/video calls | Post-MVP |
| Message search | Post-MVP |
| Dark/light mode toggle | Post-MVP |
| Trusted device management UI | Post-MVP |

---

## Production Deployment Checklist

Before going live, verify:

**Environment & secrets**
- [ ] `.env` production values set: real S3 keys, real SMTP, strong `APP_KEY`, `APP_DEBUG=false`
- [ ] `FILESYSTEM_DISK=s3` confirmed in production `.env`
- [ ] `BROADCAST_CONNECTION=pusher` with real Pusher credentials (not local placeholder values)
- [ ] `PUSHER_APP_CLUSTER` set to the correct region (e.g. `ap2` for Asia)
- [ ] VAPID keys generated and set in production `.env`
- [ ] Admin password changed from the seeder default

**SSL & web server**
- [ ] SSL certificate installed (Let's Encrypt via Certbot)
- [ ] Nginx configured with HTTPS redirect and SPA fallback — no `/ws` WebSocket proxy needed (Pusher handles WebSocket externally)

```nginx
server {
    listen 443 ssl;
    server_name linknest.yourdomain.com;

    root /var/www/linknest-web/dist;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }

    location /api {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
    }
    # No /ws block needed — Pusher WebSocket is external
}
```

**Process management (Supervisor)**
- [ ] Supervisor managing `queue:work` only — no Reverb process needed

```ini
[program:linknest-queue]
command=php /var/www/linknest-api/artisan queue:work --queue=emails,notifications,default --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
numprocs=2
```

**Database & performance**
- [ ] MySQL `max_connections` set to at least 200 in `my.cnf` — default 151 can be exhausted at 100 concurrent users
  ```ini
  [mysqld]
  max_connections = 200
  ```
- [ ] PHP-FPM `pm.max_children` set proportionally (recommend 20–30 for a 2GB VPS)
- [ ] `php artisan config:cache && php artisan route:cache && php artisan view:cache` run after deployment
- [ ] All scheduled commands registered in `routes/console.php` (Laravel 11 style) or `Console/Kernel.php`

**AWS S3**
- [ ] S3 bucket lifecycle rule confirmed in AWS console (8-day expiry on `media/` prefix)
- [ ] IAM user has minimal permissions — only `media/` and `avatars/` prefixes on the production bucket

**Horizon**
- [ ] Laravel Horizon running and accessible at `/horizon` (restrict access to admin IP in production)
- [ ] Horizon configured to alert on failed jobs — monitor `failed_jobs` table

**Pusher fallback note (documented trade-off)**
> If Pusher pricing ever becomes a concern at scale, switching to a self-hosted alternative is a 4-line `.env` change. Soketi (free, Pusher-protocol compatible, self-hosted) or Laravel Reverb are both drop-in replacements. No application code changes are required — only `.env` credentials.

---

## How the App Works at End of Phase 7

LinkNest is a complete, production-deployable PWA. Users can:
- Install it on Android or iOS home screen
- Log in securely with OTP on any new device
- Invite friends, who register and get approved through the admin
- Chat in real time with text, images, videos, and files via Pusher WebSocket
- React, reply, unsend, and see typing indicators
- See who is online and when friends were last seen
- Receive push notifications when they're not in the app
- Scroll back through full conversation history with lazy loading
- Use the app offline with a cached view and offline indicator
- Download media before it auto-expires after 7 days

---

*Phase 7 of 7 — LinkNest (MVP Complete) · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher · AWS S3 · vite-plugin-pwa*
