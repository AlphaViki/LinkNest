# LinkNest — Phase 1: Infrastructure, Authentication & PWA Shell

**Phase:** 1 of 7  
**Sprint Duration:** Week 1–2  
**App State at End of Phase:** The application boots, displays a login screen, accepts credentials, enforces OTP verification on new devices, issues a trusted session, and renders a skeleton shell. No chat features exist yet — but the security foundation is fully in place and the app is installable as a PWA.

---

## What Phases Before This Delivered

Nothing. This is the first phase. The project does not exist yet.

---

## Goal of This Phase

Build the complete project foundation so that every subsequent phase has a stable, secure base to build on. This phase is intentionally wide but shallow — we are not building features, we are building the infrastructure that features will sit on.

By the end of this phase a developer can:
- Start the Laravel API, queue worker, and Vite dev server (no WebSocket process — Pusher handles it externally)
- Open the app in a browser and see a login screen
- Log in with the admin account
- Complete OTP verification on a new browser
- Be redirected to a placeholder dashboard (empty, but the route is protected)
- Install the app as a PWA on mobile

---

## Dependencies

None. This phase has no upstream dependencies.

---

## What Needs to Be Implemented

### 1. Laravel Project Setup

- Initialise a new Laravel 11 project
- Install and configure packages:
  - `laravel/sanctum` — SPA token authentication
  - `pusher/pusher-php-server` — Pusher broadcast driver (replaces Reverb — managed WebSocket, no server process needed)
  - `laravel/horizon` — Redis queue monitoring
  - `minishlink/web-push` — VAPID push (install now, configure in Phase 5)
- Configure `.env` for local development:
  - MySQL database connection
  - Redis cache and queue driver
  - Pusher credentials (`PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_CLUSTER`)
  - Mail driver set to `log` for local (real SMTP in Phase 5)
- Set `BROADCAST_CONNECTION=pusher`, `QUEUE_CONNECTION=database`, `CACHE_STORE=redis`

> **Why Pusher instead of Reverb:** Pusher is battle-tested (10+ years), requires zero server process management, has a free tier of 200 simultaneous connections + 200k messages/day (more than enough for 100 users), and includes a real-time debug console. The code is identical to Reverb — only `.env` values differ. If you ever need to self-host, switching to Reverb or Soketi is a 4-line `.env` change with no code modifications.

### 2. Database Migrations — All Tables

Create and run **all** migrations in this phase. Every table the full application needs is created now — even if most are unused until later phases. This avoids migration conflicts and lets models be defined with full relationships from day one.

Tables to migrate:

| Migration file | Used from phase |
|---|---|
| `create_users_table` | Phase 1 |
| `create_otps_table` | Phase 1 |
| `create_device_trusts_table` | Phase 1 |
| `create_personal_access_tokens_table` | Phase 1 (Sanctum) |
| `create_invites_table` | Phase 2 |
| `create_chat_requests_table` | Phase 3 |
| `create_conversations_table` | Phase 3 |
| `create_messages_table` | Phase 3 |
| `create_reactions_table` | Phase 4 |
| `create_blocks_table` | Phase 4 |
| `create_push_subscriptions_table` | Phase 5 |

**Key schema details for Phase 1 tables:**

`users`
- `id`, `name`, `email` (unique), `password` (bcrypt), `role` enum(admin, chat_user)
- `status` tinyint — 1=pending, 2=active, 3=deactivated, 4=rejected
- `avatar` varchar nullable, `last_seen_at` timestamp nullable
- `remember_token`, `created_at`, `updated_at`
- Index on `status`

`otps`
- `id`, `otp_session_id` uuid unique, `user_id` FK
- `code_hash` varchar (bcrypt), `attempt_count` tinyint default 0
- `expires_at` timestamp, `used_at` timestamp nullable
- `created_at`
- Index on `otp_session_id`, index on `(user_id, used_at)`

`device_trusts`
- `id`, `user_id` FK, `token_hash` varchar (SHA-256 of cookie value)
- `sanctum_token_id` bigint FK → `personal_access_tokens.id` (nullable, cascade on delete)
- `user_agent` varchar nullable, `ip_address` varchar nullable
- `expires_at` timestamp, `created_at`
- Index on `token_hash`, index on `(user_id, expires_at)`

> **Why `sanctum_token_id`:** Links each device trust record to the Sanctum token it was created with. When a token is revoked (logout, new-device OTP, password change), the associated device trust is cascade-deleted automatically. This prevents orphaned trust records accumulating over time and enables a future "manage trusted devices" UI.

### 3. All Models (Stubbed)

