# LinkNest — Phase 6: Media Sharing (Images, Videos & Files)

**Phase:** 6 of 7  
**Sprint Duration:** Week 8–9  
**App State at End of Phase:** Users can send images, videos, and file attachments in chat. All media is stored on AWS S3, accessible only via temporary signed URLs, and automatically deleted 7 days after the recipient first sees it. Users can download any media before it expires. Push notifications include media-type-specific content. Audio messaging is intentionally excluded and deferred to post-MVP.

---

## What Previous Phases Delivered

**Phase 1:** All migrations (messages table with `file_path`, `file_mime`, `file_size`, `file_name`, `media_expires_at`), models, PWA shell  
**Phase 2:** User onboarding complete  
**Phase 3:** Text messaging fully working, `MessageSent` broadcast carries media fields (null for now)  
**Phase 4:** Reply-to works for media (quoted block shows "📷 Photo" etc.)  
**Phase 5:** Push notification infrastructure complete, `NotifyMediaExpiring` command stubbed, real SMTP working

---

## Goal of This Phase

Add image, video, and file attachment sending. Build the complete media lifecycle: upload → display → 7-day seen-based expiry → download → tombstone. Audio messaging is the lowest priority feature and is deferred to post-MVP.

---

## Dependencies

- Phase 3: `messages` table has all media columns; `MessageController::store` already handles `type` field
- Phase 5: Push notification infrastructure ready — media push notifications activate here
- AWS S3 account, IAM user, and bucket must be configured before starting this phase
- `ExpireOldMedia` command structure defined — needs to be fully implemented here

---

## AWS S3 Setup (Pre-Phase)

Before writing any code, complete the following AWS configuration:

1. Create S3 bucket: `linknest-production` (or environment-specific name)
2. Enable **Block all public access**
3. Enable **Server-side encryption (SSE-S3)**
4. Disable versioning
5. Create lifecycle rule:
   ```json
   {
     "ID": "expire-chat-media",
     "Filter": { "Prefix": "media/" },
     "Status": "Enabled",
     "Expiration": { "Days": 8 }
   }
   ```
6. Create IAM user with policy restricted to `s3:PutObject`, `s3:GetObject`, `s3:DeleteObject` on `arn:aws:s3:::linknest-production/media/*` and `arn:aws:s3:::linknest-production/avatars/*` only
7. Add credentials to `.env`:
   ```
   FILESYSTEM_DISK=s3
   AWS_ACCESS_KEY_ID=...
   AWS_SECRET_ACCESS_KEY=...
   AWS_DEFAULT_REGION=ap-south-1
   AWS_BUCKET=linknest-production
   ```
8. For local development: keep `FILESYSTEM_DISK=local`

---

## What Needs to Be Implemented

### 1. Backend — Media Upload Endpoint

**`MediaController`**

`POST /api/media/upload`
- Auth: Bearer + active
- Accepts: multipart/form-data with `file` and `type` (image | video | file)
- Note: `voice` type is intentionally excluded from Phase 6 — post-MVP

**Validation pipeline:**
1. Size check: max 20 MB
2. MIME check: read file magic bytes using `finfo_file()` — do NOT trust Content-Type header or extension
3. Type-specific allowed MIMEs:

| Type | Allowed MIMEs |
|---|---|
| `image` | image/jpeg, image/png, image/webp, image/gif |
| `video` | video/mp4, video/webm, video/quicktime |
| `file` | application/pdf, application/msword, application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/vnd.ms-excel, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-powerpoint, application/vnd.openxmlformats-officedocument.presentationml.presentation, text/plain, text/csv, application/zip, application/x-rar-compressed |

4. Blocklist (regardless of rename): application/x-php, application/x-sh, application/x-executable, text/html, application/javascript, and all other executable/script MIMEs

**Storage:**
- Generate UUID filename: `{uuid}.{original_extension}`
- Store to S3 at key: `media/{type}/{year}/{month}/{uuid}.{ext}`
- Store `original_filename` for download headers

