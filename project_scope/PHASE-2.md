# LinkNest — Phase 2: User Lifecycle (Invites, Registration & Admin Approval)

**Phase:** 2 of 7  
**Sprint Duration:** Week 3  
**App State at End of Phase:** A complete user onboarding flow exists. The admin can invite users, those users can register via an invite link, the admin can approve or reject them, and approved users can log in and reach the chat stub. The invite-to-active pipeline is fully functional end-to-end.

---

## What Phase 1 Delivered

- Full Laravel + Vue project scaffolding
- All database tables migrated (including `invites` table — already exists)
- All models created with relationship stubs
- Complete authentication: login, OTP, device trust, logout
- Admin account seeded and able to log in
- Navigation guards protecting all routes
- PWA shell installable on mobile

---

## Goal of This Phase

Give the admin the ability to build the user base. By the end of this phase the closed-system onboarding loop is complete: admin invites → friend registers → admin approves → friend logs in.

---

## Dependencies

- Phase 1 must be complete
- The `invites`, `users` tables already exist from Phase 1 migrations
- The `User` model, `EnsureActiveUser`, `EnsureRole`, and `UpdateLastSeen` middleware already exist
- The `AdminView.vue` stub already exists with placeholder tabs

---

## What Needs to Be Implemented

### 1. Backend — Invite System

**`InviteController`**

`POST /api/invites`
- Auth: Bearer + active + `role:chat_user`
- Accepts `{ email }`
- Validates email is not already registered in `users`
- Cancels any existing pending invite to the same email from the same inviter (`status = expired`)
- Creates new `invites` row: `inviter_id`, `email`, `token` (random 64-char string), `expires_at = now() + 48 hours`, `status = pending`
- Dispatches `SendInviteEmail` job to `emails` queue
- Returns `{ success: true, data: { invite, invite_url } }` — `invite_url` exposed in dev only

`GET /api/invites`
- Lists all invites sent by the current user
- Returns invite records with `status`, `email`, `expires_at`, `created_at`

`DELETE /api/invites/{id}`
- Only the inviter can cancel their own invite
- Sets `status = expired`

`GET /api/invites/validate/{token}` *(public — no auth)*
- Finds invite by token
- Validates: `status = pending` and `expires_at > now()`
- Returns `{ email, inviter_name, expires_at }` for the registration form to display
- Returns 404 if invalid or expired

**`ExpireInvites` scheduled command** — runs hourly
- Sets `status = expired` on all invites where `expires_at < now()` and `status = pending`

**`SendInviteEmail` queue job**
- Sends email to the invited address
- Subject: `{inviter_name} invited you to LinkNest`
- Body: invite URL with the token, expiry time, inviter name
- Uses `log` mail driver locally (real SMTP in Phase 5)
- Must implement `$tries = 3`, `$backoff = [10, 30, 60]` — invite delivery failure means the friend never receives the link

**`SendApprovalEmail` and `SendRejectionEmail` queue jobs**
- Same retry configuration — `$tries = 3`, `$backoff = [10, 30, 60]`
- Approval email failure means the new user never knows they can log in

### 2. Backend — Registration

**`AuthController::register`**

`POST /api/auth/register` *(public)*
- Accepts `{ token, name, password, password_confirmation }`
- Validates the invite token: exists, `status = pending`, not expired
- Validates the email is not already registered
- Creates `users` row: `name`, `email` (from invite), `password` (bcrypt), `role = chat_user`, `status = 1 (pending)`
- Sets invite `status = used`
- Dispatches `PendingUserRegistered` broadcast event to `admin.notifications` channel (via Pusher)
- Returns `{ success: true, message: "Account created. Waiting for admin approval." }`

Note: The new user cannot log in yet — their status is 1 (pending). `EnsureActiveUser` will block them with `code: "ACCOUNT_PENDING"`.

### 3. Backend — Admin Approval

**`AdminController`**

`GET /api/admin/pending`
- Returns all users with `status = 1`
- Includes: `id`, `name`, `email`, `created_at`, plus the inviter's name and email (via `invites` join)

`POST /api/admin/users/{id}/approve`
- Sets user `status = 2 (active)`
- Dispatches `SendApprovalEmail` job
- **Auto-connect:** Creates a `conversations` row between the inviter and the newly approved user (`origin = invite`)
- Broadcasts `ConversationStarted` event to both the inviter and the new user via `presence.{userId}` channel
- Decrements the pending badge count in real time

`POST /api/admin/users/{id}/reject`
- Sets user `status = 4 (rejected)` — record retained for audit
- Dispatches `SendRejectionEmail` job

`GET /api/admin/users`
- Returns all users excluding admin, with `id`, `name`, `email`, `status`, `role`, `last_seen_at`, `created_at`
- Ordered by status then name

`POST /api/admin/users/{id}/deactivate`
- Sets `status = 3 (deactivated)`
- Revokes all Sanctum tokens for the user (force logout)

`POST /api/admin/users/{id}/activate`
- Sets `status = 2 (active)`

`GET /api/admin/invites`
- Returns all invites across all users, with `inviter_name`, `email`, `status`, `expires_at`, `created_at`

### 4. Backend — Broadcast Events (Phase 2)

`PendingUserRegistered` → channel `admin.notifications`
- Payload: `{ user: { id, name, email, created_at } }`
- Triggers real-time badge increment on the admin's Approval tab

