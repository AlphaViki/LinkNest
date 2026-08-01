# LinkNest — Phase 3: Core Chat (Text Messaging & Connections)

**Phase:** 3 of 7  
**Sprint Duration:** Week 4–5  
**App State at End of Phase:** Users can send and receive real-time text messages. The two-tier connection system (invite auto-connect + chat request) is fully working. Conversations appear in the sidebar. Read receipts and delivery ticks work. The admin can view all conversations in read-only mode. This is the first phase where the app genuinely feels like a chat application.

---

## What Previous Phases Delivered

**Phase 1:**
- Full auth + OTP + device trust
- All migrations, all models stubbed
- Navigation guards, Pinia auth store, PWA shell

**Phase 2:**
- Invite send, registration via token, admin approval
- Auto-connect between inviter and approved invitee
- Admin dashboard: Approval tab, Users tab, Invites tab
- `PendingUserRegistered` and `ConversationStarted` broadcast events working

---

## Goal of This Phase

Deliver the core chat loop: a user can open a conversation, type a message, send it, and the recipient sees it in real time. The connection system (who can chat with whom) is fully enforced. The admin chat moderation tab is completed.

---

## Dependencies

- Phase 1: auth, migrations, models, WebSocket infrastructure
- Phase 2: active users exist, auto-connect creates the first conversation on approval
- `conversations`, `messages`, `chat_requests` tables already migrated
- `Conversation`, `Message`, `ChatRequest` models already exist with relationship stubs
- Pusher is configured from Phase 1 — no local WebSocket process needed
- `presence.{userId}` channel already authorized in Phase 2

---

## What Needs to Be Implemented

### 1. Backend — Conversation API

**`ConversationController`**

`GET /api/conversations`
- Returns all conversations for the current user (where `user1_id = me` OR `user2_id = me`)
- Excludes conversations where `disconnected_at IS NOT NULL`
- For each conversation, includes:
  - The other user's public profile (`id`, `name`, `avatar_url`, `last_seen_at`, `is_online`)
  - `latest_message` — the most recent message (type, body preview, `created_at`, `sender_id`)
  - `unread_count` — count of messages where `sender_id != me` AND `read_at IS NULL`
  - `origin` — how the conversation was created (invite / request / admin)
- Ordered by latest message `created_at` desc, then by conversation `created_at` desc for conversations with no messages yet

`POST /api/conversations`
- Auth: admin only (regular users cannot create conversations directly — they use chat requests)
- Accepts `{ user_id }`
- Uses `Conversation::between(adminId, userId)` — creates or retrieves the existing conversation
- Returns the conversation object

> **Race condition guard on `Conversation::between()`:** Two simultaneous requests can both pass the `find` check before either executes the `create`, producing a duplicate row or a 500 error. The implementation must handle this:
> ```php
> public static function between(int $a, int $b): self
> {
>     [$user1, $user2] = $a < $b ? [$a, $b] : [$b, $a];
>     try {
>         return static::firstOrCreate(
>             ['user1_id' => $user1, 'user2_id' => $user2]
>         );
>     } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
>         // Concurrent request already created the row — fetch and return it
>         return static::where('user1_id', $user1)
>             ->where('user2_id', $user2)
>             ->firstOrFail();
>     }
> }
> ```
> The `UNIQUE(user1_id, user2_id)` constraint is the true guard. The catch is a safe fallback for the race window.

`GET /api/conversations/{id}`
- Returns single conversation details including the other user's profile
- Validates that the requesting user is a participant

### 2. Backend — Message API

**`MessageController`**

`GET /api/conversations/{id}/messages`
- Validates requesting user is a participant
- Cursor-based pagination — params: `before={message_id}` (scroll up) and `after={message_id}` (reconnect catch-up)
- Default: returns 50 most recent messages (newest last, for correct chat display order)
- Returns:
```json
{
  "success": true,
  "data": [ ...messages ],
  "meta": { "next_cursor": 94, "has_more": true }
}
```
- Each message includes: `id`, `conversation_id`, `sender_id`, `type`, `body`, `delivered_at`, `read_at`, `deleted_at`, `created_at`
- Soft-deleted messages included but with `body = null` and `is_deleted = true` (for tombstone display)