**Response:**
```json
{
  "success": true,
  "data": {
    "file_path": "media/images/2025/06/uuid.jpg",
    "file_name": "photo.jpg",
    "file_size": 2048576,
    "file_mime": "image/jpeg",
    "file_url": "https://s3.amazonaws.com/...?signed..."
  }
}
```

**Upload failure handling:**
- If S3 upload fails: return 500 `{ code: "UPLOAD_FAILED", message: "Upload failed. Please try again." }`
- No DB row is written if upload fails — atomic: upload first, message insert after
- Signed URL in the response is valid for 24 hours (for immediate display after upload)

### 2. Backend — Send Media Message

Update `MessageController::store` to accept media fields alongside `type`:

```
POST /api/conversations/{id}/messages
Body: {
  type: "image" | "video" | "file",  // or "text" as before
  body: null,                          // null for media
  file_path: "media/images/...",       // from upload response
  file_name: "photo.jpg",
  file_size: 2048576,
  file_mime: "image/jpeg",
  reply_to_id: null                    // optional
}
```

- Validates that `file_path` starts with `media/` — prevents injecting arbitrary S3 paths
- Creates message row with all file fields
- Generates a fresh 1-hour signed URL for the `file_url` field in the response and broadcast
- Broadcasts `MessageSent` — the event payload now includes `file_url`, `file_name`, `file_size`, `file_mime`

### 3. Backend — File URL Generation (Signed URLs)

Every time a message with a `file_path` is returned from the API, a fresh signed URL must be generated. This applies to:
- `GET /api/conversations/{id}/messages` — each message with a file gets a fresh signed URL
- `MessageSent` broadcast event — includes the signed URL at broadcast time
- `GET /api/admin/conversations/{id}/messages` — admin view also gets signed URLs

Signed URL generation:
```php
Storage::disk('s3')->temporaryUrl($message->file_path, now()->addHours(24))
```

> **Why 24 hours, not 1 hour:** A 1-hour TTL causes image thumbnails and video players to silently break after the URL expires — the `<img>` and `<video>` tags hold the stale URL in their `src` attribute with no automatic refresh. At our scale (private bucket, ~100 users), a 24-hour signed URL is still secure. The file is still in a private bucket — the URL cannot be accessed without the signature. 24 hours gives a comfortable window for a user to leave the app open, return to it, and still see their media. If the app is left open for more than 24 hours and the user scrolls to old messages, the API re-issues fresh URLs on the next fetch — no extra client-side refresh logic needed.

If `file_path IS NULL` (media has expired): return `file_url = null`. Frontend shows tombstone.

### 4. Backend — Download Endpoint

`GET /api/media/download/{messageId}`
- Validates the requesting user is a participant in the conversation containing this message
- If `file_path IS NULL`: return HTTP 410 Gone `{ code: "MEDIA_EXPIRED", message: "This media has expired." }`
- Generates a signed URL with `ResponseContentDisposition: attachment; filename="{original_filename}"`
- Returns `{ success: true, data: { download_url } }`
- Vue opens `download_url` in a new tab — browser downloads with the original filename

### 5. Backend — Media Expiry Lifecycle

**Update `MessageController` read endpoint:**
- When `POST /api/conversations/{id}/messages/read` is called, for each newly-read message that has a `file_path`:
  - If `media_expires_at IS NULL`: set `media_expires_at = read_at + 7 days`
  - `read_at` was already set in Phase 3 — this adds the expiry timestamp

**`ExpireOldMedia` scheduled command** — runs nightly at 02:00:
- Finds all messages where `media_expires_at < now()` AND `file_path IS NOT NULL`
- Always filter by `created_at < now() - interval 7 days` to leverage the existing index
- Processes in batches of 500 using `chunk(500)` — never a single bulk update across the whole table
- Sets `file_path = null`, `file_name = null` in the database per chunk
- (S3 lifecycle rule deletes the actual file after 8 days — 1-day buffer)

