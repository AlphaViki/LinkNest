# LinkNest — Phase 5: Notifications, Presence & Real-Time Awareness

**Phase:** 5 of 7  
**Sprint Duration:** Week 7  
**App State at End of Phase:** The app has full real-time social awareness. Users see who is online, when someone was last seen, and receive push notifications when the app is in the background. The email system is connected to a real SMTP provider. All notification triggers across the app are complete.

---

## What Previous Phases Delivered

**Phase 1:** Auth, OTP, device trust, all migrations, PWA shell  
**Phase 2:** Invite system, admin approval, auto-connect  
**Phase 3:** Full text chat, chat requests, read/delivery ticks, admin chat tab  
**Phase 4:** Reactions, reply, unsend, typing indicator, profile, block/disconnect

---

## Goal of This Phase

Make the app feel alive. Users should know who is online, get notified of new messages when they're not looking, and receive emails for important account events. All the "awareness" features are built here so that media sharing in Phase 6 can build on top of them naturally.

---

## Dependencies

- Phase 3: `presence-online` channel infrastructure ready; `last_seen_at` column exists and `UpdateLastSeen` middleware already updates it
- Phase 1: `push_subscriptions` table migrated; `vite-plugin-pwa` installed and configured; VAPID package installed
- Phase 4: profile page exists — push notification opt-in can be shown there
- `.env` mail configuration: switch from `log` driver to real SMTP (Mailgun, Resend, or similar)

---

## What Needs to Be Implemented

### 1. Backend — Presence (Online/Offline)

The `presence-online` channel was defined in Phase 1's `routes/channels.php` but never used by the frontend. This phase activates it.

Channel auth (already exists, verify it):
```php
Broadcast::channel('presence-online', function (User $user) {
    if ($user->isActive()) {
        return ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url];
    }
    return false;
});
```

> **Known design trade-off — global presence:** The `presence-online` channel broadcasts the online status of all active users to all subscribers. This means a user can see that another user is online even if they have no conversation with them. For a closed private friend group of ~100 users this is an acceptable and intentional simplification. If stricter privacy is needed in future, replace global presence with per-conversation presence (each `conversation.{id}` private channel carries presence for its two participants only). This is documented as a post-MVP enhancement option.

**`UpdateLastSeen` middleware** — already updates `last_seen_at` on every request. Verify it is registered globally on all `auth:sanctum` routes.

**Online determination:**
- A user is "online" if `last_seen_at > now() - 2 minutes`
- This is checked via the `is_online` accessor on the `User` model (already defined in Phase 1)

**`UserStatusChanged` broadcast event** — not needed for basic presence. The Pusher presence channel's `pusher:member_added` and `pusher:member_removed` lifecycle events handle this natively. No custom event required.

**Periodic last_seen ping:**
- Vue sends a silent `GET /api/auth/me` ping every 60 seconds while the app is open
- This updates `last_seen_at` via `UpdateLastSeen` middleware without any extra endpoint

### 2. Backend — Push Notifications (VAPID)

**`PushSubscriptionController`**

`POST /api/push/subscribe`
- Accepts `{ endpoint, public_key, auth_token }` from the browser's push subscription object
- Upserts a `push_subscriptions` row for the current user
- One user may have multiple subscriptions (multiple devices) — all are stored

`DELETE /api/push/unsubscribe`
- Deletes the push subscription matching the current user + endpoint
- Called when the user revokes notification permission in the browser

**`SendWebPushNotification` queue job** — on `notifications` queue

Takes `user_id` and notification payload. Fetches all `push_subscriptions` for the user and sends the push to each endpoint using `minishlink/web-push`.

Must implement `$tries = 3`, `$backoff = [10, 30, 60]` — push delivery is network-dependent and transient failures are common.

Handles `410 Gone` responses from the push service by deleting the stale subscription row.

**VAPID keys setup:**
```env
VAPID_PUBLIC_KEY=your_public_key
VAPID_PRIVATE_KEY=your_private_key
```

Generate via: `php artisan webpush:vapid`

### 3. Backend — Notification Triggers

Add `SendWebPushNotification` dispatch to the following places:

| Trigger | Where to add | Notification content |
|---|---|---|
| New message received | `MessageController::store` — dispatch to recipient | `"{sender}: {body preview}"` for text; `"{sender} sent you a photo/video/file"` for media (Phase 6) |
| Chat request received | `ChatRequestController::store` | `"{sender} wants to chat with you"` |
| Chat request accepted | `ChatRequestController::accept` — dispatch to original sender | `"{receiver} accepted your chat request"` |
| Account approved | `AdminController::approve` | `"Your LinkNest account is approved!"` |
| Account rejected | `AdminController::reject` | `"Your LinkNest account was not approved."` |
| New pending user (admin) | `AuthController::register` | `"New user awaiting approval: {name}"` (to admin only) |

**Smart send rule:** Do NOT send a push notification if the recipient is currently online (i.e. `last_seen_at > now() - 2 minutes`). They are already in the app and will see the message via WebSocket.

### 4. Backend — Email Notifications (Real SMTP)

Switch `.env` mail driver from `log` to a real provider. Recommended: **Resend** (free tier, Laravel-native support) or Mailgun.

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.resend.com
MAIL_PORT=465
MAIL_USERNAME=resend
MAIL_PASSWORD=your_api_key
MAIL_FROM_ADDRESS=noreply@linknest.yourdomain.com
MAIL_FROM_NAME=LinkNest
```

Mailable classes to complete (stubs exist from earlier phases):

| Mailable | When sent | Content |
|---|---|---|
| `InviteEmail` | Invite created | Invite URL, inviter name, expiry time |
| `AccountApprovedEmail` | Admin approves user | "Your account is approved, tap to log in" |
| `AccountRejectedEmail` | Admin rejects user | "Your account was not approved" |
| `OtpEmail` | Every new-device login | 6-digit code, 10-minute expiry warning |
| `PasswordChangedEmail` | Password updated | "Your password was changed. If not you, contact admin." |
| `MediaExpiringEmail` | 24hr before `media_expires_at` (Phase 6) | "Media in your chat with {name} expires in 24 hours" |

All emails dispatched to the `emails` queue — non-blocking.

### 5. Backend — Media Expiry Notification Job (Phase 5 setup, triggered in Phase 6)

Create `NotifyMediaExpiring` scheduled command — runs daily at 08:00:
- Finds all messages where `media_expires_at BETWEEN now() AND now() + 24 hours` and `file_path IS NOT NULL` and not yet notified (add `expiry_notified_at` nullable timestamp to messages table)
- Dispatches push notification + email to both sender and recipient
- Sets `expiry_notified_at = now()` to prevent duplicate notifications

This command is created now but only has data to act on after Phase 6 introduces media messages.

### 6. Frontend — Presence (Online/Offline Display)

**In `ConversationItem.vue`** (sidebar):
- Show a green dot on the avatar if the other user is online
- Show "last seen {relative time}" if offline (e.g. "last seen 3 min ago", "last seen yesterday")
- The `is_online` and `last_seen_at` values come from the conversation list API response

**In `ChatWindow.vue`** header:
- Replace the "(stub)" online status text with real online/offline display
- If online: `● Online`
- If offline: `Last seen {relative time}` — updated in real time

**Presence channel subscription in `users.js` Pinia store:**
- On login, subscribe to `presence-online` Echo channel using `Echo.join('presence-online')`
- `.here(users)` — populate `onlineUserIds[]` with the initial list of online users
- `.joining(user)` — add to `onlineUserIds[]`
- `.leaving(user)` — remove from `onlineUserIds[]`
- `ChatWindow.vue` and `ConversationItem.vue` read from `users.onlineUserIds` to determine the dot

```js
// In users.js Pinia store — initPresence()
window.Echo.join('presence-online')
  .here(users => { onlineUserIds.value = users.map(u => u.id) })
  .joining(user => { onlineUserIds.value.push(user.id) })
  .leaving(user => { onlineUserIds.value = onlineUserIds.value.filter(id => id !== user.id) })
