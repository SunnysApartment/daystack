# Contributing to Daystack

Thanks for helping. Daystack is a small, private-by-default diary, so the bar for changes is simple: they keep
people's entries private unless the writer chose otherwise, and they come with tests.

## Before you start

- **Bugs:** open an issue with the steps to reproduce it. If it lets someone read an entry they should not, do not
  open an issue; follow [SECURITY.md](SECURITY.md) instead.
- **New features:** open an issue first and describe what you want to add and why, so we can agree on it before you
  spend time on code. The [roadmap](docs/ROADMAP.md) lists what is planned.

## Set up

Follow "Set up on Windows" in the [README](README.md); the same commands work on macOS and Linux. You need PHP 8.3,
Composer and Node.js. `php artisan migrate:fresh --seed` gives you two demo accounts to try things with.

## Make a change

1. Fork the repository and create a branch from `main`.
2. Make your change. Follow the style already in the file you are editing.
3. Add or update tests. Anything that decides who can see an entry, a comment, a picture or a task needs a test in
   `tests/Feature/Privacy` that proves a stranger, a friend and the admin each get exactly what they should.
4. Check your work:

   ```
   php artisan test
   vendor/bin/pint
   ```

   `pint` fixes the code style for you. If you changed anything in `resources/css` or `resources/js`, also run
   `npm run build` and commit `public/build`, because the live site does not build the front end itself.
5. Open a pull request. Say what changed and why, and how you tested it. Screenshots help for anything visible.

GitHub runs the tests and the style check on every pull request. A pull request is merged once they pass and a
maintainer has reviewed it.

## Database changes

Add a new migration; never edit one that is already on `main`, because the live database has already run it. The
tests run on SQLite, and GitHub also runs them on PostgreSQL, which the live site uses.

## Conduct

Everyone taking part agrees to the [code of conduct](CODE_OF_CONDUCT.md).