```php
// Correct pattern — chunked to avoid table lock contention
Message::whereNotNull('file_path')
    ->where('media_expires_at', '<', now())
    ->where('created_at', '<', now()->subDays(7))
    ->chunk(500, function ($messages) {
        foreach ($messages as $message) {
            $message->update(['file_path' => null, 'file_name' => null]);
        }
    });
```

**`NotifyMediaExpiring` scheduled command** — runs daily at 08:00 (stub from Phase 5, now active):
- Finds messages where `media_expires_at BETWEEN now() AND now() + 24 hours` AND `file_path IS NOT NULL` AND `expiry_notified_at IS NULL`
- Dispatches `SendWebPushNotification` to both sender and recipient
- Dispatches `MediaExpiringEmail` to both sender and recipient
- Sets `expiry_notified_at = now()`

Add `expiry_notified_at` nullable timestamp column to `messages` table via migration.

**`CleanOrphanMedia` weekly command** — runs every Sunday at 01:00:
- Lists all S3 objects under the `media/` prefix
- Cross-references against `messages.file_path`
- Deletes any S3 object older than 24 hours with no matching DB row (orphan from failed inserts)

### 6. Backend — Admin Media Moderation

Update `GET /api/admin/conversations/{id}/messages`:
- Admin can see all media messages with signed URLs
- Expired media shown with `file_url = null` (tombstone — same as users)
- Admin has no special ability to extend expiry or retrieve expired files

### 7. Frontend — Image Messages

**Sending:**
- Image icon in `MessageInput.vue` opens file picker (JPEG/PNG/WebP/GIF, max 20 MB)
- On file select: show a preview thumbnail above the input with a progress bar
- Upload to `POST /api/media/upload` with `type = image`
- On upload success: auto-send the message with the returned `file_path` etc.
- On upload failure: show "Upload failed — tap to retry" with a retry button

**Displaying:**
- Image message bubble shows a thumbnail (max 200px wide, auto-height with aspect ratio preserved)
- Tap thumbnail → opens `ImageViewer.vue` (full-screen lightbox)
- Bottom of lightbox: download icon button

**`ImageViewer.vue`:**
- Full-screen dark overlay
- Pinch-to-zoom on mobile
- Swipe down or tap X to close
- Download button: calls `GET /api/media/download/{messageId}`, opens returned URL
- If `file_url = null`: lightbox not openable, thumbnail replaced with "Image expired" tombstone

**Expiry countdown:**
- If `media_expires_at` is within 24 hours: show warning label below thumbnail: `"Expires in Xh — save now"`
- Download button prominently visible

### 8. Frontend — Video Messages

**Sending:**
- Video icon in `MessageInput.vue` opens file picker (MP4/WebM/MOV, max 20 MB)
- Same upload flow as images: preview, progress bar, auto-send on success

**Displaying:**
- Video message bubble shows a `<video>` element with `controls`, `preload="metadata"`, and the signed URL as `src`
- A thumbnail (first frame) is shown before play — browser handles this via `preload="metadata"`
- Download button below the video player
- If `file_url = null`: player replaced with "Video expired" tombstone

**Note:** No server-side transcoding in Phase 6. Users are advised to compress large videos before sending. The 20 MB limit naturally restricts duration.

### 9. Frontend — File Attachments

**Sending:**
- Paperclip icon in `MessageInput.vue` opens file picker (PDF/DOCX/XLSX/PPTX/TXT/CSV/ZIP/RAR, max 20 MB)
- Same upload flow as above

**Displaying:**
- File message bubble shows a card: file type icon (PDF, ZIP, DOC etc.), original filename, human-readable file size (e.g. "4.2 MB")
- Primary action: Download button (calls download endpoint)
- If expired: card replaced with "File expired" tombstone, download button removed

**File type icons:**
- Use a simple map of MIME type → icon name from a free icon library already in the project
- PDF → red document icon, ZIP → archive icon, Word/Excel/PPT → their respective icons, generic file → default