```

**60-second ping:**
- In `App.vue` or the auth store: `setInterval(() => api.get('/auth/me'), 60000)` while authenticated
- This keeps `last_seen_at` fresh and maintains presence channel membership

### 7. Frontend — Push Notification Setup

**`usePush.js` composable:**
- `requestPermission()` — calls `Notification.requestPermission()`. If granted, calls `subscribeToVapid()`. If denied, stores the preference and doesn't ask again.
- `subscribeToVapid()` — calls `serviceWorkerRegistration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: VAPID_PUBLIC_KEY })`. Sends the subscription object to `POST /api/push/subscribe`.
- `unsubscribe()` — removes subscription from browser + calls `DELETE /api/push/unsubscribe`

**Prompt timing:**
- Show the notification opt-in prompt in `ProfileView.vue` — after the user has been in the app for their second session
- Do NOT use a browser-native pop-up immediately on login — it is routinely dismissed
- Instead: a banner in the profile page: "Enable notifications to get alerted when you receive a message. [Enable] [Not now]"
- "Not now" dismisses for 7 days (stored in localStorage)

### 8. Frontend — Service Worker Push Handler

In `service-worker.js` (generated by vite-plugin-pwa, extended with custom handlers):

```js
self.addEventListener('push', event => {
  const data = event.data.json();
  self.registration.showNotification(data.title, {
    body: data.body,
    icon: '/icons/icon-192.png',
    badge: '/icons/badge-72.png',
    data: { url: data.url }
  });
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  event.waitUntil(
    clients.openWindow(event.notification.data.url)
  );
});
```

Push notification deep links:
- New message → `/chat/{conversationId}`
- Chat request → `/chat` (sidebar opens with Requests section visible)
- Account approved → `/chat`
- Admin pending user → `/admin/approval`

### 9. Frontend — Notification Badge (App Level)

In `App.vue`:
- Listen for incoming `MessageSent` events across all conversation channels
- If the message is not in the currently active conversation, increment `notifications.unreadCounts[convId]`
- When the user opens a conversation, `clearUnread(convId)` is called
- Total unread count shown in the browser tab title: `(3) LinkNest`
- Bottom nav badge on the Chats tab shows total unread across all conversations

### 10. Frontend — Pinia Store Updates

**`notifications.js`** Pinia store:
- State: `pushSubscription`, `unreadCounts{}` (keyed by convId), `permissionState` (granted/denied/default)
- Actions: `subscribeToPush()`, `unsubscribe()`, `incrementUnread(convId)`, `clearUnread(convId)`, `requestPermission()`
- Computed: `totalUnread`

**`users.js`** additions:
- State: `onlineUserIds[]`
- Actions: `initPresence()` — subscribes to `presence-online`, populates `onlineUserIds`
- Helper: `isOnline(userId)` — returns boolean

---

## What This Phase Does NOT Include

| Feature | Phase |
|---|---|
| Media messages (images, video, files) | Phase 6 |
| Media expiry notifications (data) | Phase 6 (command exists, triggers then) |
| Audio messages | Post-MVP |
| PWA offline caching beyond shell | Phase 7 |
| PWA install prompt | Phase 7 |

---

## How the App Works at End of Phase 5

- Alpha sends a message to Beta while Beta's phone is locked
- Beta's phone shows a push notification: "Alpha: Hey! How are you?"
- Beta taps the notification → app opens to the conversation
- Alpha sees "last seen 2 min ago" in the chat header → updates to "Online" when Beta opens the app
- Beta's sidebar shows Alpha with a green dot (online)
- When Beta closes the app, Alpha sees "last seen just now" then "last seen 1 min ago" etc.

---

## Acceptance Criteria

- [ ] Green dot appears next to online users in sidebar and chat header
- [ ] "Last seen {relative time}" shows correctly for offline users
- [ ] Online/offline status updates in real time without page refresh
- [ ] Push notification arrives on a background device when a new message is sent
- [ ] Tapping the push notification opens the app to the correct conversation
- [ ] Push is NOT sent when the recipient already has the app open (last_seen_at within 2 minutes)
- [ ] Push notification opt-in prompt shows in the profile page — not immediately on login
- [ ] Invite email is delivered (real SMTP) with correct invite URL
- [ ] Account approval email is delivered to the new user
- [ ] OTP email is delivered to the correct address
- [ ] Password change email notification is sent
- [ ] All emails use the queue (`emails` queue worker must be running)
- [ ] Browser tab title shows unread count: `(3) LinkNest`
- [ ] Bottom nav Chats badge shows total unread count

---

*Phase 5 of 7 — LinkNest · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher · AWS S3*
