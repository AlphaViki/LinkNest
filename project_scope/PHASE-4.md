# LinkNest — Phase 4: Chat Enhancements (Reactions, Reply, Unsend, Profile & Block)

**Phase:** 4 of 7  
**Sprint Duration:** Week 6  
**App State at End of Phase:** The chat experience feels complete and polished. Users can react to messages, reply in-thread, unsend their own messages, see who is typing, manage their profile, and block or disconnect from contacts. The app is genuinely usable as a primary chat tool at this point.

---

## What Previous Phases Delivered

**Phase 1:** Auth, OTP, device trust, all migrations, all model stubs, PWA shell  
**Phase 2:** Invite system, registration, admin approval, auto-connect on approval  
**Phase 3:** Full text messaging, chat requests, delivery/read ticks, reconnect catch-up, admin chat tab

---

## Goal of This Phase

Add all the interaction features that make a chat feel natural and complete — without adding media yet. By the end of this phase, a user can do everything they expect from a chat app except send files or photos.

---

## Dependencies

- Phase 3 must be complete
- `reactions` and `blocks` tables already migrated from Phase 1
- `Reaction`, `Block` models already exist
- `MessageController`, `ConversationController` already exist and handle text messages
- The `conversation.{id}` WebSocket channel is already authorized and subscribed

---

## What Needs to Be Implemented

### 1. Backend — Message Reactions

**`ReactionController`**

`POST /api/messages/{id}/reactions`
- Auth: Bearer + active
- Accepts `{ emoji }` — must be one of the allowed set: 👍 ❤️ 😂 😮 😢 🔥
- Validates the requesting user is a participant in the conversation that contains this message
- Validates the message is not soft-deleted
- Creates `reactions` row — or does nothing if the same user + emoji already exists (idempotent)
- Broadcasts `ReactionUpdated` event to `conversation.{id}`
- Returns updated reactions summary for the message

`DELETE /api/messages/{id}/reactions/{emoji}`
- Deletes the reaction row for this user + emoji combination
- Broadcasts `ReactionUpdated` event
- Returns updated reactions summary

`ReactionUpdated` broadcast event → `conversation.{id}` (private channel)
```json
{
  "message_id": 42,
  "reactions": [
    { "emoji": "❤️", "count": 1, "reacted_by_me": true, "user_ids": [5] },
    { "emoji": "👍", "count": 2, "reacted_by_me": false, "user_ids": [3, 5] }
  ]
}
```

### 2. Backend — Reply to Message

Reply is stored at the message level — no separate table needed.

`POST /api/conversations/{id}/messages` (update existing endpoint)
- Accept optional `reply_to_id` field alongside `body`
- Validate: if `reply_to_id` is provided, the referenced message must belong to the same conversation
- Store `reply_to_id` on the new message row
- When fetching messages, eagerly load `replyTo` relationship (only `id`, `type`, `body`, `sender_id`, `is_deleted`)
- `MessageSent` event payload already includes `reply_to_id` — no changes needed to the event

### 3. Backend — Unsend Message

`DELETE /api/messages/{id}`
- Validates: requesting user is the sender
- Validates: message was created within the last 5 minutes (`created_at > now() - 5 minutes`)
- Validates: message is not already soft-deleted
- Sets `deleted_at = now()` (soft delete — Laravel `SoftDeletes` trait)
- Broadcasts `MessageDeleted` event to `conversation.{id}`
- Returns `{ success: true }`

`MessageDeleted` broadcast event → `conversation.{id}` (private channel)
```json
{ "message_id": 42, "conversation_id": 7, "deleted_at": "2025-06-01T10:33:00Z" }
```

Note: Files associated with deleted messages are NOT removed from S3 at this point. The S3 lifecycle rule handles cleanup.

### 4. Backend — Typing Indicator

Typing is ephemeral — no database write.

`POST /api/conversations/{id}/typing`
- Validates participant
- Broadcasts `UserTyping` event to `private-conversation.{id}` — does NOT persist to DB
- Returns `{ success: true }` immediately

`UserTyping` broadcast event → `conversation.{id}` (private channel)
```json
{ "user_id": 3, "conversation_id": 7 }
```

The Vue client:
- Fires `POST /api/conversations/{id}/typing` on every keydown in the MessageInput, debounced to once every 2 seconds
- On receiving `UserTyping`: shows "typing..." indicator for 3 seconds, then hides it
- Does not show the indicator for the current user's own typing events

### 5. Backend — User Profile

