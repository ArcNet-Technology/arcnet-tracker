# CLAUDE.md — ArcNet Tracker

A private, Jira-style issue tracker for the ArcNet Technology team. Plain PHP with no framework, no Composer and
no build step. It runs on Fasthosts shared hosting (Apache + PHP, no shell) on its own subdomain
(`tracker.arcnet-technology.com`). Read `README.md` for features and deployment.

## Layout

```
upload/                 ← exactly what gets uploaded to the subdomain's web folder
  index.php             single entry point; routes ?p=<page> to page_<name>() in app/pages.php
  check.php             server self-check (must never show data)
  .htaccess .user.ini   Apache/PHP settings; block app/ and data/
  assets/app.css        all styling (no inline styles allowed, see CSP)
  assets/app.js         all behaviour (vanilla JS, no libraries, no inline scripts)
  app/bootstrap.php     settings (defaults + optional app/config.php), headers, CSP, session
  app/helpers.php       h(), url(), csrf_*, flash(), render(), fmt_text() (safe mini-markdown), csv_cell()
  app/db.php            PDO (SQLite default, MySQL optional), db_q/db_all/db_one/db_val/db_insert/db_update, schema + migrations
  app/auth.php          sessions, roles (viewer < member < admin), login lockout, email-domain rule
  app/issues.php        constants (TYPES, STATUSES, PRIORITIES), issue_input() validation, create/update/delete, activity log
  app/pages.php         one page_*() function per route
  app/views/*.php       templates; layout.php wraps every page
  app/config.sample.php settings template (real config.php is git-ignored)
  data/                 runtime data: tracker.sqlite, attachments/, sessions/ (git-ignored, web-blocked)
tests/test_tracker.py   end-to-end checks against `php -S`
```

## Commands

```bash
php -l upload/app/pages.php                            # lint a file (lint every changed .php)
python3 tests/test_tracker.py                          # full test run (needs php 8.x + python requests)
ARC_TRACKER_DATA=/tmp/trk php -S 127.0.0.1:8099 -t upload   # run locally with a throwaway data folder
```

`ARC_TRACKER_DATA` and `ARC_TRACKER_CONFIG` env vars override the data folder and config file (used by tests).
All tests must pass and the run must print no PHP warnings or deprecations before committing.

## Hard rules

- **Shared hosting target.** No Composer packages, no CLI steps, no cron, no extensions beyond PDO (sqlite/mysql),
  mbstring and fileinfo. Must run on **PHP 7.4+** (no `match`, no named arguments, no union/`mixed` types,
  no `str_contains`/`str_starts_with`, no enums or readonly). Nullable params must be written `?string $x = null`.
- **SQL must work on both SQLite and MySQL.** Use prepared statements via `db_q()`. Store times as UTC
  `'Y-m-d H:i:s'` strings from `now()`, and dates as `'Y-m-d'`; no SQL date functions. Avoid MySQL reserved words as
  column names (that is why it's `sort_order` not `rank`, `pkey` not `key`). Where syntax differs, branch on
  `db_driver()`. Schema changes: bump `SCHEMA_VERSION` in `db.php` and add an idempotent migration step; never
  break an existing database.
- **Escape everything.** Every value printed in a view goes through `h()`. User-written long text goes through
  `fmt_text()` (escapes first). Never echo request data raw.
- **CSRF on every POST.** Forms include `<?= csrf_field() ?>`; handlers call `csrf_check()` first. AJAX sends the
  token from `<meta name="csrf">` and the `X-Requested-With: fetch` header.
- **Strict CSP** (`script-src 'self'; style-src 'self'`): no inline `<script>`, `onclick=`, or `style="..."`.
  Put behaviour in `app.js` (use `data-*` hooks like `data-autosubmit`, `data-confirm`) and styles in `app.css`.
- **Permissions.** Start every page with `require_login()` or `require_role('member'|'admin')`. Viewers can read
  and comment only. Check ownership for deletes (reporter/uploader/author or admin).
- **Every app file** starts with `defined('ARC') or exit;` so it does nothing if requested directly.
- **"ArcNet only".** Accounts are limited by `allowed_email_domains`; don't add self-sign-up or public pages.
- Attachments stay under random names in `data/attachments/` and are served only by `page_file()`.
- Record issue field changes through `update_issue()` so the History tab stays complete.

## Adding a page

1. Add the route to `$routes` in `upload/index.php`.
2. Write `page_<name>()` in `app/pages.php`: auth check → (POST: `csrf_check()`, validate, write, `flash()`, `redirect()`) → `render('<view>', [...])`.
3. Create `app/views/<view>.php` (`defined('ARC') or exit;` first; pass `'project' => $p, 'tab' => '...'` to show the project sidebar).
4. Add tests to `tests/test_tracker.py` covering the happy path, permissions and CSRF.

## Style

- Plain procedural PHP, small functions, 4-space indent, single quotes unless interpolating.
- UK English in the UI, short sentences, sentence-case buttons ("Create issue", "Start sprint").
- Error messages tell the user what to do ("Enter a summary (up to 255 characters).").
- Keep the UI dependency-free; colours and spacing come from the CSS variables in `:root`.

## Don't commit

`upload/app/config.php`, anything in `upload/data/` except `.htaccess` and `index.html`, real customer data.