`ConversationStarted` → channel `presence.{userId}` (sent to both inviter and new user)
- Payload: `{ conversation_id, with_user: { id, name, avatar_url }, origin: "invite" }`
- The inviter's sidebar updates to show the new contact even before a message is sent

### 5. Frontend — Registration View (complete)

**`RegisterView.vue`**

On mount:
- Read `?token=` from URL query
- Call `GET /api/invites/validate/{token}`
- If invalid/expired: show error screen — "This invite link is invalid or has expired."
- If valid: show registration form

Registration form:
- Email field (pre-filled from invite, read-only and locked)
- Invited by: `{inviter_name}` (display only)
- Name field (required, 2–100 chars)
- Password field (min 8 chars)
- Password confirmation field
- Submit button

On submit:
- Call `POST /api/auth/register` with `{ token, name, password, password_confirmation }`
- On success: redirect to `/pending`
- On error: display field-level validation errors from the API

### 6. Frontend — Pending View (complete)

**`PendingView.vue`**
- Message: "Your account has been submitted for approval. You'll receive an email once approved."
- Logout button (calls `auth.logout()`)
- No polling — user simply logs back in after receiving the approval email

### 7. Frontend — Admin Dashboard (Phase 2)

**`AdminView.vue`** — now functional with real tabs

Tab bar: Approval | Users | Invites | Chat *(Chat tab is a stub until Phase 3)*

**Approval Tab (`ApprovalTab.vue`)**
- Fetches `GET /api/admin/pending` on mount
- Displays each pending user as a card: avatar (initials fallback), name, email, registration date, invited by
- **Approve button**: calls approve API, removes card from list, shows success toast
- **Reject button**: calls reject API, removes card from list
- Tab badge shows pending count — updates in real time via `admin.notifications` WebSocket channel
- Empty state: "No pending approvals."

**Users Tab (`UsersTab.vue`)**
- Fetches `GET /api/admin/users` on mount
- Table: Avatar, Name, Email, Status badge (active=green, pending=amber, deactivated=red, rejected=gray), Last Seen, Joined Date, Actions
- Deactivate button (active users) — confirm dialog before action
- Reactivate button (deactivated users)
- Client-side search by name or email
- Client-side filter by status

**Invites Tab (`InvitesTab.vue`)**
- Fetches `GET /api/admin/invites` on mount
- Table: Inviter, Invited Email, Status badge, Sent Date, Expires At
- Expired invites shown with muted style
- No actions — admin view only

**Chat Tab** — stub: "Chat moderation available in Phase 3"

### 8. Frontend — Invite Modal (for chat users)

**`InviteModal.vue`**
- Accessible from a button in the Chat stub view and the bottom nav "Invite" tab
- Email input + Send button
- On submit: calls `POST /api/invites`
- Success state: "Invite sent to {email}. Link expires in 48 hours."
- Error state: shows API message (e.g. "This email is already registered")
- Lists the user's sent invites below the form: email, status badge, sent date, cancel button for pending invites

### 9. Frontend — Admin Pinia Store

**`admin.js`**
- State: `pendingUsers[]`, `allUsers[]`, `allInvites[]`
- Actions: `loadPending()`, `approve(id)`, `reject(id)`, `loadUsers()`, `deactivate(id)`, `activate(id)`, `loadInvites()`
- On `PendingUserRegistered` WebSocket event: push user to `pendingUsers[]` array

### 10. Real-Time — Admin Notifications Channel

Subscribe the admin to `admin.notifications` private channel on login:
- Listen for `PendingUserRegistered` → push new user card to Approval tab in real time, increment tab badge

This requires the `admin.notifications` channel authorization in `routes/channels.php`:
```
Only admin users can subscribe to this channel.
```

---

## What This Phase Does NOT Include

| Feature | Phase |
|---|---|
| Any chat or messaging | Phase 3 |
| Chat requests between users | Phase 3 |
| User profile management | Phase 4 |
| Block / disconnect | Phase 4 |
| Push notifications for approval | Phase 5 |
| Admin chat moderation tab | Phase 3 |

---

## How the App Works at End of Phase 2

**Admin flow:**
1. Admin logs in (with OTP on new device)
2. Admin opens the Invite modal — enters a friend's email
3. Friend receives an invite email (visible in Laravel log locally)
4. Friend opens the invite link → sees the registration form
5. Friend registers → lands on the Pending screen
6. Admin's Approval tab shows the new pending user in real time
7. Admin approves → auto-connect conversation created
8. Friend logs in (with OTP) → lands on the Chat stub

**Full onboarding loop is working.** The app has real users at this point, even though they can't chat yet.

---

## Acceptance Criteria

- [ ] Admin can send an invite — invite record created, email sent (check Laravel log)
- [ ] `GET /api/invites/validate/{token}` returns email and inviter name for a valid token
- [ ] Registration form pre-fills email and locks it
- [ ] Registered user lands on Pending view
- [ ] Admin sees the new pending user appear in the Approval tab in real time (WebSocket)
- [ ] Admin approves → user status becomes `2 (active)` → approval email dispatched
- [ ] Admin rejects → user status becomes `4 (rejected)` → rejection email dispatched
- [ ] Approved user can log in and complete OTP
- [ ] Approved user's inviter sees the new contact appear in their sidebar (stub) in real time
- [ ] Admin can deactivate / reactivate users from the Users tab
- [ ] Admin can view all invites in the Invites tab
- [ ] Expired invite tokens show an error on the registration page
- [ ] Re-inviting the same email cancels the previous pending invite

---

*Phase 2 of 7 — LinkNest · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher*