**`ProfileController`**

`GET /api/profile`
- Returns full profile of the current user: `id`, `name`, `email`, `avatar_url`, `role`, `status`, `created_at`

`PATCH /api/profile`
- Accepts `{ name }` — 2 to 100 characters
- Updates `users.name`
- Returns updated user object

`POST /api/profile/avatar`
- Accepts multipart/form-data with `avatar` file
- Validates: JPEG/PNG/WebP only, max 2 MB, magic-byte MIME check
- Uploads to S3 under `avatars/{uuid}.{ext}` — no expiry (avatars are permanent)
- Deletes previous avatar from S3 if one existed
- Updates `users.avatar`
- Returns updated `avatar_url`

`DELETE /api/profile/avatar`
- Sets `users.avatar = null`
- Deletes the file from S3
- Returns `{ avatar_url }` — now the initials fallback URL

`POST /api/profile/password`
- Accepts `{ current_password, password, password_confirmation }`
- Validates `current_password` matches the stored hash
- Updates password
- Revokes all Sanctum tokens except the current one (logout other devices)
- Because `device_trusts.sanctum_token_id` has `ON DELETE CASCADE`, revoking tokens also automatically deletes all associated device trust records for those sessions — other browsers must re-authenticate with a new OTP on their next login
- Dispatches a password-changed confirmation email (via `emails` queue) with `$tries = 3`
- Returns `{ success: true, message: "Password updated. Other devices have been logged out." }`

`GET /api/profile/blocked`
- Returns the list of users the current user has blocked
- Includes: `id`, `name`, `avatar_url`, `blocked_since`

### 6. Backend — Block / Disconnect

`POST /api/conversations/{id}/disconnect`
- Validates participant
- Sets `conversations.disconnected_at = now()`
- Conversation hidden from both users' sidebars
- History preserved — reconnectable later

`POST /api/conversations/{id}/block`
- Validates participant
- Sets `conversations.disconnected_at = now()` (hide from sidebar, same as disconnect)
- Creates `blocks` row: `blocker_id = me`, `blocked_id = the other user`
- The blocked user cannot send a new chat request to the blocker
- Returns `{ success: true }`

`POST /api/conversations/{id}/unblock`
- Validates the requesting user is the blocker
- Deletes the `blocks` row
- Does NOT automatically reconnect — user must send a new chat request to reconnect

`GET /api/profile/blocked` (already listed above)

**Block enforcement:** Update `GET /api/users/available` to additionally exclude:
- Users who have blocked the current user (i.e. a `blocks` row exists where `blocker_id = them` AND `blocked_id = me`)
- Users the current user has blocked (i.e. a `blocks` row exists where `blocker_id = me` AND `blocked_id = them`)

### 7. Frontend — Message Reactions UI

**`ReactionPicker.vue`**
- Triggered by: long-press on mobile, hover → reaction icon click on desktop
- Shows 6 emoji buttons: 👍 ❤️ 😂 😮 😢 🔥
- Tapping an emoji calls `POST /api/messages/{id}/reactions`
- If the user already reacted with that emoji, tapping removes it (DELETE)

**`ReactionDisplay.vue`** (inside `MessageBubble.vue`)
- Shows reaction chips below the message: `❤️ 2`, `👍 1`
- Chips the current user has reacted to are highlighted
- Tapping a chip toggles the reaction

On `ReactionUpdated` WebSocket event: update the reactions for that message in the `chat.js` store immediately.

### 8. Frontend — Reply to Message UI

**`ReplyPreview.vue`** (shown above `MessageInput.vue`)
- Appears when the user taps "Reply" on a message
- Shows: quoted sender name + truncated message body (or "📷 Photo", "📎 File" etc. for media)
- An X button dismisses the reply context and clears `chat.replyTo`

In `MessageBubble.vue`:
- If `reply_to_id` is set, show a quoted block above the message body
- Quoted block shows: sender name + truncated body
- Tapping the quoted block scrolls to the original message in the thread
- If the original message was deleted: show "Original message deleted" in the quoted block

### 9. Frontend — Unsend UI

