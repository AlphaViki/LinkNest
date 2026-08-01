# LinkNest — Phase Index & Project Overview

**App Name:** LinkNest  
**Total Phases:** 7  
**Total Duration:** ~10 weeks  
**Reference Scope:** SCOPE.md v1.3

This document serves two purposes:
1. **High-level project overview** — everything you need to understand the full system before writing a single line of code
2. **Phase index** — the ordered implementation plan linking to each sprint document

Read this document first. Read it fully. Then open Phase 1 and begin.

---

## 1. What Is LinkNest?

LinkNest is a **private, invite-only Progressive Web Application (PWA)** for real-time one-to-one messaging between friends. It is not a public platform. Every user must be personally invited by an existing member and approved by the system admin before gaining access.

The app supports text messages, image sharing, video sharing, file attachments, and voice notes (post-MVP). It is installable on mobile and desktop as a PWA and works on any modern browser.

---

## 2. Technology Stack

Every tool listed here must be installed and understood before Phase 1 begins. Missing any of these will break the build.

### Backend

| Tool | Version | Purpose | Install |
|---|---|---|---|
| PHP | 8.2+ | Runtime | System package manager |
| Laravel | 11.x | Backend framework | `composer create-project laravel/laravel` |
| MySQL | 8.0+ | Primary database | System package manager |
| Redis | 7.x | Cache, queues, sessions | System package manager |
| Composer | 2.x | PHP dependency manager | https://getcomposer.org |

### Laravel Packages (all installed in Phase 1)

| Package | Purpose |
|---|---|
| `laravel/sanctum` | SPA token-based authentication |
| `pusher/pusher-php-server` | Pusher broadcast driver |
| `laravel/horizon` | Redis queue monitoring dashboard |
| `minishlink/web-push` | VAPID push notifications |

### Frontend

| Tool | Version | Purpose | Install |
|---|---|---|---|
| Node.js | 20+ LTS | JS runtime | https://nodejs.org |
| npm | 10+ | Package manager | Bundled with Node |
| Vue 3 | 3.x | Frontend framework | via npm |
| Vite | 5.x | Build tool | via npm |

### Frontend npm Packages (all installed in Phase 1)

| Package | Purpose |
|---|---|
| `vue-router` | SPA routing |
| `pinia` | State management |
| `axios` | HTTP client |
| `laravel-echo` | WebSocket client (works with Pusher and Reverb) |
| `pusher-js` | Protocol layer used by Echo |
| `vite-plugin-pwa` | PWA manifest + service worker generation |

### Cloud & Infrastructure

| Service | Purpose | When Needed |
|---|---|---|
| AWS S3 | File storage (images, video, files) | Phase 6 |
| SMTP provider (Resend / Mailgun) | Transactional email | Phase 5 |
| VPS or cloud server | Production hosting | Phase 7 |
| Nginx | Reverse proxy, HTTPS, WebSocket proxy | Phase 7 |
| Supervisor | Process manager for queue workers (no WebSocket process — Pusher is external) | Phase 7 |
| Let's Encrypt (Certbot) | Free SSL certificate | Phase 7 |

---

## 3. System Architecture

```
[Browser / PWA]
      ↕ HTTPS (REST API)          ↕ WSS (WebSocket via Pusher)
[Nginx]
  ├── /          → Vue 3 dist (static files — SPA)
  └── /api       → PHP-FPM → Laravel 11
  (No /ws proxy needed — WebSocket handled by Pusher's servers)

[Laravel]
  ├── Sanctum    → Token auth
  ├── Pusher     → Real-time broadcast (managed, external)
  ├── Horizon    → Queue monitoring
  └── Queues     → Email + push notification jobs

[Storage]
  ├── MySQL      → All relational data
  ├── Redis      → Cache, queues, presence
  └── AWS S3     → Media files (private bucket, signed URLs)
```

---

## 4. User Roles & Status Codes

### Roles

