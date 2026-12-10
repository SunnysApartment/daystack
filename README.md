<p align="center">
  <a href="https://daystack.sunnysapartment.com">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="public/logo-dark.svg">
      <img src="public/logo.svg" alt="Daystack" width="258">
    </picture>
  </a>
</p>

<p align="center">
  <a href="https://github.com/SunnysApartment/daystack/actions/workflows/tests.yml"><img src="https://github.com/SunnysApartment/daystack/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-4a6d94" alt="MIT licence"></a>
</p>

<p align="center"><b><a href="https://daystack.sunnysapartment.com">Try it at daystack.sunnysapartment.com</a></b>, free.</p>

# Daystack

A private diary you can share on purpose. Write your day, keep it to yourself, share it with the friends you add, or
publish it for anyone. Every entry has a mood and an optional line of music, and each member has a small private task
list. The site looks like a 2004 column blog. Members write in the app; the site owner moderates public entries in a
separate admin area.

Built with Laravel 13, Filament 5 and Livewire 4. Local development uses SQLite; production uses PostgreSQL or MySQL.

## Set up on Windows

You need PHP 8.3 (with `pdo_sqlite`, `intl`, `mbstring`, `gd`, `zip`, `fileinfo`, `openssl`), Composer and Node.js.

```
composer run setup
php artisan migrate:fresh --seed
composer run dev
```

`composer run setup` installs packages, copies `.env.example` to `.env`, generates the app key, migrates and
builds the front end. `php artisan migrate:fresh --seed` wipes the database and loads the demo data: the accounts Ada
and Grace, who have added each other, each with about ten entries (Private, Friends and Public, with moods and
music), a draft, three tasks, and some comments. The demo accounts' password is in `database/seeders/DemoSeeder.php`.
`composer run dev` starts the app at http://localhost:8000 together with its helper processes.

| Command | What it does |
| --- | --- |
| `composer run dev` | Run the site and its helpers for local work |
| `php artisan test` | Run the whole test suite, including the privacy tests |
| `php artisan migrate:fresh --seed` | Reset the database and reload the demo data |
| `php artisan daystack:make-admin {username}` | Make an account an admin (`--revoke` takes it away) |
| `php artisan daystack:deliver` | Send today's letters and family questions |
| `php artisan daystack:prune-attachments` | Delete uploaded images no entry used within 24 hours |
| `php artisan schedule:work` | Run scheduled jobs locally |
| `npm run build` | Build the front end for production |

## Where things are

| Address | What |
| --- | --- |
| `/` | Welcome page for visitors; members go to their journal |
| `/write`, `/write/{id}` | Write or edit an entry: visibility, mood, music, pictures, drafts, scheduling, "Tidy it up" |
| `/u/{username}` | A member's journal, with a calendar and archives. Shows what the viewer may read |
| `/u/{username}/{slug}` | One entry and its comments |
| `/friends` | Your entries plus the entries you may read from the people you added, newest first |
| `/tasks` | Your private task list |
| `/shared`, `/shared/{id}/{day}` | Shared journals: several people's pages for the same day, side by side |
| `/shared/join/{token}` | An invitation to one, for one person, once |
| `/letters`, `/letters/{id}` | Letters sealed until a day you pick; `/letter/{id}` is the recipient's private link |
| `/stories`, `/stories/{id}` | Weekly questions for a relative, and their answers; `/stories/{id}/print` is the book, `/story/{id}` the private link they answer from |
| `/ask` | Ask a question, answered from your own entries by Claude |
| `/dashboard` | Account page: sign-in, registration, password reset, email verification, profile and notifications |
| `/admin` | Admin area, admins only |
| `/robots.txt` | Lets search engines read Public entries; blocks the members' own pages |

## Privacy model

- **Three visibility levels.** *Private* entries are the writer's only. *Friends* entries are for the people the
  writer added. *Public* entries are for everyone, including search engines. New entries and new accounts start at
  Private.
- **Adding a friend** needs no approval. If Ada adds Grace, Grace may read Ada's Friends entries (and their
  comments), and Grace is told. Ada gets nothing from Grace until she adds Ada back. Removing a friend deletes nothing;
  the former friend just stops seeing those entries.
- **Drafts and scheduled entries** are the writer's only until they publish.
- **A hidden entry looks the same as a missing one:** both give the same "not found" page.
- **Comments** follow their entry. You can comment on what you can read. Notifications go only to people who can
  read the entry at that moment.
- **Tasks** are private to their owner. No one else, the admin included, ever sees them.
- **Shared journals** are kept apart from entries. A member reads the others' pages for a day only after writing their
  own, and never for days before they joined. When someone leaves, is removed, or the journal ends, their pages move to
  their own journal as Private entries. The longest-standing member can remove people and end it.
- **Sealed letters** cannot be read by anyone, their writer included, until their day in the writer's time zone. This is
  a promise the app keeps, not encryption: whoever runs the database could read them.
- **Family stories** belong to the member who asked. The person answering needs no account: their signed link opens that
  one question. They get one email, and more only after they answer; every email has a link that stops them for good.
- **Ask your journal** is off until a member turns it on. It sends only that member's own posted entries to Claude, when
  they ask, never drafts, sealed letters, shared journals or anyone else's words. Questions and answers are not stored.
- **Email to outsiders** (invitations, first letters and questions) is limited to 10 a day per member.
- **Blocked accounts** cannot sign in, and their entries and comments are hidden from everyone else.
- **The admin is a moderator of Public content only.** An admin lists and removes entries that are currently
  Public, removes comments on those entries, and blocks or unblocks accounts. An admin never sees Private or Friends
  entries, drafts, scheduled entries, comments on them, tasks, shared journals, letters, stories, or tidy requests. If an entry changes from Public
  to Friends, it leaves the admin's view. The tests prove an admin is refused these like any stranger.