### 10. Frontend — MessageInput Updates

**`MessageInput.vue`** additions for Phase 6:
- Image icon, video icon, paperclip icon in the input toolbar
- Each opens its own file picker with type-specific `accept` attributes
- Upload progress bar shown inline above the input (replaces the file preview)
- Send button disabled during upload
- Cancel button during upload — aborts the upload request and removes the preview
- After successful upload: input is cleared and message sent immediately (no manual "send" needed for media)

**`ReplyPreview.vue`** update:
- For media reply-to: show the media type text instead of body
  - Image: `📷 Photo`
  - Video: `🎬 Video`
  - File: `📎 {filename}`
  - Expired: `📎 Media (expired)`

### 11. Frontend — Message Bubble Updates

**`MessageBubble.vue`** — add media rendering branches:

```
if type == "text"   → show body text
if type == "image"  → show ImageBubble (thumbnail + download)
if type == "video"  → show VideoBubble (player + download)
if type == "file"   → show FileBubble (card + download)
// voice: post-MVP
```

For all media types:
- If `file_url == null` AND `is_deleted == false`: show the "X expired" tombstone
- If `is_deleted == true`: show "This message was deleted" (same as text)
- Expiry countdown warning when `media_expires_at` is within 24 hours

### 12. Frontend — Pinia Store Updates

**`chat.js`** additions:
- On `MessageSent` event: if `file_url` is set, store the signed URL in the message object
- Note: signed URLs expire after 1 hour — when a user scrolls up and loads old messages, the API re-issues fresh signed URLs from the `GET /api/conversations/{id}/messages` response. No special client-side refresh logic needed.

---

## What This Phase Does NOT Include

| Feature | Phase / Note |
|---|---|
| Audio / voice notes | Post-MVP (lowest priority) |
| Server-side video transcoding | Post-MVP |
| Image compression on upload | Post-MVP |
| PWA offline caching of media | Phase 7 |
| Per-user configurable expiry window | Post-MVP |

---

## How the App Works at End of Phase 6

**Sending an image:**
1. Alpha taps the image icon → selects a photo
2. Thumbnail preview + upload progress bar appears
3. Upload completes → message automatically sent
4. Beta sees the image thumbnail in real time via WebSocket
5. Beta taps the thumbnail → full-screen lightbox with download button
6. Both see "Expires in 6d 23h" (once Beta has read the message)
7. 7 days after Beta first opened the conversation → image shows "Image expired"

**Sending a file:**
1. Alpha taps the paperclip → selects a PDF
2. File card appears: "Report.pdf · 3.4 MB · Download"
3. Beta taps Download → browser downloads "Report.pdf"
4. 7 days after Beta reads → "File expired" tombstone

---

## Acceptance Criteria

- [ ] Image, video, and file uploads work — files appear on S3 with UUID keys
- [ ] Media messages display correctly in the chat bubble
- [ ] Signed URLs work — media loads in the browser from S3
- [ ] Download button delivers the file with the original filename
- [ ] `media_expires_at` is set to `read_at + 7 days` when the recipient first reads the message
- [ ] `ExpireOldMedia` command nulls `file_path` on expired messages
- [ ] Expired messages show the correct tombstone ("Image expired", "Video expired", "File expired")
- [ ] Expiry countdown shows within 24 hours of expiry
- [ ] Push notification and email sent to both parties 24 hours before expiry
- [ ] `CleanOrphanMedia` command deletes orphaned S3 files
- [ ] Upload failure shows retry UI — no ghost message row created in DB
- [ ] Upload can be cancelled mid-way
- [ ] Admin can see media messages in read-only chat tab with tombstone display for expired media
- [ ] MIME validation blocks executable file types even if renamed to a safe extension
- [ ] Files larger than 20 MB are rejected with a clear error message

---

*Phase 6 of 7 — LinkNest · Stack: Laravel 11 · Vue 3 · MySQL · Redis · Pusher · AWS S3*
