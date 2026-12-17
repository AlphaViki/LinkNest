# LinkNest UI/UX audit

Audit of the Vue front end in `linknest-web/`, done before any interface change.

**Method.** Code review of every view, component, store and the service worker. The running app was then rendered in Chrome with fictional data: 15 page states at 12 viewports (1920×1080, 1600×900, 1440×900, 1366×768, 1024×768, 768×1024, 480×854, 430×932, 390×844, 375×812, 360×800, and 844×390 landscape). An axe-core WCAG 2.x A/AA scan ran at 1440 and 390 wide.

**Evidence column.** *Reproduced* means seen in the running app. *Code* means established by reading the code only.

**Priorities.** P0 critical usability or functional; P1 major responsive or UX; P2 moderate; P3 polish.

## Chat: conversation and thread

| ID | Viewport | Problem | Effect on users | Solution | Priority | Evidence |
|---|---|---|---|---|---|---|
| C1 | 768 and wider | Switching chats reuses the open thread component | A draft for one person appears in another person's chat; paging and block status belong to the previous chat | Key the thread by conversation; store drafts per conversation | P0 | Reproduced |
| C2 | All | Infinite scroll never connects | Only the latest 50 messages can be read | Connect when the top marker appears | P0 | Reproduced (50 → 50) |
| C3 | Mobile | Opening a chat does not change the URL | Phone Back leaves the app instead of returning to the list | Route every chat through `/chat/:id` | P0 | Reproduced |
| C4 | All | Newly accepted chats have no user status | New chat reads "Unavailable", composer disabled until reload | Load the full chat from the existing endpoint | P0 | Code |
| C5 | Touch | Reactions need mouse hover; long-press also fires while scrolling | Phone users cannot reliably react; menus open by accident | One action menu for mouse, touch and keyboard; cancel on move | P1 | Code |
| C6 | All | Message menu is not kept inside the screen; several can be open | Delete and Reply can be off-screen | Clamp position; one open menu | P1 | Code |
| C7 | All | No signal when messages arrive while scrolled up | New messages are missed | Jump-to-latest button with count | P1 | Code |
| C8 | All | Live replies lose their quote; quotes say "Someone" | Replies lack context | Resolve quote and name from loaded data | P1 | Code |
| C9 | All | Another person's reaction is shown as your own | Tapping it does the wrong thing | Work out ownership from `user_ids` | P1 | Code |
| C10 | All | Failed or offline text is kept for one message only and never returned to the composer | Typed messages are lost | Return text to the composer | P1 | Code |
| C11 | Mobile | Long names wrap to three lines in the header | Thread height lost, layout shifts | Single line with ellipsis | P2 | Reproduced |
| C12 | All | Consecutive messages are not grouped | Hard to scan | Group by sender and time | P2 | Reproduced |
| C13 | Wide desktop | Back arrow shown beside the list; lines grow with the window | Confusing control; long lines | Hide Back on two-pane; cap widths | P2 | Reproduced |

## Chat: list, navigation and composer

| ID | Viewport | Problem | Effect on users | Solution | Priority | Evidence |
|---|---|---|---|---|---|---|
| L1 | All | Unread total is always 0 in the tab title and bottom nav | Unread messages go unnoticed | Use the existing unread total | P1 | Reproduced |
| L2 | All | Deleted message text stays in the list preview | Deleted content remains visible | Update the preview | P1 | Code |
| L3 | All | Accept/Reject stay stuck after an error | Request cannot be answered | Handle errors, restore buttons | P1 | Code |
| L4 | All | "Request sent" shows even when sending failed | False confirmation | Confirm only on success | P1 | Code |
| L5 | All | No loading state; list says "No chats yet" while loading | Looks like data loss | Skeleton rows | P2 | Code |
| L6 | Touch | Accept 60×23, attach 32×32, Back 28×31 | Mis-taps | 44px targets | P1 | Reproduced |
| L7 | 480 and below | Three attach icons take about a quarter of the composer | Cramped typing area | One attach menu | P2 | Reproduced |
| L8 | iOS | Inputs under 16px | Page zooms on focus | 16px inputs on touch | P1 | Reproduced (size) |
| L9 | 768 and wider | Stretched purple artwork behind empty-state text | Off-brand, poor legibility | Plain empty state | P2 | Reproduced |

## App shell and PWA

| ID | Viewport | Problem | Effect on users | Solution | Priority | Evidence |
|---|---|---|---|---|---|---|
| S1 | All | First error toasts never clear, later ones never show | Most errors are invisible | Bind to live store state | P0 | Reproduced |
| S2 | All | Every navigation unmounts the page and shows a splash | Flicker, lost scroll position | Splash on first load only | P0 | Code |
| S3 | Installed iOS | No top safe-area padding under a translucent status bar | Header sits under the clock or notch | Safe-area insets | P0 | Code |
| S4 | Mobile browser | `100vh` layouts | Composer can hide behind browser bars | Dynamic viewport units | P1 | Code |
| S5 | All | Two offline banners; one covers the header; socket drops missed | Confusing state, Back blocked | One in-flow banner | P1 | Code |
| S6 | Shared device | Logout keeps the previous user's chats in memory | Next user can see them | Clear state at logout | P1 | Code |
| S7 | Mobile | Install banner covers the bottom nav | Navigation blocked | Place it above the nav | P2 | Code |
| S8 | iPhone Safari tab | Start-up reads `Notification`, which does not exist there | Whole app renders blank | Check for support first | P0 | Reproduced (API removed in Chrome) |

## Other pages

