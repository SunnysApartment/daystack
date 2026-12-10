# Database guide

The schema is defined by the migrations in `database/migrations/`: the Laravel defaults (users, sessions, password
reset tokens, cache, jobs), `2026_12_09_000001_create_content_tables.php` (entries, revisions, comments, friend links,
image records), `2026_12_09_131401_create_notifications_table.php` (Laravel's database notifications) and
`2026_12_10_000001_create_tasks_table.php`. Nothing is live yet, so the migrations are edited in place; once there is
live data, change the schema by adding a new migration (`php artisan make:migration <name>`), then run
`php artisan migrate` and `php artisan test`. Local work uses SQLite; online use PostgreSQL or MySQL. Nothing depends
on SQLite-only behaviour.

## Principles

1. **Access rules live in one place per model.** `Post::listable()` decides what a stranger's list may show,
   `Post::openableBy($viewer)` decides who may open an entry, and `Post::moderatable()` decides what the admin may
   see. Pages, Livewire actions and admin queries read entries only through these, never with their own
   `visibility` conditions.
2. **Derived values are written by model events and observers, not from request input.** Slugs, excerpts, reading
   time, revisions, comment counts and notifications cannot be forged because models do not allow mass assignment of
   those columns (`comment_count`, `is_admin`, `blocked_at`, `author_id`, `done_at` and so on).
3. **Database constraints back up the rules**: one friend link per pair, unique usernames, unique slugs per writer.

## Tables

```
users ──┬─< posts ──┬─< post_revisions
        │           └─< comments (self-nesting via parent_id)
        ├─< follows (follower, following)
        ├─< tasks
        ├─< notifications
        └─< attachments
```

| Table | Purpose | Notable columns and constraints |
| --- | --- | --- |
| `users` | One per account (sign-in and journal in one row) | `username` unique, up to 30 characters; `links`; `default_visibility` (private by default); `timezone`; `is_admin` and `blocked_at` (set only by the console command and the admin area); `google_id` |
| `posts` | Every entry, including drafts | `visibility` (private, friends, public; private by default); `status` (draft, published); `mood`, `music` optional; `published_at` (future = scheduled); (`author_id`, `slug`) unique, the slug ends in a random suffix so links cannot be guessed; `excerpt`, `reading_minutes`, `comment_count` are derived |
| `post_revisions` | Previous title and text, saved whenever an entry's text changes | readable by the writer only |
| `comments` | Discussion under an entry | `parent_id` for replies (same entry); `removed_at` keeps the thread shape when a comment is removed |
| `follows` | Friend links. A row with `follower_id` A and `following_id` B means "A added B" | one row per pair; cannot add yourself. B may read A's Friends entries; the reverse needs its own row |
| `tasks` | A member's private task list | `user_id`; `body` up to 200 characters; `done_at`. A done task stays on the list until the end of the owner's local day |
| `notifications` | Laravel database notifications: comment, reply, added as friend | |
| `attachments` | A record of each uploaded picture; the file is on the private `local` disk under `media/{user id}/`, and the entry links to it as `/media/{attachment id}` | 5 MB limit; PNG, JPEG, GIF, WebP; unused ones are removed after 24 hours by `daystack:prune-attachments` |

## Who can see what

An entry is *live* when it is published and its publish time has passed. Drafts and scheduled entries are never live.

| Thing | Visible to |
| --- | --- |
| Live Public entry of an unblocked writer | Everyone, in lists and by link; search engines may index it |
| Live Friends entry | Its writer, and every member the writer added (a `follows` row from the writer to that member). Nobody else, and never in any stranger's list |
| Private entry, draft, scheduled entry | Its writer only |
| Entries and comments of a blocked account | Hidden from everyone else |
| Comments on an entry | Whoever can open the entry; they never reveal a hidden entry |
| A member's friends list | That member only, on their own journal page |
| Profile name, bio, links | Everyone |
| A picture in an entry (`/media/{id}`) | Its owner, and whoever can open that entry at that moment |
| Tasks, revisions, notifications, attachment records | Their owner only |

A hidden entry and a missing entry give the same 404. A Livewire action on something you may not touch gives a 403.
Admins get no extra reach into entries.

**What the admin can see.** The admin is a moderator of Public content. They see live Public entries (any writer,
blocked ones included), comments on those entries, and account names and emails. They can remove those entries and
comments, and block or unblock an account. They never see Private or Friends entries, drafts, scheduled entries,
comments on any of them, tasks, or tidy requests; those are not in any admin query, and the pages for them return
404. If an entry changes from Public to Friends or Private, it and its comments leave the admin's view at once.
Admin status is granted only by `php artisan daystack:make-admin {username}` (`--revoke` removes it); a blocked admin
must be demoted with `--revoke` before the web can unblock them.

Who can change what: people create, edit and delete their own entries, tasks and profile; remove their own
comments; and add or remove friends. A comment can also be removed by the entry's writer. With
`DAYSTACK_REQUIRE_VERIFIED_EMAIL=true`, unverified members cannot write, comment or add friends.

## Tidy it up

The Write page's "Tidy it up" sends the entry text to the Claude API when, and only when, the member presses the
button (and `ANTHROPIC_API_KEY` is set). Nothing is stored. Limits: 30 per member per hour, 20,000 characters, a 30
second timeout. If it fails, the entry is left unchanged.

## Known limits and shortcuts

- **Pictures in entries** are on the private `local` disk and only reach a browser through `/media/{id}`, which sends
  the file to its owner, or to someone who may open the entry it belongs to right now (the same `openableBy` rule),
  and answers 404 to everyone else. A removed friend, or anyone after the entry is deleted, gets the 404. The
  response is marked `private, no-store` so no shared cache keeps a copy. The owner can still open a picture of a
  deleted entry until the daily prune removes it. Profile pictures stay on the `public` disk.
- **Pagination** is by offset, 20 per page (`config/daystack.php`). Switch to keyset pagination when lists get deep.
- **Deleting an account** is not exposed in the app.
- **There is no search or tag browsing.** Entries are found through each journal's calendar and archives.