Create all models now with their relationships defined — even models for tables not used until later phases. Empty relationships are fine; they simply return empty collections until data exists.

Models to create: `User`, `Otp`, `DeviceTrust`, `Invite`, `ChatRequest`, `Conversation`, `Message`, `Reaction`, `Block`, `PushSubscription`

**`User` model must include:**
- `isAdmin()`, `isActive()`, `isOnline()` helper methods
- `STATUS_PENDING = 1`, `STATUS_ACTIVE = 2`, `STATUS_DEACTIVATED = 3`, `STATUS_REJECTED = 4` constants
- `avatar_url` accessor — returns S3 signed URL if avatar exists, else UI Avatars initials URL
- `is_online` appended accessor

### 4. Middleware

Create all three middleware classes:

**`EnsureActiveUser`**
- Blocks requests from users with status 1 (pending), 3 (deactivated), 4 (rejected)
- Returns structured JSON: `{ success: false, message: "...", code: "ACCOUNT_PENDING" | "ACCOUNT_DEACTIVATED" }`

**`EnsureRole`**
- Usage: `->middleware('role:admin')` or `->middleware('role:chat_user')`
- Returns `{ success: false, message: "Forbidden.", code: "INSUFFICIENT_ROLE" }` on failure

**`UpdateLastSeen`**
- Applied globally to all `auth:sanctum` protected routes
- Updates `users.last_seen_at = now()` on every authenticated request

### 5. Authentication API

**`POST /api/auth/login`**

Step 1 of the login flow. Accepts `email` + `password`.
- Validates credentials — same generic error for wrong email or wrong password (no enumeration)
- If wrong: return 401 `{ success: false, message: "Invalid credentials.", code: "INVALID_CREDENTIALS" }`
- If correct — check device trust:
  - Read `device_trust_token` cookie from request
  - Hash it with SHA-256, look up in `device_trusts` where `token_hash` matches and `user_id` matches and `expires_at > now()`
  - **Trusted device found:**
    - Revoke all other Sanctum tokens (logout other browsers)
    - Issue new Sanctum token
    - Return `{ success: true, data: { user, token } }`
  - **No valid trust:**
    - Return HTTP 202 `{ success: true, data: { requires_otp: true, otp_session_id: "{uuid}" }, code: "OTP_REQUIRED" }`

**`POST /api/auth/otp/verify`**

Step 2 of the login flow. Accepts `otp_session_id` + `code`.
- Find OTP record by `otp_session_id`
- Check: not expired (`expires_at > now()`), not already used (`used_at IS NULL`), attempts ≤ 3
- Verify `bcrypt_check(code, code_hash)`
- On failure: increment `attempt_count`; if attempt_count reaches 3, set `used_at = now()` (invalidate); return 422 `{ code: "OTP_INVALID" }` or 429 `{ code: "OTP_MAX_ATTEMPTS" }`
- On success:
  - Set `used_at = now()` atomically
  - Revoke all existing Sanctum tokens for the user
  - Issue new Sanctum token
  - Generate random 64-byte device trust value, SHA-256 hash it, insert into `device_trusts` (expires 7 days)
  - Set `device_trust_token` cookie: HttpOnly, Secure, SameSite=Strict, 7-day expiry, value = raw 64-byte token
  - Return `{ success: true, data: { user, token } }`

**`POST /api/auth/otp/resend`**

Accepts `otp_session_id`. Rate-limited: 5 per hour per email.
- Invalidate previous OTP (`used_at = now()`)
- Generate new OTP, send email, return new `otp_session_id`

**`POST /api/auth/logout`**

- Revoke current Sanctum token
- Clear `device_trust_token` cookie (set to expired)
- Return `{ success: true, message: "Logged out." }`

**`GET /api/auth/me`**

- Return current authenticated user object

### 6. OTP Email

- Create `OtpEmailNotification` — sends a plain email with the 6-digit code
- Subject: `Your LinkNest login code`
- Body: `Your one-time login code is: {code}. Valid for 10 minutes.`
- Dispatched to `emails` queue — non-blocking

> **Queue reliability for auth-critical jobs:** The OTP email, approval email, and invite email are auth-critical — a failed delivery means a user cannot log in or join. All queue jobs in this app must be configured with retry logic:
> ```php
> public int $tries = 3;
> public array $backoff = [10, 30, 60]; // seconds between retries
> public int $timeout = 30;
> ```
> Configure Laravel Horizon to alert on failed jobs. If the queue depth exceeds 50 jobs or any job fails all 3 attempts, it lands in the `failed_jobs` table — monitor this table in production via Horizon's dashboard.

### 7. Admin Seeder