| Role | How created | Access |
|---|---|---|
| `admin` | Manually via `AdminSeeder` — one account only | Full system access |
| `chat_user` | Via invite link registration | Chat features only |

### User Status (stored as tinyint)

| Code | Name | Meaning | Can log in |
|---|---|---|---|
| 0 | invited | Invite sent, not yet registered | No |
| 1 | pending | Registered, awaiting admin approval | No |
| 2 | active | Approved, full access | Yes |
| 3 | deactivated | Soft-banned, tokens revoked | No |
| 4 | rejected | Rejected by admin, record kept | No |

---

## 5. Core Feature Set (MVP)

| Feature | Phase |
|---|---|
| OTP login with 7-day device trust | 1 |
| All database tables and models | 1 |
| PWA shell (installable) | 1 |
| Invite system + email | 2 |
| User registration via invite token | 2 |
| Admin approval / rejection | 2 |
| Admin dashboard (approval, users, invites, chat tabs) | 2 |
| Auto-connect inviter ↔ invitee on approval | 2 |
| Real-time text messaging | 3 |
| Two-tier connection system (invite auto-connect + chat requests) | 3 |
| Delivery ticks (sent / delivered / read) | 3 |
| Cursor-based message pagination + reconnect catch-up | 3 |
| Admin chat moderation (read-only) | 3 |
| Message reactions, reply, unsend (5-min window) | 4 |
| Typing indicator | 4 |
| User profile (name, avatar, password) | 4 |
| Block / soft-disconnect | 4 |
| Online/offline presence dot + last seen | 5 |
| Push notifications (all triggers) | 5 |
| Real SMTP email delivery | 5 |
| Image + video + file sending (max 20 MB each) | 6 |
| Private S3 storage with signed URLs | 6 |
| 7-day seen-based media auto-expiry | 6 |
| Media download before expiry | 6 |
| Offline banner + cached shell | 7 |
| PWA install prompt | 7 |
| Mobile bottom navigation | 7 |
| Infinite scroll (message history) | 7 |
| Production deployment | 7 |

### Post-MVP (out of scope for now)

- Audio / voice notes
- Voice and video calls (WebRTC)
- Message search
- End-to-end encryption
- Dark/light mode toggle
- Admin audit log
- Message forwarding
- Link preview cards

---

## 6. Database Tables (all created in Phase 1)

| Table | First used | Purpose |
|---|---|---|
| `users` | Phase 1 | All user accounts |
| `personal_access_tokens` | Phase 1 | Sanctum auth tokens |
| `otps` | Phase 1 | One-time login codes |
| `device_trusts` | Phase 1 | 7-day trusted browser records |
| `invites` | Phase 2 | Invite tokens sent by users |
| `chat_requests` | Phase 3 | Connection requests between users |
| `conversations` | Phase 3 | One-to-one conversation records |
| `messages` | Phase 3 | All messages (text + media) |
| `reactions` | Phase 4 | Emoji reactions on messages |
| `blocks` | Phase 4 | Block relationships between users |
| `push_subscriptions` | Phase 5 | Browser push subscription endpoints |

---

## 7. API Surface (high level)

| Group | Endpoints | Auth |
|---|---|---|
| Auth | login, otp/verify, otp/resend, register, logout, me | Mixed public/bearer |
| Invites | send, list, cancel, validate token | Bearer + active |
| Profile | get, update name, upload avatar, change password, list blocked | Bearer + active |
| Users | list active, list available for request | Bearer + active |
| Chat requests | list incoming, list sent, send, accept, reject | Bearer + active |
| Conversations | list, get, disconnect, block, unblock | Bearer + active |
| Messages | list (cursor paginated), send, mark read, mark delivered, delete | Bearer + active |
| Reactions | add, remove | Bearer + active |
| Media | upload, download | Bearer + active |
| Push | subscribe, unsubscribe | Bearer + active |
| Admin | pending list, approve, reject, all users, deactivate, activate, all conversations, all invites | Bearer + admin |

---

## 8. WebSocket Channels