| ID | Page | Viewport | Problem | Effect on users | Solution | Priority | Evidence |
|---|---|---|---|---|---|---|---|
| O1 | Profile | All | No way back, and no logout for normal users | Dead end; cannot sign out | App bar with Back; Log out | P0 | Reproduced |
| O2 | Admin Users | 768 and below | Table clipped by up to 478px | Deactivate/Reactivate unreachable | Cards on small screens | P1 | Reproduced |
| O3 | Admin Invites | 480 and below | Table clipped by up to 293px | Dates and status hidden | Cards on small screens | P1 | Reproduced |
| O4 | Admin Approval | 480 and below | Text squeezed into one-word columns, overlapping buttons | Hard to read before approving | Stack actions below | P1 | Reproduced |
| O5 | Admin | All | Failed requests leave "Loading…" or disabled buttons | Page looks frozen | Error and retry states | P1 | Code |
| O6 | Profile | All | Raw `chat_user` role; unblock note is out of date | Confusing | Plain labels, corrected note | P3 | Reproduced |
| O7 | Login, Register, OTP, Pending | All | Card sits at the top; edge-to-edge shadow on phones; 31px buttons | Unfinished first impression | Shared auth layout | P2 | Reproduced |
| O8 | Register | All | No show-password control | Typing errors | Add toggle | P3 | Reproduced |

## Accessibility and consistency

| ID | Viewport | Problem | Effect on users | Solution | Priority | Evidence |
|---|---|---|---|---|---|---|
| A1 | All | Low-contrast text, up to 63 elements on one page | Hard to read | Text tokens at 4.5:1 or better | P1 | Reproduced (axe) |
| A2 | All | Send, select and name fields have no accessible name; page has no language | Screen readers cannot identify them | Labels, `lang` | P1 | Reproduced (axe) |
| A3 | All | Dialogs lack focus trap, Esc and focus return | Keyboard users get lost | One shared dialog | P1 | Code |
| A4 | All | Focus outlines removed on inputs | Keyboard position unclear | Shared focus ring | P1 | Code |
| A5 | All | Broken image shown when an avatar fails to load | Looks faulty | Fall back to initials | P2 | Reproduced |
| A6 | All | Emoji as icons; repeated button, avatar and modal styles | Inconsistent across devices | Shared icons and components | P2 | Reproduced |
| A7 | All | Browser `confirm()` boxes | Unstyled, jarring in the installed app | Shared confirm dialog | P2 | Code |

## Found during retesting

| ID | Viewport | Problem | Effect on users | Solution | Priority | Evidence |
|---|---|---|---|---|---|---|
| S9 | All | Any failed session check (lost network, server error) deletes the login token | Users are logged out by a weak connection | Sign out only on a 401; show a "Can't connect" retry screen at start-up | P0 | Code; fix tested |
| S10 | All | The "session expired" message is removed before it can be read | Users do not know why they were logged out | Keep it until the login page is left | P2 | Reproduced |
| C14 | All | After a dropped connection, chats not opened in that session keep old previews and unread counts | Missed messages | Reload the list on reconnect | P1 | Reproduced |
| C15 | All | Deleting a message leaves its text readable in replies that quote it, until a reload | "Delete for everyone" does not fully remove the text | Clear the quoted copy as well | P1 | Reproduced |
| O9 | All | Uploaded profile photos never appear, and chat photos, videos and files fail to send, when files are stored on the server's own disk | Changing a photo seems to do nothing; attachments cannot be sent | Serve stored files through signed links (`serve` on the `local` disk) and pass `/storage` through the dev server | P0 | Reproduced |
| O10 | Mobile | Profile photos over 2 MB are refused | Most phone photos are too large | Crop and shrink the photo before uploading | P1 | Code; fix tested |

## Resolution

All 51 issues are fixed, all in `linknest-web/` except O9, which also needed one line in `config/filesystems.php`. Two solutions differ from the tables above:

- **C10:** unsent messages stay in the thread with Retry and Delete, and survive a reload. They are not returned to the composer.
- **S7:** on phones the install banner sits at the top of the page, not above the navigation.

**Checked after the changes**

- 15 page states at the 12 viewports above, and again at 932×430, 854×480, 812×375 and 800×360: no horizontal overflow or clipped controls. No automated WCAG A/AA violations (axe) at 1440 and 390 wide.
- 131 functional checks in Chrome covering chat, live events, offline, uploads, forms, admin, keyboard use and PWA install. Two failed once because the test waited too briefly; both passed on every repeat.
- A visible Chrome run of 29 checks, logging in with an emailed code as a member, a phone user and an admin. It found C15, now fixed; all 29 pass.
- 33 checks with real uploads, at phone and desktop size: JPG, PNG, WebP, a 7.6 MB photo, a rotated phone photo, a file that is not an image, removing a photo, and sending a photo and a file in a chat. O9 was missed at first because earlier upload checks used a simulated server reply.
- `php artisan test`: 149 pass and 1 fails, the same as before the work (`UserModelTest`, "is online returns true when last seen within 5 minutes").

**Not directly tested:** S2 (splash only on first load) and L5 (skeleton rows).

**Remaining**

- Chat uploads are limited to 2 MB on any computer where PHP's `upload_max_filesize` is still 2M. The app itself allows 20 MB.
- With files on the server's own disk, a downloaded chat file opens in the browser under a generated name instead of saving under its original one.
- Reaction chips under a message are 26px high on touch screens, above the 24px WCAG minimum but below the 44px target used elsewhere.
- Disconnecting a chat cannot be undone: the API answers `ALREADY_CONNECTED` to a new request. The dialog now says so. A fix needs a backend change.
- Opening `/chat` directly while offline shows the browser's error page. Starting from the installed icon (`/`) works. A fix needs a service worker change.

**Needs a manual check:** iOS Safari with a real notch and keyboard, live Pusher delivery, push notifications, and uploads to S3.