- **Admins are made only from the console:** `php artisan daystack:make-admin {username}` (add `--revoke` to remove).
  There is no web form for it. A blocked admin must first be demoted with `--revoke` before they can be unblocked
  from the web.
- **Tidy it up.** The Write page can ask Claude to tidy an entry. It does so only when you press the button, and the
  button is hidden unless `ANTHROPIC_API_KEY` is set. Your text is sent to Claude for that request only; nothing is
  stored, and no one else sees it.

## Settings

Copy `.env.example` to `.env`. The keys the app reads:

| Key | Meaning |
| --- | --- |
| `APP_URL` | The site's public address; must be right for links, mail and Google sign-in |
| `DB_*` | Database. SQLite locally; set `DB_CONNECTION` to `pgsql` or `mysql` with host, port, name, user and password online |
| `MAIL_*` | Outgoing mail. `MAIL_MAILER=log` writes mail to the log file locally |
| `DAYSTACK_REQUIRE_VERIFIED_EMAIL` | `false` by default. When `true`, an unverified member can read and sign in but cannot write, comment or add friends. Seeded accounts are verified |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Google sign-in. The button stays hidden until the keys are set. In Google's console allow the redirect `APP_URL/auth/google/callback` (the default if `GOOGLE_REDIRECT_URI` is empty) |
| `ANTHROPIC_API_KEY` | Turns on "Tidy it up" and "Ask your journal". Empty (the default) hides both |
| `DAYSTACK_TIDY_MODEL` | The Claude model used for both; `claude-haiku-5-5` by default. Limits: 30 tidies per member per hour (20,000 characters each); 20 questions per member and 300 for the whole site per day (200,000 characters of journal each) |
| `QUEUE_CONNECTION` | `database` |

The page size (20) is set in `config/daystack.php`.

## Sounds

Soft desktop chimes for publishing, comments, adding a friend and errors. They are off by default; a speaker switch in
the site sidebar and in the account menu turns them on for that browser only. They play only in response to your own
actions.

## Scheduled jobs

`daystack:deliver` runs daily: it sends letters whose day has come and the week's family questions, at most 20 of each
per run. `daystack:prune-attachments` runs daily and removes uploaded images no entry used within 24 hours. Locally run
`php artisan schedule:work`. Online, add one cron entry that runs every minute:

```
* * * * * cd /path/to/daystack && php artisan schedule:run >> /dev/null 2>&1
```

Publishing a scheduled entry does not need the scheduler.

## Going online

1. A PostgreSQL or MySQL database; set the `DB_*` keys.
2. Set `APP_ENV=production`, `APP_DEBUG=false` and `APP_URL` to the real address, and generate a key with
   `php artisan key:generate`.
3. Set up a real mail sender in `MAIL_*`, and consider turning `DAYSTACK_REQUIRE_VERIFIED_EMAIL` on.
4. Add the Google keys if you want Google sign-in, and `ANTHROPIC_API_KEY` if you want "Tidy it up".
5. `composer install --no-dev --optimize-autoloader`, `npm install` and `npm run build`.
6. `php artisan migrate --force`, then `php artisan storage:link` so profile pictures are served. Pictures in entries
   are kept off the public folder (in `storage/app/private`) and served through `/media/{id}` only to people who may
   read the entry, so back up that folder too.
7. Add the scheduler cron entry above. A queue worker is not needed today, because nothing is queued.
8. `php artisan optimize`. After changing `.env` or code, run it again.
9. Make the first admin: `php artisan daystack:make-admin {username}`.
10. Do not run `--seed` online; it creates the demo accounts.

### On Vercel

Vercel's build machine has no PHP packages, so the front end is built on your computer: run `npm run build` and
commit `public/build` before pushing. `vercel.json` runs the app on the community PHP runtime (`vercel-php`, PHP 8.3)
through `api/index.php`, serves `public/` as static files and calls `/cron/daily` once a day. Three details matter:
`fluid` is off, because that runtime's launcher does not start under Fluid compute; `public/index.php` is left out by
`.vercelignore`, because Vercel would serve it as text at `/` (`api/index.php` is its copy); and `package.json` pins
Node 22. Set these project environment variables:

- `APP_KEY`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`
- `APP_CONFIG_CACHE`, `APP_EVENTS_CACHE`, `APP_PACKAGES_CACHE`, `APP_ROUTES_CACHE`, `APP_SERVICES_CACHE` pointing at
  files in `/tmp`, and `VIEW_COMPILED_PATH=/tmp/views` (the rest of the disk is read-only)
- `LOG_CHANNEL=stderr`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`
- `DB_CONNECTION=pgsql` and the database address. Neon's Vercel integration sets `DATABASE_URL_UNPOOLED`, which the app
  prefers: migrations fail through Neon's pooler
- `FILESYSTEM_DISK=r2` with `R2_BUCKET`, `R2_ENDPOINT`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY` (a Cloudflare R2
  bucket; uploads go straight from the browser to it, so the bucket needs a CORS rule allowing `PUT` from the site)
- `CRON_SECRET` (Vercel sends it to `/cron/daily`)

After each deploy that adds tables, open `/cron/migrate` with the header `Authorization: Bearer <CRON_SECRET>`; it runs
`php artisan migrate --force` on the live database.

More: [database guide](docs/DATABASE.md), [roadmap](docs/ROADMAP.md).

## Contributing

Bug reports, ideas and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first. Security problems go
through [SECURITY.md](SECURITY.md), never a public issue.

## Licence

[MIT](LICENSE) © 2026 Khaled Omar.