> **Cursor query efficiency:** Always apply `WHERE created_at < now() - interval 7 days` filters before cursor pagination when relevant. Use `chunk(500)` for any bulk operations on the messages table rather than loading all rows — this prevents table lock contention as the table grows.

`POST /api/conversations/{id}/messages`
- Validates participant
- Phase 3 accepts only `type = text` and `body` (max 5000 chars)
- Creates `messages` row
- Broadcasts `MessageSent` event on `conversation.{id}` channel
- Returns the created message object

`POST /api/conversations/{id}/messages/read`
- Bulk marks all unread messages from the other user as `read_at = now()`
- Note: `media_expires_at` is NOT set here yet (no media in Phase 3) — that logic added in Phase 6
- Broadcasts `MessageRead` event on `conversation.{id}` channel

`POST /api/messages/{id}/delivered`
- Sets `delivered_at = now()` on a single message
- Validates the requesting user is the recipient (not the sender)
- Broadcasts `MessageDelivered` event on `conversation.{id}` channel

### 3. Backend — Chat Request System

**`ChatRequestController`**

`GET /api/users/available`
- Returns active chat users that the current user can send a request to
- Excludes: self, admin, already connected users (conversation exists), users with a pending outgoing request, users in 7-day cooling period, deactivated/pending/rejected users

`GET /api/chat-requests`
- Returns all incoming pending requests (`receiver_id = me`, `status = 0`)
- Includes sender's public profile

`GET /api/chat-requests/sent`
- Returns all outgoing requests sent by the current user

`POST /api/chat-requests`
- Accepts `{ receiver_id }`
- Validates receiver is in the "available" pool
- Checks for reverse pending request — if Gamma already sent Beta a request, auto-accept both and create conversation
- Creates `chat_requests` row with `status = 0 (pending)`, `expires_at = now() + 30 days`
- Broadcasts `ChatRequestReceived` to `presence.{receiver_id}`
- Returns `{ success: true, data: { request } }`

`POST /api/chat-requests/{id}/accept`
- Validates the requesting user is the receiver
- Sets `status = 1 (accepted)`, `responded_at = now()`
- Creates `conversations` row (`origin = request`)
- Broadcasts `ChatRequestAccepted` to `presence.{sender_id}`
- Broadcasts `ConversationStarted` to both `presence.{sender_id}` and `presence.{receiver_id}`
- Returns the new conversation object

`POST /api/chat-requests/{id}/reject`
- Validates the requesting user is the receiver
- Sets `status = 2 (rejected)`, `responded_at = now()`
- No notification to sender (silent rejection)
- Returns `{ success: true }`

**`ExpireChatRequests` scheduled command** — runs daily at 03:00
- Sets `status = 3 (expired)` on requests where `expires_at < now()` and `status = 0 (pending)`

> **Why status 3 not status 2:** Status 2 means "actively rejected by the receiver". Status 3 means "timed out with no response". These are distinct states — a user who never responded is different from one who deliberately declined. Using separate codes preserves this distinction for analytics, future UI ("request expired"), and debugging. Update the `chat_requests` migration to use `status` tinyint with values 0=pending, 1=accepted, 2=rejected, 3=expired. Update all availability checks to exclude status 2 AND status 3.

### 4. Backend — Broadcast Events (Phase 3)

All events implement `ShouldBroadcastNow` (or queued — configurable via env).

`MessageSent` → `conversation.{id}` (private channel)
```json
{
  "id": 42, "conversation_id": 7, "sender_id": 3,
  "type": "text", "body": "Hey!", "reply_to_id": null,
  "file_url": null, "delivered_at": null, "read_at": null,
  "reactions": [],
  "sender": { "id": 3, "name": "Alpha", "avatar_url": "..." },
  "created_at": "2025-06-01T10:30:00Z"
}
```

`MessageDelivered` → `conversation.{id}` (private channel)
```json
{ "message_id": 42, "delivered_at": "2025-06-01T10:30:05Z" }
```

`MessageRead` → `conversation.{id}` (private channel)
```json
{ "conversation_id": 7, "read_by_user_id": 5, "read_at": "2025-06-01T10:31:00Z" }
```

`ChatRequestReceived` → `presence.{receiver_id}` (private channel)
```json
{ "request_id": 5, "sender": { "id": 3, "name": "Beta", "avatar_url": "..." }, "created_at": "..." }
```

