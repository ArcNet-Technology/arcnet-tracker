# ArcNet Tracker

A private, Jira-style work tracker for the ArcNet Technology team. It runs on ordinary shared hosting
(Apache + PHP, no command line, nothing to install) on its own subdomain, for example
`https://tracker.arcnet-technology.com`.

## What it does

| Area | Features |
|---|---|
| Projects | Project keys (ARC, CLI…), issue numbers ARC-1, ARC-2…, lead, archive, delete |
| Issues | Epic, Story, Task, Bug, Sub-task · summary, description (bold, code, lists, links) · status, priority, assignee, reporter, story points, due date, labels, parent/epic · move to another project |
| Board | Four columns (To Do, In Progress, In Review, Done), drag and drop, filter by text, person, "only my issues"; active sprint or all open work |
| Backlog | Sprints (create, plan, start, edit dates and goal, complete — unfinished work goes to the backlog or the next sprint), epics panel with progress |
| Collaboration | Comments (edit/delete own), file attachments, full change history per issue |
| Find | Search by text or key (typing ARC-12 jumps to it), filter by project, type, status, priority, assignee, label, open only · CSV export for Excel |
| Home | Assigned to me, active sprints with progress, overdue, recently updated, reported by me |
| People | Admin, Member, Viewer roles · only `@arcnet-technology.com` addresses can have accounts |
| Shortcuts | `c` create, `/` search, `e` edit issue, Ctrl+Enter saves a comment |

## 1. Create the subdomain (Fasthosts)

1. Log in to Fasthosts, open your hosting package for **arcnet-technology.com**.
2. Go to **Domains / Subdomains** (or **Web hosting > Subdomains**) and add `tracker`.
   Point it at a new folder, e.g. `/htdocs/tracker` (Fasthosts may call the web root `htdocs` or `public_html`).
3. Turn on **SSL** for `tracker.arcnet-technology.com` (Fasthosts: SSL Certificates, free SSL). It can take up to an hour.
4. Set **PHP 8.2 or 8.3** for the package (PHP settings). 7.4 works but is out of support.

DNS for the subdomain is created by Fasthosts automatically if the domain's DNS is with them. If the domain's DNS is
elsewhere, add an `A` record (or `CNAME`) for `tracker` pointing to the hosting's IP/hostname shown in the control panel.
(The domain's email at GoDaddy is not affected: email uses MX records, not this.)

## 2. Upload

Upload the **contents of the `upload` folder** into the subdomain's folder with File Manager or SFTP.
Turn on "show hidden files" so `.htaccess` and `.user.ini` go up too.

    tracker/
      index.php            the app (everything goes through this)
      check.php            server check (shows no data)
      .htaccess, .user.ini security + upload size settings
      robots.txt           asks search engines to stay away
      assets/              styles, script, icon
      app/                 code and settings (blocked from the web)
      data/                database, attachments, sessions (blocked from the web)

## 3. Check and set up

1. Open `https://tracker.arcnet-technology.com/check.php`. Every line should say `[ OK ]` (HTTPS fails until the SSL is live).
2. Open `https://tracker.arcnet-technology.com/app/config.sample.php` and `.../data/` — both must say **Forbidden**. If they load, see "Privacy" below.
3. Open `https://tracker.arcnet-technology.com/` — you get the one-time **Set up** page. Create your admin account and the first project (ARC).
   The page switches itself off once an account exists.
4. Go to **Users** (avatar menu, top right) and add the team. Use "Generate one" for a temporary password and send it to them;
   they change it under **Profile**.
5. When SSL works, copy `app/config.sample.php` to `app/config.php` and set `'force_https' => true`.

## Settings (`app/config.php`, optional)

Copy `app/config.sample.php` to `app/config.php`. Things you might change:

- `allowed_email_domains` — who can have an account. Default `['arcnet-technology.com']`. Add e.g. a Dubai domain if needed.
- `db` — SQLite (default, one file, no setup) or MySQL (create a database in the Fasthosts panel, set `driver` to `mysql` and fill in the four values).
  SQLite is fine for a team of up to ~30 people. Choose MySQL from the start if you want the host's database backups.
- `data_dir` — move the data folder **above** the web folder (best), e.g. `/home/<account>/arcnet-tracker-data`.
- `max_upload_mb`, `session_hours`, `timezone` (Europe/London).

## Roles

| Role | Can |
|---|---|
| Viewer | See everything, comment, download attachments |
| Member | + create, edit, move and attach; manage sprints; delete issues they reported |
| Admin | + users, projects, project settings, delete any issue or comment |

Deactivating a user signs them out and unassigns their open issues; their history and comments stay.
At least one active admin is always kept.

## Privacy and security

- Every page needs sign-in; the site asks search engines not to index it.
- Passwords are stored as bcrypt hashes. 5 wrong passwords from one address locks it out for 15 minutes.
- Sessions expire after 12 hours idle; cookies are HttpOnly, SameSite and Secure over HTTPS.
- Every form and the board's drag and drop carry an anti-forgery token.
- Everything people type is shown as text, never as code; the page runs a strict Content Security Policy.
- Attachments are stored under random names with no extension and only served to signed-in users, as downloads
  (images and PDFs open in a sandboxed tab).
- CSV exports neutralise cells starting `=`, `+`, `-`, `@` so Excel does not run them.
- `app/` and `data/` are blocked by `.htaccess` (Apache, which Fasthosts Linux hosting uses). On nginx/IIS that does nothing:
  set `data_dir` above the web folder instead.

## Backups

- SQLite: download `data/tracker.sqlite` and the `data/attachments` folder (SFTP) — e.g. weekly.
- MySQL: use the Fasthosts database backup/export plus the `data/attachments` folder.

## Updating later

Upload the new `index.php`, `check.php`, `assets/` and `app/` files over the old ones. Never overwrite `app/config.php` or the `data/` folder.
The database updates itself on first load if needed.

## Testing

`python tests/test_tracker.py` runs 103 automated checks against PHP's built-in server (needs `php` and Python `requests`):
setup and domain rule, sign-in, lockout, roles, anti-forgery tokens, issues and validation, sub-tasks and epics,
sprints, board moves, comments, attachments (size limit, storage, access), search, CSV safety, escaping, deletes.
The board's drag and drop was also checked in a real Chrome browser.
Not tested: a live Fasthosts account and Apache itself (the `.htaccess` rules use standard directives), so do step 3 once after uploading.

## Known limits (v1)

- No email notifications yet (Fasthosts supports PHP mail; can be added: assignee and @mention emails).
- One fixed workflow (To Do → In Progress → In Review → Done) for all projects.
- Drag and drop needs a mouse; on phones change status from the issue page.
- No reports beyond sprint and epic progress (burndown could be added).