```
AdminSeeder creates:
  name: "System Admin"
  email: admin@linknest.local
  password: (bcrypt hashed — change before production)
  role: admin
  status: 2 (active)
```

Run with: `php artisan db:seed --class=AdminSeeder`

### 8. Scheduled Commands (Phase 1)

**`ExpireOtps`** — runs every 15 minutes
- Sets `used_at = now()` on OTPs where `expires_at < now()` and `used_at IS NULL`
- Prevents expired OTPs from being tested

**`ExpireDeviceTrusts`** — runs daily at 04:00
- Deletes `device_trusts` rows where `expires_at < now()`
- Keeps the table clean

### 9. Standard API Response Format

All controllers must use a shared response trait or helper that enforces the envelope:

```json
// Success
{ "success": true, "data": { ... }, "message": "..." }

// Validation error (422)
{ "success": false, "message": "The given data was invalid.", "errors": { ... } }

// Business error
{ "success": false, "message": "Human readable message.", "code": "MACHINE_CODE" }
```

### 10. Vue 3 Project Setup

- Initialise Vue 3 project with Vite
- Install: `vue-router`, `pinia`, `axios`, `laravel-echo`, `pusher-js`
- Install: `vite-plugin-pwa` (configure manifest and service worker now — even if offline features come in Phase 7)
- Configure Axios base URL and global Bearer token interceptor
- Configure global 401 interceptor: clears token from Pinia + localStorage, redirects to `/login` with toast message

**Laravel Echo + Pusher configuration in `main.js`:**

```js
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

window.Pusher = Pusher

window.Echo = new Echo({
  broadcaster: 'pusher',
  key: import.meta.env.VITE_PUSHER_APP_KEY,
  cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
  forceTLS: true,
})
```

> **Channel naming:** Always subscribe using the logical name without the `private-` prefix. Echo handles it automatically.
> - Private channel: `Echo.private('conversation.' + id)`
> - Presence channel: `Echo.join('presence-online')`
> - Never write `Echo.private('private-conversation.' + id)` — this is a double-prefix and will silently fail.

### 11. Vue Router & Route Structure

Define all routes now — most will show placeholder views until later phases:

```
/                         → redirect based on auth state and role
/login                    → LoginView (public)
/login/verify             → OtpView (public — only reachable with active otp_session_id in state)
/register                 → RegisterView (public — requires ?token= param)
/pending                  → PendingView (auth required, status = 1)
/chat                     → ChatView (auth, active, chat_user)
/chat/:conversationId     → ChatView with conversation open
/profile                  → ProfileView (auth, active)
/admin                    → AdminView (auth, admin)
/admin/approval           → AdminView — approval tab
/admin/users              → AdminView — users tab
/admin/invites            → AdminView — invites tab
/admin/chat               → AdminView — chat tab
```

**Navigation guard logic:**
1. No token → allow only public routes (`/login`, `/login/verify`, `/register`)
2. Token exists → call `GET /api/auth/me`
3. If 401 → clear token → redirect to `/login`
4. If `status = 1` → redirect to `/pending`
5. If `role = admin` → only allow `/admin/*` routes
6. If `role = chat_user` → only allow `/chat`, `/profile`
7. `/login/verify` → only reachable if `auth.otpSessionId` is set in Pinia store

**Route navigation loading state — required for mobile UX:**

The navigation guard calls `GET /api/auth/me` on every route change. On a cold PWA start or slow mobile connection this takes 200–800ms — during which the user sees a blank screen.

Add `isNavigating: false` to the auth store. Set it to `true` at the start of the `beforeEach` guard and `false` on completion. In `App.vue`, show a full-screen splash (app logo + subtle spinner) while `isNavigating` is true.

Also cache the `me` response in the Pinia store for 60 seconds. Subsequent navigations within a session skip the API call entirely:

```js
// In auth store
const ME_CACHE_TTL = 60_000
let lastMeFetch = 0

async function fetchMe() {
  if (user.value && Date.now() - lastMeFetch < ME_CACHE_TTL) return user.value
  const res = await api.get('/auth/me')
  user.value = res.data.data
  lastMeFetch = Date.now()
  return user.value
}
```

### 12. Pinia Auth Store

State: `user`, `token`, `otpSessionId`, `isLoading`

Actions:
- `login(email, password)` — calls `POST /api/auth/login`. If OTP required, stores `otpSessionId` and returns flag to Vue for redirect to `/login/verify`
- `verifyOtp(code)` — calls `POST /api/auth/otp/verify` with stored `otpSessionId`. On success, stores token + user, clears `otpSessionId`
- `resendOtp()` — calls resend endpoint, updates `otpSessionId`
- `logout()` — calls logout API, clears token + user + `otpSessionId` from store + localStorage
- `fetchMe()` — calls `GET /api/auth/me`, populates `user`