`ChatRequestAccepted` → `presence.{sender_id}` (private channel)
```json
{ "request_id": 5, "conversation_id": 12, "receiver": { "id": 7, "name": "Gamma", "avatar_url": "..." } }
```

### 5. Backend — Channel Authorization (routes/channels.php)

Add the `conversation.{conversationId}` channel authorization:
- Only authenticated users who are participants in that conversation can subscribe

```php
Broadcast::channel('conversation.{conversationId}', function (User $user, int $conversationId) {
    $c = Conversation::find($conversationId);
    return $c && ($c->user1_id === $user->id || $c->user2_id === $user->id)
               && is_null($c->disconnected_at);
});
```

> **Channel naming convention:** Always define channels in `channels.php` using the logical name without `private-` prefix (e.g. `conversation.{id}`). Always subscribe in Vue using `Echo.private('conversation.' + id)` — Echo prepends `private-` automatically. The broadcast event classes must reference the channel as `'conversation.' . $this->conversationId`. Never write `private-conversation.{id}` anywhere — that is the internal wire format, not the application name.

### 6. Backend — Admin Chat Moderation

Add to `AdminController`:

`GET /api/admin/conversations`
- Returns all conversations (all users) with latest message preview and both user profiles
- Paginated (offset-based, 25 per page)

`GET /api/admin/conversations/{id}/messages`
- Returns full message thread — cursor-based pagination
- Includes soft-deleted messages (shown as tombstones)
- Admin does not mark messages as read

### 7. Frontend — Chat View (full implementation)

**`ChatView.vue`** — two-panel layout

Desktop: sidebar (320px fixed) + chat area (flex remaining)
Mobile: sidebar IS the screen; tapping a conversation opens full-screen chat (bottom back arrow to return)

**`ConversationList.vue`** (sidebar)

Section A — Requests (top, shown only if pending count > 0):
- Fetches `GET /api/chat-requests` on mount
- Each `RequestCard.vue` shows: avatar, name, "wants to chat", Accept / Reject buttons
- On Accept: calls accept API, conversation appears in Section B immediately
- On Reject: card disappears silently
- Badge count on Requests section header

Section B — Conversations:
- Fetches `GET /api/conversations` on mount
- Each `ConversationItem.vue` shows: avatar with online dot (stub — real in Phase 5), name, last message preview, timestamp, unread badge
- Auto-connected contacts with no messages show "Say hello to {name}!"
- Deactivated users shown with muted style and "(unavailable)" label + input disabled
- Ordered by latest activity
- Tapping opens `ChatWindow.vue`

Search bar — filters both sections by name

**`StartChatModal.vue`**
- Triggered by "+" button in sidebar header
- Fetches `GET /api/users/available`
- Searchable list of users who can receive a request
- Tap a user → calls `POST /api/chat-requests`
- Shows pending state: "Request sent to {name}"
- Empty state if no available users

**`ChatWindow.vue`**

Header: avatar, name, online status (stub text for now), back button (mobile)

Message list:
- On open: fetches `GET /api/conversations/{id}/messages` (latest 50)
- Listens on `conversation.{id}` Echo channel
- On `MessageSent` event: appends new message bubble, fires `POST /api/messages/{id}/delivered`
- On `MessageDelivered` event: updates tick on sender's message bubble
- On `MessageRead` event: updates all ticks to double-blue for the sender
- On mount / on focus: fires `POST /api/conversations/{id}/messages/read` to mark all as read

Message bubble rendering:
- Sender's messages: right-aligned, primary colour
- Recipient's messages: left-aligned, neutral colour
- Delivery tick icons: single grey (sent) → double grey (delivered) → double blue (read)
- Soft-deleted messages: "This message was deleted" in muted italic
- Date separators between different days

**`MessageInput.vue`** (text only in Phase 3)
- Single-line text input, expands to multiline on overflow
- Send button (or Enter key on desktop, Shift+Enter for newline)
- Disabled with "This user is no longer available" if the other user is deactivated
- Character counter shown when approaching 5000 char limit

### 8. Frontend — Reconnect & Catch-up

In `chat.js` Pinia store:
- Track `lastReceivedMessageId` per conversation (persisted to `sessionStorage`)
- On Echo reconnect event: for each active conversation, call `GET /api/conversations/{id}/messages?after={lastReceivedMessageId}` and append any missed messages
- Show offline banner on disconnect, hide on reconnect

