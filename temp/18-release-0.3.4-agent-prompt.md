# Prompt for the ops agent — push plugin release 0.3.4 to southpoll.com (2026-12-28)

Context for Carson: production still runs plugin 0.3.2. Local holds 0.3.4 / schema 0.5.5, tested (lint, seven suites,
contrast) and committed on 2026-12-14 (`9f1cc9a`). It carries the 30-day grace window that must be live before
**2027-01-01 05:59 UTC**, when 811 memberships end; without it the hourly cron that morning expires every unpaid membership,
hides ~700 farm pages and sends expiry e-mails. Checklist: `temp/17-go-live-checklist-2026-12.md`. Paste everything below the
line to the agent.

---

You are releasing a WordPress plugin update to a live site. Site: southpoll.com, hosted at WP Engine, environment name
"southpollgr" (Production). The developer copy runs in the **Local by WP Engine** desktop app on this computer, site name
"south-poll-grass-cattle-association". The plugin folder is `wp-content/plugins/southpoll-membership`. Deadline: today;
hard stop 2026-12-31.

## Hard rules
- **Never push the database.** Production holds members' registrations, listings and payments; the Local database is a
  three-week-old copy. Files only.
- **Never include `wp-content/uploads` in a push.** Member photos exist only on production; a push mirrors Local and would
  delete them (it happened twice in November). If the push preview lists any file under `wp-content/uploads`, cancel.
- Push **only** the folder `wp-content/plugins/southpoll-membership`. No theme, no mu-plugins, nothing else.
- Do not edit any file, any plugin setting, or any Stripe setting beyond what the steps say. Do not run WP-CLI commands that
  write. Do not touch the staging environment.
- You will not need any password or API key; if a step seems to need one, stop and report.

## Do this, in order

### 1. Backup point
WP Engine User Portal → Sites → southpollgr → **Production** → Backup points → **Create backup** → description
`pre-0.3.4 2026-12-28`. Wait until it shows as completed.

### 2. Push the plugin folder from Local
1. Open the Local app → site "south-poll-grass-cattle-association". The site must be **running** (green). Start it if not.
2. Click **Connect** (top of the site view) → the site is linked to WP Engine "southpollgr" → **Push to WP Engine**.
3. Environment: **Production**.
4. **Uncheck "Include database"** (or any wording that mentions the database). Confirm that only files will be pushed.
5. In the file/folder selection, deselect everything, then tick **only** `wp-content/plugins/southpoll-membership`.
   Expand the tree if needed. `wp-content/uploads` must be unticked.
6. Read the preview/summary before confirming. Required: no database, no `wp-content/uploads`, no `temp/`, no `.claude/`,
   no `CLAUDE.md`. If any of those appear, cancel and report; do not retry.
7. Confirm the push and wait for Local to report success.

### 3. Clear the cache
WP Engine User Portal → southpollgr → Production → **Caching** → **Clear all caches** (page, object and CDN if offered).

### 4. Trigger the one-time data steps
Open https://southpoll.com/members/login/ in a normal browser window once. The first request after the files land runs the
plugin's schema and data steps (0.5.3 → 0.5.5): grace window on, registry summary to Monday, release-note text and popup
version. This needs no login. Wait ten seconds, reload once.

### 5. Verify (read-only)
1. Open https://southpoll.com/wp-json/sp/v1/ping — the JSON must show `"version":"0.3.4"`. If it still says 0.3.2 after
   clearing the cache again and waiting a minute, report and stop.
2. On https://southpoll.com/members/login/: the blue notice at the top begins "Thank you for your feedback"; the page has
   no PHP warning text; view source and confirm asset URLs contain `ver=0.3.4`.
3. https://southpoll.com/classifieds/ and https://southpoll.com/members/ load with cards/filters working.
4. https://southpoll.com/temp/ and https://southpoll.com/temp/00-README.md both return **404**. If either returns content,
   report immediately (it means excluded folders were pushed).
5. Log in to https://southpoll.com/wp-admin/ with the administrator account Carson gives you (ask him; do not guess).
   SouthPoll → **Status**: schema version shows 0.5.5; e-mail sending shows healthy, no parked queue (if it shows queued or
   failed e-mails, press **"Retry queued e-mails now"** once and note the result); the registry summary's next run is the
   coming Monday 08:00 Central; the Stripe webhook shows recent events without errors.
   SouthPoll → **Settings** → Memberships: grace window **on**, **30** days. → Cattle registry weekly summary: day Monday,
   "send when empty" off, recipient registry@southpoll.com. → Launch & feedback: notice on, popup on, popup version **2026-12**.
   Change nothing; if a value differs, write it down.
6. Users → Add New: username `spgca-registry`, e-mail registry@southpoll.com, role **SPGCA Registry Office**, "Send the new
   user an email about their account" ticked, strong generated password (do not write it anywhere; the e-mail lets the office
   set their own). If the role is not in the list, report: the push did not land.
7. SouthPoll → Status → **Send registry summary now** once (so the office sees the new format today).

### 6. Report back
Reply with: backup point name and time; what the push preview listed (confirm "files only, plugin folder only"); the ping
JSON; each verification line as pass/fail with the value seen; any setting that differed from step 5.5; the mail-health
line from Status; whether the registry user was created. If anything failed, say exactly which step and what the screen
showed, and do not attempt a fix: Carson can restore the backup point from step 1.