### 13. Views (Phase 1)

**`LoginView.vue`**
- Email + password form
- On submit: calls `auth.login()`
- If OTP required: redirects to `/login/verify`
- Shows error messages from API response

**`OtpView.vue`**
- 6-digit code input (auto-advance between digits on mobile)
- 60-second countdown before "Resend code" link appears
- Shows attempt count warning: "2 attempts remaining"
- On success: redirects to `/chat` or `/admin` based on role

**`RegisterView.vue`** (stub — full implementation in Phase 2)
- Reads `?token=` from URL
- Shows "Loading..." while validating token
- Shows token invalid/expired message if token is bad
- Actual registration form in Phase 2

**`PendingView.vue`**
- Static screen: "Your account is waiting for admin approval."
- Logout button

**`ChatView.vue`** (stub — empty layout placeholder)
- Shows "Chat coming in Phase 3" text
- Proper implementation in Phase 3

**`AdminView.vue`** (stub — empty tab layout)
- Shows tab bar with Approval, Users, Invites, Chat tabs
- All tabs show "Coming soon" placeholders
- Proper implementation in Phase 2

### 14. PWA Manifest & Service Worker (Shell Only)

Configure `vite-plugin-pwa` with:

```json
{
  "name": "LinkNest",
  "short_name": "LinkNest",
  "description": "Private chat for friends",
  "start_url": "/",
  "display": "standalone",
  "background_color": "#0C447C",
  "theme_color": "#0C447C",
  "icons": [
    { "src": "/icons/icon-192.png", "sizes": "192x192", "type": "image/png" },
    { "src": "/icons/icon-512.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable" }
  ]
}
```

Service worker strategy — Phase 1 scope only:
- Cache First: app shell (HTML, CSS, JS bundles, fonts, icons)
- Network Only: all API routes (no caching of API responses yet)

The offline banner and background sync come in Phase 7.

---

## What This Phase Does NOT Include

The following are explicitly out of scope for Phase 1 and will be implemented in later phases:

| Feature | Phase |
|---|---|
| Invite send + registration form | Phase 2 |
| Admin approval workflow | Phase 2 |
| Any chat functionality | Phase 3 |
| Chat requests | Phase 3 |
| Message reactions, reply, unsend | Phase 4 |
| Block / disconnect | Phase 4 |
| Profile page (name, avatar, password) | Phase 4 |
| Push notifications | Phase 5 |
| Online/offline presence | Phase 5 |
| Last seen | Phase 5 |
| Media upload (images, video, files) | Phase 6 |
| Audio messages | Post-MVP |
| PWA offline behaviour | Phase 7 |
| PWA install prompt | Phase 7 |

---

## How to Run at End of Phase 1

```bash
# Backend
composer install
cp .env.example .env && php artisan key:generate
# Edit .env — add Pusher credentials (PUSHER_APP_ID, PUSHER_APP_KEY, PUSHER_APP_SECRET, PUSHER_APP_CLUSTER)
php artisan migrate
php artisan db:seed --class=AdminSeeder
php artisan storage:link
php artisan serve                    # :8000
php artisan queue:work --queue=emails,default

# Frontend
npm install
npm run dev                          # :5173
```

> **No WebSocket server to start** — Pusher handles the WebSocket connection externally. Only the Laravel API and queue worker are needed locally.

Open `http://localhost:5173` → login as `admin@linknest.local` → complete OTP (check Laravel log for the code) → land on the admin stub dashboard.

---

## Acceptance Criteria

- [ ] `php artisan migrate` runs without errors — all tables created
- [ ] `AdminSeeder` creates the admin user with `status = 2`
- [ ] `POST /api/auth/login` with correct credentials returns `OTP_REQUIRED` on a new browser
- [ ] `POST /api/auth/otp/verify` with correct code sets the device trust cookie and returns a token
- [ ] Second login from the same browser within 7 days skips OTP
- [ ] Login on a second browser revokes the first browser's session
- [ ] `POST /api/auth/logout` clears the token and the device trust cookie
- [ ] Navigation guard redirects unauthenticated users to `/login`
- [ ] Navigation guard redirects pending users to `/pending`
- [ ] Admin lands on `/admin` stub; chat user lands on `/chat` stub
- [ ] App is installable as a PWA on Android Chrome
- [ ] OTP entry screen shows countdown and resend after 60 seconds
- [ ] 3 failed OTP attempts invalidates the session — user must restart login

---

*Phase 1 of 7 — LinkNest · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher · vite-plugin-pwa*