> **Channel naming convention:** Channels are always defined and referenced using their logical name (e.g. `conversation.{id}`). Laravel Echo automatically prepends `private-` when subscribing to private channels — always use `.private('conversation.{id}')` in Vue. Never manually include `private-` in channel names anywhere in the codebase.

| Channel | Type | Purpose |
|---|---|---|
| `conversation.{id}` | Private | All message events for a conversation |
| `presence-online` | Presence | Online/offline tracking |
| `presence.{userId}` | Private | Chat request delivery per user |
| `admin.notifications` | Private | Admin alerts (new pending users) |

### Broadcast Events

| Event | Channel | Trigger |
|---|---|---|
| `MessageSent` | `conversation.{id}` | New message |
| `MessageDelivered` | `conversation.{id}` | Recipient app confirms receipt |
| `MessageRead` | `conversation.{id}` | Recipient opens conversation |
| `MessageDeleted` | `conversation.{id}` | Sender unsends within 5 min |
| `ReactionUpdated` | `conversation.{id}` | Reaction added or removed |
| `UserTyping` | `conversation.{id}` | Keydown in input (ephemeral) |
| `ChatRequestReceived` | `presence.{userId}` | Chat request sent |
| `ChatRequestAccepted` | `presence.{userId}` | Chat request accepted |
| `ConversationStarted` | `presence.{userId}` | New conversation created |
| `PendingUserRegistered` | `admin.notifications` | New user registered via invite |

---

## 9. Security Model (summary)

| Concern | Approach |
|---|---|
| Authentication | Sanctum Bearer tokens — revoked on logout and on every new login |
| OTP | 6-digit code, bcrypt-hashed, 10-min expiry, max 3 attempts |
| Device trust | SHA-256 hashed cookie, 7-day expiry, DB record per browser |
| New device login | All other sessions revoked on OTP success |
| Password | bcrypt, min 8 chars, change triggers logout of other devices |
| Transport | HTTPS + WSS everywhere, TLS 1.3, HSTS |
| File storage | Private S3 bucket, UUID filenames, 1-hour signed URLs only |
| File upload | Magic-byte MIME validation, blocklist for executable types |
| Media expiry | 7-day auto-delete from `read_at`, S3 lifecycle rule (8-day buffer) |
| API protection | Role middleware + participant checks on every request |
| Rate limiting | Login: 5/min; OTP: 3 attempts, 5 resends/hr; upload: 20/hr/user |

---

## 10. Local Development Setup (complete)

Run these commands once before starting Phase 1. Nothing else should be needed between phases.

### Prerequisites — install on your machine first

```bash
# PHP 8.2+
# MySQL 8.0+
# Redis 7.x
# Node.js 20+ LTS
# Composer 2.x
```

### One-time project setup

```bash
# 1. Create Laravel project
composer create-project laravel/laravel linknest-api
cd linknest-api

# 2. Install all Laravel packages (do this once — all phases need these)
composer require laravel/sanctum
php artisan install:api
composer require pusher/pusher-php-server
composer require laravel/horizon
php artisan horizon:install
composer require minishlink/web-push

# 3. Configure environment
cp .env.example .env
php artisan key:generate

# 4. Edit .env with the following values:
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=linknest
# DB_USERNAME=root
# DB_PASSWORD=your_password
#
# REDIS_HOST=127.0.0.1
# REDIS_PASSWORD=null
# REDIS_PORT=6379
#
# CACHE_STORE=redis
# QUEUE_CONNECTION=database
# SESSION_DRIVER=database
# BROADCAST_CONNECTION=pusher
#
# PUSHER_APP_ID=your_pusher_app_id
# PUSHER_APP_KEY=your_pusher_app_key
# PUSHER_APP_SECRET=your_pusher_app_secret
# PUSHER_APP_CLUSTER=ap2          (use ap1 or ap2 for India/Asia)
#
# VITE_PUSHER_APP_KEY="${PUSHER_APP_KEY}"
# VITE_PUSHER_APP_CLUSTER="${PUSHER_APP_CLUSTER}"
#
# MAIL_MAILER=log      (use log for Phase 1-4; switch to real SMTP in Phase 5)
# MAIL_FROM_ADDRESS=noreply@linknest.local
# MAIL_FROM_NAME=LinkNest
#
# FILESYSTEM_DISK=local   (switch to s3 in Phase 6)

# 5. Create the database
mysql -u root -p -e "CREATE DATABASE linknest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 6. Run all migrations (ALL tables — done once in Phase 1, never re-run from scratch)
php artisan migrate
php artisan db:seed --class=AdminSeeder
php artisan storage:link

# 7. Create Vue frontend (in a separate folder alongside the API)
cd ..
npm create vue@latest linknest-web
# Select: TypeScript No, JSX No, Vue Router Yes, Pinia Yes, Vitest No, ESLint Yes
cd linknest-web

# 8. Install all frontend packages (do this once)
npm install laravel-echo pusher-js axios
npm install -D vite-plugin-pwa
```

