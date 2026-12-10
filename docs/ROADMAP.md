# Roadmap

## Done

**The diary.** Daystack is a private diary you can share on purpose, running on Laravel 13, Filament 5 and
Livewire 4 with the 2004 column-blog look and optional desktop chimes (off by default).

- **Write.** Entries with a title, mood, music, pictures and Markdown; Private, Friends or Public; drafts and
  scheduling; edit history; "Tidy it up" with Claude, only on request.
- **Journal.** Each member's page with a calendar and archives, showing only what the viewer may read. Days follow
  the writer's time zone.
- **Friends.** Add someone to let them read your Friends entries, with no approval step. The friends page lists your
  entries plus everything you may read from the people you added.
- **Comments and notifications.** Threaded comments on entries you can read; notifications for comments, replies and
  new friends, only to people who can still read the entry.
- **Tasks.** A private list with a done-today view.
- **Sign-in.** Email sign-up and sign-in, password reset, email verification (off by default), and Google sign-in
  (needs your keys).
- **Admin area** (`/admin`). A moderator of Public entries only: remove entries and comments, block and unblock
  accounts. Admins see no Private or Friends entries, drafts, tasks, or tidy requests.
- **Privacy tests.** A suite covering every access rule across the pages, the Livewire actions and both panels.
- **Housekeeping.** Daily cleanup of unused uploads, `robots.txt`, production build check.

## Next, in the order I would do them

1. **Go live.** Choose hosting, a PostgreSQL or MySQL database, a custom domain, a real mail sender, email
   verification on. Steps are in the README. Needs the owner's approval.
2. **Edit a comment** (today a comment can only be removed and rewritten).
3. **Friend requests** if "add without asking" turns out to be too open, and a way to see who added you.
4. **Search your own entries.**
5. **Notification preferences** and an email digest.
6. **Report an entry or comment**, with a queue for moderators.
7. **Cover images** on entries and social preview images.
8. **Delete my account** and export my writing as Markdown files.
9. **Recurring tasks** and due dates.

## Later

- Video and file attachments.
- A visual editor on top of the same Markdown for people who would rather not see the syntax.
- Keyset pagination once lists get deep.
- RSS feed per journal for Public entries.
- Rate limits on commenting and a captcha on sign-up, before opening to the public at scale.
- Browser tests in CI alongside the access-rule tests.