### 9. Frontend — Pinia Stores (Phase 3)

**`chat.js`**
- State: `conversations[]`, `activeConversationId`, `messages{}` (keyed by conversationId), `lastReceivedIds{}` (for reconnect)
- Actions: `loadConversations()`, `openConversation(id)`, `sendMessage(convId, body)`, `markAsRead(convId)`, `markDelivered(messageId)`, `handleIncomingMessage(event)`, `handleRead(event)`, `handleDelivered(event)`, `catchUpMissedMessages(convId)`
- Computed: `activeConversation`, `unreadTotal`

**`requests.js`**
- State: `incoming[]`, `outgoing[]`
- Actions: `loadIncoming()`, `loadOutgoing()`, `sendRequest(userId)`, `accept(id)`, `reject(id)`
- Computed: `pendingIncomingCount`

**`users.js`**
- State: `availableUsers[]`
- Actions: `loadAvailable()`

### 10. Frontend — Admin Chat Tab (Phase 3)

**`ChatTab.vue`** (in AdminView)
- Left panel: list of all conversations — fetches `GET /api/admin/conversations`
  - Shows: user1 name ↔ user2 name, last message preview, timestamp
  - Search by user name
- Right panel: full message thread — fetches `GET /api/admin/conversations/{id}/messages`
  - Read-only — no message input
  - Soft-deleted messages shown as "This message was deleted"
  - Paginated scroll (load more upward)
- Admin does not subscribe to conversation WebSocket channels

---

## What This Phase Does NOT Include

| Feature | Phase |
|---|---|
| Message reactions, reply, unsend | Phase 4 |
| Typing indicator | Phase 4 |
| Profile page | Phase 4 |
| Block / disconnect | Phase 4 |
| Online/offline presence (dot) | Phase 5 |
| Last seen timestamp (live) | Phase 5 |
| Push notifications | Phase 5 |
| Any media (images, video, files) | Phase 6 |
| Audio messages | Post-MVP |

---

## How the App Works at End of Phase 3

**Invite-connected users (Alpha + Beta):**
1. Admin approves Beta → conversation auto-created
2. Alpha opens the app → sees Beta in sidebar: "Say hello to Beta!"
3. Alpha sends "Hey Beta!"
4. Beta receives the message in real time — single tick on Alpha's bubble
5. Beta opens the conversation — double grey tick → Alpha's bubble updates to double blue tick
6. Both can continue chatting freely

**Organic connection (Beta + Gamma — no invite relationship):**
1. Beta taps "+" in sidebar → sees Gamma in the available list
2. Beta taps Gamma → request sent
3. Gamma sees "Beta wants to chat" in the Requests section
4. Gamma accepts → conversation appears in both sidebars
5. Normal messaging from this point

**Admin:**
1. Admin opens Chat tab → sees all active conversations
2. Clicks any conversation → reads the full message history
3. Cannot send messages — read-only moderation view

---

## Acceptance Criteria

- [ ] `GET /api/conversations` returns all conversations for the current user in the correct order
- [ ] `POST /api/conversations/{id}/messages` creates a message and broadcasts `MessageSent`
- [ ] Recipient receives the message in real time via WebSocket without page refresh
- [ ] `delivered_at` is set when recipient's app receives the event
- [ ] `read_at` is bulk-set when recipient opens the conversation
- [ ] Sender sees tick progression: sent → delivered → read in real time
- [ ] Cursor-based pagination loads 50 messages on open; older messages load on scroll up
- [ ] On WebSocket reconnect, missed messages are fetched via `after={id}` catch-up query
- [ ] `POST /api/chat-requests` creates a request and notifies recipient via WebSocket
- [ ] Recipient can accept → conversation created → both see each other in sidebar
- [ ] Recipient can reject → silent, sender not notified
- [ ] Simultaneous mutual requests → auto-accept → conversation created
- [ ] Admin sees all conversations and full message threads in read-only mode
- [ ] Available users list correctly excludes already-connected and pending-request users
- [ ] Deactivated user's conversation shows disabled input with unavailable message
- [ ] `ExpireChatRequests` command expires 30-day-old pending requests

---

*Phase 3 of 7 — LinkNest · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher*