### Daily dev startup (3 terminals — run every time you work)

```bash
# Terminal 1 — Laravel API
cd linknest-api && php artisan serve
# Runs on http://localhost:8000

# Terminal 2 — Queue worker (emails, push notifications)
cd linknest-api && php artisan queue:work --queue=emails,notifications,default
# Note: No separate WebSocket process needed — Pusher handles it externally

# Terminal 3 — Vue dev server
cd linknest-web && npm run dev
# Runs on http://localhost:5173
```

### Optional — Horizon dashboard

```bash
cd linknest-api && php artisan horizon
# Open http://localhost:8000/horizon to monitor queue jobs
```

### Admin login (after seeder)

```
URL:      http://localhost:5173/login
Email:    admin@linknest.local
Password: (the one set in AdminSeeder — change before production)
```

---

## 11. Phase Overview

| Phase | Name | Duration | App State at End |
|---|---|---|---|
| [Phase 1](./PHASE-1.md) | Infrastructure, Auth & PWA Shell | Week 1–2 | App boots, OTP login works, PWA installable |
| [Phase 2](./PHASE-2.md) | User Lifecycle (Invites & Approval) | Week 3 | Full onboarding loop — users can join the app |
| [Phase 3](./PHASE-3.md) | Core Chat (Text Messaging) | Week 4–5 | Users can send and receive real-time text messages |
| [Phase 4](./PHASE-4.md) | Chat Enhancements | Week 6 | Reactions, reply, unsend, typing, profile, block |
| [Phase 5](./PHASE-5.md) | Notifications & Presence | Week 7 | Push notifications, online/offline, real email |
| [Phase 6](./PHASE-6.md) | Media Sharing (Images, Video, Files) | Week 8–9 | Full media send/receive with S3 and 7-day expiry |
| [Phase 7](./PHASE-7.md) | PWA Polish & Production Readiness | Week 10 | Offline support, install prompt, production deploy |

---

## 12. Dependency Chain

```
Phase 1 ──► Phase 2 ──► Phase 3 ──► Phase 4 ──► Phase 5 ──► Phase 6 ──► Phase 7
  │            │            │
  │            │            └── Pusher WebSocket foundation used by all phases
  │            └── ALL migrations + models created here — used by every phase
  └── Auth + OTP + device trust — used by every phase
```

Every phase depends on all phases before it. There are no parallel tracks. Each phase must be fully complete and all acceptance criteria passed before the next phase begins.

---

## 13. How to Use These Documents

1. Read this INDEX.md fully before doing anything
2. Complete the one-time setup in Section 10 above
3. Open the current phase document
4. Each phase document contains:
   - **What previous phases delivered** — what you can rely on
   - **What needs to be implemented** — the full task list for this sprint
   - **What this phase does NOT include** — prevents scope creep
   - **Acceptance criteria** — checklist to confirm the phase is truly done
5. Do not start the next phase until every acceptance criteria checkbox is ticked

---

*LinkNest — Phase Index · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher · AWS S3 · vite-plugin-pwa*