In `MessageBubble.vue` (sender's own messages only):
- Long-press (mobile) or right-click/hover menu (desktop) shows a context menu
- Menu option: "Delete message" — only shown if `created_at` is within the last 5 minutes
- Tap → confirm dialog → calls `DELETE /api/messages/{id}`
- On `MessageDeleted` WebSocket event: replace bubble body with "This message was deleted" in muted italic

Client-side: a countdown can be shown ("Deletable for 4m 32s remaining") — optional, nice to have.

### 10. Frontend — Typing Indicator UI

In `ChatWindow.vue`:
- Listen for `UserTyping` event on the conversation channel
- If the event's `user_id` is NOT the current user, show the typing indicator
- Typing indicator: animated three-dot ellipsis `...` next to the other user's avatar
- Auto-hide after 3 seconds with no new typing events

In `MessageInput.vue`:
- On `keydown` (any key that produces text): call `chat.sendTypingEvent(convId)` — debounced, max once per 2 seconds
- Do not send typing events when the input is empty

### 11. Frontend — Profile Page

**`ProfileView.vue`** — accessible from sidebar header avatar

Sections:
1. Avatar — large circular display, "Change photo" button, "Remove" link
2. Display name — editable inline, auto-saves on blur or Enter
3. Email — displayed read-only (cannot be changed)
4. Password — "Change password" button opens an inline form: current password, new password, confirm
5. Account section — shows role, status, member since date

Avatar upload flow:
- Tap "Change photo" → file picker (JPEG/PNG/WebP, max 2 MB)
- Immediate preview in the UI before upload
- Upload via `POST /api/profile/avatar`
- On success: update `auth.user.avatar_url` in Pinia store → all avatars in the app update immediately

Password change flow:
- Inline form with three fields
- On success: show "Password updated. Other devices have been logged out."
- No redirect — user stays on the profile page

### 12. Frontend — Block / Disconnect UI

In `ChatWindow.vue` header — "•••" options menu:
- **Disconnect** — confirm dialog: "Hide this conversation? You can reconnect by sending a new chat request." → calls disconnect API → conversation disappears from sidebar for both users
- **Block** — confirm dialog: "Block {name}? They won't be able to send you a chat request." → calls block API → conversation disappears
- **Unblock** — if the current user has blocked this person, show Unblock instead of Block

In profile blocked users list:
- Each blocked user has an Unblock button
- Unblocking does not reconnect — shown as a note

### 13. Frontend — Pinia Store Updates

**`chat.js`** additions:
- `replyTo` — the message object the user is currently replying to (or null)
- `setReplyTo(message)`, `clearReplyTo()`
- `sendTypingEvent(convId)` — debounced typing POST
- `typingUsers{}` — keyed by convId, stores `{ userId, timeout }` for hiding after 3s
- On `UserTyping` event: set `typingUsers[convId]`, clear after 3s
- On `ReactionUpdated` event: update the reactions array on the specific message in `messages[convId]`
- On `MessageDeleted` event: set `body = null`, `is_deleted = true` on the specific message

---

## What This Phase Does NOT Include

| Feature | Phase |
|---|---|
| Push notifications | Phase 5 |
| Online/offline dot (real-time) | Phase 5 |
| Last seen timestamp | Phase 5 |
| Any media (images, video, files) | Phase 6 |
| Audio messages | Post-MVP |
| PWA offline / install prompt | Phase 7 |

---

## How the App Works at End of Phase 4

A user can now:
- Send and receive text messages in real time ✓
- See delivery and read ticks ✓
- React to messages with emoji ✓
- Reply to a specific message ✓
- Delete their own message within 5 minutes ✓
- See "typing..." when the other person is composing ✓
- Update their display name, avatar, and password ✓
- Block a contact or soft-disconnect from a conversation ✓
- View and unblock blocked users from their profile ✓

The app is fully functional as a text chat tool. Everything from Phase 5 onwards is enrichment.

---

## Acceptance Criteria

- [ ] User can react to a message — reaction appears on both sides in real time
- [ ] Tapping an existing reaction removes it (toggle)
- [ ] Reply preview appears above input when replying
- [ ] Sent reply shows quoted block above the message body
- [ ] Tapping a quote scrolls to the original message
- [ ] Unsend is available on own messages within 5 minutes
- [ ] Deleted message shows "This message was deleted" tombstone on both sides in real time
- [ ] Typing indicator appears within 2 seconds of the other user typing, hides after 3 seconds of inactivity
- [ ] Profile name update is reflected everywhere in the app immediately
- [ ] Avatar upload works — appears in the chat sidebar and all message bubbles
- [ ] Password change logs out other devices
- [ ] Disconnect hides the conversation from both users' sidebars
- [ ] Block prevents the blocked user from sending a new chat request
- [ ] Unblock removes the block — user reappears in "available" dropdown

---

*Phase 4 of 7 — LinkNest · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher*
