# LinkNest UI/UX changes: summary

*December 2026*

We redesigned the LinkNest screens so they work well on phones, tablets and computers, and fixed 49 problems along the way. The brand blue stays. The server, database and existing features are unchanged.

## The biggest fixes

- You can scroll back through a whole chat. Before, only the latest 50 messages could be read.
- A half-typed message stays in its own chat. Before, it could appear in someone else's.
- The phone's Back button returns to the chat list. Before, it left the app.
- A weak connection no longer logs you out.
- Everyone can log out from their Profile page. Before, regular users had no way to.
- Error messages now appear when something goes wrong, then clear by themselves.
- "Delete for everyone" also removes the text from replies that quoted it.

## Chats

- Messages from the same person are grouped, with dividers for dates and new messages.
- A button jumps to the latest message and shows how many are new.
- One menu holds react, reply, copy and delete. Long-press a message on a phone, or use the button beside it on a computer.
- There is an emoji panel, and one button for attaching photos, videos and files.
- If a message fails to send, it stays in the chat with **Retry** and **Delete**.
- Tap the person's name or picture at the top of a chat to see their profile. Tap a profile photo to see it full size.
- You can search your chats by name and show only unread ones.
- The number of unread messages shows in the browser tab and the phone menu.

## Phones and tablets

- Phones show one screen at a time. Tablets and computers show the chat list and the open chat side by side.
- Most buttons are larger and easier to tap.
- The typing box stays visible when the keyboard opens.
- Admin lists become cards on small screens, so every button can be reached.

## Other pages

- **Login and sign-up:** one clean, matching design, with a button to show the password.
- **Profile:** a Back button, clearer sections and a Log out button.
- **Admin:** clearer lists, and a message with a way to retry when something fails.

## Installed app

- Content is kept clear of the phone's notch and home bar.
- One message tells you when you are offline.
- The install message no longer covers the menu.

## Easier for everyone to use

- Text is easier to read against its background.
- Menus and pop-ups work with a keyboard.
- Buttons and fields are labelled for screen readers.

## Still to do

- **Check on real devices and services:** iPhone, live message delivery, push notifications and file uploads. Testing so far was in Chrome, with some of these simulated.
- **Disconnecting a chat can't be undone.** The app now warns about this. Changing it needs server work.
- **Opening a chat link while offline** shows the browser's error page. Opening the app from its icon works.
- **Not included:** pinned chats, message search and dark mode.

The full list of problems and fixes is in [UI-UX-AUDIT.md](../../../project_scope/UI-UX-AUDIT.md).
